<?php

return [
    'enabled' => (bool) env('ORDER_QUERY_ENABLED', false),
    'token_sha256' => env('ORDER_QUERY_TOKEN_SHA256', ''),
    'require_https' => (bool) env('ORDER_QUERY_REQUIRE_HTTPS', true),
    'rate_store' => env('ORDER_QUERY_RATE_STORE', 'file'),
    'requests_per_minute' => (int) env('ORDER_QUERY_REQUESTS_PER_MINUTE', 60),
    'page_size' => 20,
    'max_page_size' => 50,
];
