@extends('portals.uppay.remediation.layout')

@section('remediation_content')
@php
    use App\Portals\Uppay\RiskRemediation;
@endphp
<section class="risk-panel">
    <div class="risk-content">
        <form class="risk-form risk-check-bar" method="get" action="{{ route('uppay.risk.remediation.index') }}" aria-label="筛选整改记录">
            <input type="hidden" name="per_page" value="{{ $domains->perPage() }}">
            <div class="form-group risk-check-search">
                <label for="remediation-search">域名或项目</label>
                <input class="form-control" id="remediation-search" type="search" name="q" value="{{ $keyword }}" maxlength="191">
            </div>
            <div class="form-group">
                <label for="remediation-status">整改状态</label>
                <select class="form-control" id="remediation-status" name="status">
                    @foreach(['active' => '全部未结案', 'all' => '全部轮次'] + RiskRemediation::STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="remediation-alert-from">预警基准日从</label>
                <input class="form-control" id="remediation-alert-from" type="date" name="alert_from" value="{{ $alertFrom }}">
            </div>
            <div class="form-group">
                <label for="remediation-alert-to">至</label>
                <input class="form-control" id="remediation-alert-to" type="date" name="alert_to" value="{{ $alertTo }}" aria-label="预警基准日结束">
            </div>
            <button class="btn btn-primary" type="submit"><i class="fa fa-search" aria-hidden="true"></i> 查询</button>
            @if($keyword !== '' || $status !== 'active' || $dateFiltered)
                <a class="btn btn-default" href="{{ route('uppay.risk.remediation.index', ['per_page' => $domains->perPage()]) }}">重置</a>
            @endif
        </form>
        @if(isset($errors) && ($errors->has('alert_from') || $errors->has('alert_to')))
            <p class="alert alert-danger" role="alert">{{ $errors->first('alert_from') ?: $errors->first('alert_to') }}</p>
        @endif
        <div class="finance-table-wrap finance-ui-scroll" tabindex="0" aria-label="整改台账，可滚动查看更多">
            <table class="table finance-ui-table risk-table">
                <thead><tr>
                    <th scope="col">域名 / 项目</th><th scope="col">域名负责人</th><th scope="col">{{ $dateFiltered ? '所选日期超线周期' : '当前超线周期' }}</th>
                    <th scope="col">整改状态 / 处理人</th><th scope="col">历史整改</th><th scope="col">操作</th>
                </tr></thead>
                <tbody>
                @forelse($domains as $entry)
                    @php
                        $rounds = $roundsByDomain->get($entry->domain, collect());
                        $case = $rounds->first();
                        $alerts = $rounds->flatMap(fn ($round) => $badges->get($round->id, collect()));
                        $responsible = $rounds->map(fn ($round) => $owners->get($round->group_id))->filter()->unique();
                        $closedCount = $closedCounts->get($entry->domain, 0);
                        $domainUrl = route('uppay.risk.remediation.domain', $entry->domain);
                    @endphp
                    <tr>
                        <td class="risk-domain"><a href="{{ $domainUrl }}"><strong>{{ $entry->domain }}</strong></a><small>{{ $rounds->pluck('project')->unique()->implode('、') }}</small></td>
                        <td>{{ $responsible->isEmpty() ? '待确认' : $responsible->implode('、') }}</td>
                        <td>
                            @include('portals.uppay.remediation.periods')
                            <small class="risk-muted">最近基准日 {{ $entry->latest_alert }}</small>
                        </td>
                        <td class="risk-domain">
                            @if($rounds->count() === 1)
                                <strong>{{ RiskRemediation::STATUSES[$case->status] }}</strong><small>{{ $case->assignee_name ?: '待认领' }}</small>
                            @elseif($case)
                                @foreach($rounds->countBy('status') as $roundStatus => $count)
                                    <small>{{ RiskRemediation::STATUSES[$roundStatus] }} {{ $count }} 单</small>
                                @endforeach
                            @endif
                        </td>
                        <td class="text-nowrap">
                            @if($closedCount)
                                <a href="{{ $domainUrl }}#remediation-history">已结案 {{ $closedCount }} 轮</a>
                            @else
                                <span class="risk-muted">暂无</span>
                            @endif
                        </td>
                        <td class="text-nowrap"><a href="{{ $domainUrl }}">查看整改</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6">当前筛选下暂无可查看的整改记录。</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('portals.uppay.risk-pagination', [
            'alerts' => $domains, 'paginationLabel' => '整改台账分页', 'resultUnit' => '个域名',
            'showPageJump' => false, 'submitPageSize' => true,
        ])
    </div>
</section>
@endsection
