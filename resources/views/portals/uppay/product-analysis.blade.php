@extends('portal.layout')
@section('page_title', __('uppay_products.title'))

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/frontend-list-template.css') }}?v={{ substr(hash_file('sha256', public_path('css/frontend-list-template.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('assets/erp/uppay-product-analysis.css') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/uppay-product-analysis.css')), 0, 12) }}">
@endpush

@push('scripts')
    <script defer src="{{ asset('assets/erp/uppay-product-analysis.js') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/uppay-product-analysis.js')), 0, 12) }}"></script>
    <script defer src="{{ asset('assets/erp/uppay-product-analysis-detail.js') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/uppay-product-analysis-detail.js')), 0, 12) }}"></script>
@endpush

@section('content')
    @php
        $sortColumns = ['order_count', 'dispute_count', 'dispute_rate'];
        $activeSort = $filters['sort'] ?? 'order_count';
        $activeDirection = $filters['direction'] ?? 'desc';
    @endphp
    <section class="content-header"><h1>{{ __('uppay_products.title') }}</h1></section>
    <section class="content flt uppay-products" data-uppay-products>
        <form class="flt-card flt-filters" method="get" action="{{ route('uppay.product-analysis.index') }}" data-loading="region" data-loading-target="#uppay-product-records">
            <input type="hidden" name="per_page" value="{{ $products->perPage() }}">
            <input type="hidden" name="direction" value="{{ $activeDirection }}">
            <div class="flt-filter-grid">
                <label>{{ __('uppay_products.keyword') }}
                    <input type="search" name="q" maxlength="120" placeholder="{{ __('uppay_products.keyword_hint') }}" value="{{ $filters['q'] ?? '' }}">
                </label>
                <div class="flt-time-range">
                    <label>{{ __('uppay_products.from') }}<input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
                    <label>{{ __('uppay_products.to') }}<input type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
                </div>
                <label>{{ __('uppay_products.sort') }}
                    <select name="sort">
                        @foreach($sortColumns as $sort)
                            <option value="{{ $sort }}" @selected($activeSort === $sort)>{{ __('uppay_products.'.$sort) }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="flt-filter-actions">
                <button class="flt-btn flt-primary" type="submit"><i class="fa fa-search" aria-hidden="true"></i> {{ __('uppay_products.query') }}</button>
                <a class="flt-btn" href="{{ route('uppay.product-analysis.index') }}">{{ __('uppay_products.reset') }}</a>
            </div>
        </form>
        @if($errors->any())<p class="alert alert-danger" role="alert">{{ $errors->first() }}</p>@endif
        <div class="flt-stat-grid uppay-product-summary">
            <article class="flt-stat">
                <span class="flt-stat-icon" aria-hidden="true"><i class="fa fa-cube"></i></span>
                <div>
                    <h3>{{ __('uppay_products.product_count') }}</h3>
                    <p><strong>{{ number_format($products->total()) }}</strong></p>
                    <small>{{ __('uppay_products.filtered_scope') }}</small>
                </div>
            </article>
            <article class="flt-stat" data-stat-tone="orange">
                <span class="flt-stat-icon" aria-hidden="true"><i class="fa fa-exclamation-circle"></i></span>
                <div>
                    <h3>{{ __('uppay_products.overall_dispute_rate') }}</h3>
                    <p><strong>{{ number_format($orderTotals->order_count > 0 ? 100 * $orderTotals->dispute_count / $orderTotals->order_count : 0, 2) }}%</strong></p>
                    <small>{{ __('uppay_products.overall_dispute_counts', ['disputed' => number_format($orderTotals->dispute_count), 'paid' => number_format($orderTotals->order_count)]) }}</small>
                </div>
            </article>
        </div>
        <p class="alert alert-info">{{ __('uppay_products.dispute_formula') }}</p>
        <p class="alert alert-success" role="status" data-product-import-result hidden></p>
        <section class="flt-card flt-records" id="uppay-product-records">
            <div class="flt-toolbar">
                <span class="flt-selection">{{ __('uppay_products.total', ['count' => $products->total()]) }}</span>
                @if($user->isAdministrator())
                    <div class="flt-toolbar-actions">
                        <button class="flt-btn flt-primary" type="button" data-product-import-open><i class="fa fa-upload" aria-hidden="true"></i> {{ __('uppay_products.import') }}</button>
                    </div>
                @endif
            </div>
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
                                        aria-label="{{ $sortAction }}" title="{{ $sortAction }}" data-loading="region" data-loading-target="#uppay-product-records">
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
            <nav class="flt-pagination" aria-label="{{ __('uppay_products.pagination') }}" data-loading="region" data-loading-target="#uppay-product-records">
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
        </section>

        <dialog class="flt-dialog uppay-product-detail" data-product-detail aria-labelledby="uppay-product-detail-title">
            <header class="uppay-detail-header">
                <div class="uppay-detail-identity">
                    <div class="uppay-detail-image">
                        <i class="fa fa-cube" aria-hidden="true"></i>
                        <button type="button" class="uppay-product-thumb" data-product-image-preview aria-label="{{ __('uppay_products.preview_image') }}" hidden>
                            <img data-product-detail-image alt="" width="52" height="52" referrerpolicy="no-referrer">
                        </button>
                    </div>
                    <div class="uppay-detail-heading">
                        <h3 id="uppay-product-detail-title" data-product-detail-title></h3>
                        <p class="uppay-detail-source" data-product-detail-source></p>
                    </div>
                </div>
                <button type="button" class="flt-icon-close" data-product-detail-close aria-label="{{ __('uppay_products.close') }}"><span aria-hidden="true">×</span></button>
            </header>
            <div class="uppay-product-detail-tabs" role="tablist" aria-label="{{ __('uppay_products.view_detail') }}">
                @foreach(['overview', 'orders', 'disputes'] as $tab)
                    <button type="button" role="tab" id="uppay-product-tab-{{ $tab }}"
                        aria-controls="uppay-product-panel-{{ $tab }}" aria-selected="false" tabindex="-1" data-product-detail-tab="{{ $tab }}">{{ __('uppay_products.tabs.'.$tab) }}</button>
                @endforeach
            </div>
            <div class="uppay-detail-body" data-product-detail-scroll>
                <div class="uppay-detail-feedback" role="status" data-product-detail-loading hidden><span class="flt-spinner" aria-hidden="true"></span> {{ __('uppay_products.detail_loading') }}</div>
                <div class="uppay-detail-feedback" data-product-detail-error hidden>
                    <p role="alert" data-product-detail-error-message data-fallback="{{ __('uppay_products.detail_failed') }}"></p>
                    <button type="button" class="flt-btn" data-product-detail-retry>{{ __('uppay_products.detail_retry') }}</button>
                </div>
                @foreach(['overview', 'orders', 'disputes'] as $tab)
                    <div class="{{ $tab === 'overview' ? 'uppay-detail-overview' : 'uppay-detail-orders' }}" role="tabpanel" id="uppay-product-panel-{{ $tab }}" aria-labelledby="uppay-product-tab-{{ $tab }}"
                        tabindex="0" data-product-detail-panel="{{ $tab }}" hidden></div>
                @endforeach
            </div>
        </dialog>

        <dialog class="flt-dialog uppay-image-preview" data-product-image-dialog aria-labelledby="uppay-image-preview-title">
            <header>
                <h3 id="uppay-image-preview-title">{{ __('uppay_products.preview_image') }}</h3>
                <button type="button" class="flt-icon-close" data-product-image-close aria-label="{{ __('uppay_products.close') }}" autofocus><span aria-hidden="true">×</span></button>
            </header>
            <img data-product-image-large alt="" referrerpolicy="no-referrer">
        </dialog>

        @if($user->isAdministrator())
            <dialog class="flt-dialog uppay-product-import" data-product-import-dialog aria-labelledby="uppay-product-import-title"
                data-preview-url="{{ route('uppay.product-analysis.preview') }}" data-import-url="{{ route('uppay.product-analysis.import') }}"
                data-ready="{{ __('uppay_products.ready') }}" data-not-found="{{ __('uppay_products.not_found') }}"
                data-registered="{{ __('uppay_products.registered') }}" data-choose="{{ __('uppay_products.choose_order') }}"
                data-duplicates="{{ __('uppay_products.duplicates') }}" data-failure="{{ __('uppay_products.request_failed') }}">
                <form method="post" data-product-import-form data-loading="off">
                    @csrf
                    <header><h3 id="uppay-product-import-title">{{ __('uppay_products.import') }}</h3></header>
                    <div class="flt-dialog-content">
                        <label for="uppay-product-numbers">{{ __('uppay_products.numbers') }}</label>
                        <textarea id="uppay-product-numbers" name="numbers" rows="6" maxlength="25000" required aria-describedby="uppay-product-numbers-help"></textarea>
                        <p id="uppay-product-numbers-help">{{ __('uppay_products.numbers_help') }}</p>
                        <p data-product-import-error role="alert" hidden></p>
                        <p data-product-import-duplicates role="status" hidden></p>
                        <ul data-product-import-preview class="uppay-product-preview" hidden></ul>
                    </div>
                    <footer>
                        <button class="flt-btn" type="button" data-product-import-close>{{ __('uppay_products.close') }}</button>
                        <button class="flt-btn flt-primary" type="submit" data-product-preview>{{ __('uppay_products.preview') }}</button>
                        <button class="flt-btn flt-primary" type="button" data-product-import-confirm disabled>{{ __('uppay_products.confirm') }}</button>
                    </footer>
                </form>
            </dialog>
        @endif
    </section>
@endsection
