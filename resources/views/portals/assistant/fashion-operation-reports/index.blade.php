@extends('portal.layout')
@php
    // Keep the report shell renderable while an async report request is being
    // retried or when an older bookmarked URL omits optional context fields.
    $isDashboard = $isDashboard ?? false;
    $isPersonalMode = $isPersonalMode ?? false;
    $isDepartmentMode = $isDepartmentMode ?? false;
    $isTimezoneRoiMode = $isTimezoneRoiMode ?? false;
    $reportProjectLabel = $reportProjectLabel ?? '运营报表';
    $reportProject = $reportProject ?? ['code' => 'fuzhuang', 'name' => $reportProjectLabel];
    $generalFormula = $generalFormula ?? null;
    $fashionReportIndexRoute = $fashionReportIndexRoute ?? ($isDashboard ? 'operation-dashboard.fashion-operation-reports.index' : 'assistant.fashion-operation-reports.index');
    $filters = array_merge([
        'date_range' => 'custom', 'date_from' => now()->toDateString(), 'date_to' => now()->toDateString(),
        'timezone' => 'UTC', 'department_ids' => [], 'operator' => '', 'display_mode' => 'performance',
        'exclude_resigned' => false, 'profit_coefficient' => 1.65,
    ], $filters ?? []);
    // Use the submitted filter as the source of truth. This keeps the inline
    // department view active when an async response omits the derived flag.
    $isDepartmentMode = $isDepartmentMode || (($filters['display_mode'] ?? '') === 'department');
    $timezoneOptions = $timezoneOptions ?? ['UTC' => 'UTC'];
    $departmentOptions = $departmentOptions ?? collect();
    $operatorOptions = $operatorOptions ?? collect();
    $summary = array_merge([
        'people' => 0, 'stores' => 0, 'orders' => 0, 'revenue' => 0.0, 'aov' => null,
        'ad_spend' => 0.0, 'service_fee' => 0.0, 'store_fee' => 0.0, 'profit_rmb' => 0.0,
        'misc_fee_rmb' => 0.0, 'misc_fee_usd' => 0.0, 'total_cost_usd' => 0.0, 'roi' => null, 'roi_class' => '',
    ], $summary ?? []);
    $personalSummary = $personalSummary ?? ['profit' => 0.0, 'service_fee' => 0.0, 'store_fee' => 0.0, 'profit_rmb' => 0.0, 'continuous_loss_people' => 0, 'continuous_loss_7_people' => 0, 'continuous_loss_14_people' => 0];
    $rows = $rows ?? collect();
    $personalRows = $personalRows ?? collect();
    $personalSummaryRows = $personalSummaryRows ?? collect();
    $departmentSummaryRows = $departmentSummaryRows ?? collect();
    $teamBands = $teamBands ?? [];
@endphp
@section('page_title', __('assistant.fashion_operation_report.title', ['project' => $reportProjectLabel ?? '运营报表']))
@php
    $useFashionTemplate = !$isDashboard && isset($portal) && $portal->code === \App\Portals\Assistant\AssistantPortalAuthorizationService::PORTAL_CODE;
    $isSingleGeneral = $reportProject['code'] === 'danbao-general' && !$isPersonalMode;
    $usesTransactionAmount = \App\Models\FashionLogisticsOrder::usesNbcTransactionAmount($reportProject['code']);
    $reportScope = __('assistant.fashion_operation_report.'.($usesTransactionAmount ? 'general_scope' : 'scope'));
    $showGeneralFees = $generalFormula !== null && !$isPersonalMode;
    $showImageFees = $reportProject['code'] === 'baokuan-general' && !$isPersonalMode;
    $useSingleReportLayout = $isSingleGeneral || ($reportProject['code'] === 'fuzhuang' && !$isPersonalMode);
    $canImportLegacyPerformance = $useFashionTemplate && $reportProject['code'] === 'danbao-general' && isset($user) && $user->isAdministrator();
    $supportsMiscFee = \App\Portals\Fashion\OperationProjectCatalog::supportsMiscFeeRmb($reportProject['code']);
    // 杂费统一在助理系统“杂费管理”菜单维护，本报表在毛利中扣除杂费。
    $canEditMiscFee = false;
    $miscExchangeRate = (float) (\App\Portals\Fashion\OperationProjectCatalog::usdToRmbRate($reportProject['code']) ?? 0);
