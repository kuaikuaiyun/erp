@extends('portal.layout')

@section('page_title', $pageTitle)

@php
    $origin = rtrim(request()->getSchemeAndHttpHost(), '/');
    $t = static fn ($key, $replace = []) => __(\Illuminate\Support\Facades\Lang::has($pageLanguage.'.'.$key)
        ? $pageLanguage.'.'.$key : 'credit_card_analysis.'.$key, $replace);
    $text = static fn ($value) => filled($value) ? (string) $value : __('credit_card_analysis.unknown');
    $date = static fn ($value) => $value ? $value->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i:s') : __('credit_card_analysis.unknown');
    $flag = static fn ($value) => __($value === null ? 'credit_card_analysis.unhandled' : ($value ? 'credit_card_analysis.yes' : 'credit_card_analysis.no'));
    $money = static fn ($value) => $value === null ? __('credit_card_analysis.unknown') : number_format((float) $value, 2).' USD';
    $choices = ['yes'=>$t('yes'), 'no'=>$t('no')];
    $selects = [
        'store_id'=>$stores->mapWithKeys(fn ($store) => [$store->id=>($store->shop_name ?: '#'.$store->id).($store->store_prefix ? ' / '.$store->store_prefix : '')])->all(),
        'category'=>$categories, 'reason'=>array_combine($reasons, $reasons), 'matched'=>['yes'=>$t('matched'),'no'=>$t('unmatched')],
        'subscription_type'=>$subscriptionTypes->mapWithKeys(fn ($value) => [$value=>$value])->all(),
        'post_upsell'=>$choices, 'repurchase'=>$choices, 'subscription_cancelled'=>$choices, 'add_on_cancelled'=>$choices,
        'handled'=>['yes'=>$t('handled'),'no'=>$t('unhandled')], 'shipped'=>$choices,
        'logistics_status'=>\App\Models\LogisticsOrder::logisticsStatusOptions(),
        'manual_delivery'=>array_map(
            fn ($label) => __('logistics.manual_delivery.'.$label),
            \App\Models\LogisticsOrder::MANUAL_DELIVERY_FILTERS,
        ),
    ];
    $filterKeys = ['store_id','keyword','collection_account','category','reason','matched','customer_email','refund_amount','order_amount',
        'subscription_type','post_upsell','repurchase','subscription_cancelled','add_on_cancelled','handled',
        'shipped','logistics_status','manual_delivery','tracking_number','tongtu_order_number','item_keyword','note'];
    $hasFilters = collect($filters)->except('per_page')->contains(fn ($value) => $value !== '' && $value !== []);
    $columns = ['basic','order','amount','subscription','refund','logistics','product','handling','actions'];
@endphp

@push('styles')
<link rel="stylesheet" href="{{ $origin }}/css/frontend-list-template.css?v=20261123-19">
<link rel="stylesheet" href="{{ $origin }}/assets/erp/logistics.css?v=20261109-1">
<link rel="stylesheet" href="{{ $origin }}/assets/erp/credit-card-analysis.css?v=20261209-1">
<link rel="stylesheet" href="{{ $origin }}/assets/erp/logistics-horizontal-slider.css?v=1">
@endpush

