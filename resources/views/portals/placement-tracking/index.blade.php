@extends('portal.layout')

@section('page_title', '投放测评')

@push('styles')
<link rel="stylesheet" href="{{ rtrim(request()->getSchemeAndHttpHost(), '/') }}/css/frontend-list-template.css?v=20261124-20">
<style>
.placement-page{padding:24px;background:#edf2f7;color:#234a62}.placement-page .content-header{display:flex;align-items:center;justify-content:space-between;padding:0 0 18px}.placement-page .content-header h1{margin:0;font-size:24px}.placement-page .content-header p{margin:4px 0 0;color:#8096a6}.placement-tabs{display:flex;gap:24px;margin-bottom:18px;border-bottom:1px solid #d3e1eb}.placement-tabs a{padding:12px 4px;color:#647f91}.placement-tabs a.active{border-bottom:3px solid #218fc3;color:#218fc3;font-weight:700}.placement-cards{display:grid;grid-template-columns:repeat(5,1fr);gap:14px;margin-bottom:18px}.placement-card{display:block;padding:17px 20px;border:1px solid #e0eaf2;border-radius:8px;background:#fff;color:#234a62}.placement-card:hover,.placement-card.active{border-color:#218fc3;box-shadow:inset 0 0 0 2px #218fc3}.placement-card small{display:block;color:#8096a6;font-size:13px}.placement-card strong{display:block;margin:3px 0;font-size:28px}.placement-filters{display:flex;flex-wrap:wrap;align-items:end;gap:16px;margin-bottom:18px;padding:20px;border-radius:9px}.placement-filters label{flex:1;min-width:140px;margin:0;color:#234a62}.placement-filters label:first-of-type{flex:1.7}.placement-filters input,.placement-filters select{width:100%;margin-top:6px;padding:9px 11px;border:1px solid #cbdce8;border-radius:4px;background:#fff}.placement-filter-actions{display:flex;gap:8px}.placement-hint{margin-bottom:18px;padding:12px 16px;border:1px solid #cce6f5;border-radius:5px;background:#eaf6fd;color:#3c7394}.placement-page .flt-records{overflow:hidden;border:1px solid #e0eaf2;border-radius:9px}.placement-page .flt-toolbar{padding:16px 20px}.placement-product{display:flex;align-items:center;gap:12px;min-width:0}.placement-product>div:last-child{min-width:0}.placement-product strong,.placement-product small,.placement-product code{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.placement-product-thumb{display:flex;flex:0 0 49px;align-items:center;justify-content:center;width:49px;height:49px;overflow:hidden;border:1px solid #dce6ec;border-radius:6px;background:#e8eff1;color:#8ba0ae}.placement-product-thumb img{width:100%;height:100%;object-fit:cover}.placement-identity{min-width:0;line-height:1.7}.placement-operator,.placement-store{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.placement-store{color:#8096a6}.placement-stats{display:flex;flex-wrap:wrap;gap:6px}.placement-state{display:inline-block;padding:3px 9px;border-radius:4px;background:#eef2f5;color:#63798a;font-size:13px}.placement-state.running{background:#e3f5ed;color:#198867}.placement-state.ended{background:#eaf0fc;color:#5678b4}.placement-state.not_started{background:#fff1da;color:#a56e1d}.placement-state.unknown{background:#f0f2f5;color:#718295}.placement-metrics{font-size:13px;line-height:1.8}.placement-page .flt-table-scroll{max-height:calc(100vh - 330px)}.placement-page table{width:100%!important;min-width:1420px!important;table-layout:fixed!important}.placement-page th:nth-child(1){width:300px}.placement-page th:nth-child(2){width:190px}.placement-page th:nth-child(3){width:150px}.placement-page th:nth-child(4){width:160px}.placement-page th:nth-child(5){width:160px}.placement-page th:nth-child(6){width:310px}.placement-page th:nth-child(7){width:150px}.placement-page th{padding:12px 16px!important;background:#eaf4fa!important;color:#3c6881!important;font-weight:500!important}.placement-page td{padding:15px 16px!important;overflow:hidden;vertical-align:middle!important}.placement-page tbody tr:nth-child(even)>td{background:#f5fafe}.placement-page tbody tr:hover>td{background:#eff8fc!important}.placement-page .flt-pagination{justify-content:flex-end;border-top:1px solid #e3edf4}.placement-modal-history{max-height:250px;overflow:auto}.placement-platform-card{margin:12px 0;padding:16px;border:1px solid #dfebf3;border-radius:6px;background:#f6f9fc}.placement-platform-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:12px}.placement-platform-fields{display:grid;grid-template-columns:1.2fr .8fr 1fr 1fr 1fr;gap:12px}.placement-platform-fields label{margin:0;font-size:13px}.placement-platform-fields input,.placement-platform-fields select{width:100%;margin-top:5px}.placement-material-picker{position:relative;margin-top:12px}.placement-material-results{position:absolute;z-index:20;right:0;left:0;max-height:190px;overflow:auto;border:1px solid #cbdce8;border-radius:4px;background:#fff;box-shadow:0 6px 18px rgba(35,74,98,.15)}.placement-material-option{display:block;width:100%;padding:9px 11px;border:0;border-bottom:1px solid #edf2f5;background:#fff;text-align:left}.placement-material-option:hover{background:#eff8fc}.placement-material-selected{margin-top:6px;color:#198867;font-size:12px}.placement-summary-note{padding:13px 20px;color:#688195;background:#f5f9fc}.placement-product-link{border:0;background:none;color:#218fc3}.placement-empty{padding:50px!important;text-align:center!important;color:#8396a5}@media(max-width:1100px){.placement-cards{grid-template-columns:repeat(3,1fr)}.placement-platform-fields{grid-template-columns:1fr 1fr}}@media(max-width:700px){.placement-page{padding:12px}.placement-cards{grid-template-columns:1fr 1fr}.placement-filters{display:grid;grid-template-columns:1fr 1fr}.placement-filter-actions{grid-column:1/-1}.placement-platform-fields{grid-template-columns:1fr}}
</style>
@endpush

@php
$isAi = $mode === 'aikaipin';
$statusLabels = ['unknown'=>'状态待确认','not_started'=>'未投放','running'=>'正在投放','ended'=>'已结束'];
$libraryRoutePrefix ??= 'operation.ai-product-library';
$indexRoute = $isAi ? 'aikaipin.placement-evaluations.index' : $libraryRoutePrefix.'.placement-evaluations.index';
@endphp

@section('content')
<section class="content placement-page flt" data-placement-page data-mode="{{ $mode }}" data-show-template="{{ $isAi ? route('aikaipin.placement-trackings.show','__ID__') : route($libraryRoutePrefix.'.placement-trackings.show','__ID__') }}" data-update-template="{{ $isAi ? '' : route($libraryRoutePrefix.'.placement-trackings.update','__ID__') }}" data-material-template="{{ $isAi ? '' : route($libraryRoutePrefix.'.placement-evaluations.material-videos',['product'=>'__PRODUCT__']) }}" data-csrf="{{ csrf_token() }}">
    <div class="content-header"><h1>投放测评</h1><p>{{ $isAi ? '按产品、运营和店铺查看整体投放进度' : '上架成功后自动进入跟踪，可直接更新状态与累计数据' }}</p></div>
    <nav class="placement-tabs">
        @if($isAi)
            <a class="{{ $tab==='summary'?'active':'' }}" href="{{ route($indexRoute, array_merge(request()->except('page','tab'),['tab'=>'summary'])) }}">产品投放总览</a>
            <a class="{{ $tab==='detail'?'active':'' }}" href="{{ route($indexRoute, array_merge(request()->except('page','tab'),['tab'=>'detail'])) }}">运营 / 店铺明细</a>
        @else
            <a class="{{ $tab==='mine'?'active':'' }}" href="{{ route($indexRoute, array_merge(request()->except('page','tab'),['tab'=>'mine'])) }}">我的上架</a>
            <a class="{{ $tab==='all'?'active':'' }}" href="{{ route($indexRoute, array_merge(request()->except('page','tab'),['tab'=>'all'])) }}">全部运营测评</a>
        @endif
    </nav>

    <div class="placement-cards">
        <a class="placement-card {{ !$filters['status']&&!$filters['data_status']?'active':'' }}" href="{{ route($indexRoute,['tab'=>$tab]) }}"><small>已上架产品</small><strong>{{ $dashboardStats['products'] }} <small style="display:inline">个</small></strong><small>{{ $dashboardStats['trackings'] }} 条产品 × 店铺记录</small></a>
        <a class="placement-card {{ $filters['status']==='not_started'?'active':'' }}" href="{{ route($indexRoute,['tab'=>$tab,'status'=>'not_started']) }}"><small>未投放</small><strong>{{ $dashboardStats['not_started'] }} <small style="display:inline">个</small></strong><small>已上架，尚未启动广告</small></a>
        <a class="placement-card {{ $filters['status']==='running'?'active':'' }}" href="{{ route($indexRoute,['tab'=>$tab,'status'=>'running']) }}"><small>正在投放</small><strong>{{ $dashboardStats['running'] }} <small style="display:inline">个</small></strong><small>可随时更新阶段数据</small></a>
        <a class="placement-card {{ $filters['status']==='ended'?'active':'' }}" href="{{ route($indexRoute,['tab'=>$tab,'status'=>'ended']) }}"><small>已结束 / 已测品</small><strong>{{ $dashboardStats['ended'] }} <small style="display:inline">个</small></strong><small>广告已停止，可补齐结果</small></a>
        <a class="placement-card {{ $filters['data_status']==='empty'?'active':'' }}" href="{{ route($indexRoute,['tab'=>$tab,'data_status'=>'empty']) }}"><small>待填写数据</small><strong>{{ $dashboardStats['empty'] }} <small style="display:inline">条</small></strong><small>包含未投放 / 投放中 / 已结束</small></a>
    </div>

    <form class="flt-card placement-filters" method="get" action="{{ route($indexRoute) }}">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <label>关键词<input type="search" name="keyword" value="{{ $filters['keyword'] }}" placeholder="产品编号或产品名称{{ $isAi?'、店铺':'' }}"></label>
        @if($isAi)<label>上架运营<select name="operator_id"><option value="">全部运营</option>@foreach($operatorOptions as $operator)<option value="{{ $operator->id }}" @selected((string)$filters['operator_id']===(string)$operator->id)>{{ $operator->name ?: $operator->username }}</option>@endforeach</select></label>@endif
        <label>产品分类<select name="category"><option value="">全部分类</option>@foreach($categoryOptions as $category)<option value="{{ $category }}" @selected($filters['category']===$category)>{{ $category }}</option>@endforeach</select></label>
        <label>投放状态<select name="status"><option value="">全部状态</option>@foreach($statusLabels as $value=>$label)<option value="{{ $value }}" @selected($filters['status']===$value)>{{ $label }}</option>@endforeach</select></label>
        <label>数据填写<select name="data_status"><option value="">全部</option><option value="filled" @selected($filters['data_status']==='filled')>已填写数据</option><option value="empty" @selected($filters['data_status']==='empty')>未填写数据</option></select></label>
        <div class="placement-filter-actions"><button class="flt-btn flt-primary"><i class="fa fa-search"></i> 查询</button> <a class="flt-btn" href="{{ route($indexRoute,['tab'=>$tab]) }}">重置</a></div>
        <input type="hidden" name="per_page" value="{{ $filters['per_page'] }}">
    </form>

    <div class="placement-hint">{{ $isAi ? '上架成功即进入跟踪，不以提交测评为前提。点击店铺数量可查看具体上架店铺、运营及投放记录。' : ($tab==='all' ? '汇总所有运营对同一产品填写的投放数据；明细匿名展示，不返回其他运营姓名及真实店铺名称。' : '正在投放也可以保存阶段数据：“数据截至日期”不代表停止广告，结束投放日期仅在“已结束”时填写。') }}</div>

    @if((!$isAi && $tab==='all') || ($isAi && $tab==='summary'))
    <div class="flt-card flt-records">
        <div class="flt-toolbar"><div class="flt-selection"><i class="fa fa-bar-chart"></i> 产品汇总（产品数按产品去重，店铺记录单独统计）</div></div>
        <div class="flt-table-scroll"><table><thead><tr><th>产品信息</th><th>总上架店铺 / 运营</th><th>筛选命中</th><th>投放状态分布<small>（店铺记录）</small></th><th>数据填写</th><th>投放总数据<small>（当前筛选）</small></th><th>操作</th></tr></thead><tbody>
        @forelse($summaries as $summary)<tr><td>@include('portals.placement-tracking.partials.product',['product'=>$summary['product']])</td><td><a class="placement-product-link" href="{{ route($indexRoute,['tab'=>$isAi?'detail':'all','keyword'=>$summary['product']['code']]) }}">{{ $summary['store_count'] }} 家店铺</a><br><small>{{ $summary['operator_count'] }} 位运营 · 查看完整上架列表</small></td><td>{{ $summary['tracking_count'] }} 条记录</td><td><div class="placement-stats">@foreach($statusLabels as $value=>$label)<span class="placement-state {{ $value }}">{{ $label }} {{ $summary['status_counts'][$value] ?? 0 }}</span>@endforeach</div></td><td>已填 {{ $summary['filled_count'] }} / {{ $summary['tracking_count'] }}<br><small>待填 {{ $summary['tracking_count']-$summary['filled_count'] }}</small></td><td class="placement-metrics">@forelse($summary['totals'] as $currency=>$total)<div>{{ $currency }} {{ number_format($total['spend'],2) }} · {{ $total['orders'] }} 单<br>ROI {{ $total['roi']===null?'—':number_format($total['roi'],2) }}</div>@empty — @endforelse</td><td><a class="flt-row-action" href="{{ route($indexRoute,['tab'=>$isAi?'detail':'all','keyword'=>$summary['product']['code']]) }}"><i class="fa fa-eye"></i> 查看投放明细</a></td></tr>@empty<tr><td colspan="7" class="placement-empty">没有符合条件的产品</td></tr>@endforelse
        </tbody></table></div>
        <div class="placement-summary-note">汇总仅取每条店铺记录最新一次累计快照；不同币种分别统计，ROI 按消耗加权。</div>
    </div>
    @endif

    @if(!$isAi || $tab==='detail')
    <div class="flt-card flt-records" style="margin-top:15px">
        <div class="flt-toolbar"><div class="flt-selection"><i class="fa fa-list"></i> {{ !$isAi&&$tab==='all'?'匿名投放明细':($isAi?'实名店铺明细':'我的上架产品') }} · 共 {{ $trackings->total() }} 条店铺记录</div></div>
        <div class="flt-table-scroll"><table><thead><tr><th>产品</th><th>运营 / 店铺</th><th>上架时间</th><th>投放状态</th><th>数据填写</th><th>最新累计数据</th><th>操作</th></tr></thead><tbody>
        @forelse($trackings as $row)<tr data-product-row="{{ $row['product']['id'] }}"><td>@include('portals.placement-tracking.partials.product',['product'=>$row['product']])</td><td><div class="placement-identity"><span class="placement-operator" title="{{ $row['operator_name'] }}">{{ $row['operator_name'] }}</span><span class="placement-store" title="{{ $row['store_name'] }}">{{ $row['store_name'] }}</span></div></td><td>{{ $row['listed_at'] ? \Illuminate\Support\Carbon::parse($row['listed_at'])->timezone(config('app.timezone'))->format('Y-m-d H:i') : '—' }}</td><td><span class="placement-state {{ $row['status'] }}">{{ $statusLabels[$row['status']] ?? $row['status'] }}</span>@if($row['status_reason'])<br><small>{{ $row['status_reason'] }}</small>@endif</td><td><span class="placement-state {{ $row['latest_snapshot']?'running':'not_started' }}">{{ $row['latest_snapshot']?'已填写':'待填写' }}</span><br><small>截至 {{ $row['latest_snapshot']['data_cutoff_on'] ?? '—' }}</small></td><td class="placement-metrics">@forelse($row['latest_snapshot']['metrics'] ?? [] as $metric)<div>{{ ucfirst($metric['platform']) }} · {{ $metric['currency'] }} {{ number_format((float)$metric['actual_spend'],2) }} / {{ $metric['orders'] }} 单 / ROI {{ $metric['roi'] ?? '—' }}</div>@empty <span class="text-muted">尚未填写投放数据</span> @endforelse</td><td><button class="flt-row-action" data-placement-open="{{ $row['id'] }}"><i class="fa fa-{{ $row['can_edit']?'edit':'eye' }}"></i> {{ $row['can_edit']?'更新状态 / 数据':'查看详情' }}</button></td></tr>@empty<tr><td colspan="7" class="placement-empty">没有符合条件的上架记录，请调整筛选条件。</td></tr>@endforelse
        </tbody></table></div>
        @if($trackings->hasPages() || $trackings->total()) @include('portals.operation.ai-product-library.partials.pagination',['paginator'=>$trackings]) @endif
    </div>
    @endif
</section>

<div class="modal fade" id="placement-tracking-modal" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content"><div class="modal-header"><button class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">投放记录</h4></div><div class="modal-body" data-placement-modal-body></div></div></div></div>
@endsection

@push('scripts')
<script src="{{ rtrim(request()->getSchemeAndHttpHost(), '/') }}/assets/erp/ai-product-placement-tracking.js?v=20261202-1"></script>
@endpush
