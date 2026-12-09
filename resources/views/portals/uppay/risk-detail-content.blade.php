<header class="risk-task-heading">
    <div class="risk-task-title">
        <h2 id="uppay-risk-detail-title">{{ $row->domain }} · {{ $row->project }}</h2>
        <small>叶总支付 · {{ $accountOptions[$row->account] ?? ($row->account ?: '全部账户') }} · {{ $rangeLabel }}</small>
    </div>
    <button type="button" class="btn btn-default btn-sm" data-risk-close>关闭</button>
</header>
<div class="risk-task-body">
    <div class="risk-domain">
        <strong>{{ $row->domain }}</strong><small>{{ $row->project }}</small>
        @if($row->owner)<small>运营：{{ $row->owner }}</small>@endif
        @if($row->team_name)<small>团队：{{ $row->team_name }}</small>@endif
        @if($row->region_label)<small>地区：{{ $row->region_label }}</small>@endif
    </div>
    <p>负责人 {{ $row->owner ?: '待分配' }} · 已结算 {{ number_format($row->settled) }} / {{ number_format($row->orders) }} 笔</p>
    <div class="finance-table-wrap finance-ui-scroll">
        <table class="table table-condensed finance-ui-table risk-table">
            <thead><tr><th>币种</th><th>订单范围</th><th>基准日</th><th>成功订单</th><th>预估合计占比</th><th>参考样本数</th><th>中位数</th><th>去极值平均值</th><th>P75 黄线</th><th>P85 红线</th><th>预警状态</th></tr></thead>
            <tbody><tr>
                <td>{{ $row->currency ?: '—' }}</td><td>{{ $rangeLabel }}<br>{{ $batch->orders_from }} 至 {{ $batch->orders_to }}</td>
                <td>{{ $baseDate }}</td><td>{{ number_format($row->orders) }}</td><td>{{ \App\Portals\Uppay\RiskDisplay::percent($row->ratio) }}</td>
                <td>{{ $row->peers ?? '—' }}</td><td>{{ \App\Portals\Uppay\RiskDisplay::percent($row->median) }}</td>
                <td>{{ \App\Portals\Uppay\RiskDisplay::percent($row->trimmed_mean) }}</td>
                <td>{{ \App\Portals\Uppay\RiskDisplay::percent($row->yellow_line) }}</td><td>{{ \App\Portals\Uppay\RiskDisplay::percent($row->red_line) }}</td>
                <td><span class="risk-level risk-{{ $row->status }}">{{ $row->status === 'red' ? '红色异常' : '黄色关注' }}</span></td>
            </tr></tbody>
        </table>
    </div>
</div>
