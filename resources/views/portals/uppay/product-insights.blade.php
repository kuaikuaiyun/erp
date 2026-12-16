@php
    $tab = $filters['tab'];
    $unit = $filters['unit'] ?? 'month';
    $columns = match ($tab) {
        'trend' => ['period', 'order_count', 'dispute_count', 'dispute_rate', 'operation'],
        'sources' => ['product', 'code', 'shop', 'owner', 'group', 'sku', 'order_count', 'dispute_count', 'dispute_rate'],
        'history' => ['at', 'actor', 'operation', 'description'],
    };
@endphp
@if($tab === 'trend')
    <div class="uppay-unit">
        @foreach(['day', 'week', 'month'] as $choice)
            <button type="button" class="flt-btn" data-period-unit="{{ $choice }}" aria-pressed="{{ $unit === $choice ? 'true' : 'false' }}">{{ __('uppay_catalog.'.$choice) }}</button>
        @endforeach
        <span>{{ __('uppay_catalog.trend_help') }}</span>
    </div>
    <canvas data-dispute-chart role="img" aria-label="{{ __('uppay_catalog.trend_help') }}" hidden></canvas>
@endif
<div class="flt-table-scroll uppay-insights">
    <table>
        <thead><tr>
            @foreach($columns as $key)
                <th>{{ __(in_array($key, ['product', 'operation', 'sku', 'order_count', 'dispute_count', 'dispute_rate']) ? 'uppay_products.'.$key : 'uppay_catalog.'.$key) }}</th>
            @endforeach
        </tr></thead>
        <tbody>
        @forelse($rows as $row)
            <tr>
            @if($tab === 'history')
                @php
                    $data = json_decode($row->payload, true);
                    $codes = array_map([\App\Portals\Uppay\ProductAnalysisStore::class, 'code'], $data['ids'] ?? [$row->product_id]);
                @endphp
                <td>{{ $row->created_at }}</td>
                <td>{{ $actors->get($row->actor_id) ?: __('uppay_products.account_id', ['id' => $row->actor_id]) }}</td>
                <td>{{ __('uppay_catalog.'.$row->action) }}</td>
                <td>
                    {{ implode(' / ', $codes) }}
                    @if($row->action === 'merge')
                        → {{ \App\Portals\Uppay\ProductAnalysisStore::code($data['main']) }} · {{ $data['title'] }}
                    @endif
                    @if(isset($data['name'])) · {{ $data['name'] ?: __('uppay_catalog.untagged') }} @endif
                </td>
            @else
                @php $rate = 100 * $row->dispute_count / $row->order_count; @endphp
                @if($tab === 'trend')
                    @php
                        $period = match ($unit) {
                            'month' => substr($row->start, 0, 7),
                            'week' => $row->start.' – '.$row->end,
                            default => $row->start,
                        };
                    @endphp
                    <td>{{ $row->start ? $period : __('uppay_catalog.undated') }}</td>
                @else
                    <td><div class="uppay-product-label">
                        @include('portals.uppay.product-thumb', ['image' => $row->image_url, 'title' => $row->product_name])
                        {{ $row->product_name ?: __('uppay_products.unnamed') }}
                    </div></td>
                    <td>{{ \App\Portals\Uppay\ProductAnalysisStore::code($row->group_id) }}</td>
                    <td>{{ $row->shop_name ?: $row->domain }}<small>{{ $row->source_platform }}</small></td>
                    <td>{{ $owners->get($row->owner_user_id) ?: '—' }}</td>
                    <td>{{ __('uppay_products.identity.'.$row->identity_type) }}<small>{{ $row->identity_value }}</small></td>
                    <td>{{ $row->sku ?: '—' }}</td>
                @endif
                <td>{{ number_format($row->order_count) }}</td>
                <td>{{ number_format($row->dispute_count) }}</td>
                <td>{{ number_format($rate, 2) }}%</td>
                @if($tab === 'trend')
                    <td>
                        <button type="button" class="flt-row-action" data-period-from="{{ $row->start }}" data-period-to="{{ $row->end }}"
                            data-rate="{{ $rate }}" data-period-label="{{ $period }}">{{ __('uppay_catalog.view_orders') }}</button>
                    </td>
                @endif
            @endif
            </tr>
        @empty
            <tr><td colspan="{{ count($columns) }}" class="flt-empty">{{ __('uppay_catalog.empty') }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
