<?php

return [
    'poller_token' => env('NETRA_POLLER_TOKEN', ''),
    'poll_interval_sec' => (int) rtrim((string) env('POLLER_POLL_INTERVAL', '60'), 's'),
    'topology_interval_sec' => (int) rtrim((string) env('POLLER_TOPOLOGY_INTERVAL', '300'), 's'),
    'redis_channels' => [
        'telemetry' => 'netra:telemetry',
        'topology' => 'netra:topology',
        'config_reload' => 'netra:config_reload',
    ],
    'line' => [
        'channel_access_token' => env('LINE_CHANNEL_ACCESS_TOKEN', ''),
        'channel_secret' => env('LINE_CHANNEL_SECRET', ''),
        'default_target_id' => env('LINE_DEFAULT_TARGET_ID', ''),
        'cooldown_minutes' => (int) env('LINE_ALERT_COOLDOWN_MINUTES', 15),
        'aggregate_window_sec' => (int) env('LINE_ALERT_AGGREGATE_WINDOW_SEC', 20),
    ],
];
