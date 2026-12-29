<?php

return [
    'shopify' => [
        'api_version' => env('SHOPIFY_API_VERSION', '2026-01'),
        'sync_days' => (int) env('SHOPIFY_SYNC_DAYS', 60),
        'webhook_url' => env('SHOPIFY_WEBHOOK_URL', 'https://wuliu.digilabreview.com/shopify/webhooks/orders'),
        'app_access_scopes' => trim((string) env('SHOPIFY_APP_ACCESS_SCOPES'))
            ?: 'read_orders,write_orders,write_draft_orders,read_products,write_products,read_customers,read_shipping,read_inventory,write_discounts,read_discounts,write_marketing_events,read_marketing_events,write_themes,read_themes,write_content,read_content,write_online_store_pages,read_online_store_pages,read_analytics,read_reports,read_price_rules,read_legal_policies,read_publications',
    ],
    'tongtu' => [
        'app_key' => 'dc10c1ffab5e4b74b1a948c0aac49f12',
        'app_secret' => 'e021ce952acb42a6a8db74316b8133631ff1d61378b64befaa7c3398c7fd22db',
        // 留空时由 getAppBuyerList 接口返回的 partnerOpenId 自动确定。
        // 仅当一个应用下存在多个合作伙伴时，才通过环境变量显式指定 partnerOpenId。
        'merchant_id' => env('LOGISTICS_TONGTU_MERCHANT_ID', ''),
        'request_interval_seconds' => (int) env('LOGISTICS_TONGTU_REQUEST_INTERVAL_SECONDS', 13),
        'app_token_cache_minutes' => (int) env('LOGISTICS_TONGTU_APP_TOKEN_CACHE_MINUTES', 50),
        'goods_cache_minutes' => (int) env('LOGISTICS_TONGTU_GOODS_CACHE_MINUTES', 360),
        'app_token_url' => 'https://open.tongtool.com/open-platform-service/devApp/appToken',
        'partner_list_url' => 'https://open.tongtool.com/open-platform-service/partnerOpenInfo/getAppBuyerList',
        'shopify_order_query_url' => 'https://open.tongtool.com/api-service/openapi/tongtool/shopifyOrderQuery',
        'orders_query_url' => 'https://open.tongtool.com/api-service/openapi/tongtool/ordersQuery',
        'goods_query_url' => 'https://open.tongtool.com/api-service/openapi/tongtool/goodsQuery',
    ],
    'sku_database' => [
        'url' => env('LOGISTICS_SKU_DATABASE_URL', 'https://www.kuaiyun888.com/blog/sku-sync/index.php?action=database_lookup'),
        'token' => env('LOGISTICS_SKU_DATABASE_TOKEN', ''),
        'timeout' => (int) env('LOGISTICS_SKU_DATABASE_TIMEOUT', 15),
        'cache_minutes' => (int) env('LOGISTICS_SKU_DATABASE_CACHE_MINUTES', 10),
    ],
    'tongtool_receiver' => [
        'writer_hash' => env('LOGISTICS_TONGTOOL_WRITER_HASH', ''),
        'path' => env('LOGISTICS_TONGTOOL_STORAGE_PATH'),
        'local_lookup' => (bool) env('LOGISTICS_TONGTOOL_LOCAL_LOOKUP', false),
    ],
    'paypal' => [
        'import_secret' => env('LOGISTICS_PAYPAL_IMPORT_SECRET', ''),
        'import_max_bytes' => (int) env('LOGISTICS_PAYPAL_IMPORT_MAX_BYTES', 20 * 1024 * 1024),
        'import_clock_skew_seconds' => (int) env('LOGISTICS_PAYPAL_IMPORT_CLOCK_SKEW_SECONDS', 300),
        // Pulling through the VPS is opt-in. Keeping this disabled preserves the
        // existing VPS-to-ERP push workflow until it is intentionally switched.
        'relay' => [
            'sync_enabled' => filter_var(env('LOGISTICS_PAYPAL_RELAY_SYNC_ENABLED', false), FILTER_VALIDATE_BOOL),
            'ca_bundle' => env('LOGISTICS_PAYPAL_RELAY_CA_BUNDLE'),
            'timeout' => (int) env('LOGISTICS_PAYPAL_RELAY_TIMEOUT', 60),
            'clock_skew_seconds' => (int) env('LOGISTICS_PAYPAL_RELAY_CLOCK_SKEW_SECONDS', 300),
            'max_response_bytes' => (int) env('LOGISTICS_PAYPAL_RELAY_MAX_RESPONSE_BYTES', 20 * 1024 * 1024),
            'initial_days' => (int) env('LOGISTICS_PAYPAL_RELAY_INITIAL_DAYS', 90),
            'existing_account_initial_days' => (int) env('LOGISTICS_PAYPAL_RELAY_EXISTING_ACCOUNT_INITIAL_DAYS', 1),
            'overlap_days' => (int) env('LOGISTICS_PAYPAL_RELAY_OVERLAP_DAYS', 1),
            'transaction_segment_days' => (int) env('LOGISTICS_PAYPAL_RELAY_TRANSACTION_SEGMENT_DAYS', 30),
            'dispute_segment_days' => (int) env('LOGISTICS_PAYPAL_RELAY_DISPUTE_SEGMENT_DAYS', 7),
            'transaction_page_size' => (int) env('LOGISTICS_PAYPAL_RELAY_TRANSACTION_PAGE_SIZE', 500),
            'dispute_page_size' => (int) env('LOGISTICS_PAYPAL_RELAY_DISPUTE_PAGE_SIZE', 50),
            'max_transaction_pages' => (int) env('LOGISTICS_PAYPAL_RELAY_MAX_TRANSACTION_PAGES', 1000),
            'max_dispute_pages' => (int) env('LOGISTICS_PAYPAL_RELAY_MAX_DISPUTE_PAGES', 100),
        ],
    ],
    'tracking' => [
        'api_key' => env('TRACKING51_API_KEY', ''),
        'base_url' => env('TRACKING51_BASE_URL', 'https://api.51tracking.com/v4'),
        'timeout' => (int) env('TRACKING51_TIMEOUT', 30),
        'initial_query_delay_minutes' => (int) env('TRACKING51_INITIAL_QUERY_DELAY_MINUTES', 2),
        'webhook_account' => env('TRACKING51_WEBHOOK_ACCOUNT', ''),
        'webhook_secret' => env('TRACKING51_WEBHOOK_SECRET', ''),
        'webhook_tolerance_seconds' => (int) env('TRACKING51_WEBHOOK_TOLERANCE_SECONDS', 900),
    ],
];
