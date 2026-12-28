@php
    $departmentRows = collect($departmentSummaryRows ?? []);
    $departmentOrders = (int) $departmentRows->sum('order_count');
    $departmentRevenue = (float) $departmentRows->sum('revenue');
    $departmentSpend = (float) $departmentRows->sum('ad_spend');
    $departmentService = (float) $departmentRows->sum('service_fee');
    $departmentStore = (float) $departmentRows->sum('store_fee');
    $departmentProfit = (float) $departmentRows->sum('profit_rmb');
    $departmentRoi = ($departmentSpend + $departmentService) > 0 ? $departmentRevenue / ($departmentSpend + $departmentService) : null;
@endphp
<div class="department-inline-summary">
    <div class="report-note"><i class="fa fa-sitemap"></i> 部门汇总模式按当前筛选时间范围合并统计，每个部门只显示一行，合计与上方报表总计保持一致。</div>
    <div class="report-summary">
        <div class="report-card"><span>部门数</span><strong>{{ $departmentRows->count() }}</strong></div>
        <div class="report-card"><span>订单量</span><strong>{{ $departmentOrders }}</strong></div>
        <div class="report-card"><span>销售额</span><strong>${{ number_format($departmentRevenue, 2) }}</strong></div>
        <div class="report-card"><span>广告费</span><strong>${{ number_format($departmentSpend, 2) }}</strong></div>
        <div class="report-card"><span>ROI</span><strong>{{ $departmentRoi === null ? '—' : number_format($departmentRoi, 2) }}</strong></div>
    </div>
    <div class="box fashion-report-box">
        <div class="box-header with-border"><h3 class="box-title">部门汇总 <small>{{ $filters['date_from'] }} 至 {{ $filters['date_to'] }}</small></h3></div>
        <div class="table-responsive"><table class="table table-bordered fashion-report-table department-summary-table">
            <thead><tr><th>项目名</th><th>媒体</th><th>部门</th><th>订单量</th><th>销售额($)</th><th>客单价($)</th><th>广告费($)</th><th>服务费($)</th><th>店铺手续费($)</th><th>杂费（RMB）</th><th>ROI</th><th>毛利（RMB）</th></tr></thead>
            <tbody>
            @forelse($departmentRows as $row)
                <tr><td>{{ $reportProject['name'] ?? '—' }}</td><td>{{ $row['media'] ?? '合并媒体' }}</td><td>{{ $row['department'] ?? '未分配部门' }}</td><td class="text-right">{{ $row['order_count'] }}</td><td class="text-right">${{ number_format($row['revenue'], 2) }}</td><td class="text-right">{{ $row['aov'] === null ? '—' : '$'.number_format($row['aov'], 2) }}</td><td class="text-right">${{ number_format($row['ad_spend'], 2) }}</td><td class="text-right">${{ number_format($row['service_fee'], 2) }}</td><td class="text-right">${{ number_format($row['store_fee'], 2) }}</td><td class="text-right">¥{{ number_format($row['misc_fee_rmb'], 2) }}</td><td class="text-center">{{ $row['roi'] === null ? '—' : number_format($row['roi'], 2) }}</td><td class="text-right">¥{{ number_format($row['profit_rmb'], 2) }}</td></tr>
            @empty
                <tr><td colspan="12" class="empty"><i class="fa fa-inbox fa-2x"></i><br>当前筛选范围暂无部门数据</td></tr>
            @endforelse
            </tbody>
            @if($departmentRows->isNotEmpty())
                <tfoot><tr><th colspan="3">合计</th><th>{{ $departmentOrders }}</th><th>${{ number_format($departmentRevenue, 2) }}</th><th>{{ $departmentOrders > 0 ? '$'.number_format($departmentRevenue / $departmentOrders, 2) : '—' }}</th><th>${{ number_format($departmentSpend, 2) }}</th><th>${{ number_format($departmentService, 2) }}</th><th>${{ number_format($departmentStore, 2) }}</th><th>¥{{ number_format($departmentRows->sum('misc_fee_rmb'), 2) }}</th><th>{{ $departmentRoi === null ? '—' : number_format($departmentRoi, 2) }}</th><th>¥{{ number_format($departmentProfit, 2) }}</th></tr></tfoot>
            @endif
        </table></div>
    </div>
</div>
