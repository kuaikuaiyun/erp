@php
    $title = __('aliexpress.related_orders.title', ['sku' => $selection->sku]);
    $blank = __('aliexpress.hints.blank');
    $money = fn ($value) => $value === null ? $blank : number_format((float) $value, 2, '.', ',');
    $quantity = fn ($value) => rtrim(rtrim(number_format((float) $value, 4, '.', ','), '0'), '.');
@endphp
<div data-ae-related-orders data-ae-title="{{ $title }}">
    <div class="flt-dialog-content">
        <div class="flt-stat-grid ae-related-stats" aria-label="{{ __('frontend_list_template.stats_title') }}">
            @foreach ([
                'order_count' => $quantity($summary->order_count),
                'sku_quantity' => $quantity($summary->sku_quantity),
                'order_total' => $money($summary->order_amount),
                'sku_total' => $money($summary->sku_amount),
            ] as $key => $value)
                <article class="flt-stat"><div><h3>{{ __('aliexpress.related_orders.'.$key) }}</h3><p><strong>{{ $value }}</strong></p></div></article>
            @endforeach
        </div>
        <p class="ae-order-hint">{{ __('aliexpress.related_orders.amount_hint') }}</p>
        @if ($orders->isEmpty())
            <p>{{ __('aliexpress.related_orders.empty') }}</p>
        @else
            <div class="flt-table-scroll ae-related-table" tabindex="0" aria-label="{{ __('aliexpress.related_orders.action') }}">
                <table>
                    <caption class="flt-sr-only">{{ $title }}</caption>
                    <thead><tr>
                        @foreach (['store', 'order', 'order_created_at'] as $column)<th scope="col">{{ __('aliexpress.fields.'.$column) }}</th>@endforeach
                        @foreach (['sku_quantity', 'order_total', 'sku_total', 'payment_status', 'refund_status'] as $column)<th scope="col">{{ __('aliexpress.related_orders.'.$column) }}</th>@endforeach
                    </tr></thead>
                    <tbody>
                    @foreach ($orders as $order)
                        @php
                            $refundStatus = match ($order->payment_status) {
                                'REFUNDED', __('aliexpress.related_orders.refunded') => 'refunded',
                                'PARTIALLY_REFUNDED', __('aliexpress.related_orders.partially_refunded') => 'partially_refunded',
                                default => $order->refunded_at || $order->shopify_refund_amount_usd > 0 || $order->channel_refund_amount_usd > 0 ? 'has_refund' : 'no_refund',
                            };
                        @endphp
                        <tr>
                            <td class="flt-name" title="{{ $order->source_shop_domain }}">{{ $order->store_name ?: $order->source_shop_domain }}</td>
                            <td>{{ $order->shopify_order_number ?: $order->shopify_order_id }}</td>
                            <td class="flt-time">{{ $order->order_created_at ? \Illuminate\Support\Carbon::parse($order->order_created_at, 'UTC')->timezone('Asia/Shanghai')->format('Y-m-d H:i') : $blank }}</td>
                            <td>{{ $quantity($order->sku_quantity) }}</td>
                            <td>{{ $money($order->paid_amount_usd) }}</td>
                            <td>{{ $money($order->sku_amount) }}</td>
                            <td>{{ $order->payment_status ?: $blank }}</td>
                            <td>{{ __('aliexpress.related_orders.'.$refundStatus) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if ($orders->hasPages() || !$orders->onFirstPage())
            <nav class="flt-pagination" aria-label="{{ __('frontend_list_template.pagination') }}">
                @if ($orders->onFirstPage())<button type="button" class="flt-btn" disabled>{{ __('frontend_list_template.previous') }}</button>@else<a class="flt-btn" href="{{ $orders->previousPageUrl() }}" data-ae-orders-url="{{ $orders->previousPageUrl() }}">{{ __('frontend_list_template.previous') }}</a>@endif
                <strong>{{ $orders->currentPage() }}</strong>
                @if ($orders->hasMorePages())<a class="flt-btn" href="{{ $orders->nextPageUrl() }}" data-ae-orders-url="{{ $orders->nextPageUrl() }}">{{ __('frontend_list_template.next') }}</a>@else<button type="button" class="flt-btn" disabled>{{ __('frontend_list_template.next') }}</button>@endif
            </nav>
        @endif
    </div>
    <footer>
        <button type="button" class="flt-btn" data-ae-orders-back hidden>{{ __('aliexpress.related_orders.back_to_skus') }}</button>
        <button type="button" class="flt-btn" data-ae-close>{{ __('frontend_list_template.close') }}</button>
    </footer>
</div>
