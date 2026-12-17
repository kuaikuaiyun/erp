@if($filters['tab'] === 'overview')
    <div class="uppay-detail-metrics">
        <article><span>{{ __('uppay_products.order_count') }}</span><strong>{{ number_format($product->order_count) }}</strong></article>
        <article><span>{{ __('uppay_products.dispute_count') }}</span><strong>{{ number_format($product->dispute_count) }}</strong></article>
        <article><span>{{ __('uppay_products.dispute_rate') }}</span><strong>{{ number_format($product->dispute_rate, 2) }}%</strong></article>
    </div>
    <dl class="uppay-product-detail-fields">
        @if(isset($filters['product']))
            <div><dt>{{ __('uppay_catalog.code') }}</dt><dd>{{ \App\Portals\Uppay\ProductAnalysisStore::code($product->group_id) }}</dd></div>
        @endif
        <div><dt>{{ __('uppay_catalog.category') }}</dt><dd>{{ $product->category_name ?? __('uppay_catalog.uncategorized') }}</dd></div>
        @if(isset($product->tag_count))
            <div><dt>{{ __('uppay_catalog.tag_count') }}</dt><dd>{{ number_format($product->tag_count) }}</dd></div>
        @else
            <div><dt>{{ __('uppay_catalog.tag') }}</dt><dd>{{ $product->tag_name ?? __('uppay_catalog.untagged') }}</dd></div>
        @endif
        @if(!isset($product->identity_type))
            <div><dt>{{ __('uppay_products.product_count') }}</dt><dd>{{ number_format($product->product_count) }}</dd></div>
        @elseif($product->last_merge_id && !isset($filters['store_id']))
            <div><dt>{{ __('uppay_products.group_basis') }}</dt><dd>{{ __('uppay_catalog.manual') }}</dd></div>
        @else
        <div><dt>{{ __('uppay_products.store_id') }}</dt><dd>{{ $product->assistant_domain_store_id }}</dd></div>
        <div><dt>{{ __('uppay_products.group_basis') }}</dt><dd>{{ __('uppay_products.identity.'.$product->identity_type) }}</dd></div>
        <div><dt>{{ __('uppay_products.group_value') }}</dt><dd><code>{{ $product->identity_value }}</code></dd></div>
        @endif
        <div><dt>{{ __('uppay_catalog.store_count') }}</dt><dd>{{ $product->store_count }}</dd></div>
        <div><dt>{{ __('uppay_products.payment_range') }}</dt><dd>{{ ($filters['from'] ?? null) ?: __('uppay_products.no_date_limit') }} / {{ ($filters['to'] ?? null) ?: __('uppay_products.no_date_limit') }}</dd></div>
    </dl>
