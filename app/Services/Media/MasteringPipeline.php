<?php

namespace App\Services\Media;

use App\Models\AlbumTrack;
use Illuminate\Http\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Actual 24-bit PCM renders with two-pass loudness matching.
 * These deterministic presets are starting points for listening, not a claim
 * of professional, human-engineered mastering.
 */
final class MasteringPipeline
{
    public const PROFILES = ['reference', 'warm', 'clear'];
    public const VERSION = 1;
    private const LOUDNESS = 'I=-14:TP=-1:LRA=11';

    public function automatic(AlbumTrack $track, string $key): array
    {
        $disk = Storage::disk('local');
        $root = "albums/{$track->album_id}/";
        if (!str_starts_with($track->audio_path, $root) || !$disk->exists($track->audio_path)
            || $key !== $root."masters/{$track->master_attempt}.wav") {
            throw new RuntimeException('Invalid album audio.');
        }

        $source = $disk->path($track->audio_path);
        $output = $disk->path($key);
        $disk->makeDirectory(dirname($key));
        // Measure the actual stereo mix, including mono and multichannel conversion.
        $mix = 'aformat=sample_fmts=dbl:channel_layouts=stereo,aresample=48000:filter_size=64';
        $input = $this->measure($source, $mix.','.$this->loudnorm());
        $lufs = (float) $input['input_i'];
        $peak = (float) $input['input_tp'];
        $range = (float) $input['input_lra'];

        // Leave dynamic material quieter if reaching -14 would flatten transients.
        $headroom = -1.35 - $peak;
        $budget = max(0.75, min(3.0, 3.0 - max(0, $range - 6) * 0.2));
        $gain = min(18.0, -14.0 - $lufs, $headroom + $budget);
        $filter = $mix.sprintf(',volume=%.5FdB:precision=double', $gain);
        $limited = $gain > $headroom;
        if ($limited) {
            $filter .= ',aresample=192000:filter_size=64,alimiter=limit=0.856:attack=5:release=100:level=false:latency=true'
                .',aresample=48000:filter_size=64';
        }
        // Correct reconstruction overshoots from the original, without re-encoding the WAV.
        $trim = 0.0;
        for ($pass = 0; $pass < 2; $pass++) {
            $result = Process::timeout(500)->run([
                config('media.ffmpeg'), '-nostdin', '-v', 'error', '-xerror',
                '-protocol_whitelist', 'file', '-format_whitelist', 'mp3,wav,flac',
                '-i', $source, '-map', '0:a:0', '-map_metadata', '-1', '-vn',
                '-af', $filter.sprintf(',volume=%.5FdB:precision=double', $trim)
                    .',aresample=osf=s32:output_sample_bits=24:dither_method=triangular_hp',
                '-ar', '48000', '-ac', '2', '-c:a', 'pcm_s24le', '-y', $output,
            ]);
            if (!$result->successful()) {
                throw new RuntimeException('Could not render album master.');
            }
            $actual = $this->measure($output, $this->loudnorm());
            if ((float) $actual['input_tp'] <= -1.0) {
                break;
            }
            $trim = -1.35 - (float) $actual['input_tp'];
        }
        $duration = (new AlbumMedia)->duration(new File($output));
        if ((float) $actual['input_tp'] > -1.0 || abs($duration - $track->duration_ms) > 150) {
            throw new RuntimeException('Album master failed peak or duration verification.');
        }

        return [
            'profile' => 'automatic', 'pipeline_version' => self::VERSION,
            'target_lufs' => -14, 'target_true_peak_db' => -1,
            'input_lufs' => $lufs, 'input_true_peak_db' => $peak, 'input_range_lu' => $range,
            'gain_db' => round($gain + $trim, 2), 'limited' => $limited,
            'output_lufs' => (float) $actual['input_i'], 'output_true_peak_db' => (float) $actual['input_tp'],
            'loudness_range_lu' => (float) $actual['input_lra'],
        ];
    }

