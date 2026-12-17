<?php

namespace App\Portals\Uppay;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

final class ReceiveDisputesController
{
    public function __invoke(Request $request, DisputeInbox $inbox): JsonResponse
    {
        $request->headers->set('Accept', 'application/json');
        abort_if(app()->isProduction() && !$request->isSecure(), 403);
        $token = (string) config('uppay_disputes.token');
        abort_if(strlen($token) < 32, 503);
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401);
        abort_unless($request->isJson(), 415);
        abort_if(strlen($request->getContent()) > 512 * 1024, 413);

        $body = $request->json()->all();
        $items = array_key_exists('orders', $body) ? $body['orders'] : [$body];
        $identifier = ['required', 'string', 'max:100', 'regex:/^#?[^\s#\x00-\x1F][^#\x00-\x1F]*$/uD'];
        $data = Validator::make(['orders' => $items], [
            'orders' => ['required', 'array', 'list', 'max:200'],
            'orders.*' => 'array:order_no,transaction_no',
            'orders.*.order_no' => $identifier,
            'orders.*.transaction_no' => $identifier,
        ])->validate();

        return response()->json(['results' => $inbox->receive($data['orders'])])
            ->header('Cache-Control', 'no-store');
    }
}
