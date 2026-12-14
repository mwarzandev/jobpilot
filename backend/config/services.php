<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'jobpilot' => [
        // Rate limits for Gemini-backed endpoints, per user.
        'ai_per_minute' => (int) env('AI_RATE_PER_MINUTE', 6),
        'ai_per_day' => (int) env('AI_RATE_PER_DAY', 150),
        'search_per_minute' => (int) env('SEARCH_RATE_PER_MINUTE', 20),
    ],

    'registration_open' => (bool) env('REGISTRATION_OPEN', true),

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-flash-latest'),
        // Used automatically when the main model is overloaded.
        'fallback_models' => env('GEMINI_FALLBACK_MODELS', 'gemini-flash-lite-latest,gemini-3.1-flash-lite,gemini-flash-latest'),
        'embedding_model' => env('GEMINI_EMBEDDING_MODEL', 'gemini-embedding-001'),
        // Must match the pgvector column size (see the add_pgvector migration). 0 = model default.
        'embedding_dimensions' => (int) env('GEMINI_EMBEDDING_DIMENSIONS', 768),
        // Total seconds one AI request may take (all retries and fallbacks together).
        // Keep it below the queue job timeout in RunAiTask (200s).
        'time_budget' => (int) env('GEMINI_TIME_BUDGET', 150),
        'request_timeout' => (int) env('GEMINI_REQUEST_TIMEOUT', 45),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
    ],

];
