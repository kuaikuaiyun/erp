<?php

namespace App\Console\Commands;

use App\Models\AliExpressProcurementItem;
use App\Models\AliExpressProcurementOrderUpdate;
use App\Portals\AliExpress\DropshipApiClient;
use App\Portals\AliExpress\ProcurementOrderDetails;
use App\Portals\AliExpress\ShopifyTrackingPush;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class SyncAliExpressProcurementOrders extends Command
{
    protected $signature = 'aliexpress:sync-procurement-orders {--order-id= : Refresh one existing AliExpress order without enqueuing Shopify fulfillment}';

    protected $description = 'Process pending AliExpress procurement order updates';

    public function handle(DropshipApiClient $api, ShopifyTrackingPush $shopify): int
    {
        $orderId = $this->option('order-id');
        $locked = Cache::lock('aliexpress:sync-procurement-orders', 600)->get(function () use ($api, $shopify, $orderId): int {
            if ($orderId !== null) {
                if (!preg_match('/^[1-9][0-9]{0,31}$/D', $orderId) || !AliExpressProcurementItem::query()
                    ->whereNotNull('purchased_at')->whereJsonContains('purchase_order_ids', $orderId)->exists()) {
                    $this->error('未找到该速卖通采购订单。');
                    return self::FAILURE;
                }
                AliExpressProcurementOrderUpdate::registerOrder($orderId, schedule: false);
                $update = AliExpressProcurementOrderUpdate::query()->findOrFail($orderId);
                if (!$this->sync($api, $update, null)) {
                    $this->error('同步失败，请检查采购账号、授权或订单状态后重试。');
                    return self::FAILURE;
                }
                $update->refresh();
                $this->line($orderId.' '.($update->payment_status ?? 'unknown').' '.json_encode($update->fee_details));

                return self::SUCCESS;
            }
            $updates = AliExpressProcurementOrderUpdate::query()
                ->where('next_sync_at', '<=', now())->orderBy('next_sync_at')->orderBy('order_id')->limit(20)->get();

            foreach ($updates as $update) {
                $this->sync($api, $update, $shopify);
            }

            return self::SUCCESS;
        });

        if ($locked === false && $orderId !== null) {
            $this->error('同步任务正在运行，请稍后重试。');
            return self::FAILURE;
        }

        return $locked === false ? self::SUCCESS : $locked;
    }

    private function sync(DropshipApiClient $api, AliExpressProcurementOrderUpdate $update, ?ShopifyTrackingPush $shopify): bool
    {
        $accounts = AliExpressProcurementItem::query()->whereNotNull('purchased_at')->whereNotNull('purchase_account_id')
            ->whereJsonContains('purchase_order_ids', $update->order_id)
            ->distinct()->limit(2)->pluck('purchase_account_id');
        if ($accounts->count() !== 1 || ($update->purchase_account_id !== null && (int) $update->purchase_account_id !== (int) $accounts->first())) {
            if ($shopify !== null) {
                $this->save($update, [], true, $accounts->isEmpty() ? 'local_order_missing' : 'account_conflict');
            }

            return false;
        }

        $account = (int) $accounts->first();
        try {
            $reply = $api->call('aliexpress.trade.ds.order.get', [
                'single_order_query' => json_encode(['order_id' => $update->order_id], JSON_THROW_ON_ERROR),
            ], $api->account($account));
        } catch (ValidationException) {
            if ($shopify !== null) {
                $this->save($update, [], true, 'authorization_or_api_unavailable');
            }

            return false;
        }
        $response = $reply['aliexpress_trade_ds_order_get_response'] ?? $reply;
        $result = $response['result'] ?? null;
        if (is_string($result)) {
            $result = json_decode($result, true, flags: JSON_BIGINT_AS_STRING);
        }
        $status = is_string($result['order_status'] ?? null) ? strtoupper(trim($result['order_status'])) : '';
        if (!preg_match('/\A[A-Z0-9_]{1,64}\z/', $status)) {
            if ($shopify !== null) {
                $this->save($update, [], true, 'order_detail_unavailable');
            }

            return false;
        }

        $details = new ProcurementOrderDetails($result);
        $timedOut = $details->paymentTimedOut() || $update->payment_status === 'payment_timeout';
        $fees = $details->fees() + ($update->fee_details ?? []);
        $logistics = $result['logistics_status'] ?? null;
        $shipping = match (is_string($logistics) ? strtoupper(trim($logistics)) : '') {
            'WAIT_SELLER_SEND_GOODS' => 'awaiting_shipment',
            'SELLER_SEND_PART_GOODS', 'SELLER_PART_SEND_GOODS' => 'partially_shipped',
            'SELLER_SEND_GOODS' => 'shipped',
            'BUYER_ACCEPT_GOODS' => 'received',
            default => match ($status) {
                'WAIT_SELLER_SEND_GOODS' => 'awaiting_shipment',
                'SELLER_SEND_PART_GOODS', 'SELLER_PART_SEND_GOODS' => 'partially_shipped',
                'WAIT_BUYER_ACCEPT_GOODS' => 'shipped',
                default => $update->shipping_status,
            },
        };
        if ($timedOut) {
            $shipping = 'closed';
        }
        $payment = match (true) {
            $timedOut => 'payment_timeout',
            $update->payment_status === 'paid', in_array($shipping, ['partially_shipped', 'shipped', 'received'], true),
                in_array($status, ['WAIT_SELLER_SEND_GOODS', 'RISK_CONTROL'], true) => 'paid',
            $status === 'FINISH' => 'unknown',
            $status === 'PLACE_ORDER_SUCCESS' => 'awaiting_payment',
            $status === 'PAYMENT_PROCESSING' => 'payment_processing',
            default => $update->payment_status,
        };

        $list = $result['logistics_info_list'] ?? [];
        $packages = $list['aeop_order_logistics_info'] ?? $list;
        if (isset($packages['logistics_no'])) {
            $packages = [$packages];
        }
        $numbers = collect(is_array($packages) ? $packages : [])->pluck('logistics_no')
            ->filter(fn ($number) => is_string($number) || is_int($number))
            ->map(fn ($number) => trim((string) $number))->filter()->unique()->values()->all();
        $closed = $timedOut || in_array($status, ['IN_CANCEL', 'CANCELLED', 'CANCELED', 'CLOSED'], true);
        $checkPayment = $update->check_payment && $payment !== 'paid' && !$closed;
        $fullyShipped = !$closed && in_array($shipping, ['shipped', 'received'], true);
        $verified = $fullyShipped && ($numbers !== [] || $update->shopify_tracking_verified);
        $awaitingTracking = ($fullyShipped && !$verified)
            || (!$closed && $shipping === 'partially_shipped' && $numbers === [] && !$update->tracking_numbers);
        $recheckUnchanged = !$closed && $update->attempts === 0 && $status === $update->order_status;
        $numbers = $timedOut ? [] : ($numbers ?: ($update->tracking_numbers ?? []));

        $deadline = (int) ($result['pay_timeout_second'] ?? 0);
        $checkAfterTimeout = $payment === 'awaiting_payment' && !$closed && !$checkPayment && $deadline > 0
            ? now()->addSeconds(min($deadline, 86400) + 60) : null;

        return $update->getConnection()->transaction(function () use (
            $update, $account, $status, $payment, $shipping, $numbers, $fees, $verified, $checkPayment, $awaitingTracking, $recheckUnchanged, $shopify,
            $checkAfterTimeout, $timedOut,
        ): bool {
            $attributes = [
                'purchase_account_id' => $account,
                'order_status' => $status,
                'payment_status' => $payment,
                'fee_details' => $fees ? json_encode($fees, JSON_THROW_ON_ERROR) : null,
                'shipping_status' => $shipping,
                'tracking_numbers' => json_encode($numbers, JSON_THROW_ON_ERROR),
                'check_payment' => $checkPayment,
                'shopify_tracking_verified' => $verified,
            ];
            if ($shopify === null && !$timedOut) {
                // A manual fee refresh must not consume a pending webhook or trigger a shipment.
                unset($attributes['check_payment']);
                $attributes['next_sync_at'] = $update->next_sync_at;
                $attributes['attempts'] = $update->attempts;
            } elseif ($checkAfterTimeout !== null) {
                $attributes['next_sync_at'] = $checkAfterTimeout;
            }
            $saved = $this->save($update, $attributes, $checkPayment || $awaitingTracking || $recheckUnchanged, 'status_or_tracking_not_ready');
            if ($saved && $verified) {
                $shopify?->enqueueShipment($update->order_id);
            }

            return $saved;
        });
    }

    private function save(AliExpressProcurementOrderUpdate $update, array $attributes, bool $retry, string $reason): bool
    {
        $attempts = $update->attempts + 1;
        $updated = AliExpressProcurementOrderUpdate::query()->whereKey($update->order_id)->where('revision', $update->revision)
            ->update($attributes + [
                'attempts' => $attempts,
                'next_sync_at' => $retry && $attempts < 12 ? now()->addMinutes($attempts === 1 ? 1 : 5) : null,
            ]);
        if ($updated && $retry && $attempts >= 12) {
            Log::warning('AliExpress procurement order sync retries exhausted', ['order_id' => $update->order_id, 'reason' => $reason]);
        }

        return $updated === 1;
    }
}
