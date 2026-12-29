<?php

declare(strict_types=1);

return [
    'name' => env('APP_NAME', 'Jusbee App'),
    'env' => env('APP_ENV', 'production'),
    'debug' => filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOL),
    'url' => env('APP_URL', 'http://localhost'),
    'google_client_ids' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('GOOGLE_CLIENT_IDS', ''))
    ))),
    'google_audience_ids' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('GOOGLE_AUDIENCE_IDS', ''))
    ))),
    'apple_client_ids' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('APPLE_CLIENT_IDS', 'com.jusbeenew,com.jusbeenew.service'))
    ))),
    'apple_team_id' => env('APPLE_TEAM_ID', '84X9FADKDV'),
    'apple_key_id' => env('APPLE_KEY_ID', '6S3XH6WBJ2'),
    'apple_private_key_path' => env('APPLE_PRIVATE_KEY_PATH', 'AuthKey_6S3XH6WBJ2.p8'),
    'apple_service_id' => env('APPLE_SERVICE_ID', 'com.jusbeenew.service'),
    'apple_redirect_uri' => env(
        'APPLE_REDIRECT_URI',
        rtrim((string) env('APP_URL', 'http://localhost'), '/') . '/api/auth/apple/callback'
    ),
    'firebase_project_id' => env('FIREBASE_PROJECT_ID', ''),
    'firebase_web_api_key' => env('FIREBASE_WEB_API_KEY', ''),
    'mail' => [
        'host' => env('MAIL_HOST', ''),
        'port' => (int) env('MAIL_PORT', 587),
        'username' => env('MAIL_USERNAME', ''),
        'password' => env('MAIL_PASSWORD', ''),
        'encryption' => strtolower((string) env('MAIL_ENCRYPTION', 'tls')),
        'from_address' => env('MAIL_FROM_ADDRESS', ''),
        'from_name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Jusbee App')),
    ],
    'suggested_activity_stage_levels' => [
        'beginner' => [1, 2],
        'intermediate' => [3, 4],
        'advanced' => [5, 7],
    ],
    'view_path' => dirname(__DIR__) . '/views',
    'timezone' => 'UTC',
    'middleware' => [],
    'security_headers' => [
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'X-XSS-Protection' => '1; mode=block',
    ],
];