    public function render(object $source, int $runId, string $profile): array
    {
        if (!in_array($profile, self::PROFILES, true)) throw new RuntimeException('Unknown mastering profile.');
        $disk = Storage::disk('local');
        if (!str_starts_with($source->object_key, 'assets/') || !$disk->exists($source->object_key)) {
            throw new RuntimeException('Private source audio is missing.');
        }

        $sourcePath = $disk->path($source->object_key);
        $key = sprintf('assets/%d/%d/mastered/%d_%s.wav',
            $source->artist_id, $source->release_id, $runId, $profile);
        $disk->makeDirectory(dirname($key));
        $outputPath = $disk->path($key);

        $effect = match ($profile) {
            'reference' => 'anull',
            'warm' => 'highpass=f=28,equalizer=f=140:t=q:w=0.8:g=1.2,acompressor=threshold=0.15:ratio=1.7:attack=20:release=150',
            'clear' => 'highpass=f=28,equalizer=f=3500:t=q:w=0.7:g=1.4,acompressor=threshold=0.18:ratio=1.5:attack=12:release=140',
        };
        $analysis = $this->measure($sourcePath, $effect.','.$this->loudnorm());
        foreach (['input_i', 'input_lra', 'input_tp', 'input_thresh', 'target_offset'] as $name) {
            if (!isset($analysis[$name]) || !is_numeric($analysis[$name])) {
                throw new RuntimeException('Mastering requires a non-silent, measurable audio source.');
            }
        }

        $normalized = $effect.','.$this->loudnorm().sprintf(
            ':measured_I=%s:measured_LRA=%s:measured_TP=%s:measured_thresh=%s:offset=%s:linear=true',
            $analysis['input_i'], $analysis['input_lra'], $analysis['input_tp'],
            $analysis['input_thresh'], $analysis['target_offset']
        );
        $disk->delete($key); // A retried run may have left an incomplete WAV.
        try {
            $render = Process::timeout(600)->run([
                config('media.ffmpeg'), '-nostdin', '-hide_banner', '-v', 'error',
                '-i', $sourcePath, '-map', '0:a:0', '-vn',
                '-af', $normalized, '-ar', '48000', '-ac', '2',
                '-c:a', 'pcm_s24le', '-metadata', 'comment=Sleeve mastering '.$runId.' '.$profile,
                '-y', $outputPath,
            ]);
            if (!$render->successful() || !is_file($outputPath) || filesize($outputPath) < 1024) {
                throw new RuntimeException('FFmpeg could not create the mastered WAV.');
            }
            // Measure the actual output file, including the final sample-rate conversion.
            $actual = $this->measure($outputPath, $this->loudnorm());
            return [
                'object_key' => $key, 'sha256' => hash_file('sha256', $outputPath),
                'measurements' => [
                    'pipeline_version' => self::VERSION,
                    'target_lufs' => -14, 'target_true_peak_db' => -1,
                    'input_lufs' => (float) $analysis['input_i'],
                    'output_lufs' => (float) ($actual['input_i'] ?? 0),
                    'output_true_peak_db' => (float) ($actual['input_tp'] ?? 0),
                    'loudness_range_lu' => (float) ($actual['input_lra'] ?? 0),
                    'profile' => $profile,
                ],
            ];
        } catch (\Throwable $e) {
            $disk->delete($key);
            throw $e;
        }
    }

    private function loudnorm(): string
    {
        return 'loudnorm='.self::LOUDNESS.':print_format=json';
    }

    private function measure(string $path, string $filter): array
    {
        $result = Process::timeout(450)->run([
            config('media.ffmpeg'), '-nostdin', '-hide_banner', '-v', 'info',
            '-protocol_whitelist', 'file', '-format_whitelist', 'mp3,wav,flac',
            '-i', $path, '-map', '0:a:0', '-vn', '-af', $filter, '-f', 'null', '-',
        ]);
        if (!$result->successful() || !preg_match('/\{\s*"input_i"\s*:[\s\S]*?\}/', $result->errorOutput(), $match)) {
            throw new RuntimeException('FFmpeg loudness analysis failed.');
        }
        $data = json_decode($match[0], true);
        if (!is_array($data)) throw new RuntimeException('Invalid loudness analysis.');
        foreach (['input_i', 'input_lra', 'input_tp'] as $field) {
            if (!is_numeric($data[$field] ?? null) || !is_finite((float) $data[$field])) {
                throw new RuntimeException('Mastering requires a non-silent, measurable audio source.');
            }
        }
        return $data;
    }
}
