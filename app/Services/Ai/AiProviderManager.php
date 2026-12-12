<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Centralized AI Provider Manager
 * Handles provider selection, fallback, cost tracking, and rate limiting
 */
class AiProviderManager
{
    private const COST_CACHE_KEY = 'ai_costs';
    private const RATE_LIMIT_PREFIX = 'ai_rate_limit:';

    /**
     * Get speech transcription with automatic fallback
     */
    public function transcribe(string $audioPath, ?string $language = null): array
    {
        // Check if feature is enabled
        if (!config('sleeve-ai.features.speech_to_text')) {
            throw new RuntimeException('Speech-to-text feature is disabled');
        }

        // Check rate limit
        $this->checkRateLimit('groq');

        // Try Groq if enabled
        if (config('sleeve-ai.groq.enabled')) {
            try {
                $groq = app(GroqProvider::class);
                $result = $groq->transcribe($audioPath, $language);

                $this->trackCost('groq', 'transcribe', $result['duration'] ?? 0);
                $this->incrementRateLimit('groq');

                return $result;
            } catch (\Exception $e) {
                Log::warning('Groq transcription failed', [
                    'error' => $e->getMessage(),
                    'audio_path' => $audioPath,
                ]);
            }
        }

        // Fallback to mock or cached result
        return $this->handleFallback('transcribe', [
            'text' => '',
            'language' => $language,
            'duration' => 0,
            'words' => [],
            'segments' => [],
            'fallback' => true,
        ]);
    }

    /**
     * Get editorial suggestions from Gemini
     */
    public function suggestHooks(array $assetData, array $scenes, string $artistBrief = ''): array
    {
        if (!config('sleeve-ai.features.editorial_planning')) {
            throw new RuntimeException('Editorial planning feature is disabled');
        }

        $this->checkRateLimit('gemini');

        if (config('sleeve-ai.gemini.enabled')) {
            try {
                $gemini = app(GeminiProvider::class);
                $result = $gemini->suggestHooks($assetData, $scenes, $artistBrief);

                $this->trackCost('gemini', 'editorial', strlen($result['text'] ?? ''));
                $this->incrementRateLimit('gemini');

                return $result;
            } catch (\Exception $e) {
                Log::warning('Gemini editorial planning failed', [
                    'error' => $e->getMessage(),
                    'asset_data' => $assetData,
                ]);
            }
        }

        return $this->handleFallback('suggest_hooks', [
            'hooks' => [],
            'captions' => [],
            'fallback' => true,
        ]);
    }

    /**
     * Submit operation to Fal
     */
    public function submitFalOperation(string $operation, array $input): array
    {
        if (!config('sleeve-ai.fal.enabled') && config('sleeve-ai.mode') !== 'mock') {
            throw new RuntimeException('Fal service is not configured');
        }

        $this->checkRateLimit('fal');

        $fal = app(FalGateway::class);
        $result = $fal->submit($operation, $input);

        if ($result['provider'] !== 'mock') {
            $this->trackCost('fal', $operation, 1);
            $this->incrementRateLimit('fal');
        }

        return $result;
    }

    /**
     * Get Fal operation status
     */
    public function getFalStatus(string $operation, string $requestId): array
    {
        $fal = app(FalGateway::class);
        return $fal->status($operation, $requestId);
    }

    /**
     * Get Fal operation result
     */
    public function getFalResult(string $operation, string $requestId): array
    {
        $fal = app(FalGateway::class);
        return $fal->result($operation, $requestId);
    }

