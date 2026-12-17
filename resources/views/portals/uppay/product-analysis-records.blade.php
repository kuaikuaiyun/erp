@php
    $level = $filters['view'] ?? 'products';
    $grouped = in_array($level, ['categories', 'tags'], true);
    $primary = $level === 'categories';
    $selectable = !$grouped && $canEdit;
    $columns = match ($level) {
        'categories' => ['category', 'tag_count', 'product_count', 'store_count'],
        'tags' => ['category', 'tag', 'product_count', 'store_count'],
        default => ['product', 'code', 'category', 'tag', 'store_count'],
    };
    $context = Illuminate\Support\Arr::except($filters, ['sort', 'direction', 'per_page', 'page']);
    $sortColumns = ['order_count', 'dispute_count', 'dispute_rate'];
    $activeSort = $filters['sort'] ?? 'order_count';
    $activeDirection = $filters['direction'] ?? 'desc';
@endphp
<div class="flt-table-scroll">
    <table @if($grouped) data-classification-level="{{ $level }}" @endif>
        <thead><tr>
            @if($selectable)
                <th class="uppay-check"><input type="checkbox" data-pick-page aria-label="{{ __('uppay_catalog.check_page') }}"></th>
            @endif
            @foreach([...$columns, ...$sortColumns, 'operation'] as $heading)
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
                    <th scope="col">{{ __(in_array($heading, ['product', 'operation']) ? 'uppay_products.'.$heading : 'uppay_catalog.'.$heading) }}</th>
                @endif
            @endforeach
        </tr></thead>
        <tbody>
            @forelse($products as $product)
                @php
                    $id = $product->group_id ?? 0;
                    $tag = $product->tag_name ?? __('uppay_catalog.untagged');
                    $category = $product->category_name ?? __('uppay_catalog.uncategorized');
                    $title = $grouped ? ($primary ? $category : $tag) : ($product->product_name ?: __('uppay_products.unnamed'));
                    $field = $grouped ? ($primary ? 'category' : 'tag') : 'product';
                    $detail = array_replace($context, [$field => $id]);
                @endphp
                <tr>
                    @if($selectable)
                        <td class="uppay-check"><input type="checkbox" value="{{ $id }}" data-pick-product aria-label="{{ $title }}"></td>
                    @endif
                    @if($grouped)
                        <td class="flt-name"><strong>{{ $category }}</strong></td>
                        <td>{{ $primary ? number_format($product->tag_count) : $tag }}</td>
                        <td>{{ number_format($product->product_count) }}</td>
                    @else
                        <td class="flt-name"><div class="uppay-product-label">
                            @include('portals.uppay.product-thumb', ['image' => $product->image_url])
                            <div>
                                <strong>{{ $title }}</strong>
                                @if($product->last_merge_id)
                                    <small>{{ __('uppay_catalog.merged') }}</small>
                                @else
                                    <small>{{ $product->shop_name ?: $product->domain }} · {{ $product->source_platform }}</small>
                                @endif
                                @if(in_array($product->identity_type, ['line','unidentified']))<small>{{ __('uppay_products.unidentified') }}</small>@endif
                            </div>
                        </div></td>
                        <td><code>{{ \App\Portals\Uppay\ProductAnalysisStore::code($id) }}</code></td>
                        <td>{{ $category }}</td>
                        <td>{{ $tag }}</td>
                    @endif
                    <td>{{ number_format($product->store_count) }}</td>
                    <td>{{ number_format($product->order_count) }}</td>
                    <td>{{ number_format($product->dispute_count) }}</td>
                    <td>{{ number_format($product->dispute_rate, 2) }}%</td>
                    <td>
                        @if($primary)
                            <a class="flt-row-action" data-loading="off" href="{{ route('uppay.product-analysis.index', array_replace($filters, ['view' => 'tags', 'category' => $id])) }}">{{ __('uppay_catalog.view_tags') }}</a>
                        @elseif($grouped)
                            <a class="flt-row-action" data-loading="off" href="{{ route('uppay.product-analysis.index', array_replace($filters, ['view' => 'products', 'tag' => $id])) }}">{{ __('uppay_catalog.view_products') }}</a>
                        @endif
                        <button type="button" class="flt-row-action" data-product-detail-url="{{ route('uppay.product-analysis.detail', $detail) }}"
                            data-product-title="{{ $title }}" data-kind="{{ $grouped ? 'tag' : 'product' }}"
                            data-product-store="{{ $grouped ? __('uppay_catalog.views.'.$level) : \App\Portals\Uppay\ProductAnalysisStore::code($id) }}"
                            data-product-platform="{{ $primary ? '' : ($grouped ? $category : $category.' / '.$tag) }}">{{ __('uppay_products.view_detail') }}</button>
                        @if($selectable && $product->last_merge_id)
                            <button type="button" class="flt-row-action" data-catalog-open="undo" data-id="{{ $id }}" data-event="{{ $product->last_merge_id }}" data-revision="{{ $product->revision }}">{{ __('uppay_catalog.undo') }}</button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) + 4 + (int) $selectable }}" class="flt-empty">{{ __('uppay_products.empty') }}</td></tr>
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
