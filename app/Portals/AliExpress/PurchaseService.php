<?php

namespace App\Portals\AliExpress;

use App\Models\AliExpressProcurementAccount;
use App\Models\AliExpressProcurementApp;
use App\Models\AliExpressProcurementItem;
use App\Models\AliExpressProcurementOrderUpdate;
use App\Models\AliExpressSelectionProduct;
use App\Models\AliExpressSelectionSku;
use App\Models\LogisticsOrder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    public function __construct(private DropshipApiClient $api, private ProductVariantLookup $variants, private OrderMatchService $matcher) {}

    public function preview(int $id): array
    {
        return $this->previewItem($this->candidate($id));
    }

    public function previewSource(LogisticsOrder $order, int $line): array
    {
        return $this->previewItem($this->sourceCandidate($order, $line));
    }

    private function previewItem(AliExpressProcurementItem $item): array
    {
        [$sourceAddress, $matches, $countryName] = $this->localAddress($item);
        [$address, $problems] = $this->validateAddress($sourceAddress);
        $product = $this->productFor($item);
        $preview = [
            'address' => $address, 'country_name' => $countryName, 'address_problems' => $problems,
            'sku' => $item->sku, 'quantity' => $item->quantity,
            'supplier_sku' => $product['supplier_sku'], 'sku_attr' => $product['sku_attr'],
            'order_memo' => $product['order_memo'] ?? null,
            'confirmation' => null,
        ];
        if (!$matches) {
            return $preview + ['notice' => __('aliexpress.purchase.mismatch')];
        }

        try {
            $this->checkProduct($product);
            $account = $this->api->account();
        } catch (ValidationException $exception) {
            return $preview + ['notice' => $exception->getMessage()];
        }

        $preview['account'] = \App\Portals\Operation\AliExpressProductDetailService::catalogText((string) $account->name);
        $preview['confirmation'] = Crypt::encryptString($this->encode([
            'source_key' => $item->source_key, 'account' => $account->id, 'expires' => now()->addMinutes(15)->timestamp,
            'fingerprint' => $this->fingerprint($item, $product),
        ]));

        return $preview;
    }

    public function purchase(int $id, string $confirmation, array $enteredAddress): array
    {
        return $this->purchaseItem($this->candidate($id), $confirmation, $enteredAddress);
    }

    public function purchaseSource(LogisticsOrder $order, int $line, string $confirmation, array $enteredAddress): array
    {
        return $this->purchaseItem($this->sourceCandidate($order, $line), $confirmation, $enteredAddress);
    }

    private function purchaseItem(AliExpressProcurementItem $item, string $confirmation, array $enteredAddress): array
    {
        try {
            $confirmed = json_decode(Crypt::decryptString($confirmation), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Illuminate\Contracts\Encryption\DecryptException|\JsonException) {
            $this->fail('confirmation_changed');
        }
        $matchesItem = isset($confirmed['source_key'])
            ? $confirmed['source_key'] === $item->source_key
            : $item->id !== null && ($confirmed['id'] ?? null) === $item->id;
        if (!$matchesItem || ($confirmed['expires'] ?? 0) <= now()->timestamp
            || !is_string($confirmed['fingerprint'] ?? null) || !isset($confirmed['account'])) {
            $this->fail('confirmation_changed');
        }

        [, $matches] = $this->localAddress($item);
        [$address, $problems] = $this->validateAddress($enteredAddress);
        if ($problems !== []) {
            throw ValidationException::withMessages(collect($problems)->mapWithKeys(fn ($message, $field) => ['address.'.$field => $message])->all());
        }
        if (!$matches) {
            $this->fail('mismatch');
        }
        $product = $this->productFor($item);
        $this->checkProduct($product);
        if (!hash_equals($confirmed['fingerprint'], $this->fingerprint($item, $product))) {
            $this->fail('confirmation_changed');
        }
        $account = $this->api->account((int) $confirmed['account']);
        $this->checkVariantAvailable($product, $address['country'], $account);
        $orderProduct = array_diff_key($product, ['supplier_sku' => true]);
        $arguments = ['param_place_order_request4_open_api_d_t_o' => $this->encode([
            'logistics_address' => $address,
            'product_items' => [$orderProduct],
        ])];

        $id = $this->claim($item, $account, $orderProduct['order_memo'] ?? null);

        try {
            $reply = $this->api->call('aliexpress.trade.buy.placeorder', $arguments, $account);
        } catch (ValidationException) {
            $this->fail('pending_review');
        }
        $result = data_get($reply, 'aliexpress_trade_buy_placeorder_response.result', $reply['result'] ?? []);
        $rawIds = data_get($result, 'order_list.number', $result['order_list'] ?? []);
        $ids = collect(is_array($rawIds) ? $rawIds : [$rawIds])
            ->filter(fn ($value) => (is_int($value) || is_string($value)) && preg_match('/^[1-9]\d*$/', (string) $value))
            ->map(fn ($value) => (string) $value)->unique()->values()->all();
        if (!in_array($result['is_success'] ?? null, [true, 'true', 1, '1'], true) || $ids === []) {
            $errors = $this->encode([$reply['error_response'] ?? [], $result]);
            if (isset($orderProduct['order_memo']) && preg_match('/order[ _-]?memo|remark|留言|备注/i', $errors)) {
                $this->fail('memo_rejected');
            }
            $this->fail('pending_review');
        }

        $item->getConnection()->transaction(function () use ($id, $ids): void {
            AliExpressProcurementItem::query()->whereKey($id)->update([
                'purchase_order_ids' => $this->encode($ids), 'purchased_at' => now(),
            ]);
            foreach ($ids as $orderId) {
                AliExpressProcurementOrderUpdate::registerOrder($orderId);
            }
        });

        return $ids;
    }

    private function claim(AliExpressProcurementItem $item, AliExpressProcurementAccount $account, ?string $memo): int
    {
        return $item->getConnection()->transaction(function () use ($item, $account, $memo): int {
            // The stock request may have taken several seconds since the fingerprint check.
            $app = AliExpressProcurementApp::query()->sharedLock()->find(AliExpressProcurementApp::CONFIGURATION_ID);
            if (!$app || $app->orderMemo() !== $memo) {
                $this->fail('confirmation_changed');
            }
            $query = AliExpressProcurementItem::query()->where('source_key', $item->source_key);
            $changes = ['purchase_started_at' => now(), 'purchase_account_id' => $account->id, 'order_memo' => $memo];
            if ($item->id === null) {
                AliExpressProcurementItem::query()->insertOrIgnore($item->getAttributes());
                $changes += array_diff_key($item->getAttributes(), ['source_key' => true, 'created_at' => true]);
            } else {
                $query->whereNull('source_issue')->where('sku_key', $item->sku_key)->where('quantity', $item->quantity);
            }
            if ($query->whereNull('purchased_at')->whereNull('purchase_started_at')->update($changes) !== 1) {
                $this->fail('unavailable');
            }

            return (int) AliExpressProcurementItem::query()->where('source_key', $item->source_key)->value('id');
        });
    }

    private function checkVariantAvailable(array $product, string $country, AliExpressProcurementAccount $account): void
    {
        $result = $this->variants->fetch($product['product_id'], $country, $account, includeStock: true);
        $variant = collect($result['variants'])->first(fn ($variant) => $variant['sku_id'] === $product['supplier_sku']
            && $variant['sku_attr'] === $product['sku_attr']);
        if (!$variant || ($variant['stock'] !== null && $variant['stock'] < $product['product_count'])) {
            $this->fail('variant_changed');
        }
    }

    private function candidate(int $id): AliExpressProcurementItem
    {
        $item = AliExpressProcurementItem::query()->findOrFail($id);
        $order = LogisticsOrder::query()->find($item->logistics_order_id);
        if ($order?->usesAliExpressProcurement()) {
            return $this->sourceCandidate($order, (int) $item->logistics_order_item_id);
        }
        if ($item->source_issue || $item->purchased_at || $item->purchase_started_at || $item->quantity < 1) {
            $this->fail('unavailable');
        }

        return $item;
    }

    private function sourceCandidate(LogisticsOrder $order, int $line): AliExpressProcurementItem
    {
        $item = $this->matcher->sourceItem($order, $line);
        if (!$item || $item->source_issue || $item->quantity < 1 || AliExpressProcurementItem::query()
            ->where(fn ($query) => $query->where('source_key', $item->source_key)
                ->orWhere(fn ($row) => $row->where('logistics_order_id', $order->id)
                    ->where('shopify_line_item_id', $item->shopify_line_item_id)))
            ->where(fn ($query) => $query->whereNotNull('purchase_started_at')->orWhereNotNull('purchased_at'))->exists()) {
            $this->fail('unavailable');
        }

        return $item;
    }

    private function productFor(AliExpressProcurementItem $item): array
    {
        $variant = AliExpressSelectionSku::query()->where('sku_key', $item->sku_key)->where('is_enabled', true)->first();
        $productId = (string) ($variant ? AliExpressSelectionProduct::query()->whereKey($variant->product_id)->value('supplier_product_id') : null);
        $memo = AliExpressProcurementApp::query()->find(AliExpressProcurementApp::CONFIGURATION_ID)?->orderMemo();
        return [
            'product_id' => $productId, 'product_count' => $item->quantity,
            'supplier_sku' => $variant?->supplier_sku, 'sku_attr' => $variant?->supplier_sku_attr,
            ...($memo !== null ? ['order_memo' => $memo] : []),
        ];
    }

    private function checkProduct(array $product): void
    {
        if (!ctype_digit($product['product_id']) || !ctype_digit((string) $product['supplier_sku']) || blank($product['sku_attr'])) {
            $this->fail('variant_missing');
        }
    }

    private function localAddress(AliExpressProcurementItem $item): array
    {
        $order = LogisticsOrder::query()->find($item->logistics_order_id);
        $source = json_decode((string) $order?->shopify_payload, true, flags: JSON_BIGINT_AS_STRING);
        if (!$order || !is_array($source) || blank($item->shop_domain)
            || strtolower(trim((string) $order->source_shop_domain)) !== $item->shop_domain
            || $this->shopifyId($order->shopify_order_id, 'Order') !== (string) $item->shopify_order_id) {
            $this->fail('source_unavailable');
        }
        $sourceId = $source['id'] ?? $source['legacyResourceId'] ?? null;
        $payment = strtoupper((string) ($source['displayFinancialStatus'] ?? $source['financial_status'] ?? ''));
        $fulfillment = strtoupper((string) ($source['displayFulfillmentStatus'] ?? $source['fulfillment_status'] ?? ''));
        if (($sourceId !== null && $this->shopifyId($sourceId, 'Order') !== (string) $item->shopify_order_id)
            || !empty($source['cancelledAt']) || !empty($source['cancelled_at']) || $payment !== 'PAID'
            || !in_array($fulfillment, ['', 'UNFULFILLED', 'UNSHIPPED'], true)) {
            $this->fail('source_not_ready');
        }
        $lines = data_get($source, 'lineItems.nodes', $source['line_items'] ?? []);
        $line = collect($lines)->first(fn ($entry) => is_array($entry)
            && $this->shopifyId($entry['id'] ?? null, 'LineItem') === (string) $item->shopify_line_item_id);
        $quantity = $line['currentQuantity'] ?? $line['current_quantity'] ?? $line['quantity'] ?? 0;
        $matches = trim((string) ($line['sku'] ?? '')) === $item->sku && (int) $quantity === $item->quantity;
        $address = $source['shippingAddress'] ?? $source['shipping_address'] ?? [];
        $countryName = trim((string) ($address['country'] ?? ''));
        $country = trim((string) ($address['countryCodeV2'] ?? $address['countryCode'] ?? $address['country_code'] ?? ''));
        if ($country === '' && preg_match('/^[a-z]{2}$/i', $countryName)) {
            $country = $countryName;
        }
        $mapped = [
            'contact_person' => trim((string) ($address['name'] ?? '')), 'mobile_no' => trim((string) ($address['phone'] ?? '')),
            'country' => strtoupper($country), 'province' => trim((string) ($address['province'] ?? '')),
            'city' => trim((string) ($address['city'] ?? '')), 'address' => trim((string) ($address['address1'] ?? '')),
            'address2' => trim((string) ($address['address2'] ?? '')), 'zip' => trim((string) ($address['zip'] ?? '')),
        ];

        return [$mapped, $matches, $countryName];
    }

    private function validateAddress(array $address): array
    {
        $mapped = [];
        foreach (['contact_person', 'mobile_no', 'country', 'province', 'city', 'address', 'address2', 'zip'] as $field) {
            $mapped[$field] = trim((string) ($address[$field] ?? ''));
        }
        $mapped['country'] = strtoupper($mapped['country']);
        $required = ['contact_person', 'mobile_no', 'country', 'city', 'address', 'zip'];
        $valid = [
            'country' => preg_match('/^[A-Z]{2}$/', $mapped['country']),
            'mobile_no' => preg_match('/^\+?[\d .()\-]{7,25}$/', $mapped['mobile_no']),
        ];
        if ($mapped['country'] === 'US') {
            $required[] = 'province';
            $phone = preg_replace('/[^\d+]/', '', $mapped['mobile_no']);
            $valid['zip'] = preg_match('/^\d{5}(?:-\d{4})?$/', $mapped['zip']);
            $valid['mobile_no'] = preg_match('/^(?:\+?1)?(\d{10})$/', $phone, $digits);
            if ($valid['mobile_no']) {
                $mapped['phone_country'] = '+1';
                $mapped['mobile_no'] = $digits[1];
            }
        }
        $mapped['full_name'] = $mapped['contact_person'];
        $problems = [];
        foreach ($required as $field) {
            $label = __('aliexpress.purchase.'.($field === 'country' ? 'country_code' : $field));
            if ($mapped[$field] === '') {
                $problems[$field === 'country' ? 'country_code' : $field] = __('aliexpress.purchase.field_missing', ['field' => $label]);
            } elseif (isset($valid[$field]) && !$valid[$field]) {
                $problems[$field === 'country' ? 'country_code' : $field] = __('aliexpress.purchase.field_invalid', ['field' => $label]);
            }
        }

        return [$mapped, $problems];
    }

    private function shopifyId(mixed $value, string $type): ?string
    {
        $id = is_string($value) || is_int($value) ? (string) $value : '';
        $prefix = 'gid://shopify/'.$type.'/';
        $id = str_starts_with($id, $prefix) ? substr($id, strlen($prefix)) : $id;

        return ctype_digit($id) ? $id : null;
    }

    private function fingerprint(AliExpressProcurementItem $item, array $product): string
    {
        return hash('sha256', $this->encode([$item->source_key, $item->sku, $product]));
    }

    private function encode(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['purchase' => __('aliexpress.purchase.'.$message)]);
    }
}
