@php
    use App\Portals\Uppay\RiskDisplay;
    $rangeLabel = $batch->range_label ?? '下单后第 0–'.$period.' 天';
    $baseDate = $batch->covered_through ?? $batch->orders_to ?? '—';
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
            <div><dt>最新账单交易日</dt><dd>{{ $batch->orders_to ?? '—' }}</dd></div>
            <div><dt>最近检查</dt><dd>{{ isset($batch->checked_at) ? \Carbon\CarbonImmutable::parse($batch->checked_at, 'UTC')->setTimezone('Asia/Shanghai')->format('Y-m-d H:i') : '—' }}</dd></div>
        </dl>
    </div>
    <nav class="risk-tabs" aria-label="域名风控"><a href="{{ route('uppay.risk.index', $period) }}">检查结果</a></nav>
    <div class="risk-content">
    <form class="risk-check-bar" method="get">
        <input type="hidden" name="account" value="{{ $filters['account'] ?? '' }}">
        <input type="hidden" name="per_page" value="{{ $alerts->perPage() }}">
        @if(isset($filters['check_sort']))
            <input type="hidden" name="check_sort" value="{{ $filters['check_sort'] }}">
            <input type="hidden" name="check_sort_direction" value="{{ $filters['check_sort_direction'] ?? 'desc' }}">
        @endif
        <div class="risk-form">
            <div class="form-group risk-range"><label for="risk-range">检查范围</label><input class="form-control" id="risk-range" value="{{ $rangeLabel }}" readonly></div>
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
                <span class="risk-muted risk-check-meta">{{ $batch->orders_from }} 至 {{ $batch->orders_to }} · 基准日 {{ $baseDate }} · 检查 #{{ $batch->check_id ?? $batch->source_id }}</span>
            @endif
        </div>
    </form>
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
                    <td class="risk-domain"><strong>{{ $row->domain }}</strong><small>{{ $row->project }}</small>
                        @if($dimension !== 'domain' && !empty($row->domain_names))<small>域名：{{ $row->domain_names }}</small>@endif
                        @if($dimension !== 'owner' && ($row->owner_names ?? $row->owner))<small>运营：{{ $row->owner_names ?? $row->owner }}</small>@endif
                        @if($dimension !== 'department' && $row->team_name)<small>团队：{{ $row->team_name }}</small>@endif
                        @if($dimension !== 'region' && $row->region_label)<small>地区：{{ $row->region_label }}</small>@endif
                    </td><td>{{ $row->owner ?: '待分配' }}</td><td>{{ $row->currency ?: '—' }}</td>
                    <td>{{ $rangeLabel }}<br>{{ $batch->orders_from }} 至 {{ $batch->orders_to }}</td>
                    <td>{{ $baseDate }}</td><td>{{ number_format($row->orders) }}</td>
                    <td>{{ RiskDisplay::percent($row->ratio) }}</td><td>{{ $row->peers ?? '—' }}</td>
                    <td>{{ RiskDisplay::percent($row->median) }}</td>
                    <td>{{ RiskDisplay::percent($row->trimmed_mean) }}</td>
                    <td>{{ RiskDisplay::percent($row->yellow_line) }}</td><td>{{ RiskDisplay::percent($row->red_line) }}</td>
                    <td><span class="risk-level risk-{{ $row->status }}">{{ $row->status === 'red' ? '红色异常' : '黄色关注' }}</span>
                        <br>按原始精度超过{{ $row->status === 'red' ? 'P85 红线 '.RiskDisplay::percent($row->red_line) : 'P75 黄线 '.RiskDisplay::percent($row->yellow_line) }}</td>
                    <td class="finance-ui-operation">
                        <a class="btn btn-link btn-xs" data-risk-open href="{{ isset($batch->revision)
                            ? route('uppay.risk.display.detail', ['period' => $period, 'revision' => $batch->revision, 'alert' => $row->id, 'account' => $row->account])
                            : route('uppay.risk.detail', ['period' => $period, 'alert' => $row->id]) }}">查看详情 <i class="fa fa-angle-right" aria-hidden="true"></i></a>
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
