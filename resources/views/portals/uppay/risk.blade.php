@extends('portal.layout')
@section('page_title', $period.'天 · 域名风控')

@section('body_class', 'uppay-risk-page')
@push('styles')
<link rel="stylesheet" href="{{ asset('assets/erp/uppay-domain-risk.css') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/uppay-domain-risk.css')), 0, 12) }}">
@endpush
@push('scripts')
<script defer src="{{ asset('assets/erp/uppay-domain-risk-filters.js') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/uppay-domain-risk-filters.js')), 0, 12) }}"></script>
@endpush

@section('content')
<section class="content-header"><h1>域名风控 · {{ $period }}天</h1></section>
<section class="content finance-content domain-risk">
    <script type="application/json" data-risk-facet-data>@json($facetLinks->all())</script>
    <section class="risk-panel">
        <div class="risk-header">
            <form class="risk-channel" method="get">
                <span class="risk-icon"><i class="fa fa-shield" aria-hidden="true"></i></span>
                <div class="form-group"><label for="risk-channel">支付通道</label><select class="form-control" id="risk-channel"><option>叶总支付</option></select></div>
                <div class="form-group"><label for="risk-account">通道账户</label>
                    <select class="form-control" id="risk-account" name="account" onchange="this.form.submit()">
                        <option value="">全部账户</option>
                        @foreach($accountOptions as $account)<option value="{{ $account }}" @selected(($filters['account'] ?? '') === $account)>{{ $account }}</option>@endforeach
                    </select>
                </div>
                <input type="hidden" name="dimension" value="{{ $dimension }}">
            </form>
            <dl class="risk-meta">
                <div><dt>最新账单交易日</dt><dd>{{ $batch->orders_to ?? '—' }}</dd></div>
                <div><dt>最近检查</dt><dd>{{ $batch?->checked_at ? \Carbon\CarbonImmutable::parse($batch->checked_at, 'UTC')->setTimezone('Asia/Shanghai')->format('Y-m-d H:i') : '—' }}</dd></div>
            </dl>
        </div>
        <nav class="risk-tabs" aria-label="域名风控"><a href="{{ route('uppay.risk.index', $period) }}">检查结果</a></nav>
        <div class="risk-content">
        <form class="risk-check-bar" method="get">
            <input type="hidden" name="account" value="{{ $filters['account'] ?? '' }}">
            <input type="hidden" name="per_page" value="{{ $alerts->perPage() }}">
            <div class="risk-form">
                <div class="form-group risk-range"><label for="risk-range">检查范围</label><input class="form-control" id="risk-range" value="下单后第 0–{{ $period }} 天" readonly></div>
                <a class="btn btn-default" href="{{ route('uppay.risk.index', ['period' => $period, 'account' => $filters['account'] ?? '', 'dimension' => $dimension, 'per_page' => $alerts->perPage()]) }}">查看最新结果</a>
                <div class="form-group risk-dimension-filter"><label for="risk-dimension">结果维度</label>
                    <select class="form-control" id="risk-dimension" name="dimension" data-risk-dimension>
                        @foreach($dimensions as $value => $label)<option value="{{ $value }}" @selected($dimension === $value)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="form-group risk-check-search"><label for="risk-q">搜索</label><input class="form-control" id="risk-q" type="search" name="q" placeholder="项目、域名、运营、团队或地区" value="{{ $filters['q'] ?? '' }}"></div>
                <div class="form-group"><label for="risk-currency">币种</label>
                    <select class="form-control" id="risk-currency" name="currency">
                        <option value="">全部币种</option>
                        @foreach($facets['currency'] as $value)<option value="{{ $value }}" @selected(($filters['currency'] ?? '') === $value)>{{ $value }}</option>@endforeach
                    </select>
                </div>
                <div class="form-group"><label for="risk-status">预警状态</label>
                    <select class="form-control" id="risk-status" name="status">
                        <option value="">全部状态</option>
                        <option value="yellow" @selected(($filters['status'] ?? '') === 'yellow')>黄色关注</option>
                        <option value="red" @selected(($filters['status'] ?? '') === 'red')>红色异常</option>
                    </select>
                </div>
                <div class="risk-filter-actions">
                    <button class="btn btn-primary" type="submit"><i class="fa fa-search" aria-hidden="true"></i> 查询</button>
                    <a class="btn btn-default" href="{{ route('uppay.risk.index', ['period' => $period, 'account' => $filters['account'] ?? '']) }}">重置</a>
                </div>
            </div>
            <div class="risk-facet-row" data-risk-facets>
                @foreach(['project' => '项目', 'domain' => '域名', 'owner' => '运营', 'team' => '团队', 'region' => '地区'] as $field => $label)
                    <div class="form-group"><label for="risk-{{ $field }}">{{ $label }}</label>
                        <select class="form-control" id="risk-{{ $field }}" name="{{ $field }}" data-risk-facet>
                            <option value="">全部{{ $label }}</option>
                            @foreach($facets[$field] as $key => $name)
                                @php($value = in_array($field, ['team','region'], true) ? $key : $name)
                                <option value="{{ $value }}" @selected((string) ($filters[$field] ?? '') === (string) $value)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                @if($batch?->received_at)
                    <span class="risk-muted risk-check-meta">{{ $batch->orders_from }} 至 {{ $batch->orders_to }} · 基准日 {{ $batch->orders_to }} · 检查 #{{ $batch->check_id ?? $batch->source_id }}</span>
                @endif
            </div>
        </form>
        @if($references->isNotEmpty())
            <details class="risk-section" open>
                <summary>检查参考线 · 下单后第 0–{{ $period }} 天 · {{ $batch->orders_from }} 至 {{ $batch->orders_to }}</summary>
                <div class="finance-table-wrap finance-ui-scroll risk-references">
                <table class="table table-condensed finance-table finance-ui-table risk-table">
                    <thead><tr><th>项目</th><th>维度</th><th>币种</th><th>订单日期范围</th><th>参考样本数</th><th>中位数</th><th>去极值平均值</th><th>P75 黄线</th><th>P85 红线</th></tr></thead>
                    <tbody>
                    @foreach($references as $line)
                        <tr><td title="{{ implode(' · ', array_filter([$line->region_label, $line->team_name])) }}">{{ $line->project }}</td>
                            <td>{{ $dimensions[$dimension] }}</td><td>{{ $line->currency }}</td>
                            <td>{{ $batch->orders_from }} 至 {{ $batch->orders_to }}</td><td>{{ $line->peers }}</td>
                            <td>{{ $line->median === null ? '—' : number_format($line->median * 100, 2).'%' }}</td>
                            <td>{{ $line->trimmed_mean === null ? '—' : number_format($line->trimmed_mean * 100, 2).'%' }}</td>
                            <td>{{ number_format($line->yellow_line * 100, 2) }}%</td><td>{{ number_format($line->red_line * 100, 2) }}%</td></tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            </details>
        @endif
        <div class="finance-table-wrap finance-ui-scroll risk-results" tabindex="0" aria-label="检查结果，可滚动查看更多">
            <table class="table table-condensed finance-table finance-ui-table risk-table">
                <thead><tr><th>{{ explode(' - ', $dimensions[$dimension])[1] }} / 项目</th><th>负责人</th><th>币种</th><th>订单范围</th><th>基准日</th><th>成功订单</th><th>预估合计占比</th><th>参考样本数</th><th>中位数</th><th>去极值平均值</th><th>P75 黄线</th><th>P85 红线</th><th>预警状态</th><th class="finance-ui-operation">操作</th></tr></thead>
                <tbody>
                @forelse($alerts as $row)
                    <tr>
                        <td class="risk-domain"><strong>{{ $row->domain }}</strong><small>{{ $row->project }}</small>
                            @if($row->owner)<small>运营：{{ $row->owner }}</small>@endif
                            @if($row->team_name)<small>团队：{{ $row->team_name }}</small>@endif
                            @if($row->region_label)<small>地区：{{ $row->region_label }}</small>@endif
                        </td><td>{{ $row->owner ?: '待分配' }}</td><td>{{ $row->currency }}</td>
                        <td>下单后第 0–{{ $period }} 天<br>{{ $batch->orders_from }} 至 {{ $batch->orders_to }}</td>
                        <td>{{ $batch->orders_to }}</td><td>{{ number_format($row->orders) }}</td>
                        <td>{{ number_format($row->ratio * 100, 2) }}%</td><td>{{ $row->peers ?? '—' }}</td>
                        <td>{{ $row->median === null ? '—' : number_format($row->median * 100, 2).'%' }}</td>
                        <td>{{ $row->trimmed_mean === null ? '—' : number_format($row->trimmed_mean * 100, 2).'%' }}</td>
                        <td>{{ number_format($row->yellow_line * 100, 2) }}%</td><td>{{ number_format($row->red_line * 100, 2) }}%</td>
                        <td><span class="risk-level risk-{{ $row->status }}">{{ $row->status === 'red' ? '红色异常' : '黄色关注' }}</span>
                            <br>按原始精度超过{{ $row->status === 'red' ? 'P85 红线 '.number_format($row->red_line * 100, 2) : 'P75 黄线 '.number_format($row->yellow_line * 100, 2) }}%</td>
                        <td class="finance-ui-operation">
                            <a class="btn btn-link btn-xs" data-risk-open href="{{ route('uppay.risk.detail', ['period' => $period, 'alert' => $row->id]) }}">查看详情 <i class="fa fa-angle-right" aria-hidden="true"></i></a>
                            <template>@include('portals.uppay.risk-detail-content')</template>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="14">{{ $dataAuthorized ? ($batch?->received_at ? '当前范围内暂无红黄预警。' : '尚未收到检查结果。') : __('portal.uppay.no_data_scope') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($alerts->total() > 0)
            @include('portals.uppay.risk-pagination')
        @endif
        </div>
    </section>
    <dialog class="risk-task-dialog" aria-labelledby="uppay-risk-detail-title" data-risk-dialog></dialog>
</section>
@endsection
