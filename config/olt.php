<?php

return [
    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME', 'Super Admin'),
        'email' => env('SUPER_ADMIN_EMAIL', 'admin@ningrat-olt.local'),
        'password' => env('SUPER_ADMIN_PASSWORD', 'password'),
    ],

    'circuit_breaker' => [
        'failure_threshold' => (int) env('OLT_CB_FAILURE_THRESHOLD', 3),
        'base_cooldown_seconds' => (int) env('OLT_CB_BASE_COOLDOWN', 30),
        'max_cooldown_seconds' => (int) env('OLT_CB_MAX_COOLDOWN', 600),
    ],

    'telegram' => [
        'token' => env('TELEGRAM_TOKEN'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    ],
];
