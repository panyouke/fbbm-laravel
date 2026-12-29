<?php

return [
    'meta' => [
        'base' => env('META_GRAPH_BASE', 'https://graph.facebook.com'),
        'version' => env('META_GRAPH_VERSION', 'v22.0'),
        'timeout' => (int) env('META_HTTP_TIMEOUT', 25),
        'max_attempts' => (int) env('META_MAX_ATTEMPTS', 3),
        'proxy' => env('META_PROXY', ''),
    ],

    'photon' => [
        'base' => env('PHOTONPAY_API_URL', ''),
        'app_id' => env('PHOTONPAY_APP_ID', ''),
        'app_secret' => env('PHOTONPAY_APP_SECRET', ''),
        'private_key_file' => env('PHOTONPAY_PRIVATE_KEY_FILE', ''),
        'card_currency' => 'USD',
        'card_type' => 'share',
        'monthly_limit' => (int) env('PHOTONPAY_MONTHLY_LIMIT', 500),
    ],

    // 绑卡任务超时（分钟）：超过该时长仍处于 binding，视为中断
    'binding_timeout_minutes' => (int) env('BINDING_TIMEOUT_MINUTES', 15),
];