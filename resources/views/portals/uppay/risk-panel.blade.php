@php
    use App\Portals\Uppay\RiskDisplay;
    $rangeLabel = $batch->range_label ?? '下单后第 0–'.$period.' 天';
    $baseDate = $batch->covered_through ?? $batch->orders_to ?? '—';
    $pending = $batch->range_pending ?? false;
    $latestUrl = route('uppay.risk.index', ['period' => $period] + \Illuminate\Support\Arr::except($filters, 'page'));
@endphp
<section class="risk-panel" data-risk-source-id="{{ $batch->source_id ?? 0 }}" data-risk-page-number="{{ $alerts->currentPage() }}" data-risk-scope-id="{{ $scopeId }}">
    <script type="application/json" data-risk-facet-data>@json($facetLinks->all())</script>
    <div class="risk-header">
        <form class="risk-channel" method="get">
            <span class="risk-icon"><i class="fa fa-shield" aria-hidden="true"></i></span>
            <div class="form-group"><label for="risk-channel">支付通道</label><select class="form-control" id="risk-channel"><option>叶总支付</option></select></div>
            <div class="form-group"><label for="risk-account">通道账户</label>
                <select class="form-control" id="risk-account" name="account" onchange="this.form.submit()">
                    <option value="">全部账户</option>
                    @foreach($accountOptions as $account => $label)<option value="{{ $account }}" @selected((string) ($filters['account'] ?? '') === (string) $account)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <input type="hidden" name="dimension" value="{{ $dimension }}">
        </form>
        <dl class="risk-meta">
            <div><dt>最新账单交易日</dt><dd>{{ $baseDate }}</dd></div>
            @if(!empty($batch->order_sync))
                @php
                    $syncTimes = collect($batch->order_sync)->map(fn ($time) => \Carbon\CarbonImmutable::parse($time, 'UTC')->setTimezone('Asia/Shanghai')->format('Y-m-d H:i'));
                @endphp
                <div title="{{ $syncTimes->map(fn ($time, $month) => $month.' 订单同步于 '.$time)->implode('，') }}"><dt>最近订单同步</dt><dd>{{ $syncTimes->max() }}</dd></div>
            @else
                <div><dt>最近检查</dt><dd>{{ isset($batch->checked_at) ? \Carbon\CarbonImmutable::parse($batch->checked_at, 'UTC')->setTimezone('Asia/Shanghai')->format('Y-m-d H:i') : '—' }}</dd></div>
            @endif
        </dl>
    </div>
    <nav class="risk-tabs" aria-label="域名风控">
        <a href="{{ $latestUrl }}" aria-current="page">检查结果</a>
        <a href="{{ route('uppay.risk.remediation.index') }}">整改台账</a>
    </nav>
    <div class="risk-content">
    <form class="risk-check-bar" method="get">
        <input type="hidden" name="account" value="{{ $filters['account'] ?? '' }}">
        <input type="hidden" name="per_page" value="{{ $alerts->perPage() }}">
        @if(isset($filters['check_sort']))
            <input type="hidden" name="check_sort" value="{{ $filters['check_sort'] }}">
            <input type="hidden" name="check_sort_direction" value="{{ $filters['check_sort_direction'] ?? 'desc' }}">
        @endif
        <div class="risk-form">
            @if(isset($batch->revision, $batch->orders_from, $batch->orders_to))
                @include('portals.uppay.risk-period-dates')
            @else
                <div class="form-group risk-range"><label for="risk-range">检查范围</label><input class="form-control" id="risk-range" value="{{ $rangeLabel }}" readonly></div>
            @endif
            <a class="btn btn-default" href="{{ $latestUrl }}">查看最新结果</a>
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
                <button class="btn btn-primary" id="risk-query" type="submit"><i class="fa fa-search" aria-hidden="true"></i> 查询</button>
                <a class="btn btn-default" href="{{ route('uppay.risk.index', ['period' => $period, 'account' => $filters['account'] ?? '', 'dimension' => $dimension, 'per_page' => $alerts->perPage()]) }}">重置</a>
                @if($dataAuthorized && !$pending)
                    <a class="btn btn-success" href="{{ route('uppay.risk.index', ['period' => $period, 'export' => 'xlsx'] + \Illuminate\Support\Arr::except($filters, ['page', 'per_page'])) }}" download data-loading="off" title="导出全部查询结果"><i class="fa fa-download" aria-hidden="true"></i> 导出</a>
                @endif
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
            @if(!empty($batch->received_at))
                <span class="risk-muted risk-check-meta">{{ $batch->orders_from }} 至 {{ $batch->orders_to }} · 基准日 {{ $baseDate }} · {{ $pending ? '等待订单同步' : (isset($batch->period_from) ? 'ERP 按所选日期计算' : '检查 #'.($batch->check_id ?? $batch->source_id)) }}</span>
            @endif
        </div>
    </form>
    @if($pending)
        <p role="status" data-risk-date-pending>{{ $batch->source_id === 'unavailable-pending' ? '自定义日期计算尚未启用，请联系管理员检查 ERP 部署。' : '所选日期的订单数据尚未同步完整，ERP 收齐后会自动计算并显示。' }}</p>
    @else
    @if($references->isNotEmpty())
        <details class="risk-section" open>
            <summary>检查参考线 · {{ $rangeLabel }} · {{ $batch->orders_from }} 至 {{ $batch->orders_to }}</summary>
            <div class="finance-table-wrap finance-ui-scroll risk-references">
            <table class="table table-condensed finance-table finance-ui-table risk-table">
                <thead><tr><th>项目</th><th>维度</th><th>币种</th><th>订单日期范围</th><th>参考样本数</th><th>中位数</th><th>去极值平均值</th><th>P75 黄线</th><th>P85 红线</th></tr></thead>
                <tbody>
                @foreach($references as $line)
                    <tr><td title="{{ implode(' · ', array_filter([$line->region_label ?? null, $line->team_name ?? null])) }}">{{ $line->project }}</td>
                        <td>{{ $dimensions[$dimension] }}</td><td>{{ $line->currency ?: '—' }}</td>
                        <td>{{ $batch->orders_from }} 至 {{ $batch->orders_to }}</td><td>{{ $line->peers }}</td>
                        <td>{{ RiskDisplay::percent($line->median) }}</td>
                        <td>{{ RiskDisplay::percent($line->trimmed_mean) }}</td>
                        <td>{{ RiskDisplay::percent($line->yellow_line) }}</td><td>{{ RiskDisplay::percent($line->red_line) }}</td></tr>
                @endforeach
                </tbody>
            </table>
            </div>
        </details>
    @endif
    <div class="finance-table-wrap finance-ui-scroll risk-results" tabindex="0" aria-label="检查结果，可滚动查看更多">
        <table class="table table-condensed finance-table finance-ui-table risk-table">
            @include('portals.uppay.risk-result-head')
            <tbody>
            @forelse($alerts as $row)
                <tr>
                    <td class="risk-domain">@include('portals.uppay.risk-result-identity')</td>
                    <td>{{ $row->owner ?: '待分配' }}</td>
                    @include('portals.uppay.risk-result-metrics')
                    <td class="finance-ui-operation">
                        <a class="btn btn-link btn-xs" data-risk-open href="{{ isset($batch->revision)
                            ? route('uppay.risk.display.detail', ['period' => $period, 'revision' => $batch->revision, 'alert' => $row->id, 'account' => $row->account, 'owner_group' => $row->owner_group ?? null])
                            : route('uppay.risk.detail', ['period' => $period, 'alert' => $row->id]) }}">查看详情 <i class="fa fa-angle-right" aria-hidden="true"></i></a>
                        <template>@include('portals.uppay.risk-detail-content', ['accountLabel' => $accountOptions[$row->account] ?? ($row->account ?: '全部账户'), 'showClose' => true])</template>
                        @if(isset($remediationCases[$row->id]))
                            <div><a class="btn btn-link btn-xs" href="{{ route('uppay.risk.remediation.show', $remediationCases[$row->id]->id) }}">
                                整改 · {{ \App\Portals\Uppay\RiskRemediation::STATUSES[$remediationCases[$row->id]->status] }}
                            </a></div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="14">
                    @if(!$dataAuthorized)
                        {{ __('portal.uppay.no_data_scope') }}
                    @elseif(empty($batch->received_at))
                        尚未收到检查结果。
                    @else
                        {{ isset($filters['status']) ? '暂无符合所选预警状态的记录。' : '当前范围内暂无红黄预警。' }}
                        @if(($checkSummary['groups'] ?? 0) > 0)
                            <div class="risk-muted">已检查 {{ number_format($checkSummary['groups']) }} 个分组。
                                @if($checkSummary['unsettled'] > 0)
                                    {{ number_format($checkSummary['unsettled']) }} 个分组含待结算订单，共 {{ number_format($checkSummary['unsettledOrders']) }} 笔。
                                @endif
                                @if($checkSummary['insufficientPeers'] > 0)
                                    {{ number_format($checkSummary['insufficientPeers']) }} 个分组的参考样本不足。
                                @endif
                            </div>
                        @endif
                    @endif
                </td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($alerts->total() > 0)
        @include('portals.uppay.risk-pagination')
    @endif
    @endif
    </div>
</section>
