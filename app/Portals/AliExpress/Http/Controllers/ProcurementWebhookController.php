<?php

namespace App\Portals\AliExpress\Http\Controllers;

use App\Models\AliExpressProcurementApp;
use App\Models\AliExpressProcurementOrderUpdate;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class ProcurementWebhookController
{
    public function __invoke(Request $request): Response
    {
        $body = $request->getContent();
        abort_if(strlen($body) > 65536, 413);

        $signature = strtolower(trim((string) $request->header('Authorization')));
        abort_unless(preg_match('/\A[0-9a-f]{64}\z/', $signature), 401);
        $app = AliExpressProcurementApp::query()->find(AliExpressProcurementApp::CONFIGURATION_ID);
        abort_if(blank($app?->app_key) || blank($app?->app_secret), 503);
        abort_unless(hash_equals(hash_hmac('sha256', $app->app_key.$body, $app->app_secret), $signature), 401);

        $event = json_decode($body, true, flags: JSON_BIGINT_AS_STRING);
        abort_unless(is_array($event), 400);
        $type = $event['message_type'] ?? $event['messageType'] ?? null;
        if (!in_array($type, [51, 53, '51', '53'], true)) {
            return response('', 200);
        }

        $data = $event['data'] ?? [];
        if (is_string($data)) {
            $data = json_decode($data, true, flags: JSON_BIGINT_AS_STRING);
        }
        $orderId = $data['trade_order_id'] ?? $data['tradeOrderId'] ?? $data['order_id'] ?? $data['orderId']
            ?? $event['trade_order_id'] ?? $event['tradeOrderId'] ?? $event['order_id'] ?? $event['orderId'] ?? null;
        if ((!is_string($orderId) && !is_int($orderId)) || !preg_match('/\A[1-9][0-9]{0,31}\z/', (string) $orderId)) {
            Log::warning('AliExpress procurement webhook missing order ID', [
                'message_type' => (int) $type, 'fields' => array_keys($event), 'data_fields' => array_keys((array) $data),
            ]);

            return response('', 400);
        }

        $hash = hash('sha256', $body);
        $changes = ['event_hash' => $hash, 'next_sync_at' => now(), 'attempts' => 0];
        $query = AliExpressProcurementOrderUpdate::query();
        $query->insertOrIgnore(['order_id' => (string) $orderId, 'check_payment' => (int) $type === 51] + $changes);
        if ((int) $type === 51) {
            $changes['check_payment'] = true;
        }
        $query->whereKey((string) $orderId)->where('event_hash', '<>', $hash)->increment('revision', 1, $changes);

        return response('', 200);
    }
}
