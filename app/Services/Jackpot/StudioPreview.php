<?php

namespace App\Services\Jackpot;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class StudioPreview
{
    // Include the maximum beat-aligned shot length. Never use preview derivatives for the final encode.
    public function path(object $asset, int $ms, bool $frame): string
    {
        $disk = Storage::disk('local');
        $ext = $frame ? 'jpg' : 'mp4';
        $key = "jackpot-preview/v2/{$asset->artist_id}/{$asset->sha256}/$ms.$ext";
        if ($disk->exists($key)) return $disk->path($key);

        return Cache::lock('studio-preview:'.$key, 45)->block(15, function () use ($asset, $ms, $disk, $key, $frame, $ext) {
            if ($disk->exists($key)) return $disk->path($key);
            $path = $disk->path($key);
            $disk->makeDirectory(dirname($key));
            $temp = $path.'.'.bin2hex(random_bytes(8)).'.'.$ext;
            $output = $frame
                ? ['-vf','scale=192:192:force_original_aspect_ratio=decrease','-frames:v','1','-q:v','4']
                : ['-t','3.8','-vf','scale=800:800:force_original_aspect_ratio=decrease:force_divisible_by=2,fps=30,format=yuv420p',
                    '-c:v','libx264','-preset','veryfast','-crf','23','-movflags','+faststart'];
            try {
                Process::timeout(30)->run([
                    config('media.ffmpeg'), '-nostdin','-v','error','-ss',(string)($ms/1000),
                    '-protocol_whitelist','file','-i',$disk->path($asset->object_key),
                    '-map','0:V:0','-an','-map_metadata','-1','-threads','2',...$output,$temp,
                ])->throw();
                if (!is_file($temp) || !filesize($temp) || !rename($temp, $path)) {
                    throw new RuntimeException('Preview unavailable.');
                }
                return $path;
            } finally {
                if (is_file($temp)) unlink($temp);
            }
        });
    }
}
