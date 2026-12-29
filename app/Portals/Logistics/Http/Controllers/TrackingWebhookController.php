<?php

namespace App\Portals\Logistics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Portals\Logistics\LogisticsTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrackingWebhookController extends Controller
{
    public function __invoke(Request $request, LogisticsTrackingService $tracking): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return response()->json(['code' => 400, 'message' => 'Invalid webhook payload.'], 400);
        }

        // V4 signs the Unix timestamp from the request headers. The JSON body
        // is not part of the signature calculation.
        $timestamp = trim((string) $request->header('Timestamp', ''));
        $signature = trim((string) $request->header('Signature', ''));
        $secret = trim((string) config('logistics.tracking.webhook_secret'));

        if ($secret === '') {
            return response()->json(['code' => 503, 'message' => '51Tracking webhook credentials are not configured.'], 503);
        }
        if ($timestamp === '' || $signature === '' || !ctype_digit($timestamp) || strlen($signature) !== 64) {
            return response()->json(['code' => 401, 'message' => 'Missing or invalid Webhook signature headers.'], 401);
        }
        if (abs(time() - (int) $timestamp) > (int) config('logistics.tracking.webhook_tolerance_seconds', 900)) {
            return response()->json(['code' => 401, 'message' => 'Webhook timestamp expired.'], 401);
        }

        $expected = hash_hmac('sha256', $timestamp, $secret);
        if (!hash_equals($expected, $signature)) {
            return response()->json(['code' => 401, 'message' => 'Invalid webhook signature.'], 401);
        }

        $updated = $tracking->applyWebhookPayload($payload);

        return response()->json(['code' => 200, 'message' => 'Success', 'updated' => $updated]);
    }
}
