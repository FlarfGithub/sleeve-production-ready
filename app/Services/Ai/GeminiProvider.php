<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiProvider
{
    private string $apiKey;
    private string $model;
    private string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta';

    public function __construct()
    {
        $this->apiKey = (string) config('services.gemini.api_key');
        $this->model = (string) config('services.gemini.model', 'gemini-3.5-flash-lite');
        $this->baseUrl = rtrim((string) config('services.gemini.base_url', $this->baseUrl), '/');
    }

    /**
     * Generate content with structured output
     */
    public function generateContent(array $contents, ?array $schema = null, ?int $maxTokens = null): array
    {
        if (empty($this->apiKey)) {
            throw new RuntimeException('Gemini API key not configured');
        }

        $url = sprintf(
            '%s/models/%s:generateContent',
            $this->baseUrl,
            rawurlencode($this->model)
        );

        $payload = [
            'contents' => $contents,
        ];

        // Add schema constraint if provided
        if ($schema) {
            $payload['generationConfig'] = [
                'responseMimeType' => 'application/json',
                'responseSchema' => $schema,
            ];
        }

        if ($maxTokens !== null) {
            $payload['generationConfig']['maxOutputTokens'] = $maxTokens;
        }
        $response = Http::connectTimeout(10)->timeout(60)->withoutRedirecting()
            ->withHeaders(['x-goog-api-key' => $this->apiKey])
            ->post($url, $payload);

        if (!$response->successful()) {
            throw new RuntimeException(
                "Gemini API error: {$response->status()}"
            );
        }

        $data = $response->json();

        // Extract text from response
        $candidate = $data['candidates'][0] ?? null;
        if (!is_array($candidate) || ($candidate['finishReason'] ?? 'STOP') !== 'STOP') {
            throw new RuntimeException('Gemini did not complete the response');
        }

        $parts = $candidate['content']['parts'] ?? null;
        if (!is_array($parts)) {
            throw new RuntimeException('Invalid Gemini response parts');
        }
        $content = '';
        foreach ($parts as $part) {
            if (is_array($part) && empty($part['thought']) && is_string($part['text'] ?? null)) {
                $content .= $part['text'];
            }
        }
        if (trim($content) === '') {
            throw new RuntimeException('No visible text in Gemini response');
        }

        return [
            'text' => $content,
            'json' => $schema ? json_decode($content, true, flags: JSON_THROW_ON_ERROR) : null,
            'usage' => $data['usageMetadata'] ?? null,
        ];
    }

    /**
     * Generate editorial suggestions for Jackpot
     */
    public function suggestHooks(array $assetData, array $scenes, string $artistBrief = ''): array
    {
        $prompt = $this->buildEditorialPrompt($assetData, $scenes, $artistBrief);
        
        $schema = [
            'type' => 'object',
            'properties' => [
                'hooks' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'assetId' => ['type' => 'integer'],
                            'timeMs' => ['type' => 'integer'],
                            'description' => ['type' => 'string'],
                            'score' => ['type' => 'number'],
                            'reason' => ['type' => 'string'],
                        ],
                        'required' => ['assetId', 'timeMs', 'description', 'score'],
                    ],
                ],
                'captions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'text' => ['type' => 'string'],
                            'startMs' => ['type' => 'integer'],
                            'endMs' => ['type' => 'integer'],
                        ],
                        'required' => ['text', 'startMs', 'endMs'],
                    ],
                ],
            ],
            'required' => ['hooks', 'captions'],
        ];

        $contents = [
            [
                'role' => 'user',
                'parts' => [
                    ['text' => $prompt],
                ],
            ],
        ];

        return $this->generateContent($contents, $schema);
    }

    private function buildEditorialPrompt(array $assetData, array $scenes, string $artistBrief): string
    {
        $prompt = "You are a creative director selecting the best opening hooks for vertical music videos (9:16).\n\n";
        $prompt .= "Release: {$assetData['title']} by {$assetData['artist']}\n";
        
        if ($artistBrief) {
            $prompt .= "Artist brief: {$artistBrief}\n";
        }

        $prompt .= "\nAvailable assets:\n";
        foreach ($assetData['assets'] as $asset) {
            $prompt .= "- Asset ID {$asset['id']}: {$asset['role']}, duration {$asset['duration_ms']}ms\n";
        }

        $prompt .= "\nDetected scenes:\n";
        foreach ($scenes as $scene) {
            $prompt .= "- {$scene['time_ms']}ms (score {$scene['score']})\n";
        }

        $prompt .= "\nTask: Suggest 3-5 compelling opening hooks (0-3000ms) that would grab attention in the first 3 seconds.\n";
        $prompt .= "Requirements:\n";
        $prompt .= "- Use only the provided asset IDs and time ranges\n";
        $prompt .= "- Score based on: 30% musical moment relevance, 25% visual clarity, 20% narrative contrast, 15% brand fit, 10% caption viability\n";
        $prompt .= "- Provide short captions (3-5 words) that could overlay the hook\n";
        $prompt .= "- Do not invent facts or timings not in the source data\n";

        return $prompt;
    }
}
