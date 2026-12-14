<div class="risk-remediation-periods">
    @forelse((($dateFiltered ?? false) ? $alerts : $alerts->where('is_current', true))->groupBy('period')->sortKeys() as $period => $checks)
        @php
            $level = $checks->contains('status', 'red') ? 'red' : 'yellow';
            $peak = $checks->where('status', $level)->pluck('ratio')->filter(fn ($ratio) => $ratio !== null)
                ->sort(fn ($left, $right) => bccomp((string) $right, (string) $left, 18))->first();
        @endphp
        <span class="risk-level risk-{{ $level }}">{{ $period }}天 · {{ \App\Portals\Uppay\RiskRemediation::CHECK_STATUSES[$level] }}@if($peak !== null) · {{ \App\Portals\Uppay\RiskDisplay::percent((string) $peak) }}@endif</span>
    @empty
        <span class="risk-muted">暂无当前预警</span>
    @endforelse
</div>
