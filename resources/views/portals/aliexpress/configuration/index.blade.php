@extends('portal.layout')

@php
    $page = 'aliexpress_procurement_configuration';
    $title = __('aliexpress.menus.'.$page);
    $action = route('aliexpress.configuration.index');
    $lastPage = max(1, $accounts->lastPage());
    $blank = __('aliexpress.hints.blank');
@endphp
@section('page_title', $title)

@push('styles')
    <link rel="stylesheet" href="{{ request()->getSchemeAndHttpHost() }}/css/frontend-list-template.css?v=20261125-1">
    <style>
        .ae-configuration .flt-filters .flt-field-label { margin-bottom: 8px; }
        .ae-configuration .ae-app-values { padding: 14px 20px; }
        .ae-configuration .ae-app-values p { margin: 0 0 8px; }
        .ae-configuration .ae-credential { overflow-wrap: anywhere; white-space: pre-wrap; }
        .ae-configuration .flt-table-scroll table { min-width: 1160px; table-layout: auto; }
        .ae-configuration .ae-token { min-width: 160px; max-width: 280px; }
        .ae-configuration .flt-dialog { width: min(760px, 94vw); max-height: 88dvh; }
        .ae-configuration .ae-dialog-status { text-align: center; }
        .ae-configuration .flt-dialog .flt-filter-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .ae-configuration .flt-dialog .ae-full-width { grid-column: 1 / -1; }
        .ae-configuration .flt-dialog textarea { display:block; width:100%; padding:8px; border:1px solid #cadbed; border-radius:5px; resize:vertical; font-weight:400; line-height:1.5; }
        .ae-configuration .ae-app-values details { max-width:760px; margin-bottom:8px; }
        .ae-configuration .ae-app-values summary { cursor:pointer; color:#126ba2; }
        @media (max-width: 620px) {
            .ae-configuration .flt-dialog .flt-filter-grid { grid-template-columns: 1fr; }
        }
    </style>
@endpush

@section('content')
<section class="content-header"><h1>{{ $title }} <small>{{ __('aliexpress.page_descriptions.'.$page) }}</small></h1></section>
<section class="content flt ae-configuration" data-aliexpress>
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif

    <section class="flt-card flt-records" aria-label="{{ __('aliexpress.configuration.application') }}">
        <div class="flt-toolbar">
            <strong>{{ __('aliexpress.configuration.application') }}</strong>
            <button type="button" class="flt-btn flt-primary" data-ae-form-url="{{ route('aliexpress.configuration.application.edit') }}"
                data-ae-title="{{ __('aliexpress.configuration.'.($application ? 'edit_application' : 'create_application')) }}">
                {{ __('aliexpress.configuration.'.($application ? 'edit_application' : 'create_application')) }}
            </button>
        </div>
        <div class="ae-app-values">
            @foreach (['app_key', 'app_secret'] as $field)
                <p><strong>{{ __('aliexpress.configuration.fields.'.$field) }}</strong> <code class="ae-credential">{{ $application?->{$field} ?? $blank }}</code></p>
            @endforeach
            <p><strong>{{ __('aliexpress.configuration.fields.reference_tax_rate') }}</strong>
                {{ $application?->reference_tax_rate ?? \App\Models\AliExpressProcurementApp::DEFAULT_REFERENCE_TAX_RATE }}%</p>
            @if ($application)
                <details>
                    <summary>{{ __('aliexpress.configuration.fields.order_memo_enabled') }} · {{ __('aliexpress.configuration.'.($application->order_memo_enabled ? 'enabled' : 'disabled')) }}</summary>
                    <div class="ae-credential">{{ $application->orderMemo() ?? __('aliexpress.purchase.memo_disabled') }}</div>
                </details>
            @endif
            <small>{{ __('aliexpress.configuration.test_credentials') }}</small>
        </div>
    </section>

    <form class="flt-card flt-filters" method="get" action="{{ $action }}"
        data-logistics-filters data-search-options="{{ __('frontend_list_template.search_options') }}"
        data-no-options="{{ __('frontend_list_template.no_options') }}" data-clear-choice="{{ __('frontend_list_template.clear_choice') }}">
        <input type="hidden" name="per_page" value="{{ $perPage }}">
        <div class="flt-filter-grid">
            <label>{{ __('aliexpress.fields.keyword') }}
                <input type="search" name="keyword" value="{{ $keyword }}" maxlength="191" placeholder="{{ __('aliexpress.configuration.search') }}">
            </label>
            <div>
                <label class="flt-field-label" for="ae-account-filter">{{ __('aliexpress.configuration.fields.is_enabled') }}</label>
                <select name="status" id="ae-account-filter">
                    <option value="">{{ __('frontend_list_template.all') }}</option>
                    @foreach (['enabled', 'disabled'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ __('aliexpress.configuration.'.$option) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="flt-filter-actions">
            <button type="submit" class="flt-btn flt-primary"><i class="fa fa-search" aria-hidden="true"></i> {{ __('frontend_list_template.query') }}</button>
            <a class="flt-btn" href="{{ $action }}">{{ __('frontend_list_template.reset') }}</a>
        </div>
    </form>

    <section class="flt-card flt-records" aria-label="{{ __('aliexpress.configuration.accounts') }}">
        <div class="flt-toolbar">
            <div class="flt-selection"><strong>{{ __('aliexpress.configuration.accounts') }}</strong>{{ __('frontend_list_template.records', ['count' => $accounts->total()]) }}</div>
            <div class="flt-toolbar-actions">
                <button type="button" class="flt-btn flt-primary" data-ae-form-url="{{ route('aliexpress.configuration.accounts.create') }}" data-ae-title="{{ __('aliexpress.configuration.create_account') }}">
                    <i class="fa fa-plus" aria-hidden="true"></i> {{ __('aliexpress.configuration.create_account') }}
                </button>
            </div>
        </div>
        <div class="flt-table-region">
            <div class="flt-table-scroll {{ $accounts->isEmpty() ? 'is-empty' : '' }}" tabindex="0" aria-label="{{ __('aliexpress.configuration.accounts') }}">
                <table>
                    <caption class="flt-sr-only">{{ __('aliexpress.configuration.accounts') }}</caption>
                    <thead><tr>
                        @foreach (['name', 'buyer_identifier', 'access_token', 'refresh_token', 'access_token_expires_at', 'refresh_token_expires_at', 'is_enabled'] as $column)
                            <th scope="col">{{ __('aliexpress.configuration.fields.'.$column) }}</th>
                        @endforeach
                        <th scope="col">{{ __('aliexpress.fields.actions') }}</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($accounts as $account)
                        <tr>
                            <td class="flt-name">{{ $account->name }}</td>
                            <td>{{ $account->buyer_identifier }}</td>
                            <td class="ae-token"><code class="ae-credential">{{ $account->access_token }}</code></td>
                            <td class="ae-token"><code class="ae-credential">{{ $account->refresh_token ?? $blank }}</code></td>
                            <td class="flt-time">{{ $account->access_token_expires_at?->timezone('Asia/Shanghai')->format('Y-m-d H:i') ?? $blank }}</td>
                            <td class="flt-time">{{ $account->refresh_token_expires_at?->timezone('Asia/Shanghai')->format('Y-m-d H:i') ?? $blank }}</td>
                            <td><span class="flt-status" data-status="{{ $account->is_enabled ? 'active' : 'disabled' }}">{{ __('aliexpress.configuration.'.($account->is_enabled ? 'enabled' : 'disabled')) }}</span></td>
                            <td><button type="button" class="flt-row-action" data-ae-form-url="{{ route('aliexpress.configuration.accounts.edit', $account) }}"
                                data-ae-title="{{ __('aliexpress.configuration.edit_account') }}">{{ __('frontend_list_template.edit') }}</button></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($accounts->isEmpty())
                <div class="flt-empty-host"><div class="flt-empty"><i class="fa fa-search" aria-hidden="true"></i><h4>{{ __('frontend_list_template.empty_title') }}</h4><p>{{ __('aliexpress.configuration.empty_hint') }}</p></div></div>
            @endif
        </div>
        <nav class="flt-pagination" aria-label="{{ __('frontend_list_template.pagination') }}">
            <form method="get" action="{{ $action }}">
                <input type="hidden" name="keyword" value="{{ $keyword }}"><input type="hidden" name="status" value="{{ $status }}">
                <label>{{ __('frontend_list_template.per_page') }}
                    <select name="per_page" aria-label="{{ __('frontend_list_template.page_size') }}" onchange="this.form.requestSubmit()">
                        @foreach ([20, 50, 100] as $size)<option @selected($perPage === $size)>{{ $size }}</option>@endforeach
                    </select>
                </label>
            </form>
            @if ($accounts->onFirstPage())<button type="button" class="flt-btn" disabled>{{ __('frontend_list_template.previous') }}</button>@else<a class="flt-btn" href="{{ $accounts->previousPageUrl() }}">{{ __('frontend_list_template.previous') }}</a>@endif
            <strong>{{ __('frontend_list_template.page_label', ['page' => $accounts->currentPage(), 'pages' => $lastPage]) }}</strong>
            @if ($accounts->hasMorePages())<a class="flt-btn" href="{{ $accounts->nextPageUrl() }}">{{ __('frontend_list_template.next') }}</a>@else<button type="button" class="flt-btn" disabled>{{ __('frontend_list_template.next') }}</button>@endif
            <form method="get" action="{{ $action }}">
                <input type="hidden" name="keyword" value="{{ $keyword }}"><input type="hidden" name="status" value="{{ $status }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
                <label>{{ __('frontend_list_template.jump_to') }} <input type="number" name="page" min="1" max="{{ $lastPage }}" step="1" required aria-label="{{ __('frontend_list_template.page_placeholder') }}"></label>
                <button type="submit" class="flt-btn flt-primary">{{ __('frontend_list_template.jump') }}</button>
            </form>
        </nav>
    </section>

    <dialog class="flt-dialog" aria-labelledby="ae-configuration-dialog-title" data-ae-dialog
        data-loading-text="{{ __('frontend_list_template.loading') }}" data-load-failed="{{ __('aliexpress.messages.form_load_failed') }}"
        data-save-failed="{{ __('aliexpress.messages.form_save_failed') }}">
        <header>
            <h3 id="ae-configuration-dialog-title" data-ae-dialog-title></h3>
            <button type="button" class="flt-icon-close" data-ae-close aria-label="{{ __('frontend_list_template.close') }}">×</button>
        </header>
        <div class="flt-dialog-content ae-dialog-status" data-ae-dialog-status aria-live="polite" hidden>
            <span class="flt-spinner" data-ae-dialog-spinner aria-hidden="true" hidden></span>
            <span data-ae-dialog-message></span>
            <button type="button" class="flt-btn" data-ae-retry hidden>{{ __('aliexpress.messages.form_retry') }}</button>
        </div>
        <div data-ae-dialog-content></div>
    </dialog>
</section>
@endsection

@push('scripts')
    <script src="{{ request()->getSchemeAndHttpHost() }}/assets/erp/shopify-orders-filters.js?v=20261123-19"></script>
    <script src="{{ request()->getSchemeAndHttpHost() }}/js/aliexpress-selection.js?v=18"></script>
@endpush
