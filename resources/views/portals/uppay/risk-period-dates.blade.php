@php
    $first = $batch->period_from ?? $batch->orders_from;
    $last = $batch->period_to ?? $batch->orders_to;
    $end = \Carbon\CarbonImmutable::parse($last, 'Asia/Shanghai');
    $presets = [$first => '完整周期'];
    foreach ([1, 3, 7, 10, 15, 20, 30, 60, 90] as $length) {
        if ($length > $period) break;
        $start = $end->subDays($length - 1)->toDateString();
        if ($start > $first) $presets[$start] = "近 {$length} 天";
    }
    $preset = $batch->orders_to === $last && isset($presets[$batch->orders_from]) ? $batch->orders_from : '';
@endphp
<div class="form-group risk-period-field">
    <label for="risk-range">检查范围</label>
    <div class="risk-period-inputs" data-risk-period>
        <select id="risk-range" class="form-control">
            @foreach($presets as $start => $label)
                <option value="{{ $start }}" @selected($preset === $start)>{{ $label }}</option>
            @endforeach
            <option value="" @selected($preset === '')>自定义</option>
        </select>
        <div class="risk-period-dates">
            <input type="date" name="order_from" class="form-control" aria-label="检查开始日期" required
                min="{{ $first }}" max="{{ $last }}" value="{{ $batch->orders_from }}">
            <span class="risk-muted">至</span>
            <input type="date" name="order_to" class="form-control" aria-label="检查结束日期" required
                min="{{ $first }}" max="{{ $last }}" value="{{ $batch->orders_to }}">
        </div>
    </div>
</div>
