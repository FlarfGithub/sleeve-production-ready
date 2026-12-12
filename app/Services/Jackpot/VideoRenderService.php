<?php

namespace App\Services\Jackpot;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class VideoRenderService
{
    public function renderVariant(int $timelineId, string $variantId, ?callable $progressCallback = null): array
    {
        $timeline = DB::table('jackpot_timelines')->find($timelineId);
        if (!$timeline) {
            throw new RuntimeException('Timeline not found');
        }
        $data = json_decode($timeline->timeline_data, true, flags: JSON_THROW_ON_ERROR);
        $variant = collect($data['variants'])->firstWhere('id', $variantId);
        if (!$variant) {
            throw new RuntimeException('Unknown variant');
        }
        $releaseId = DB::table('jackpot_projects')->where('id', $timeline->project_id)->value('release_id');
        $segments = [$variant['opening'], ...$data['sharedBody']['segments']];
        $audio = $data['audio'];
        $artistId = DB::table('releases')->where('id', $releaseId)->value('artist_id');
        $assets = DB::table('media_assets')->where('release_id', $releaseId)->where('artist_id', $artistId)->where('rights_consent', true)
            ->whereIn('id', [$audio['assetId'], ...array_column($segments, 'assetId')])->get()->keyBy('id');
        $disk = Storage::disk('local');
        foreach ($data['approvedRelease']['assets'] ?? [] as $reference) {
            $asset = $assets->get($reference['id']);
            if (!$asset || $asset->sha256 !== $reference['sha256'] || !$disk->exists($asset->object_key)) {
                throw new RuntimeException('An asset from the approved release is unavailable.');
            }
        }
        $token = bin2hex(random_bytes(12));
        $temp = sys_get_temp_dir().'/jackpot-'.$token;
        File::makeDirectory($temp, 0700);
        try {
            // Separate encodes keep prediction and rate control from crossing the A/B boundary.
            $cursor = 0;
            $list = [];
            foreach ($segments as $index => $segment) {
                if ($segment['startMs'] !== $cursor || ($index === 0 && $segment['durationMs'] !== 3000)) {
                    throw new RuntimeException('Non-contiguous Jackpot timeline');
                }
                $asset = $assets->get($segment['assetId']) ?? throw new RuntimeException('Visual asset unavailable');
                $this->encodeSegment($asset, $segment, "$temp/$index.mp4", $data['design'] ?? []);
                $list[] = "file $index.mp4";
                $cursor += $segment['durationMs'];
                if ($progressCallback) {
                    $progressCallback((int) ($cursor / 200));
                }
            }
            if ($cursor !== 15000 || $data['durationMs'] !== $cursor) {
                throw new RuntimeException('Incomplete Jackpot timeline');
            }
            File::put("$temp/list.txt", implode("\n", $list)."\n");
            $master = $assets->get($audio['assetId']) ?? throw new RuntimeException('Master unavailable');
            $path = "$temp/final.mp4";
            $this->ffmpeg([
                '-f', 'concat', '-i', "$temp/list.txt",
                '-ss', (string) ($audio['sourceInMs'] / 1000), '-protocol_whitelist', 'file', '-i', $disk->path($master->object_key),
                '-map', '0:v:0', '-map', '1:a:0', '-t', '15', '-c:v', 'copy', '-c:a', 'aac', '-b:a', '192k',
                '-movflags', '+faststart', $path,
            ]);
            $duration = $this->validateExport($path);
            $this->ffmpeg(['-ss', '1.5', '-i', $path, '-frames:v', '1', '-q:v', '2', "$temp/poster.jpg"]);
            $key = "exports/{$timeline->project_id}/variant_{$variantId}_{$token}";
            if (!$disk->putFileAs(dirname($key), "$temp/poster.jpg", basename($key).'_poster.jpg', 'private') ||
                !$disk->putFileAs(dirname($key), $path, basename($key).'.mp4', 'private')) {
                $disk->delete([$key.'_poster.jpg', $key.'.mp4']);
                throw new RuntimeException('Could not save render');
            }
            return [
                'export_url' => $key.'.mp4', 'poster_url' => $key.'_poster.jpg',
                'duration_ms' => $duration, 'file_size' => filesize($path),
            ];
        } finally {
            File::deleteDirectory($temp);
        }
    }

