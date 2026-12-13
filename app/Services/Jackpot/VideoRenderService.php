<?php

namespace App\Services\Jackpot;

use App\Services\Media\StoredAssetIntegrity;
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
        $releaseId = DB::table('jackpot_projects')->where('id', $timeline->project_id)->value('release_id');
        return $this->encode($releaseId, $data, $variantId, "exports/{$timeline->project_id}", $progressCallback);
    }

    /** Both openings reference the exact same encoded body within this private render. */
    public function previews(int $releaseId, int $requestId, array $timeline, array $variants, callable $progress): \Generator
    {
        $timeline['captionCanvas'] = $timeline['canvas'];
        $timeline['canvas']['width'] = 540;
        $timeline['canvas']['height'] = 960;
        $shared = sys_get_temp_dir().'/jackpot-pair-'.bin2hex(random_bytes(12));
        File::makeDirectory($shared, 0700);
        try {
            foreach ($variants as $variant) {
                yield $variant => $this->encode($releaseId, $timeline, $variant, "jackpot-preview/pairs/$requestId",
                    fn (int $percent) => $progress($variant, $percent), $shared);
            }
        } finally {
            File::deleteDirectory($shared);
        }
    }

    /** Local files supplied explicitly to Artisan. No release, queue or provider involved. */
    public function coverPair(string $master, string $cover, int $ms, callable $progress): array
    {
        $directory = 'jackpot-local/'.bin2hex(random_bytes(10));
        $temp = sys_get_temp_dir().'/jackpot-local-'.bin2hex(random_bytes(12));
        File::makeDirectory($temp, 0700);
        $canvas = ['width' => 1080, 'height' => 1920, 'animation' => CoverAnimation::VERSION];
        $design = ['layout' => 'inset', 'zoom' => 100, 'palette' => 'ink'];
        $disk = Storage::disk('local');
        try {
            $files = [];
            foreach (['A' => 'panels', 'B' => 'vinyl'] as $variant => $effect) {
                $progress($variant);
                $this->encodeSegment($cover, true, ['effect' => $effect, 'fit' => 'contain', 'startMs' => 0, 'durationMs' => 3000],
                    "$temp/$variant.mp4", $design, false, $canvas);
                if (! is_file("$temp/common.mp4")) {
                    $this->encodeSegment($cover, true, ['fit' => 'contain', 'startMs' => 3000, 'durationMs' => 12000],
                        "$temp/common.mp4", $design, false, $canvas);
                }
                File::put("$temp/list.txt", "file $variant.mp4\nduration 3\nfile common.mp4\nduration 12\n");
                $output = "$temp/pair-$variant.mp4";
                $this->withAudio($temp, $master, $ms, ['-map', '0:v:0', '-map', '1:a:0'], $output);
                $this->validateExport($output, $canvas, false);
                $files[$variant] = $disk->putFileAs($directory, $output, "$variant.mp4", 'private');
                if (! $files[$variant]) {
                    throw new RuntimeException('Could not save render.');
                }
            }

            return $files;
        } catch (\Throwable $error) {
            $disk->deleteDirectory($directory);
            throw $error;
        } finally {
            File::deleteDirectory($temp);
        }
    }

    private function encode(int $releaseId, array $data, string $variantId, string $directory, ?callable $progressCallback, ?string $shared = null): array
    {
        $variant = collect($data['variants'])->firstWhere('id', $variantId);
        if (!$variant) {
            throw new RuntimeException('Unknown variant');
        }
        $segments = [$variant['opening'], ...$data['sharedBody']['segments']];
        $audio = $data['audio'];
        $artistId = DB::table('releases')->where('id', $releaseId)->value('artist_id');
        if (isset($data['event']) && StudioSequence::event($artistId)!=$data['event']) {
            throw new RuntimeException('Event changed after approval.');
        }
        $assets = DB::table('media_assets')->where('release_id', $releaseId)->where('artist_id', $artistId)->where('rights_consent', true)
            ->whereIn('id', [$audio['assetId'], $audio['intro']['assetId'] ?? 0, ...array_column($segments, 'assetId')])->get()->keyBy('id');
        $disk = Storage::disk('local');
        foreach ($data['approvedRelease']['assets'] ?? [] as $reference) {
            $asset = $assets->get($reference['id']);
            if (!$asset || $asset->sha256 !== $reference['sha256'] || !$disk->exists($asset->object_key)) {
                throw new RuntimeException('An asset from the approved release is unavailable.');
            }
        }
        foreach ($data['sources'] ?? [] as $id => $reference) {
            // A variant can omit a shot from another opening. Check every source used by this encode.
            if (!$assets->has($id)) continue;
            $asset = $assets->get($id);
            if ($asset->role !== $reference['role'] || $asset->sha256 !== $reference['sha256'] || !StoredAssetIntegrity::matches($asset, $disk)) {
                throw new RuntimeException('Source changed after approval.');
            }
        }
        $token = bin2hex(random_bytes(12));
        $temp = $shared ?? sys_get_temp_dir().'/jackpot-'.$token;
        if ($shared === null) File::makeDirectory($temp, 0700);
        try {
            // Separate encodes keep prediction and rate control from crossing the A/B boundary.
            $canvas = $data['canvas'] ?? ['width'=>1080,'height'=>1920];
            $canvas['animation'] = $data['animation'] ?? null;
            $loop = ($canvas['profile'] ?? '') === 'canvas';
            $ass = $loop ? null : StudioCaptions::ass($data);
            if ($ass !== null) File::put("$temp/captions.ass", $ass);
            $cursor = 0;
            $list = [];
            foreach ($segments as $index => $segment) {
                if ($segment['startMs'] !== $cursor || ($index === 0 && $segment['durationMs'] !== ($loop ? 6000 : 3000))) {
                    throw new RuntimeException('Non-contiguous Jackpot timeline');
                }
                $asset = $assets->get($segment['assetId']) ?? throw new RuntimeException('Visual asset unavailable');
                $name = $index === 0 ? "opening-$token.mp4" : "body-$index.mp4";
                if (!is_file("$temp/$name")) {
                    $this->encodeSegment($disk->path($asset->object_key), str_starts_with($asset->mime_type, 'image/'), $segment, "$temp/$name", $data['design'] ?? [], $ass !== null, $canvas);
                }
                $list[] = "file $name";
                // MP4 container durations round up to milliseconds. Concat must use the video timebase.
                $list[] = sprintf('duration %.9F', round($segment['durationMs'] * 30 / 1000) / 30);
                $cursor += $segment['durationMs'];
                if ($progressCallback) {
                    $progressCallback((int) ($cursor / 200));
                }
            }
            if ($cursor !== ($loop ? 6000 : 15000) || $data['durationMs'] !== $cursor) {
                throw new RuntimeException('Incomplete Jackpot timeline');
            }
            File::put("$temp/list.txt", implode("\n", $list)."\n");
            $master = $assets->get($audio['assetId']) ?? throw new RuntimeException('Master unavailable');
            $path = "$temp/final-$token.mp4";
            $mix = ['-map', '0:v:0', '-map', '1:a:0'];
            if (isset($audio['intro'])) {
                $intro = $audio['intro'];
                $recording = $assets->get($intro['assetId']) ?? throw new RuntimeException('Intro unavailable');
                $mix = [
                    '-ss', (string) ($intro['sourceInMs']/1000), '-t', '3', '-protocol_whitelist', 'file',
                    '-i', $disk->path($recording->object_key), '-filter_complex',
                    AutoCaptions::mixFilter(1,$intro['role'],$intro['level']),
                    '-map', '0:v:0', '-map', '[out]',
                ];
            }
            if ($loop) {
                $this->ffmpeg(['-i',"$temp/opening-$token.mp4",'-an','-c:v','copy','-movflags','+faststart',$path]);
            } else {
                $this->withAudio($temp, $disk->path($master->object_key), $audio['sourceInMs'], $mix, $path);
            }
            $duration = $this->validateExport($path, $canvas, $loop);
            $poster = $loop ? 1.5 : ($data['edit']['sequence']['posterMs'] ?? 1500)/1000;
            $this->ffmpeg(['-ss', (string)$poster, '-i', $path, '-frames:v', '1', '-q:v', '2', "$temp/poster-$token.jpg"]);
            $key = "$directory/variant_{$variantId}_{$token}";
            if (!$disk->putFileAs(dirname($key), "$temp/poster-$token.jpg", basename($key).'_poster.jpg', 'private') ||
                !$disk->putFileAs(dirname($key), $path, basename($key).'.mp4', 'private')) {
                $disk->delete([$key.'_poster.jpg', $key.'.mp4']);
                throw new RuntimeException('Could not save render');
            }
            return [
                'export_url' => $key.'.mp4', 'poster_url' => $key.'_poster.jpg',
                'duration_ms' => $duration, 'file_size' => filesize($path),
            ];
        } finally {
            if ($shared === null) File::deleteDirectory($temp);
        }
    }

    private function withAudio(string $temp, string $master, int $ms, array $mix, string $path): void
    {
        $this->ffmpeg([
            '-f', 'concat', '-i', "$temp/list.txt",
            '-ss', (string) ($ms / 1000), '-protocol_whitelist', 'file', '-i', $master,
            ...$mix, '-t', '15', '-c:v', 'copy', '-c:a', 'aac', '-b:a', '192k',
            '-movflags', '+faststart', $path,
        ]);
    }

    private function encodeSegment(string $source, bool $still, array $segment, string $path, array $design, bool $captions, array $canvas): void
    {
        $w = (int)$canvas['width'];
        $h = (int)$canvas['height'];
        $input = $still ? ['-loop', '1', '-framerate', '30'] : ['-ss', (string) ($segment['sourceInMs'] / 1000)];
        $focus = (int) ($segment['focus'] ?? 50);
        if (isset($segment['track']) && ($canvas['profile'] ?? 'vertical') === 'vertical') {
            $points = array_map('intval', $segment['track']);
            $focus = (string)$points[6];
            for ($i=5; $i>=0; $i--) {
                $delta = $points[$i+1] - $points[$i];
                $focus = 'if(lt(t,'.(($i+1)/2).'),'.$points[$i].'+('.$delta.')*(2*t-'.$i.'),'.$focus.')';
            }
        }
        $filters = $segment['fit'] === 'cover'
            ? "scale=$w:$h:force_original_aspect_ratio=increase,crop=$w:$h:'(iw-ow)*($focus)/100':(ih-oh)/2"
            : "scale=$w:$h:force_original_aspect_ratio=decrease,pad=$w:$h:(ow-iw)/2:(oh-ih)/2";
        $filters .= ',setsar=1,fps=30,format=yuv420p';
        if ($design && $still) {
            // Both the animated composition and the legacy loop take one source frame.
            $input = [];
            if (isset($segment['slot'])) {
                $design['layout']='inset';
                $design['zoom']=100;
            }
            $filters = $canvas['animation'] === CoverAnimation::VERSION && ($segment['effect'] ?? '') !== 'loop'
                ? CoverAnimation::filters($segment, $design, $w, $h)
                : $this->sleeveFilters($segment, $design, $w, $h);
            if ($canvas['animation'] && ($segment['effect'] ?? '') === 'framed') {
                $filters .= ',drawbox=x=iw*0.05:y=ih*0.05:w=iw*0.9:h=ih*0.9:color=white@0.85:t=5';
            }
        } elseif (($segment['effect'] ?? null) === 'zoom_slow') {
            // The accent frame distinguishes even a completely uniform cover or video.
            $filters .= ",zoompan=z='1+on*0.0015':x='iw/2-iw/zoom/2':y='ih/2-ih/zoom/2':d=1:s=1080x1920:fps=30,drawbox=color=0x45dcc2:t=16";
        }
        if (($segment['effect'] ?? null) === 'border') $filters .= ',drawbox=color=0x45dcc2:t=16';
        if ($captions) {
            $offset = $segment['startMs']/1000;
            $filters .= ",setpts=PTS-STARTPTS+$offset/TB,ass=captions.ass,setpts=PTS-STARTPTS,format=yuv420p";
        }
        $this->ffmpeg([
            ...$input, '-protocol_whitelist', 'file', '-i', $source,
            '-map', '0:V:0', '-an', '-vf', $filters, '-frames:v', (string) round($segment['durationMs'] * 30 / 1000),
            '-c:v', 'libx264', '-threads', '4', '-preset', 'veryfast', '-crf', '20', $path,
        ], dirname($path));
    }

    private function sleeveFilters(array $segment, array $design, int $w, int $h): string
    {
        $matte = match ($design['palette']) {
            'ink' => '101f3e', 'mint' => 'a2eed8', 'ice' => 'd8eaff', 'rose' => 'ffc5c3',
        };
        // Work at 2x in 4:4:4 to reduce rounding jitter during the slow pan.
        $dw = $w*2;
        $dh = $h*2;
        $iw = (int) ($dw*0.8);
        $ih = (int) ($dh*0.8);
        $base = match ($design['layout']) {
            'inset' => "scale=$iw:$ih:force_original_aspect_ratio=decrease",
            'fit' => "scale=$dw:$dh:force_original_aspect_ratio=decrease",
            'fill' => "crop='min(iw,ih*$w/$h)':'min(ih,iw*$h/$w)',scale=$dw:$dh",
        };
        $frames = (int) round($segment['durationMs'] * 30 / 1000);
        $alternate = ($segment['effect'] ?? null) === 'pull_back';
        // Previously approved timelines retain their original camera movement.
        [$from, $to] = match ($segment['startMs']) {
            0 => [$alternate ? 120 : 100, 108],
            default => [108, 118],
            12000 => [118, 100],
        };
        $zoom = (int) $design['zoom'];
        $progress = '(1-cos(PI*on/'.($frames - 1).'))/2';
        if ($segment['startMs'] >= 3000 && $segment['startMs'] < 12000) {
            $offset = (int)round(($segment['startMs'] - 3000) * 0.03);
            $progress = "(1-cos(PI*(on+$offset)/269))/2";
        }
        $scale = "$zoom*($from+($to-$from)*$progress)/10000";
        if (($segment['effect'] ?? '') === 'loop') $scale = '1+0.055*(1-cos(2*PI*on/179))';
        $filters = "$base,format=yuv444p,pad=$dw:$dh:(ow-iw)/2:(oh-ih)/2:color=0x$matte,setsar=1"
            .",zoompan=z='$scale':x='(iw-iw/zoom)/2':y='(ih-ih/zoom)/2':d=$frames:s={$w}x{$h}:fps=30,format=yuv420p";

        if (($segment['effect'] ?? null) === 'framed') {
            return $filters.',drawbox=x=iw*0.05:y=ih*0.05:w=iw*0.9:h=ih*0.9:color=white@0.85:t=5';
        }

        return $filters.($alternate ? ',drawbox=color=0x45dcc2:t=16,drawbox=x=16:y=16:w=iw-32:h=ih-32:color=0x101f3e:t=4' : '');
    }

    private function ffmpeg(array $args, ?string $directory = null): void
    {
        $process = Process::timeout(100);
        if ($directory) $process->path($directory);
        $process->run([config('media.ffmpeg'), '-nostdin', '-v', 'error', '-xerror', '-filter_threads', '2', ...$args])->throw();
    }

    public function validateExport(string $path, array $canvas, bool $loop): int
    {
        $probe = Process::timeout(30)->run([config('media.ffprobe'), '-v', 'error', '-show_streams', '-of', 'json', $path])->throw();
        $streams = array_column(json_decode($probe->output(), true, flags: JSON_THROW_ON_ERROR)['streams'], null, 'codec_type');
        $video = $streams['video'] ?? [];
        $audio = $streams['audio'] ?? [];
        $duration = (int) round(($video['duration'] ?? 0) * 1000);
        if ($duration !== ($loop ? 6000 : 15000)
            || ($loop ? isset($streams['audio']) : (abs(($audio['duration'] ?? 0) - 15) > 0.03 || ($audio['codec_name'] ?? null) !== 'aac'))
            || ($video['codec_name'] ?? null) !== 'h264'
            || $video['width'] !== $canvas['width'] || $video['height'] !== $canvas['height'] || $video['avg_frame_rate'] !== '30/1'
            || (int) ($video['nb_frames'] ?? 0) !== ($loop ? 180 : 450)) {
            throw new RuntimeException('Invalid Jackpot export streams or duration: '.json_encode([
                'durationMs'=>$duration,'fps'=>$video['avg_frame_rate']??null,'frames'=>$video['nb_frames']??null,
                'audioSeconds'=>$audio['duration']??null,
            ]));
        }
        return $duration;
    }
}
