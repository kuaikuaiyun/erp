@php
    $costs = collect($skus)->mapWithKeys(fn ($sku) => [
        $sku => \App\Portals\ProductRequests\SkuLogisticsCost::calculate($values[$sku] ?? []),
    ]);
    $amounts = $costs->filter(fn ($cost) => is_float($cost));
    $format = \App\Portals\ProductRequests\SkuLogisticsCost::format(...);
@endphp
@if($costs->isEmpty())
    <span class="text-muted">—</span>
@elseif($costs->count() === 1)
    {{ $format($costs->first()) }}
@else
    <details class="pr-sku-costs">
        <summary>
            {{ $format($amounts->min() ?? '暂无成本') }}@if($amounts->max() > $amounts->min()) – {{ $format($amounts->max()) }}@endif
            <small>{{ $costs->count() }} 个 SKU{{ $amounts->isNotEmpty() && $amounts->count() < $costs->count() ? '，部分缺数据' : '' }}</small>
        </summary>
        @foreach($costs as $sku => $cost)
            <div>{{ $sku }} <strong>{{ $format($cost) }}</strong></div>
        @endforeach
    </details>
@endif
