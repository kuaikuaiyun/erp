<?php

namespace App\Portals\AliExpress;

use App\Models\AliExpressProcurementItem;
use App\Models\AliExpressProcurementOrderUpdate;
use App\Models\LogisticsOrder;
use App\Portals\Logistics\ShopifyOrderSyncService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use DomainException;
use RuntimeException;

class ShopifyTrackingPush
{
    public function __construct(private readonly ShopifyOrderSyncService $shopify) {}

    public function enqueueShipment(string $purchaseOrderId): void
    {
        $eligible = AliExpressProcurementItem::query()->whereNotNull('purchased_at')
            ->whereNull('shopify_fulfillment_id')->whereNull('shopify_fulfillment_started_at')
            ->whereNull('shopify_fulfillment_queued_at')->whereNull('shopify_fulfillment_error');
        $items = (clone $eligible)->whereJsonContains('purchase_order_ids', $purchaseOrderId)->get();

        foreach ($items as $item) {
            $orderIds = array_unique($item->purchaseOrderIds());
            $verifiedOrders = AliExpressProcurementOrderUpdate::query()->whereKey($orderIds)
                ->where('shopify_tracking_verified', true)->count();
            if ($verifiedOrders === count($orderIds)) {
                (clone $eligible)->whereKey($item->getKey())->update(['shopify_fulfillment_queued_at' => now()]);
            }
        }
    }

    public function push(AliExpressProcurementItem $item, bool $queuedOnly = false): ?string
    {
        $fulfillmentId = Cache::lock('aliexpress:shopify-tracking:'.$item->getKey(), 300)->get(function () use ($item, $queuedOnly): ?string {
            $item = $item->fresh();
            if (!$item) {
                throw new DomainException(__('aliexpress.shopify_tracking.item_missing'));
            }
            if ($item->shopify_fulfillment_id) {
                return $item->shopify_fulfillment_id;
            }
            if ($queuedOnly && !$item->shopify_fulfillment_queued_at) {
                return null;
            }
            if ($item->shopify_fulfillment_started_at) {
                throw new DomainException($item->shopify_fulfillment_error ?: __('aliexpress.shopify_tracking.uncertain'));
            }

            // A premature manual attempt must not prevent a later verified shipment from being queued.
            $target = $item->shopify_fulfillment_queued_at ? null : $this->target($item);
            try {
                $target ??= $this->target($item);

                return $this->submit($item, $target['order'], $target['numbers']);
            } catch (DomainException $exception) {
                $item->newQuery()->whereKey($item->getKey())->whereNull('shopify_fulfillment_id')->update([
                    'shopify_fulfillment_queued_at' => null,
                    'shopify_fulfillment_error' => Str::limit($exception->getMessage(), 500),
                ]);
                throw $exception;
            }
        });

        return $fulfillmentId === false ? null : $fulfillmentId;
    }

    /** @return array{order: LogisticsOrder, numbers: list<string>} */
    public function target(AliExpressProcurementItem $item): array
    {
        if ($item->shopify_fulfillment_started_at) {
            throw new DomainException(__('aliexpress.shopify_tracking.uncertain'));
        }

        $orderIds = array_unique($item->purchaseOrderIds());
        if (!$item->purchased_at || !$item->purchase_account_id || $orderIds === []) {
            throw new DomainException(__('aliexpress.shopify_tracking.not_purchased'));
        }

        $order = LogisticsOrder::query()->with('store')->find($item->logistics_order_id);
        $storeUrl = trim((string) $order?->store?->shop_login_url);
        $storeHost = parse_url(preg_match('#^https?://#i', $storeUrl) ? $storeUrl : 'https://'.$storeUrl, PHP_URL_HOST);
        $orderId = (string) $item->shopify_order_id;
        $lineId = (string) $item->shopify_line_item_id;
        if (!$order?->store
            || !preg_match('/\A[a-z0-9][a-z0-9-]*\.myshopify\.com\z/', $item->shop_domain)
            || strtolower((string) $storeHost) !== $item->shop_domain
            || strtolower(trim((string) $order->source_shop_domain)) !== $item->shop_domain
            || !ctype_digit($orderId) || !ctype_digit($lineId) || $item->quantity < 1
            || !in_array((string) $order->shopify_order_id, [$orderId, 'gid://shopify/Order/'.$orderId], true)) {
            throw new DomainException(__('aliexpress.shopify_tracking.source_invalid'));
        }

        $numbers = [];
        foreach ($orderIds as $purchaseOrderId) {
            $shared = $item->newQuery()->whereKeyNot($item->getKey())->whereNotNull('purchased_at')
                ->whereJsonContains('purchase_order_ids', $purchaseOrderId)->exists();
            $update = AliExpressProcurementOrderUpdate::query()->find($purchaseOrderId);
            if ($shared || ($update && (int) $update->purchase_account_id !== (int) $item->purchase_account_id)) {
                throw new DomainException(__('aliexpress.shopify_tracking.purchase_conflict', ['id' => $purchaseOrderId]));
            }
            $packageNumbers = collect($update?->tracking_numbers ?? [])
                ->filter(fn ($number) => is_string($number) || is_int($number))
                ->map(fn ($number) => trim((string) $number))->filter()->all();
            if (!$update || !in_array($update->shipping_status, ['shipped', 'received'], true)
                || in_array($update->order_status, ['IN_CANCEL', 'CANCELLED', 'CANCELED', 'CLOSED'], true)
                || $packageNumbers === []) {
                throw new DomainException(__('aliexpress.shopify_tracking.tracking_missing', ['id' => $purchaseOrderId]));
            }
            $numbers = [...$numbers, ...$packageNumbers];
        }

        return ['order' => $order, 'numbers' => array_values(array_unique($numbers))];
    }