    private function encodeSegment(object $asset, array $segment, string $path, array $design): void
    {
        $still = str_starts_with($asset->mime_type, 'image/');
        $input = $still ? ['-loop', '1', '-framerate', '30'] : ['-ss', (string) ($segment['sourceInMs'] / 1000)];
        $filters = $segment['fit'] === 'cover'
            ? 'scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920'
            : 'scale=1080:1920:force_original_aspect_ratio=decrease,pad=1080:1920:(ow-iw)/2:(oh-ih)/2';
        $filters .= ',setsar=1,fps=30,format=yuv420p';
        if ($design && $still) {
            // zoompan produces the entire shot from one decoded cover frame.
            $input = [];
            $filters = $this->sleeveFilters($segment, $design);
        } elseif (($segment['effect'] ?? null) === 'zoom_slow') {
            // The accent frame distinguishes even a completely uniform cover or video.
            $filters .= ",zoompan=z='1+on*0.0015':x='iw/2-iw/zoom/2':y='ih/2-ih/zoom/2':d=1:s=1080x1920:fps=30,drawbox=color=0x45dcc2:t=16";
        }
        $this->ffmpeg([
            ...$input, '-protocol_whitelist', 'file', '-i', Storage::disk('local')->path($asset->object_key),
            '-map', '0:V:0', '-an', '-vf', $filters, '-frames:v', (string) round($segment['durationMs'] * 30 / 1000),
            '-c:v', 'libx264', '-threads', '4', '-preset', 'veryfast', '-crf', '20', $path,
        ]);
    }

    private function sleeveFilters(array $segment, array $design): string
    {
        $matte = match ($design['palette']) {
            'ink' => '101f3e', 'mint' => 'a2eed8', 'ice' => 'd8eaff', 'rose' => 'ffc5c3',
        };
        // Work at 2x in 4:4:4 to reduce rounding jitter during the slow pan.
        $base = match ($design['layout']) {
            'inset' => 'scale=1728:3072:force_original_aspect_ratio=decrease',
            'fit' => 'scale=2160:3840:force_original_aspect_ratio=decrease',
            'fill' => "crop='min(iw,ih*9/16)':'min(ih,iw*16/9)',scale=2160:3840",
        };
        $frames = (int) ($segment['durationMs'] * 30 / 1000);
        $alternate = ($segment['effect'] ?? null) === 'pull_back';
        // Match frameAt in jackpotEditor.ts. Both hooks meet the same body at 3s.
        [$from, $to] = match ($segment['startMs']) {
            0 => [$alternate ? 120 : 100, 108],
            3000 => [108, 118],
            12000 => [118, 100],
        };
        $zoom = (int) $design['zoom'];
        $progress = '(1-cos(PI*on/'.($frames - 1).'))/2';
        $scale = "$zoom*($from+($to-$from)*$progress)/10000";
        $filters = "$base,format=yuv444p,pad=2160:3840:(ow-iw)/2:(oh-ih)/2:color=0x$matte,setsar=1"
            .",zoompan=z='$scale':x='(iw-iw/zoom)/2':y='(ih-ih/zoom)/2':d=$frames:s=1080x1920:fps=30,format=yuv420p";

        if (($segment['effect'] ?? null) === 'framed') {
            return $filters.',drawbox=x=54:y=96:w=972:h=1728:color=white@0.85:t=5';
        }

        return $filters.($alternate ? ',drawbox=color=0x45dcc2:t=16,drawbox=x=16:y=16:w=1048:h=1888:color=0x101f3e:t=4' : '');
    }

    private function ffmpeg(array $args): void
    {
        Process::timeout(100)->run([config('media.ffmpeg'), '-nostdin', '-v', 'error', '-xerror', '-filter_threads', '2', ...$args])->throw();
    }

    private function validateExport(string $path): int
    {
        $probe = Process::timeout(30)->run([config('media.ffprobe'), '-v', 'error', '-show_streams', '-of', 'json', $path])->throw();
        $streams = array_column(json_decode($probe->output(), true, flags: JSON_THROW_ON_ERROR)['streams'], null, 'codec_type');
        $video = $streams['video'] ?? [];
        $audio = $streams['audio'] ?? [];
        $duration = (int) round(($video['duration'] ?? 0) * 1000);
        if ($duration !== 15000 || abs(($audio['duration'] ?? 0) - 15) > 0.03 ||
            ($video['codec_name'] ?? null) !== 'h264' || ($audio['codec_name'] ?? null) !== 'aac' ||
            $video['width'] !== 1080 || $video['height'] !== 1920 || $video['avg_frame_rate'] !== '30/1' ||
            (int) ($video['nb_frames'] ?? 0) !== 450) {
            throw new RuntimeException('Invalid Jackpot export streams or duration');
        }
        return $duration;
    }
}
