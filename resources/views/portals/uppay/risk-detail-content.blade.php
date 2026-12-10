@php
    $rangeLabel = $batch->range_label ?? '下单后第 0–'.$period.' 天';
    $baseDate = $batch->covered_through ?? $batch->orders_to ?? '—';
@endphp
<header class="risk-task-heading">
    <div class="risk-task-title">
        <h2 id="uppay-risk-detail-title">{{ $row->domain }} · {{ $row->project }}</h2>
        <small>叶总支付 · {{ $accountLabel }} · {{ $rangeLabel }}@if(isset($batch->check_id)) · 检查 #{{ $batch->check_id }}@endif</small>
    </div>
    @if($showClose ?? false)<button type="button" class="btn btn-default btn-sm" data-risk-close>关闭</button>@endif
</header>
<div class="risk-task-body">
    <div class="risk-domain">@include('portals.uppay.risk-result-identity')</div>
    <p>负责人 {{ $row->owner ?: '待分配' }} · 已结算 {{ number_format($row->settled) }} / {{ number_format($row->orders) }} 笔</p>
    @if(isset($remediationCases[$row->id]))
        <p><a href="{{ route('uppay.risk.remediation.show', $remediationCases[$row->id]->id) }}">查看整改记录 #{{ $remediationCases[$row->id]->id }}</a></p>
    @endif
    <div class="finance-table-wrap finance-ui-scroll">
        <table class="table table-condensed finance-ui-table risk-table">
            <thead><tr><th>币种</th><th>{{ ($batch->transaction_window ?? false) ? '交易日期范围' : '订单范围' }}</th><th>基准日</th><th>成功订单</th><th>预估合计占比</th><th>参考样本数</th><th>中位数</th><th>去极值平均值</th><th>P75 黄线</th><th>P85 红线</th><th>预警状态</th></tr></thead>
            <tbody><tr>@include('portals.uppay.risk-result-metrics')</tr></tbody>
        </table>
    </div>
    @if($row->dimension === 'owner')
        @php
            $domains = collect($row->visible_links ?? [])->filter(fn ($link) => filled($link['domain']))->keyBy('domain')->sortKeys(SORT_NATURAL | SORT_FLAG_CASE);
        @endphp
        <h3>域名明细</h3>
        @if(isset($row->original_owner) && $row->original_owner !== $row->domain)
            <p class="risk-muted">检查时统计运营 · {{ $row->original_owner }}</p>
        @endif
        @if($domains->isEmpty())
            <p class="risk-muted">该检查范围内暂无可显示的域名。</p>
        @else
            <div class="finance-table-wrap finance-ui-scroll">
                <table class="table table-condensed finance-table risk-table" aria-label="域名明细">
                    <thead><tr><th scope="col">域名</th><th scope="col">币种</th>
                        @foreach(['成功订单', '已结算', '预估合计占比'] as $column)
                            <th scope="col" class="text-right">
                                <button type="button" class="btn btn-link btn-xs risk-column-sort" data-risk-domain-sort aria-label="按{{ $column }}排序">
                                    {{ $column }} <i class="fa fa-sort" aria-hidden="true"></i>
                                </button>
                            </th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                    @foreach($domains as $domain => $link)
                        @php
                            $metrics = $link['metrics'] ?? null;
                            $ratio = $metrics['ratio'] ?? null;
                            $level = match (true) {
                                $ratio !== null && isset($row->red_line) && bccomp($ratio, $row->red_line, 18) > 0 => 'red',
                                $ratio !== null && isset($row->yellow_line) && bccomp($ratio, $row->yellow_line, 18) > 0 => 'yellow',
                                default => null,
                            };
                        @endphp
                        <tr>
                            <th scope="row">{{ $domain }}</th><td>{{ $row->currency ?: '—' }}</td>
                            <td class="text-right" data-sort-value="{{ $metrics['orders'] ?? '' }}">{{ $metrics === null ? '—' : number_format($metrics['orders']) }}</td>
                            <td class="text-right" data-sort-value="{{ $metrics['settled'] ?? '' }}">{{ $metrics === null ? '—' : number_format($metrics['settled']) }}</td>
                            <td class="text-right" data-sort-value="{{ $ratio }}">
                                @if($level)
                                    <span class="risk-level risk-{{ $level }}" title="{{ $level === 'red' ? '超过 P85 红线' : '超过 P75 黄线' }}">{{ \App\Portals\Uppay\RiskDisplay::percent($ratio) }}</span>
                                @else
                                    {{ \App\Portals\Uppay\RiskDisplay::percent($ratio) }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif
</div>