@section('content')
<section class="content-header"><h1>{{ $pageTitle }} <small>{{ $pageSubtitle }}</small></h1></section>
<section class="content credit-card-analysis-page" data-selected-template="{{ $t('selected_count',['count'=>':count']) }}" data-copied="{{ $t('copied') }}" data-copy-failed="{{ $t('copy_failed') }}" data-invalid-range="{{ $t('invalid_range') }}" data-select-required="{{ $t('validation.select_required') }}" data-handle-id="{{ old('handling_id') }}" data-export-error="{{ $errors->has('scope') || $errors->has('selected_ids') || $errors->has('selected_ids.*') ? '1' : '0' }}">
    @if(session('success'))<div class="alert alert-success"><i class="fa fa-check-circle"></i> {{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="flt ca-list-ui">
<div class="flt-card flt-filter-card logistics-filter-box">
        <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-filter"></i> {{ $t('filters') }}</h3></div>
        <div class="box-body">
            <form method="get" action="{{ route($routePrefix . '.index') }}" data-logistics-filters data-search-options="{{ __('frontend_list_template.search_options') }}" data-no-options="{{ __('frontend_list_template.no_options') }}" data-clear-choice="{{ __('frontend_list_template.clear_choice') }}" data-selected-options="{{ __('frontend_list_template.selected_options', ['names' => '__names__', 'count' => '__count__']) }}" data-loading="region" data-loading-target="#ca-records" class="logistics-filter-form ca-filter-form">
                <input type="hidden" name="per_page" value="{{ $filters['per_page'] }}">
                <div class="ca-filter-sections">
                    <div class="ca-filter-section"><div class="logistics-filter-grid flt-filter-grid">
                    @foreach($filterKeys as $key)
                        <div class="logistics-filter-field {{ in_array($key,['refund_amount','order_amount'],true) ? 'ca-amount-range' : '' }}">
                            <label for="ca-filter-{{ $key }}">{{ $key === 'manual_delivery' ? __('logistics.manual_delivery.label') : ($key === 'keyword' && $showGatewayOrderId ? $t('fields.keyword_apple_pay') : $t('fields.'.$key)) }}</label>
                            @if(isset($selects[$key]))
                                <select id="ca-filter-{{ $key }}" class="form-control" name="{{ $key }}{{ $key === 'subscription_type' ? '[]' : '' }}" @if($key === 'subscription_type') multiple @endif @if(in_array($key, ['store_id', 'collection_account', 'reason', 'subscription_type'], true)) data-filter-searchable @endif><option value="" @disabled($key === 'subscription_type')>{{ $t('all') }}</option>@foreach($selects[$key] as $value=>$label)<option value="{{ $value }}" @selected($key === 'subscription_type' ? in_array((string) $value, $filters[$key], true) : (string) $filters[$key] === (string) $value)>{{ $label }}</option>@endforeach</select>
                            @elseif(in_array($key,['refund_amount','order_amount'],true))
                                <div data-ca-range><input id="ca-filter-{{ $key }}" class="form-control" type="number" min="0" step="0.01" max="99999999999999" name="{{ $key }}_min" value="{{ $filters[$key.'_min'] }}" placeholder="{{ $t('minimum') }}" aria-label="{{ $t('fields.'.$key).' '.$t('minimum') }}"><span>{{ $t('to') }}</span><input class="form-control" type="number" min="0" step="0.01" max="99999999999999" name="{{ $key }}_max" value="{{ $filters[$key.'_max'] }}" placeholder="{{ $t('maximum') }}" aria-label="{{ $t('fields.'.$key).' '.$t('maximum') }}"></div>
                            @elseif($key === 'keyword')
                                <div class="ca-clearable"><input id="ca-filter-keyword" class="form-control" name="keyword" maxlength="1000" value="{{ $filters['keyword'] }}" placeholder="{{ $showGatewayOrderId ? $t('placeholders.keyword_apple_pay') : $t('placeholders.keyword') }}"><button class="ca-clear-input" type="button" aria-label="{{ $t('clear') }}" title="{{ $t('clear') }}"><i class="fa fa-times"></i></button></div>
                            @else
                                <input id="ca-filter-{{ $key }}" class="form-control" name="{{ $key }}" maxlength="1000" value="{{ $filters[$key] }}" placeholder="{{ $t('placeholders.'.(in_array($key,['note','item_keyword'],true) ? $key : 'text')) }}">
                            @endif
                        </div>
                    @endforeach
                    </div></div>
                    <div class="ca-filter-date-row">
                        @foreach(['date'=>'date','handled'=>'handled_date','order'=>'order_date'] as $prefix=>$label)
                        <div class="logistics-filter-field logistics-date-range"><label for="ca-filter-{{ $prefix }}-from">{{ $t('fields.'.$label) }}</label><div data-ca-range><input id="ca-filter-{{ $prefix }}-from" type="date" class="form-control" name="{{ $prefix }}_from" value="{{ $filters[$prefix.'_from'] }}" aria-label="{{ $t('fields.'.$label).' '.$t('minimum') }}"><span>{{ $t('to') }}</span><input type="date" class="form-control" name="{{ $prefix }}_to" value="{{ $filters[$prefix.'_to'] }}" aria-label="{{ $t('fields.'.$label).' '.$t('maximum') }}"></div></div>
                        @endforeach
                    </div>
                </div>
                <div class="ca-timezone text-muted">{{ $t('timezone') }}</div>
                <div class="flt-filter-actions"><button class="flt-btn flt-primary" type="submit"><i class="fa fa-search"></i> {{ $t('query') }}</button>@if($hasFilters)<a class="flt-btn" href="{{ route($routePrefix . '.index',['per_page'=>$filters['per_page']]) }}">{{ $t('reset') }}</a>@endif</div>
            </form>
        </div>
    </div>

    <div class="flt-card flt-records" id="ca-records">
        <div class="flt-toolbar">
            <div class="flt-selection">{{ __('frontend_list_template.records', ['count' => $records->total()]) }}</div>
            <div class="flt-toolbar-actions"><button class="flt-btn flt-primary" type="button" data-toggle="modal" data-target="#ca-export-modal"><i class="fa fa-download" aria-hidden="true"></i> {{ __('logistics.common.export') }}</button></div>
        </div>
        <div id="credit-card-analysis-table-scroll" class="box-body table-responsive no-padding flt-table-scroll credit-card-analysis-scroll" data-logistics-list-scrollbars tabindex="0">
            <table class="table table-hover logistics-table credit-card-analysis-table">
                <thead><tr><th class="ca-dispute-select-cell"><input id="ca-check-all" type="checkbox" aria-label="{{ $t('select_all') }}"></th>@foreach($columns as $column)<th>{{ $t('columns.'.$column) }}</th>@endforeach</tr></thead>
                <tbody>@forelse($records as $record)
                    @php
                        $order = $record->order;
                        $reference = $record->refund_reference ?: '#'.$record->id;
                        $latestNote = $analysis->latestNote($record);
                        $items = $order?->items ?? collect();
                        $shipped = $order ? in_array($order->logistics_status,[\App\Models\LogisticsOrder::LOGISTICS_IN_TRANSIT,\App\Models\LogisticsOrder::LOGISTICS_DELIVERED],true) : null;
                        $category = $analysis->category($record->refund_reason);
                    @endphp
                    <tr data-logistics-handling-row="{{ $record->id }}" class="{{ $record->first_handled_at ? 'ca-record-handled' : '' }}">
                        <td class="ca-dispute-select-cell"><input class="ca-record-check" type="checkbox" value="{{ $record->id }}" aria-label="{{ $t('select_record',['reference'=>$reference]) }}"></td>
                        <td><dl class="ca-block">
                            <dt>{{ $t('fields.store_id') }}：</dt><dd>{{ $text($order?->store_name) }}</dd>
                            <dt>{{ $t('fields.collection_account') }}：</dt><dd>{{ $text($order?->collectionAccountAlias()) }}</dd>
                            @php
                                $references = ['refund_reference' => $record->refund_reference];
                                $references += $showGatewayOrderId
                                    ? ['payment_gateway_order_id' => $analysis->gatewayOrderId($record)]
                                    : ['bill_number' => $record->bill_number];
                            @endphp
                            @foreach($references as $key => $value)
                                <dt>{{ $t('fields.'.$key) }}：</dt>
                                <dd><span class="ca-copyable-value">
                                    <span class="ca-mono">{{ $text($value) }}</span>
                                    @if(filled($value))
                                        <button class="ca-copy-button" type="button" data-copy-value="{{ $value }}" title="{{ $t('copy') }}" aria-label="{{ $t('copy').' '.$t('fields.'.$key) }}"><i class="fa fa-copy"></i></button>
                                    @endif
                                </span></dd>
                            @endforeach
                        </dl></td>
                        <td><dl class="ca-block">
                            <dt>{{ $t('fields.customer_email') }}：</dt>
                            <dd><span class="ca-copyable-value">
                                <span>{{ $text($order?->buyer_email) }}</span>
                                @if(filled($order?->buyer_email))
                                    <button class="ca-copy-button" type="button" data-copy-value="{{ trim($order->buyer_email) }}" title="{{ __('logistics.common.copy_customer_email') }}" aria-label="{{ __('logistics.common.copy_customer_email') }}"><i class="fa fa-copy" aria-hidden="true"></i></button>
                                @endif
                            </span></dd>
                            <dt>{{ $t('fields.shopify_order_number') }}：</dt><dd>{{ $text($order?->shopify_order_number) }}</dd>
                            <dt>{{ $t('fields.date') }}：</dt><dd>{{ $date($record->occurred_at) }}</dd>
                            <dt>{{ $t('fields.order_date') }}：</dt><dd>{{ $date($order?->order_created_at) }}</dd>
                            <dt>{{ $t('fields.matched') }}：</dt><dd>{{ $order ? $t('matched') : $t('unmatched') }}</dd>
                        </dl></td>
                        <td><dl class="ca-block">
                            <dt>{{ $t('fields.refund_amount') }}：</dt><dd>{{ $money($record->refund_amount_usd) }}</dd>
                            <dt>{{ $t('fields.order_amount') }}：</dt><dd>{{ $money($order?->paid_amount_usd) }}</dd>
                        </dl></td>
                        <td><dl class="ca-block">
                            <dt>{{ $t('fields.subscription_type') }}：</dt><dd>{{ $text($order?->subscription_type) }}</dd>
                            <dt>{{ $t('fields.post_upsell') }}：</dt><dd>{{ $order ? $flag($order->is_add_on === '已加购') : $t('unmatched') }}</dd>
                            <dt>{{ $t('fields.repurchase') }}：</dt><dd>{{ $order ? $flag(filled($order->subscription_origin_order_id)) : $t('unmatched') }}</dd>
                            <dt>{{ $t('fields.subscription_cancelled') }}：</dt><dd class="ca-manual">{{ $flag($record->subscription_cancelled) }}</dd>
                            <dt>{{ $t('fields.add_on_cancelled') }}：</dt><dd class="ca-manual">{{ $flag($record->add_on_cancelled) }}</dd>
                        </dl></td>
                        <td><dl class="ca-block">
                            <dt>{{ $t('fields.category') }}：</dt><dd><span class="ca-category ca-category-{{ $category }}">{{ $categories[$category] }}</span></dd>
                            <dt>{{ $t('fields.reason') }}：</dt><dd>{{ $text($record->refund_reason) }}</dd>
                            <dt>{{ $t('fields.imported_at') }}：</dt><dd>{{ $date($record->last_imported_at) }}</dd>
                            <dt>{{ $t('fields.imported_by') }}：</dt><dd>{{ $text($record->imported_by_name) }}</dd>
                        </dl></td>
                        <td><dl class="ca-block">
                            <dt>{{ $t('current_logistics') }}：</dt>
                            <dd>
                                {{ $text($order?->logistics_status) }}
                                @include('portals.logistics.orders.partials.manual-delivery-label', ['order' => $order])
                            </dd>
                            <dt>{{ $t('fields.shipped') }}：</dt><dd>{{ $order ? $flag($shipped) : $t('unmatched') }}</dd>
                            <dt>{{ $t('fields.tracking_number') }}：</dt><dd><span class="ca-mono">{{ $text($order?->tracking_number) }}</span></dd>
                        </dl></td>
                        <td><dl class="ca-block ca-product-block">
                            <dt>{{ $t('fields.tongtu_order_number') }}：</dt><dd>{{ $text($order?->tongtu_order_number) }}</dd>
                            <dt>{{ $t('fields.sku') }}：</dt><dd>{{ $text($items->pluck('tongtu_sku')->filter()->unique()->implode(' | ')) }}</dd>
                            <dt>{{ $t('fields.product_name') }}：</dt><dd>{{ $text($items->map(fn ($item) => $item->tongtu_product_name ?: $item->product_title)->filter()->unique()->implode(' | ')) }}</dd>
                        </dl></td>
                        <td><dl class="ca-block">
                            <dt>{{ $t('fields.handled') }}：</dt><dd>{{ $record->first_handled_at ? $t('handled') : $t('unhandled') }}</dd>
                            <dt>{{ $t('fields.first_handled_at') }}：</dt><dd>{{ $date($record->first_handled_at) }}</dd>
                            <dt>{{ $t('fields.first_handled_by') }}：</dt><dd>{{ $text($record->first_handled_by_name) }}</dd>
                            <dt class="ca-note-field">{{ $t('fields.latest_note') }}：</dt>
                            <dd class="ca-note-field">
                                <div class="ca-latest-note">{{ $text($latestNote) }}</div>
                                @if($record->operations->isNotEmpty())
                                    <button class="ca-operation-history-link" type="button" data-toggle="modal" data-target="#ca-history-{{ $record->id }}">{{ $t('history') }} ({{ $record->operations->count() }})</button>
                                @endif
                            </dd>
                        </dl></td>
                        <td>
                            <button class="btn btn-primary btn-sm" type="button" data-toggle="modal" data-target="#ca-handle-{{ $record->id }}" data-logistics-handling-open><i class="fa fa-pencil"></i> {{ $t('handle') }}</button>
                            @if($showGatewayOrderId)
                                <form method="post" action="{{ route($routePrefix.'.delete', $record) }}" class="ca-delete-form" style="display:inline-block;margin-left:4px">@csrf @method('DELETE')<button class="btn btn-danger btn-sm" type="submit" onclick="return confirm(@js($t('delete_confirm')))"><i class="fa fa-trash"></i> {{ $t('delete') }}</button></form>
                            @endif
                        </td>
                    </tr>
                @empty<tr><td colspan="10" class="text-center ca-empty">{{ $t('empty') }}</td></tr>@endforelse</tbody>
            </table>
        </div>
        @if($records->isNotEmpty())
            <input class="logistics-horizontal-slider" type="range" min="0" max="0" value="0" aria-controls="credit-card-analysis-table-scroll" aria-label="{{ $t('horizontal_scroll') }}" hidden>
        @endif
            <div class="flt-pagination ca-pagination">
                <span class="ca-pagination-summary">{{ __('logistics.orders.list.page_summary', ['first' => $records->firstItem() ?? 0, 'last' => $records->lastItem() ?? 0, 'total' => $records->total()]) }}</span>
                <div class="ca-pagination-actions">
                    <form method="get" action="{{ route($routePrefix . '.index') }}" data-loading="region" data-loading-target="#ca-records">
                        @foreach ($filters as $filterName => $filterValue)
                            @if ($filterName !== 'per_page')
                                @foreach ((array) $filterValue as $value)
                                    <input type="hidden" name="{{ $filterName }}{{ is_array($filterValue) ? '[]' : '' }}" value="{{ $value }}">
                                @endforeach
                            @endif
                        @endforeach
                        <label>{{ __('logistics.orders.list.per_page') }}
                            <select name="per_page" onchange="this.form.submit()">
                                @foreach ([20, 50, 100] as $option)
                                    <option value="{{ $option }}" @selected($filters['per_page'] === $option)>{{ $option }}</option>
                                @endforeach
                            </select>
                        </label>
                    </form>
                    <nav class="ca-page-links" aria-label="{{ __('logistics.orders.list.pagination') }}">
                        @if ($records->previousPageUrl())
                            <a class="flt-btn" href="{{ $records->previousPageUrl() }}" data-loading="region" data-loading-target="#ca-records">{{ __('logistics.orders.list.previous') }}</a>
                        @else
                            <button class="flt-btn" type="button" disabled>{{ __('logistics.orders.list.previous') }}</button>
                        @endif
                        <span>{{ $records->currentPage() }} / {{ $records->lastPage() }}</span>
                        @if ($records->nextPageUrl())
                            <a class="flt-btn" href="{{ $records->nextPageUrl() }}" data-loading="region" data-loading-target="#ca-records">{{ __('logistics.orders.list.next') }}</a>
                        @else
                            <button class="flt-btn" type="button" disabled>{{ __('logistics.orders.list.next') }}</button>
                        @endif
                    </nav>
                    <form method="get" action="{{ route($routePrefix . '.index') }}" data-loading="region" data-loading-target="#ca-records">
                        @foreach ($filters as $filterName => $filterValue)
                            @foreach ((array) $filterValue as $value)
                                <input type="hidden" name="{{ $filterName }}{{ is_array($filterValue) ? '[]' : '' }}" value="{{ $value }}">
                            @endforeach
                        @endforeach
                        <label><span class="flt-sr-only">{{ __('logistics.orders.list.page') }}</span><input type="number" name="page" min="1" max="{{ $records->lastPage() }}" required placeholder="{{ __('logistics.orders.list.page') }}"></label>
                        <button type="submit" class="flt-btn flt-primary">{{ __('logistics.orders.list.jump') }}</button>
                    </form>
                </div>
            </div>
    </div>
    </div>

    <div class="modal fade" id="ca-export-modal" tabindex="-1" role="dialog" aria-labelledby="ca-export-title">
        <div class="modal-dialog" role="document"><form id="ca-export-form" class="modal-content" method="post" action="{{ route($routePrefix . '.export') }}" data-loading="download">@csrf
            @foreach ($filters as $key => $filterValue)
                @foreach ((array) $filterValue as $value)
                    <input type="hidden" name="{{ $key }}{{ is_array($filterValue) ? '[]' : '' }}" value="{{ $value }}">
                @endforeach
            @endforeach
            <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="{{ $t('close') }}"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="ca-export-title"><i class="fa fa-download"></i> {{ $t('export_title') }}</h4></div>
            <div class="modal-body"><p class="text-muted">{{ $t('export_notice') }}</p><h5 class="logistics-modal-section-title">{{ $t('export_scope') }}</h5>
                <label class="logistics-export-scope"><input type="radio" name="scope" value="selected"> <strong>{{ $t('export_selected') }}</strong><small id="ca-selected-count">{{ $t('selected_count',['count'=>0]) }}</small></label>
                <label class="logistics-export-scope"><input type="radio" name="scope" value="filtered" checked> <strong>{{ $t('export_filtered') }}</strong><small>{{ $t('record_count',['count'=>$records->total()]) }}</small></label>
                <div id="ca-selected-inputs"></div><p id="ca-export-error" class="text-danger" role="alert"></p>
            </div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">{{ $t('cancel') }}</button><button type="submit" class="btn btn-primary"><i class="fa fa-download"></i> {{ $t('confirm_export') }}</button></div>
        </form></div>
    </div>

    @foreach($records as $record)
        @php $reference = $record->refund_reference ?: '#'.$record->id; $oldHandle = (string)old('handling_id') === (string)$record->id; @endphp
        <div class="modal fade" id="ca-handle-{{ $record->id }}" tabindex="-1" role="dialog" aria-labelledby="ca-handle-title-{{ $record->id }}"><div class="modal-dialog" role="document"><form class="modal-content ca-handle-form" method="post" action="{{ route($routePrefix . '.handle',$record) }}" data-logistics-handling-form="{{ $record->id }}">@csrf
            <input type="hidden" name="return_to" value="{{ request()->fullUrl() }}"><input type="hidden" name="handling_id" value="{{ $record->id }}">
            <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="{{ $t('close') }}"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="ca-handle-title-{{ $record->id }}">{{ $t('handle_title',['reference'=>$reference]) }}</h4></div>
            <div class="modal-body"><p class="text-muted">{{ $t('handling_hint') }}</p>
                @foreach(['subscription_cancelled','add_on_cancelled'] as $key)
                @php $value = $oldHandle ? old($key) : ($record->$key === null ? '' : ($record->$key ? 'yes' : 'no')); @endphp
                <div class="form-group"><label for="ca-{{ $record->id }}-{{ $key }}">{{ $t('fields.'.$key) }}</label><select id="ca-{{ $record->id }}-{{ $key }}" class="form-control" name="{{ $key }}"><option value="">{{ $t('unchanged') }}</option>@foreach($choices as $choice=>$label)<option value="{{ $choice }}" @selected($value === $choice)>{{ $label }}</option>@endforeach</select></div>
                @endforeach
                @php $handlingStatus = $oldHandle ? old('handling_status', 'unchanged') : 'unchanged'; @endphp
                <div class="form-group"><label for="ca-handling-status-{{ $record->id }}">{{ $t('fields.handling_status') }}</label><select id="ca-handling-status-{{ $record->id }}" class="form-control" name="handling_status"><option value="unchanged" @selected($handlingStatus === 'unchanged')>{{ $t('unchanged') }}</option><option value="handled" @selected($handlingStatus === 'handled')>{{ $t('handled_mark') }}</option><option value="unhandled" @selected($handlingStatus === 'unhandled')>{{ $t('unhandled_mark') }}</option></select></div>
                <div class="form-group"><label for="ca-note-{{ $record->id }}">{{ $t('fields.note') }}</label><textarea id="ca-note-{{ $record->id }}" class="form-control" name="note" maxlength="1000" rows="4" placeholder="{{ $t('note_hint') }}">{{ $oldHandle ? old('note') : $analysis->latestNote($record) }}</textarea></div>
            </div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">{{ $t('cancel') }}</button><button type="submit" class="btn btn-primary">{{ $t('save') }}</button></div>
        </form></div></div>
        <div class="modal fade" id="ca-history-{{ $record->id }}" tabindex="-1" role="dialog" aria-labelledby="ca-history-title-{{ $record->id }}"><div class="modal-dialog modal-lg" role="document"><div class="modal-content">
            <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="{{ $t('close') }}"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="ca-history-title-{{ $record->id }}">{{ $t('history_title',['reference'=>$reference]) }}</h4></div>
            <div class="modal-body ca-history-modal-body"><div class="table-responsive"><table class="table table-bordered ca-history-table"><thead><tr>@foreach(['operation_time','operator','handling_status','subscription_cancelled','add_on_cancelled','note'] as $key)<th>{{ $t('fields.'.$key) }}</th>@endforeach</tr></thead><tbody>
                @forelse($record->operations as $operation)<tr><td>{{ $date($operation->created_at) }}</td><td>{{ $text($operation->operator_name) }}</td><td>{{ match($operation->payload['handling_status'] ?? 'unchanged') { 'handled' => $t('handled_mark'), 'unhandled' => $t('unhandled_mark'), default => $t('unchanged') } }}</td>@foreach(['subscription_cancelled','add_on_cancelled'] as $key)<td>{{ ($operation->payload[$key] ?? '') === 'yes' ? $t('yes') : ((($operation->payload[$key] ?? '') === 'no') ? $t('no') : $t('not_modified')) }}</td>@endforeach<td class="ca-history-note">{{ $text($operation->payload['note'] ?? null) }}</td></tr>@empty<tr><td colspan="6">{{ $t('no_history') }}</td></tr>@endforelse
            </tbody></table></div></div><div class="modal-footer"><button class="btn btn-default" type="button" data-dismiss="modal">{{ $t('close') }}</button></div>
        </div></div></div>
    @endforeach
</section>
@endsection

@push('scripts')
    <script src="{{ $origin }}/assets/erp/logistics-list-scrollbars.js?v=5" defer></script>
    <script src="{{ $origin }}/assets/erp/logistics-horizontal-slider.js?v=1" defer></script>
<script src="{{ $origin }}/assets/erp/shopify-orders-filters.js?v=7" defer></script>
<script src="{{ $origin }}/assets/erp/credit-card-analysis.js?v=20261123-1"></script>
@endpush

@include('portals.partials.report-responsive')
