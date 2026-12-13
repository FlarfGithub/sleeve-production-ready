<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Sleeve AI Configuration
    |--------------------------------------------------------------------------
    |
    | This file contains the configuration for all AI services used in Sleeve.
    | Supports: Groq (Speech-to-Text), Gemini (Editorial Planning), Fal (Image Generation)
    |
    */

    // The gateways accept mock for explicit fixtures and fal for connected operation.
    'mode' => env('SLEEVE_AI_MODE', 'fal'),

    // Workspace AI providers (comma-separated list of enabled providers)
    'workspace_providers' => array_filter(explode(',', env('SLEEVE_AI_WORKSPACE_PROVIDERS', ''))),

    // Access token for AI operations (separate from individual provider keys)
    'access_token' => env('SLEEVE_AI_ACCESS_TOKEN'),

    // Groq Configuration (Speech-to-Text)
    'groq' => [
        'enabled' => !empty(env('GROQ_API_KEY')),
        'api_key' => env('GROQ_API_KEY'),
        'model' => env('GROQ_STT_MODEL', 'whisper-large-v3-turbo'),
        'base_url' => env('GROQ_BASE_URL', 'https://api.groq.com/openai/v1'),
        'timeout' => 120,
        'max_audio_size_mb' => 25,
        'supported_formats' => ['mp3', 'wav', 'ogg', 'm4a', 'flac'],
    ],

    // Gemini Configuration (Editorial Planning & Hook Suggestions)
    'gemini' => [
        'enabled' => !empty(env('GEMINI_API_KEY')),
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout' => 60,
        'max_tokens' => 2048,
    ],

    // Fal Configuration (Image Generation & Video Analysis)
    'fal' => [
        'enabled' => !empty(env('FAL_KEY')),
        'key' => env('FAL_KEY'),
        'base_url' => env('FAL_BASE_URL', 'https://queue.fal.run'),
        'timeout' => 30,
        'editorial_model' => env('FAL_EDITORIAL_MODEL', 'google/gemini-3.5-flash-lite'),
        'callback_origin' => env('FAL_CALLBACK_ORIGIN'),
        'callback_user' => env('FAL_CALLBACK_USER_ID'),
        'demo_video_model' => 'fal-ai/kling-video/v3/standard/image-to-video',
    ],

    // Cost Tracking & Rate Limiting
    'cost_tracking' => [
        'enabled' => env('SLEEVE_AI_COST_TRACKING', true),
        'currency' => 'USD',
        'groq_cost_per_minute' => 0.00001, // $0.01 per 1000 minutes
        'gemini_cost_per_1k_chars' => 0.00001,
        'fal_cost_per_image' => 0.001,
    ],

    'rate_limiting' => [
        'enabled' => true,
        'groq_per_hour' => 100,
        'gemini_per_hour' => 100,
        'fal_per_hour' => 50,
    ],

    // Fallback Strategy
    'fallback' => [
        'enabled' => true,
        'strategy' => env('SLEEVE_AI_FALLBACK', 'error'),
        'cache_ttl' => 3600, // 1 hour
    ],

    // Feature Flags
    'features' => [
        'speech_to_text' => env('SLEEVE_AI_FEATURE_STT', true),
        'editorial_planning' => env('SLEEVE_AI_FEATURE_EDITORIAL', true),
        'image_generation' => env('SLEEVE_AI_FEATURE_IMAGES', true),
        'video_analysis' => env('SLEEVE_AI_FEATURE_VIDEO', true),
    ],
];
