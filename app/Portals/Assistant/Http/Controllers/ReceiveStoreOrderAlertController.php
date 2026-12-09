<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Portals\Assistant\AssistantStoreOrderAlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ReceiveStoreOrderAlertController
{
    public function __invoke(Request $request, AssistantStoreOrderAlertService $alerts): JsonResponse
    {
        $request->headers->set('Accept', 'application/json');
        abort_if(app()->isProduction() && !$request->isSecure(), 403, __('assistant.domain_stores.order_alert.https_required'));

        $token = (string) config('assistant_order_alerts.token');
        abort_unless(strlen($token) >= 32, 503, __('assistant.domain_stores.order_alert.unavailable'));
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401,
            __('assistant.domain_stores.order_alert.unauthorized'), ['WWW-Authenticate' => 'Bearer']);
        abort_unless($alerts->configured(), 503, __('assistant.domain_stores.order_alert.unavailable'));
        abort_unless($request->isJson(), 415, __('assistant.domain_stores.order_alert.json_required'));
        abort_if(strlen($request->getContent()) > 4096, 413, __('assistant.domain_stores.order_alert.payload_too_large'));

        $data = $request->validate([
            'shop_name' => ['required', 'string', 'max:100'],
            'order_alert' => ['required', 'boolean:strict'],
        ], [], [
            'shop_name' => __('assistant.domain_stores.fields.shop_name'),
            'order_alert' => __('assistant.domain_stores.order_alert.label'),
        ]);

        return response()->json($alerts->receive($data['shop_name'], $data['order_alert']));
    }
}
