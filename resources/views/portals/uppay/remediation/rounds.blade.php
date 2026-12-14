@php
    use App\Portals\Uppay\RiskRemediation;
@endphp
@if($rounds->isEmpty())
    <p class="risk-muted">{{ $empty }}</p>
@else
    <div class="finance-table-wrap finance-ui-scroll">
        <table class="table finance-ui-table risk-table">
            <thead><tr>
                <th scope="col">整改单 / 归属</th><th scope="col">域名负责人</th><th scope="col">触发记录</th>
                <th scope="col">整改状态 / 处理人</th><th scope="col">操作</th>
            </tr></thead>
            <tbody>
                @foreach($rounds as $case)
                    @php
                        $alerts = $badges->get($case->id, collect());
                        $dates = $alerts->groupBy('covered_through');
                        $periodNames = static fn ($checks) => $checks->pluck('period')->unique()->sort()->map(fn ($period) => $period.'天')->implode('、');
                        $action = RiskRemediation::canOperate($user, $case) ? match ($case->status) {
                            'pending' => '去处理', 'working' => '填写整改反馈', 'review' => '去复核', default => '查看详情',
                        } : '查看详情';
                    @endphp
                    <tr>
                        <td class="risk-domain"><strong>#{{ $case->id }} · {{ $case->project }}</strong>@include('portals.uppay.remediation.scope')</td>
                        <td>{{ $owners->get($case->group_id) ?: '待确认' }}</td>
                        <td class="risk-domain">
                            @if($case->status !== 'closed')
                                @include('portals.uppay.remediation.periods')
                            @endif
                            <small>{{ $periodNames($alerts) }} · 最近 {{ $case->last_alert_on }}</small>
                            @if($dates->count() > 1)
                                <details class="risk-remediation-dates">
                                    <summary>{{ $dates->count() }} 个预警基准日 · 最近 {{ $case->last_alert_on }}</summary>
                                    <ul>
                                        @foreach($dates as $date => $checks)
                                            <li><time datetime="{{ $date }}">{{ $date }}</time> · {{ $periodNames($checks) }}</li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </td>
                        <td class="risk-domain"><strong>{{ RiskRemediation::STATUSES[$case->status] }}</strong><small>{{ $case->assignee_name ?: '待认领' }}</small></td>
                        <td class="text-nowrap"><a href="{{ route('uppay.risk.remediation.show', $case->id) }}">{{ $action }}</a></td>
                    </tr>
                    @if($feedback->has($case->id))
                        <tr><td colspan="5">
                            @foreach($feedback->get($case->id)->reverse() as $event)
                                <p class="risk-remediation-note"><strong>{{ $event->action === 'submit' ? '整改措施' : '结案意见' }}</strong> · {{ $event->note }}</p>
                            @endforeach
                        </td></tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>
@endif
