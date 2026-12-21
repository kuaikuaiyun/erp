@php
    // 按报表实际使用的每日账号时区合并连续日期，区分账号时区和订单备用时区。
    $periods = [];
    $labels = [];
    $dates = new DatePeriod(new DateTimeImmutable($from, new DateTimeZone('UTC')), new DateInterval('P1D'),
        new DateTimeImmutable($to, new DateTimeZone('UTC')), DatePeriod::INCLUDE_END_DATE);
    foreach ($dates as $date) {
        $day = $date->format('Y-m-d');
        $decision = $timezoneDecisions[$operatorId.'|'.$day] ?? [];
        $offset = $decision['timezone'] ?? null;
        $label = 'UTC'.($offset ?: $fallback).($offset ? '' : '（订单备用）');
        $labels[$label] = true;
        $last = array_key_last($periods);
        if ($last !== null && $periods[$last]['label'] === $label) {
            $periods[$last]['end'] = $day;
        } else {
            $periods[] = ['start' => $day, 'end' => $day, 'label' => $label];
        }
    }
@endphp
<div class="roi-statistics-timezone" style="margin-top:5px;font-size:12px;line-height:1.6;color:#23648b;white-space:normal;font-weight:500">
    @if(count($periods) === 1)
        <i class="fa fa-clock-o" aria-hidden="true"></i> 统计时区 {{ $periods[0]['label'] }}
    @else
        <details>
            <summary style="cursor:pointer;color:#166da3">统计时区（按日查看）<br>{{ implode(' / ', array_keys($labels)) }}</summary>
            <div style="max-height:160px;overflow:auto;margin-top:4px">
                @foreach($periods as $period)
                    <div style="padding:3px 0;border-top:1px solid #dce8f1">
                        {{ $period['start'] }}@if($period['end'] !== $period['start']) 至 {{ $period['end'] }}@endif
                        <br>{{ $period['label'] }}
                    </div>
                @endforeach
            </div>
        </details>
    @endif
</div>
