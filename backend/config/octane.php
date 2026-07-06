<?php

return [
    'server' => env('OCTANE_SERVER', 'frankenphp'),
    'https' => env('OCTANE_HTTPS', false),
    'max_execution_time' => (int) env('OCTANE_MAX_EXECUTION_TIME', 30),
    'watch' => ['app', 'bootstrap', 'config/**/*.php', 'database/**/*.php', 'routes', 'composer.lock', '.env'],
    'caddy' => ['env' => []],
];
