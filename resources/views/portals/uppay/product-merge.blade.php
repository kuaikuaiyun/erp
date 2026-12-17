@php
    $main = $rows->first();
    $tags = $rows->pluck('tag_name')->filter(fn ($name) => $name !== null)->uniqueStrict();
@endphp
<input type="hidden" name="version" value="{{ $version }}">
<p>{{ __('uppay_catalog.merge_help') }}</p>
<div class="flt-table-scroll uppay-insights">
    <table>
        <thead><tr>
            <th>{{ __('uppay_catalog.main') }}</th><th>{{ __('uppay_catalog.image') }}</th>
            <th>{{ __('uppay_products.product') }}</th><th>{{ __('uppay_catalog.category') }} / {{ __('uppay_catalog.tag') }}</th>
            <th>{{ __('uppay_products.store') }}</th><th>{{ __('uppay_products.order_count') }}</th>
            <th>{{ __('uppay_products.dispute_count') }}</th>
        </tr></thead>
        <tbody>
        @foreach($rows as $id => $row)
            @php $code = \App\Portals\Uppay\ProductAnalysisStore::code($id); @endphp
            <tr>
                <td><label class="uppay-inline">
                    <input type="radio" name="main" value="{{ $id }}" data-title="{{ $row->product_name }}" @checked($loop->first)>{{ $code }}
                </label></td>
                <td><div class="uppay-product-label">
                    <input type="radio" name="image" value="{{ $id }}" aria-label="{{ $code }}" @checked($loop->first)>
                    @include('portals.uppay.product-thumb', ['image' => $row->image_url, 'title' => $row->product_name])
                </div></td>
                <td>{{ $row->product_name ?: __('uppay_products.unnamed') }}</td>
                <td>{{ $row->category_name ?? __('uppay_catalog.uncategorized') }} / {{ $row->tag_name ?? __('uppay_catalog.untagged') }}</td>
                <td>{{ $row->shop_name ?: $row->domain }} · {{ $row->source_platform }}</td>
                <td>{{ number_format($row->order_count) }}</td><td>{{ number_format($row->dispute_count) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<p class="uppay-combined">{{ __('uppay_catalog.combined', [
    'orders' => number_format($totals->order_count), 'disputes' => number_format($totals->dispute_count),
    'rate' => number_format(100 * $totals->dispute_count / $totals->order_count, 2),
]) }}</p>
<label>{{ __('uppay_catalog.display_name') }}<input name="title" value="{{ $main->product_name }}" required maxlength="500"></label>
<label>{{ $tags->count() > 1 ? __('uppay_catalog.conflict') : __('uppay_catalog.tag') }}
    <input name="tag_name" list="uppay-tag-options" value="{{ $tags->count() === 1 ? $tags->first() : '' }}"
        maxlength="80" @required($tags->isNotEmpty()) placeholder="{{ __('uppay_catalog.type_tag') }}">
</label>