@else
    @if(in_array($filters['tab'], ['sources', 'trend', 'history']))
        @include('portals.uppay.product-insights')
    @else
    <form class="uppay-product-detail-filter" data-product-detail-filter data-loading="off">
        @if(isset($filters['period_from']) || !empty($filters['undated']))
            <button type="button" class="flt-btn" data-period-clear>{{ !empty($filters['undated']) ? __('uppay_catalog.undated') : $filters['period_from'].' – '.$filters['period_to'] }} ×</button>
        @endif
        <label>{{ __('uppay_products.numbers') }}<input type="search" name="keyword" maxlength="100" value="{{ $filters['keyword'] ?? '' }}"></label>
        <button type="submit" class="flt-btn flt-primary"><i class="fa fa-search" aria-hidden="true"></i> {{ __('uppay_products.query') }}</button>
    </form>
    <div class="flt-table-scroll uppay-product-detail-table" tabindex="0" aria-label="{{ __('uppay_products.tabs.'.$filters['tab']) }}">
        <table @class(['uppay-detail-dispute-table' => $filters['tab'] === 'disputes'])>
            <colgroup>
                @foreach(['number', 'store', 'owner', 'paid', 'sku', 'quantity', 'payment', 'status'] as $column)
                    <col class="uppay-detail-col-{{ $column }}">
                @endforeach
                @if($filters['tab'] === 'disputes')
                    <col class="uppay-detail-col-registered">
                    <col class="uppay-detail-col-importer">
                @endif
            </colgroup>
            <thead><tr>
                @foreach(['numbers', 'store_name', 'current_owner', 'paid_at', 'sku', 'quantity', 'order_payment', 'dispute_status'] as $column)
                    <th scope="col">{{ __('uppay_products.'.$column) }}</th>
                @endforeach
                @if($filters['tab'] === 'disputes')
                    <th scope="col">{{ __('uppay_products.registered_at') }}</th>
                    <th scope="col">{{ __('uppay_products.imported_by') }}</th>
                @endif
            </tr></thead>
            <tbody>
                @forelse($rows as $row)
                    @php
                        $store = $stores->get($row->assistant_domain_store_id);
                        $owner = $store?->ownerUser?->name ?: $store?->ownerUser?->username;
                        $teams = collect($store?->team ?? [])->filter()->implode(' / ');
                    @endphp
                    <tr>
                        <td>{{ $row->order_number ?: $row->external_order_id }}</td>
                        <td class="uppay-detail-context">
                            {{ $store?->shop_name ?: ($store?->domain ?: '—') }}
                            @if($store?->shop_name && $store->domain && $store->domain !== $store->shop_name)<small>{{ $store->domain }}</small>@endif
                        </td>
                        <td class="uppay-detail-context">
                            {{ $owner ?: '—' }}
                            @if($teams !== '')<small>{{ $teams }}</small>@endif
                        </td>
                        <td>{{ $row->paid_at_utc ?: '—' }}</td>
                        <td>{{ $skus->get($row->id, collect())->pluck('sku')->implode(' / ') ?: '—' }}</td>
                        <td>{{ rtrim(rtrim(number_format($row->quantity, 4), '0'), '.') }}</td>
                        <td class="uppay-detail-context">
                            @if($row->total_amount !== null)
                                {{ trim($row->currency.' '.number_format($row->total_amount, 2)) }}
                            @else
                                —
                            @endif
                            @if($row->payment_method_title || $row->payment_method)
                                <small>{{ $row->payment_method_title ?: $row->payment_method }}</small>
                            @endif
                        </td>
                        <td><span @class(['uppay-detail-status', 'is-disputed' => $row->dispute_id])>{{ __('uppay_products.'.($row->dispute_id ? 'registered' : 'not_registered')) }}</span></td>
                        @if($filters['tab'] === 'disputes')
                            <td>{{ $row->registered_at }}</td>
                            <td>{{ $importers->get($row->imported_by) ?: __('uppay_products.account_id', ['id' => $row->imported_by]) }}</td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $filters['tab'] === 'disputes' ? 10 : 8 }}" class="flt-empty">{{ __('uppay_products.detail_empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @endif
    <nav class="flt-pagination uppay-detail-pagination" aria-label="{{ __('uppay_products.detail_pagination') }}">
        <span>{{ __('uppay_catalog.page_summary', ['from' => $rows->firstItem() ?? 0, 'to' => $rows->lastItem() ?? 0, 'count' => $rows->total()]) }}</span>
        <div class="uppay-detail-page-controls">
            <label>{{ __('uppay_products.per_page') }}
                <select data-product-detail-size>
                    @foreach([5, 10, 20] as $size)
                        <option value="{{ $size }}" @selected($rows->perPage() === $size)>{{ $size }}</option>
                    @endforeach
                </select>
            </label>
            <div class="uppay-detail-page-buttons">
                <button type="button" class="flt-btn" data-product-detail-page="{{ $rows->currentPage() - 1 }}" @disabled($rows->onFirstPage())>{{ __('uppay_products.previous') }}</button>
                <strong>{{ __('uppay_products.page_label', ['page' => $rows->currentPage(), 'pages' => $rows->lastPage()]) }}</strong>
                <button type="button" class="flt-btn" data-product-detail-page="{{ $rows->currentPage() + 1 }}" @disabled(!$rows->hasMorePages())>{{ __('uppay_products.next') }}</button>
            </div>
            @if($rows->hasPages())
                <form data-product-detail-jump data-loading="off">
                    <input name="page" type="number" min="1" max="{{ $rows->lastPage() }}" required aria-label="{{ __('uppay_products.jump_placeholder') }}" placeholder="{{ __('uppay_products.jump_placeholder') }}">
                    <button type="submit" class="flt-btn flt-primary">{{ __('uppay_products.jump') }}</button>
                </form>
            @endif
        </div>
    </nav>
@endif
