<?php

return [
    'token' => env('ASSISTANT_ORDER_ALERT_TOKEN', ''),
    'reserve_owner_ids' => env('ASSISTANT_ORDER_ALERT_RESERVE_OWNER_IDS'),
    // Read the original two settings when the list has not been set.
    'brush_owner_id' => env('ASSISTANT_ORDER_ALERT_BRUSH_OWNER_ID'),
    'reserve_owner_id' => env('ASSISTANT_ORDER_ALERT_RESERVE_OWNER_ID'),
];
