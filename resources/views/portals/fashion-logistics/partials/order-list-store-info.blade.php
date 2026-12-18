@php
    $store = $order->store;
    $owner = $store?->ownerUser;
    $storeFields = [
        'store_name' => $store?->shop_name,
        'shop_domain' => $store?->domain,
        'store_login_url' => $store?->shop_login_url,
        'owner' => $owner?->name ?: $owner?->username,
        'user' => $store?->user_name,
        'team' => collect($store?->team ?? [])->filter()->implode(' / '),
        'region' => \App\Models\AssistantDomainStore::regionLabels()[$store?->region] ?? null,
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
