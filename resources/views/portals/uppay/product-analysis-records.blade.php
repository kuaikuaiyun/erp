@php
    $sortColumns = ['order_count', 'dispute_count', 'dispute_rate'];
    $activeSort = $filters['sort'] ?? 'order_count';
    $activeDirection = $filters['direction'] ?? 'desc';
@endphp
<div class="flt-table-scroll">
    <table>
        <thead><tr>
            @foreach(['product', 'store', 'order_count', 'dispute_count', 'dispute_rate', 'operation'] as $heading)
                @if(in_array($heading, $sortColumns, true))
                    @php
                        $sorted = $activeSort === $heading;
                        $nextDirection = $sorted && $activeDirection === 'desc' ? 'asc' : 'desc';
                        $headingText = __('uppay_products.'.$heading);
                        $sortAction = __('uppay_products.sort_'.$nextDirection, ['field' => $headingText]);
                    @endphp
                    <th scope="col" @if($sorted) aria-sort="{{ $activeDirection === 'asc' ? 'ascending' : 'descending' }}" @endif>
                        <a class="uppay-product-sort" href="{{ route('uppay.product-analysis.index', array_replace($filters, ['sort' => $heading, 'direction' => $nextDirection])) }}"
                            aria-label="{{ $sortAction }}" title="{{ $sortAction }}" data-loading="off">
                            {{ $headingText }} <i class="fa fa-sort{{ $sorted ? '-'.$activeDirection : '' }}" aria-hidden="true"></i>
                        </a>
                    </th>
                @else
                    <th scope="col">{{ __('uppay_products.'.$heading) }}</th>
                @endif
            @endforeach
        </tr></thead>
        <tbody>
            @forelse($products as $product)
                <tr>
                    <td class="flt-name"><div class="uppay-product-label">
                        @if(preg_match('~^https?://~i', $product->image_url ?? ''))
                            <button type="button" class="uppay-product-thumb" data-product-image-preview aria-label="{{ __('uppay_products.preview_image') }}">
                                <img src="{{ $product->image_url }}" alt="{{ $product->product_name ?? '' }}" width="42" height="42" loading="lazy" referrerpolicy="no-referrer">
                            </button>
                        @endif
                        <div>
                            <strong>{{ $product->product_name ?: __('uppay_products.unnamed') }}</strong>
                            @if($product->identity_type === 'unidentified')<small>{{ __('uppay_products.unidentified') }}</small>@endif
                        </div>
                    </div></td>
                    <td>{{ $product->shop_name ?: $product->domain }}<br><small>{{ $product->source_platform }}</small></td>
                    <td>{{ number_format($product->order_count) }}</td>
                    <td>{{ number_format($product->dispute_count) }}</td>
                    <td>{{ number_format($product->dispute_rate, 2) }}%</td>
                    <td><button type="button" class="flt-btn" data-product-detail-url="{{ route('uppay.product-analysis.detail', [
                        'store_id' => $product->assistant_domain_store_id,
                        'platform' => $product->source_platform,
                        'identity_type' => $product->identity_type,
                        'identity_value' => $product->identity_value,
                        'from' => $filters['from'] ?? null,
                        'to' => $filters['to'] ?? null,
                    ]) }}" data-product-title="{{ $product->product_name ?: __('uppay_products.unnamed') }}"
                        data-product-store="{{ $product->shop_name ?: $product->domain }}" data-product-platform="{{ $product->source_platform }}">{{ __('uppay_products.view_detail') }}</button></td>
                </tr>
            @empty
                <tr><td colspan="6" class="flt-empty">{{ __('uppay_products.empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<nav class="flt-pagination" aria-label="{{ __('uppay_products.pagination') }}" data-loading="off">
    <form method="get" action="{{ route('uppay.product-analysis.index') }}">
        @foreach(collect($filters)->except('per_page')->filter(fn ($value) => filled($value)) as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        <label>{{ __('uppay_products.per_page') }}
            <select name="per_page" data-product-page-size>
                @foreach([20, 50, 100] as $size)
                    <option value="{{ $size }}" @selected($products->perPage() === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </label>
    </form>
    @if($products->previousPageUrl())
        <a class="flt-btn" href="{{ $products->previousPageUrl() }}">{{ __('uppay_products.previous') }}</a>
    @else
        <button class="flt-btn" type="button" disabled>{{ __('uppay_products.previous') }}</button>
    @endif
    <strong>{{ __('uppay_products.page_label', ['page' => $products->currentPage(), 'pages' => $products->lastPage()]) }}</strong>
    @if($products->nextPageUrl())
        <a class="flt-btn" href="{{ $products->nextPageUrl() }}">{{ __('uppay_products.next') }}</a>
    @else
        <button class="flt-btn" type="button" disabled>{{ __('uppay_products.next') }}</button>
    @endif
    @if($products->hasPages())
        <form method="get" action="{{ route('uppay.product-analysis.index') }}">
            @foreach(collect($filters)->filter(fn ($value) => filled($value)) as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            <input name="page" type="number" min="1" max="{{ $products->lastPage() }}" required aria-label="{{ __('uppay_products.jump_placeholder') }}" placeholder="{{ __('uppay_products.jump_placeholder') }}">
            <button class="flt-btn flt-primary" type="submit">{{ __('uppay_products.jump') }}</button>
        </form>
    @endif
</nav>