    /** @param list<string> $numbers */
    private function submit(AliExpressProcurementItem $item, LogisticsOrder $order, array $numbers): string
    {
        $lineItems = $this->fulfillmentLines($item, $order);
        $current = $item->fresh();
        $sourceFields = ['logistics_order_id', 'shop_domain', 'shopify_order_id', 'shopify_line_item_id',
            'sku', 'quantity', 'purchase_order_ids', 'purchase_account_id'];
        if (!$current || $current->shopify_fulfillment_id || $current->only($sourceFields) !== $item->only($sourceFields)) {
            throw new DomainException(__('aliexpress.shopify_tracking.changed'));
        }
        $currentTarget = $this->target($current);
        if ($currentTarget['numbers'] !== $numbers || $currentTarget['order']->store->getKey() !== $order->store->getKey()) {
            throw new DomainException(__('aliexpress.shopify_tracking.changed'));
        }

        $record = $item->newQuery()->whereKey($item->getKey());
        $claimed = (clone $record)->whereNull('shopify_fulfillment_id')->whereNull('shopify_fulfillment_started_at')
            ->where('quantity', $item->quantity)->where('sku', $item->sku)
            ->update([
                'shopify_fulfillment_started_at' => now(),
                'shopify_fulfillment_queued_at' => null,
                'shopify_fulfillment_error' => null,
            ]);
        if ($claimed !== 1) {
            throw new DomainException(__('aliexpress.shopify_tracking.changed'));
        }

        try {
            $reply = $this->shopify->graphqlForStore($currentTarget['order']->store, null, <<<'GRAPHQL'
                mutation PushAliExpressTracking($fulfillment: FulfillmentInput!) {
                  fulfillmentCreate(fulfillment: $fulfillment) {
                    fulfillment { id }
                    userErrors { message }
                  }
                }
                GRAPHQL, ['fulfillment' => [
                    'notifyCustomer' => false,
                    'lineItemsByFulfillmentOrder' => $lineItems,
                    'trackingInfo' => count($numbers) === 1 ? ['number' => $numbers[0]] : ['numbers' => $numbers],
                ]]);
        } catch (RuntimeException $exception) {
            throw new DomainException(__('aliexpress.shopify_tracking.uncertain_request'), previous: $exception);
        }

        $result = data_get($reply, 'data.fulfillmentCreate');
        $id = data_get($result, 'fulfillment.id');
        if (is_string($id) && preg_match('#\Agid://shopify/Fulfillment/[0-9]+\z#', $id)) {
            $record->update(['shopify_fulfillment_id' => $id, 'shopify_fulfillment_error' => null]);

            return $id;
        }
        $errors = data_get($result, 'userErrors', []);
        if (is_array($result) && array_key_exists('fulfillment', $result) && $result['fulfillment'] === null && $errors !== []) {
            $record->update(['shopify_fulfillment_started_at' => null]);
            throw new DomainException(__('aliexpress.shopify_tracking.rejected', ['reason' => collect($errors)->pluck('message')->implode(' / ')]));
        }

        throw new DomainException(__('aliexpress.shopify_tracking.uncertain_response'));
    }

