@php
    $store = $order->store;
    $operation = \App\Portals\FashionLogistics\FashionOrderOperations::values($order);
    $storeFields = [
        'store_name' => $store?->shop_name,
        'shop_domain' => $operation['shop_domain'],
        'store_login_url' => $store?->shop_login_url,
        'owner' => $operation['owner'],
        'user' => $store?->user_name,
        'operation_department' => $operation['operation_department'],
        'team' => $operation['team'],
        'region' => $operation['region'],
        'project' => $operation['project'],
    ];
@endphp
<td class="fashion-order-store-info">
    @foreach ($storeFields as $key => $value)
        @php($value = trim((string) $value))
        <div class="fashion-order-store-field">
            <span class="fashion-order-store-label">{{ $listText($key) }}：</span>
            <span class="fashion-order-store-value">{{ $value !== '' ? $value : '—' }}</span>
        </div>
    @endforeach
</td>
