@extends('portals.uppay.remediation.layout')

@section('remediation_content')
@php
    use App\Portals\Uppay\RiskDisplay;
    use App\Portals\Uppay\RiskRemediation;
    $canClose = $review->isNotEmpty() && $review->every(fn ($slot) => $slot['recovered']);
    $actions = match ($case->status) {
        'pending' => ['start'], 'working' => ['submit'], 'review' => ['close', 'return', 'exception'], default => [],
    };
@endphp
@if(session('success'))<p class="alert alert-success" role="status">{{ session('success') }}</p>@endif
@if(isset($errors) && $errors->any())
    <div class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
@endif
<section class="risk-panel">
    <header class="risk-task-heading">
        <div class="risk-task-title risk-domain">
            <h2>{{ $case->domain }} · {{ $case->project }}</h2>
            @include('portals.uppay.remediation.scope')
            <small>域名负责人 {{ $domainOwner ?: '待确认' }} · 整改 #{{ $case->id }} · {{ RiskRemediation::STATUSES[$case->status] }} · 处理人 {{ $case->assignee_name ?: '待认领' }}</small>
        </div>
        <a class="btn btn-default" href="{{ route('uppay.risk.remediation.domain', $case->domain) }}">返回域名整改</a>
    </header>
    <div class="risk-content">
        <nav class="risk-remediation-rounds" aria-label="关联整改记录">
            @if($case->previous_id)<a href="{{ route('uppay.risk.remediation.show', $case->previous_id) }}">上一轮整改 #{{ $case->previous_id }}</a>@endif
            @if($next)<a href="{{ route('uppay.risk.remediation.show', $next) }}">下一轮整改 #{{ $next }}</a>@endif
        </nav>
        <p>首次预警 {{ $case->first_alert_on }} · 最近预警 {{ $case->last_alert_on }}</p>
        @if($review->isNotEmpty())
            <section class="risk-section">
                <h3>复核结果</h3>
                <p class="risk-muted">使用基准日晚于 {{ $case->review_after }} 的正常结果复核各触发周期和账户。</p>
                <div class="finance-table-wrap finance-ui-scroll risk-remediation-review" tabindex="0" aria-label="复核结果">
                    <table class="table finance-ui-table risk-table">
                        <thead><tr><th scope="col">周期</th><th scope="col">账户</th><th scope="col">币种</th><th scope="col">订单日期</th><th scope="col">基准日</th><th scope="col">接口状态</th><th scope="col">复核</th></tr></thead>
                        <tbody>
                        @foreach($review as $slot)
                            <tr>
                                <td>{{ $slot['alert']->period }}天</td><td>{{ $slot['source']['account_label'] }}</td><td>{{ $slot['source']['currency'] ?: '—' }}</td>
                                <td class="text-nowrap">{{ $slot['result'] ? $slot['source']['orders_from'].' 至 '.$slot['source']['orders_to'] : '—' }}</td>
                                <td class="text-nowrap">{{ $slot['result']->covered_through ?? '—' }}</td>
                                <td>{{ $slot['result'] ? (RiskRemediation::CHECK_STATUSES[$slot['result']->status] ?? $slot['result']->status) : '当前批次未返回' }}</td>
                                <td>{{ $slot['recovered'] ? '恢复' : '待确认' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
        @if($canOperate && $actions !== [])
            {{-- Keep the clicked button enabled until the browser includes its action in the POST. --}}
            <form class="risk-section" action="{{ route('uppay.risk.remediation.act', $case->id) }}" method="post" data-loading="off">
                @csrf
                @if($case->status !== 'pending')
                    <div class="form-group">
                        <label for="remediation-note">{{ $case->status === 'working' ? '整改措施' : '复核意见或结案原因' }}</label>
                        <textarea class="form-control" id="remediation-note" name="note" rows="3" maxlength="4000" required>{{ old('note') }}</textarea>
                    </div>
                @endif
                <div class="risk-remediation-actions">
                    @foreach($actions as $action)
                        <button class="btn {{ in_array($action, ['start', 'submit', 'close'], true) ? 'btn-primary' : 'btn-default' }}" name="action" value="{{ $action }}" type="submit" @disabled($action === 'close' && !$canClose)>
                            {{ RiskRemediation::ACTIONS[$action] }}
                        </button>
                    @endforeach
                </div>
            </form>
        @endif
        <section class="risk-section">
            <h3>整改时间线</h3>
            <ol class="risk-remediation-timeline">
                @forelse($timeline as $item)
                    @php($entry = $item['entry'])
                    <li>
                        <time class="risk-muted">{{ \Illuminate\Support\Carbon::parse($entry->created_at)->setTimezone('Asia/Shanghai')->format('Y-m-d H:i') }}</time>
                        @if($item['kind'] === 'check')
                            @php($source = RiskRemediation::source($entry))
                            <strong>{{ $entry->period }}天 · {{ $source['account_label'] }} · {{ $source['currency'] ?: '—' }}</strong>
                            <span class="risk-level risk-{{ $entry->status }}">{{ RiskRemediation::CHECK_STATUSES[$entry->status] ?? $entry->status }}</span>
                            @if(!$entry->is_current)<small class="risk-muted">历史批次</small>@endif
                            <p title="接口版本 {{ $entry->revision }}">检查 #{{ $entry->check_id }} · 基准日 {{ $entry->covered_through }} · 订单 {{ $source['orders_from'] }} 至 {{ $source['orders_to'] }}</p>
                            <p>成功 {{ number_format($source['orders']) }} 笔 · 已结算 {{ number_format($source['settled']) }} 笔 · 预估合计占比 {{ RiskDisplay::percent($source['ratio']) }} · P75 {{ RiskDisplay::percent($source['yellow_line']) }} · P85 {{ RiskDisplay::percent($source['red_line']) }}</p>
                            <p class="risk-muted">参考样本 {{ $source['peers'] }} · 中位数 {{ RiskDisplay::percent($source['median']) }} · 去极值平均值 {{ RiskDisplay::percent($source['trimmed_mean']) }}</p>
                        @else
                            <strong>{{ RiskRemediation::ACTIONS[$entry->action] }} · {{ $entry->actor_name }}</strong>
                            @if($entry->note)<p class="risk-remediation-note">{{ $entry->note }}</p>@endif
                            @if($item['review']->isNotEmpty())
                                <details class="risk-remediation-evidence">
                                    <summary>查看结案时的检查结果</summary>
                                    <ul>
                                        @foreach($item['review'] as $evidence)
                                            @php($source = RiskRemediation::source($evidence))
                                            <li>{{ $evidence->period }}天 · {{ $source['account_label'] }} · {{ $source['currency'] ?: '—' }} · {{ RiskRemediation::CHECK_STATUSES[$evidence->status] ?? $evidence->status }} · 基准日 {{ $evidence->covered_through }} · 检查 #{{ $evidence->check_id }}</li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        @endif
                    </li>
                @empty
                    <li>暂无记录。</li>
                @endforelse
            </ol>
            {{ $timeline->links('pagination::bootstrap-4') }}
        </section>
    </div>
</section>
@endsection
