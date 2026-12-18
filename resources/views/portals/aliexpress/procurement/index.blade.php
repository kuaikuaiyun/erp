@extends('portal.layout')

@php
    $title = __('aliexpress.menus.aliexpress_procurement');
    $action = route('aliexpress.procurement.index');
    $lastPage = max(1, $items->lastPage());
    $blank = __('aliexpress.hints.blank');
    $paymentTypes = __('logistics.orders.list.payment_types');
@endphp
@section('page_title', $title)

@push('styles')
    <link rel="stylesheet" href="{{ request()->getSchemeAndHttpHost() }}/assets/erp/logistics.css?v=20261104-1">
    <link rel="stylesheet" href="{{ request()->getSchemeAndHttpHost() }}/css/frontend-list-template.css?v=20261123-19">
    <link rel="stylesheet" href="{{ request()->getSchemeAndHttpHost() }}/assets/erp/shopify-orders-list.css?v=8">
    <style>
        .ae-procurement .logistics-orders-table.ae-order-table { width: 100%; min-width: 1450px; }
        .ae-procurement .is-empty .logistics-orders-table.ae-order-table { width: 100%; min-width: 0; }
        .ae-procurement .logistics-orders-table.ae-order-table :is(th, td) { min-width: 0; }
        .ae-procurement .logistics-orders-table.ae-order-table th { width: auto; }
        .ae-procurement .ae-order-table col.ae-check-column { width: 44px; }
        .ae-procurement .ae-order-table col.ae-order-column { width: 158px; }
        .ae-procurement .ae-order-table col.ae-store-column { width: 18%; }
        .ae-procurement .ae-order-table col.ae-payment-column { width: 14%; }
        .ae-procurement .ae-order-table col.ae-purchase-column { width: 16%; }
        .ae-procurement .ae-order-table col.ae-fee-column { width: 198px; }
        .ae-procurement .ae-purchase-information .ae-fees { grid-template-columns: max-content minmax(0, 1fr); }
        .ae-procurement .ae-fees dd { text-align: right; font-variant-numeric: tabular-nums; }
        .ae-procurement .ae-fees :is(dt, dd):last-of-type { border-top: 1px solid #d8e4ef; padding-top: 4px; font-weight: 700; }
        .ae-procurement .ae-fee-group + .ae-fee-group { border-top: 1px dashed #d8e4ef; margin-top: 8px; padding-top: 6px; }
        .ae-procurement .ae-order-table col.ae-actions-column { width: 132px; }
        .ae-procurement .ae-order-table thead th { white-space: normal; overflow-wrap: anywhere; }
        .ae-procurement .ae-order-table td.orders-row-actions { white-space: normal; }
        .ae-procurement .ae-order-table :is(th, td).ae-purchase-information { max-width: none; white-space: normal; text-align: left; }
        .ae-procurement .ae-purchase-information dl { display: grid; grid-template-columns: max-content minmax(0, 1fr); gap: 3px 4px; margin: 0; font-size: 11px; }
        .ae-procurement .ae-purchase-information dt { color: #45617c; font-weight: 800; }
        .ae-procurement .ae-purchase-information dd { margin: 0; color: #58738d; overflow-wrap: anywhere; }
        .ae-procurement .ae-purchase-order-status { margin-top: 3px; }
        .ae-procurement .ae-purchase-order-status dl + dl { border-top: 1px dashed #d8e4ef; margin-top: 5px; padding-top: 5px; }
        .ae-procurement .ae-purchase-order-id { display: block; font-variant-numeric: tabular-nums; }
        .ae-procurement .ae-memo-history summary { cursor:pointer; color:#126ba2; margin-top:6px; }
        .ae-procurement .ae-memo-history div, .ae-purchase-dialog .ae-memo-text { white-space:pre-wrap; overflow-wrap:anywhere; line-height:1.55; }
        .ae-procurement .ae-purchase-information .ae-shopify-push-status { grid-template-columns: max-content minmax(0, 1fr); }
        .ae-procurement .ae-purchase-information .ae-shopify-push-error { color: #982e22; }
        .ae-procurement .ae-shopify-push-reason { display: block; margin-top: 2px; white-space: normal; overflow-wrap: anywhere; }
        .ae-procurement .ae-order-table tbody tr:not(.logistics-row-failed) > td { transition: none; }
        .ae-procurement .ae-issue { margin: 4px 0 0; color: #956017; overflow-wrap: anywhere; }
        .ae-procurement .ae-supplier-link { margin-top: 4px; }
        .ae-purchase-dialog { width: min(760px, calc(100vw - 24px)); max-height: 88dvh; overflow: hidden; }
        .ae-purchase-dialog[open] { display: flex; flex-direction: column; }
        .ae-purchase-dialog header, .ae-purchase-dialog footer { flex: 0 0 auto; padding: 14px 22px; }
        .ae-purchase-dialog form { display: flex; flex-direction: column; min-height: 0; }
        .ae-purchase-dialog .ae-purchase-body { min-height: 0; overflow: auto; overscroll-behavior: contain; padding: 18px 22px; }
        .ae-purchase-dialog .ae-purchase-details { display: grid; gap: 14px; }
        .ae-purchase-dialog .ae-purchase-section { min-width: 0; border: 1px solid #dce7f0; border-radius: 8px; padding: 13px 16px; }
        .ae-purchase-dialog h4 { margin: 0 0 9px; font-size: 14px; font-weight: 700; color: #284e68; }
        .ae-purchase-dialog .ae-purchase-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1px 20px; margin: 0; }
        .ae-purchase-dialog .ae-purchase-field { display: grid; grid-template-columns: 108px minmax(0, 1fr); gap: 7px; align-items: baseline; padding: 5px 0; min-width: 0; }
        .ae-purchase-dialog .ae-purchase-wide { grid-column: 1 / -1; }
        .ae-purchase-dialog .ae-purchase-field dt { color: #547088; }
        .ae-purchase-dialog .ae-purchase-field dd { margin: 0; overflow-wrap: anywhere; color: #24455b; font-weight: 500; }
        .ae-purchase-dialog .ae-purchase-field[data-problem="1"] :is(dt, dd) { color: #98521c; }
        .ae-purchase-dialog .ae-purchase-field[data-problem="1"] dt { font-weight: 700; }
        .ae-purchase-dialog .ae-purchase-field small { display: block; color: #98521c; margin-top: 2px; }
        .ae-purchase-dialog .ae-address-table { grid-template-columns: minmax(0, 1fr); gap: 1px; overflow: hidden; border: 1px solid #dce7f0; border-radius: 6px; background: #dce7f0; }
        .ae-purchase-dialog .ae-address-table .ae-purchase-field { grid-template-columns: clamp(103px, 26%, 130px) minmax(0, 1fr); align-items: stretch; gap: 0; padding: 0; background: #fff; }
        .ae-purchase-dialog .ae-address-table dt { display: flex; align-items: center; padding: 5px 9px; border-right: 1px solid #e4edf4; background: #f4f8fb; }
        .ae-purchase-dialog .ae-address-table dd { padding: 4px 8px; white-space: normal; }
        .ae-purchase-dialog .ae-address-table label { margin: 0; color: inherit; }
        .ae-purchase-dialog .ae-address-table input { height: 33px; margin: 0; padding: 5px 8px; }
        .ae-purchase-dialog .ae-address-table input[aria-invalid="true"] { border-color: #c88c56; }
        .ae-purchase-dialog .ae-local-country { margin: 0 0 9px; font-size: 12px; color: #547088; }
        .ae-purchase-dialog .ae-purchase-alert { margin: 0 0 14px; padding: 9px 12px; border: 1px solid #ead2a8; border-radius: 7px; background: #fff8eb; color: #764819; }
        .ae-purchase-dialog .ae-purchase-alert ul { display: flex; flex-wrap: wrap; gap: 3px 24px; margin: 4px 0 0; padding-inline-start: 18px; }
        .ae-purchase-dialog footer { display: flex; align-items: center; flex-wrap: wrap; gap: 8px 14px; }
        .ae-purchase-dialog .ae-purchase-message { flex: 1 1 200px; min-width: 0; margin: 0; color: #547088; text-align: left; overflow-wrap: anywhere; }
        .ae-purchase-dialog .ae-purchase-message.is-error { color: #982e22; }
        .ae-purchase-dialog .ae-purchase-message:empty { display: none; }
        .ae-purchase-dialog .ae-purchase-actions { display: flex; gap: 8px; margin-inline-start: auto; }
        .ae-purchase-dialog .ae-purchase-details[hidden],
        .ae-purchase-dialog .ae-purchase-actions button[hidden] { display: none; }
        .ae-purchase-dialog .ae-purchase-result { padding: 14px 16px; border: 1px solid #dce7f0; border-radius: 8px; background: #f7fafc; }
        .ae-purchase-dialog .ae-result-grid { grid-template-columns: minmax(0, 1fr); }
        .ae-purchase-dialog .ae-result-orders { display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px 10px; }
        .ae-purchase-dialog .ae-result-order-ids { font-variant-numeric: tabular-nums; user-select: all; }
        .ae-purchase-dialog .ae-result-status { display: inline-block; padding: 2px 8px; border-radius: 5px; background: #fff2db; color: #764819; }
        .ae-purchase-dialog .ae-result-note { margin: 12px 0 0; color: #547088; }
        .ae-purchase-dialog .ae-result-feedback { margin: 6px 0 0; color: #547088; }
        .ae-purchase-dialog .ae-result-feedback:empty { display: none; }
        .ae-purchase-dialog .ae-delivery-hint { margin: 8px 0 0; color: #647d90; font-size: 12px; }
        @media (max-width: 600px) {
            .ae-purchase-dialog .ae-purchase-grid { grid-template-columns: minmax(0, 1fr); }
            .ae-purchase-dialog header, .ae-purchase-dialog footer, .ae-purchase-dialog .ae-purchase-body { padding-inline: 12px; }
        }
        .ae-procurement .flt-stat-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        @media (max-width: 540px) { .ae-procurement .flt-stat-grid { grid-template-columns: 1fr; } }
    </style>
@endpush

@section('content')
<section class="content-header"><h1>{{ $title }} <small>{{ __('aliexpress.page_descriptions.aliexpress_procurement') }}</small></h1></section>
<section class="content flt ae-procurement">
    <form class="flt-card flt-filters" method="get" action="{{ $action }}" data-loading="region" data-loading-target="#ae-procurement-list"
        data-logistics-filters data-search-options="{{ __('frontend_list_template.search_options') }}"
        data-no-options="{{ __('frontend_list_template.no_options') }}" data-clear-choice="{{ __('frontend_list_template.clear_choice') }}">
        <input type="hidden" name="per_page" value="{{ $perPage }}">
        <div class="flt-filter-grid">
            <label>{{ __('aliexpress.fields.keyword') }}
                <input type="search" name="keyword" value="{{ $keyword }}" maxlength="191" placeholder="{{ __('aliexpress.hints.procurement_search') }}">
            </label>
            <div><label class="flt-field-label" for="ae-procurement-status">{{ __('aliexpress.fields.status') }}</label>
                <select id="ae-procurement-status" name="status">
                    <option value="">{{ __('frontend_list_template.all') }}</option>
                    @foreach (['ready', 'exception', 'purchased', 'pending_review'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ __('aliexpress.status.'.$option) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="flt-filter-actions">
            <button type="submit" class="flt-btn flt-primary"><i class="fa fa-search" aria-hidden="true"></i> {{ __('frontend_list_template.query') }}</button>
            <a class="flt-btn" href="{{ $action }}" data-loading="region" data-loading-target="#ae-procurement-list">{{ __('frontend_list_template.reset') }}</a>
        </div>
    </form>

    <div class="flt-stat-grid" aria-label="{{ __('frontend_list_template.stats_title') }}">
        @foreach (['ready' => ['blue', 'fa-shopping-cart'], 'exception' => ['orange', 'fa-warning']] as $key => [$tone, $icon])
            <article class="flt-stat" data-stat-tone="{{ $tone }}">
                <div><h3>{{ __('aliexpress.status.'.$key) }}</h3><p><strong>{{ number_format($summary[$key]) }}</strong><span>{{ __('frontend_list_template.stats_unit') }}</span></p></div>
                <span class="flt-stat-icon"><i class="fa {{ $icon }}" aria-hidden="true"></i></span>
            </article>
        @endforeach
    </div>

    <section id="ae-procurement-list" class="flt-card flt-records shopify-orders-list" data-status-url="{{ route('aliexpress.procurement.statuses', absolute: false) }}">
        <div class="flt-toolbar">
            <div class="flt-selection">
                {{ __('frontend_list_template.records', ['count' => $items->total()]) }}
                <span class="flt-toolbar-divider" aria-hidden="true"></span>{{ __('aliexpress.hints.partial') }}
                @if ($items->isNotEmpty())
                    <span class="flt-toolbar-divider" aria-hidden="true"></span>
                    <span data-ae-procurement-count="{{ __('frontend_list_template.selected_records', ['count' => '{count}']) }}" aria-live="polite">{{ __('frontend_list_template.selected_records', ['count' => 0]) }}</span>
                @endif
            </div>
        </div>
        <div class="flt-table-region">
            <div class="flt-table-scroll logistics-orders-scroll {{ $items->isEmpty() ? 'is-empty' : '' }}" tabindex="0" aria-label="{{ $title }}">
                <table class="table table-hover logistics-table logistics-orders-table ae-order-table">
                    <caption class="flt-sr-only">{{ $title }}</caption>
                    <colgroup>
                        <col class="ae-check-column"><col class="ae-order-column"><col class="ae-store-column">
                        <col><col class="ae-payment-column"><col class="ae-purchase-column"><col class="ae-fee-column"><col class="ae-actions-column">
                    </colgroup>
                    <thead><tr>
                        <th scope="col" class="logistics-sticky-left flt-check"><input type="checkbox" data-ae-procurement-check-all aria-label="{{ __('frontend_list_template.check_page') }}" @disabled($items->isEmpty())></th>
                        <th scope="col" class="logistics-order-identifiers-heading">{{ __('logistics.orders.identifier_information') }}</th>
                        <th scope="col" class="logistics-store-information-heading">{{ __('logistics.orders.store_information') }}</th>
                        <th scope="col" class="logistics-sale-product-details-heading">{{ __('logistics.orders.sale_product_details') }}</th>
                        <th scope="col" class="logistics-payment-information-heading">{{ __('logistics.orders.payment_information') }}</th>
                        <th scope="col" class="ae-purchase-information">{{ __('aliexpress.fields.procurement_information') }}</th>
                        <th scope="col" class="ae-purchase-information">{{ __('aliexpress.fields.procurement_fees') }}</th>
                        <th scope="col">{{ __('aliexpress.fields.procurement_actions') }}</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($items as $item)
                        @php
                            $issue = $item->source_issue ?? ($item->supplier_sku === null ? 'missing_mapping' : (!$item->is_enabled ? 'disabled_mapping' : null));
                            $purchased = $item->purchased_at !== null;
                            $pending = !$purchased && $item->purchase_started_at !== null;
                            $canPurchase = !$purchased && !$pending && !$issue;
                            $order = $orders->get($item->logistics_order_id);
                            $line = $orderLines->get($item->logistics_order_item_id);
                            $line = $line && (int) $line->logistics_order_id === (int) $item->logistics_order_id ? $line : null;
                            $paymentMethod = $order?->payment_method;
                            $paymentType = $paymentTypes[$order?->payment_type] ?? null;
                            $orderNumber = filled($item->shopify_order_number) ? '#'.ltrim($item->shopify_order_number, '#') : null;
                        @endphp
                        <tr>
                            <td class="logistics-sticky-left"><input type="checkbox" data-ae-procurement-check value="{{ $item->listKey() }}" aria-label="{{ __('frontend_list_template.check_record', ['id' => $item->listKey()]) }}"></td>
                            <td class="logistics-order-identifiers">@include('portals.aliexpress.procurement.fields', ['group' => 'logistics-order-identifier', 'fields' => [
                                ['logistics.orders.identifiers.shopify_order_number', $orderNumber],
                                ['logistics.orders.identifiers.shopify_order_id', $item->shopify_order_id],
                                ['logistics.orders.order_time_identifiers.ordered', $item->order_created_at?->timezone('Asia/Shanghai')->format('Y-m-d H:i')],
                            ]])</td>
                            <td class="logistics-store-information">@include('portals.aliexpress.procurement.fields', ['group' => 'logistics-store-information', 'fields' => [
                                ['logistics.orders.store_identifiers.store_name', $item->store_name ?: $item->shop_domain],
                                ['logistics.common.store_domain', $historicalDomains[$item->logistics_order_id] ?? __('logistics.common.historical_domain_unknown')],
                                ['logistics.orders.store_identifiers.login_address', $item->shop_domain],
                                ['logistics.orders.list.owner', $order?->assigned_owner_name ?: __('logistics.orders.list.owner_unassigned')],
                                ['logistics.orders.list.operator', $order?->operator_name],
                                ['logistics.orders.store_identifiers.group_names', $order?->group_names],
                            ]])</td>
                            <td class="logistics-sale-product-details">
                                @include('portals.aliexpress.procurement.product-detail')
                            </td>
                            <td class="logistics-payment-information">@include('portals.aliexpress.procurement.fields', ['group' => 'logistics-payment-information', 'fields' => [
                                ['logistics.orders.payment_identifiers.status', $order?->payment_status, $order?->payment_status === '已付款' ? 'is-paid' : 'is-pending'],
                                ['logistics.orders.payment_identifiers.method', filled($paymentType) ? trim($paymentMethod.' ('.$paymentType.')') : $paymentMethod],
                                ['logistics.orders.payment_identifiers.gateway', $order?->payment_gateway],
                                ['logistics.orders.payment_identifiers.collection_account', $order?->collection_account],
                                ['logistics.orders.payment_identifiers.collection_account_email', $order?->collection_account_email ?: __('logistics.orders.payment_identifiers.unmatched'), $order?->collection_account_email ? '' : 'is-unmatched'],
                            ]])</td>
                            <td class="ae-purchase-information">
                                @if ($purchased)
                                    <dl>
                                        <dt>{{ __('aliexpress.purchase.information.account') }}</dt>
                                        <dd>{{ \App\Portals\Operation\AliExpressProductDetailService::catalogText((string) $item->purchase_account_name) ?: $blank }}</dd>
                                    </dl>
                                    <div class="ae-purchase-order-status" data-order-status-id="{{ $item->id }}">
                                        @include('portals.aliexpress.procurement.order-status')
                                    </div>
                                @endif
                                @if ($item->order_memo !== null)
                                    <details class="ae-memo-history">
                                        <summary>{{ __('aliexpress.purchase.memo_snapshot') }}</summary>
                                        <div>{{ $item->order_memo }}</div>
                                    </details>
                                @endif
                            </td>
                            <td class="ae-purchase-information" data-order-fees>
                                @if ($purchased)
                                    @include('portals.aliexpress.procurement.order-fees')
                                @else
                                    {{ $blank }}
                                @endif
                            </td>
                            <td class="orders-row-actions">
                                <button type="button" class="flt-btn {{ $canPurchase ? 'flt-primary' : '' }}"
                                    data-ae-purchase @disabled(!$canPurchase)
                                    @if ($canPurchase && !$order?->usesAliExpressProcurement())
                                        data-preview-url="{{ route('aliexpress.procurement.preview', $item->id) }}"
                                        data-purchase-url="{{ route('aliexpress.procurement.purchase', $item->id) }}"
                                    @elseif ($canPurchase)
                                        data-preview-url="{{ route('aliexpress.procurement.source-preview', [$item->logistics_order_id, $item->logistics_order_item_id]) }}"
                                        data-purchase-url="{{ route('aliexpress.procurement.source-purchase', [$item->logistics_order_id, $item->logistics_order_item_id]) }}"
                                    @endif>
                                    @if ($purchased) {{ __('aliexpress.status.purchased') }}
                                    @elseif ($pending) {{ __('aliexpress.status.pending_review') }}
                                    @else {{ __('aliexpress.actions.purchase') }} @endif
                                </button>
                                @if ($issue)<p class="ae-issue">{{ __('aliexpress.issues.'.$issue) }}</p>@endif
                                @if ($item->supplier_url)
                                    <div><a class="flt-btn ae-supplier-link" href="{{ $item->supplier_url }}" target="_blank" rel="noopener noreferrer">{{ __('aliexpress.actions.open_link') }}</a></div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($items->isEmpty())
                <div class="flt-empty-host"><div class="flt-empty"><i class="fa fa-search" aria-hidden="true"></i><h4>{{ __('frontend_list_template.empty_title') }}</h4><p>{{ __('frontend_list_template.empty_hint') }}</p></div></div>
            @endif
        </div>
        <nav class="flt-pagination" aria-label="{{ __('frontend_list_template.pagination') }}" data-loading="region" data-loading-target="#ae-procurement-list">
            <form method="get" action="{{ $action }}">
                <input type="hidden" name="keyword" value="{{ $keyword }}"><input type="hidden" name="status" value="{{ $status }}">
                <label>{{ __('frontend_list_template.per_page') }}
                    <select name="per_page" aria-label="{{ __('frontend_list_template.page_size') }}" onchange="this.form.requestSubmit()">
                        @foreach ([20, 50, 100] as $size)<option @selected($perPage === $size)>{{ $size }}</option>@endforeach
                    </select>
                </label>
            </form>
            @if ($items->onFirstPage())<button type="button" class="flt-btn" disabled>{{ __('frontend_list_template.previous') }}</button>@else<a class="flt-btn" href="{{ $items->previousPageUrl() }}">{{ __('frontend_list_template.previous') }}</a>@endif
            <strong>{{ __('frontend_list_template.page_label', ['page' => $items->currentPage(), 'pages' => $lastPage]) }}</strong>
            @if ($items->hasMorePages())<a class="flt-btn" href="{{ $items->nextPageUrl() }}">{{ __('frontend_list_template.next') }}</a>@else<button type="button" class="flt-btn" disabled>{{ __('frontend_list_template.next') }}</button>@endif
            <form method="get" action="{{ $action }}">
                <input type="hidden" name="keyword" value="{{ $keyword }}"><input type="hidden" name="status" value="{{ $status }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
                <label>{{ __('frontend_list_template.jump_to') }} <input type="number" name="page" min="1" max="{{ $lastPage }}" step="1" required aria-label="{{ __('frontend_list_template.page_placeholder') }}"></label>
                <button type="submit" class="flt-btn flt-primary">{{ __('frontend_list_template.jump') }}</button>
            </form>
        </nav>
    </section>
    <dialog class="flt-dialog ae-purchase-dialog" id="ae-purchase-dialog" aria-labelledby="ae-purchase-title"
        data-preview-message="{{ __('aliexpress.purchase.loading') }}" data-submitting="{{ __('aliexpress.purchase.submitting') }}"
        data-error="{{ __('aliexpress.purchase.request_failed') }}"
        data-address-error="{{ __('aliexpress.purchase.address_problems') }}"
        data-preview-timeout="{{ __('aliexpress.purchase.preview_timeout') }}"
        data-submit-timeout="{{ __('aliexpress.purchase.submit_timeout') }}"
        data-submit-unknown="{{ __('aliexpress.purchase.submit_unknown') }}"
        data-session-expired="{{ __('aliexpress.purchase.session_expired') }}"
        data-confirm-title="{{ __('aliexpress.purchase.title') }}"
        data-success-title="{{ __('aliexpress.purchase.success_title') }}"
        data-copied="{{ __('aliexpress.messages.copied') }}"
        data-copy-failed="{{ __('aliexpress.messages.copy_failed') }}" data-blank="{{ $blank }}">
        <header><h3 id="ae-purchase-title">{{ __('aliexpress.purchase.title') }}</h3></header>
        <form data-purchase-form data-loading="off" novalidate>
            <div class="ae-purchase-body">
                <div class="ae-purchase-alert" data-address-problems role="status" hidden>
                    <strong>{{ __('aliexpress.purchase.address_problems') }}</strong><ul></ul>
                </div>
                <div class="ae-purchase-details" data-purchase-details hidden>
                    <section class="ae-purchase-section" aria-labelledby="ae-address-section">
                        <h4 id="ae-address-section">{{ __('aliexpress.purchase.address_section') }}</h4>
                        <p class="ae-local-country" data-local-country hidden>{{ __('aliexpress.purchase.local_country') }} <strong data-purchase-field="country_name"></strong></p>
                        <dl class="ae-purchase-grid ae-address-table">
                            @foreach (['contact_person' => 120, 'mobile_no' => 40, 'country_code' => 2, 'province' => 120, 'city' => 120, 'zip' => 32, 'address' => 250] as $field => $max)
                                @php($label = __('aliexpress.purchase.'.$field))
                                <div class="ae-purchase-field" data-address-field="{{ $field }}"
                                    data-missing-message="{{ __('aliexpress.purchase.field_missing', ['field' => $label]) }}"
                                    data-invalid-message="{{ __('aliexpress.purchase.field_invalid', ['field' => $label]) }}">
                                    <dt><label for="ae-address-{{ $field }}">{{ $label }}</label></dt>
                                    <dd>
                                        <input id="ae-address-{{ $field }}" name="{{ $field === 'country_code' ? 'country' : $field }}" maxlength="{{ $max }}"
                                            @if ($field === 'country_code') pattern="[A-Za-z]{2}" @endif
                                            @if ($field === 'mobile_no') type="tel" @endif
                                            @required($field !== 'province') aria-describedby="ae-address-note-{{ $field }}">
                                        <small id="ae-address-note-{{ $field }}" data-address-field-note hidden></small>
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </section>
                    <section class="ae-purchase-section" aria-labelledby="ae-product-section">
                        <h4 id="ae-product-section">{{ __('aliexpress.purchase.product_section') }}</h4>
                        <dl class="ae-purchase-grid">
                            @foreach (['sku' => 'sku', 'supplier_sku' => 'procurement_supplier_sku', 'sku_attr' => 'procurement_supplier_sku_attr', 'quantity' => 'quantity'] as $field => $label)
                                <div class="ae-purchase-field {{ $field === 'quantity' ? '' : 'ae-purchase-wide' }}">
                                    <dt>{{ \Illuminate\Support\Str::chopEnd(__('aliexpress.fields.'.$label), '：') }}</dt><dd data-purchase-field="{{ $field }}"></dd>
                                </div>
                            @endforeach
                            <div class="ae-purchase-field">
                                <dt>{{ __('aliexpress.purchase.account') }}</dt><dd data-purchase-field="account"></dd>
                            </div>
                        </dl>
                        <p class="ae-delivery-hint">{{ __('aliexpress.purchase.delivery_hint') }}</p>
                    </section>
                    <section class="ae-purchase-section" aria-labelledby="ae-memo-section">
                        <h4 id="ae-memo-section">{{ __('aliexpress.purchase.order_memo') }}</h4>
                        <div class="ae-memo-text" data-purchase-field="order_memo" data-empty="{{ __('aliexpress.purchase.memo_disabled') }}"></div>
                    </section>
                </div>
                <div class="ae-purchase-result" data-purchase-result hidden>
                    <dl class="ae-purchase-grid ae-result-grid">
                        <div class="ae-purchase-field">
                            <dt>{{ __('aliexpress.purchase.result_order_ids') }}</dt>
                            <dd class="ae-result-orders">
                                <span class="ae-result-order-ids" data-result-order-ids></span>
                                <button type="button" class="flt-btn" data-copy-order-ids aria-label="{{ __('aliexpress.purchase.copy_order_ids') }}">{{ __('aliexpress.purchase.copy') }}</button>
                            </dd>
                        </div>
                        <div class="ae-purchase-field">
                            <dt>{{ __('aliexpress.purchase.result_status') }}</dt>
                            <dd><span class="ae-result-status">{{ __('aliexpress.purchase.payment_status.awaiting_payment') }}</span></dd>
                        </div>
                    </dl>
                    <p class="ae-result-note">{{ __('aliexpress.purchase.payment_instruction') }}</p>
                    <p class="ae-result-feedback" data-copy-feedback role="status"></p>
                </div>
            </div>
            <footer>
                <p class="ae-purchase-message" data-purchase-message role="status" aria-live="polite" aria-atomic="true"></p>
                <div class="ae-purchase-actions">
                    <button type="button" class="flt-btn" data-purchase-close>{{ __('aliexpress.purchase.close') }}</button>
                    <button type="submit" class="flt-btn flt-primary" disabled>{{ __('aliexpress.purchase.confirm') }}</button>
                </div>
            </footer>
        </form>
    </dialog>
</section>
@endsection

@push('scripts')
    <script src="{{ request()->getSchemeAndHttpHost() }}/assets/erp/shopify-orders-filters.js?v=20261123-19"></script>
    <script src="{{ request()->getSchemeAndHttpHost() }}/js/aliexpress-procurement.js?v=20261218-1" defer></script>
@endpush
