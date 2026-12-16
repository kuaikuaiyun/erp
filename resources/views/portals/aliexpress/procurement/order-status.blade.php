@php
    $hasTimeout = false;
@endphp
@forelse ($item->purchaseOrderIds() as $purchaseId)
    @php
        $update = $orderUpdates->get($purchaseId);
        if ((string) $update?->purchase_account_id !== (string) $item->purchase_account_id) {
            $update = null;
        }
        $payment = match (true) {
            $update?->payment_status !== null => $update->payment_status,
            $update !== null => 'unknown',
            default => 'awaiting_payment',
        };
        $closed = $payment === 'payment_timeout' || in_array($update?->order_status, ['IN_CANCEL', 'CANCELLED', 'CANCELED', 'CLOSED'], true);
        $hasTimeout = $hasTimeout || $payment === 'payment_timeout';
        $shipping = $closed ? 'closed' : ($update?->shipping_status ?? 'unknown');
    @endphp
    <dl>
        <dt>{{ __('aliexpress.purchase.information.order_ids') }}</dt>
        <dd class="ae-purchase-order-id">{{ $purchaseId }}</dd>
        <dt>{{ __('aliexpress.purchase.information.payment_status') }}</dt>
        <dd>{{ __('aliexpress.purchase.payment_status.'.$payment) }}</dd>
        <dt>{{ __('aliexpress.purchase.information.shipping_status') }}</dt>
        <dd>{{ __('aliexpress.purchase.shipping_status.'.$shipping) }}</dd>
        <dt>{{ __('aliexpress.purchase.information.tracking_number') }}</dt>
        <dd>
            @forelse ($update?->tracking_numbers ?? [] as $trackingNumber)
                <span class="ae-purchase-order-id">{{ $trackingNumber }}</span>
            @empty
                {{ $closed ? __('aliexpress.hints.blank') : __('aliexpress.purchase.information.tracking_pending') }}
            @endforelse
        </dd>
    </dl>
@empty
    <dl>
        <dt>{{ __('aliexpress.purchase.information.order_ids') }}</dt>
        <dd>{{ __('aliexpress.purchase.information.unknown') }}</dd>
    </dl>
@endforelse
@php
    $needsReview = $item->shopify_fulfillment_started_at
        && ($item->shopify_fulfillment_error || $item->shopify_fulfillment_started_at->lte(now()->subMinutes(5)));
    $shopifyStatus = match (true) {
        filled($item->shopify_fulfillment_id) => 'sent',
        $needsReview => 'review',
        filled($item->shopify_fulfillment_error) => 'failed',
        filled($item->shopify_fulfillment_started_at) => 'sending',
        $hasTimeout => 'closed',
        filled($item->shopify_fulfillment_queued_at) => 'queued',
        default => 'pending',
    };
@endphp
<dl class="ae-shopify-push-status">
    <dt>{{ __('aliexpress.shopify_tracking.status_label') }}</dt>
    <dd class="{{ in_array($shopifyStatus, ['failed', 'review'], true) ? 'ae-shopify-push-error' : '' }}"
        @if ($shopifyStatus === 'sent') title="{{ $item->shopify_fulfillment_id }}" @endif>
        {{ __('aliexpress.shopify_tracking.status.'.$shopifyStatus) }}
        @if (in_array($shopifyStatus, ['failed', 'review'], true))
            <span class="ae-shopify-push-reason">{{ \App\Portals\Operation\AliExpressProductDetailService::catalogText((string) $item->shopify_fulfillment_error) ?: __('aliexpress.shopify_tracking.uncertain') }}</span>
        @endif
    </dd>
</dl>
