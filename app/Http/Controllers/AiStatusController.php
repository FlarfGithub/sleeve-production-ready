<?php

namespace App\Http\Controllers;

use App\Services\Ai\AiProviderManager;
use Illuminate\Http\Request;

class AiStatusController extends Controller
{
    public function __construct(
        private AiProviderManager $aiManager
    ) {}

    /**
     * Get AI provider status and usage statistics
     */
    public function status()
    {
        $stats = $this->aiManager->getUsageStats();

        return response()->json([
            'mode' => $stats['mode'],
            'providers' => [
                'groq' => [
                    'enabled' => $stats['providers_status']['groq'],
                    'feature' => 'Speech-to-Text',
                    'model' => config('sleeve-ai.groq.model'),
                    'calls' => $stats['costs']['groq']['calls'] ?? 0,
                    'cost' => $stats['costs']['groq']['cost'] ?? 0,
                    'rate_limit_remaining' => $stats['rate_limits']['groq'] ?? 0,
                ],
                'gemini' => [
                    'enabled' => $stats['providers_status']['gemini'],
                    'feature' => 'Editorial Planning',
                    'model' => config('sleeve-ai.gemini.model'),
                    'calls' => $stats['costs']['gemini']['calls'] ?? 0,
                    'cost' => $stats['costs']['gemini']['cost'] ?? 0,
                    'rate_limit_remaining' => $stats['rate_limits']['gemini'] ?? 0,
                ],
                'fal' => [
                    'enabled' => $stats['providers_status']['fal'],
                    'feature' => 'Image Generation & Video Analysis',
                    'model' => config('sleeve-ai.fal.editorial_model'),
                    'calls' => $stats['costs']['fal']['calls'] ?? 0,
                    'cost' => $stats['costs']['fal']['cost'] ?? 0,
                    'rate_limit_remaining' => $stats['rate_limits']['fal'] ?? 0,
                ],
            ],
            'total_cost' => $stats['total_cost'],
            'currency' => config('sleeve-ai.cost_tracking.currency'),
            'features' => config('sleeve-ai.features'),
        ]);
    }

    /**
     * Test AI providers connectivity
     */
    public function test(Request $request)
    {
        $provider = $request->input('provider', 'all');
        $results = [];

        if ($provider === 'all' || $provider === 'groq') {
            $results['groq'] = $this->testGroq();
        }

        if ($provider === 'all' || $provider === 'gemini') {
            $results['gemini'] = $this->testGemini();
        }

        if ($provider === 'all' || $provider === 'fal') {
            $results['fal'] = $this->testFal();
        }

        return response()->json([
            'tests' => $results,
            'mode' => config('sleeve-ai.mode'),
        ]);
    }

    /**
     * Reset usage statistics (admin only)
     */
    public function reset()
    {
        $this->aiManager->resetUsageStats();

        return response()->json([
            'message' => 'AI usage statistics reset successfully',
        ]);
    }

    // Private test methods

    private function testGroq(): array
    {
        if (!config('sleeve-ai.groq.enabled')) {
            return [
                'status' => 'disabled',
                'message' => 'Groq is not configured',
            ];
        }

        try {
            // Simple connectivity test
            $testPath = storage_path('app/test-audio.mp3');

            if (!file_exists($testPath)) {
                return [
                    'status' => 'skipped',
                    'message' => 'Test audio file not found',
                ];
            }

            $result = $this->aiManager->transcribe($testPath);

            return [
                'status' => 'success',
                'message' => 'Groq is working',
                'sample_result' => [
                    'text_length' => strlen($result['text'] ?? ''),
                    'has_words' => count($result['words'] ?? []) > 0,
                ],
            ];
        } catch (\Exception $e) {
            return [
                'status' => 'error',
                'message' => $e->getMessage(),
            ];
        }
    }

    private function testGemini(): array
    {
        if (!config('sleeve-ai.gemini.enabled')) {
            return [
                'status' => 'disabled',
                'message' => 'Gemini is not configured',
            ];
        }

        try {
            $result = $this->aiManager->suggestHooks(
                [
                    'title' => 'Test Song',
                    'artist' => 'Test Artist',
                    'assets' => [],
                ],
                [],
                'This is a test'
            );

            return [
                'status' => 'success',
                'message' => 'Gemini is working',
                'sample_result' => [
                    'has_hooks' => isset($result['hooks']),
                    'has_captions' => isset($result['captions']),
                ],
            ];
        } catch (\Exception $e) {
            return [
                'status' => 'error',
                'message' => $e->getMessage(),
            ];
        }
    }

    private function testFal(): array
    {
        if (!config('sleeve-ai.fal.enabled') && config('sleeve-ai.mode') !== 'mock') {
            return [
                'status' => 'disabled',
                'message' => 'Fal is not configured',
            ];
        }

        try {
            $result = $this->aiManager->submitFalOperation('plan', [
                'prompt' => 'Test editorial planning',
            ]);

            return [
                'status' => 'success',
                'message' => 'Fal is working',
                'sample_result' => [
                    'provider' => $result['provider'],
                    'request_id' => $result['requestId'],
                    'status' => $result['status'],
                ],
            ];
        } catch (\Exception $e) {
            return [
                'status' => 'error',
                'message' => $e->getMessage(),
            ];
        }
    }
}
