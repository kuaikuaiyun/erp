<?php

return [
    'shopline' => [
        'shards' => (int) env('FASHION_SHOPLINE_SYNC_SHARDS', 3),
        'interval_minutes' => (int) env('FASHION_SHOPLINE_SYNC_INTERVAL_MINUTES', 10),
        'overlap_minutes' => (int) env('FASHION_SHOPLINE_SYNC_OVERLAP_MINUTES', 5),
    ],
    'nbc' => [
        'endpoint' => 'https://openapi.oemapps.com/orders',
        'page_size' => 10,
        'max_pages' => 10000,
        // Stay below the lowest documented plan limit (20 requests / 10 seconds).
        'request_interval_ms' => 600,
    ],
];
