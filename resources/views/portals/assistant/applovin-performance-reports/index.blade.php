@extends('portal.layout')
@section('page_title','订阅 AppLovin 业绩报表')
@push('styles')
<style>
.ap-filter-card{overflow:visible!important}
.report-image-download{border-radius:6px}.report-image-download i{margin-right:5px}.report-image-download[disabled]{opacity:.65}
.ap-card{border:0;border-radius:12px;box-shadow:0 5px 18px rgba(31,67,98,.09);overflow:hidden}.ap-filter{display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap}.ap-filter .form-group{margin:0}.ap-filter .form-control{min-width:145px}.ap-kpis{display:grid;grid-template-columns:repeat(6,1fr);gap:12px;margin-bottom:16px}.ap-kpi{padding:15px 17px;background:#fff;border-left:4px solid #3498db;border-radius:9px;box-shadow:0 3px 12px rgba(31,67,98,.08)}.ap-kpi span{display:block;color:#778b9b;font-size:12px}.ap-kpi strong{display:block;margin-top:5px;color:#153e5d;font-size:21px}.ap-table th{background:#dceef8;color:#224e6c;text-align:center;white-space:nowrap}.ap-table td{vertical-align:middle!important}.ap-main-table{width:100%;min-width:2200px;table-layout:fixed}.ap-main-table td{padding:9px 7px!important}.ap-domain-cell{overflow-wrap:anywhere;line-height:1.35}.ap-account-number{overflow-wrap:anywhere;color:#315f7a}.money{text-align:right;font-weight:700}.roi{color:#078957}.spend-tier-danger{color:#d73925!important;background:#fff0ee!important}.spend-tier-high{color:#e67e00!important;background:#fff4dc!important}.spend-tier-medium{color:#8a6d00!important;background:#fffbdc!important}.spend-tier-low{color:#16845b!important;background:#eaf8f1!important}.ap-list-pagination{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 18px;background:linear-gradient(180deg,#fbfdfe,#f3f8fb);border-top:1px solid #dce7ee}.ap-list-pagination-info{color:#6b8293;font-size:13px}.ap-list-pagination-info strong{color:#235b7d}.ap-list-pages,.ap-detail-pages{display:flex;align-items:center;gap:5px}.ap-list-pages a,.ap-list-pages span{min-width:35px;height:34px;padding:7px 10px;text-align:center;border:1px solid #d5e3ec;border-radius:7px;background:#fff;color:#39789e}.ap-list-pages .active{background:#318ac0;border-color:#318ac0;color:#fff}.ap-list-pages .disabled{background:#f1f5f7;color:#a9b7c0}.ap-detail-pagination{display:flex;align-items:center;justify-content:space-between;gap:12px;padding-top:12px}.ap-detail-pages .active{background:#3c8dbc;color:#fff;border-color:#367fa9}@media(max-width:1500px){.ap-kpis{grid-template-columns:repeat(4,1fr)}}@media(max-width:900px){.ap-kpis{grid-template-columns:repeat(2,1fr)}.ap-list-pagination{align-items:flex-start;flex-direction:column}}
.ap-main-table .ap-total-row td{padding:11px 7px!important;background:#d7e9f3!important;border-color:#b5cedd!important;color:#173f5d;font-weight:700}.ap-main-table .ap-total-row .total-label{text-align:center;font-size:15px}.ap-check-filter{height:34px;display:flex;align-items:center;gap:7px;margin:0;padding:6px 11px;border:1px solid #d2dee6;border-radius:5px;background:#f8fbfd;color:#496b80;font-weight:400}.ap-check-filter input{margin:0}
.ap-main-table{min-width:2600px;table-layout:auto}.ap-main-table th,.ap-main-table td{white-space:nowrap}.ap-main-table th:nth-child(1){min-width:105px}.ap-main-table th:nth-child(4){min-width:135px}.ap-main-table th:nth-child(13){min-width:125px}.ap-main-table th:nth-child(n+14):nth-child(-n+18){min-width:155px}.ap-main-table th:nth-child(19){min-width:90px}
.team-position{display:inline-block;margin-left:5px;padding:2px 6px;border-radius:9px;background:#dcecf6;color:#276589;font-size:11px}.team-position.manager{background:#d8eee2;color:#14532d}
.report-sort-link{display:inline-flex;align-items:center;justify-content:center;gap:7px;color:#224e6c;font-weight:700}.report-sort-link:hover,.report-sort-link:focus{color:#1383bd;text-decoration:none}.report-sort-icon{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;border-radius:3px;background:#2d91c5;color:#fff;box-shadow:0 1px 2px rgba(23,72,102,.2)}.report-sort-link.active .report-sort-icon{background:#1679ad}.report-sort-icon .fa{font-size:13px}
.gift-amount-button{border:0;background:transparent;padding:2px 4px;color:#16845b;font-weight:700;text-decoration:underline;text-decoration-style:dashed;text-underline-offset:3px}.gift-amount-button:hover,.gift-amount-button:focus{color:#0d6f4a;outline:0}.gift-modal-subtitle{margin:6px 0 0}.gift-formula-note{padding:13px 15px;margin-bottom:14px;border-left:4px solid #3498db;border-radius:6px;background:#f2f8fc;color:#31566d;line-height:1.7}.gift-formula-note small{display:block;color:#708696}.gift-calculation-card{margin-bottom:12px;padding:14px;border:1px solid #d9e5ec;border-radius:8px;background:#fff}.gift-calculation-head{display:flex;justify-content:space-between;gap:12px;padding-bottom:9px;margin-bottom:10px;border-bottom:1px solid #e7eef3;color:#31566d}.gift-calculation-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}.gift-calculation-grid>div{padding:9px 10px;border-radius:6px;background:#f7fafc}.gift-calculation-grid span{display:block;color:#768b99;font-size:12px}.gift-calculation-grid b{display:block;margin-top:3px;color:#24445c}.gift-substitution{padding:10px 11px;margin-top:10px;border-radius:5px;background:#f8f8f8;line-height:1.55;overflow-wrap:anywhere}.gift-calculation-total{text-align:right;padding:11px 14px;border-radius:6px;background:#eaf8f1;color:#166443;font-size:15px}.gift-calculation-total strong{font-size:18px}@media(max-width:767px){.gift-calculation-grid{grid-template-columns:1fr 1fr}.gift-calculation-head{flex-direction:column}}
.ap-column-toolbar{position:relative;z-index:20;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 16px;border-bottom:1px solid #dce7ee;background:#f8fbfd}.ap-column-toolbar-info{display:flex;align-items:center;gap:8px;color:#315f7a}.ap-column-toolbar-info small{color:#7b909f}.ap-column-toggle{border-color:#b9d4e5!important;background:#fff!important;color:#267ba8!important}.ap-column-menu{right:0;left:auto;width:420px;max-width:calc(100vw - 50px);padding:0;border:1px solid #c9dce8;border-radius:8px;box-shadow:0 10px 30px rgba(31,67,98,.18)}.ap-column-menu-head,.ap-column-menu-foot{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:10px 12px;background:#f5f9fc}.ap-column-menu-head{border-bottom:1px solid #dce7ee}.ap-column-menu-foot{justify-content:flex-start;border-top:1px solid #dce7ee}.ap-column-menu-head strong{color:#244f69}.ap-column-menu-actions{display:flex;gap:4px}.ap-column-menu-actions button,.ap-column-menu-foot button{padding:5px 8px;border:0;border-radius:4px;background:transparent;color:#2188be;font-size:12px}.ap-column-menu-actions button:hover,.ap-column-menu-foot button:hover{background:#e8f4fa}.ap-column-options{display:grid;grid-template-columns:1fr 1fr;gap:2px 8px;max-height:330px;padding:9px;overflow:auto}.ap-column-option{display:flex;align-items:center;gap:8px;margin:0;padding:8px;border-radius:5px;color:#365b72;font-weight:400;cursor:pointer}.ap-column-option:hover{background:#edf7fc}.ap-column-option input{margin:0;accent-color:#238bc1}.ap-columns-customized{width:100%!important;min-width:0!important;table-layout:fixed!important}.ap-columns-customized th,.ap-columns-customized td{min-width:0!important;white-space:normal!important;overflow-wrap:anywhere}.ap-columns-customized th{padding:9px 5px!important;font-size:11px;line-height:1.35}.ap-columns-customized td{padding:8px 5px!important;font-size:12px}.ap-column-hidden{display:none!important}@media(max-width:767px){.ap-column-toolbar{align-items:flex-start;flex-direction:column}.ap-column-menu{right:auto;left:0;width:340px}.ap-column-options{grid-template-columns:1fr}}
</style>
<link rel="stylesheet" href="{{ asset('css/assistant-applovin-list-template.css') }}?v=20261124-3">
@endpush
@section('content')
<section class="content-header"><h1>订阅 AppLovin 业绩报表 <small>按日期范围统计订阅运营系统已绑定店铺的首单业绩</small></h1></section>
<section class="content applovin-list-template">
<div class="box ap-card ap-filter-card"><div class="box-body"><form method="get" class="ap-filter">
    <input type="hidden" name="sort_by" value="{{$sortBy}}"><input type="hidden" name="sort_direction" value="{{$sortDirection}}">
    <div class="form-group"><label>时间范围</label><select class="form-control" name="date_range" id="ap-date-range"><option value="custom" @selected($dateRange==='custom')>自定义时间</option><option value="yesterday" @selected($dateRange==='yesterday')>昨天</option><option value="last_3" @selected($dateRange==='last_3')>近 3 天</option><option value="last_7" @selected($dateRange==='last_7')>过去 7 天</option><option value="last_15" @selected($dateRange==='last_15')>近 15 天</option><option value="last_30" @selected($dateRange==='last_30')>近 30 天</option><option value="last_60" @selected($dateRange==='last_60')>近 60 天</option><option value="last_90" @selected($dateRange==='last_90')>近 90 天</option><option value="last_6_months" @selected($dateRange==='last_6_months')>近半年</option><option value="last_year" @selected($dateRange==='last_year')>近一年</option></select></div>
    <div class="form-group ap-custom-date"><label>开始日期</label><input type="date" class="form-control" name="date_from" value="{{$dateFrom}}"></div>
    <div class="form-group ap-custom-date"><label>结束日期</label><input type="date" class="form-control" name="date_to" value="{{$dateTo}}"></div>
    <div class="form-group" id="ap-timezone-field" @if($isAccountTimezoneMode) hidden @endif><label>统计时区</label><select class="form-control" id="ap-timezone" name="timezone" @disabled($isAccountTimezoneMode)>@foreach($timezoneOptions as $value=>$label)<option value="{{$value}}" @selected($timezone===$value)>{{$label}}</option>@endforeach</select></div>
    @include('portals.assistant.partials.operation-department-multi-filter',['departments'=>$departmentOptions,'selectedIds'=>$selectedDepartmentIds,'inputName'=>'department_ids','label'=>'运营部门'])
    <div class="form-group"><label>运营人员</label><input class="form-control" name="operator" value="{{$operator}}" placeholder="输入姓名"></div>
    @if($isDashboard)
        <div class="form-group"><label>在职状态</label>
            <select class="form-control" name="exclude_resigned">
                <option value="1" @selected($excludeResigned)>排除离职人员</option>
                <option value="0" @selected(!$excludeResigned)>全部人员（含离职）</option>
            </select>
        </div>
    @endif
    <div class="form-group"><label>数据模式</label><select class="form-control" id="ap-data-mode" name="display_mode"><option value="performance" @selected($selectedDataMode==='performance')>业绩模式</option><option value="team" @selected($selectedDataMode==='team')>团队模式</option><option value="account_timezone" @selected($selectedDataMode==='account_timezone')>账号时区模式</option></select></div>
    <div class="form-group applovin-domain-filter"><label>店铺域名</label><select class="form-control" name="store_domain" data-filter-multiselect data-placeholder="全部店铺" data-search-placeholder="搜索店铺域名" data-no-results="没有找到匹配的店铺域名"><option value="">全部店铺</option>@foreach($domainOptions as $domain)<option value="{{$domain}}" @selected($selectedStoreDomain===$domain)>{{$domain}}</option>@endforeach</select></div>
    <div class="form-group"><label>账号编号</label><input class="form-control" name="account_number" value="{{$selectedAccountNumber}}" placeholder="输入账号编号搜索"></div>
    <div class="form-group"><label>是否有礼金</label><select class="form-control" name="gift_status"><option value="">全部</option><option value="yes" @selected($selectedGiftStatus==='yes')>有礼金</option><option value="no" @selected($selectedGiftStatus==='no')>无礼金</option></select></div>
    <div class="form-group"><label>该项目历史总消耗</label><select class="form-control" name="consumption_range" id="ap-consumption-range"><option value="" @selected($selectedConsumptionRange==='')>全部</option><option value="lt_5000" @selected($selectedConsumptionRange==='lt_5000')>小于 $5,000</option><option value="5000_10000" @selected($selectedConsumptionRange==='5000_10000')>$5,000 - $10,000</option><option value="gt_10000" @selected($selectedConsumptionRange==='gt_10000')>大于 $10,000</option><option value="custom" @selected($selectedConsumptionRange==='custom')>自定义</option></select></div>
    <div class="form-group ap-consumption-custom-field"><label>自定义最低消耗($)</label><input type="number" min="0" step="0.01" class="form-control" name="consumption_custom" value="{{$consumptionCustom}}" placeholder="最低消耗金额"></div>
    <div class="form-group ap-consumption-custom-field"><label>自定义最高消耗($)</label><input type="number" min="0" step="0.01" class="form-control" name="consumption_custom_max" value="{{$consumptionCustomMax}}" placeholder="最高消耗金额"></div>
    <button class="btn btn-primary"><i class="fa fa-search"></i> 查询</button><a class="btn btn-default" href="{{route($performanceResetRoute)}}">重置</a><button type="button" class="btn btn-info btn-sm report-image-download" id="apReportImageDownload"><i class="fa fa-download"></i> <span>下载列表图片</span></button>
</form></div></div>
@if($isAccountTimezoneMode)<div class="alert alert-info"><i class="fa fa-clock-o"></i> 按每个日期、运营和店铺中实际花费最高的 AppLovin 账号时区统计业绩；缺少时区时保留广告费，ROI 暂不计算。</div>@endif
<div class="ap-kpis">
    <div class="ap-kpi"><span>绑定店铺数</span><strong>{{$totals['stores']}}</strong></div>
    <div class="ap-kpi"><span>首单订阅单量</span><strong>{{$totals['subscription_orders']}} 单</strong></div>
    <div class="ap-kpi"><span>首单订阅率</span><strong>{{$totals['subscription_rate']!==null?number_format($totals['subscription_rate']*100,2).'%':'—'}}</strong></div>
    <div class="ap-kpi"><span>首单订阅营业额</span><strong>${{number_format($totals['subscription_revenue'],2)}}</strong></div>
    <div class="ap-kpi"><span>首单总单量</span><strong>{{$totals['orders']}} 单</strong></div>
    <div class="ap-kpi"><span>首单总营业额</span><strong>${{number_format($totals['revenue'],2)}}</strong></div>
    <div class="ap-kpi"><span>AppLovin广告费</span><strong>${{number_format($totals['ad_spend'],2)}}</strong></div>
    <div class="ap-kpi"><span>首单 ROI</span><strong>{{$totals['roi']!==null?number_format($totals['roi'],2):'—'}}</strong></div>
    <div class="ap-kpi"><span>历史总消耗</span><strong>${{number_format($totals['global_total_consumption'],2)}}</strong></div>
    <div class="ap-kpi"><span>该项目历史总消耗</span><strong>${{number_format($totals['total_consumption'],2)}}</strong></div>
    <div class="ap-kpi"><span>扣减赠金后消耗</span><strong>${{number_format($totals['deducted_consumption'],2)}}</strong></div>
    <div class="ap-kpi"><span>该项目历史总业绩</span><strong>${{number_format($totals['historical_revenue'],2)}}</strong></div>
    <div class="ap-kpi"><span>预估总 ROI</span><strong>{{$totals['estimated_total_roi']!==null?number_format($totals['estimated_total_roi'],2):'—'}}</strong></div>
</div>
<div class="box ap-card"><div class="ap-column-toolbar"><div class="ap-column-toolbar-info"><i class="fa fa-columns"></i><strong>列表显示字段</strong><small id="apColumnSummary"></small></div><div class="dropdown"><button type="button" class="btn btn-default btn-sm dropdown-toggle ap-column-toggle" data-toggle="dropdown"><i class="fa fa-sliders"></i> 自定义显示列 <span class="caret"></span></button><div class="dropdown-menu ap-column-menu" id="apColumnMenu"><div class="ap-column-menu-head"><strong>选择需要显示的标题</strong><div class="ap-column-menu-actions"><button type="button" data-column-action="all">全选</button><button type="button" data-column-action="core">核心字段</button></div></div><div class="ap-column-options" id="apColumnOptions"></div><div class="ap-column-menu-foot"><button type="button" data-column-action="default"><i class="fa fa-refresh"></i> 恢复默认显示</button></div></div></div></div><div class="table-responsive"><table class="table table-bordered table-hover ap-table ap-main-table applovin-data-table" id="apPerformanceTable"><thead><tr><th>日期</th><th>运营部门</th><th>运营人员</th><th>绑定店铺域名</th><th>@include('portals.assistant.partials.report-numeric-sort-link',['sortKey'=>'first_subscription_orders','label'=>'首单订阅单量'])</th><th>@include('portals.assistant.partials.report-numeric-sort-link',['sortKey'=>'subscription_rate','label'=>'首单订阅率'])</th><th>@include('portals.assistant.partials.report-numeric-sort-link',['sortKey'=>'first_subscription_revenue','label'=>'首单订阅营业额($)'])</th><th>@include('portals.assistant.partials.report-numeric-sort-link',['sortKey'=>'first_orders','label'=>'首单总单量'])</th><th>@include('portals.assistant.partials.report-numeric-sort-link',['sortKey'=>'first_revenue','label'=>'首单总营业额($)'])</th><th>@include('portals.assistant.partials.report-numeric-sort-link',['sortKey'=>'ad_spend','label'=>'广告费($)'])</th><th>@include('portals.assistant.partials.report-numeric-sort-link',['sortKey'=>'roi','label'=>'首单 ROI'])</th><th>是否有礼金</th><th>账号编号</th><th title="换人或换项目前该账号已产生的累计消耗">@include('portals.assistant.partials.report-numeric-sort-link',['sortKey'=>'pre_takeover_consumption','label'=>'接手前消耗($)'])</th><th>@include('portals.assistant.partials.report-numeric-sort-link',['sortKey'=>'global_total_consumption','label'=>'历史总消耗($)'])</th><th>@include('portals.assistant.partials.report-numeric-sort-link',['sortKey'=>'total_consumption','label'=>'该项目历史总消耗($)'])</th><th>@include('portals.assistant.partials.report-numeric-sort-link',['sortKey'=>'deducted_consumption','label'=>'扣减赠金后消耗($)'])</th><th>@include('portals.assistant.partials.report-numeric-sort-link',['sortKey'=>'historical_revenue','label'=>'该项目历史总业绩($)'])</th><th>@include('portals.assistant.partials.report-numeric-sort-link',['sortKey'=>'estimated_total_roi','label'=>'预估总 ROI'])</th><th>操作</th></tr></thead><tbody>
@forelse($rows as $row)
@php
    $consumptionClass = $row['total_consumption'] > 10000
        ? 'spend-tier-danger'
        : ($row['total_consumption'] >= 5000
            ? 'spend-tier-high'
            : ($row['total_consumption'] >= 3000 ? 'spend-tier-medium' : 'spend-tier-low'));
@endphp
<tr><td>{{$row['date_label']}}</td><td>{{$row['department']}}</td><td><b>{{$row['operator']}}</b>@if($displayMode==='team')<span class="team-position {{$row['team_position']==='manager'?'manager':''}}">{{$row['team_position']==='manager'?'负责人':($row['team_position']==='deputy'?'副主管':'组员')}}</span>@endif</td><td class="ap-domain-cell">{{$row['store_domain']}}</td><td class="money">{{$row['first_subscription_orders']}}</td><td class="money">{{$row['subscription_rate']!==null?number_format($row['subscription_rate']*100,2).'%':'—'}}</td><td class="money">{{number_format($row['first_subscription_revenue'],2)}}</td><td class="money">{{$row['first_orders']}}</td><td class="money">{{number_format($row['first_revenue'],2)}}</td><td class="money">{{number_format($row['ad_spend'],2)}}</td><td class="money roi">{{$row['roi']!==null?number_format($row['roi'],2):'—'}}</td><td class="text-center">@if($row['gift_status']==='available')<span class="label label-success">有礼金</span>@elseif($row['gift_status']==='pending_upload')<span class="label label-warning">未上传礼金图</span>@else<span class="text-muted">未达 $5,000</span>@endif</td><td class="ap-account-number">{{$row['account_numbers']?:'—'}}</td><td class="money">{{number_format($row['pre_takeover_consumption'],2)}}</td><td class="money">{{number_format($row['global_total_consumption'],2)}}</td><td class="money {{$consumptionClass}}">{{number_format($row['total_consumption'],2)}}</td><td class="money"><button type="button" class="gift-amount-button" data-toggle="modal" data-target="#ap-gift-{{$rows->currentPage()}}-{{$loop->index}}" title="点击查看计算公式">${{number_format($row['deducted_consumption'],2)}}</button>@if($row['all_gift_deducted'])<br><small class="text-success">全部由赠金抵扣</small>@endif</td><td class="money">{{number_format($row['historical_revenue'],2)}}</td><td class="money roi">@if($row['all_gift_deducted'])<span class="text-muted" title="扣减赠金后消耗为 0，无法计算预估总 ROI">—</span>@else{{$row['estimated_total_roi']!==null?number_format($row['estimated_total_roi'],2):'—'}}@endif</td><td class="text-center"><button type="button" class="btn btn-info btn-xs" data-toggle="modal" data-target="#ap-detail-{{$rows->currentPage()}}-{{$loop->index}}"><i class="fa fa-eye"></i> 查看明细</button></td></tr>
@empty<tr class="ap-empty-row"><td colspan="20" class="text-center text-muted applovin-empty">暂无符合筛选条件的 AppLovin 业绩数据</td></tr>@endforelse
@if($rows->total()>0)<tr class="ap-total-row"><td class="total-label" colspan="4">合计</td><td class="money">{{$totals['subscription_orders']}}</td><td></td><td class="money">{{number_format($totals['subscription_revenue'],2)}}</td><td class="money">{{$totals['orders']}}</td><td class="money">{{number_format($totals['revenue'],2)}}</td><td class="money">{{number_format($totals['ad_spend'],2)}}</td><td class="money roi">{{$totals['roi']!==null?number_format($totals['roi'],2):'—'}}</td><td></td><td></td><td class="money">{{number_format($totals['pre_takeover_consumption'],2)}}</td><td class="money">{{number_format($totals['global_total_consumption'],2)}}</td><td class="money">{{number_format($totals['total_consumption'],2)}}</td><td class="money">{{number_format($totals['deducted_consumption'],2)}}</td><td class="money">{{number_format($totals['historical_revenue'],2)}}</td><td class="money roi">{{$totals['estimated_total_roi']!==null?number_format($totals['estimated_total_roi'],2):'—'}}</td><td></td></tr>@endif
</tbody></table></div>@include('portals.assistant.partials.advertising-template-pagination', ['paginator' => $rows, 'unit' => '条'])</div>
@foreach($rows as $row)
@include('portals.assistant.partials.applovin-gift-calculation-modal',['modalId'=>'ap-gift-'.$rows->currentPage().'-'.$loop->index,'row'=>$row])
<div class="modal fade ap-detail-modal" id="ap-detail-{{$rows->currentPage()}}-{{$loop->index}}" tabindex="-1" role="dialog"><div class="modal-dialog modal-lg" role="document"><div class="modal-content"><div class="modal-header"><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button><h4 class="modal-title">AppLovin业绩明细</h4><p class="text-muted" style="margin:6px 0 0">{{$row['operator']}} · {{$row['store_domain']}}</p></div><div class="modal-body"><div class="table-responsive"><table class="table table-bordered table-striped ap-table"><thead><tr><th>日期</th><th>首单订阅单量</th><th>首单订阅率</th><th>首单订阅营业额($)</th><th>首单总单量</th><th>首单总营业额($)</th><th>广告费($)</th><th>首单 ROI</th><th>账号编号</th><th>该项目历史总消耗($)</th></tr></thead><tbody>@foreach($row['details'] as $detail)
@php
    $detailConsumptionClass = $detail['total_consumption'] > 10000
        ? 'spend-tier-danger'
        : ($detail['total_consumption'] >= 5000
            ? 'spend-tier-high'
            : ($detail['total_consumption'] >= 3000 ? 'spend-tier-medium' : 'spend-tier-low'));
@endphp
<tr class="ap-detail-row"><td>{{$detail['date']}}</td><td class="money">{{$detail['first_subscription_orders']}}</td><td class="money">{{$detail['subscription_rate']!==null?number_format($detail['subscription_rate']*100,2).'%':'—'}}</td><td class="money">{{number_format($detail['first_subscription_revenue'],2)}}</td><td class="money">{{$detail['first_orders']}}</td><td class="money">{{number_format($detail['first_revenue'],2)}}</td><td class="money">{{number_format($detail['ad_spend'],2)}}</td><td class="money roi">{{$detail['roi']!==null?number_format($detail['roi'],2):'—'}}</td><td class="ap-account-number">{{$detail['account_numbers']?:'—'}}</td><td class="money {{$detailConsumptionClass}}">{{number_format($detail['total_consumption'],2)}}</td></tr>@endforeach</tbody></table></div><div class="ap-detail-pagination"><span class="ap-detail-summary text-muted"></span><div class="ap-detail-pages"></div></div></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">关闭</button></div></div></div></div>
@endforeach
</section>
@endsection
@push('scripts')
<script>(function(){var mode=document.getElementById('ap-data-mode'),field=document.getElementById('ap-timezone-field'),timezone=document.getElementById('ap-timezone');if(!mode||!field||!timezone)return;function refresh(){var automatic=mode.value==='account_timezone';field.hidden=automatic;timezone.disabled=automatic;}mode.addEventListener('change',refresh);refresh();})();</script>
<script src="{{ asset('js/assistant-filter-multiselect.js') }}?v=20261124-2"></script>
<script src="{{ asset('js/report-table-image-export.js') }}?v=20261111-2"></script>
<script>
(function(){
    var button=document.getElementById('apReportImageDownload');
    if(!button||!window.ReportTableImageExport)return;
    var source=@json($exportRows);
    var money=function(value){return '$'+Number(value||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});};
    var number=function(value){return Number(value||0).toLocaleString('en-US');};
    var gift=function(value){return value==='available'?'有礼金':(value==='pending_upload'?'未上传礼金图':'未达 $5,000');};
    var consumptionRange=@json($selectedConsumptionRange),consumptionMin=@json($consumptionCustom),consumptionMax=@json($consumptionCustomMax);
    var consumptionNotice=function(){
        if(consumptionRange==='lt_5000')return '消耗低于 $5,000';
        if(consumptionRange==='5000_10000')return '消耗 $5,000 - $10,000';
        if(consumptionRange==='gt_10000')return '消耗高于 $10,000';
        if(consumptionRange==='custom'){
            if(consumptionMin!==null&&consumptionMin!==''&&consumptionMax!==null&&consumptionMax!=='')return '消耗 '+money(consumptionMin)+' - '+money(consumptionMax);
            if(consumptionMin!==null&&consumptionMin!=='')return '消耗不低于 '+money(consumptionMin);
            if(consumptionMax!==null&&consumptionMax!=='')return '消耗不高于 '+money(consumptionMax);
        }
        return '该项目历史总消耗 '+money({{$totals['total_consumption']}});
    };
    button.addEventListener('click',function(){window.ReportTableImageExport.download({
        button:button,title:'订阅 AppLovin 业绩报表',subtitle:'日期：{{$dateFrom}} 至 {{$dateTo}}　统计时区：UTC{{$timezone}}',
        topRightText:consumptionNotice(),topRightColor:'#d93025',topRightFontSize:24,redColumns:[13,14],
        summary:'绑定店铺 {{$totals['stores']}}　首单订阅单量 {{$totals['subscription_orders']}}　该项目历史总业绩 '+money({{$totals['historical_revenue']}})+'　扣除赠金总消耗 '+money({{$totals['deducted_consumption']}})+'　预估总 ROI {{$totals['estimated_total_roi']!==null?number_format($totals['estimated_total_roi'],2):'—'}}',
        headers:['日期','运营部门','运营人员','绑定店铺域名','首单订阅单量','首单订阅率','首单订阅营业额($)','首单总单量','首单总营业额($)','广告费($)','首单 ROI','是否有礼金','账号编号','接手前消耗($)','历史总消耗($)','该项目历史总消耗($)','扣减赠金后消耗($)','该项目历史总业绩($)','预估总 ROI'],
        widths:[180,190,130,190,140,130,170,140,170,145,125,150,190,180,190,185,175,185,135],
        rows:source.map(function(row){return [row.date_label,row.department,row.operator,row.store_domain,number(row.first_subscription_orders),row.subscription_rate===null?'—':(Number(row.subscription_rate)*100).toFixed(2)+'%',money(row.first_subscription_revenue),number(row.first_orders),money(row.first_revenue),money(row.ad_spend),row.roi===null?'—':Number(row.roi).toFixed(2),gift(row.gift_status),row.account_numbers||'—',money(row.pre_takeover_consumption),money(row.global_total_consumption),money(row.total_consumption),money(row.deducted_consumption),money(row.historical_revenue),row.estimated_total_roi===null?'—':Number(row.estimated_total_roi).toFixed(2)];}).concat([['合计','','','',number({{$totals['subscription_orders']}}),'{{$totals['subscription_rate']!==null?number_format($totals['subscription_rate']*100,2).'%':'—'}}',money({{$totals['subscription_revenue']}}),number({{$totals['orders']}}),money({{$totals['revenue']}}),money({{$totals['ad_spend']}}),'{{$totals['roi']!==null?number_format($totals['roi'],2):'—'}}','','',money({{$totals['pre_takeover_consumption']}}),money({{$totals['global_total_consumption']}}),money({{$totals['total_consumption']}}),money({{$totals['deducted_consumption']}}),money({{$totals['historical_revenue']}}),'{{$totals['estimated_total_roi']!==null?number_format($totals['estimated_total_roi'],2):'—'}}']]),
        filename:'订阅-AppLovin-业绩报表-{{$dateFrom}}-{{$dateTo}}.png'
    });});
})();
</script>
<script>
(function(){var pageSize=10;function render(modal,page){var rows=Array.prototype.slice.call(modal.querySelectorAll('.ap-detail-row')),total=rows.length,last=Math.max(1,Math.ceil(total/pageSize));page=Math.max(1,Math.min(page,last));rows.forEach(function(row,index){row.style.display=index>=(page-1)*pageSize&&index<page*pageSize?'':'none';});var from=total?(page-1)*pageSize+1:0,to=Math.min(page*pageSize,total),summary=modal.querySelector('.ap-detail-summary'),pages=modal.querySelector('.ap-detail-pages');summary.textContent='显示第 '+from+'-'+to+' 条，共 '+total+' 条';var html='<button type="button" class="btn btn-default btn-xs ap-page-btn" data-page="'+(page-1)+'" '+(page<=1?'disabled':'')+'><i class="fa fa-angle-left"></i></button>';var start=Math.max(1,page-2),end=Math.min(last,start+4);start=Math.max(1,end-4);for(var i=start;i<=end;i++)html+='<button type="button" class="btn btn-default btn-xs ap-page-btn '+(i===page?'active':'')+'" data-page="'+i+'">'+i+'</button>';html+='<button type="button" class="btn btn-default btn-xs ap-page-btn" data-page="'+(page+1)+'" '+(page>=last?'disabled':'')+'><i class="fa fa-angle-right"></i></button>';pages.innerHTML=html;}$(document).on('show.bs.modal','.ap-detail-modal',function(){render(this,1);});document.addEventListener('click',function(event){var button=event.target.closest('.ap-page-btn');if(!button||button.disabled)return;render(button.closest('.ap-detail-modal'),parseInt(button.getAttribute('data-page'),10)||1);});})();
</script>
<script>
(function(){
    var table=document.getElementById('apPerformanceTable'),options=document.getElementById('apColumnOptions'),menu=document.getElementById('apColumnMenu'),summary=document.getElementById('apColumnSummary');
    if(!table||!options||!menu)return;
    var storageKey='subscription-applovin-visible-columns-v2';
    var columns=[
        ['date','日期',true],['department','运营部门',true],['operator','运营人员',true],['store_domain','绑定店铺域名',true],
        ['first_subscription_orders','首单订阅单量',true],['subscription_rate','首单订阅率',false],['first_subscription_revenue','首单订阅营业额($)',false],
        ['first_orders','首单总单量',false],['first_revenue','首单总营业额($)',true],['ad_spend','广告费($)',true],['roi','首单 ROI',true],
        ['gift_status','是否有礼金',false],['account_numbers','账号编号',true],['pre_takeover_consumption','接手前消耗($)',false],
        ['global_total_consumption','历史总消耗($)',false],['total_consumption','该项目历史总消耗($)',true],
        ['deducted_consumption','扣减赠金后消耗($)',false],['historical_revenue','该项目历史总业绩($)',false],
        ['estimated_total_roi','预估总 ROI',false],['actions','操作',true]
    ];
    var validKeys=columns.map(function(column){return column[0];});
    var coreColumns=columns.filter(function(column){return column[2];}).map(function(column){return column[0];});
    var defaults=validKeys.slice();
    var selected=defaults.slice();
    try{
        var saved=JSON.parse(localStorage.getItem(storageKey)||'null');
        if(Array.isArray(saved)){saved=saved.filter(function(key){return validKeys.indexOf(key)!==-1;});if(saved.length)selected=saved;}
    }catch(error){}
    var headers=Array.prototype.slice.call(table.querySelectorAll('thead th'));
    headers.forEach(function(cell,index){cell.dataset.apColumn=columns[index][0];});
    Array.prototype.slice.call(table.querySelectorAll('tbody tr:not(.ap-total-row):not(.ap-empty-row)')).forEach(function(row){
        Array.prototype.slice.call(row.children).forEach(function(cell,index){if(columns[index])cell.dataset.apColumn=columns[index][0];});
    });
    var totalRow=table.querySelector('.ap-total-row');
    if(totalRow){Array.prototype.slice.call(totalRow.children).slice(1).forEach(function(cell,index){cell.dataset.apColumn=columns[index+4][0];});}
    columns.forEach(function(column){
        var label=document.createElement('label'),input=document.createElement('input'),text=document.createElement('span');
        label.className='ap-column-option';input.type='checkbox';input.value=column[0];input.checked=selected.indexOf(column[0])!==-1;text.textContent=column[1];
        label.append(input,text);options.append(label);
    });
    function save(){try{localStorage.setItem(storageKey,JSON.stringify(selected));}catch(error){}}
    function apply(){
        var visibleCount=selected.length;
        table.classList.add('ap-columns-customized');
        table.querySelectorAll('[data-ap-column]').forEach(function(cell){cell.classList.toggle('ap-column-hidden',selected.indexOf(cell.dataset.apColumn)===-1);});
        if(totalRow){var lead=totalRow.children[0],leadCount=columns.slice(0,4).filter(function(column){return selected.indexOf(column[0])!==-1;}).length;lead.classList.toggle('ap-column-hidden',leadCount===0);lead.colSpan=Math.max(1,leadCount);}
        var empty=table.querySelector('.ap-empty-row td');if(empty)empty.colSpan=Math.max(1,visibleCount);
        options.querySelectorAll('input').forEach(function(input){input.checked=selected.indexOf(input.value)!==-1;});
        if(summary)summary.textContent='已显示 '+visibleCount+' / '+columns.length+' 列';
    }
    options.addEventListener('change',function(event){
        if(!event.target.matches('input'))return;
        if(event.target.checked){if(selected.indexOf(event.target.value)===-1)selected.push(event.target.value);}
        else{selected=selected.filter(function(key){return key!==event.target.value;});if(!selected.length){selected=[event.target.value];event.target.checked=true;}}
        save();apply();
    });
    menu.addEventListener('click',function(event){
        event.stopPropagation();var button=event.target.closest('[data-column-action]');if(!button)return;
        selected=button.dataset.columnAction==='core'?coreColumns.slice():defaults.slice();save();apply();
    });
    apply();
})();
</script>
<script>
(function(){
    var dateRange=document.getElementById('ap-date-range'),dateFields=document.querySelectorAll('.ap-custom-date'),consumptionRange=document.getElementById('ap-consumption-range'),customFields=document.querySelectorAll('.ap-consumption-custom-field');
    var presets=@json($datePresets), zone=document.getElementById('ap-timezone');
    function syncDates(){
        if (!dateRange || dateRange.value==='custom') return;
        var bounds=(presets[zone.disabled ? @json(\App\Portals\Operation\OperationReportMetricsService::REPORT_TIMEZONE) : zone.value] || {})[dateRange.value];
        if (!bounds) return;
        dateRange.form.elements.date_from.value=bounds[0];
        dateRange.form.elements.date_to.value=bounds[1];
    }
    dateRange.addEventListener('change',syncDates);
    zone.addEventListener('change',syncDates);
    document.getElementById('ap-data-mode').addEventListener('change',syncDates);
    function syncConsumption(){var custom=consumptionRange&&consumptionRange.value==='custom';customFields.forEach(function(field){field.style.display=custom?'block':'none';field.querySelectorAll('input').forEach(function(input){input.disabled=!custom;input.required=custom;});});}
    dateFields.forEach(function(field){field.style.display='block';field.querySelectorAll('input').forEach(function(input){input.disabled=false;input.addEventListener('change',function(){if(dateRange)dateRange.value='custom';});});});if(consumptionRange)consumptionRange.addEventListener('change',syncConsumption);syncConsumption();
})();
</script>
@endpush

@include('portals.partials.report-calculations', ['calculationConfig' => ['kind'=>'applovin-subscription']])
