@extends('portal.layout')

@php
    $page = $manage ? 'aliexpress_selection_manage' : 'aliexpress_selection_browse';
    $title = __('aliexpress.menus.'.$page);
    $action = route($manage ? 'aliexpress.selection.index' : 'aliexpress.selection.browse');
    $lastPage = max(1, $products->lastPage());
    $canViewOrders = $portal->menus->contains(fn ($menu) => $menu->code === 'aliexpress_procurement' && $menu->is_enabled);
    $blank = __('aliexpress.hints.blank');
@endphp
@section('page_title', $title)

@push('styles')
    <link rel="stylesheet" href="{{ request()->getSchemeAndHttpHost() }}/css/frontend-list-template.css?v=20261125-1">
    <style>
        .ae-selection .flt-filters .flt-field-label { margin-bottom: 8px; }
        .ae-selection .flt-table-scroll table { min-width: 900px; table-layout: auto; }
        .ae-selection .flt-table-scroll th { width: auto; }
        .ae-selection .ae-selection-table table { min-width: 1060px; table-layout: fixed; }
        .ae-selection .ae-selection-product-column { width: 25%; }
        .ae-selection .ae-selection-id-column { width: 11%; }
        .ae-selection .ae-selection-skus-column { width: 26%; }
        .ae-selection .ae-selection-link-column { width: 10%; }
        .ae-selection .ae-selection-status-column { width: 7%; }
        .ae-selection .ae-selection-time-column { width: 10%; }
        .ae-selection .ae-selection-actions-column { width: 11%; }
        .ae-selection .ae-selection-table :is(th, td):is(:first-child, :nth-child(3)) { text-align: left; }
        .ae-selection .ae-selection-image-row { display: flex; align-items: center; gap: 10px; }
        .ae-selection .ae-selection-image-row > div { min-width: 0; }
        .ae-selection .ae-selection-image { display: block; flex: none; border-radius: 5px; }
        .ae-selection .ae-selection-image img { display: block; width: 48px; height: 48px; object-fit: contain; border: 1px solid #d9e8f3; border-radius: inherit; background: #fff; }
        .ae-selection .ae-selection-image:focus-visible { outline: 2px solid #2188be; outline-offset: 2px; }
        .ae-selection .ae-product-name { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden; overflow-wrap: anywhere; }
        .ae-selection .ae-product-id { white-space: nowrap; font-variant-numeric: tabular-nums; }
        .ae-selection .ae-sku-preview-list { display: grid; gap: 4px; min-width: 0; padding: 0; margin: 0; list-style: none; }
        .ae-selection .ae-sku-preview-list li { min-width: 0; }
        .ae-selection .ae-selection-table.is-manage table { min-width: 1320px; }
        .ae-selection .is-manage .ae-selection-product-column { width: 16%; }
        .ae-selection .is-manage .ae-selection-id-column { width: 10%; }
        .ae-selection .is-manage .ae-selection-skus-column { width: 39%; }
        .ae-selection .is-manage .ae-selection-link-column { width: 8%; }
        .ae-selection .is-manage .ae-selection-status-column { width: 6%; }
        .ae-selection .is-manage .ae-selection-time-column { width: 9%; }
        .ae-selection .is-manage .ae-selection-actions-column { width: 12%; }
        .ae-selection .ae-delete-form { display: inline; margin-left: 5px; }
        .ae-selection .ae-selection-table.is-manage { --sku-amount-width: 256px; }
        .ae-selection .ae-sku-heading,
        .ae-selection .is-manage .ae-sku-preview-list li {
            display: grid;
            grid-template-columns: minmax(0, 1fr) var(--sku-amount-width);
            gap: 12px;
            align-items: center;
        }
        .ae-selection .is-manage .ae-sku-preview-list { gap: 0; }
        .ae-selection .is-manage .ae-sku-preview-list li { padding: 5px 0; }
        .ae-selection .is-manage .ae-sku-preview-list li + li { border-top: 1px solid #e1ebf3; }
        .ae-selection .is-manage .ae-sku-preview-list .ae-sku-chip { min-width: 0; justify-self: start; }
        .ae-selection .ae-sku-costs {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 8px;
            margin: 4px 0 0;
            font-size: 12px;
            line-height: 1.4;
            text-align: left;
        }
        .ae-selection .ae-sku-costs dt { color: #526d83; font-weight: 400; }
        .ae-selection .ae-sku-costs dd { margin: 0; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
        .ae-selection .ae-selection-table .ae-sku-costs {
            grid-template-columns: 88px repeat(2, minmax(0, 1fr));
            margin: 0;
            text-align: right;
        }
        .ae-selection .ae-selection-table .ae-sku-costs dt {
            position: absolute;
            width: 1px;
            height: 1px;
            overflow: hidden;
            clip-path: inset(50%);
        }
        .ae-selection .ae-sku-chip {
            display: block;
            box-sizing: border-box;
            max-width: 100%;
            padding: 3px 8px;
            border: 1px solid #d9e8f3;
            border-radius: 5px;
            background: #f0f7fc;
            color: #365c75;
            cursor: pointer;
            font: 12px/18px ui-monospace, Consolas, monospace;
            text-align: left;
            white-space: nowrap;
        }
        .ae-selection .ae-sku-chip-label { display: block; overflow: hidden; text-overflow: ellipsis; }
        .ae-selection .ae-sku-chip:hover { border-color: #a9c9df; background: #e1eff9; }
        .ae-selection .ae-sku-chip:focus-visible { outline: 2px solid #2188be; outline-offset: 1px; }
        .ae-selection .ae-sku-chip-more { margin-top: 4px; font-weight: 600; }
        .ae-selection .ae-sku-details-table table { min-width: 560px; table-layout: fixed; }
        .ae-selection .ae-sku-details-table.is-manage table { min-width: 780px; }
        .ae-selection .ae-details-code-column { width: 42%; }
        .ae-selection .ae-sku-details-table.is-manage .ae-details-code-column { width: 36%; }
        .ae-selection .ae-details-supplier-column { width: 150px; }
        .ae-selection .ae-details-status-column { width: 90px; }
        .ae-selection .ae-details-actions-column { width: 145px; }
        .ae-selection .ae-sku-details-table :is(th, td) { padding: 7px 9px; }
        .ae-selection .ae-sku-details-table :is(th, td):nth-child(-n+2) { text-align: left; }
        .ae-selection .ae-sku-detail-code code { padding: 0; background: transparent; color: #46647a; overflow-wrap: anywhere; white-space: normal; }
        .ae-selection .ae-related-stats { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        .ae-selection .ae-related-table table { min-width: 880px; }
        .ae-selection .ae-related-table td { padding: 8px 10px; }
        .ae-selection .ae-order-hint { margin: 10px 0; color: #71899d; }
        .ae-selection .ae-dialog { width: min(1180px, 94vw); max-height: 88dvh; }
        .ae-selection .ae-dialog:has(.ae-editor) { width: min(1200px, 94vw); }
        .ae-selection .ae-dialog > header { position: sticky; top: 0; z-index: 2; padding-block: 12px; }
        .ae-selection .ae-dialog > header h3 { margin: 0; overflow-wrap: anywhere; }
        .ae-selection .ae-dialog .ae-dialog-status { text-align: center; }
        .ae-selection .ae-dialog-status .flt-spinner { vertical-align: middle; margin-right: 7px; }
        .ae-selection .ae-dialog-status .flt-btn { margin-left: 8px; }
        .ae-selection .ae-editor .ae-link-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-top: 8px; }
        .ae-selection .ae-editor .ae-preview { overflow-wrap: anywhere; color: #2188be; font-weight: 600; }
        .ae-selection .ae-editor .ae-field-error { display: block; margin-top: 6px; color: #b84137; }
        .ae-selection .ae-editor .ae-field-note { display: block; color: #71899d; margin: 8px 0; }
        .ae-selection .ae-editor .flt-filter-grid label { min-width: 0; margin-bottom: 0; }
        .ae-selection .ae-editor .ae-product-fields { grid-template-columns: minmax(180px, 1fr) minmax(0, 2fr); }
        .ae-selection .ae-editor .ae-product-fields > label > input,
        .ae-selection .ae-product-link-controls :is(input, .flt-btn) { box-sizing: border-box; height: 36px; }
        .ae-selection .ae-product-link-controls input { flex: 1 1 240px; width: auto; min-width: 0; margin-top: 0; }
        .ae-selection .ae-product-link-controls .flt-btn { flex: 0 0 auto; white-space: nowrap; }
        .ae-selection .ae-editor .ae-link-error:empty, .ae-selection .ae-link-feedback:not(:has(button:not([hidden]))):not(:has(span:not(:empty))) { display: none; }
        .ae-selection .ae-product-remark { grid-column: 1 / -1; }
        .ae-selection .ae-product-remark textarea { width: 100%; }
        .ae-selection .ae-remark { white-space: pre-wrap; overflow-wrap: anywhere; }
        .ae-selection .ae-specification { margin: 12px 0; padding: 14px; min-width: 0; border: 1px solid #e1eaf1; border-radius: 8px; }
        .ae-selection .ae-specification small { display: block; margin: 5px 0; color: #71899d; }
        .ae-selection .ae-specification code { overflow-wrap: anywhere; white-space: normal; }
        .ae-selection .ae-sku-editor-table { max-height: 300px; margin-bottom: 12px; border: 1px solid #e1eaf1; border-radius: 8px; }
        .ae-selection .ae-sku-editor-table table { min-width: 1120px; table-layout: fixed; }
        .ae-selection .ae-sku-editor-table .ae-sku-pinyin-column { width: 90px; }
        .ae-selection .ae-sku-editor-table .ae-sku-attribute-column { width: 100px; }
        .ae-selection .ae-sku-editor-table .ae-sku-supplier-column { width: 120px; }
        .ae-selection .ae-sku-editor-table .ae-sku-order-column { width: 140px; }
        .ae-selection .ae-sku-editor-table .ae-sku-cost-column { width: 132px; }
        .ae-selection .ae-sku-editor-table .ae-sku-money-column { width: 82px; }
        .ae-selection .ae-sku-editor-table .ae-sku-status-column { width: 108px; }
        .ae-selection .ae-sku-editor-table .ae-sku-action-column { width: 101px; }
        .ae-selection .ae-sku-editor-table th { white-space: normal; }
        .ae-selection .ae-sku-editor-table .ae-sku-cost-heading, .ae-selection .ae-sku-editor-table [data-ae-remove] { white-space: nowrap; }
        .ae-selection .ae-sku-cost { display: grid; grid-template-columns: minmax(0, 1fr) max-content; align-items: center; gap: 6px; }
        .ae-selection .ae-sku-cost input { min-width: 0; }
        .ae-selection .ae-sku-editor-table input[data-ae-estimated-fee]:read-only {
            background-color: #f3f6f9;
            border-color: #dce5ed;
            color: #405970;
        }
        .ae-selection .ae-sku-currency { color: #71899d; }
        .ae-selection .ae-sku-editor-table td { padding: 6px 8px; text-align: left; vertical-align: middle; }
        .ae-selection .ae-sku-editor-table td:is(:first-child, :last-child) { position: static; }
        .ae-selection .ae-sku-editor-table :is(th, td):is(:first-child, :last-child) { left: auto; right: auto; box-shadow: none; }
        .ae-selection .ae-sku-editor-table td:last-child { text-align: center; }
        .ae-selection .ae-variant-options-scroll { max-height: 260px; overflow: auto; }
        .ae-selection .ae-variant-options-scroll table { min-width: 935px; table-layout: fixed; }
        .ae-selection .ae-variant-check-column { width: 56px; }
        .ae-selection .ae-variant-image-column { width: 84px; }
        .ae-selection .ae-variant-id-column { width: 180px; }
        .ae-selection .ae-variant-price-column { width: 92px; }
        .ae-selection .ae-variant-currency-column { width: 64px; }
        .ae-selection .ae-variant-shipping-column { width: 175px; }
        .ae-selection .ae-variant-tax-column { width: 110px; }
        .ae-selection .ae-variant-options-scroll td:nth-last-child(2) { overflow-wrap: anywhere; }
        .ae-selection .ae-freight-warning { display:block; color:#a54c00; font-size:12px; white-space:nowrap; }
        .ae-selection [data-shipping-warning][hidden] { display:none; }
        .ae-selection [data-shipping-warning] { display:block; margin-top:4px; text-align:center; }
        .ae-selection [data-confirm-free] { padding:0; white-space:nowrap; font-size:12px; }
        .ae-selection .ae-variant-options-scroll :is(th, td) { padding: 7px 10px; text-align: center; vertical-align: middle; }
        .ae-selection .ae-variant-options-scroll :is(th, td):nth-child(3) { text-align: left; }
        .ae-selection .ae-variant-options-scroll td:is(:first-child, :last-child) { position: static; }
        .ae-selection .ae-variant-options-scroll :is(th, td):is(:first-child, :last-child) { left: auto; right: auto; box-shadow: none; }
        .ae-selection .ae-variant-options-scroll input[type=checkbox] { display: block; margin: 0 auto; }
        .ae-selection .ae-variant-picker .ae-variant-action-status { margin-bottom: 0; }
        .ae-selection .ae-variant-picker .ae-variant-action-status:empty { display: none; }
        .ae-selection .ae-variant-picker .ae-variant-action-status.is-warning { color: #b84137; }
        .ae-selection .ae-variant-image img { display: block; width: 54px; height: 54px; object-fit: contain; margin: auto; border-radius: 4px; }
        .ae-selection .ae-variant-image small { display: block; margin-top: 4px; color: #71899d; }
        .ae-selection .flt-empty-host, .ae-selection .flt-empty { min-height: 220px; }
        @media (max-width: 760px) {
            .ae-selection .ae-editor .flt-filter-grid { grid-template-columns: 1fr; gap: 14px; }
            .ae-selection .ae-dialog > header { padding-inline: 16px; }
            .ae-selection .ae-related-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
    </style>
@endpush

@section('content')
<section class="content-header"><h1>{{ $title }} <small>{{ __('aliexpress.page_descriptions.'.$page) }}</small></h1></section>
<section class="content flt ae-selection" data-aliexpress data-copied="{{ __('aliexpress.messages.copied') }}" data-copy-failed="{{ __('aliexpress.messages.copy_failed') }}">
    @if (session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if (session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif
    <form class="flt-card flt-filters" method="get" action="{{ $action }}" data-loading="region" data-loading-target="#ae-list"
        data-logistics-filters data-search-options="{{ __('frontend_list_template.search_options') }}"
        data-no-options="{{ __('frontend_list_template.no_options') }}" data-clear-choice="{{ __('frontend_list_template.clear_choice') }}">
        <input type="hidden" name="per_page" value="{{ $perPage }}">
        <div class="flt-filter-grid">
            <label>{{ __('aliexpress.fields.keyword') }}
                <input type="search" name="keyword" value="{{ $keyword }}" maxlength="191" placeholder="{{ __('aliexpress.hints.selection_search') }}">
            </label>
            @if ($manage)
                <div><label class="flt-field-label" for="ae-selection-status">{{ __('aliexpress.fields.status') }}</label>
                    <select name="status" id="ae-selection-status">
                        <option value="">{{ __('frontend_list_template.all') }}</option>
                        @foreach (['enabled', 'disabled'] as $option)
                            <option value="{{ $option }}" @selected($status === $option)>{{ __('aliexpress.status.'.$option) }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>
        <div class="flt-filter-actions">
            <button type="submit" class="flt-btn flt-primary"><i class="fa fa-search" aria-hidden="true"></i> {{ __('frontend_list_template.query') }}</button>
            <a class="flt-btn" href="{{ $action }}" data-loading="region" data-loading-target="#ae-list">{{ __('frontend_list_template.reset') }}</a>
        </div>
    </form>

    <section id="ae-list" class="flt-card flt-records">
        <div class="flt-toolbar">
            <div class="flt-selection">{{ __('frontend_list_template.records', ['count' => $products->total()]) }}<span aria-live="polite" data-ae-feedback></span></div>
            @if ($manage)
                <div class="flt-toolbar-actions">
                    <button type="button" class="flt-btn flt-primary" data-ae-form-url="{{ route('aliexpress.selection.create') }}" data-ae-title="{{ __('aliexpress.actions.create') }}">
                        <i class="fa fa-plus" aria-hidden="true"></i> {{ __('aliexpress.actions.create') }}
                    </button>
                </div>
            @endif
        </div>
        <div class="flt-table-region">
            <div class="flt-table-scroll ae-selection-table {{ $manage ? 'is-manage' : '' }} {{ $products->isEmpty() ? 'is-empty' : '' }}" tabindex="0" aria-label="{{ $title }}">
                <table>
                    <caption class="flt-sr-only">{{ $title }}</caption>
                    <colgroup>
                        <col class="ae-selection-product-column"><col class="ae-selection-id-column"><col class="ae-selection-skus-column">
                        <col class="ae-selection-link-column"><col class="ae-selection-status-column"><col class="ae-selection-time-column"><col class="ae-selection-actions-column">
                    </colgroup>
                    <thead><tr>
                        @foreach (['name', 'supplier_product_id', 'sku', 'supplier_url', 'status', 'updated_at', 'actions'] as $column)
                            <th scope="col">
                                @if ($manage && $column === 'sku')
                                    <div class="ae-sku-heading">
                                        <span>{{ __('aliexpress.fields.sku') }}</span>
                                        <div class="ae-sku-costs">
                                            @foreach (['supplier_original_price', ...\App\Models\AliExpressSelectionSku::ESTIMATED_FEE_FIELDS] as $costField)
                                                <span>{{ __('aliexpress.fields.'.$costField) }}</span>
                                            @endforeach
                                        </div>
                                    </div>
                                @else
                                    {{ __('aliexpress.fields.'.$column) }}
                                @endif
                            </th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                    @foreach ($products as $product)
                        @php
                            $active = $product->skus->where('is_enabled', true);
                            $displayName = \App\Portals\Operation\AliExpressProductDetailService::catalogText((string) $product->name);
                            $displayRemark = \App\Portals\Operation\AliExpressProductDetailService::catalogText((string) $product->remark);
                            $remaining = max(0, $product->skus->count() - 5);
                            $mainImage = $manage ? $product->skus->lazy()
                                ->map(fn ($sku) => \App\Models\AliExpressSelectionSku::supplierImageUrl($sku->supplier_product_image_url))
                                ->first(fn ($url) => $url !== null) : null;
                            $copy = implode("\n", array_filter([
                                $displayName, __('aliexpress.fields.supplier_product_id').' '.$product->supplier_product_id, $displayRemark,
                                ...$active->map(fn ($sku) => $sku->sku.' · '.\App\Portals\Operation\AliExpressProductDetailService::catalogText($sku->attribute.(filled($sku->package_label) ? ' · '.$sku->package_label : '')))->all(),
                            ], fn ($value) => $value !== '' && $value !== null));
                        @endphp
                        <tr>
                            <td class="flt-name">
                                <div class="ae-selection-image-row">
                                    @if ($mainImage)
                                        <a class="ae-selection-image" href="{{ $mainImage }}" target="_blank" rel="noopener noreferrer"
                                            aria-label="{{ __('aliexpress.variant_import.product_image') }} · {{ $displayName }}">
                                            <img src="{{ $mainImage }}" alt="" width="48" height="48" loading="lazy" referrerpolicy="no-referrer">
                                        </a>
                                    @endif
                                    <div>
                                        <strong class="ae-product-name" title="{{ $displayName }}">{{ $displayName }}</strong>
                                        @if ($displayRemark)<small class="ae-remark">{{ $displayRemark }}</small>@endif
                                    </div>
                                </div>
                            </td>
                            <td class="ae-product-id">{{ $product->supplier_product_id }}</td>
                            <td data-ae-sku-cell data-ae-title="{{ __('aliexpress.actions.sku_details') }}">
                                @if ($product->skus->isEmpty())
                                    {{ $blank }}
                                @else
                                    <ul class="ae-sku-preview-list" data-ae-sku-preview-list>
                                        @foreach ($product->skus->take(5) as $sku)
                                            <li>
                                                <button type="button" class="ae-sku-chip" data-ae-details aria-haspopup="dialog" title="{{ $sku->sku }}"
                                                    aria-label="{{ __('aliexpress.actions.open_sku_details', ['sku' => $sku->sku]) }}"><span class="ae-sku-chip-label">{{ $sku->sku }}</span></button>
                                                @if ($manage)
                                                    @include('portals.aliexpress.selection.sku-costs')
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                    @if ($remaining)
                                        <button type="button" class="ae-sku-chip ae-sku-chip-more" data-ae-details aria-haspopup="dialog"
                                            aria-label="{{ __('aliexpress.actions.more_skus_label', ['count' => $remaining]) }}">{{ __('aliexpress.actions.more_skus', ['count' => $remaining]) }}</button>
                                    @endif
                                    <template data-ae-details-template>@include('portals.aliexpress.selection.sku-details')</template>
                                @endif
                            </td>
                            <td><a href="{{ $product->supplier_url }}" target="_blank" rel="noopener noreferrer">{{ __('aliexpress.actions.open_link') }} <i class="fa fa-external-link" aria-hidden="true"></i></a></td>
                            <td><span class="flt-status" data-status="{{ $active->isNotEmpty() ? 'active' : 'disabled' }}">{{ __('aliexpress.status.'.($active->isNotEmpty() ? 'enabled' : 'disabled')) }}</span></td>
                            <td class="flt-time">{{ $product->updated_at?->timezone('Asia/Shanghai')->format('Y-m-d H:i') }}</td>
                            <td>
                                @if ($active->isNotEmpty())<button type="button" class="flt-row-action" data-ae-copy="{{ $copy }}">{{ __('aliexpress.actions.copy') }}</button>@endif
                                @if ($manage)
                                    <button type="button" class="flt-row-action" data-ae-form-url="{{ route('aliexpress.selection.edit', $product) }}" data-ae-title="{{ __('aliexpress.actions.edit') }}">{{ __('frontend_list_template.edit') }}</button>
                                    <form class="ae-delete-form" method="post" action="{{ route('aliexpress.selection.destroy', $product) }}" data-loading="off">
                                        @csrf
                                        @method('DELETE')
                                        <button type="button" class="flt-row-action" data-action="delete"
                                            data-ae-delete="{{ __('aliexpress.messages.confirm_delete', ['name' => $displayName, 'count' => $product->skus->count()]) }}">{{ __('frontend_list_template.delete') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($products->isEmpty())
                <div class="flt-empty-host"><div class="flt-empty"><i class="fa fa-search" aria-hidden="true"></i><h4>{{ __('frontend_list_template.empty_title') }}</h4><p>{{ __('frontend_list_template.empty_hint') }}</p></div></div>
            @endif
        </div>
        <nav class="flt-pagination" aria-label="{{ __('frontend_list_template.pagination') }}" data-loading="region" data-loading-target="#ae-list">
            <form method="get" action="{{ $action }}">
                <input type="hidden" name="keyword" value="{{ $keyword }}"><input type="hidden" name="status" value="{{ $status }}">
                <label>{{ __('frontend_list_template.per_page') }}
                    <select name="per_page" aria-label="{{ __('frontend_list_template.page_size') }}" onchange="this.form.requestSubmit()">
                        @foreach ([20, 50, 100] as $size)<option @selected($perPage === $size)>{{ $size }}</option>@endforeach
                    </select>
                </label>
            </form>
            @if ($products->onFirstPage())<button type="button" class="flt-btn" disabled>{{ __('frontend_list_template.previous') }}</button>@else<a class="flt-btn" href="{{ $products->previousPageUrl() }}">{{ __('frontend_list_template.previous') }}</a>@endif
            <strong>{{ __('frontend_list_template.page_label', ['page' => $products->currentPage(), 'pages' => $lastPage]) }}</strong>
            @if ($products->hasMorePages())<a class="flt-btn" href="{{ $products->nextPageUrl() }}">{{ __('frontend_list_template.next') }}</a>@else<button type="button" class="flt-btn" disabled>{{ __('frontend_list_template.next') }}</button>@endif
            <form method="get" action="{{ $action }}">
                <input type="hidden" name="keyword" value="{{ $keyword }}"><input type="hidden" name="status" value="{{ $status }}"><input type="hidden" name="per_page" value="{{ $perPage }}">
                <label>{{ __('frontend_list_template.jump_to') }} <input type="number" name="page" min="1" max="{{ $lastPage }}" step="1" required aria-label="{{ __('frontend_list_template.page_placeholder') }}"></label>
                <button type="submit" class="flt-btn flt-primary">{{ __('frontend_list_template.jump') }}</button>
            </form>
        </nav>
    </section>
    <dialog class="flt-dialog ae-dialog" aria-labelledby="ae-dialog-title" data-ae-dialog
        data-loading-text="{{ __('frontend_list_template.loading') }}" data-load-failed="{{ __('aliexpress.messages.form_load_failed') }}"
        data-save-failed="{{ __('aliexpress.messages.form_save_failed') }}">
        <header>
            <h3 id="ae-dialog-title" data-ae-dialog-title></h3>
            <button type="button" class="flt-icon-close" data-ae-close aria-label="{{ __('frontend_list_template.close') }}">×</button>
        </header>
        <div class="flt-dialog-content ae-dialog-status" data-ae-dialog-status aria-live="polite" hidden>
            <span class="flt-spinner" data-ae-dialog-spinner aria-hidden="true" hidden></span>
            <span data-ae-dialog-message></span>
            @if ($manage || $canViewOrders)<button type="button" class="flt-btn" data-ae-retry hidden>{{ __('aliexpress.messages.form_retry') }}</button>@endif
        </div>
        <div data-ae-dialog-content></div>
    </dialog>
</section>
@endsection

@push('scripts')
    <script src="{{ request()->getSchemeAndHttpHost() }}/assets/erp/shopify-orders-filters.js?v=20261123-19"></script>
    <script src="{{ request()->getSchemeAndHttpHost() }}/js/aliexpress-selection.js?v=20"></script>
@endpush