    /**
     * Get current AI usage statistics
     */
    public function getUsageStats(): array
    {
        $costs = Cache::get(self::COST_CACHE_KEY, [
            'groq' => ['calls' => 0, 'cost' => 0],
            'gemini' => ['calls' => 0, 'cost' => 0],
            'fal' => ['calls' => 0, 'cost' => 0],
        ]);

        $rateLimits = [
            'groq' => $this->getRateLimitRemaining('groq'),
            'gemini' => $this->getRateLimitRemaining('gemini'),
            'fal' => $this->getRateLimitRemaining('fal'),
        ];

        return [
            'costs' => $costs,
            'rate_limits' => $rateLimits,
            'total_cost' => array_sum(array_column($costs, 'cost')),
            'mode' => config('sleeve-ai.mode'),
            'providers_status' => [
                'groq' => config('sleeve-ai.groq.enabled'),
                'gemini' => config('sleeve-ai.gemini.enabled'),
                'fal' => config('sleeve-ai.fal.enabled'),
            ],
        ];
    }

    /**
     * Reset usage statistics (for testing)
     */
    public function resetUsageStats(): void
    {
        Cache::forget(self::COST_CACHE_KEY);
        Cache::forget(self::RATE_LIMIT_PREFIX . 'groq');
        Cache::forget(self::RATE_LIMIT_PREFIX . 'gemini');
        Cache::forget(self::RATE_LIMIT_PREFIX . 'fal');
    }

    // Private helper methods

    private function checkRateLimit(string $provider): void
    {
        if (!config('sleeve-ai.rate_limiting.enabled')) {
            return;
        }

        $key = self::RATE_LIMIT_PREFIX . $provider;
        $limit = config("sleeve-ai.rate_limiting.{$provider}_per_hour", 100);
        $current = Cache::get($key, 0);

        if ($current >= $limit) {
            throw new RuntimeException("Rate limit exceeded for {$provider}. Try again later.");
        }
    }

    private function incrementRateLimit(string $provider): void
    {
        if (!config('sleeve-ai.rate_limiting.enabled')) {
            return;
        }

        $key = self::RATE_LIMIT_PREFIX . $provider;
        $current = Cache::get($key, 0);
        Cache::put($key, $current + 1, now()->addHour());
    }

    private function getRateLimitRemaining(string $provider): int
    {
        if (!config('sleeve-ai.rate_limiting.enabled')) {
            return 999999;
        }

        $key = self::RATE_LIMIT_PREFIX . $provider;
        $limit = config("sleeve-ai.rate_limiting.{$provider}_per_hour", 100);
        $current = Cache::get($key, 0);

        return max(0, $limit - $current);
    }

    private function trackCost(string $provider, string $operation, float $units): void
    {
        if (!config('sleeve-ai.cost_tracking.enabled')) {
            return;
        }

        $cost = match ($provider) {
            'groq' => ($units / 60) * config('sleeve-ai.cost_tracking.groq_cost_per_minute', 0.00001),
            'gemini' => ($units / 1000) * config('sleeve-ai.cost_tracking.gemini_cost_per_1k_chars', 0.00001),
            'fal' => $units * config('sleeve-ai.cost_tracking.fal_cost_per_image', 0.001),
            default => 0,
        };

        $costs = Cache::get(self::COST_CACHE_KEY, []);

        if (!isset($costs[$provider])) {
            $costs[$provider] = ['calls' => 0, 'cost' => 0];
        }

        $costs[$provider]['calls']++;
        $costs[$provider]['cost'] += $cost;

        Cache::put(self::COST_CACHE_KEY, $costs, now()->addDay());

        Log::info("AI cost tracked", [
            'provider' => $provider,
            'operation' => $operation,
            'units' => $units,
            'cost' => $cost,
        ]);
    }

    private function handleFallback(string $operation, array $defaultResult): array
    {
        $strategy = config('sleeve-ai.fallback.strategy', 'mock');

        if ($strategy === 'error') {
            throw new RuntimeException("AI operation '{$operation}' failed and fallback is disabled");
        }

        if ($strategy === 'cached') {
            $cacheKey = "ai_fallback:{$operation}";
            $cached = Cache::get($cacheKey);

            if ($cached) {
                Log::info("Using cached fallback for {$operation}");
                return $cached;
            }
        }

        // Mock fallback
        Log::info("Using mock fallback for {$operation}");
        return $defaultResult;
    }
}