    private function fulfillmentLines(AliExpressProcurementItem $item, LogisticsOrder $order): array
    {
        $orderId = 'gid://shopify/Order/'.$item->shopify_order_id;
        $lineId = 'gid://shopify/LineItem/'.$item->shopify_line_item_id;
        $query = <<<'GRAPHQL'
            query AliExpressFulfillmentTarget($id: ID!) {
              shop { myshopifyDomain }
              currentAppInstallation { accessScopes { handle } }
              order(id: $id) {
                id cancelledAt displayFinancialStatus
                fulfillmentOrders(first: 10) {
                  pageInfo { hasNextPage }
                  nodes {
                    id supportedActions { action }
                    lineItems(first: 25) {
                      pageInfo { hasNextPage }
                      nodes {
                        id remainingQuantity requiresShipping
                        lineItem { id sku quantity currentQuantity }
                      }
                    }
                  }
                }
              }
            }
            GRAPHQL;
        try {
            $reply = $this->shopify->graphqlForStore($order->store, null, $query, ['id' => $orderId]);
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage();
            $reason = match (true) {
                preg_match('/\AShopify API HTTP (\d{3})/', $message, $parts) === 1 => __('aliexpress.shopify_tracking.read_http', ['status' => $parts[1]]),
                Str::contains($message, ['ACCESS_DENIED', 'Access denied']) => __('aliexpress.shopify_tracking.read_forbidden'),
                Str::contains($message, ['Token', 'Client ID', 'Client Secret']) => __('aliexpress.shopify_tracking.read_token'),
                default => __('aliexpress.shopify_tracking.read_failed'),
            };
            throw new DomainException($reason, previous: $exception);
        }
        $scopes = array_column(data_get($reply, 'data.currentAppInstallation.accessScopes', []), 'handle');
        if (array_intersect($scopes, [
            'write_merchant_managed_fulfillment_orders', 'write_assigned_fulfillment_orders', 'write_third_party_fulfillment_orders',
        ]) === []) {
            throw new DomainException(__('aliexpress.shopify_tracking.missing_scope'));
        }
        $remote = data_get($reply, 'data.order');
        if (data_get($reply, 'data.shop.myshopifyDomain') !== $item->shop_domain
            || data_get($remote, 'id') !== $orderId || !empty($remote['cancelledAt'])
            || data_get($remote, 'displayFinancialStatus') !== 'PAID') {
            throw new DomainException(__('aliexpress.shopify_tracking.remote_order_invalid'));
        }
        if (data_get($remote, 'fulfillmentOrders.pageInfo.hasNextPage') !== false) {
            throw new DomainException(__('aliexpress.shopify_tracking.remote_incomplete'));
        }

        $matches = [];
        foreach (data_get($remote, 'fulfillmentOrders.nodes', []) as $group) {
            if (data_get($group, 'lineItems.pageInfo.hasNextPage') !== false) {
                throw new DomainException(__('aliexpress.shopify_tracking.remote_incomplete'));
            }
            foreach (data_get($group, 'lineItems.nodes', []) as $line) {
                if (data_get($line, 'lineItem.id') === $lineId && $line['remainingQuantity'] > 0) {
                    $matches[] = [$group, $line];
                }
            }
        }
        if ($matches === []) {
            throw new DomainException(__('aliexpress.shopify_tracking.remote_line_invalid'));
        }
        if (count($matches) !== 1) {
            throw new DomainException(__('aliexpress.shopify_tracking.remote_line_split'));
        }
        [[$group, $line]] = $matches;
        if (!in_array('CREATE_FULFILLMENT', array_column($group['supportedActions'], 'action'), true) || !$line['requiresShipping']) {
            throw new DomainException(__('aliexpress.shopify_tracking.remote_action_invalid'));
        }
        if (trim((string) $line['lineItem']['sku']) !== $item->sku) {
            throw new DomainException(__('aliexpress.shopify_tracking.remote_sku_invalid'));
        }
        if ($line['remainingQuantity'] !== $item->quantity || $line['lineItem']['quantity'] !== $item->quantity
            || $line['lineItem']['currentQuantity'] !== $item->quantity) {
            throw new DomainException(__('aliexpress.shopify_tracking.remote_quantity_invalid', [
                'remaining' => $line['remainingQuantity'], 'purchased' => $item->quantity,
            ]));
        }

        return [[
            'fulfillmentOrderId' => $group['id'],
            'fulfillmentOrderLineItems' => [['id' => $line['id'], 'quantity' => $item->quantity]],
        ]];
    }
}
