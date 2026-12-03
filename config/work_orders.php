<?php

return [
    'enabled' => (bool) env('WORK_ORDERS_ENABLED', false),
    'base_url' => env('WORK_ORDERS_B_URL', ''),
    'token' => env('WORK_ORDERS_B_TOKEN', ''),
    'callback_token' => env('WORK_ORDERS_CALLBACK_TOKEN', ''),
];
