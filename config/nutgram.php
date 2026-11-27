<?php

return [
    'token' => env('TELEGRAM_TOKEN'),

    'safe_mode' => false,

    'config' => [],

    'routes' => true,

    'mixins' => false,

    'namespace' => app_path('Telegram'),

    'log_channel' => env('TELEGRAM_LOG_CHANNEL', 'null'),
];
