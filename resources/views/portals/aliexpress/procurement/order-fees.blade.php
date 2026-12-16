@forelse ($item->purchaseOrderIds() as $purchaseId)
    @php
        $record = $orderUpdates->get($purchaseId);
        $fees = $record?->purchase_account_id !== null && (string) $record->purchase_account_id === (string) $item->purchase_account_id
            ? $record->fee_details : null;
    @endphp
    <div class="ae-fee-group">
        @if ($loop->count > 1)<div class="ae-purchase-order-id">{{ $purchaseId }}</div>@endif
        @if ($fees)
            <dl class="ae-fees">
                @foreach (\App\Portals\AliExpress\ProcurementOrderDetails::FEES as $field)
                    @php($money = $fees[$field] ?? null)
                    <dt>{{ __('aliexpress.purchase.fees.'.$field) }}</dt>
                    <dd>@if ($money){{ $money['amount'] }} {{ $money['currency_code'] }}@else{{ __('aliexpress.hints.blank') }}@endif</dd>
                @endforeach
            </dl>
        @else
            {{ __('aliexpress.purchase.information.unknown') }}
        @endif
    </div>
@empty
    {{ __('aliexpress.hints.blank') }}
@endforelse
