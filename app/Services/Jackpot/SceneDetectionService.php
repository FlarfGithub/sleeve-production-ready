<?php

namespace App\Services\Jackpot;

use Illuminate\Support\Facades\DB;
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
        $asset = DB::table('media_assets')->where('id', $assetId)->first();
        
        if (!$asset || !str_starts_with($asset->mime_type, 'video/')) {
            throw new RuntimeException('Asset is not a video');
        }

        // Check for cached analysis
        $cached = DB::table('asset_analyses')
            ->where('asset_id', $assetId)
            ->where('analysis_version', 'scene_v1')
            ->first();

        if ($cached) {
            return json_decode($cached->shot_boundaries, true);
        }

        $videoPath = Storage::disk('local')->path($asset->object_key);

        // Use FFmpeg scene detection
        $result = Process::timeout(300)->run([
            config('media.ffmpeg'),
            '-i', $videoPath,
            '-vf', "select='gt(scene,{$threshold})',showinfo",
            '-f', 'null',
            '-'
        ]);

        // Parse showinfo output for pts_time
        $scenes = [];
        $output = $result->errorOutput(); // showinfo writes to stderr
        
        preg_match_all('/pts_time:([\d.]+)/', $output, $matches);
        
        foreach ($matches[1] ?? [] as $timeSeconds) {
            $timeMs = (int) round($timeSeconds * 1000);
            $scenes[] = [
                'time_ms' => $timeMs,
                'score' => $threshold,
            ];
        }

        // Always include start
        array_unshift($scenes, ['time_ms' => 0, 'score' => 1.0]);

        // Store analysis
        DB::table('asset_analyses')->insert([
            'asset_id' => $assetId,
            'analysis_version' => 'scene_v1',
            'shot_boundaries' => json_encode($scenes),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $scenes;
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
