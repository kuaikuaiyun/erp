@php
    $operator = $fashion ? $report->submitter_name : $report->operator_name;
    $team = $fashion ? $report->review_team_names : ($report->operation_department_name ?: $report->operationDepartment?->name);
    $reviewer = $fashion ? $report->reviewer_name : ($report->reviewer?->name ?: $report->reviewer?->username);
    $date = $report->report_date->format('Y-m-d');
    $submitted = $fashion ? $report->created_at : $report->submitted_at;
    $status = $report->trashed() ? 'deleted' : $report->status;
    $entries = $fashion ? $report->adSpendEntries : collect($report->advertising_rows ?: []);
    $mediaKey = $fashion ? 'media' : 'media_source';
    $channels = $entries->pluck($mediaKey)->filter()->unique();
    $spend = $fashion ? $report->total_ad_spend_usd : $report->actual_ad_spend;
    $roi = $fashion ? $report->fashion_roi : ($spend > 0 ? collect($report->metric_rows)->sum('first_total_revenue') / $spend : null);
@endphp
<article class="audit-record">
    <div class="audit-grid">
        <div class="audit-check">
            @if($status === 'pending')
                <input class="report-checkbox" type="checkbox" name="report_ids[]" value="{{ $report->id }}" aria-label="{{ $operator }} {{ $date }}">
            @endif
        </div>
        <div class="audit-person"><strong>{{ $operator }}</strong><small>{{ $team ?: '—' }}</small></div>
        <div class="audit-date">{{ $date }}<small>{{ $submitted?->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i') ?: '—' }}</small></div>
        <div class="audit-media">
            @if($entries->isNotEmpty())
                <span title="{{ $channels->join(' / ') }}">{{ $channels->first() ?: '未填写媒体' }}{{ $channels->count() > 1 ? ' +'.($channels->count()-1) : '' }}</span>
                <button type="button" aria-expanded="false" aria-controls="entries-{{ $report->id }}">{{ __('advertising.entry_count', ['count' => $entries->count()]) }} <i class="fa fa-angle-down"></i></button>
            @else
                <small>暂无广告费明细</small>
            @endif
        </div>
        <div class="audit-num audit-spend"><em>实际广告费</em>${{ number_format((float)$spend, 2) }}</div>
        <div class="audit-num"><em>{{ $fashion ? 'ROI' : '首单 ROI' }}</em>{{ $roi !== null ? number_format((float)$roi, 2) : '—' }}</div>
        <div class="audit-num">
            @if($fashion)
                <em>营业额 / 订单量</em>${{ number_format((float)$report->fashion_revenue, 2) }}
                <small>{{ (int)$report->fashion_order_count }} 单</small>
            @else
                <em>首单 / 整体利润</em>${{ number_format((float)$report->first_profit, 2) }}
                <small>${{ number_format((float)$report->overall_profit, 2) }}</small>
            @endif
        </div>
        <div class="audit-progress">
            <span class="audit-state {{ $status }}">{{ $report->trashed() ? '已删除' : $report->statusLabel() }}</span>
            @if($reviewer || $report->reviewed_at)
                <small>{{ $reviewer }} {{ $report->reviewed_at?->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i') }}</small>
            @endif
        </div>
        <div class="audit-links">
            <a href="{{ route($auditRoute.'.show', $report) }}">查看</a>
            @unless($report->trashed())
                <button type="button" class="js-delete-report" data-url="{{ route($auditRoute.'.destroy', $report) }}" data-operator="{{ $operator }}" data-date="{{ $date }}">删除</button>
            @endunless
        </div>
    </div>
    @if($report->status === 'rejected' && $report->review_reason)
        <div class="audit-reason">不通过理由 · {{ $report->review_reason }}</div>
    @endif
    @if($entries->isNotEmpty())
        <div class="audit-entries" id="entries-{{ $report->id }}" hidden>
            @foreach($entries as $entry)
                @php
                    $book = (float)data_get($entry, $fashion ? 'book_spend_usd' : 'book_spend');
                    $coef = (float)data_get($entry, 'settlement_coefficient');
                    $fee = (float)(data_get($entry, $fashion ? 'fee_usd' : 'handling_fee') ?? $book * $coef);
                    $actual = (float)(data_get($entry, $fashion ? 'actual_spend_usd' : 'actual_spend') ?? $book + $fee);
                    $zone = data_get($entry, 'timezone');
                @endphp
                <div class="audit-entry">
                    <div><b>{{ data_get($entry, $mediaKey) ?: '未填写媒体' }}</b><small>{{ data_get($entry, 'agency') ?: '未填写代理' }}</small></div>
                    <div>{{ data_get($entry, 'account_name') ?: '—' }}<small>账户编号 {{ data_get($entry, 'account_number') ?: '—' }}</small></div>
                    <div>@include('portals.assistant.partials.advertising-review-store')<small>账号时区 {{ $zone ? 'UTC'.$zone : '—' }}</small></div>
                    <div><small>账面广告费</small>${{ number_format($book, 2) }}</div>
                    <div><small>结算系数</small>{{ number_format($coef, 4) }}</div>
                    <div><small>手续费</small>${{ number_format($fee, 2) }}</div>
                    <div><small>实际广告费</small><b>${{ number_format($actual, 2) }}</b>
                        @if($fashion && (float)$entry->misc_fee_rmb !== 0.0)
                            <small>杂费 ¥{{ number_format((float)$entry->misc_fee_rmb, 2) }}</small>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</article>
