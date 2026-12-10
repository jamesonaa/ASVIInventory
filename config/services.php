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

    // Reads a photo or PDF of a Purchase Order and fills in the New PO form (Claude API).
    // Provider: "gemini" (free tier key from aistudio.google.com) or "anthropic" (Claude, pay as you go).
    // Left empty, Gemini is used when GEMINI_API_KEY is set, otherwise Claude.
    'po_scan' => [
        'provider' => env('PO_SCAN_PROVIDER') ?: (env('GEMINI_API_KEY') ? 'gemini' : 'anthropic'),
        'api_key' => env('ANTHROPIC_API_KEY'),
        'gemini_api_key' => env('GEMINI_API_KEY'),
        'model' => env('PO_SCAN_MODEL'),
        'timeout_seconds' => (int) env('PO_SCAN_TIMEOUT', 120),
    ],

];
