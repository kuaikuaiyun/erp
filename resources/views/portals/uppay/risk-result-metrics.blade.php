@php
    use App\Portals\Uppay\RiskDisplay;
@endphp
<td class="text-nowrap">{{ $row->currency ?: '—' }}</td>
<td>{{ $rangeLabel }}<br>{{ $batch->orders_from }} 至 {{ $batch->orders_to }}</td>
<td class="text-nowrap">{{ $baseDate }}</td>
<td>{{ number_format($row->orders) }}</td>
<td>{{ RiskDisplay::percent($row->ratio) }}</td>
<td>{{ $row->peers ?? '—' }}</td>
<td>{{ RiskDisplay::percent($row->median) }}</td>
<td>{{ RiskDisplay::percent($row->trimmed_mean) }}</td>
<td>{{ RiskDisplay::percent($row->yellow_line) }}</td>
<td>{{ RiskDisplay::percent($row->red_line) }}</td>
<td>
    @php($isRed = $row->status === 'red')
    <span class="risk-level risk-{{ $row->status }}">{{ $isRed ? '红色异常' : '黄色关注' }}</span>
    <br>按原始精度超过{{ $isRed ? 'P85 红线 '.RiskDisplay::percent($row->red_line) : 'P75 黄线 '.RiskDisplay::percent($row->yellow_line) }}
    @if(isset($row->original_owner) && $row->original_owner !== $row->domain)
        <br><small class="risk-muted">按原预警分组统计</small>
    @endif
</td>
