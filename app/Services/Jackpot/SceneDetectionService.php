<?php

namespace App\Services\Jackpot;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Process;
use RuntimeException;

class SceneDetectionService
{
    /**
     * Detect scene boundaries in video using FFmpeg
     */
    public function detectScenes(int $assetId, float $threshold = 0.35): array
    {
        if (!is_finite($threshold) || $threshold < 0 || $threshold > 1) {
            throw new \InvalidArgumentException('Scene threshold must be between zero and one.');
        }
        $asset = DB::table('media_assets')->where('id', $assetId)->where('rights_consent', true)->first();
        if (!$asset || !str_starts_with($asset->mime_type, 'video/')) {
            throw new RuntimeException('Approved video is unavailable.');
        }

        $version = 'scene_v2:'.hash('sha256', json_encode([$asset->sha256, $threshold], JSON_THROW_ON_ERROR));
        $identity = ['asset_id' => $assetId, 'analysis_version' => $version];
        $read = function () use ($identity) {
            $raw = DB::table('asset_analyses')->where($identity)->value('shot_boundaries');
            // Return the same shape as a fresh analysis.
            return $raw === null ? null : array_map(
                fn ($point) => ['time_ms'=>$point['time_ms'], 'score'=>$point['score']],
                json_decode($raw, true, flags: JSON_THROW_ON_ERROR)
            );
        };
        $cached = $read();
        if ($cached !== null) return $cached;

        return Cache::lock("sleeve:analysis:$assetId:$version", 315)->block(305, function () use ($asset, $threshold, $identity, $read) {
            $cached = $read();
            if ($cached !== null) return $cached;

            $result = Process::timeout(300)->run([
                config('media.ffmpeg'), '-nostdin', '-hide_banner', '-protocol_whitelist', 'file',
                '-i', Storage::disk('local')->path($asset->object_key), '-map', '0:v:0', '-an',
                '-vf', "select='gt(scene,{$threshold})',showinfo", '-f', 'null', '-',
            ])->throw();
            preg_match_all('/pts_time:([\d.]+)/', $result->errorOutput(), $matches);
            $scenes = [['time_ms' => 0, 'score' => 1]];
            foreach ($matches[1] as $seconds) {
                $timeMs = (int) round((float) $seconds * 1000);
                if ($timeMs > 0) $scenes[] = ['time_ms' => $timeMs, 'score' => $threshold];
            }
            DB::table('asset_analyses')->insertOrIgnore($identity + [
                'shot_boundaries' => json_encode($scenes, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $scenes;
        });
    }

    /** Return the same bounded set for the storyboard and frame requests. */
    public static function storyboard(array $scenes, int $durationMs, int $limit = 32): array
    {
        $points = [];
        foreach ($scenes as $scene) {
            $ms = $scene['time_ms'];
            if ($ms + 3000 > $durationMs) break;
            if (!$points || $ms - end($points) >= 650) $points[] = $ms;
        }
        $last = count($points) - 1;
        if ($last < $limit) return $points;
        if ($limit <= 1) return array_slice($points, 0, max(0,$limit));

        return array_map(fn ($i) => $points[(int) round($last * $i / ($limit - 1))], range(0,$limit - 1));
    }

    /**
     * Extract keyframes at specific timestamps
     */
    public function extractKeyframes(int $assetId, array $timestampsMs): array
    {
        $asset = DB::table('media_assets')->where('id', $assetId)->first();
        
        if (!$asset) {
            throw new RuntimeException('Asset not found');
        }

        $videoPath = Storage::disk('local')->path($asset->object_key);
        $keyframes = [];

        foreach ($timestampsMs as $timeMs) {
            $seconds = $timeMs / 1000;
            $keyframeKey = sprintf(
                'keyframes/%s/%d.jpg',
                $asset->sha256,
                $timeMs
            );

            // Check if keyframe already exists
            if (Storage::disk('local')->exists($keyframeKey)) {
                $keyframes[$timeMs] = $keyframeKey;
                continue;
            }

            $tempPath = sys_get_temp_dir() . '/' . uniqid('keyframe_') . '.jpg';

            // Extract single frame
            $result = Process::run([
                config('media.ffmpeg'),
                '-ss', (string) $seconds,
                '-i', $videoPath,
                '-frames:v', '1',
                '-q:v', '2',
                '-y',
                $tempPath
            ]);

            if ($result->successful() && file_exists($tempPath)) {
                Storage::disk('local')->put($keyframeKey, file_get_contents($tempPath));
                $keyframes[$timeMs] = $keyframeKey;
                unlink($tempPath);
            }
        }

        return $keyframes;
    }
}
