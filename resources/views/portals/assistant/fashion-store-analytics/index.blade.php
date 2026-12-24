@extends('portal.layout')
@section('page_title', __('assistant.fashion_store_analytics.title', ['project' => $reportProjectLabel]))
@php
    $useListTemplate = $portal->code === \App\Portals\Assistant\AssistantPortalAuthorizationService::PORTAL_CODE;
@endphp
@push('styles')
<style>
.fashion-version{display:flex;flex-wrap:wrap;align-items:center;gap:8px 14px;margin:0 0 14px;color:#526b80;font-size:13px}
.fashion-version-switch{display:inline-flex;align-items:center;background:#fff;border:1px solid #c8d9e6;border-radius:7px;padding:3px;gap:3px}
.fashion-version-switch a{border-radius:5px;padding:6px 15px;color:#345f7d;line-height:20px;font-weight:600}
.fashion-version-switch a:hover,.fashion-version-switch a:focus-visible{background:#ecf5fc;color:#176998}
.fashion-version-switch a[aria-current=page]{color:white;background:#187cad}
.fashion-version-notice{padding:10px 14px;background:#fff8e5;color:#835200;border-left:3px solid #e1a43b;border-radius:4px;margin:0 0 14px;font-size:13px}
.fashion-analytics-template .fashion-list .fashion-table.fashion-preview{min-width:1510px}
.fashion-analytics-template .fashion-preview :is(th,td):last-child{right:auto;box-shadow:none}
@container fashion-analytics (min-width:900px){.fashion-analytics-template .fashion-filter-grid.fashion-history-filters{grid-template-columns:repeat(6,minmax(0,1fr))}}
.fashion-filter-grid:before,.fashion-filter-grid:after{display:none!important;content:none!important}
.fashion-analytics-summary{display:grid;grid-template-columns:repeat(5,minmax(150px,1fr));gap:12px;margin-bottom:14px}.fashion-kpi{padding:15px 17px;border-top:2px solid #3c9bd1;border-radius:7px;background:#fff;box-shadow:0 2px 8px rgba(30,70,96,.1)}.fashion-kpi span{display:block;color:#7890a1;font-size:12px}.fashion-kpi strong{display:block;margin-top:7px;color:#173f59;font-size:21px}.fashion-filter,.fashion-list{border:0;border-radius:9px;box-shadow:0 3px 12px rgba(30,70,96,.09);overflow:hidden}.fashion-filter .box-header{padding:12px 16px}.fashion-filter-body{padding:15px 16px 16px!important}.fashion-filter-grid{display:grid;grid-template-columns:repeat(6,minmax(145px,1fr));gap:13px 12px}.fashion-filter-grid .form-group{margin:0}.fashion-filter-grid label{display:block;margin-bottom:5px;color:#425e72;font-size:12px}.fashion-filter-grid .form-control{height:34px;border-color:#d4e0e8;border-radius:4px}.fashion-filter-period{display:grid;grid-column:1/-1;grid-template-columns:minmax(190px,1.2fr) minmax(170px,1fr) minmax(170px,1fr) auto;gap:12px;align-items:end}.fashion-filter-actions{display:flex;align-items:flex-end;gap:8px;padding-bottom:1px;white-space:nowrap}.fashion-filter-actions .btn{height:34px;padding:7px 14px}.fashion-table{min-width:1250px;margin:0}.fashion-table th{background:#eaf4fa;white-space:nowrap}.fashion-table td{vertical-align:middle!important}.platform-label{display:inline-block;padding:4px 9px;border-radius:12px;background:#e5f3fb;color:#287da9}.metric-main{font-weight:700;color:#164e70}.sort-link{color:inherit}.fashion-pagination{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;padding:14px 18px!important;border-top:1px solid #dce7ee;background:linear-gradient(180deg,#fbfdfe,#f4f8fb)}.fashion-page-summary{color:#6b8293;font-size:13px}.fashion-page-summary strong{color:#235b7d}.fashion-page-tools,.fashion-pages{display:flex;align-items:center;gap:6px}.fashion-page-size{display:flex;align-items:center;gap:6px;margin:0 8px 0 0;color:#6b8293;font-size:12px;font-weight:400}.fashion-page-size select{width:68px;height:34px;border:1px solid #d4e1e9;border-radius:6px;background:#fff;padding:4px 7px}.fashion-page{display:inline-flex;align-items:center;justify-content:center;min-width:35px;height:34px;padding:0 10px;border:1px solid #d4e1e9;border-radius:6px;background:#fff;color:#397d9f;font-weight:600;transition:.15s}.fashion-page:hover{border-color:#3994c3;background:#edf7fc;color:#1d719d}.fashion-page.active{border-color:#318ac0;background:#318ac0;color:#fff;box-shadow:0 3px 8px rgba(49,138,192,.24)}.fashion-page.disabled{pointer-events:none;background:#f1f5f7;color:#a7b5be}.fashion-page-gap{padding:0 2px;color:#90a3af}@media(max-width:1400px){.fashion-filter-grid{grid-template-columns:repeat(4,minmax(160px,1fr))}}@media(max-width:1100px){.fashion-analytics-summary{grid-template-columns:repeat(2,1fr)}.fashion-filter-grid{grid-template-columns:repeat(2,1fr)}.fashion-filter-period{grid-template-columns:repeat(3,minmax(150px,1fr))}.fashion-filter-actions{grid-column:1/-1}}@media(max-width:700px){.fashion-filter-grid,.fashion-filter-period{grid-template-columns:1fr}.fashion-pagination{align-items:flex-start;flex-direction:column}.fashion-page-tools{width:100%;justify-content:space-between}}
#assistant-shopify-export-modal .assistant-shopify-export-dialog{margin:10vh auto;width:470px}#assistant-shopify-export-modal .modal-content{border:0;border-radius:8px;box-shadow:0 18px 42px rgba(24,48,75,.28);overflow:hidden}#assistant-shopify-export-modal .modal-header{background:#23354d;border:0;color:#fff;padding:14px 18px}#assistant-shopify-export-modal .modal-title{font-size:16px;font-weight:600}#assistant-shopify-export-modal .modal-title .fa{color:#94d2f3;margin-right:6px}#assistant-shopify-export-modal .close{color:#fff;opacity:.82;text-shadow:none}#assistant-shopify-export-modal .close:hover,#assistant-shopify-export-modal .close:focus{color:#fff;opacity:1}#assistant-shopify-export-modal .modal-body{padding:20px}.assistant-shopify-export-range{align-items:center;background:#f5f9fc;border:1px solid #dce8f1;border-radius:6px;display:flex;gap:11px;margin-bottom:19px;padding:11px 12px}.assistant-shopify-export-range-icon{align-items:center;background:#e5f3fb;border-radius:6px;color:#368abb;display:inline-flex;flex:0 0 32px;height:32px;justify-content:center;width:32px}.assistant-shopify-export-range small,.assistant-shopify-export-range strong,.assistant-shopify-export-range em{display:block}.assistant-shopify-export-range small{color:#71869a;font-size:12px;font-style:normal;margin-bottom:2px}.assistant-shopify-export-range strong{color:#2c4c68;font-size:14px;font-weight:600}.assistant-shopify-export-range strong .fa{color:#7f9bb2;margin:0 5px}.assistant-shopify-export-range em{color:#8497a8;font-size:11px;font-style:normal;margin-top:3px}.assistant-shopify-export-group{margin-bottom:0}.assistant-shopify-export-group label{color:#405a73;font-weight:600;margin-bottom:7px}.assistant-shopify-export-group .form-control{border-color:#b9cbd9;box-shadow:none;color:#344f69;height:40px}.assistant-shopify-export-group .form-control:focus{border-color:#5da8d3;box-shadow:0 0 0 2px rgba(93,168,211,.14)}.assistant-shopify-export-group .help-block{color:#7b8d9d;line-height:1.55;margin:8px 0 0}#assistant-shopify-export-modal .modal-footer{background:#f8fafc;border-top-color:#e7eef3;padding:12px 20px}#assistant-shopify-export-modal .modal-footer .btn{font-weight:600;min-width:82px}@media(max-width:520px){#assistant-shopify-export-modal .assistant-shopify-export-dialog{margin:20px auto;width:calc(100% - 28px)}}
.fashion-table{min-width:1390px}.email-reminder-alert{background:#fff8e5;border:1px solid #f2cf79;border-left:4px solid #e6a51f;border-radius:7px;color:#74520d;margin-bottom:14px;padding:11px 14px}.email-reminder-alert summary{align-items:center;cursor:pointer;display:flex;gap:10px;list-style:none}.email-reminder-alert summary::-webkit-details-marker{display:none}.email-reminder-alert summary strong{font-size:15px}.email-reminder-alert summary .fa-angle-down{margin-left:auto;transition:transform .2s}.email-reminder-alert[open] summary .fa-angle-down{transform:rotate(180deg)}.email-reminder-list{background:#fff;border:1px solid #efdda9;border-radius:6px;margin-top:11px;max-height:360px;overflow:auto}.email-reminder-list table{margin:0}.email-reminder-list th{background:#fffaf0;color:#725514;position:sticky;top:0;z-index:1}.email-reminder-list td,.email-reminder-list th{padding:8px 10px!important;vertical-align:middle!important}.email-reminder-status{display:inline-block;border-radius:12px;font-size:12px;font-weight:600;padding:4px 9px;white-space:nowrap}.email-reminder-status.is-purchased{background:#dff5ea;color:#178455}.email-reminder-status.is-exempt{background:#e8eef5;color:#5a6e82}.email-reminder-status.is-warning{background:#fff0cf;color:#b16b00}.email-reminder-status.is-idle{background:#f1f3f5;color:#87939e}.email-reminder-action{display:inline}
</style>
<link rel="stylesheet" href="{{ asset('css/assistant-store-analytics-template-controls.css') }}?v=20261124-3">
@if ($useListTemplate)
    <link rel="stylesheet" href="{{ asset('css/frontend-list-template.css') }}?v=20261125-1">
    <link rel="stylesheet" href="{{ asset('css/assistant-fashion-store-analytics.css') }}?v=20261204-2">
@endif
@endpush
@section('content')
@php
    $preview = $filters['operations'] ?? false;
    $unsetValue = \App\Portals\Assistant\AssistantFashionOperationAnalyticsService::UNSET;
    $regionLabels = \App\Models\AssistantDomainStore::regionLabels();
    $modeParams = ['project_code' => $reportProject['code']] + ($preview ? ['statistics' => 'operations'] : []);
    $sortUrl = function ($field) use ($filters, $modeParams) {
        $direction = $filters['sort'] === $field && $filters['direction'] === 'desc' ? 'asc' : 'desc';
        return route('assistant.fashion-store-analytics.index', $modeParams + ['sort' => $field, 'direction' => $direction] + request()->except(['page', 'statistics']));
    };
@endphp
<section class="content-header"><h1>{{ __('assistant.fashion_store_analytics.title', ['project' => $reportProjectLabel]) }} <small>{{ __('assistant.fashion_store_analytics.'.($preview ? 'preview_description' : 'description')) }}</small></h1></section>
<section class="content assistant-fashion-store-analytics-page {{ $useListTemplate ? 'fashion-analytics-template' : '' }}">
@if ($canSwitchStatistics)
    @php
        $shared = \Illuminate\Support\Arr::except($filters, ['operations', 'region', 'platform']);
        $shared['project_code'] = $reportProject['code'];
        $original = $shared;
        $original['team'] = array_values(array_diff($shared['team'], [$unsetValue]));
    @endphp
    <div class="fashion-version">
        <nav class="fashion-version-switch" aria-label="{{ __('assistant.fashion_store_analytics.switch_statistics') }}">
            <a href="{{ route('assistant.fashion-store-analytics.index', $original) }}" @if (!$preview) aria-current="page" @endif>{{ __('assistant.fashion_store_analytics.old_statistics') }}</a>
            <a href="{{ route('assistant.fashion-store-analytics.index', ['statistics' => 'operations', 'region' => $filters['region']] + $shared) }}" @if ($preview) aria-current="page" @endif>{{ __('assistant.fashion_store_analytics.new_statistics') }}</a>
        </nav>
        <span>{{ __('assistant.fashion_store_analytics.'.($preview ? 'preview_hint' : 'legacy_hint')) }}</span>
    </div>
    @if ($preview && $unmatchedPayments)
        <div class="fashion-version-notice" role="status">{{ __('assistant.fashion_store_analytics.unmatched_payments', ['count' => number_format($unmatchedPayments)]) }}</div>
    @endif
@endif
@if (!$useListTemplate && session('success'))
    <div class="alert alert-success"><i class="fa fa-check-circle"></i> {{ session('success') }}</div>
@endif
@if ($useListTemplate)
    <section class="fashion-analytics-overview" aria-label="{{ __('assistant.fashion_store_analytics.overview') }}">
        <div class="flt-stat-grid">
            @foreach ([
                ['stores_count', 'fa-shopping-bag', 'blue'],
                ['active_stores_count', 'fa-check-circle', 'green'],
                ['orders_count', 'fa-list-alt', 'blue'],
                ['total_sales', 'fa-usd', 'cyan'],
                ['average_order_value', 'fa-shopping-cart', 'gray'],
            ] as [$metric, $icon, $tone])
                <article class="flt-stat" data-stat-tone="{{ $tone }}">
                    <span class="flt-stat-icon"><i class="fa {{ $icon }}" aria-hidden="true"></i></span>
                    <div>
                        <h3>{{ __('assistant.fashion_store_analytics.metrics.'.$metric) }}</h3>
                        <strong>{{ in_array($metric, ['total_sales', 'average_order_value'], true) ? 'US$'.number_format($summary[$metric], 2) : number_format($summary[$metric]) }}</strong>
                    </div>
                </article>
            @endforeach
        </div>
    </section>
@else
<div class="fashion-analytics-summary">
<div class="fashion-kpi"><span>{{ __('assistant.fashion_store_analytics.metrics.stores_count') }}</span><strong>{{ number_format($summary['stores_count']) }}</strong></div>
<div class="fashion-kpi"><span>{{ __('assistant.fashion_store_analytics.metrics.active_stores_count') }}</span><strong>{{ number_format($summary['active_stores_count']) }}</strong></div>
<div class="fashion-kpi"><span>{{ __('assistant.fashion_store_analytics.metrics.orders_count') }}</span><strong>{{ number_format($summary['orders_count']) }}</strong></div>
<div class="fashion-kpi"><span>{{ __('assistant.fashion_store_analytics.metrics.total_sales') }}</span><strong>US${{ number_format($summary['total_sales'],2) }}</strong></div>
<div class="fashion-kpi"><span>{{ __('assistant.fashion_store_analytics.metrics.average_order_value') }}</span><strong>US${{ number_format($summary['average_order_value'],2) }}</strong></div>
</div>
@endif
<div class="box fashion-filter {{ $useListTemplate ? 'flt flt-card' : '' }}"><div class="box-header with-border"><h3 class="box-title"><i class="fa fa-filter"></i> {{ __('assistant.fashion_store_analytics.filters') }}</h3></div><form method="get" action="{{ route('assistant.fashion-store-analytics.index') }}"><input type="hidden" name="project_code" value="{{ $reportProject['code'] }}"><div class="box-body fashion-filter-body fashion-filter-grid {{ $preview ? 'fashion-history-filters' : '' }} {{ $useListTemplate ? 'flt-filter-grid' : 'is-five-column-layout' }}">
<div class="form-group"><label for="fashion-analytics-shop-name">{{ __('assistant.fashion_store_analytics.shop_name') }}</label><input class="form-control" id="fashion-analytics-shop-name" name="shop_name" value="{{ $filters['shop_name'] }}" placeholder="{{ __('assistant.fashion_store_analytics.shop_name_placeholder') }}"></div>
<div class="form-group"><label for="fashion-analytics-domain">{{ __('assistant.fashion_store_analytics.domain') }}</label><input class="form-control" id="fashion-analytics-domain" name="domain" value="{{ $filters['domain'] }}" placeholder="{{ __('assistant.fashion_store_analytics.domain_placeholder') }}"></div>
<div class="form-group"><label for="fashion-analytics-team">{{ __('assistant.fashion_store_analytics.team') }}</label><select class="form-control" id="fashion-analytics-team" name="team[]" multiple data-filter-multiselect data-no-results="{{ __('frontend_list_template.no_options') }}" data-placeholder="{{ __('assistant.fashion_store_analytics.all_teams') }}" data-search-placeholder="{{ __('assistant.fashion_store_analytics.search_team') }}" data-select-all-text="{{ __('frontend_list_template.select_all_options') }}" data-clear-text="{{ __('frontend_list_template.clear_choice') }}">
    @if ($preview)
        <option value="{{ $unsetValue }}" @selected(in_array($unsetValue, $filters['team'], true))>{{ __('assistant.fashion_store_analytics.unset') }}</option>
    @endif
    @foreach($teamOptions as $team)<option value="{{ $team }}" @selected(in_array($team,$filters['team'],true))>{{ $team }}</option>@endforeach</select></div>
<div class="form-group"><label for="fashion-analytics-owner-assignment">{{ __('assistant.fashion_store_analytics.owner_assignment') }}</label><select class="form-control" id="fashion-analytics-owner-assignment" name="owner_assignment" data-filter-multiselect data-no-results="{{ __('frontend_list_template.no_options') }}" data-placeholder="{{ __('assistant.fashion_store_analytics.all_statuses') }}" data-search-placeholder="{{ __('assistant.fashion_store_analytics.search_assignment') }}"><option value="">{{ __('assistant.fashion_store_analytics.all_statuses') }}</option><option value="assigned" @selected($filters['owner_assignment']==='assigned')>{{ __('assistant.fashion_store_analytics.assigned') }}</option><option value="unassigned" @selected($filters['owner_assignment']==='unassigned')>{{ __('assistant.fashion_store_analytics.unassigned') }}</option></select></div>
<div class="form-group"><label for="fashion-analytics-email-purchased">{{ __('assistant.fashion_store_analytics.email_purchased') }}</label><select class="form-control" id="fashion-analytics-email-purchased" name="email_purchased" data-filter-multiselect data-no-results="{{ __('frontend_list_template.no_options') }}" data-placeholder="{{ __('assistant.fashion_store_analytics.all_statuses') }}" data-search-placeholder="{{ __('assistant.fashion_store_analytics.search_purchase') }}"><option value="">{{ __('assistant.fashion_store_analytics.all_statuses') }}</option><option value="1" @selected($filters['email_purchased']==='1')>{{ __('assistant.fashion_store_analytics.purchased') }}</option><option value="0" @selected($filters['email_purchased']==='0')>{{ __('assistant.fashion_store_analytics.not_purchased') }}</option></select></div>
@if ($preview)
    <input type="hidden" name="statistics" value="operations">
    <div class="form-group">
        <label for="fashion-analytics-region">{{ __('assistant.fashion_store_analytics.region') }}</label>
        <select class="form-control" id="fashion-analytics-region" name="region" data-filter-multiselect
                data-no-results="{{ __('frontend_list_template.no_options') }}" data-placeholder="{{ __('assistant.fashion_store_analytics.all_regions') }}"
                data-search-placeholder="{{ __('assistant.fashion_store_analytics.search_region') }}">
            <option value="">{{ __('assistant.fashion_store_analytics.all_regions') }}</option>
            @foreach ([$unsetValue => __('assistant.fashion_store_analytics.unset')] + $regionLabels as $code => $label)
                <option value="{{ $code }}" @selected($filters['region'] === $code)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
@endif
<div class="fashion-filter-period">
<div class="form-group"><label for="fashion-analytics-timezone">{{ __('assistant.fashion_store_analytics.timezone') }}</label><select class="form-control" id="fashion-analytics-timezone" name="timezone" data-filter-multiselect data-no-results="{{ __('frontend_list_template.no_options') }}" data-placeholder="{{ __('assistant.fashion_store_analytics.select_timezone') }}" data-search-placeholder="{{ __('assistant.fashion_store_analytics.search_timezone') }}">@foreach($timezoneOptions as $value=>$label)<option value="{{ $value }}" @selected($filters['timezone']===$value)>{{ $label }}</option>@endforeach</select></div>
<div class="form-group"><label for="fashion-analytics-from-date">{{ __('assistant.fashion_store_analytics.from_date') }}</label><input class="form-control" type="date" id="fashion-analytics-from-date" name="from_date" value="{{ $filters['from_date'] }}"></div>
<div class="form-group"><label for="fashion-analytics-to-date">{{ __('assistant.fashion_store_analytics.to_date') }}</label><input class="form-control" type="date" id="fashion-analytics-to-date" name="to_date" value="{{ $filters['to_date'] }}"></div>
<div class="fashion-filter-actions {{ $useListTemplate ? 'flt-filter-actions' : '' }}"><button type="submit" class="{{ $useListTemplate ? 'flt-btn flt-primary' : 'btn btn-primary' }}"><i class="fa fa-search"></i> {{ __('assistant.fashion_store_analytics.query') }}</button><a class="{{ $useListTemplate ? 'flt-btn' : 'btn btn-default' }}" href="{{ route('assistant.fashion-store-analytics.index', $modeParams) }}">{{ __('assistant.fashion_store_analytics.reset') }}</a><button type="button" class="{{ $useListTemplate ? 'flt-btn' : 'btn btn-success' }}" data-toggle="modal" data-target="#assistant-shopify-export-modal"><i class="fa fa-download"></i> {{ __('assistant.fashion_store_analytics.export') }}</button></div>
</div>
</div></form></div>
@if(($summary['email_purchase_reminder_count'] ?? 0) > 0)
<details class="email-reminder-alert {{ $useListTemplate ? 'flt-guidance' : '' }}"><summary><i class="fa fa-envelope-o fa-lg"></i><div><strong>{{ __('assistant.fashion_store_analytics.reminder_count', ['count' => number_format($summary['email_purchase_reminder_count'])]) }}</strong><div>{{ __('assistant.fashion_store_analytics.reminder_hint') }}</div></div><i class="fa fa-angle-down"></i></summary><div class="email-reminder-list table-responsive"><table class="table table-condensed"><thead><tr><th>{{ __('assistant.fashion_store_analytics.store') }}</th><th>{{ __('assistant.fashion_store_analytics.domain') }}</th><th>{{ __('assistant.fashion_store_analytics.email_purchased') }}</th><th>{{ __('assistant.fashion_store_analytics.owner') }}</th><th>{{ __('assistant.fashion_store_analytics.historical_orders') }}</th><th>{{ __('assistant.fashion_store_analytics.historical_sales') }}</th>@unless ($preview)<th>{{ __('assistant.fashion_store_analytics.actions') }}</th>@endunless</tr></thead><tbody>@foreach($emailReminderStores as $reminderStore)<tr><td><strong>{{ $reminderStore->shop_name ?: '—' }}</strong></td><td>{{ $reminderStore->domain ?: '—' }}</td><td><span class="email-reminder-status is-warning">{{ __('assistant.fashion_store_analytics.not_purchased') }}</span></td><td>{{ $reminderStore->ownerUser?->name ?: $reminderStore->ownerUser?->username ?: $reminderStore->user_name ?: __('assistant.fashion_store_analytics.unassigned') }}</td><td>{{ number_format((int)($reminderStore->analytics_orders_count??0)) }}</td><td>US${{ number_format((float)($reminderStore->analytics_total_sales??0),2) }}</td><td><form class="email-reminder-action" method="post" action="{{ route('assistant.store-analytics.email-purchase-reminder.update',$reminderStore) }}" data-email-reminder-form data-exempt="1">@csrf @method('PATCH')<input type="hidden" name="exempt" value="1"><input type="hidden" name="reason" value=""><button class="btn btn-xs btn-default" type="submit">{{ __('assistant.fashion_store_analytics.exempt') }}</button></form></td></tr>@endforeach</tbody></table></div></details>
@endif
<div class="box fashion-list {{ $useListTemplate ? 'flt flt-card' : '' }}">
    @unless ($useListTemplate)
        <div class="box-header with-border"><h3 class="box-title">{{ __('assistant.fashion_store_analytics.store_data') }} <small>{{ __('assistant.fashion_store_analytics.store_count', ['count' => $summary['stores_count']]) }}</small></h3></div>
    @endunless
    <div class="table-responsive {{ $useListTemplate ? 'flt-table-scroll' : '' }}" @if ($useListTemplate) tabindex="0" role="region" aria-label="{{ __('assistant.fashion_store_analytics.store_data') }}" @endif><table class="table table-bordered table-hover fashion-table {{ $preview ? 'fashion-preview' : '' }}"><thead><tr>
<th><a class="sort-link" href="{{ $sortUrl('shop_name') }}">{{ __('assistant.fashion_store_analytics.store') }}</a></th><th><a class="sort-link" href="{{ $sortUrl('domain') }}">{{ __('assistant.fashion_store_analytics.domain') }}</a></th><th><a class="sort-link" href="{{ $sortUrl('email_purchased') }}">{{ __('assistant.fashion_store_analytics.email_purchased') }}</a></th><th><a class="sort-link" href="{{ $sortUrl('platform') }}">{{ __('assistant.fashion_store_analytics.platform') }}</a></th><th>{{ __('assistant.fashion_store_analytics.team') }}</th>
@if ($preview)
    <th>{{ __('assistant.fashion_store_analytics.region') }}</th>
    <th>{{ __('assistant.fashion_store_analytics.operation_department') }}</th>
    <th>{{ __('assistant.fashion_store_analytics.operation_project') }}</th>
@endif
<th>{{ __('assistant.fashion_store_analytics.payment_owner') }}</th>
<th>{{ __('assistant.fashion_store_analytics.ownership_period') }}</th>
<th><a class="sort-link" href="{{ $sortUrl('orders_count') }}">{{ __('assistant.fashion_store_analytics.metrics.orders_count') }}</a></th><th><a class="sort-link" href="{{ $sortUrl('total_sales') }}">{{ __('assistant.fashion_store_analytics.metrics.total_sales') }}</a></th><th><a class="sort-link" href="{{ $sortUrl('average_order_value') }}">{{ __('assistant.fashion_store_analytics.order_value') }}</a></th><th><a class="sort-link" href="{{ $sortUrl('last_paid_at') }}">{{ __('assistant.fashion_store_analytics.last_paid') }}</a></th><th>{{ __('assistant.fashion_store_analytics.last_sync') }}</th>@unless ($preview)<th>{{ __('assistant.fashion_store_analytics.actions') }}</th>@endunless
</tr></thead><tbody>@forelse($stores as $store)
@php
    $platform = mb_strtolower(trim((string) $store->site_builder));
    $orders = (int) ($store->analytics_orders_count ?? 0);
    $period = $store->ownership_period;
@endphp
<tr><td><strong>{{ $store->shop_name ?: '—' }}</strong></td><td>{{ $store->domain ?: '—' }}</td><td>@if($store->email_purchased)<span class="email-reminder-status is-purchased">{{ __('assistant.fashion_store_analytics.purchased') }}</span>@elseif($store->email_purchase_reminder_exempt)<span class="email-reminder-status is-exempt" title="{{ $store->email_purchase_reminder_exempt_reason }}">{{ __('assistant.fashion_store_analytics.exempt') }}</span>@elseif($orders>0)<span class="email-reminder-status is-warning"><i class="fa fa-exclamation-circle"></i> {{ __('assistant.fashion_store_analytics.ordered_not_purchased') }}</span>@else<span class="email-reminder-status is-idle">{{ __('assistant.fashion_store_analytics.not_purchased_no_orders') }}</span>@endif</td><td><span class="platform-label">{{ in_array($platform,['xshoppy','xshopy'],true)?'XShoppy':($platform==='shopline'?'Shopline':($store->site_builder?:__('assistant.fashion_store_analytics.unspecified'))) }}</span></td><td>{{ \App\Models\AssistantDomainStore::displayMultiValue($store->team) ?: __($preview ? 'assistant.fashion_store_analytics.unset' : 'assistant.domain_stores.team_mapping.unassigned') }}</td>
@if ($preview)
    <td>{{ $regionLabels[$store->region] ?? __('assistant.fashion_store_analytics.unset') }}</td>
    <td>{{ $store->operation_department_name ?: __('assistant.fashion_store_analytics.unset') }}</td>
    <td>{{ $store->project }}</td>
@endif
<td>{{ $store->owner_name ?: __('assistant.fashion_store_analytics.unassigned') }}</td>
<td class="text-nowrap">
    @if ($period)
        @php
            $periodHint = __('assistant.fashion_store_analytics.'.($period['original_to'] ? 'original_period' : 'open_period'), [
                'from' => $period['original_from'], 'to' => $period['original_to'], 'timezone' => $filters['timezone'],
            ]);
        @endphp
        <span title="{{ $periodHint }}">
            {{ $period['from'] }}<br>
            {{ __('assistant.fashion_store_analytics.period_end', ['time' => $period['to']]) }}
        </span>
        <span class="sr-only">{{ $periodHint }}</span>
    @else
        {{ __('assistant.fashion_store_analytics.'.($preview && !$orders ? 'preview_zero' : 'no_period')) }}
    @endif
</td>
<td class="metric-main">{{ number_format($orders) }}</td><td><span class="metric-main">US${{ number_format((float)($store->analytics_total_sales??0),2) }}</span></td><td>US${{ number_format((float)($store->analytics_average_order_value??0),2) }}</td><td>{{ $store->analytics_last_paid_at?\Carbon\Carbon::parse($store->analytics_last_paid_at,'UTC')->timezone($filters['timezone'])->format('Y-m-d H:i'):'—' }}</td><td>{{ $store->analytics_last_synced_at?\Carbon\Carbon::parse($store->analytics_last_synced_at,'UTC')->timezone($filters['timezone'])->format('Y-m-d H:i'):'—' }}</td>
@unless ($preview)
<td>@if(!$store->email_purchased)<form class="email-reminder-action" method="post" action="{{ route('assistant.store-analytics.email-purchase-reminder.update',$store) }}" data-email-reminder-form data-exempt="{{ $store->email_purchase_reminder_exempt?'0':'1' }}">@csrf @method('PATCH')<input type="hidden" name="exempt" value="{{ $store->email_purchase_reminder_exempt?'0':'1' }}"><input type="hidden" name="reason" value=""><button class="btn btn-xs {{ $store->email_purchase_reminder_exempt?'btn-warning':'btn-default' }}" type="submit">{{ $store->email_purchase_reminder_exempt?__('assistant.fashion_store_analytics.restore_reminder'):__('assistant.fashion_store_analytics.exempt') }}</button></form>@else—@endif</td>
@endunless
</tr>@empty<tr><td colspan="{{ $preview ? 15 : 13 }}" class="text-center text-muted" style="padding:35px">{{ __('assistant.fashion_store_analytics.empty') }}</td></tr>@endforelse</tbody></table></div>
@include('portals.assistant.partials.advertising-template-pagination', ['paginator' => $stores, 'unit' => __('assistant.fashion_store_analytics.row_unit')])</div>
<div id="assistant-shopify-export-modal" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="assistant-shopify-export-title"><div class="modal-dialog assistant-shopify-export-dialog" role="document"><form class="modal-content" method="get" action="{{ route('assistant.fashion-store-analytics.export') }}"><div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="{{ __('assistant.fashion_store_analytics.cancel') }}"><span aria-hidden="true">&times;</span></button><h4 id="assistant-shopify-export-title" class="modal-title"><i class="fa fa-download"></i> {{ __('assistant.fashion_store_analytics.export') }}</h4></div><div class="modal-body"><div class="assistant-shopify-export-range"><span class="assistant-shopify-export-range-icon"><i class="fa fa-calendar" aria-hidden="true"></i></span><div><small>{{ __('assistant.fashion_store_analytics.export_range') }}</small><strong>{{ $filters['from_date'] }} <i class="fa fa-long-arrow-right" aria-hidden="true"></i> {{ $filters['to_date'] }}</strong><em>{{ $filters['timezone'] }}</em></div></div><div class="form-group assistant-shopify-export-group"><label for="assistant-shopify-export-group-by">{{ __('assistant.fashion_store_analytics.export_group') }}</label><select id="assistant-shopify-export-group-by" class="form-control" name="group_by"><option value="store">{{ __('assistant.fashion_store_analytics.group_store') }}</option><option value="date">{{ __('assistant.fashion_store_analytics.group_date') }}</option></select><p class="help-block">{{ __('assistant.fashion_store_analytics.export_help') }}</p></div><input type="hidden" name="project_code" value="{{ $reportProject['code'] }}">
@if ($preview)
    <input type="hidden" name="statistics" value="operations">
    <input type="hidden" name="region" value="{{ $filters['region'] }}">
@endif
<input type="hidden" name="shop_name" value="{{ $filters['shop_name'] }}"><input type="hidden" name="domain" value="{{ $filters['domain'] }}">@foreach($filters['team'] as $team)<input type="hidden" name="team[]" value="{{ $team }}">@endforeach<input type="hidden" name="owner_assignment" value="{{ $filters['owner_assignment'] }}"><input type="hidden" name="email_purchased" value="{{ $filters['email_purchased'] }}"><input type="hidden" name="timezone" value="{{ $filters['timezone'] }}"><input type="hidden" name="from_date" value="{{ $filters['from_date'] }}"><input type="hidden" name="to_date" value="{{ $filters['to_date'] }}"></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">{{ __('assistant.fashion_store_analytics.cancel') }}</button><button type="submit" class="btn btn-primary"><i class="fa fa-download"></i> {{ __('assistant.fashion_store_analytics.download') }}</button></div></form></div></div>
</section>
@endsection
@push('scripts')
<script src="{{ asset('js/assistant-filter-multiselect.js') }}?v=20261124-2"></script>
@if ($useListTemplate && session('success'))
    <script>
        window.ErpAdminNotifier.notify({
            type: 'success',
            title: @js(__('assistant.shopify_analytics.messages.success_title')),
            message: @js(session('success'))
        });
    </script>
@endif
<script>
document.querySelectorAll('[data-email-reminder-form][data-exempt="1"]').forEach(function (form) {
    form.querySelector('button[type="submit"]').addEventListener('click', function (event) {
        var reason = window.prompt(@json(__('assistant.fashion_store_analytics.reminder_prompt')), '');
        if (reason === null) {
            event.preventDefault();
            return;
        }
        form.querySelector('[name="reason"]').value = reason.trim();
    });
});
</script>
@endpush
