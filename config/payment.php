<?php

return [
    'paypal_relay' => [
        // Existing installations may still set the original certificate variable.
        'ca_bundle' => env('PAYMENT_PAYPAL_RELAY_CA_BUNDLE') ?: env('FINANCE_RELAY_CA_BUNDLE'),
        'timeout' => 20,
        'clock_skew' => 300,
        'max_response_bytes' => 20 * 1024 * 1024,
    ],
];
