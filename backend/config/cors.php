<?php

return [
    // Auth callbacks + Sanctum CSRF cookie + all API routes.
    'paths' => [
        'api/*',
        'api/auth/*',
        'sanctum/csrf-cookie',
    ],

    'allowed_methods' => ['*'],

    // Explicit SPA origins (no wildcard, since credentials are sent).
    'allowed_origins' => array_filter([
        'http://localhost:5173',
        'http://127.0.0.1:5173',
        env('FRONTEND_URL'),
    ]),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    // Required: BFF mints a Sanctum token; SPA sends credentialed requests.
    'supports_credentials' => true,
];
