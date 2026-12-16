@php
    $productTitle = $item->product_title ?: ($line?->product_title ?: ($item->selection_name ?: $blank));
    $productTitle = \App\Portals\Operation\AliExpressProductDetailService::catalogText($productTitle) ?: $blank;
@endphp
<div class="logistics-sale-product-detail-item">
    <div class="logistics-sale-product-detail-skus">
        <span class="logistics-sale-product-detail-sku is-original">
            <b>{{ __('logistics.orders.sale_product_detail_labels.shopify_sku') }}</b><span title="{{ $item->sku }}">{{ $item->sku }}</span>
        </span>
    </div>
    <div class="logistics-sale-product-detail-metrics">
        <span><b>{{ __('logistics.orders.sale_product_detail_labels.quantity') }}</b>{{ $item->quantity }}</span>
    </div>
    <div class="logistics-sale-product-detail-name">
        <b>{{ __('logistics.orders.sale_product_detail_labels.shopify_product') }}</b><span title="{{ $productTitle }}">{{ $productTitle }}</span>
    </div>
    <div class="logistics-sale-product-detail-metrics">
        <span><b>{{ __('aliexpress.fields.line_id') }}</b> {{ $item->shopify_line_item_id }}</span>
    </div>
    <div class="logistics-sale-product-detail-skus">
        @foreach (['procurement_supplier_sku' => $item->supplier_sku, 'procurement_supplier_sku_attr' => $item->supplier_sku_attr] as $field => $value)
            <div class="logistics-sale-product-detail-sku">
                <b>{{ __('aliexpress.fields.'.$field) }}</b><span>{{ filled($value) ? $value : $blank }}</span>
            </div>
        @endforeach
    </div>
</div>
@if (!empty($additionalProducts[$item->listKey()]))
    <div class="logistics-sale-product-detail-item">
        <strong>{{ __('aliexpress.fields.other_order_products') }}</strong>
    </div>
    @foreach ($additionalProducts[$item->listKey()] as $otherProduct)
        <div class="logistics-sale-product-detail-item">
            <div class="logistics-sale-product-detail-name">
                <b>{{ __('logistics.orders.sale_product_detail_labels.shopify_product') }}</b>
                @php($otherTitle = \App\Portals\Operation\AliExpressProductDetailService::catalogText((string) $otherProduct['title']) ?: $blank)
                <span title="{{ $otherTitle }}">{{ $otherTitle }}</span>
            </div>
            <div class="logistics-sale-product-detail-skus">
                <span class="logistics-sale-product-detail-sku is-original">
                    <b>{{ __('logistics.orders.sale_product_detail_labels.shopify_sku') }}</b>
                    <span title="{{ $otherProduct['sku'] }}">{{ $otherProduct['sku'] ?: $blank }}</span>
                </span>
            </div>
            <div class="logistics-sale-product-detail-metrics">
                <span><b>{{ __('logistics.orders.sale_product_detail_labels.quantity') }}</b>{{ $otherProduct['quantity'] }}</span>
            </div>
        </div>
    @endforeach
@endif
