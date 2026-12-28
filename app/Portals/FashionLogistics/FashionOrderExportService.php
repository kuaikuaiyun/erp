<?php

namespace App\Portals\FashionLogistics;

use App\Models\FashionLogisticsOrder;
use App\Portals\Logistics\StreamedXlsxWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FashionOrderExportService
{
    public function __construct(private readonly StreamedXlsxWriter $writer) {}

    public function download(Request $request, Builder $orders, string $platform, ?callable $transactionMoney = null): StreamedResponse
    {
        $selection = $request->validate([
            'export_scope' => ['required', 'in:filtered,selected'],
            'selected_ids' => ['required_if:export_scope,selected', 'array', 'max:100'],
            'selected_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ], [
            'export_scope.*' => __('fashion_logistics_order_list.export_invalid_scope'),
            'selected_ids.required_if' => __('fashion_logistics_order_list.export_invalid_selection'),
            'selected_ids.array' => __('fashion_logistics_order_list.export_invalid_selection'),
            'selected_ids.max' => __('fashion_logistics_order_list.export_invalid_selection'),
            'selected_ids.*' => __('fashion_logistics_order_list.export_invalid_selection'),
        ]);
        if ($selection['export_scope'] === 'selected') {
            $orders->whereKey($selection['selected_ids']);
        }
        abort_unless($orders->exists(), 422, __('fashion_logistics_order_list.export_empty'));

        $orders->addSelect([
            'payment_method', 'payment_method_title', 'transaction_id', 'shipping_amount', 'tax_amount',
            'source_order_created_at', 'source_order_timezone', 'paid_at', 'paid_at_utc',
            'order_modified_at', 'completed_at', 'source_synced_at',
        ])->with(['items' => static fn ($items) => $items
            ->select(['id', 'fashion_logistics_order_id', 'product_name', 'sku', 'quantity'])
            ->orderBy('id')]);
        if ($platform === 'nbc') {
            $orders->addSelect('source_payload');
        }

        $columns = $this->columns($platform);
        $sheetName = __('fashion_logistics_order_list.list');

        return $this->writer->response(
            $sheetName.'-'.$platform.'-'.now('Asia/Shanghai')->format('Ymd-His').'.xlsx',
            $sheetName,
            array_values($columns),
            function () use ($orders, $columns, $platform, $transactionMoney): iterable {
                foreach ($orders->lazyByIdDesc(200) as $order) {
                    $row = $this->row($order, $platform, $transactionMoney);
                    $wrapFields = ['product', 'sku', 'quantity', ...ShoplinePaymentReferences::FIELDS];
                    $lineCount = 1;
                    $cells = [];
                    foreach (array_keys($columns) as $key) {
                        $value = $row[$key] ?? null;
                        $wrap = in_array($key, $wrapFields, true);
                        if ($wrap) {
                            $lineCount = max($lineCount, substr_count((string) $value, "\n") + 1);
                        }
                        $cells[] = [
                            'value' => $value,
                            'type' => in_array($key, ['amount', 'shipping', 'discount', 'tax', 'actual_amount', 'goods', 'insurance', 'tip', 'offer', 'refund', 'items_count'], true) ? 'decimal' : 'text',
                            'wrap' => $wrap,
                        ];
                    }

                    yield ['cells' => $cells, 'height' => min(120, $lineCount * 18)];
                }
            },
        );
    }

    private function columns(string $platform): array
    {
        $columns = [
            'platform' => ['platform', 14], 'order_number' => ['order_number', 25], 'external_id' => ['external_id', 25],
            'source_created_time' => ['source_created_time', 27], 'source_timezone' => ['export_source_timezone', 19],
            'created_at' => ['stored_created_time', 25],
            'paid_at' => ['paid_at', 22], 'modified_at' => ['modified_at', 22], 'completed_at' => ['completed_at', 22], 'synced_at' => ['synced_at', 22],
            'store_name' => ['store_name', 22], 'shop_domain' => ['shop_domain', 28], 'store_login_url' => ['store_login_url', 36],
            'order_store_name' => ['export_order_store_name', 22], 'domain' => ['export_order_domain', 28],
            'owner' => ['owner', 20], 'user' => ['user', 16], 'operation_department' => ['operation_department', 20],
            'team' => ['team', 20], 'region' => ['region', 14],
            'project' => ['project', 24],
            'order_status' => ['order_status', 16],
        ];
        if ($platform !== 'xshoppy') {
            $columns += ['payment_status' => ['payment_status', 16], 'fulfillment_status' => ['fulfillment_status', 16], 'marketing_source' => ['marketing_source', 18]];
        }
        $columns += [
            'customer' => ['customer', 24], 'email' => ['detail_email', 28], 'phone' => ['detail_phone', 22],
            'payment_method' => ['payment_method', 22], 'transaction_id' => ['transaction', 28],
        ];
        if ($platform === 'shopline') {
            foreach (ShoplinePaymentReferences::FIELDS as $field) {
                $columns[$field] = ['shopline_payment.references.'.$field, 30];
            }
        }
        if ($platform === 'nbc') {
            $columns += ['actual_currency' => ['export_transaction_currency', 16], 'actual_amount' => ['nbc_orders.payment_breakdown.transaction', 18]];
            $columns += [
                'nbc_payment_method' => ['payment_method', 22], 'nbc_payment_type' => ['payment_channel', 18],
                'nbc_payment_note' => ['payment_result', 24], 'nbc_payment_id' => ['payment_id', 16],
                'nbc_transaction_no' => ['transaction', 28],
            ];
        }
        $columns += [
            'currency' => ['export_currency', 13], 'amount' => ['export_order_amount', 16],
            'shipping' => ['nbc_orders.payment_breakdown.shipping', 15], 'discount' => ['discount', 15], 'tax' => ['nbc_orders.payment_breakdown.tax', 15],
        ];
        if ($platform === 'nbc') {
            $columns += [
                'goods' => ['nbc_orders.payment_breakdown.goods', 16], 'insurance' => ['nbc_orders.payment_breakdown.insurance', 15],
                'tip' => ['nbc_orders.payment_breakdown.tip', 15], 'offer' => ['nbc_orders.payment_breakdown.offer', 15], 'refund' => ['nbc_orders.payment_breakdown.refund', 15],
            ];
        }
        $columns += ['product' => ['product', 38], 'sku' => ['sku', 24], 'quantity' => ['quantity', 12], 'items_count' => ['export_items_count', 14]];

        return array_map(static fn (array $column): array => [
            'label' => __(str_starts_with($column[0], 'nbc_orders.') ? $column[0] : 'fashion_logistics_order_list.'.$column[0]),
            'width' => $column[1],
        ], $columns);
    }

    private function row(FashionLogisticsOrder $order, string $platform, ?callable $transactionMoney): array
    {
        $store = $order->store;
        $isNbcList = $platform === 'nbc';
        $row = [
            'platform' => $isNbcList ? __('nbc_orders.platforms.'.$order->source_platform) : ($platform === 'xshoppy' ? 'XShoppy' : 'Shopline'),
            'order_number' => $isNbcList ? $order->order_number : ($order->order_number ?: $order->external_order_id),
            'external_id' => $order->external_order_id,
            'source_created_time' => $order->source_order_created_at?->format('Y-m-d H:i:s'),
            'source_timezone' => $order->source_order_timezone,
            'created_at' => $order->order_created_at?->format('Y-m-d H:i:s'),
            'paid_at' => ($isNbcList ? $order->paid_at_utc : $order->paid_at)?->format('Y-m-d H:i:s'),
            'modified_at' => ($isNbcList ? $order->order_modified_at?->copy()->setTimezone('Asia/Shanghai') : $order->order_modified_at)?->format('Y-m-d H:i:s'),
            'completed_at' => $order->completed_at?->format('Y-m-d H:i:s'),
            'synced_at' => ($isNbcList ? $order->source_synced_at?->copy()->setTimezone('Asia/Shanghai') : $order->source_synced_at)?->format('Y-m-d H:i:s'),
            'store_name' => $store?->shop_name, 'store_login_url' => $store?->shop_login_url,
            'order_store_name' => $order->store_name, 'domain' => $order->source_domain,
            ...FashionOrderOperations::values($order),
            'user' => $store?->user_name,
            'customer' => $order->customer_name, 'email' => $order->customer_email, 'phone' => $order->customer_phone,
            'payment_method' => $order->payment_method_title ?: $order->payment_method, 'transaction_id' => $order->transaction_id,
            'currency' => $order->currency, 'amount' => $order->total_amount, 'shipping' => $order->shipping_amount,
            'discount' => $order->discount_amount, 'tax' => $order->tax_amount,
            'product' => $order->items->map(fn ($item) => $item->product_name ?: __('fashion_logistics_order_list.unnamed_product'))->implode("\n"),
            'sku' => $order->items->map(fn ($item) => $item->sku ?: '—')->implode("\n"),
            'quantity' => $order->items->map(fn ($item) => rtrim(rtrim($item->quantity, '0'), '.'))->implode("\n"),
            'items_count' => $order->items_count,
        ];

        if ($isNbcList) {
            $source = $order->source_payload ?? [];
            $actual = $transactionMoney(data_get($source, 'transaction.amount'), data_get($source, 'transaction.currency_code'), $order->currency);
            $row += [
                'order_status' => __('nbc_orders.orders')[$order->status] ?? __('nbc_orders.unknown'),
                'payment_status' => __('nbc_orders.payments.230'),
                'fulfillment_status' => __('nbc_orders.fulfillments')[$order->fulfillment_status] ?? __('nbc_orders.unknown'),
                'marketing_source' => __('nbc_orders.sources')[$order->marketing_source] ?? __('nbc_orders.unknown'),
                'actual_currency' => $actual['currency'] ?? null, 'actual_amount' => $actual['amount'] ?? null,
                'nbc_payment_method' => data_get($source, 'transaction.payment_method'),
                'nbc_payment_type' => data_get($source, 'transaction.payment_type'),
                'nbc_payment_note' => data_get($source, 'transaction.note'),
                'nbc_payment_id' => data_get($source, 'transaction.payment_id'),
                'nbc_transaction_no' => data_get($source, 'transaction.transaction_no') ?: $order->transaction_id,
                'goods' => $source['current_subtotal_price'] ?? null, 'insurance' => $source['current_insurance_price'] ?? null,
                'tip' => $source['current_tip_price'] ?? null, 'offer' => $source['current_offer_price'] ?? null, 'refund' => $source['refund_price'] ?? null,
            ];
        } elseif ($platform === 'shopline') {
            foreach (ShoplinePaymentReferences::fromDetails($order->shopline_payment_details) as $field => $values) {
                $row[$field] = implode("\n", $values);
            }
            $fulfillment = strtolower(trim((string) $order->fulfillment_status));
            if ($fulfillment === '' || $fulfillment === 'null') {
                $fulfillment = 'unshipped';
            }
            $row += [
                'order_status' => __('fashion_logistics_order_list.shopline_statuses')[$order->status] ?? ($order->status ?: __('fashion_logistics_order_list.unknown')),
                'payment_status' => __('fashion_logistics_order_list.shopline_payments')[$order->payment_status] ?? ($order->payment_status ?: __('fashion_logistics_order_list.unknown_payment')),
                'fulfillment_status' => __('fashion_logistics_order_list.shopline_fulfillments')[$fulfillment] ?? $order->fulfillment_status,
                'marketing_source' => __('fashion_logistics_order_list.shopline_sources')[$order->marketing_source] ?? __('fashion_logistics_order_list.unknown_source'),
            ];
        } else {
            $row['order_status'] = __('fashion_logistics_order_list.xshoppy_statuses')[$order->status] ?? ($order->status ?: __('fashion_logistics_order_list.unknown'));
        }

        return $row;
    }
}
