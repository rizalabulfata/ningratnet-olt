<?php

return [
    'enabled' => (bool) env('OPS_INSPECTOR_ENABLED', false),

    'token' => (string) env('OPS_INSPECTOR_TOKEN', ''),

    'allowed_ips' => array_values(array_filter(array_map(
        static fn (string $ip): string => trim($ip),
        explode(',', (string) env('OPS_INSPECTOR_ALLOWED_IPS', '')),
    ))),

    'allow_live_diagnose' => (bool) env('OPS_INSPECTOR_ALLOW_LIVE_DIAGNOSE', true),

    'max_log_lines' => (int) env('OPS_INSPECTOR_MAX_LOG_LINES', 500),
];
