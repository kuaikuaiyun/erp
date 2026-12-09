@if($filters['tab'] === 'overview')
    <div class="uppay-product-label">
        @if(preg_match('~^https?://~i', $product->image_url ?? ''))
            <img src="{{ $product->image_url }}" alt="" width="42" height="42" referrerpolicy="no-referrer">
        @endif
        <strong>{{ $product->product_name ?: __('uppay_products.unnamed') }}</strong>
    </div>
    <dl class="uppay-product-detail-fields">
        <dt>{{ __('uppay_products.store') }}</dt><dd>{{ $product->source_platform }} / {{ $product->shop_name ?: $product->domain }}</dd>
        <dt>{{ __('uppay_products.store_id') }}</dt><dd>{{ $product->assistant_domain_store_id }}</dd>
        <dt>{{ __('uppay_products.group_basis') }}</dt><dd>{{ __('uppay_products.identity.'.$product->identity_type) }}</dd>
        <dt>{{ __('uppay_products.group_value') }}</dt><dd><code>{{ $product->identity_value }}</code></dd>
        <dt>{{ __('uppay_products.payment_range') }}</dt><dd>{{ ($filters['from'] ?? null) ?: __('uppay_products.no_date_limit') }} / {{ ($filters['to'] ?? null) ?: __('uppay_products.no_date_limit') }}</dd>
        <dt>{{ __('uppay_products.order_count') }}</dt><dd>{{ number_format($product->order_count) }}</dd>
        <dt>{{ __('uppay_products.dispute_count') }}</dt><dd>{{ number_format($product->dispute_count) }}</dd>
        <dt>{{ __('uppay_products.dispute_rate') }}</dt><dd>{{ number_format($product->dispute_rate, 2) }}%</dd>
    </dl>
@else
    <form class="uppay-product-detail-filter" data-product-detail-filter data-loading="off">
        <label>{{ __('uppay_products.numbers') }}<input type="search" name="keyword" maxlength="100" value="{{ $filters['keyword'] ?? '' }}"></label>
        <button type="submit" class="flt-btn flt-primary">{{ __('uppay_products.query') }}</button>
    </form>
    <div class="flt-table-scroll uppay-product-detail-table" tabindex="0" aria-label="{{ __('uppay_products.tabs.'.$filters['tab']) }}">
        <table>
            <thead><tr>
                @foreach(['numbers', 'paid_at', 'sku', 'quantity', 'dispute_status'] as $column)
                    <th scope="col">{{ __('uppay_products.'.$column) }}</th>
                @endforeach
                @if($filters['tab'] === 'disputes')
                    <th scope="col">{{ __('uppay_products.registered_at') }}</th>
                    <th scope="col">{{ __('uppay_products.imported_by') }}</th>
                @endif
            </tr></thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td>{{ $row->order_number ?: $row->external_order_id }}</td>
                        <td>{{ $row->paid_at_utc ?: '—' }}</td>
                        <td>{{ $skus->get($row->id, collect())->pluck('sku')->implode(' / ') ?: '—' }}</td>
                        <td>{{ rtrim(rtrim(number_format($row->quantity, 4), '0'), '.') }}</td>
                        <td>{{ __('uppay_products.'.($row->dispute_id ? 'registered' : 'not_registered')) }}</td>
                        @if($filters['tab'] === 'disputes')
                            <td>{{ $row->registered_at }}</td>
                            <td>{{ $importers->get($row->imported_by) ?: __('uppay_products.account_id', ['id' => $row->imported_by]) }}</td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $filters['tab'] === 'disputes' ? 7 : 5 }}" class="flt-empty">{{ __('uppay_products.detail_empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <nav class="flt-pagination" aria-label="{{ __('uppay_products.detail_pagination') }}">
        <span>{{ __('uppay_products.detail_count', ['count' => $rows->total()]) }}</span>
        <label>{{ __('uppay_products.per_page') }}
            <select data-product-detail-size>
                @foreach([5, 10, 20] as $size)
                    <option value="{{ $size }}" @selected($rows->perPage() === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </label>
        <button type="button" class="flt-btn" data-product-detail-page="{{ $rows->currentPage() - 1 }}" @disabled($rows->onFirstPage())>{{ __('uppay_products.previous') }}</button>
        <strong>{{ __('uppay_products.page_label', ['page' => $rows->currentPage(), 'pages' => $rows->lastPage()]) }}</strong>
        <button type="button" class="flt-btn" data-product-detail-page="{{ $rows->currentPage() + 1 }}" @disabled(!$rows->hasMorePages())>{{ __('uppay_products.next') }}</button>
        @if($rows->hasPages())
            <form data-product-detail-jump data-loading="off">
                <input name="page" type="number" min="1" max="{{ $rows->lastPage() }}" required aria-label="{{ __('uppay_products.jump_placeholder') }}" placeholder="{{ __('uppay_products.jump_placeholder') }}">
                <button type="submit" class="flt-btn flt-primary">{{ __('uppay_products.jump') }}</button>
            </form>
        @endif
    </nav>
@endif
