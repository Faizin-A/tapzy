<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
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

    'tapzy' => [
        'activation_pepper' => env('TAPZY_ACTIVATION_PEPPER'),
        'merchant_activation_pepper' => env('TAPZY_MERCHANT_ACTIVATION_PEPPER'),
        'recovery_pepper' => env('TAPZY_RECOVERY_PEPPER'),
        'recovery_token_ttl_minutes' => max(1, (int) env('TAPZY_RECOVERY_TOKEN_TTL_MINUTES', 15)),
        'artifact_key_id' => env('TAPZY_ARTIFACT_KEY_ID', 'local-default'),
        'artifact_key' => env('TAPZY_ARTIFACT_KEY'),
    ],

    'tts' => [
        'binary' => env('TAPZY_TTS_BINARY') ?: base_path('tts/.venv/bin/edge-tts'),
        'voice' => env('TAPZY_TTS_VOICE', 'id-ID-GadisNeural'),
        'cache_retention_days' => max(1, (int) env('TAPZY_TTS_CACHE_RETENTION_DAYS', 30)),
    ],

];