@endphp
@push('styles')
<style>
.fashion-report-filter{overflow:visible!important}
.fashion-report-filter,.fashion-report-box{border:0;border-radius:12px;box-shadow:0 5px 19px rgba(28,65,92,.09);overflow:hidden}.report-filter{display:flex;align-items:flex-end;gap:11px;flex-wrap:wrap}.report-filter .form-group{margin:0}.report-filter label{display:block;margin-bottom:5px;color:#688092;font-size:12px}.report-filter .form-control{height:37px;border-radius:6px;min-width:145px}.report-image-download{border-radius:6px}.report-image-download i{margin-right:5px}.report-image-download[disabled]{opacity:.65}.report-summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(125px,1fr));gap:11px;margin:15px 0}.report-card{padding:14px 16px;border-left:4px solid #328fc0;border-radius:9px;background:#fff;box-shadow:0 3px 13px rgba(30,65,95,.08)}.report-card span{display:block;color:#718697;font-size:12px}.report-card strong{display:block;margin-top:5px;color:#173f60;font-size:21px}.fashion-report-table{min-width:1180px;margin:0}.fashion-report-table th{padding:10px 8px!important;background:#dcecf6!important;color:#244f6d;text-align:center;white-space:nowrap}.fashion-report-table td{padding:9px 8px!important;vertical-align:middle!important}.fashion-report-table th:nth-child(7),.fashion-report-table td:nth-child(7){width:230px;max-width:230px}.fashion-report-table tbody tr.report-main-row:nth-of-type(4n+1)>td{background:#f4f9fc}.fashion-report-table tbody tr.report-main-row:nth-of-type(4n+3)>td{background:#fff8ef}.store-list,.media-list{display:grid;gap:6px}.store-list{min-width:280px}.media-list{width:100%;min-width:190px}.store-item,.media-item{padding:7px 9px;border:1px solid #dbe6ed;border-radius:6px;background:rgba(255,255,255,.7)}.media-item{display:grid;grid-template-columns:minmax(75px,1fr) auto;gap:8px}.roi{font-weight:700;color:#16805c}.report-note{padding:11px 15px;border-radius:7px;background:#fff7df;color:#765a17;margin-bottom:14px}.report-detail-row>td{padding:0!important;background:#edf5f9!important}.report-detail-card{margin:12px 18px;padding:14px 16px;border-left:4px solid #3c8dbc;border-radius:8px;background:#fff;box-shadow:0 3px 11px rgba(35,78,105,.08)}.report-detail-meta{margin-bottom:10px;color:#607d90}.report-detail-meta b{color:#274e68}.report-detail-stores{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:9px}.report-detail-store{padding:10px 12px;border:1px solid #d5e4ec;border-radius:7px;background:#f8fbfd}.report-detail-store .label{margin-left:6px}.report-detail-store small{display:block;margin-top:4px;color:#718797}.report-detail-store strong{display:block;margin-top:7px;color:#1c668f}.detail-toggle{border:0;border-radius:5px}.empty{padding:50px!important;text-align:center;color:#8295a3}@media(max-width:1000px){.report-summary{grid-template-columns:repeat(2,1fr)}}
.misc-fee-button{margin-top:5px;border-radius:5px}.misc-fee-value{color:#9a5b0a;font-weight:700;white-space:nowrap}.misc-fee-history{margin-top:13px;padding-top:12px;border-top:1px dashed #cbdde8}.misc-fee-history table{margin:8px 0 0}.misc-fee-modal .modal-content{border:0;border-radius:10px;overflow:hidden}.misc-fee-modal .exchange-preview{padding:10px 12px;border-radius:6px;background:#eef7fc;color:#326783}.misc-fee-modal .form-control{border-radius:6px}
.submission-status{display:inline-block;padding:5px 10px;border-radius:14px;font-size:12px;font-weight:700;white-space:nowrap}.submission-status.submitted{background:#dff5e9;color:#18764d}.submission-status.pending{background:#fff0bf;color:#986b00}.submission-status.not_submitted{background:#eef1f4;color:#7a8790}
.fashion-report-table tfoot td{padding:11px 8px!important;background:#d9e9f3!important;border-color:#b9d0de!important;color:#173f60;font-weight:700;vertical-align:middle!important}.fashion-report-table tfoot .media-item{background:#f6fbfe}.fashion-report-table tfoot .total-label{text-align:center;font-size:15px}
.report-sort-button{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;margin-left:4px;border:1px solid #9fc3da;border-radius:5px;background:#fff;color:#4e7894;text-decoration:none!important;vertical-align:middle}.report-sort-button:hover,.report-sort-button.active{border-color:#2587bd;background:#2587bd;color:#fff}
.department-multi-wrap{min-width:250px}.department-multi-wrap .select2-container{min-width:250px}.department-multi-wrap .select2-selection--multiple{min-height:37px;border-color:#d2d6de;border-radius:6px}.department-multi-wrap .select2-selection__choice{margin-top:6px!important;background:#328fc0!important;border-color:#2580af!important;color:#fff!important}.department-multi-wrap .select2-selection__choice__remove{color:#fff!important}
.department-inline-summary{width:100%;clear:both}.department-inline-summary .department-summary-table{min-width:1180px}.department-inline-summary .box{margin-top:15px}.department-inline-summary .report-summary{grid-template-columns:repeat(5,minmax(140px,1fr))}
.department-summary-table th:nth-child(3),.department-summary-table td:nth-child(3){min-width:220px;white-space:nowrap}
.roi-tier{display:inline-block;min-width:52px;padding:4px 8px;border-radius:12px;text-align:center;font-weight:800}.roi-excellent{background:#d8eee2;color:#14532d}.roi-good{background:#fff0b8;color:#8a6500}.roi-warning{background:#ffe0ad;color:#b45309}.roi-poor{background:#ffd2bd;color:#c2410c}.roi-danger{background:#f8c9c9;color:#8b1a1a}.team-position{display:inline-block;margin-left:5px;padding:2px 6px;border-radius:9px;background:#dcecf6;color:#276589;font-size:11px}.team-position.manager{background:#d8eee2;color:#14532d}
.employment-resigned{display:inline-block;margin-left:5px;padding:2px 7px;border-radius:10px;background:#f8d7da;color:#9c2430;font-size:11px;font-weight:700}
.fashion-report-table tbody tr.report-main-row.team-band-0>td{background:#f1f7fb!important}.fashion-report-table tbody tr.report-main-row.team-band-1>td{background:#fff6eb!important}.fashion-report-table tbody tr.report-main-row.team-band-0:hover>td{background:#e8f2f8!important}.fashion-report-table tbody tr.report-main-row.team-band-1:hover>td{background:#ffeedb!important}
.personal-profit{font-weight:800}.personal-profit.profit{color:#16805c}.personal-profit.loss{color:#c2410c}.personal-profit.even{color:#738596}.profit-status{display:inline-block;padding:4px 9px;border-radius:12px;font-size:12px;font-weight:700}.profit-status.profit{background:#dff5e9;color:#18764d}.profit-status.loss{background:#fde2e2;color:#b42318}.profit-status.even{background:#eef1f4;color:#6f7d87}
.personal-profit-chart-card{margin-top:16px;padding:16px 18px;border:1px solid #d8e6ee;border-radius:10px;background:linear-gradient(180deg,#fbfdff,#f4f9fc);box-shadow:0 3px 12px rgba(29,72,101,.08)}.personal-profit-chart-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px}.personal-profit-chart-title{color:#214f6e;font-size:15px;font-weight:700}.personal-profit-chart-title i{margin-right:6px;color:#2f8fc1}.personal-profit-chart-legend{display:flex;align-items:center;gap:14px;color:#6d8292;font-size:12px}.personal-profit-chart-legend span:before{content:"";display:inline-block;width:9px;height:9px;margin-right:5px;border-radius:50%;vertical-align:0}.personal-profit-chart-legend .is-profit:before{background:#1b9a6a}.personal-profit-chart-legend .is-loss:before{background:#df5a52}.personal-profit-chart-scroll{overflow-x:auto;padding:2px 0 5px}.personal-profit-chart{display:block;width:100%;min-width:720px;height:290px}.personal-profit-chart .chart-grid{stroke:#dce8ef;stroke-width:1}.personal-profit-chart .chart-zero{stroke:#e18a84;stroke-width:1.5;stroke-dasharray:6 5}.personal-profit-chart .chart-line{fill:none;stroke:#2b89bb;stroke-width:3;stroke-linecap:round;stroke-linejoin:round}.personal-profit-chart .chart-area{fill:url(#personal-profit-area-gradient)}.personal-profit-chart .chart-axis-label{fill:#728797;font-size:11px}.personal-profit-chart .chart-date-label{fill:#587286;font-size:11px}.personal-profit-chart .chart-point{stroke:#fff;stroke-width:2}.personal-profit-chart .chart-point.is-profit{fill:#1b9a6a}.personal-profit-chart .chart-point.is-loss{fill:#df5a52}.personal-profit-chart .chart-point.is-even{fill:#8393a0}.personal-profit-chart-empty{padding:36px;text-align:center;color:#8295a3}@media(max-width:640px){.personal-profit-chart-head{align-items:flex-start;flex-direction:column}.personal-profit-chart-card{padding:13px}}
.continuous-loss-7{color:#d69b00!important}.continuous-loss-14{color:#d93025!important}.continuous-loss-7-count{color:#d69b00!important}.continuous-loss-14-count{color:#d93025!important}
.performance-fashion-report-table th:nth-child(7),.performance-fashion-report-table td:nth-child(7){width:auto;max-width:none}.performance-fashion-report-table th:nth-child(5),.performance-fashion-report-table td:nth-child(5){width:230px;max-width:230px}.fashion-person-info{min-width:185px;text-align:left}.fashion-person-info-primary{display:flex;align-items:center;gap:6px;min-height:22px;flex-wrap:wrap}.fashion-person-info-primary b{color:#173f5c;font-size:14px}.fashion-person-info-meta{display:flex;align-items:center;gap:7px;flex-wrap:wrap;margin-top:5px;color:#71889a;font-size:11px}.fashion-person-department{display:inline-block;padding:3px 7px;border-radius:10px;background:#e4f2fa;color:#276589;font-weight:700}.fashion-person-hire-days{display:inline-flex;align-items:center;gap:4px;white-space:nowrap}.fashion-person-hire-days i{color:#3d8eb9}
.report-card-button{width:100%;border-top:0;border-right:0;border-bottom:0;text-align:left;cursor:pointer}.report-card-button:hover{background:#fff7f7;box-shadow:0 5px 16px rgba(180,45,45,.12)}.report-card-button small{display:block;margin-top:5px;color:#a84a4a}
.dashboard-mode-switch{display:flex;gap:10px;align-items:stretch;margin:0 0 16px}.dashboard-mode-switch button{flex:1;min-height:66px;border:2px solid #b9d7e8;border-radius:10px;background:#f7fbfe;color:#37617a;font-size:18px;font-weight:700;transition:.16s}.dashboard-mode-switch button i{margin-right:8px}.dashboard-mode-switch button small{display:block;margin-top:4px;font-size:12px;font-weight:400;color:inherit;opacity:.82}.dashboard-mode-switch button:hover{border-color:#4198c8;background:#eef8fd}.dashboard-mode-switch button.active{border-color:#1989c5;background:linear-gradient(135deg,#278fc4,#176da5);color:#fff;box-shadow:0 5px 15px rgba(26,125,177,.25)}@media(max-width:640px){.dashboard-mode-switch{flex-direction:column}}
.legacy-import-modal .modal-dialog{max-width:540px}.legacy-import-modal .modal-content{border:0;border-radius:2px;box-shadow:0 10px 32px rgba(0,0,0,.28)}.legacy-import-modal .modal-header{padding:16px 15px;border-bottom:1px solid #e8edf1}.legacy-import-modal .modal-title{color:#3f4850;font-size:16px;font-weight:700}.legacy-import-modal .modal-title i{margin-right:6px}.legacy-import-modal .modal-body{padding:18px 15px}.legacy-import-help{margin:0 0 10px;color:#6f7881;line-height:1.7}.legacy-import-dropzone{display:flex;min-height:158px;align-items:center;justify-content:center;border:1px dashed #9bbbd0;border-radius:5px;background:#fbfdff;color:#496980;text-align:center;cursor:pointer;transition:.18s}.legacy-import-dropzone:hover,.legacy-import-dropzone.is-dragging{border-color:#2587bd;background:#f0f8fc}.legacy-import-dropzone i{display:block;margin-bottom:8px;color:#66869d;font-size:31px}.legacy-import-dropzone strong{display:block;color:#2d526d}.legacy-import-dropzone small{display:block;margin-top:8px;color:#466985}.legacy-import-file{display:none}.legacy-import-filename{display:block;max-width:470px;margin-top:8px;color:#14845a;font-weight:700;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.legacy-import-template{display:inline-block;margin-top:13px;color:#2384bd}.legacy-import-template i{margin-right:5px}.legacy-import-modal .modal-footer{padding:14px 15px;border-top:1px solid #e8edf1}.legacy-import-modal .text-danger{margin-top:10px}
</style>
<link rel="stylesheet" href="{{ asset('css/assistant-advertising-review-list.css') }}?v=20261228-1">
<link rel="stylesheet" href="{{ asset('css/assistant-operation-report-template.css') }}?v=20261228-1">
@if ($useFashionTemplate)
    <link rel="stylesheet" href="{{ asset('css/frontend-list-template.css') }}?v=20261125-1">
    <link rel="stylesheet" href="{{ asset('css/assistant-fashion-operation-report.css') }}?v=20261204-1">
@endif
@if ($useSingleReportLayout)
    <link rel="stylesheet" href="{{ asset('css/single-fashion-report.css') }}?v=20261217-3">
@endif
@if($isPersonalMode)
<style>
#personalReportDetailModal .modal-dialog{width:96%;max-width:1520px;margin:3vh auto}
#personalReportDetailModal .modal-content{border:0;border-radius:10px;overflow:hidden}
#personalReportDetailModal .modal-header{background:#f2f8fc;color:#214f6e}
#personalReportDetailBody{max-height:calc(94vh - 72px);overflow:auto;padding:16px}
#personalReportDetailBody .daily-grid{overflow:auto;max-height:48vh;border:1px solid #dde8ef;border-radius:7px}
#personalReportDetailBody table{margin:0;border:0;border-collapse:separate;border-spacing:0;font-size:13px}
#personalReportDetailBody :is(td,th){padding:10px 8px;white-space:nowrap;vertical-align:middle;border:0;border-bottom:1px solid #e3edf3}
#personalReportDetailBody th{position:sticky;top:0;z-index:2;text-align:right;background:#eaf4fb;color:#234762}
#personalReportDetailBody tr>:first-child{position:sticky;left:0;text-align:left;box-shadow:1px 0 #dde8ef}
#personalReportDetailBody th:first-child{z-index:3}
#personalReportDetailBody td:first-child{background:white;font-weight:600}
#personalReportDetailBody tr>:is(:last-child,:nth-last-child(3)){text-align:center}
#personalReportDetailBody .profit{color:#087b52;font-weight:600}
#personalReportDetailBody .loss{color:#c03731;font-weight:600}
#personalReportDetailBody .personal-profit-chart{min-width:0;width:100%;height:auto}
@media(min-width:1101px) and (max-width:1250px){
    #personalReportDetailBody :is(td,th){padding-inline:5px}
}
@media(max-width:1100px){
    #personalReportDetailBody{padding:10px}
    #personalReportDetailBody .daily-grid{border:0;max-height:none;overflow:visible}
    #personalReportDetailBody table{display:block}
    #personalReportDetailBody thead{display:none}
    #personalReportDetailBody tbody{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
    #personalReportDetailBody tbody:before,#personalReportDetailBody tbody:after{display:none}
    #personalReportDetailBody tr{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));border:1px solid #dce8f1;border-radius:8px;overflow:hidden}
    #personalReportDetailBody td{display:block;text-align:left;white-space:normal;overflow-wrap:anywhere;padding:8px}
    #personalReportDetailBody td:first-child{position:static;grid-column:1/3;background:#edf6fc;box-shadow:none}
    #personalReportDetailBody td:last-child{grid-area:1/3;background:#edf6fc;text-align:right}
    #personalReportDetailBody td:not(:first-child):not(:last-child):before{content:attr(data-label);display:block;color:#587187;font-size:12px;margin-bottom:3px}
    #personalReportDetailBody td[data-label^="杂费"]{grid-column:span 2}
}
@media(max-width:700px){
    #personalReportDetailBody tbody{grid-template-columns:1fr}
    #personalReportDetailTitle{font-size:15px}
}
</style>
@endif
@endpush
@section('content')
<section class="content-header"><h1>{{ __('assistant.fashion_operation_report.title', ['project' => $reportProjectLabel]) }} <small>{{ __('assistant.fashion_operation_report.description') }}</small></h1></section>
<section class="content {{ $useSingleReportLayout ? 'single-fashion-report' : '' }} {{ $isSingleGeneral ? 'single-general-report' : '' }} assistant-review-template assistant-operation-report-template {{ $useFashionTemplate ? 'zhuli-fashion-report' : '' }}">
@if($isDashboard)<div class="dashboard-mode-switch" role="group" aria-label="数据模式切换"><button type="button" class="{{ $isPersonalMode ? 'active' : '' }}" data-dashboard-mode="personal"><i class="fa fa-user"></i>个人模式<small>按人员查看盈亏与 ROI</small></button><button type="button" class="{{ !$isPersonalMode && !$isDepartmentMode ? 'active' : '' }}" data-dashboard-mode="performance"><i class="fa fa-bar-chart"></i>{{ __('assistant.subscription_report.performance_mode') }}<small>查看运营部门业绩明细</small></button><button type="button" class="{{ $isDepartmentMode ? 'active' : '' }}" data-dashboard-mode="department"><i class="fa fa-sitemap"></i>部门汇总<small>按部门合并统计</small></button></div>@endif
<div class="box fashion-report-filter assistant-review-filter-card"><div class="box-body"><form class="report-filter report-template-filter {{ $useFashionTemplate ? 'flt assistant-subscription-filter fashion-report-filters' : '' }}" method="get" @if ($useFashionTemplate) data-subscription-date-filter @endif><input type="hidden" name="project_code" value="{{ $reportProject['code'] }}">
    @if ($useFashionTemplate)
        <input type="hidden" name="date_range" value="{{ $filters['date_range'] ?? 'custom' }}">
    @else
 <div class="form-group"><label>时间范围</label><select class="form-control" name="date_range" id="fashion-date-range"><option value="today" @selected(($filters['date_range']??'yesterday')==='today')>今天</option><option value="yesterday" @selected(($filters['date_range']??'yesterday')==='yesterday')>昨天</option><option value="last_7_days" @selected(($filters['date_range']??'yesterday')==='last_7_days')>近 7 天</option><option value="last_15_days" @selected(($filters['date_range']??'yesterday')==='last_15_days')>近 15 天</option><option value="last_30_days" @selected(($filters['date_range']??'yesterday')==='last_30_days')>近 30 天</option><option value="this_month" @selected(($filters['date_range']??'yesterday')==='this_month')>本月</option><option value="last_month" @selected(($filters['date_range']??'yesterday')==='last_month')>上月</option><option value="custom" @selected(($filters['date_range']??'yesterday')==='custom')>自定义时间</option></select></div>
    @endif
 @if($isDashboard)<div class="form-group personal-mode-setting"><label>时间范围</label><select class="form-control personal-range-select" name="personal_range" data-range-end="{{ \Carbon\Carbon::now('Asia/Shanghai')->subDays(2)->format('Y-m-d') }}"><option value="7" @selected(($filters['personal_range']??'7')==='7')>过去 7 天</option><option value="14" @selected(($filters['personal_range']??'7')==='14')>过去 14 天</option><option value="custom" @selected(($filters['personal_range']??'7')==='custom')>自定义时间</option></select></div>@endif
 <div class="form-group"><label>{{ __('assistant.subscription_report.date_from') }}</label><input class="form-control" type="date" name="date_from" value="{{ $filters['date_from'] }}"></div><div class="form-group"><label>{{ __('assistant.subscription_report.date_to') }}</label><input class="form-control" type="date" name="date_to" value="{{ $filters['date_to'] }}"></div>
 <div class="form-group" id="fashion-timezone-field" @if($isTimezoneRoiMode) hidden @endif><label>{{ __('assistant.subscription_report.timezone') }}</label><select class="form-control" id="fashion-timezone" name="timezone" @disabled($isTimezoneRoiMode)>@foreach($timezoneOptions as $value=>$label)<option value="{{ $value }}" @selected($filters['timezone']===$value)>{{ $label }}</option>@endforeach</select></div>
 <div class="form-group"><label>{{ __('assistant.subscription_report.departments') }}</label><select class="form-control" name="department_ids[]" multiple data-filter-multiselect data-placeholder="{{ __('assistant.subscription_report.all_departments') }}" data-search-placeholder="{{ __('assistant.subscription_report.search_departments') }}" data-no-results="{{ __('assistant.subscription_report.no_departments') }}" data-select-all-text="{{ __('frontend_list_template.select_all_options') }}" data-clear-text="{{ __('frontend_list_template.clear_choice') }}">@foreach($departmentOptions as $department)<option value="{{ $department->id }}" @selected(in_array((int)$department->id,$filters['department_ids']??[],true))>{{ $department->name }}</option>@endforeach</select></div><div class="form-group"><label>{{ __('assistant.subscription_report.operators') }}</label><select class="form-control" name="operator" @if ($useFashionTemplate) data-filter-multiselect @endif data-placeholder="{{ __('assistant.subscription_report.all_operators') }}" data-search-placeholder="{{ __('assistant.subscription_report.search_operators') }}" data-no-results="{{ __('assistant.subscription_report.no_operators') }}"><option value="">{{ __('assistant.subscription_report.all_operators') }}</option>@foreach($operatorOptions as $operatorName)<option value="{{ $operatorName }}" @selected(($filters['operator']??'')===$operatorName)>{{ $operatorName }}</option>@endforeach</select></div>
 <div class="form-group"><label>{{ __('assistant.subscription_report.resigned_operators') }}</label><select class="form-control" name="exclude_resigned"><option value="0" @selected(!($filters['exclude_resigned']??false))>{{ __('assistant.subscription_report.include_resigned') }}</option><option value="1" @selected($filters['exclude_resigned']??false)>{{ __('assistant.subscription_report.exclude_resigned') }}</option></select></div>
 @if($isDashboard)<input type="hidden" name="display_mode" id="fashion-display-mode" value="{{ $filters['display_mode'] ?? ($isPersonalMode ? 'personal' : 'performance') }}"><div class="form-group personal-mode-setting"><label>盈亏测算系数</label><input class="form-control" type="number" name="profit_coefficient" min="0.0001" max="1000000" step="any" value="{{ $filters['profit_coefficient']??1.65 }}"></div>@else<div class="form-group"><label>{{ __('assistant.subscription_report.display_mode') }}</label><select class="form-control" name="display_mode" id="fashion-display-mode"><option value="performance" @selected(($filters['display_mode']??'performance')==='performance')>{{ __('assistant.subscription_report.performance_mode') }}</option><option value="team" @selected(($filters['display_mode']??'performance')==='team')>{{ __('assistant.subscription_report.team_mode') }}</option><option value="timezone_roi" @selected(($filters['display_mode']??'performance')==='timezone_roi')>账户时区ROI模式</option></select></div>@endif
    @if ($useFashionTemplate)
        <div class="report-filter-actions assistant-subscription-actions">
            <div class="assistant-subscription-shortcuts" role="group" aria-label="{{ __('assistant.subscription_report.quick_dates') }}">
                <span>{{ __('assistant.subscription_report.quick_dates') }}</span>
                @foreach (['today', 'yesterday', 'last_7_days', 'last_15_days', 'last_30_days', 'this_month', 'last_month'] as $range)
                    <button type="button" class="flt-btn" data-report-date-range="{{ $range }}" aria-pressed="{{ ($filters['date_range'] ?? 'custom') === $range ? 'true' : 'false' }}">
                        {{ __('assistant.subscription_report.ranges.'.$range) }}
                    </button>
                @endforeach
            </div>
            <div class="assistant-subscription-submit">
                <button type="submit" class="flt-btn flt-primary"><i class="fa fa-search" aria-hidden="true"></i> {{ __('frontend_list_template.query') }}</button>
                <a class="flt-btn" href="{{ route($fashionReportIndexRoute, ['project_code' => $reportProject['code']]) }}"><i class="fa fa-refresh" aria-hidden="true"></i> {{ __('frontend_list_template.reset') }}</a>
                <button type="button" class="flt-btn" id="fashionReportImageDownload"><i class="fa fa-download" aria-hidden="true"></i> <span>{{ __('assistant.subscription_report.list.image_list') }}</span></button><button type="button" class="flt-btn" id="fashionDepartmentImageDownload"><i class="fa fa-sitemap" aria-hidden="true"></i> <span>下载部门汇总图片</span></button>
                @if ($canImportLegacyPerformance)
                    <a class="flt-btn" href="{{ route('assistant.fashion-operation-reports.legacy-performance-template') }}"><i class="fa fa-file-excel-o" aria-hidden="true"></i> {{ __('assistant.fashion_operation_report.legacy_import.download_template') }}</a>
                    <button type="button" class="flt-btn" data-toggle="modal" data-target="#legacyPerformanceImportModal"><i class="fa fa-upload" aria-hidden="true"></i> {{ __('assistant.fashion_operation_report.legacy_import.title') }}</button>
                @endif
            </div>
        </div>
    @else
 <div class="report-filter-actions"><button class="btn btn-primary"><i class="fa fa-search"></i> 查询</button><a class="btn btn-default" href="{{ route($fashionReportIndexRoute, ['project_code' => $reportProject['code']]) }}"><i class="fa fa-refresh"></i> 重置</a>@unless($isPersonalMode)<button type="button" class="btn btn-info btn-sm report-image-download" id="fashionReportImageDownload"><i class="fa fa-download"></i> <span>下载列表图片</span></button><button type="button" class="btn btn-info btn-sm report-image-download" id="fashionDepartmentImageDownload"><i class="fa fa-sitemap"></i> <span>下载部门汇总图片</span></button>@endunless</div>
    @endif
</form></div></div>
@if($isTimezoneRoiMode)<div class="report-note"><i class="fa fa-clock-o"></i> 账户时区ROI模式按每天广告花费最高账号的时区统计业绩并计算 ROI；账号未填写时区时仍显示订单和营业额，ROI 暂不计算并显示“缺少账号时区”。</div>@endif
@if ($useFashionTemplate)
    <section class="fashion-report-overview" aria-label="{{ __('assistant.fashion_operation_report.overview') }}">
        <div class="flt-stat-grid">
            @php
                $stats = [
                    ['people', 'fa-user', 'blue', $summary['people']],
                    ['stores', 'fa-shopping-bag', 'blue', $summary['stores']],
                    ['orders', 'fa-list-alt', 'blue', $summary['orders']],
                    ['revenue', 'fa-usd', 'cyan', '$'.number_format($summary['revenue'], 2)],
                    ['aov', 'fa-shopping-cart', 'blue', $summary['aov'] !== null ? '$'.number_format($summary['aov'], 2) : '—'],
                    ['实际广告费', 'fa-bullhorn', 'orange', '$'.number_format($summary['ad_spend'], 2)],
                ];
                if ($supportsMiscFee) {
                    $stats[] = ['misc_fee', 'fa-calculator', 'gray', '¥'.number_format($summary['misc_fee_rmb'], 2), '≈ $'.number_format($summary['misc_fee_usd'], 2)];
                    $stats[] = ['total_cost', 'fa-usd', 'gray', '$'.number_format($summary['total_cost_usd'], 2)];
                }
                $stats[] = ['roi', 'fa-line-chart', 'green', $summary['roi'] !== null ? number_format($summary['roi'], 2) : '—'];
                if ($showGeneralFees) {
                    $stats[] = ['服务费', 'fa-file-text-o', 'gray', '$'.number_format($summary['service_fee'], 2)];
                    $stats[] = ['店铺手续费', 'fa-shopping-bag', 'gray', '$'.number_format($summary['store_fee'], 2)];
                }
                if ($generalFormula) {
                    $stats[] = ['毛利', 'fa-money', $summary['profit_rmb'] < 0 ? 'orange' : 'green', '¥'.number_format($summary['profit_rmb'], 2)];
                }
            @endphp
            @foreach ($stats as $stat)
                @php
                    [$label, $icon, $tone, $value] = $stat;
                @endphp
                <article class="flt-stat" data-stat-tone="{{ $tone }}">
                    <span class="flt-stat-icon"><i class="fa {{ $icon }}" aria-hidden="true"></i></span>
                    <div>
                        <h3>{{ in_array($label, ['实际广告费', '服务费', '店铺手续费', '毛利'], true) ? $label : __('assistant.fashion_operation_report.metrics.'.$label) }}</h3>
                        <strong>{{ $value }}</strong>
                        @isset($stat[4])<small>{{ $stat[4] }}</small>@endisset
                    </div>
                </article>
            @endforeach
        </div>
    </section>
@else
<div class="report-summary"><div class="report-card"><span>运营人数</span><strong>{{ $summary['people'] }}</strong></div><div class="report-card"><span>店铺数量</span><strong>{{ $summary['stores'] }}</strong></div><div class="report-card"><span>订单量</span><strong>{{ $summary['orders'] }}</strong></div><div class="report-card"><span>总业绩</span><strong>${{ number_format($summary['revenue'],2) }}</strong></div><div class="report-card"><span>客单价</span><strong>{{ $summary['aov']!==null?'$'.number_format($summary['aov'],2):'—' }}</strong></div><div class="report-card"><span>实际广告费</span><strong>${{ number_format($summary['ad_spend'],2) }}</strong></div>@if($supportsMiscFee)<div class="report-card"><span>杂费</span><strong>¥{{ number_format($summary['misc_fee_rmb'],2) }}</strong><small>≈ ${{ number_format($summary['misc_fee_usd'],2) }}</small></div><div class="report-card"><span>广告费＋杂费</span><strong>${{ number_format($summary['total_cost_usd'],2) }}</strong></div>@endif<div class="report-card"><span>总 ROI</span><strong>{{ $summary['roi']!==null?number_format($summary['roi'],2):'—' }}</strong></div>
@if($showGeneralFees)
    <div class="report-card"><span>服务费</span><strong>${{ number_format($summary['service_fee'], 2) }}</strong></div>
    <div class="report-card"><span>店铺手续费</span><strong>${{ number_format($summary['store_fee'], 2) }}</strong></div>
@endif
@if($generalFormula && !$isPersonalMode)
    <div class="report-card"><span>毛利</span><strong>¥{{ number_format($summary['profit_rmb'], 2) }}</strong></div>
@endif
</div>
@endif
@if ($useFashionTemplate)
    <div class="flt-guidance fashion-report-guidance">
        <div><i class="fa fa-info-circle" aria-hidden="true"></i> {{ $reportScope }}
            @if ($supportsMiscFee)
                {{ __('assistant.fashion_operation_report.cost_with_misc', ['rate' => number_format($miscExchangeRate, 2)]) }}
            @else
                {{ __('assistant.fashion_operation_report.cost_without_misc') }}
            @endif
        </div>
        <div class="fashion-report-roi-legend">
            <strong>{{ __('assistant.fashion_operation_report.roi_legend') }}</strong>
            @foreach (['excellent', 'good', 'warning', 'poor', 'danger'] as $tier)
                <span class="roi-tier roi-{{ $tier }}">{{ __('assistant.fashion_operation_report.roi_tiers.'.$tier) }}</span>
            @endforeach
        </div>
    </div>
@else
<div class="report-note"><i class="fa fa-info-circle"></i> {{ $reportScope }}@if($supportsMiscFee)杂费由助理按人民币录入，按 1 美元={{ number_format($miscExchangeRate,2) }} 元人民币折算；总 ROI＝总业绩÷（账面广告费＋服务费），杂费不计入 ROI。@else 总 ROI＝总业绩÷全部实际广告费。@endif</div>
<div class="report-note"><b>ROI 颜色：</b><span class="roi-tier roi-excellent">＞1.8 优秀</span> <span class="roi-tier roi-good">1.6～1.8 不错</span> <span class="roi-tier roi-warning">1.4～1.6 警戒</span> <span class="roi-tier roi-poor">1.2～1.4 较差</span> <span class="roi-tier roi-danger">＜1.2 高危</span></div>
@endif
@if($generalFormula)
    <div class="report-note">
        实际广告费已含服务费，计算毛利时只扣一次。店铺手续费＝营业额 × 配置中心「ROI及店铺手续费」中的配置手续费比例。
        毛利（人民币）＝（营业额 / ROI − 实际广告费 − 店铺手续费）× {{ $generalFormula['usd_to_rmb_rate'] }} − 杂费（人民币）。公式中的 ROI 取配置中心「ROI及店铺手续费」中的配置 ROI。
    </div>
@endif
@php
    $fashionSortBy = $filters['sort_by'] ?? '';
    $fashionSortDirection = $filters['sort_order'] ?? 'desc';
@endphp
@if($isDepartmentMode)
    @include('portals.assistant.fashion-operation-reports.partials.department-inline-summary')
@elseif($isPersonalMode)
<div class="report-note"><i class="fa fa-user"></i> 个人模式统计 {{ $filters['date_from'] }} 至 {{ $filters['date_to'] }}，按每天计算：<b>当天营业额 ÷ {{ number_format((float)$filters['profit_coefficient'], 2) }} − 当天实际广告费 − 折美元杂费</b>。人民币毛利按项目公式单独计算，不使用盈亏测算系数。筛选区间内连续亏损达到 7 天或 14 天时姓名标红。</div>
<div class="report-summary"><div class="report-card"><span>服务费</span><strong>${{ number_format($personalSummary['service_fee'], 2) }}</strong></div>
<div class="report-card"><span>店铺手续费</span><strong>${{ number_format($personalSummary['store_fee'], 2) }}</strong></div>
<div class="report-card"><span>毛利（人民币）</span><strong>¥{{ number_format($personalSummary['profit_rmb'], 2) }}</strong></div><div class="report-card"><span>筛选期间计算结果</span><strong class="personal-profit {{ $personalSummary['profit'] > 0 ? 'profit' : ($personalSummary['profit'] < 0 ? 'loss' : 'even') }}">${{ number_format($personalSummary['profit'],2) }}</strong></div><button type="button" class="report-card report-card-button" id="continuousLossPeople"><span>连续 7 天 / 14 天亏损人数</span><strong><span class="continuous-loss-7-count">{{ $personalSummary['continuous_loss_7_people'] }}</span> / <span class="continuous-loss-14-count">{{ $personalSummary['continuous_loss_14_people'] }}</span></strong><small>点击查看具体人员</small></button></div>
<div class="box fashion-report-box"><div class="box-header with-border"><h3 class="box-title">个人盈亏汇总 <small>{{ $filters['date_from'] }} 至 {{ $filters['date_to'] }} · 系数 {{ number_format((float)$filters['profit_coefficient'], 2) }}</small></h3></div><div class="table-responsive"><table class="table table-bordered fashion-report-table personal-fashion-report-table"><thead><tr><th>运营部门</th><th>人员</th><th>订单量</th><th>筛选期间营业额($)</th><th>系数</th><th>实际广告费($)</th><th>服务费($)</th><th>店铺手续费($)</th>@if($supportsMiscFee)<th>杂费（RMB / USD）</th><th>总成本($)</th>@endif<th>ROI</th><th>盈亏测算($)</th><th>毛利(¥)</th><th>详情</th></tr></thead><tbody>@forelse($personalSummaryRows as $row)<tr class="report-main-row"><td>{{ $row['department'] }}</td><td><b class="{{ $row['continuous_loss_14'] ? 'continuous-loss-14' : ($row['continuous_loss_7'] ? 'continuous-loss-7' : '') }}" @if($row['continuous_loss']) title="筛选区间内连续亏损达到 {{ $row['continuous_loss_14'] ? 14 : 7 }} 天" @endif>{{ $row['operator'] }}</b></td><td class="text-right">{{ $row['order_count'] }}</td><td class="text-right">${{ number_format($row['revenue'],2) }}</td><td class="text-right">{{ number_format((float)$filters['profit_coefficient'],2) }}</td><td class="text-right">${{ number_format($row['ad_spend'],2) }}</td>
<td class="text-right">${{ number_format($row['service_fee'], 2) }}</td>
<td class="text-right">${{ number_format($row['store_fee'], 2) }}</td>
@if($supportsMiscFee)<td class="text-center">¥{{ number_format($row['misc_fee_rmb'],2) }} / ${{ number_format($row['misc_fee_usd'],2) }}</td><td class="text-right">${{ number_format($row['total_cost_usd'],2) }}</td>@endif<td class="text-center roi"><span class="roi-tier {{ $row['roi_class'] }}">{{ $row['roi']!==null?number_format($row['roi'],2):'—' }}</span></td><td class="text-right personal-profit {{ $row['profit'] > 0 ? 'profit' : ($row['profit'] < 0 ? 'loss' : 'even') }}">${{ number_format($row['profit'],2) }}</td><td class="text-right">¥{{ number_format($row['profit_rmb'],2) }}</td><td class="text-center"><button type="button" class="btn btn-info btn-xs personal-detail-trigger" data-personal-index="{{ $loop->index }}"><i class="fa fa-eye"></i> 查看详情</button></td></tr>@empty<tr><td colspan="{{ $supportsMiscFee ? 14 : 12 }}" class="empty"><i class="fa fa-inbox fa-2x"></i><br>当前筛选范围暂无人员数据</td></tr>@endforelse</tbody>
@if($personalSummaryRows->isNotEmpty())
    @php
        $periodRevenue = $personalSummaryRows->sum('revenue');
        $periodSpend = $personalSummaryRows->sum('ad_spend');
        $periodCost = $personalSummaryRows->sum('total_cost_usd');
    @endphp
    <tfoot><tr class="text-right">
        <td class="text-left">合计</td><td>{{ $personalSummaryRows->count() }} 人</td>
        <td>{{ $personalSummaryRows->sum('order_count') }}</td>
        <td>${{ number_format($periodRevenue, 2) }}</td>
        <td>{{ number_format((float)$filters['profit_coefficient'], 2) }}</td>
        <td>${{ number_format($personalSummaryRows->sum('ad_spend'), 2) }}</td>
        <td>${{ number_format($personalSummary['service_fee'], 2) }}</td>
        <td>${{ number_format($personalSummary['store_fee'], 2) }}</td>
        @if($supportsMiscFee)
            <td>¥{{ number_format($personalSummaryRows->sum('misc_fee_rmb'), 2) }} / ${{ number_format($personalSummaryRows->sum('misc_fee_usd'), 2) }}</td>
            <td>${{ number_format($periodCost, 2) }}</td>
        @endif
        <td class="text-center">{{ $periodSpend > 0 ? number_format($periodRevenue / $periodSpend, 2) : '—' }}</td>
        <td>${{ number_format($personalSummary['profit'], 2) }}</td>
        <td>¥{{ number_format($personalSummary['profit_rmb'], 2) }}</td>
        <td></td>
    </tr></tfoot>
@endif
</table></div></div>
<div class="modal fade" id="personalReportDetailModal" tabindex="-1" role="dialog"><div class="modal-dialog modal-lg" role="document"><div class="modal-content"><div class="modal-header"><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button><h4 class="modal-title" id="personalReportDetailTitle">个人每日数据</h4></div><div class="modal-body" id="personalReportDetailBody"></div></div></div></div>
<div class="modal fade" id="continuousLossModal" tabindex="-1" role="dialog"><div class="modal-dialog modal-lg" role="document"><div class="modal-content"><div class="modal-header"><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button><h4 class="modal-title"><i class="fa fa-exclamation-triangle text-red"></i> 亏损人员</h4></div><div class="modal-body table-responsive" id="continuousLossBody"></div></div></div></div>
@else
<div class="box fashion-report-box"><div class="box-header with-border"><h3 class="box-title">{{ __('assistant.fashion_operation_report.details') }} <small>{{ $filters['date_from'] }} 至 {{ $filters['date_to'] }} · {{ ($isTimezoneRoiMode ? '按广告账号时区统计' : ($timezoneOptions[$filters['timezone']] ?? $filters['timezone'])) }}</small></h3></div><div class="table-responsive {{ $useFashionTemplate ? 'fashion-report-scroll' : '' }}" @if ($useFashionTemplate) tabindex="0" role="region" aria-label="{{ __('assistant.fashion_operation_report.details') }}" @endif><table class="table table-bordered fashion-report-table performance-fashion-report-table"><thead><tr><th>{{ __('assistant.fashion_operation_report.person') }}</th><th>@include('portals.assistant.partials.report-numeric-sort-link',['sortKey'=>'order_count','label'=>__('assistant.fashion_operation_report.metrics.orders'),'sortBy'=>$fashionSortBy,'sortDirection'=>$fashionSortDirection,'sortDirectionParam'=>'sort_order'])</th><th>@include('portals.assistant.partials.report-numeric-sort-link',['sortKey'=>'revenue','label'=>__('assistant.fashion_operation_report.columns.revenue'),'sortBy'=>$fashionSortBy,'sortDirection'=>$fashionSortDirection,'sortDirectionParam'=>'sort_order'])</th><th>{{ __('assistant.fashion_operation_report.columns.aov') }}</th><th>{{ __('assistant.fashion_operation_report.columns.media') }}</th>
@if($showGeneralFees)
    <th>实际广告费($)</th><th>服务费($)</th><th>店铺手续费($)</th>
@else
    <th>{{ __('assistant.fashion_operation_report.columns.ad_spend') }}</th>
@endif
@if($supportsMiscFee)<th>{{ __('assistant.fashion_operation_report.columns.misc_fee') }}</th><th>{{ __('assistant.fashion_operation_report.columns.total_cost') }}</th>@endif<th>{{ __('assistant.fashion_operation_report.metrics.roi') }}</th>
<th>毛利(¥)</th>
<th>{{ __('assistant.fashion_operation_report.columns.actions') }}</th><th>{{ __('assistant.fashion_operation_report.columns.submission') }}</th></tr></thead><tbody>
@forelse($rows as $row)
<tr class="report-main-row {{ ($filters['display_mode']??'performance')==='team' ? 'team-band-'.($teamBands[$loop->index]??0) : '' }}"><td class="fashion-person-info">
    @if ($useFashionTemplate)
        <div><span class="fashion-person-label">{{ __('assistant.subscription_report.list.name') }}</span> <b>{{ $row['operator'] }}</b>
            @if (($filters['display_mode'] ?? 'performance') === 'team')
                <span class="team-position {{ $row['team_position'] === 'manager' ? 'manager' : '' }}">{{ __('assistant.subscription_report.list.positions.'.(in_array($row['team_position'], ['manager', 'deputy'], true) ? $row['team_position'] : 'member')) }}</span>
            @endif
        </div>
        <div><span class="fashion-person-label">{{ __('assistant.subscription_report.list.status') }}</span> <span class="{{ $row['is_resigned'] ? 'staff-left' : 'staff-active' }}">{{ __('assistant.subscription_report.'.($row['is_resigned'] ? 'resigned' : 'list.active')) }}</span>
            @if ($row['hire_days'] !== null)
                <span class="fashion-person-label">{{ __('assistant.subscription_report.list.days', ['days' => $row['hire_days']]) }}</span>
            @endif
        </div>
        <div><span class="fashion-person-label">{{ __('assistant.subscription_report.list.department') }}</span> {{ $row['department'] }}</div>
    @else
        <div class="fashion-person-info-primary"><b>{{ $row['operator'] }}</b>@if($row['is_resigned'])<span class="employment-resigned">离职</span>@endif @if(($filters['display_mode']??'performance')==='team')<span class="team-position {{ $row['team_position']==='manager'?'manager':'' }}">{{ $row['team_position']==='manager'?'负责人':($row['team_position']==='deputy'?'副主管':'组员') }}</span>@endif</div><div class="fashion-person-info-meta"><span class="fashion-person-department">{{ $row['department'] }}</span><span class="fashion-person-hire-days"><i class="fa fa-calendar-check-o"></i> 入职 {{ $row['hire_days']!==null?$row['hire_days'].' 天':'—' }}</span></div>
    @endif
    @if($isTimezoneRoiMode)
        @include('portals.assistant.partials.roi-statistics-timezone', [
            'operatorId' => $row['operator_id'], 'from' => $filters['date_from'],
            'to' => $filters['date_to'], 'fallback' => $filters['timezone'],
        ])
    @endif
</td><td class="text-right"><b>{{ $row['order_count'] }}</b></td><td class="text-right"><b>${{ number_format($row['revenue'],2) }}</b></td><td class="text-right">{{ $row['aov']!==null?number_format($row['aov'],2):'—' }}</td><td><div class="media-list">@forelse($row['media'] as $media)<div class="media-item"><b>{{ $media['name'] }}</b><span>${{ number_format($media['spend'],2) }}</span></div>@empty<span class="text-muted">{{ __('assistant.fashion_operation_report.no_media') }}</span>@endforelse</div></td><td class="text-right">${{ number_format($row['ad_spend'],2) }}</td>
@if($showGeneralFees)
    <td class="text-right">${{ number_format($row['service_fee'], 2) }}</td>
    <td class="text-right">${{ number_format($row['store_fee'], 2) }}</td>
@endif
@if($supportsMiscFee)<td class="text-center"><span class="misc-fee-value">¥{{ number_format($row['misc_fee_rmb'],2) }} / ${{ number_format($row['misc_fee_usd'],2) }}</span>@if($canEditMiscFee && !empty($row['operator_id']))<br><button type="button" class="btn btn-warning btn-xs misc-fee-button" data-toggle="modal" data-target="#miscFeeModal" data-operator-id="{{ $row['operator_id'] }}" data-operator-name="{{ $row['operator'] }}"><i class="fa fa-plus-circle"></i> 填写杂费</button>@endif</td><td class="text-right"><b>${{ number_format($row['total_cost_usd'],2) }}</b></td>@endif<td class="text-center roi">@if($row['roi_timezone_missing']??false)<span class="text-warning" title="账号 {{ $row['roi_timezone_account']??'—' }} 缺少时区">缺少账号时区</span>@else<span class="roi-tier {{ $row['roi_class'] }}">{{ $row['roi']!==null?number_format($row['roi'],2):'—' }}</span>@endif</td>
@if($generalFormula)
    <td class="text-right {{ $row['profit_rmb'] < 0 ? 'text-danger' : 'text-success' }}"><b>¥{{ number_format($row['profit_rmb'], 2) }}</b></td>
@endif
<td class="text-center"><button type="button" class="btn btn-info btn-xs detail-toggle" data-toggle="collapse" data-target="#fashion-operation-detail-{{ $loop->index }}"><i class="fa fa-eye"></i> {{ __('assistant.fashion_operation_report.view_details') }}</button></td><td class="text-center"><span class="submission-status {{ $row['submission_status'] }}">{{ $row['submission_label'] }}</span></td></tr>
<tr class="collapse report-detail-row" id="fashion-operation-detail-{{ $loop->index }}"><td colspan="{{ $showGeneralFees ? 14 : ($supportsMiscFee ? 12 : 10) }}"><div class="report-detail-card"><div class="report-detail-meta"><b>{{ $row['operator'] }}</b>　入职日期：{{ $row['hired_at']?:'—' }}　绑定店铺：{{ count($row['stores']) }} 家</div><div class="report-detail-stores">@foreach($row['stores'] as $store)<div class="report-detail-store"><b>{{ $store['name'] }}</b><span class="label label-info">{{ $store['site_builder'] }}</span><small>{{ $store['domain']?:'—' }}</small><strong>{{ $store['orders'] }} 单 · ${{ number_format($store['revenue'],2) }}</strong></div>@endforeach</div>@if($supportsMiscFee && $row['misc_fees']->isNotEmpty())<div class="misc-fee-history"><b>助理填写的杂费记录</b><div class="table-responsive"><table class="table table-bordered table-condensed"><thead><tr><th>日期</th><th>人民币</th><th>汇率</th><th>美元</th><th>备注</th>@if($canEditMiscFee)<th>{{ __('assistant.fashion_operation_report.columns.actions') }}</th>@endif</tr></thead><tbody>@foreach($row['misc_fees'] as $fee)<tr><td>{{ $fee->fee_date->format('Y-m-d') }}</td><td>¥{{ number_format((float)$fee->amount_rmb,2) }}</td><td>{{ number_format((float)$fee->exchange_rate,4) }}</td><td>${{ number_format((float)$fee->amount_usd,2) }}</td><td>{{ $fee->remark ?: '—' }}</td>@if($canEditMiscFee)<td><form method="post" action="{{ route('assistant.fashion-operation-reports.misc-fees.destroy',$fee) }}" onsubmit="return confirm('确认删除这条杂费记录？')">@csrf @method('DELETE')<button class="btn btn-danger btn-xs"><i class="fa fa-trash"></i> 删除</button></form></td>@endif</tr>@endforeach</tbody></table></div></div>@endif</div></td></tr>
@empty<tr><td colspan="{{ $showGeneralFees ? 14 : ($supportsMiscFee ? 12 : 10) }}" class="empty"><i class="fa fa-inbox fa-2x"></i><br>{{ __('assistant.fashion_operation_report.empty') }}</td></tr>@endforelse
</tbody><tfoot><tr><td class="total-label">{{ __('assistant.fashion_operation_report.total') }}</td><td class="text-right">{{ $summary['orders'] }}</td><td class="text-right">${{ number_format($summary['revenue'],2) }}</td><td class="text-right">{{ $summary['aov']!==null?'$'.number_format($summary['aov'],2):'—' }}</td><td></td><td class="text-right">${{ number_format($summary['ad_spend'],2) }}</td>
@if($showGeneralFees)
    <td class="text-right">${{ number_format($summary['service_fee'], 2) }}</td>
    <td class="text-right">${{ number_format($summary['store_fee'], 2) }}</td>
@endif
@if($supportsMiscFee)<td class="text-center">¥{{ number_format($summary['misc_fee_rmb'],2) }} / ${{ number_format($summary['misc_fee_usd'],2) }}</td><td class="text-right">${{ number_format($summary['total_cost_usd'],2) }}</td>@endif<td class="text-center roi"><span class="roi-tier {{ $summary['roi_class'] }}">{{ $summary['roi']!==null?number_format($summary['roi'],2):'—' }}</span></td>
@if($generalFormula)
    <td class="text-right {{ $summary['profit_rmb'] < 0 ? 'text-danger' : 'text-success' }}"><b>¥{{ number_format($summary['profit_rmb'], 2) }}</b></td>
@endif
<td></td><td></td></tr></tfoot></table></div></div>
@endif
</section>
@if($canEditMiscFee)
<div class="modal fade misc-fee-modal" id="miscFeeModal" tabindex="-1" role="dialog"><div class="modal-dialog" role="document"><form class="modal-content" method="post" action="{{ route('assistant.fashion-operation-reports.misc-fees.store') }}">@csrf
<input type="hidden" name="project_code" value="{{ $reportProject['code'] }}"><input type="hidden" name="operator_user_id" id="miscFeeOperatorId">
<div class="modal-header"><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button><h4 class="modal-title"><i class="fa fa-money"></i> 填写杂费 · <span id="miscFeeOperatorName"></span></h4></div>
<div class="modal-body"><div class="form-group"><label>杂费日期 *</label><input class="form-control" type="date" name="fee_date" value="{{ $filters['date_to'] }}" min="{{ $filters['date_from'] }}" max="{{ $filters['date_to'] }}" required></div><div class="form-group"><label>杂费金额（RMB）*</label><input class="form-control" id="miscFeeAmountRmb" type="number" name="amount_rmb" min="0.01" step="0.01" required placeholder="0.00"></div><div class="form-group"><label>备注</label><textarea class="form-control" name="remark" rows="3" maxlength="1000" placeholder="例如：谷歌邮箱、开户费、个人号等"></textarea></div><div class="exchange-preview">固定汇率：1 USD = ¥{{ number_format($miscExchangeRate,4) }}　预计折合：<b id="miscFeeUsdPreview">$0.00</b><br><small>同一运营、项目和日期再次保存时，将更新原记录，不会重复累计。</small></div></div>
<div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">取消</button><button type="submit" class="btn btn-warning"><i class="fa fa-save"></i> 保存杂费</button></div>
</form></div></div>
@endif
@if ($canImportLegacyPerformance)
<div class="modal fade legacy-import-modal" id="legacyPerformanceImportModal" tabindex="-1" role="dialog"><div class="modal-dialog" role="document"><div class="modal-content">
<form method="post" action="{{ route('assistant.fashion-operation-reports.import-legacy-performance') }}" enctype="multipart/form-data" onsubmit="this.querySelector('button[type=submit]').disabled=true">@csrf
<input type="hidden" name="project_code" value="danbao-general"><div class="modal-header"><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button><h4 class="modal-title"><i class="fa fa-upload"></i> {{ __('assistant.fashion_operation_report.legacy_import.title') }}</h4></div>
<div class="modal-body"><p class="legacy-import-help">{{ __('assistant.fashion_operation_report.legacy_import.instructions') }}</p><label class="legacy-import-dropzone" id="legacyPerformanceDropzone" for="legacyPerformanceFile"><span><i class="fa fa-cloud-upload"></i><strong>{{ __('assistant.fashion_operation_report.legacy_import.drop_file') }}</strong><small>{{ __('assistant.fashion_operation_report.legacy_import.file_formats') }}</small><span class="legacy-import-filename" id="legacyPerformanceFilename"></span></span></label><input class="legacy-import-file" id="legacyPerformanceFile" type="file" name="performance_excel" accept=".xlsx,.xls" required><a class="legacy-import-template" href="{{ route('assistant.fashion-operation-reports.legacy-performance-template') }}"><i class="fa fa-file-excel-o"></i> {{ __('assistant.fashion_operation_report.legacy_import.download_xlsx') }}</a>@error('performance_excel')<div class="text-danger">{{ $message }}</div>@enderror</div>
<div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">{{ __('assistant.fashion_store_analytics.cancel') }}</button><button type="submit" class="btn btn-success"><i class="fa fa-upload"></i> {{ __('assistant.fashion_operation_report.legacy_import.confirm') }}</button></div>
</form></div></div></div>
@endif
@endsection

@push('scripts')
<script>
(function(){
    var mode=document.getElementById('fashion-display-mode'),field=document.getElementById('fashion-timezone-field'),timezone=document.getElementById('fashion-timezone');
    if(!mode||!field||!timezone)return;
    function refresh(){var automatic=mode.value==='timezone_roi';field.hidden=automatic;timezone.disabled=automatic;}
    mode.addEventListener('change',refresh);refresh();
})();
</script>
@if ($useFashionTemplate)
    <script src="{{ asset('js/assistant-subscription-report-dates.js') }}?v=20261204-1"></script>
@endif
@if ($canImportLegacyPerformance && session('success'))
    <script>
        window.ErpAdminNotifier.notify({
            type: 'success',
            title: @js(__('assistant.shopify_analytics.messages.success_title')),
            message: @js(session('success'))
        });
    </script>
@elseif ($canImportLegacyPerformance && $errors->has('performance_excel'))
    <script>
        window.ErpAdminNotifier.notify({
            type: 'error',
            title: @js(__('assistant.shopify_analytics.messages.error_title')),
            message: @js($errors->first('performance_excel'))
        });
    </script>
@endif
<script src="{{ asset('js/assistant-filter-multiselect.js') }}?v=20261124-1"></script>
@if($canEditMiscFee)
<script>
$(function(){
    var modal=$('#miscFeeModal'),rate=@json($miscExchangeRate),amount=$('#miscFeeAmountRmb'),preview=$('#miscFeeUsdPreview');
    modal.on('show.bs.modal',function(event){var button=$(event.relatedTarget);$('#miscFeeOperatorId').val(button.data('operator-id'));$('#miscFeeOperatorName').text(button.data('operator-name')||'');amount.val('');preview.text('$0.00');});
    amount.on('input',function(){var value=Number(this.value||0);preview.text('$'+(rate>0?value/rate:0).toFixed(2));});
});
</script>
@endif
<script>
(function(){
    var input=document.getElementById('legacyPerformanceFile'),zone=document.getElementById('legacyPerformanceDropzone'),name=document.getElementById('legacyPerformanceFilename');
    if(!input||!zone||!name)return;
    function showFile(){name.textContent=input.files&&input.files[0]?@js(__('assistant.fashion_operation_report.legacy_import.selected_file'))+input.files[0].name:'';}
    input.addEventListener('change',showFile);
    ['dragenter','dragover'].forEach(function(eventName){zone.addEventListener(eventName,function(event){event.preventDefault();zone.classList.add('is-dragging');});});
    ['dragleave','drop'].forEach(function(eventName){zone.addEventListener(eventName,function(event){event.preventDefault();zone.classList.remove('is-dragging');});});
    zone.addEventListener('drop',function(event){if(!event.dataTransfer||!event.dataTransfer.files.length)return;var transfer=new DataTransfer();transfer.items.add(event.dataTransfer.files[0]);input.files=transfer.files;showFile();});
})();
</script>
<script>
$(function(){
    var mode=$('#fashion-display-mode');
    if(mode.length){
        var standard=$('#fashion-date-range').closest('.form-group');
        var personal=$('.personal-mode-setting');
        function refreshModeFields(){var active=mode.val()==='personal';standard.toggle(!active);personal.toggle(active);}
        mode.on('change',refreshModeFields);refreshModeFields();
        $('[data-dashboard-mode]').on('click',function(){
            var nextMode=$(this).data('dashboard-mode');
            if(!nextMode||mode.val()===nextMode)return;
            mode.val(nextMode);
            if(nextMode==='personal')$('.personal-range-select').trigger('change');
            $(this).closest('section.content').find('form.report-filter').trigger('submit');
        });
        $('.personal-range-select').on('change',function(){var select=this;if(select.value==='custom')return;var end=new Date(select.getAttribute('data-range-end')+'T00:00:00'),days=Number(select.value)||7,start=new Date(end);start.setDate(start.getDate()-days+1);function value(date){return date.getFullYear()+'-'+String(date.getMonth()+1).padStart(2,'0')+'-'+String(date.getDate()).padStart(2,'0');}select.form.querySelector('[name="date_from"]').value=value(start);select.form.querySelector('[name="date_to"]').value=value(end);});
    }
});
</script>
@unless($isPersonalMode)
@php
    $imageReportTitle = $reportProjectLabel.'运营报表';
    $imageTitle = $imageReportTitle;
    $imageFilename = $imageReportTitle.'_列表_'.$filters['date_from'].'_'.$filters['date_to'].'.png';
    $imageTeamMode = ($filters['display_mode'] ?? 'performance') === 'team';
    $imageRows = $rows->map(function (array $row, int $index) use ($imageTeamMode, $teamBands): array {
        $row['_team_band'] = $imageTeamMode ? (int) ($teamBands[$index] ?? 0) : null;
        return $row;
    })->reject(fn (array $row): bool => (! $usesTransactionAmount || (int) $row['order_count'] === 0)
        && abs((float) $row['revenue']) < 0.000001
        && abs((float) $row['ad_spend']) < 0.000001
        && (! $generalFormula || (abs((float) $row['misc_fee_rmb']) < 0.000001 && abs((float) $row['service_fee']) < 0.000001)))->values();
    $imageRevenue = (float) $imageRows->sum('revenue');
    $imageAdSpend = (float) $imageRows->sum('ad_spend');
    $imageMiscRmb = (float) $imageRows->sum('misc_fee_rmb');
    $imageMiscUsd = (float) $imageRows->sum('misc_fee_usd');
    $imageTotalCost = (float) $imageRows->sum('total_cost_usd');
    $imageOrders = (int) $imageRows->sum('order_count');
    $imageAov = $imageOrders > 0 ? $imageRevenue / $imageOrders : null;
    $imageRoi = ! ($isTimezoneRoiMode && $imageRows->contains('roi_timezone_missing', true)) && $imageAdSpend > 0 ? $imageRevenue / $imageAdSpend : null;
    $imageFilterSummary = '日期：'.$filters['date_from'].' 至 '.$filters['date_to']
        .'　时区：'.($isTimezoneRoiMode ? '按广告账号时区统计' : ($timezoneOptions[$filters['timezone']] ?? $filters['timezone']))
        .'　运营部门：'.($departmentOptions->whereIn('id',$filters['department_ids']??[])->pluck('name')->implode('、') ?: '全部')
        .'　运营人员：'.(($filters['operator'] ?? '') !== '' ? $filters['operator'] : '全部');
    $imageTotalSummary = '运营人数：'.$imageRows->count()
        .'　订单量：'.$imageOrders
        .'　总业绩：$'.number_format($imageRevenue, 2)
        .'　客单价：'.($imageAov !== null ? '$'.number_format($imageAov, 2) : '—')
        .'　广告费：$'.number_format($imageAdSpend, 2)
        .($supportsMiscFee ? '　杂费：¥'.number_format($imageMiscRmb, 2).' / $'.number_format($imageMiscUsd, 2) : '')
        .'　总 ROI：'.($imageRoi !== null ? number_format($imageRoi, 2) : '—');
    $imageTableTotal = [
        '合计',
        '',
        (string) $imageOrders,
        '$'.number_format($imageRevenue, 2),
        $imageAov !== null ? '$'.number_format($imageAov, 2) : '—',
        '',
        '$'.number_format($imageAdSpend, 2),
        $imageRoi !== null ? number_format($imageRoi, 2) : '—',
    ];
    if ($supportsMiscFee) {
        array_splice($imageTableTotal, 7, 0, ['¥'.number_format($imageMiscRmb, 2).' / $'.number_format($imageMiscUsd, 2), '$'.number_format($imageTotalCost, 2)]);
    }
    if ($showImageFees) {
        $serviceTotal = '$'.number_format($imageRows->sum('service_fee'), 2);
        $storeTotal = '$'.number_format($imageRows->sum('store_fee'), 2);
        $profitTotal = '¥'.number_format($imageRows->sum('profit_rmb'), 2);
        array_splice($imageTableTotal, 7, 0, [$serviceTotal, $storeTotal]);
        $imageTableTotal[] = $profitTotal;
        $imageTotalSummary .= "　服务费：{$serviceTotal}　店铺手续费：{$storeTotal}　毛利：{$profitTotal}";
    }
    if ($isDepartmentMode) {
        $imageRows = collect($departmentSummaryRows)->map(fn (array $row): array => [
            'project' => $reportProject['name'] ?? $reportProjectLabel,
            'department' => $row['department'], 'operator' => $row['department'],
            'order_count' => $row['order_count'], 'revenue' => $row['revenue'], 'aov' => $row['aov'],
            'ad_spend' => $row['ad_spend'], 'service_fee' => $row['service_fee'], 'store_fee' => $row['store_fee'],
            'misc_fee_rmb' => $row['misc_fee_rmb'], 'misc_fee_usd' => 0, 'total_cost_usd' => 0,
            'roi' => $row['roi'], 'profit_rmb' => $row['profit_rmb'],
            'media' => [['name' => $row['media'], 'spend' => $row['ad_spend']]],
        ])->values();
        $imageTitle = ($reportProject['name'] ?? $reportProjectLabel).'部门汇总';
        $imageFilename = $imageTitle.'_'.$filters['date_from'].'_'.$filters['date_to'].'.png';
        $imageTotalSummary = '部门数：'.$imageRows->count().'　订单量：'.$imageRows->sum('order_count').'　销售额：$'.number_format($imageRows->sum('revenue'), 2).'　广告费：$'.number_format($imageRows->sum('ad_spend'), 2).'　ROI：'.($imageRoi !== null ? number_format($imageRoi, 2) : '—');
        $imageTableTotal = ['合计', '', (string) $imageRows->sum('order_count'), '$'.number_format($imageRows->sum('revenue'), 2), $imageAov !== null ? '$'.number_format($imageAov, 2) : '—', '$'.number_format($imageRows->sum('ad_spend'), 2), '$'.number_format($imageRows->sum('service_fee'), 2), '$'.number_format($imageRows->sum('store_fee'), 2), '¥'.number_format($imageRows->sum('misc_fee_rmb'), 2), $imageRoi !== null ? number_format($imageRoi, 2) : '—', '¥'.number_format($imageRows->sum('profit_rmb'), 2)];
    }
@endphp
<script>
(function(){
    var button=document.getElementById('fashionReportImageDownload');
    if(!button)return;
    var rows=@json(collect($departmentSummaryRows ?? [])->values());
    var teamMode=@json($imageTeamMode);
    var supportsMiscFee=@json($supportsMiscFee);
    var filterSummary={{ Illuminate\Support\Js::from($imageFilterSummary) }};
    var totalSummary={{ Illuminate\Support\Js::from($imageTotalSummary) }};
    var imageTitle={{ Illuminate\Support\Js::from(($reportProject['name'] ?? $reportProjectLabel).'部门汇总') }};
    var imageFilename={{ Illuminate\Support\Js::from($imageFilename) }};
    var tableTotal={{ Illuminate\Support\Js::from($imageTableTotal) }};
    var departmentMode=true;
    imageFilename=imageTitle+'_'+{{ Illuminate\Support\Js::from(($filters['date_from'] ?? '').'_'.$filters['date_to']) }}+'.png';
    rows=rows.map(function(row){return Object.assign({},row,{project:imageTitle,media:row.media?[{name:row.media,spend:row.ad_spend}]:[] ,operator:row.department,profit_rmb:row.profit_rmb||0});});
    var departmentTotals=rows.reduce(function(total,row){total.orders+=Number(row.order_count||0);total.revenue+=Number(row.revenue||0);total.spend+=Number(row.ad_spend||0);total.service+=Number(row.service_fee||0);total.store+=Number(row.store_fee||0);total.misc+=Number(row.misc_fee_rmb||0);total.profit+=Number(row.profit_rmb||0);return total;},{orders:0,revenue:0,spend:0,service:0,store:0,misc:0,profit:0});
    tableTotal=['合计','—',String(departmentTotals.orders),money(departmentTotals.revenue),departmentTotals.orders?money(departmentTotals.revenue/departmentTotals.orders):'—',money(departmentTotals.spend),money(departmentTotals.service),money(departmentTotals.store),'¥'+departmentTotals.misc.toFixed(2),departmentTotals.spend?Number(departmentTotals.revenue/departmentTotals.spend).toFixed(2):'—','¥'+departmentTotals.profit.toFixed(2)];
    var headers=['运营部门','人名','订单量','总业绩($)','客单价($)','各媒体 / 广告费','广告费($)'];
    var widths=[180,145,110,150,130,420,140],padding=34,lineHeight=24;
    if(supportsMiscFee){headers.push('杂费(RMB / USD)','总成本($)');widths.push(190,140);}headers.push('总 ROI');widths.push(110);
    @if($showImageFees)
    headers.splice(6, 1, '实际广告费($)', '服务费($)', '店铺手续费($)');
    widths.splice(6, 1, 165, 140, 150);
    @endif
    var roiIndex=headers.length-1;
    @if($showImageFees)
    headers.push('毛利(¥)');
    widths.push(165);
    @endif
    @if($isDepartmentMode)
    headers=['项目名','媒体','部门','订单量','销售额($)','客单价($)','广告费($)','服务费($)','店铺手续费($)','杂费（RMB）','ROI','毛利（RMB）'];
    widths=[190,170,190,110,150,130,140,130,150,140,110,165];
    roiIndex=10;
    @endif
    headers=['项目名','媒体','团队','订单量','销售额($)','客单价($)','广告费($)','服务费($)','店铺手续费($)','杂费（RMB）','ROI','毛利（RMB）'];
    widths=[190,170,190,110,150,130,140,130,150,140,110,165];
    roiIndex=10;
    function money(value){return '$'+Number(value||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});}
    function valueRows(row){
        if(departmentMode){return [row.project||'—',row.media&&row.media.length?row.media[0].name:'—',row.department||'—',String(row.order_count||0),money(row.revenue),row.aov===null||row.aov===undefined?'—':money(row.aov),money(row.ad_spend),money(row.service_fee),money(row.store_fee),'¥'+Number(row.misc_fee_rmb||0).toFixed(2),row.roi===null||row.roi===undefined?'—':Number(row.roi).toFixed(2),'¥'+Number(row.profit_rmb||0).toFixed(2)];}
        var media=(row.media||[]).map(function(item){return (item.name||'未设置媒体')+'  '+money(item.spend);});
        var values=[row.department||'—',(row.operator||'—')+(row.is_resigned?'（离职）':''),String(row.order_count||0),money(row.revenue),row.aov===null||row.aov===undefined?'—':money(row.aov),media.length?media.join('\n'):'暂无已审核的广告费',money(row.ad_spend)];
    @if($showImageFees)
        values.push(money(row.service_fee), money(row.store_fee));
    @endif
        if(supportsMiscFee){values.push('¥'+Number(row.misc_fee_rmb||0).toFixed(2)+' / '+money(row.misc_fee_usd),money(row.total_cost_usd));}values.push(row.roi===null||row.roi===undefined?'—':Number(row.roi).toFixed(2));
        @if($showImageFees)
        values.push('¥'+Number(row.profit_rmb).toLocaleString('en-US',{minimumFractionDigits:2, maximumFractionDigits:2}));
        @endif
        return values;
    }
    function roiColors(value){var roi=Number(value);if(!Number.isFinite(roi))return null;if(roi>1.8)return {bg:'#d8eee2',fg:'#14532d'};if(roi>=1.6)return {bg:'#fff0b8',fg:'#8a6500'};if(roi>=1.4)return {bg:'#ffe0ad',fg:'#b45309'};if(roi>=1.2)return {bg:'#ffd2bd',fg:'#c2410c'};return {bg:'#f8c9c9',fg:'#8b1a1a'};}
    function wrap(ctx,text,maxWidth){
        var output=[];String(text==null?'':text).split('\n').forEach(function(paragraph){if(paragraph===''){output.push('');return;}var line='';Array.from(paragraph).forEach(function(char){var next=line+char;if(line&&ctx.measureText(next).width>maxWidth){output.push(line);line=char;}else line=next;});if(line)output.push(line);});return output.length?output:[''];
    }
    @if ($useSingleReportLayout)
        @include('portals.assistant.fashion-operation-reports.single-fashion-image')
    @endif
    button.addEventListener('click',function(){
        if(button.disabled)return;
        if(!rows.length){window.alert(@js(__('assistant.fashion_operation_report.no_image_data')));return;}
        button.disabled=true;var label=button.querySelector('span'),original=label.textContent;label.textContent=@js(__('assistant.fashion_operation_report.generating_image'));
        window.setTimeout(async function(){
            try{
                @if ($useSingleReportLayout)
                var canvas=drawSingleFashionReport();
                @else
                var measure=document.createElement('canvas').getContext('2d');measure.font='500 16px "Microsoft YaHei","PingFang SC",Arial,sans-serif';
                var prepared=rows.map(function(row,rowIndex){var cells=valueRows(row).map(function(text,index){return wrap(measure,text,widths[index]-18);});return {cells:cells,height:Math.max(52,Math.max.apply(null,cells.map(function(lines){return lines.length;}))*lineHeight+18),total:false,roi:row.roi,band:teamMode?Number(row._team_band||0):(rowIndex%2)};});
                var totalCells=tableTotal.map(function(text,index){return wrap(measure,text,widths[index]-18);});prepared.push({cells:totalCells,height:Math.max(58,Math.max.apply(null,totalCells.map(function(lines){return lines.length;}))*lineHeight+18),total:true,roi:@json($imageRoi)});
                var tableWidth=widths.reduce(function(total,width){return total+width;},0),headerTop=150,tableHeaderHeight=48,totalHeight=headerTop+tableHeaderHeight+prepared.reduce(function(total,row){return total+row.height;},0)+padding;
                var ratio=Math.min(2,30000/Math.max(tableWidth+padding*2,totalHeight)),canvas=document.createElement('canvas');canvas.width=Math.ceil((tableWidth+padding*2)*ratio);canvas.height=Math.ceil(totalHeight*ratio);
                var ctx=canvas.getContext('2d');ctx.scale(ratio,ratio);ctx.fillStyle='#f4f8fb';ctx.fillRect(0,0,tableWidth+padding*2,totalHeight);
                ctx.textBaseline='top';ctx.fillStyle='#173d5f';ctx.font='700 30px "Microsoft YaHei","PingFang SC",Arial,sans-serif';ctx.fillText(imageTitle,padding,22);
                ctx.fillStyle='#526f84';ctx.font='500 17px "Microsoft YaHei","PingFang SC",Arial,sans-serif';ctx.fillText(filterSummary,padding,67);
                ctx.fillStyle='#acd4e9';ctx.fillRect(padding,130,tableWidth,4);
                var x=padding;ctx.font='700 16px "Microsoft YaHei","PingFang SC",Arial,sans-serif';headers.forEach(function(header,index){ctx.fillStyle='#dcecf6';ctx.fillRect(x,headerTop,widths[index],tableHeaderHeight);ctx.strokeStyle='#b7ccd9';ctx.strokeRect(x+.5,headerTop+.5,widths[index]-1,tableHeaderHeight-1);ctx.fillStyle='#244f6d';ctx.textAlign='center';ctx.textBaseline='middle';ctx.fillText(header,x+widths[index]/2,headerTop+tableHeaderHeight/2);x+=widths[index];});
                var y=headerTop+tableHeaderHeight;prepared.forEach(function(row){x=padding;row.cells.forEach(function(lines,index){ctx.fillStyle=row.total?'#d9e9f3':(row.band===0?'#f1f7fb':'#fff6eb');ctx.fillRect(x,y,widths[index],row.height);ctx.strokeStyle=row.total?'#9fbccc':'#c4d5df';ctx.strokeRect(x+.5,y+.5,widths[index]-1,row.height-1);var tier=index===roiIndex?roiColors(row.roi):null;if(tier){ctx.fillStyle=tier.bg;ctx.fillRect(x+18,y+(row.height-30)/2,widths[index]-36,30);}ctx.fillStyle=tier?tier.fg:'#294b61';ctx.font=(row.total||index===1||index===2||index===3||index===roiIndex?'700 ':'500 ')+'16px "Microsoft YaHei","PingFang SC",Arial,sans-serif';ctx.textAlign=(index!==5)?'center':'left';ctx.textBaseline='top';var start=y+(row.height-lines.length*lineHeight)/2,tx=ctx.textAlign==='center'?x+widths[index]/2:x+9;lines.forEach(function(line,lineIndex){ctx.fillText(line,tx,start+lineIndex*lineHeight);});x+=widths[index];});y+=row.height;});
                @endif
                const link = document.createElement('a');
                link.download = imageFilename;
                @if ($isSingleGeneral)
                const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
                if (!blob) throw new Error('PNG export failed');
                link.href = URL.createObjectURL(blob);
                @else
                link.href = canvas.toDataURL('image/png');
                if (link.href === 'data:,') throw new Error('PNG export failed');
                @endif
                document.body.appendChild(link);
                try {
                    link.click();
                } finally {
                    link.remove();
                    if (link.protocol === 'blob:') setTimeout(() => URL.revokeObjectURL(link.href), 30000);
                }
            }catch(error){window.alert(@js(__('assistant.fashion_operation_report.image_failed')));if(window.console)console.error(error);}finally{button.disabled=false;label.textContent=original;}
        },30);
    });
})();
</script>
@endunless
@unless($isPersonalMode)
<script>
(function(){
    var button=document.getElementById('fashionDepartmentImageDownload');
    if(!button)return;
    var rows=@json(collect($departmentSummaryRows ?? [])->values());
    var title={{ Illuminate\Support\Js::from(($reportProjectLabel ?? '运营报表').'部门汇总') }};
    var dateText={{ Illuminate\Support\Js::from(($filters['date_from'] ?? '').' 至 '.($filters['date_to'] ?? '')) }};
    function money(v){return '$'+Number(v||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});}
    button.addEventListener('click',function(){
        if(!rows.length){window.alert('当前筛选范围暂无部门数据');return;}
        button.disabled=true;
        try{
            var headers=['项目名','媒体','团队','负责人','订单量','销售额','客单价','广告费','服务费','店铺手续费 USD','杂费 RMB','ROI','毛利'];
            var widths=[180,130,130,110,90,120,100,110,100,145,110,80,120], pad=24, headH=54, rowH=42, totalH=48;
            var total={orders:0,revenue:0,spend:0,service:0,store:0,misc:0,profit:0};
            var data=rows.map(function(r){
                total.orders+=Number(r.order_count||0); total.revenue+=Number(r.revenue||0); total.spend+=Number(r.ad_spend||0); total.service+=Number(r.service_fee||0); total.store+=Number(r.store_fee||0); total.misc+=Number(r.misc_fee_rmb||0); total.profit+=Number(r.profit_rmb||0);
                return [title,r.media||'合并媒体',r.department||'未分配部门',r.manager||r.operator||'—',String(r.order_count||0),money(r.revenue),r.aov==null?'—':money(r.aov),money(r.ad_spend),money(r.service_fee),money(r.store_fee),'¥'+Number(r.misc_fee_rmb||0).toFixed(2),r.roi==null?'—':Number(r.roi).toFixed(2),'¥'+Number(r.profit_rmb||0).toFixed(2)];
            });
            var avg=total.orders?total.revenue/total.orders:0, roi=total.spend+total.service?total.revenue/(total.spend+total.service):null;
            data.push(['汇总','—','—','—',String(total.orders),money(total.revenue),money(avg),money(total.spend),money(total.service),money(total.store),'¥'+total.misc.toFixed(2),roi==null?'—':roi.toFixed(2),'¥'+total.profit.toFixed(2)]);
            var width=widths.reduce(function(a,b){return a+b;},0), height=130+headH+data.length*rowH+totalH, ratio=Math.min(2,30000/Math.max(width+pad*2,height));
            var canvas=document.createElement('canvas'); canvas.width=Math.ceil((width+pad*2)*ratio); canvas.height=Math.ceil(height*ratio); var ctx=canvas.getContext('2d'); ctx.scale(ratio,ratio); ctx.fillStyle='#f4f8fb'; ctx.fillRect(0,0,width+pad*2,height);
            ctx.fillStyle='#173d5f';ctx.font='700 25px "Microsoft YaHei",Arial';ctx.textAlign='center';ctx.fillText(dateText+' | '+title,(width+pad*2)/2,32);ctx.font='500 16px "Microsoft YaHei",Arial';ctx.fillText('部门数据汇总', (width+pad*2)/2,62);ctx.textAlign='left';ctx.fillStyle='#acd4e9';ctx.fillRect(pad,88,width,3);
            var y=108,x=pad;ctx.font='700 14px "Microsoft YaHei",Arial';headers.forEach(function(h,i){ctx.fillStyle='#b9d8ea';ctx.fillRect(x,y,widths[i],headH);ctx.strokeStyle='#66889b';ctx.strokeRect(x+.5,y+.5,widths[i]-1,headH-1);ctx.fillStyle='#173d5f';ctx.textAlign='center';ctx.textBaseline='middle';ctx.fillText(h,x+widths[i]/2,y+headH/2);x+=widths[i];});
            y+=headH; data.forEach(function(row,ri){x=pad;var totalRow=ri===data.length-1;row.forEach(function(v,i){ctx.fillStyle=totalRow?'#c9e5b8':(ri%2?'#ffffff':'#edf5fa');ctx.fillRect(x,y,widths[i],rowH);ctx.strokeStyle='#9eb6c3';ctx.strokeRect(x+.5,y+.5,widths[i]-1,rowH-1);ctx.fillStyle='#233f52';ctx.font=(totalRow?'700 ':'500 ')+'13px "Microsoft YaHei",Arial';ctx.textAlign='center';ctx.fillText(String(v),x+widths[i]/2,y+rowH/2);x+=widths[i];});y+=rowH;});
            var link=document.createElement('a');link.download=title+'_'+dateText.replace(/\s+/g,'_')+'.png';link.href=canvas.toDataURL('image/png');document.body.appendChild(link);link.click();link.remove();
        }catch(error){window.alert('部门汇总图片生成失败');if(window.console)console.error(error);}finally{button.disabled=false;}
    });
})();
</script>
@endunless
@if($isPersonalMode)
<script>
(function($){
    var rows=@json($personalSummaryRows),supportsMiscFee=@json($supportsMiscFee),modal=$('#personalReportDetailModal'),title=$('#personalReportDetailTitle'),body=$('#personalReportDetailBody'),lossModal=$('#continuousLossModal'),lossBody=$('#continuousLossBody');
    function escapeHtml(value){return $('<div>').text(value==null?'':String(value)).html();}
    function money(value){return '$'+Number(value||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});}
    function buildProfitLineChart(days,width){
        days=Array.isArray(days)?days:[];
        if(!days.length)return '<div class="personal-profit-chart-card"><div class="personal-profit-chart-empty"><i class="fa fa-line-chart fa-2x"></i><br><br>暂无每日盈亏测算趋势（美元）</div></div>';
        var values=days.map(function(day){var value=Number(day.profit);return Number.isFinite(value)?value:0;});
        var chartWidth=Math.max(270,width),chartHeight=width<600?210:250,left=90,right=24,top=16,bottom=36,plotWidth=chartWidth-left-right,plotHeight=chartHeight-top-bottom;
        var minimum=Math.min.apply(null,values.concat([0])),maximum=Math.max.apply(null,values.concat([0]));
        var span=maximum-minimum,padding=span>0?span*.14:Math.max(Math.abs(maximum)*.14,1);minimum-=padding;maximum+=padding;span=maximum-minimum;
        function x(index){return left+(days.length===1?plotWidth/2:(plotWidth*index/(days.length-1)));}
        function y(value){return top+(maximum-value)/span*plotHeight;}
        var points=values.map(function(value,index){return x(index).toFixed(2)+','+y(value).toFixed(2);});
        var areaPoints=points.join(' ')+' '+x(days.length-1).toFixed(2)+','+y(0).toFixed(2)+' '+x(0).toFixed(2)+','+y(0).toFixed(2);
        var svg='<svg class="personal-profit-chart" viewBox="0 0 '+chartWidth+' '+chartHeight+'" role="img" aria-label="每日计算结果折线图"><defs><linearGradient id="personal-profit-area-gradient" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#66afd3" stop-opacity=".30"/><stop offset="100%" stop-color="#66afd3" stop-opacity=".03"/></linearGradient></defs>';
        for(var tick=0;tick<=4;tick++){var tickValue=maximum-span*tick/4,tickY=y(tickValue);svg+='<line class="chart-grid" x1="'+left+'" y1="'+tickY.toFixed(2)+'" x2="'+(chartWidth-right)+'" y2="'+tickY.toFixed(2)+'"/><text class="chart-axis-label" x="'+(left-10)+'" y="'+(tickY+4).toFixed(2)+'" text-anchor="end">'+escapeHtml(money(tickValue))+'</text>';}
        var zeroY=y(0);svg+='<line class="chart-zero" x1="'+left+'" y1="'+zeroY.toFixed(2)+'" x2="'+(chartWidth-right)+'" y2="'+zeroY.toFixed(2)+'"/><polygon class="chart-area" points="'+areaPoints+'"/><polyline class="chart-line" points="'+points.join(' ')+'"/>';
        var interval=Math.max(1,Math.ceil((days.length-1)*52/plotWidth));
        days.forEach(function(day,index){
            var value=values[index],pointClass=value>0?'is-profit':(value<0?'is-loss':'is-even'),pointX=x(index),pointY=y(value),date=escapeHtml(day.date||'');
            svg+='<circle class="chart-point '+pointClass+'" cx="'+pointX.toFixed(2)+'" cy="'+pointY.toFixed(2)+'" r="'+(plotWidth/days.length<12?2:4)+'"><title>'+date+'：'+escapeHtml(money(value))+'</title></circle>';
            if(index===days.length-1 || (index%interval===0 && x(days.length-1)-pointX>=48)){
                svg+='<text class="chart-date-label" x="'+pointX.toFixed(2)+'" y="'+(chartHeight-12)+'" text-anchor="middle">'+date.slice(5)+'</text>';
            }
        });
        svg+='</svg>';
        return '<div class="personal-profit-chart-card"><div class="personal-profit-chart-head"><div class="personal-profit-chart-title"><i class="fa fa-line-chart"></i>每日盈亏测算趋势（美元）</div><div class="personal-profit-chart-legend"><span class="is-profit">正收益</span><span class="is-loss">亏损</span></div></div><div class="personal-profit-chart-scroll">'+svg+'</div></div>';
    }
    function openPersonalDetail(row){
        title.text((row.operator||'')+' · {{ $filters['date_from'] }} 至 {{ $filters['date_to'] }} 每日数据');
        var html='<table class="table table-bordered table-hover"><thead><tr><th>日期</th><th>订单量</th><th>当天营业额($)</th><th>实际广告费($)</th><th>服务费($)</th><th>店铺手续费($)</th><th>毛利(¥)</th>'+(supportsMiscFee?'<th>杂费(RMB / USD)</th><th>总成本($)</th>':'')+'<th>ROI</th><th>盈亏测算($)</th><th>状态</th></tr></thead><tbody>';
        (row.days||[]).forEach(function(day){var status=day.profit_status==='profit'?'正收益':(day.profit_status==='loss'?'亏损':'持平');html+='<tr><td>'+escapeHtml(day.date)+'</td><td class="text-right">'+Number(day.order_count||0)+'</td><td class="text-right">'+money(day.revenue)+'</td><td class="text-right">'+money(day.ad_spend)+'</td><td class="text-right">'+money(day.service_fee)+'</td><td class="text-right">'+money(day.store_fee)+'</td><td class="text-right">¥'+Number(day.profit_rmb).toFixed(2)+'</td>'+(supportsMiscFee?'<td class="text-right">¥'+Number(day.misc_fee_rmb||0).toFixed(2)+' / '+money(day.misc_fee_usd)+'</td><td class="text-right">'+money(day.total_cost_usd)+'</td>':'')+'<td class="text-center">'+(day.roi==null?'—':Number(day.roi).toFixed(2))+'</td><td class="text-right '+escapeHtml(day.profit_status)+'">'+money(day.profit)+'</td><td class="text-center">'+status+'</td></tr>';});
        body.html('<div class="daily-grid">'+html+'</tbody></table></div><div class="daily-trend"></div>');
        var table=body.find('table')[0];
        var labels=Array.from(table.tHead.rows[0].cells,cell=>cell.textContent);
        for(const tr of table.tBodies[0].rows){
            Array.from(tr.cells).forEach((cell,index)=>cell.dataset.label=labels[index]);
            const gross=Number(row.days[tr.sectionRowIndex].profit_rmb);
            tr.cells[6].classList.add(gross<0?'loss':gross>0?'profit':'even');
            tr.lastElementChild.classList.add(row.days[tr.sectionRowIndex].profit_status);
        }
        const trend=body.find('.daily-trend')[0];
        let lastWidth=0;
        function drawTrend(){
            if(!trend.clientWidth || lastWidth===trend.clientWidth)return;
            lastWidth=trend.clientWidth;
            trend.innerHTML=buildProfitLineChart(row.days,lastWidth-38);
        }
        modal.one('shown.bs.modal',function(){
            body.scrollTop(0);
            drawTrend();
            if(window.ResizeObserver){
                const observer=new ResizeObserver(drawTrend);
                observer.observe(trend);
                modal.one('hidden.bs.modal',()=>observer.disconnect());
            }
        });
        modal.modal('show');
    }
    $(document).on('click','.personal-detail-trigger',function(){
        var row=rows[Number(this.getAttribute('data-personal-index'))];if(!row)return;
        if(this.getAttribute('data-from-loss')==='1'){
            lossModal.one('hidden.bs.modal',function(){openPersonalDetail(row);});
            lossModal.modal('hide');
            return;
        }
        openPersonalDetail(row);
    });
    $('#continuousLossPeople').on('click',function(){
        var losses=rows.filter(function(row){return !!row.continuous_loss;});
        if(!losses.length){lossBody.html('<p class="text-muted" style="margin:0">当前筛选范围没有连续亏损的人员。</p>');lossModal.modal('show');return;}
        var html='<table class="table table-bordered table-hover"><thead><tr><th>运营部门</th><th>人员</th><th>筛选期间营业额($)</th><th>实际广告费($)</th><th>服务费($)</th><th>店铺手续费($)</th><th>毛利(¥)</th><th>盈亏测算($)</th></tr></thead><tbody>';
        losses.forEach(function(row){var index=rows.indexOf(row),lossClass=row.continuous_loss_14?'continuous-loss-14':'continuous-loss-7';html+='<tr><td>'+escapeHtml(row.department)+'</td><td><button type="button" class="btn btn-link btn-xs '+lossClass+' personal-detail-trigger" data-personal-index="'+index+'" data-from-loss="1"><i class="fa fa-eye"></i> <b>'+escapeHtml(row.operator)+'</b></button></td><td class="text-right">'+money(row.revenue)+'</td><td class="text-right">'+money(row.ad_spend)+'</td><td class="text-right">'+money(row.service_fee)+'</td><td class="text-right">'+money(row.store_fee)+'</td><td class="text-right">¥'+Number(row.profit_rmb).toFixed(2)+'</td><td class="text-right text-red">'+money(row.profit)+'</td></tr>';});
        lossBody.html(html+'</tbody></table>');lossModal.modal('show');
    });
})(jQuery);
</script>
@endif
@endpush

@include('portals.partials.report-calculations', ['calculationConfig' => ['kind'=>'fashion-dashboard', 'formula'=>$generalFormula, 'misc'=>$supportsMiscFee, 'transaction'=>$usesTransactionAmount, 'coefficient'=>$filters['profit_coefficient'] ?? null]])
