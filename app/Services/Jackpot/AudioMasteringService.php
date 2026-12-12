<?php

namespace App\Services\Jackpot;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Process;
use RuntimeException;

class AudioMasteringService
{
    /**
     * Normalize audio to -14 LUFS using FFmpeg loudnorm
     */
    public function normalize(int $assetId, float $targetLufs = -14.0, float $truePeakDb = -1.0): array
    {
        $asset = DB::table('media_assets')->where('id', $assetId)->first();
        
        if (!$asset || !str_starts_with($asset->mime_type, 'audio/')) {
            throw new RuntimeException('Asset is not audio');
        }

        $sourcePath = Storage::disk('local')->path($asset->object_key);
        
        // Two-pass loudnorm: first pass analyzes
        $firstPassResult = Process::run([
            config('media.ffmpeg'),
            '-i', $sourcePath,
            '-af', sprintf('loudnorm=I=%s:TP=%s:print_format=json', $targetLufs, $truePeakDb),
            '-f', 'null',
            '-'
        ]);

        // Parse JSON output from first pass
        $output = $firstPassResult->errorOutput();
        $jsonStart = strrpos($output, '{');
        
        if ($jsonStart === false) {
            throw new RuntimeException('Could not parse loudnorm output');
        }

        $jsonData = substr($output, $jsonStart);
        $analysis = json_decode($jsonData, true);

        if (!$analysis || !isset($analysis['input_i'])) {
            throw new RuntimeException('Invalid loudnorm analysis data');
        }

        // Second pass: apply normalization
        $normalizedKey = str_replace('.', '_normalized.', $asset->object_key);
        $normalizedPath = Storage::disk('local')->path($normalizedKey);

        $secondPassResult = Process::run([
            config('media.ffmpeg'),
            '-i', $sourcePath,
            '-af', sprintf(
                'loudnorm=I=%s:TP=%s:measured_I=%s:measured_LRA=%s:measured_TP=%s:measured_thresh=%s:offset=%s:linear=true',
                $targetLufs,
                $truePeakDb,
                $analysis['input_i'],
                $analysis['input_lra'],
                $analysis['input_tp'],
                $analysis['input_thresh'],
                $analysis['target_offset']
            ),
            '-ar', '44100',
            '-y',
            $normalizedPath
        ]);

        if (!$secondPassResult->successful()) {
            throw new RuntimeException('Normalization failed: ' . $secondPassResult->errorOutput());
        }

        return [
            'normalized_key' => $normalizedKey,
            'analysis' => $analysis,
            'target_lufs' => $targetLufs,
            'target_peak' => $truePeakDb,
        ];
    }

    /**
     * Extract audio from video
     */
    public function extractAudio(int $videoAssetId): string
    {
        $asset = DB::table('media_assets')->where('id', $videoAssetId)->first();
        
        if (!$asset || !str_starts_with($asset->mime_type, 'video/')) {
            throw new RuntimeException('Asset is not video');
        }

        $videoPath = Storage::disk('local')->path($asset->object_key);
        $audioKey = preg_replace('/\.(mp4|mov|avi)$/i', '_audio.mp3', $asset->object_key);
        $audioPath = Storage::disk('local')->path($audioKey);

        $result = Process::run([
            config('media.ffmpeg'),
            '-i', $videoPath,
            '-vn',
            '-acodec', 'libmp3lame',
            '-q:a', '2',
            '-y',
            $audioPath
        ]);

        if (!$result->successful()) {
            throw new RuntimeException('Audio extraction failed: ' . $result->errorOutput());
        }

        return $audioKey;
    }
}
