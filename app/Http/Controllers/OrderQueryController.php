<?php

namespace App\Http\Controllers;

use App\Models\FashionLogisticsOrder;
use App\Models\LogisticsOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class OrderQueryController extends Controller
{
    public function orders(Request $request): JsonResponse
    {
        $query = $request->query();
        abort_if(array_diff_key($query, array_flip(['email', 'page', 'page_size'])) !== [], 422, 'INVALID_REQUEST');
        abort_unless(isset($query['email']) && is_string($query['email'])
            && filter_var(trim($query['email']), FILTER_VALIDATE_EMAIL), 422, 'INVALID_EMAIL');

        $page = $this->integerParameter($query['page'] ?? 1, 1, 100000);
        $pageSize = $this->integerParameter($query['page_size'] ?? config('order_query.page_size'), 1, (int) config('order_query.max_page_size'));
        $email = strtolower(trim($query['email']));
        $logisticsQuery = LogisticsOrder::query()->whereRaw('LOWER(TRIM(buyer_email)) = ?', [$email]);
        $fashionQuery = FashionLogisticsOrder::query()->whereRaw('LOWER(TRIM(customer_email)) = ?', [$email]);
        $total = (clone $logisticsQuery)->count() + (clone $fashionQuery)->count();
        $take = $page * $pageSize + 1;

        $logistics = $logisticsQuery
            ->orderByDesc('order_created_at')->orderByDesc('id')->limit($take)->get([
                'id', 'shopify_order_id', 'shopify_order_number', 'store_name', 'source_shop_domain', 'order_created_at',
                'subscription_type', 'subscription_status', 'is_add_on', 'data_status', 'payment_status', 'payment_method',
                'payment_gateway', 'payment_type', 'paid_amount_usd', 'paid_at', 'transaction_id', 'bill_number',
                'payment_gateway_order_id', 'channel_refund_amount_usd', 'shopify_refund_amount_usd', 'refunded_at',
                'refund_reason', 'shipping_company', 'tracking_number', 'tracking_sync_status', 'logistics_status',
                'tracking_courier_code', 'tracking_courier_name', 'tracking_api_status', 'tracking_api_substatus',
                'tracking_latest_event', 'tracking_latest_checkpoint_at', 'tracking_signed_by', 'tracking_registered_at',
            ]);
        $fashion = $fashionQuery
            ->orderByDesc('order_created_at')->orderByDesc('id')->limit($take)->get([
                'id', 'external_order_id', 'order_number', 'source_platform', 'source_domain', 'store_name', 'status',
                'payment_status', 'currency', 'total_amount', 'shipping_amount', 'discount_amount', 'tax_amount',
                'payment_method', 'payment_method_title', 'transaction_id', 'order_created_at', 'order_modified_at',
                'paid_at', 'completed_at', 'fulfillment_status', 'shipping_country', 'shipping_state', 'shipping_city',
                'source_payload',
            ]);

        $rows = collect($logistics->map(fn (LogisticsOrder $order): array => $this->logistics($order))->all())
            ->merge($fashion->map(fn (FashionLogisticsOrder $order): array => $this->fashion($order))->all())
            ->sortByDesc(fn (array $order): string => (string) ($order['order_info']['order_created_at'] ?? ''))
            ->values();
        $offset = ($page - 1) * $pageSize;
        $pageRows = $rows->slice($offset, $pageSize)->values();
        $hasMore = $rows->count() > $offset + $pageSize;
        $request->attributes->set('order_query_count', $pageRows->count());

        return $this->response($request, 'OK', null, ['orders' => $pageRows->all(), 'total' => $total], [
            'page' => $page, 'page_size' => $pageSize, 'has_more' => $hasMore, 'next_page' => $hasMore ? $page + 1 : null,
        ]);
    }

    public static function requestId(Request $request): string
    {
        if (! $request->attributes->has('order_query_request_id')) $request->attributes->set('order_query_request_id', (string) Str::uuid());
        return $request->attributes->get('order_query_request_id');
    }

    public static function renderException(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! $request->is('api/v1/order-query', 'api/v1/order-query/*')) return null;
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
        $code = match ($status) {
            401 => 'UNAUTHORIZED', 403 => 'HTTPS_REQUIRED', 404 => 'NOT_FOUND',
            422 => $exception->getMessage() === 'INVALID_EMAIL' ? 'INVALID_EMAIL' : 'INVALID_REQUEST',
            429 => 'RATE_LIMITED', 503 => 'SERVICE_UNAVAILABLE', default => 'INTERNAL_ERROR',
        };
        $headers = $exception instanceof HttpExceptionInterface
            ? array_intersect_key($exception->getHeaders(), array_flip(['Retry-After', 'WWW-Authenticate'])) : [];
        return self::response($request, $code, __('order_query.errors.'.$code), null, [], $code === 'INTERNAL_ERROR' ? 500 : $status, $headers);
    }

    private function logistics(LogisticsOrder $order): array
    {
        return [
            'source' => 'logistics', 'source_label' => '物流订单',
            'order_info' => ['id' => (string) $order->id, 'shopify_order_id' => $order->shopify_order_id, 'shopify_order_number' => $order->shopify_order_number, 'store_name' => $order->store_name, 'source_shop_domain' => $order->source_shop_domain, 'order_created_at' => $this->date($order->order_created_at), 'subscription_type' => $order->subscription_type, 'subscription_status' => $order->subscription_status, 'is_add_on' => $this->boolean($order->is_add_on), 'data_status' => $order->data_status],
            'payment_info' => ['payment_status' => $order->payment_status, 'payment_method' => $order->payment_method, 'payment_gateway' => $order->payment_gateway, 'payment_type' => $order->payment_type, 'paid_amount_usd' => $this->decimal($order->paid_amount_usd), 'paid_at' => $this->date($order->paid_at), 'transaction_id' => $order->transaction_id, 'bill_number' => $order->bill_number, 'payment_gateway_order_id' => $order->payment_gateway_order_id, 'refund_amount_usd' => $this->refund($order), 'refunded_at' => $this->date($order->refunded_at), 'refund_reason' => $order->refund_reason],
            'logistics_info' => ['shipping_company' => $order->shipping_company, 'tracking_number' => $this->tracking($order->tracking_number), 'tracking_sync_status' => $order->tracking_sync_status, 'logistics_status' => $order->logistics_status, 'tracking_courier_code' => $order->tracking_courier_code, 'tracking_courier_name' => $order->tracking_courier_name, 'tracking_api_status' => $order->tracking_api_status, 'tracking_api_substatus' => $order->tracking_api_substatus, 'tracking_latest_event' => $order->tracking_latest_event, 'tracking_latest_checkpoint_at' => $this->date($order->tracking_latest_checkpoint_at), 'tracking_signed_by' => $order->tracking_signed_by, 'tracking_registered_at' => $this->date($order->tracking_registered_at)],
        ];
    }

    private function fashion(FashionLogisticsOrder $order): array
    {
        $amount = $order->total_amount;
        $currency = $order->currency;
        if (in_array(strtolower(trim((string) $order->source_platform)), ['nbc', 'shopyy'], true)) {
            $transactionAmount = data_get($order->source_payload, 'transaction.amount');
            $amount = is_scalar($transactionAmount)
                && preg_match('/^-?[0-9]+(?:\.[0-9]+)?$/D', trim((string) $transactionAmount))
                ? $transactionAmount
                : null;
            $transactionCurrency = data_get($order->source_payload, 'transaction.currency_code');
            if (is_string($transactionCurrency) && preg_match('/^[A-Za-z]{3}$/D', trim($transactionCurrency))) {
                $currency = strtoupper(trim($transactionCurrency));
            }
        }

        return [
            'source' => 'fashion', 'source_label' => '时尚物流订单',
            'order_info' => ['id' => (string) $order->id, 'external_order_id' => $order->external_order_id, 'order_number' => $order->order_number, 'source_platform' => $order->source_platform, 'source_domain' => $order->source_domain, 'store_name' => $order->store_name, 'order_status' => $order->status, 'order_created_at' => $this->date($order->order_created_at), 'order_modified_at' => $this->date($order->order_modified_at), 'completed_at' => $this->date($order->completed_at)],
            'payment_info' => ['payment_status' => $order->payment_status, 'currency' => $currency, 'total_amount' => $this->decimal($amount), 'shipping_amount' => $this->decimal($order->shipping_amount), 'discount_amount' => $this->decimal($order->discount_amount), 'tax_amount' => $this->decimal($order->tax_amount), 'payment_method' => $order->payment_method, 'payment_method_title' => $order->payment_method_title, 'transaction_id' => $order->transaction_id, 'paid_at' => $this->date($order->paid_at)],
            'logistics_info' => ['fulfillment_status' => $order->fulfillment_status, 'shipping_country' => $order->shipping_country, 'shipping_state' => $order->shipping_state, 'shipping_city' => $order->shipping_city],
        ];
    }

    private function integerParameter(mixed $value, int $min, int $max): int
    {
        abort_unless(is_scalar($value) && filter_var($value, FILTER_VALIDATE_INT) !== false && (int) $value >= $min && (int) $value <= $max, 422, 'INVALID_REQUEST');
        return (int) $value;
    }

    private function date(mixed $value): ?string { return $value ? Carbon::parse($value)->toIso8601String() : null; }
    private function decimal(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $formatted = rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.');

        return $formatted === '' ? '0' : $formatted;
    }
    private function boolean(mixed $value): ?bool
    {
        return match (strtolower(trim((string) $value))) {
            '1', 'true', 'yes', '已加购' => true,
            '0', 'false', 'no', '未加购' => false,
            default => $value === null ? null : null,
        };
    }
    private function tracking(mixed $value): ?string { $value = trim((string) $value); return $value === '' ? null : '***'.substr($value, -6); }
    private function refund(LogisticsOrder $order): ?string
    {
        if ($order->channel_refund_amount_usd === null && $order->shopify_refund_amount_usd === null) return null;
        return $this->decimal((float) $order->channel_refund_amount_usd + (float) $order->shopify_refund_amount_usd);
    }

    private static function response(Request $request, string $code, ?string $message, mixed $data, array $meta, int $status = 200, array $headers = []): JsonResponse
    {
        return response()->json(['code' => $code, 'message' => $message, 'data' => $data, 'meta' => ['request_id' => self::requestId($request)] + $meta], $status, $headers + ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
