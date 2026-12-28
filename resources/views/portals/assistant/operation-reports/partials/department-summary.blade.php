@php
    $departmentRows = collect($departmentSummaryRows ?? []);
    $orders = (int) $departmentRows->sum('order_count');
    $revenue = (float) $departmentRows->sum('revenue');
    $adSpend = (float) $departmentRows->sum('ad_spend');
    $cost = (float) $departmentRows->sum('cost');
    $roi = $adSpend > 0 ? $revenue / $adSpend : null;
@endphp
<div class="report-note"><i class="fa fa-sitemap"></i> 部门汇总模式按当前筛选时间范围合并统计，每个部门只显示一行。</div>
<div class="box assistant-report-box subscription-results">
    <div class="box-header with-border">
        <h3 class="box-title">部门汇总 <small>{{ $dateFrom }} 至 {{ $dateTo }}</small></h3>
        <button type="button" class="btn btn-info btn-sm report-image-download" data-report-image-download="department">
            <i class="fa fa-sitemap"></i> <span>下载部门汇总</span>
        </button>
    </div>
    <div class="box-body no-padding report-table-wrap"><table id="assistant-report-table" class="table table-bordered table-hover report-table">
        <thead><tr><th>项目名</th><th>媒体</th><th>团队</th><th>订单量</th><th>销售额($)</th><th>客单价($)</th><th>广告费($)</th><th>服务费($)</th><th>店铺手续费($)</th><th>杂费</th><th>ROI</th><th>毛利($)</th></tr></thead>
        <tbody>
        @forelse($departmentRows as $row)
            <tr><td>Shopify 订阅</td><td>{{ $row['media'] }}</td><td>{{ $row['department'] }}</td><td class="text-right">{{ $row['order_count'] }}</td><td class="money">${{ number_format($row['revenue'], 2) }}</td><td class="money">{{ $row['aov'] === null ? '—' : '$'.number_format($row['aov'], 2) }}</td><td class="money">${{ number_format($row['ad_spend'], 2) }}</td><td class="money">${{ number_format($row['service_fee'], 2) }}</td><td class="money">${{ number_format($row['store_fee'], 2) }}</td><td class="money">¥{{ number_format($row['misc_fee_rmb'], 2) }}</td><td class="text-center">{{ $row['roi'] === null ? '—' : number_format($row['roi'], 2) }}</td><td class="money">${{ number_format($row['profit'], 2) }}</td></tr>
        @empty
            <tr><td colspan="12" class="empty-report"><i class="fa fa-inbox fa-2x"></i><br><br>当前查询范围没有部门数据</td></tr>
        @endforelse
        </tbody>
        @if($departmentRows->isNotEmpty())
            <tfoot><tr><th colspan="3">合计</th><th>{{ $orders }}</th><th>${{ number_format($revenue, 2) }}</th><th>{{ $orders > 0 ? '$'.number_format($revenue / $orders, 2) : '—' }}</th><th>${{ number_format($adSpend, 2) }}</th><th>$0.00</th><th>$0.00</th><th>¥0.00</th><th>{{ $roi === null ? '—' : number_format($roi, 2) }}</th><th>${{ number_format($departmentRows->sum('profit'), 2) }}</th></tr></tfoot>
        @endif
    </table></div>
</div>
