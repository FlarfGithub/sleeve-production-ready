<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class GroqProvider
{
    private string $apiKey;
    private string $model;
    private string $baseUrl = 'https://api.groq.com/openai/v1';

    public function __construct()
    {
        $this->apiKey = (string) config('services.groq.api_key');
        $this->model = (string) config('services.groq.stt_model', 'whisper-large-v3-turbo');
        $this->baseUrl = rtrim((string) config('services.groq.base_url', $this->baseUrl), '/');
    }

    /**
     * Transcribe audio with word-level timestamps
     */
    public function transcribe(string $audioPath, ?string $language = null): array
    {
        if (empty($this->apiKey)) {
            throw new RuntimeException('Groq API key not configured');
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($audioPath);
        $filename = match ($mime) {
            'audio/mpeg' => 'clip.mp3',
            'audio/wav', 'audio/x-wav' => 'clip.wav',
            default => basename($audioPath),
        };
        $fields = [
            'model' => $this->model,
            'response_format' => 'verbose_json',
            ['name' => 'timestamp_granularities[]', 'contents' => 'word'],
            ['name' => 'timestamp_granularities[]', 'contents' => 'segment'],
        ];
        if ($language !== null) {
            $fields['language'] = $language;
        }
        $response = Http::connectTimeout(10)->timeout(120)->withoutRedirecting()
            ->withToken($this->apiKey)
            ->attach('file', file_get_contents($audioPath), $filename)
            ->post("{$this->baseUrl}/audio/transcriptions", $fields);

        if (!$response->successful()) {
            throw new RuntimeException(
                "Groq API error: {$response->status()}"
            );
        }

        $data = $response->json();

        return [
            'text' => $data['text'] ?? '',
            'language' => $data['language'] ?? null,
            'duration' => $data['duration'] ?? null,
            'words' => $data['words'] ?? [],
            'segments' => $data['segments'] ?? [],
        ];
    }

    /**
     * Extract speech segments with timing from audio asset
     */
    public function extractSpeechTimings(int $assetId): array
    {
        $asset = \DB::table('media_assets')->where('id', $assetId)->first();
        
        if (!$asset) {
            throw new RuntimeException("Asset {$assetId} not found");
        }

        // Check cache
        $cached = \DB::table('asset_analyses')
            ->where('asset_id', $assetId)
            ->where('analysis_version', 'speech_v1')
            ->first();

        if ($cached) {
            return json_decode($cached->speech_data, true);
        }

        // Download audio file
        $audioPath = Storage::disk('local')->path($asset->object_key);
        
        if (!file_exists($audioPath)) {
            throw new RuntimeException("Audio file not found: {$audioPath}");
        }

        // Transcribe
        $result = $this->transcribe($audioPath);

        // Store in cache
        \DB::table('asset_analyses')->insert([
            'asset_id' => $assetId,
            'analysis_version' => 'speech_v1',
            'speech_data' => json_encode($result),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $result;
    }
}
