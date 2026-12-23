@extends('portal.layout')

@php
    $operationRoute = ($operationProject['route'] ?? 'fashion').'.performance-report';
    $usesBaokuanPerformanceTemplate = in_array($operationProject['code'] ?? null, ['baokuan-general', 'danbao-general', 'fuzhuang', 'baokuan-fashion'], true);
@endphp
@section('page_title', $usesBaokuanPerformanceTemplate ? __('baokuan_general_performance_report.title') : '业绩报表')

@if($usesBaokuanPerformanceTemplate)
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/frontend-list-template.css') }}?v=20261125-1">
        <link rel="stylesheet" href="{{ asset('css/baokuan-general-performance-report.css') }}?v=20261218-6">
    @endpush
@else
@push('styles')
<style>
.performance-filter{display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap;padding:16px 18px}.performance-filter .form-group{margin:0}.performance-filter label{display:block;margin-bottom:6px;color:#647d90;font-size:12px}.performance-filter .form-control{height:38px;min-width:150px;border:1px solid #d7e3ec;border-radius:6px}.performance-cards{display:grid;grid-template-columns:repeat(4,minmax(170px,1fr));gap:12px;margin-bottom:16px}.performance-card{padding:16px 18px;background:#fff;border-radius:10px;border-left:4px solid #2d91c5;box-shadow:0 3px 14px rgba(32,76,105,.08)}.performance-card span{color:#718797;font-size:13px}.performance-card strong{display:block;margin-top:6px;color:#123f60;font-size:24px}.performance-box{border:0;border-radius:11px;overflow:hidden;box-shadow:0 4px 16px rgba(24,61,89,.08)}.performance-table{margin:0}.performance-table th{padding:11px 9px!important;text-align:center;white-space:nowrap;background:#d9eaf5!important;color:#214e6c}.performance-table td{padding:11px 9px!important;vertical-align:middle!important;border-color:#e1eaf0!important}.performance-table tbody tr:nth-child(odd) td{background:#f4f9fc}.performance-table tbody tr:nth-child(even) td{background:#fff8ef}.operator-name{font-weight:700;color:#1f587b}.store-name{font-weight:600;color:#245675}.store-domain{color:#7b8d9a;font-size:12px}.number{text-align:right;font-variant-numeric:tabular-nums}.empty{text-align:center;padding:45px!important;color:#8195a3}.pagination-wrap{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 18px;background:linear-gradient(180deg,#fbfdfe,#f3f8fb);border-top:1px solid #dce7ee}.pagination-info{display:flex;align-items:center;gap:8px;color:#6b8293;font-size:13px}.pagination-info strong{color:#235b7d;font-weight:700}.pagination-links{margin-left:auto}.pagination-wrap .pagination{display:flex;margin:0;gap:5px}.pagination-wrap .pagination>li>a,.pagination-wrap .pagination>li>span{min-width:36px;height:36px;padding:8px 11px;text-align:center;color:#39789e;background:#fff;border:1px solid #d5e3ec;border-radius:7px!important;box-shadow:0 2px 5px rgba(42,91,122,.06);transition:all .18s ease}.pagination-wrap .pagination>li>a:hover{color:#fff;background:#4b9aca;border-color:#4b9aca;transform:translateY(-1px);box-shadow:0 4px 9px rgba(45,145,197,.22)}.pagination-wrap .pagination>.active>span,.pagination-wrap .pagination>.active>span:hover{color:#fff;background:linear-gradient(135deg,#3495c8,#257cac);border-color:#2d89b9;box-shadow:0 4px 10px rgba(45,145,197,.28)}.pagination-wrap .pagination>.disabled>span{color:#adbdc8;background:#f4f7f9;border-color:#e2e9ee;box-shadow:none}@media(max-width:900px){.performance-cards{grid-template-columns:1fr 1fr}.pagination-wrap{align-items:flex-start;flex-direction:column}.pagination-links{width:100%;overflow-x:auto;margin-left:0;padding-bottom:3px}}
.site-builder-badge{display:inline-block;padding:5px 10px;border-radius:13px;background:#e3f2fa;color:#1d709b;font-weight:700;white-space:nowrap}
.performance-pagination{display:flex;align-items:center;justify-content:space-between;gap:18px;padding:15px 18px;border-top:1px solid #dbe7ee;background:linear-gradient(180deg,#fbfdff 0%,#f1f7fa 100%)}.performance-pagination-summary{display:flex;align-items:center;gap:9px;color:#6b8192;font-size:13px;white-space:nowrap}.performance-pagination-summary i{display:inline-flex;width:30px;height:30px;align-items:center;justify-content:center;border-radius:9px;background:#e2f1f9;color:#2783b4}.performance-pagination-summary strong{color:#1e5b7f}.performance-pagination-nav{display:flex;align-items:center;gap:5px}.performance-page-link,.performance-page-current,.performance-page-disabled,.performance-page-ellipsis{display:inline-flex;min-width:36px;height:36px;align-items:center;justify-content:center;padding:0 11px;border-radius:8px;font-size:13px}.performance-page-link{border:1px solid #d2e1e9;background:#fff;color:#34799f;box-shadow:0 2px 6px rgba(34,82,112,.07);transition:all .18s ease}.performance-page-link:hover,.performance-page-link:focus{border-color:#3d94c4;background:#3d94c4;color:#fff;text-decoration:none;transform:translateY(-1px);box-shadow:0 5px 12px rgba(45,137,187,.22)}.performance-page-current{border:1px solid #2c87b7;background:linear-gradient(135deg,#3b9bcb,#247aaa);color:#fff;font-weight:700;box-shadow:0 4px 10px rgba(43,135,183,.25)}.performance-page-disabled{border:1px solid #e1e9ee;background:#f4f7f9;color:#a8b6c0}.performance-page-ellipsis{min-width:24px;padding:0 3px;color:#8194a2}.performance-page-direction{gap:6px;min-width:82px}@media(max-width:900px){.performance-pagination{align-items:flex-start;flex-direction:column}.performance-pagination-nav{width:100%;overflow-x:auto;padding-bottom:4px}.performance-pagination-summary{white-space:normal}}
.order-count-link{border:0;background:transparent;color:#1685bd;text-decoration:underline;font-weight:700}.performance-order-modal .modal-dialog{width:min(1100px,95vw)}.performance-order-modal .modal-content{border:0;border-radius:12px;overflow:hidden}.order-detail-summary{display:flex;gap:25px;padding:14px 20px;background:#f2f8fb;color:#536d7f}.order-detail-wrap{max-height:65vh;overflow:auto}.order-detail-table{min-width:1050px;margin:0}.order-detail-table th{background:#e8f2f8;white-space:nowrap;text-align:center}.order-detail-table td{vertical-align:top!important}.order-products{min-width:260px}.order-product{padding:4px 0;border-bottom:1px dashed #dbe5eb}.order-product:last-child{border:0}.order-loading,.order-empty{padding:55px;text-align:center;color:#7d919f}
.order-detail-pagination{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:13px 18px;border-top:1px solid #dfe8ee;background:#f8fbfd}.order-detail-pages{display:flex;gap:5px;flex-wrap:wrap}.order-detail-pages button{min-width:34px;height:32px;border:1px solid #d4e1e9;border-radius:6px;background:#fff;color:#3d7899}.order-detail-pages button.active{border-color:#2d8fc2;background:#2d8fc2;color:#fff}.order-detail-pages button:disabled{background:#eef2f4;color:#a2afb7}
 .performance-cards{grid-template-columns:repeat(6,minmax(145px,1fr))}.performance-table{min-width:{{ $performanceFormula ? '2250px' : '1850px' }}}.performance-table td[rowspan]{vertical-align:middle!important}.department-badge{display:inline-block;padding:4px 8px;border-radius:12px;background:#e7f2f9;color:#28688f;white-space:nowrap}.media-metrics{display:grid;gap:5px;min-width:220px}.media-metric{display:grid;grid-template-columns:minmax(80px,1fr) auto;gap:9px;padding:5px 8px;border:1px solid #dce7ed;border-radius:5px;background:rgba(255,255,255,.65)}.total-roi{font-weight:700;color:#16805c}.performance-profit{font-weight:700}.performance-profit.is-negative{color:#c0392b}.performance-profit.is-positive{color:#16805c}.performance-note{padding:10px 14px;margin-bottom:14px;border-radius:7px;background:#fff7df;color:#765a17}@media(max-width:1100px){.performance-cards{grid-template-columns:repeat(2,1fr)}}
</style>
@endpush
@endif

@section('content')
@if($usesBaokuanPerformanceTemplate)
    @include('portals.fashion.performance-report.partials.baokuan-general')
@else
<section class="content-header"><h1>业绩报表 <small>按运营绑定店铺的原始付款时间统计已付款订单</small></h1></section>
<section class="content">
    <div class="box performance-box"><form method="get" action="{{ route($operationRoute.'.index') }}" class="performance-filter">
        <div class="form-group"><label>开始日期</label><input class="form-control" type="date" name="date_from" value="{{ $filters['date_from'] }}"></div>
        <div class="form-group"><label>结束日期</label><input class="form-control" type="date" name="date_to" value="{{ $filters['date_to'] }}"></div>
        <div class="form-group"><label>统计时区</label><select class="form-control" name="timezone">@foreach($timezoneOptions as $value=>$label)<option value="{{ $value }}" @selected($filters['timezone']===$value)>{{ $label }}</option>@endforeach</select></div>
        <div class="form-group"><label>建站系统</label><select class="form-control" name="site_builder"><option value="">全部建站系统</option>@foreach($siteBuilderOptions as $value=>$label)<option value="{{ $value }}" @selected($filters['site_builder']===$value)>{{ $label }}</option>@endforeach</select></div>
        @if($canSelectOperator)<div class="form-group"><label>运营人员</label><select class="form-control" name="operator_id"><option value="">全部运营人员</option>@foreach($operators as $operator)<option value="{{ $operator->id }}" @selected((string)$filters['operator_id'] === (string)$operator->id)>{{ $operator->name ?: $operator->username }}</option>@endforeach</select></div>@endif
        <div class="form-group"><label>每页</label><select class="form-control" name="per_page">@foreach([20,50,100] as $size)<option value="{{ $size }}" @selected($filters['per_page'] === $size)>{{ $size }} 条</option>@endforeach</select></div>
        <button class="btn btn-primary" type="submit"><i class="fa fa-search"></i> 查询业绩</button><a class="btn btn-default" href="{{ route($operationRoute.'.index') }}"><i class="fa fa-refresh"></i> 重置</a>
    </form></div>

    <div class="performance-cards">
        <div class="performance-card"><span>订单总量</span><strong>{{ $summary['order_count'] }} 单</strong></div>
        <div class="performance-card"><span>营业额</span><strong>${{ number_format($summary['revenue'], 2) }}</strong></div>
        <div class="performance-card"><span>客单价</span><strong>${{ number_format($summary['average_order_value'], 2) }}</strong></div>
        <div class="performance-card"><span>出单店铺</span><strong>{{ $summary['store_count'] }} 个</strong></div>
        <div class="performance-card"><span>{{ $performanceFormula ? '账面广告费' : '实际广告费' }}</span><strong>${{ number_format($summary['ad_spend'], 2) }}</strong></div>
        @if($performanceFormula)
            <div class="performance-card"><span>广告服务费</span><strong>${{ number_format($summary['service_fee'], 2) }}</strong></div>
            <div class="performance-card"><span>店铺手续费</span><strong>${{ number_format($summary['store_fee'], 2) }}</strong></div>
            <div class="performance-card"><span>杂费</span><strong>¥{{ number_format($summary['misc_fee_rmb'], 2) }}</strong></div>
        @endif
        <div class="performance-card"><span>总 ROI</span><strong>{{ $summary['roi'] !== null ? number_format($summary['roi'], 2) : '—' }}</strong></div>
        @if($performanceFormula)<div class="performance-card"><span>毛利</span><strong class="performance-profit {{ $summary['profit_rmb'] < 0 ? 'is-negative' : 'is-positive' }}">¥{{ number_format($summary['profit_rmb'], 2) }}</strong></div>@endif
    </div>

    <div class="performance-note"><i class="fa fa-info-circle"></i> @if($isShopifyPerformance)业绩按鲲鹏 Shopify 项目店铺中已同步的有效付款订单统计，并按所选时区归属日期。@elseif($operationProject['code']==='fuzhuang')业绩按绑定的 XShoppy、Shopline 店铺接口原始付款时间统计，仅计入有付款时间的订单。@else 业绩按本项目店铺中已同步的建站系统订单统计；ShopYY、NBC 仅统计已付款订单，并按所选时区归属日期。@endif 广告费仅统计审核通过的本项目广告费提报。@if($performanceFormula) 服务费＝实际广告费－账面广告费；店铺手续费＝营业额×{{ rtrim(rtrim(number_format($performanceFormula['store_fee_rate'] * 100, 2), '0'), '.') }}%；ROI＝营业额÷（账面广告费＋服务费）；毛利＝（营业额×{{ rtrim(rtrim(number_format($performanceFormula['gross_margin_rate'] * 100, 2), '0'), '.') }}%－账面广告费－服务费－店铺手续费）×{{ number_format($performanceFormula['usd_to_rmb_rate'], 1) }}－杂费。@else 各媒体仅显示实际广告花费，总 ROI＝当日总业绩÷全部实际广告费。@endif</div>

    @php
        $reportGroupKey = static function ($row): string {
            $operatorId = (int) ($row->owner_user_id ?? 0);

            return $operatorId > 0
                ? 'operator|'.$row->report_date.'|'.$operatorId.'|'.$row->department_name
                : 'store|'.$row->report_date.'|'.$row->store_id;
        };
        $reportGroups = $rows->getCollection()->groupBy($reportGroupKey);
        $renderedReportGroups = [];
    @endphp
    <div class="box performance-box"><div class="box-header with-border"><h3 class="box-title">每日业绩明细 <small>共 {{ $rows->total() }} 条</small></h3></div><div class="box-body no-padding table-responsive">
        <table class="table table-bordered performance-table"><thead><tr><th>日期</th><th>运营部门</th><th>运营人员</th><th>入职天数</th><th>店铺</th><th>域名</th><th>建站系统</th><th>订单量</th><th>业绩($)</th><th>客单价($)</th><th>各媒体 / {{ $performanceFormula ? '账面广告费' : '广告费' }}</th><th>{{ $performanceFormula ? '账面广告费' : '广告费' }}($)</th>@if($performanceFormula)<th>服务费($)</th><th>店铺手续费($)</th><th>杂费(¥)</th>@endif<th>总 ROI</th>@if($performanceFormula)<th>毛利(¥)</th>@endif</tr></thead><tbody>
        @forelse($rows as $row)@php($groupKey = $reportGroupKey($row))@php($isFirstInGroup = !isset($renderedReportGroups[$groupKey]))@php($renderedReportGroups[$groupKey] = true)@php($groupRowspan = $reportGroups->get($groupKey)->count())<tr>
            @if($isFirstInGroup)<td rowspan="{{ $groupRowspan }}">{{ $row->report_date }}</td><td rowspan="{{ $groupRowspan }}"><span class="department-badge">{{ $row->department_name }}</span></td><td rowspan="{{ $groupRowspan }}"><span class="operator-name">{{ $row->owner_name ?: $row->owner_username ?: '未绑定' }}</span></td><td rowspan="{{ $groupRowspan }}">{{ $row->hire_days !== null ? $row->hire_days.' 天' : '—' }}</td>@endif
            <td><span class="store-name">{{ $row->shop_name ?: $row->domain }}</span></td><td><span class="store-domain">{{ $row->domain ?: '—' }}</span></td><td class="text-center"><span class="site-builder-badge">{{ in_array(strtolower((string)$row->site_builder),['xshoppy','xshopy'],true) ? 'XShoppy' : (strtolower((string)$row->site_builder)==='shopline' ? 'Shopline' : (strtolower((string)$row->site_builder)==='shopify' ? 'Shopify' : ($row->site_builder ?: '—'))) }}</span></td><td class="number"><button type="button" class="order-count-link" data-order-date="{{ $row->report_date }}" data-store-id="{{ $row->store_id }}" data-store-name="{{ $row->shop_name ?: $row->domain }}" data-timezone="{{ $filters['timezone'] }}"><strong>{{ $row->order_count }}</strong> 单</button></td><td class="number"><strong>${{ number_format((float)$row->revenue, 2) }}</strong></td><td class="number">{{ $row->order_count > 0 ? number_format((float)$row->revenue / $row->order_count, 2) : '—' }}</td>
            @if($isFirstInGroup)<td rowspan="{{ $groupRowspan }}"><div class="media-metrics">@forelse($row->media_metrics as $media)<div class="media-metric"><b>{{ $media['name'] }}</b><span>${{ number_format($media['spend'],2) }}</span></div>@empty<span class="text-muted">暂无审核通过的广告费</span>@endforelse</div></td><td rowspan="{{ $groupRowspan }}" class="number">${{ number_format($row->book_ad_spend,2) }}</td>@if($performanceFormula)<td rowspan="{{ $groupRowspan }}" class="number">${{ number_format($row->service_fee,2) }}</td><td rowspan="{{ $groupRowspan }}" class="number">${{ number_format($row->store_fee,2) }}</td><td rowspan="{{ $groupRowspan }}" class="number">¥{{ number_format($row->misc_fee_rmb,2) }}</td>@endif<td rowspan="{{ $groupRowspan }}" class="text-center total-roi">{{ $row->total_roi!==null?number_format($row->total_roi,2):'—' }}</td>@if($performanceFormula)<td rowspan="{{ $groupRowspan }}" class="number performance-profit {{ $row->profit_rmb < 0 ? 'is-negative' : 'is-positive' }}">¥{{ number_format($row->profit_rmb,2) }}</td>@endif @endif
        </tr>
        @empty<tr><td colspan="{{ $performanceFormula ? 17 : 13 }}" class="empty"><i class="fa fa-inbox fa-2x"></i><br>当前月份暂无归属店铺的订单</td></tr>@endforelse
        </tbody></table>
    </div>
    <div class="performance-pagination">
        <div class="performance-pagination-summary"><i class="fa fa-list-ul"></i><span>显示 <strong>{{ $rows->firstItem() ?: 0 }}–{{ $rows->lastItem() ?: 0 }}</strong> 条，共 <strong>{{ $rows->total() }}</strong> 条　·　第 <strong>{{ $rows->currentPage() }}</strong> / {{ $rows->lastPage() }} 页</span></div>
        @if($rows->hasPages())
            @php($pageStart = max(1, $rows->currentPage() - 2))
            @php($pageEnd = min($rows->lastPage(), $rows->currentPage() + 2))
            <nav class="performance-pagination-nav" aria-label="业绩报表分页">
                @if($rows->onFirstPage())<span class="performance-page-disabled performance-page-direction"><i class="fa fa-angle-left"></i> 上一页</span>@else<a class="performance-page-link performance-page-direction" href="{{ $rows->previousPageUrl() }}" rel="prev"><i class="fa fa-angle-left"></i> 上一页</a>@endif
                @if($pageStart > 1)<a class="performance-page-link" href="{{ $rows->url(1) }}">1</a>@if($pageStart > 2)<span class="performance-page-ellipsis">…</span>@endif @endif
                @for($page = $pageStart; $page <= $pageEnd; $page++)
                    @if($page === $rows->currentPage())<span class="performance-page-current" aria-current="page">{{ $page }}</span>@else<a class="performance-page-link" href="{{ $rows->url($page) }}">{{ $page }}</a>@endif
                @endfor
                @if($pageEnd < $rows->lastPage())@if($pageEnd < $rows->lastPage() - 1)<span class="performance-page-ellipsis">…</span>@endif<a class="performance-page-link" href="{{ $rows->url($rows->lastPage()) }}">{{ $rows->lastPage() }}</a>@endif
                @if($rows->hasMorePages())<a class="performance-page-link performance-page-direction" href="{{ $rows->nextPageUrl() }}" rel="next">下一页 <i class="fa fa-angle-right"></i></a>@else<span class="performance-page-disabled performance-page-direction">下一页 <i class="fa fa-angle-right"></i></span>@endif
            </nav>
        @endif
    </div></div>
    <div class="modal fade performance-order-modal" id="performanceOrderModal" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content"><div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title" id="performanceOrderTitle">订单明细</h4></div><div id="performanceOrderBody"><div class="order-loading"><i class="fa fa-spinner fa-spin fa-2x"></i><br><br>正在加载订单...</div></div><div class="modal-footer"><button class="btn btn-default" data-dismiss="modal">关闭</button></div></div></div></div>
</section>
@endif
@endsection
@unless($usesBaokuanPerformanceTemplate)
@push('scripts')
<script>
(function($){
 var modal=$('#performanceOrderModal'),title=$('#performanceOrderTitle'),body=$('#performanceOrderBody'),url=@json(route($operationRoute.'.orders')),current={date:'',storeId:'',storeName:'',timezone:'-08:00'};
 function esc(v){return $('<div>').text(v==null?'':String(v)).html()}
 function money(v,c){return esc(c||'USD')+' '+Number(v||0).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})}
 function pageButtons(meta){var html='<div class="order-detail-pagination"><span>显示 '+meta.from+'-'+meta.to+' 条，共 '+meta.total+' 条　第 '+meta.current_page+' / '+meta.last_page+' 页</span><div class="order-detail-pages">';html+='<button data-order-page="'+(meta.current_page-1)+'" '+(meta.current_page<=1?'disabled':'')+'><i class="fa fa-angle-left"></i></button>';var start=Math.max(1,meta.current_page-2),end=Math.min(meta.last_page,start+4);start=Math.max(1,end-4);for(var i=start;i<=end;i++)html+='<button data-order-page="'+i+'" class="'+(i===meta.current_page?'active':'')+'">'+i+'</button>';html+='<button data-order-page="'+(meta.current_page+1)+'" '+(meta.current_page>=meta.last_page?'disabled':'')+'><i class="fa fa-angle-right"></i></button></div></div>';return html}
 function load(page){body.html('<div class="order-loading"><i class="fa fa-spinner fa-spin fa-2x"></i><br><br>正在加载订单...</div>');$.get(url,{date:current.date,store_id:current.storeId,timezone:current.timezone,page:page||1}).done(function(data){var html='<div class="order-detail-summary"><span>订单：<b>'+data.count+' 单</b></span><span>营业额：<b>$'+Number(data.amount||0).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})+'</b></span><span>时区：<b>UTC'+esc(current.timezone)+'</b></span></div>';if(!data.orders.length){body.html(html+'<div class="order-empty">暂无订单</div>');return}html+='<div class="order-detail-wrap"><table class="table table-bordered order-detail-table"><thead><tr><th>订单号</th><th>下单时间</th><th>原始付款时间（统计依据）</th><th>客户</th><th>商品内容</th><th>支付方式</th><th>状态</th><th>订单金额</th></tr></thead><tbody>';data.orders.forEach(function(order){var products=(order.items||[]).map(function(item){return '<div class="order-product"><b>'+esc(item.product_name)+'</b><br><small>SKU：'+esc(item.sku)+'　数量：'+esc(item.quantity)+'　小计：'+money(item.total,order.currency)+'</small></div>'}).join('')||'—';html+='<tr><td><b>'+esc(order.order_number)+'</b></td><td>'+esc(order.order_created_at||'—')+'</td><td>'+esc(order.paid_at||'—')+'</td><td>'+esc(order.customer_name)+'<br><small>'+esc(order.customer_email)+'</small></td><td class="order-products">'+products+'</td><td>'+esc(order.payment_method)+'</td><td>'+esc(order.status)+'</td><td class="text-right"><b>'+money(order.total_amount,order.currency)+'</b></td></tr>'});html+='</tbody></table></div>'+pageButtons(data.pagination);body.html(html)}).fail(function(xhr){body.html('<div class="order-empty text-danger"><i class="fa fa-exclamation-circle"></i> '+esc((xhr.responseJSON&&xhr.responseJSON.message)||'订单加载失败，请稍后重试')+'</div>')})}
 document.addEventListener('click',function(e){var button=e.target.closest('.order-count-link');if(button){current={date:button.dataset.orderDate,storeId:button.dataset.storeId,storeName:button.dataset.storeName,timezone:button.dataset.timezone};title.text(current.storeName+' · '+current.date+' 订单明细');modal.modal('show');load(1);return}var pager=e.target.closest('[data-order-page]');if(pager&&!pager.disabled)load(Number(pager.dataset.orderPage))});
})(jQuery);
</script>
@endpush
@endunless

@include('portals.partials.report-calculations', ['calculationConfig' => [
    'kind' => 'performance',
    'formula' => $performanceFormula,
    'misc' => true,
    'transaction' => \App\Models\FashionLogisticsOrder::usesNbcTransactionAmount($operationProject['code']),
]])
