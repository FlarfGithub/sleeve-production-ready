<?php

namespace App\Services\Jackpot;

use App\Services\Ai\GeminiProvider;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class EditorialPlannerService
{
    private GeminiProvider $gemini;

    public function __construct(GeminiProvider $gemini)
    {
        $this->gemini = $gemini;
    }

    /**
     * Generate AI-powered hook suggestions for a release
     */
    public function planHooks(int $releaseId, string $recipeType = 'moving_sleeve'): array
    {
        // Check if we're in mock mode
        if (env('SLEEVE_AI_MODE') === 'mock') {
            return $this->mockHookSuggestions($releaseId, $recipeType);
        }

        // Get release and assets
        $release = DB::table('releases')
            ->join('artists', 'releases.artist_id', '=', 'artists.id')
            ->where('releases.id', $releaseId)
            ->select('releases.*', 'artists.name as artist_name')
            ->first();

        if (!$release) {
            throw new RuntimeException("Release {$releaseId} not found");
        }

        $assets = DB::table('media_assets')
            ->where('release_id', $releaseId)
            ->get()
            ->map(fn($a) => [
                'id' => $a->id,
                'role' => $a->role,
                'duration_ms' => $a->duration_ms,
                'width' => $a->width,
                'height' => $a->height,
            ])
            ->toArray();

        // Get scene detections for video assets
        $scenes = [];
        foreach ($assets as $asset) {
            if ($asset['width']) { // is video
                $sceneDetection = new SceneDetectionService();
                try {
                    $assetScenes = $sceneDetection->detectScenes($asset['id']);
                    $scenes = array_merge($scenes, $assetScenes);
                } catch (\Exception $e) {
                    // Continue without scene detection
                }
            }
        }

        // Build asset data for Gemini
        $assetData = [
            'title' => $release->title,
            'artist' => $release->artist_name,
            'assets' => $assets,
        ];

        // Call Gemini for suggestions
        try {
            $result = $this->gemini->suggestHooks($assetData, $scenes);
            
            // Log provider request
            DB::table('provider_requests')->insert([
                'provider' => 'gemini',
                'model' => env('GEMINI_MODEL'),
                'operation' => 'editorial_planning',
                'status' => 'completed',
                'request_data' => json_encode(['release_id' => $releaseId]),
                'response_data' => json_encode($result['json']),
                'cost_estimate' => $this->estimateGeminiCost($result['usage'] ?? []),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $result['json'];

        } catch (\Exception $e) {
            // Log failed request
            DB::table('provider_requests')->insert([
                'provider' => 'gemini',
                'model' => env('GEMINI_MODEL'),
                'operation' => 'editorial_planning',
                'status' => 'failed',
                'request_data' => json_encode(['release_id' => $releaseId]),
                'response_data' => json_encode(['error' => $e->getMessage()]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Fallback to mock
            return $this->mockHookSuggestions($releaseId, $recipeType);
        }
    }

    /**
     * Mock hook suggestions for offline/testing
     */
    private function mockHookSuggestions(int $releaseId, string $recipeType): array
    {
        // Get assets to reference real IDs
        $assets = DB::table('media_assets')
            ->where('release_id', $releaseId)
            ->get();

        $masterAsset = $assets->firstWhere('role', 'master');
        $coverAsset = $assets->firstWhere('role', 'cover');
        $videoAsset = $assets->firstWhere('role', 'music_video');

        $hooks = [];

        // Generate mock hooks based on available assets
        if ($coverAsset) {
            $hooks[] = [
                'assetId' => $coverAsset->id,
                'timeMs' => 0,
                'description' => 'Cover reveal with title',
                'score' => 0.85,
                'reason' => 'Strong brand consistency and clear visual identity',
            ];
        }

        if ($videoAsset) {
            $hooks[] = [
                'assetId' => $videoAsset->id,
                'timeMs' => 38000,
                'description' => 'Opening scene at intro',
                'score' => 0.78,
                'reason' => 'Natural video beginning with good composition',
            ];

            $hooks[] = [
                'assetId' => $videoAsset->id,
                'timeMs' => 45000,
                'description' => 'Peak moment reveal',
                'score' => 0.82,
                'reason' => 'High energy visual aligned with chorus',
            ];
        }

        $captions = [
            [
                'text' => 'Listen now',
                'startMs' => 500,
                'endMs' => 2500,
            ],
        ];

        return [
            'hooks' => $hooks,
            'captions' => $captions,
            'mode' => 'mock',
        ];
    }

    /**
     * Estimate Gemini API cost from usage metadata
     */
    private function estimateGeminiCost(array $usage): float
    {
        $inputTokens = $usage['promptTokenCount'] ?? 0;
        $outputTokens = $usage['candidatesTokenCount'] ?? 0;

        // Pricing: $0.30/M input, $2.50/M output
        $inputCost = ($inputTokens / 1_000_000) * 0.30;
        $outputCost = ($outputTokens / 1_000_000) * 2.50;

        return round($inputCost + $outputCost, 6);
    }
}
