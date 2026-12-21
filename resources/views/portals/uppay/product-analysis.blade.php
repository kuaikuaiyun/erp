@extends('portal.layout')
@section('page_title', __('uppay_products.title'))

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/frontend-list-template.css') }}?v={{ substr(hash_file('sha256', public_path('css/frontend-list-template.css')), 0, 12) }}">
    <link rel="stylesheet" href="{{ asset('assets/erp/uppay-product-analysis.css') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/uppay-product-analysis.css')), 0, 12) }}">
@endpush

@push('scripts')
    <script defer src="{{ asset('assets/erp/uppay-product-analysis-list.js') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/uppay-product-analysis-list.js')), 0, 12) }}"></script>
    @if($user->isAdministrator())
        <script defer src="{{ asset('assets/erp/uppay-product-catalog.js') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/uppay-product-catalog.js')), 0, 12) }}"></script>
    @endif
    <script defer src="{{ asset('assets/erp/uppay-product-analysis.js') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/uppay-product-analysis.js')), 0, 12) }}"></script>
    <script defer src="{{ asset('assets/erp/uppay-product-analysis-detail.js') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/uppay-product-analysis-detail.js')), 0, 12) }}"></script>
@endpush

@section('content')
    @php
        $year = now('Asia/Shanghai')->year;
        $views = ['categories', 'tags', 'products', 'pending'];
        $tabs = ['overview', 'trend', 'sources', 'orders', 'disputes', 'history'];
        $sortColumns = ['order_count', 'dispute_count', 'dispute_rate'];
        $activeSort = $filters['sort'] ?? 'order_count';
        $activeDirection = $filters['direction'] ?? 'desc';
    @endphp
    <section class="content-header"><h1>{{ __('uppay_products.title') }}</h1></section>
    <section class="content flt uppay-products" data-uppay-products
        data-year="{{ $year }}" data-search="{{ __('uppay_catalog.filter_search') }}" data-no-results="{{ __('uppay_catalog.no_options') }}" data-export-url="{{ route('uppay.product-analysis.export') }}"
        data-export-failed="{{ __('uppay_catalog.export_failed') }}" data-token="{{ csrf_token() }}"
        data-list-url="{{ route('uppay.product-analysis.list') }}" data-totals-url="{{ route('uppay.product-analysis.totals') }}"
        data-list-failed="{{ __('uppay_products.list_failed') }}" data-totals-failed="{{ __('uppay_products.totals_failed') }}"
        data-totals-loading="{{ __('uppay_products.totals_loading') }}">
        <nav class="uppay-product-detail-tabs uppay-views" aria-label="{{ __('uppay_products.title') }}">
            @foreach($views as $view)
                <button type="button" data-report-view="{{ $view }}" aria-pressed="false">{{ __('uppay_catalog.views.'.$view) }}</button>
            @endforeach
        </nav>
        <form class="flt-card flt-filters" method="get" action="{{ route('uppay.product-analysis.index') }}" data-product-list-filter data-loading="off">
            <input type="hidden" name="view" value="{{ $filters['view'] ?? 'categories' }}">
            <input type="hidden" name="per_page" value="{{ $filters['per_page'] ?? 50 }}">
            <input type="hidden" name="direction" value="{{ $activeDirection }}">
            <div class="flt-filter-grid">
                <div>
                    <label class="flt-field-label" for="uppay-keyword">{{ __('uppay_catalog.search') }}</label>
                    <div class="uppay-search">
                        <select name="search_type" aria-label="{{ __('uppay_catalog.search_type') }}">
                            @foreach(__('uppay_catalog.search_modes') as $mode => $label)
                                <option value="{{ $mode }}" data-hint="{{ __('uppay_catalog.search_hints.'.$mode) }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <input type="search" id="uppay-keyword" name="q" maxlength="120" value="{{ $filters['q'] ?? '' }}">
                    </div>
                </div>
                @foreach(['category' => $categories->pluck('name', 'id'), 'tag' => $tags, 'shop' => $shops, 'owner' => $owners] as $name => $options)
                    <div>
                        <label for="uppay-{{ $name }}" class="flt-field-label">{{ __('uppay_catalog.'.$name) }}</label>
                        <select name="{{ $name }}" id="uppay-{{ $name }}" data-search-filter>
                            <option value="">{{ __('uppay_catalog.all') }}</option>
                            @if($name === 'category')<option value="0">{{ __('uppay_catalog.uncategorized') }}</option>@endif
                            @if($name === 'tag')<option value="0" data-parent="0">{{ __('uppay_catalog.untagged') }}</option>@endif
                            @foreach($options as $id => $option)
                                <option value="{{ $id }}"
                                    @if($name === 'category') data-service="{{ (int) $categories[$id]->is_service }}" @endif
                                    @if($name === 'tag') data-parent="{{ $parents[$id] ?? 0 }}" @endif>{{ $option }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <div class="flt-time-range">
                    <label>{{ __('uppay_products.from') }}<input type="date" name="from"></label>
                    <label>{{ __('uppay_products.to') }}<input type="date" name="to"></label>
                </div>
                <label>{{ __('uppay_catalog.services') }}
                    <select name="services">
                        @foreach(['exclude', 'include', 'only'] as $mode)
                            <option value="{{ $mode }}">{{ __('uppay_catalog.'.$mode) }}</option>
                        @endforeach
                    </select>
                </label>
                <label>{{ __('uppay_catalog.state') }}
                    <select name="state">
                        <option value="">{{ __('uppay_catalog.all') }}</option>
                        <option value="single">{{ __('uppay_catalog.single') }}</option>
                        <option value="merged">{{ __('uppay_catalog.merged') }}</option>
                    </select>
                </label>
                <label>{{ __('uppay_catalog.minimum') }}<input type="number" min="1" max="1000000000" name="minimum"></label>
                <label>{{ __('uppay_products.sort') }}
                    <select name="sort">
                        @foreach($sortColumns as $sort)
                            <option value="{{ $sort }}" @selected($activeSort === $sort)>{{ __('uppay_products.'.$sort) }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="flt-filter-actions uppay-date-actions">
                <div class="uppay-months" role="group" aria-label="{{ __('uppay_catalog.quick_dates') }}">
                    <select data-shortcut-year aria-label="{{ __('uppay_catalog.year') }}">
                        @for($y = $year; $y >= $year - 10; $y--)<option>{{ $y }}</option>@endfor
                    </select>
                    @foreach(__('uppay_catalog.months') as $index => $label)
                        <button type="button" class="flt-btn" data-month="{{ $index + 1 }}" aria-pressed="false">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="uppay-tools">
                    <button class="flt-btn flt-primary" type="submit"><i class="fa fa-search" aria-hidden="true"></i> {{ __('uppay_products.query') }}</button>
                    <a class="flt-btn" href="{{ route('uppay.product-analysis.index') }}" data-product-list-reset data-loading="off">{{ __('uppay_products.reset') }}</a>
                    <button type="button" class="flt-btn" data-export-report><i class="fa fa-download"></i>{{ __('uppay_catalog.report_export') }}</button>
                </div>
            </div>
        </form>
        @if($errors->any())<p class="alert alert-danger" role="alert">{{ $errors->first() }}</p>@endif
        <div class="flt-stat-grid uppay-product-summary">
            @foreach(['category_count' => 'folder-open', 'tag_count' => 'tags', 'product_count' => 'cube', 'pending_count' => 'inbox'] as $key => $icon)
                <article class="flt-stat">
                    <span class="flt-stat-icon" aria-hidden="true"><i class="fa fa-{{ $icon }}"></i></span>
                    <div>
                        <h3>{{ __('uppay_catalog.'.$key) }}</h3>
                        <p><strong data-metric="{{ $key }}">—</strong></p>
                        <small>{{ __('uppay_products.filtered_scope') }}</small>
                    </div>
                </article>
            @endforeach
            <article class="flt-stat" data-stat-tone="orange">
                <span class="flt-stat-icon" aria-hidden="true"><i class="fa fa-exclamation-circle"></i></span>
                <div>
                    <h3>{{ __('uppay_products.overall_dispute_rate') }}</h3>
                    <p><strong data-product-totals-rate>—</strong></p>
                    <small data-product-totals-note aria-live="polite">{{ __('uppay_products.totals_loading') }}</small>
                    <button type="button" class="flt-row-action" data-product-totals-retry hidden>{{ __('uppay_products.detail_retry') }}</button>
                </div>
            </article>
        </div>
        <p class="alert alert-info">{{ __('uppay_catalog.formula') }}</p>
        <section class="flt-card flt-records" id="uppay-product-records">
            <div class="flt-toolbar">
                <span class="flt-selection" data-product-list-label>—</span>
                @if($user->isAdministrator())
                    <div class="flt-toolbar-actions uppay-tools">
                        <span data-product-batch hidden>
                            <button type="button" class="flt-btn" data-clear-products data-label="{{ __('uppay_catalog.selected') }}" hidden></button>
                            <button type="button" class="flt-btn" data-catalog-open="assign" disabled>{{ __('uppay_catalog.assign') }}</button>
                            <button type="button" class="flt-btn" data-catalog-open="merge" disabled>{{ __('uppay_catalog.merge') }}</button>
                        </span>
                        @foreach(['category', 'tag', 'export', 'import'] as $action)
                            <button type="button" class="flt-btn" data-catalog-open="{{ $action }}">{{ __('uppay_catalog.actions.'.$action) }}</button>
                        @endforeach
                        <button class="flt-btn flt-primary" type="button" data-product-import-open><i class="fa fa-upload" aria-hidden="true"></i> {{ __('uppay_products.import') }}</button>
                    </div>
                @endif
            </div>
            <div class="uppay-product-list-state" role="status" data-product-list-loading>
                <span class="flt-spinner" aria-hidden="true"></span> {{ __('uppay_products.list_loading') }}
            </div>
            <div class="uppay-product-list-state" data-product-list-error hidden>
                <span role="alert" data-product-list-error-message></span>
                <button type="button" class="flt-btn" data-product-list-retry>{{ __('uppay_products.detail_retry') }}</button>
            </div>
            <div data-product-list-content aria-busy="true" tabindex="-1"></div>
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
                @foreach($tabs as $tab)
                    <button type="button" role="tab" id="uppay-product-tab-{{ $tab }}"
                        aria-controls="uppay-product-panel-{{ $tab }}" aria-selected="false" tabindex="-1" data-product-detail-tab="{{ $tab }}">{{ __('uppay_catalog.tabs.'.$tab) }}</button>
                @endforeach
            </div>
            <div class="uppay-detail-body" data-product-detail-scroll>
                <div class="uppay-detail-feedback" role="status" data-product-detail-loading hidden><span class="flt-spinner" aria-hidden="true"></span> {{ __('uppay_products.detail_loading') }}</div>
                <div class="uppay-detail-feedback" data-product-detail-error hidden>
                    <p role="alert" data-product-detail-error-message data-fallback="{{ __('uppay_products.detail_failed') }}"></p>
                    <button type="button" class="flt-btn" data-product-detail-retry>{{ __('uppay_products.detail_retry') }}</button>
                </div>
                @foreach($tabs as $tab)
                    <div class="{{ in_array($tab, ['orders', 'disputes'], true) ? 'uppay-detail-orders' : 'uppay-detail-overview' }}" role="tabpanel" id="uppay-product-panel-{{ $tab }}" aria-labelledby="uppay-product-tab-{{ $tab }}"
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
            @include('portals.uppay.product-catalog')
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

@include('portals.partials.report-responsive')
