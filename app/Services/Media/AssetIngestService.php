<?php

namespace App\Services\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AssetIngestService
{
    private const ALLOWED_MIME_TYPES = [
        'audio/mpeg', 'audio/wav', 'audio/x-wav', 'audio/wave',
        'video/mp4', 'video/quicktime', 'video/x-msvideo',
        'image/png', 'image/jpeg', 'image/jpg',
    ];

    private const MAX_FILE_SIZE = 500 * 1024 * 1024; // Workspace uploads have a separate controller limit.

    /**
     * Ingest a media file and create asset record
     */
    public function ingest(
        UploadedFile $file,
        int $artistId,
        ?int $releaseId,
        string $role,
        bool $rightsConsent = false,
        ?int $artistAssetLimit = null,
    ): array {
        // Validate
        if ($file->getSize() > self::MAX_FILE_SIZE) {
            throw new RuntimeException('File exceeds maximum size of 500MB');
        }

        $mimeType = $file->getMimeType();
        if (!in_array($mimeType, self::ALLOWED_MIME_TYPES, true) || !$rightsConsent || (in_array($role, ['master','voice_note','early_demo','stem','instrumental'], true) && !str_starts_with($mimeType, 'audio/')) || (in_array($role,['cover','mockup'],true) && !str_starts_with($mimeType, 'image/'))) {
            throw new RuntimeException("Unsupported MIME type: {$mimeType}");
        }

        if (in_array($role, ['music_video', 'bts', 'phone_clip'], true) && !str_starts_with($mimeType, 'video/')) {
            throw new RuntimeException('Video required.');
        }

        // Calculate SHA-256
        $hash = hash_file('sha256', $file->getRealPath());
        if ($hash === false) throw new RuntimeException('Could not read the uploaded file.');

        // Check if asset already exists
        $existing = DB::table('media_assets')->where('artist_id', $artistId)->where('release_id', $releaseId)->where('role', $role)->where('sha256', $hash)->first();
        if ($existing) {
            if (!$existing->rights_consent) {
                throw ValidationException::withMessages(['file' => 'Drepturile acestui fișier au fost retrase. Este necesară o reaprobare explicită.']);
            }
            $disk = Storage::disk('local');
            $storedHash = $disk->fileExists($existing->object_key)
                ? @hash_file('sha256', $disk->path($existing->object_key)) : false;
            if ($storedHash === false || !hash_equals($hash, $storedHash)) {
                $this->store($file, $existing->object_key);
            }
            return [
                'asset_id' => $existing->id,
                'existed' => true,
                'object_key' => $existing->object_key,
                'metadata' => ['duration_ms' => $existing->duration_ms, 'width' => $existing->width, 'height' => $existing->height],
            ];
        }
        if ($artistAssetLimit !== null && DB::table('media_assets')->where('artist_id', $artistId)->count() >= $artistAssetLimit) {
            throw ValidationException::withMessages(['file' => 'Limita de fișiere a artistului a fost atinsă.']);
        }

        // Extract metadata with ffprobe
        $metadata = $this->extractMetadata($file->getRealPath());
        if ($role === 'master' && (($metadata['duration_ms'] ?? 0) < 15000 || ($metadata['duration_ms'] ?? 0) > 3600000 || empty($metadata['has_audio']))) {
            throw ValidationException::withMessages(['file' => 'Masterul trebuie să conțină audio și să aibă între 15 secunde și o oră.']);
        }
        if (in_array($role,['cover','mockup'],true) && (empty($metadata['width']) || empty($metadata['height']) || $metadata['width'] > 6000 || $metadata['height'] > 6000)) {
            throw ValidationException::withMessages(['file' => 'Coperta trebuie să aibă cel mult 6000 pixeli pe fiecare latură.']);
        }

        if (in_array($role, ['voice_note','early_demo','stem','instrumental'], true) && (empty($metadata['has_audio'])
            || ($metadata['duration_ms'] ?? 0) < 3000 || $metadata['duration_ms'] > 3600000)) {
            throw ValidationException::withMessages(['file' => 'Use a recording between three seconds and one hour.']);
        }
        if (in_array($role, ['music_video','bts','phone_clip','ai_insert'], true) && (!in_array($mimeType, ['video/mp4', 'video/quicktime'], true)
            || ($metadata['video_duration_ms'] ?? 0) < 3000 || empty($metadata['width']) || empty($metadata['height']))) {
            throw ValidationException::withMessages(['file' => 'Alege un MP4 sau MOV cu minimum trei secunde de imagine.']);
        }
        if (in_array($role, ['music_video','bts','phone_clip','ai_insert'], true)) $metadata['duration_ms'] = $metadata['video_duration_ms'];

        // Generate object key
        $extension = $this->guessExtension($mimeType);
        $objectKey = sprintf(
            'assets/%d/%d/%s/%s.%s',
            $artistId,
            $releaseId ?? 0,
            $role,
            $hash,
            $extension
        );

        $this->store($file, $objectKey);
        try {
            $assetId = DB::table('media_assets')->insertGetId([
                'artist_id' => $artistId,
                'release_id' => $releaseId,
                'role' => $role,
                'sha256' => $hash,
                'object_key' => $objectKey,
                'mime_type' => $mimeType,
                'duration_ms' => $metadata['duration_ms'] ?? null,
                'width' => $metadata['width'] ?? null,
                'height' => $metadata['height'] ?? null,
                'orientation' => $metadata['orientation'] ?? null,
                'fps' => $metadata['fps'] ?? null,
                'codec' => $metadata['codec'] ?? null,
                'language' => $metadata['language'] ?? null,
                'rights_consent' => $rightsConsent,
                'revision' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($objectKey);
            throw $error;
        }

        return [
            'asset_id' => $assetId,
            'existed' => false,
            'object_key' => $objectKey,
            'metadata' => $metadata,
        ];
    }

    private function store(UploadedFile $file, string $key): void
    {
        $disk = Storage::disk('local');
        $temporary = dirname($key).'/.upload-'.Str::uuid();
        try {
            if (!$disk->putFileAs(dirname($temporary), $file, basename($temporary), 'private')
                || !$disk->move($temporary, $key)) {
                throw new RuntimeException('Storage unavailable');
            }
        } finally {
            $disk->delete($temporary);
        }
    }

    /**
     * Extract metadata using ffprobe
     */
    public function extractMetadata(string $filePath): array
    {
        $result = Process::timeout(15)->run([
            config('media.ffprobe'), '-protocol_whitelist', 'file', '-max_alloc', '134217728',
            '-v', 'error',
            '-show_streams',
            '-show_format',
            '-of', 'json',
            $filePath
        ]);

        if (!$result->successful()) {
            throw new RuntimeException('FFprobe failed: ' . $result->errorOutput());
        }

        $data = json_decode($result->output(), true);
        
        $metadata = [];

        // Extract format info
        if (isset($data['format']['duration'])) {
            $metadata['duration_ms'] = (int) round($data['format']['duration'] * 1000);
        }

        // Find video and audio streams
        $videoStream = null;
        $audioStream = null;

        foreach ($data['streams'] ?? [] as $stream) {
            if ($stream['codec_type'] === 'video' && !$videoStream && empty($stream['disposition']['attached_pic'])) {
                $videoStream = $stream;
            }
            if ($stream['codec_type'] === 'audio' && !$audioStream) {
                $audioStream = $stream;
            }
        }

        // Video metadata
        if ($videoStream) {
            $metadata['width'] = $videoStream['width'] ?? null;
            $metadata['height'] = $videoStream['height'] ?? null;
            $metadata['codec'] = $videoStream['codec_name'] ?? null;
            if (is_numeric($videoStream['duration'] ?? null)) {
                $metadata['video_duration_ms'] = (int) round((float) $videoStream['duration'] * 1000);
            }

            if (isset($videoStream['r_frame_rate'])) {
                // Parse "30/1" or "30000/1001" format
                $parts = explode('/', $videoStream['r_frame_rate']);
                if (count($parts) === 2 && $parts[1] > 0) {
                    $metadata['fps'] = round($parts[0] / $parts[1], 3);
                }
            }

            // Determine orientation
            $width = $metadata['width'] ?? 0;
            $height = $metadata['height'] ?? 0;
            if ($width && $height) {
                if ($height > $width) {
                    $metadata['orientation'] = 'portrait';
                } elseif ($width > $height) {
                    $metadata['orientation'] = 'landscape';
                } else {
                    $metadata['orientation'] = 'square';
                }
            }
        }

        // Audio metadata
        $metadata['has_audio'] = $audioStream !== null;
        if ($audioStream && !$videoStream) {
            $metadata['codec'] = $audioStream['codec_name'] ?? null;
        }

        return $metadata;
    }

    /**
     * Generate proxy for video analysis (540p)
     */
    public function generateProxy(int $assetId): ?string
    {
        $asset = DB::table('media_assets')->where('id', $assetId)->first();
        if (!$asset || !str_starts_with($asset->mime_type, 'video/')) {
            return null;
        }

        $sourcePath = Storage::disk('local')->path($asset->object_key);
        $proxyKey = str_replace('.', '_proxy.', $asset->object_key);
        $proxyPath = Storage::disk('local')->path($proxyKey);

        // Generate 540p proxy with FFmpeg
        $result = Process::run([
            config('media.ffmpeg'),
            '-i', $sourcePath,
            '-vf', 'scale=-2:540',
            '-c:v', 'libx264',
            '-preset', 'fast',
            '-crf', '23',
            '-c:a', 'aac',
            '-b:a', '128k',
            '-movflags', '+faststart',
            '-y',
            $proxyPath
        ]);

        if (!$result->successful()) {
            throw new RuntimeException('Proxy generation failed: ' . $result->errorOutput());
        }

        return $proxyKey;
    }

    private function guessExtension(string $mimeType): string
    {
        return match ($mimeType) {
            'audio/mpeg' => 'mp3',
            'audio/wav', 'audio/x-wav', 'audio/wave' => 'wav',
            'video/mp4' => 'mp4',
            'video/quicktime' => 'mov',
            'video/x-msvideo' => 'avi',
            'image/png' => 'png',
            'image/jpeg', 'image/jpg' => 'jpg',
            default => 'bin',
        };
    }
}
