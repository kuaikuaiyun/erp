@php
    $transactionWindow = $batch->transaction_window ?? false;
    $cumulativeWindow = $batch->cumulative_window ?? true;
    $metricColumns = [
        [$transactionWindow ? '交易日期范围' : '订单范围',
            $transactionWindow ? '按所选周期纳入最近有数据的交易日，显示最早和最晚纳入日期。'
                : '从基准日向前回推所选天数，统计起止日（含）内下单的订单。'],
        ['基准日', $transactionWindow ? '本次检查纳入的最后一个交易日。'
            : ($cumulativeWindow ? '本次检查采用的最新账单交易日，也是订单范围的结束日。' : '本次检查采用的数据观察日。')],
        ['成功订单', '统计日期范围内，当前分组中支付成功的订单笔数。', 'orders'],
        ['预估合计占比', '将各项损耗折算成美元后汇总，再除以美元预估结算金额。', 'ratio'],
        ['参考样本数', isset($batch->revision)
            ? '统计同一项目、币种和维度下，成功订单达到门槛、已全部结算且可计算占比的分组数。'
            : '同一地区、团队、项目和币种内，达到成功订单门槛、已全部结算且可计算占比的样本数。'],
        ['中位数', '取合格样本占比的中间值。样本数为偶数时，取中间两个值的平均值。'],
        ['去极值平均值', '去掉一个最高值和一个最低值，再取其余样本的平均值。少于 3 个样本时显示「—」。'],
        ['P75 黄线', '合格样本占比的第 75 百分位。落在两个值之间时，用线性插值计算。'],
        ['P85 红线', '合格样本占比的第 85 百分位。落在两个值之间时，用线性插值计算。'],
        ['预警状态', '按原始精度比较。超过 P85 显示红色，超过 P75 且未超过 P85 显示黄色。'],
    ];
@endphp
<thead><tr>
    <th scope="col">{{ explode(' - ', $dimensions[$dimension])[1] }} / 项目</th>
    <th scope="col">负责人</th><th scope="col">币种</th>
    @foreach($metricColumns as $column)
        @php
            [$label, $description] = $column;
            $sortField = $column[2] ?? null;
            $direction = $sortField !== null && $sortField === ($filters['check_sort'] ?? null)
                ? ($filters['check_sort_direction'] ?? 'desc') : null;
            $nextDirection = $direction === 'desc' ? 'asc' : 'desc';
        @endphp
        <th scope="col" @if($direction !== null) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
            @if($sortField !== null)
                <a id="risk-sort-{{ $sortField }}" class="risk-column-sort"
                    href="{{ request()->fullUrlWithQuery(['check_sort' => $sortField, 'check_sort_direction' => $nextDirection, 'page' => null]) }}#risk-sort-{{ $sortField }}"
                    aria-label="{{ $label }}，按{{ $nextDirection === 'asc' ? '升序' : '降序' }}排序">
                    {{ $label }} <i class="fa fa-sort{{ $direction === null ? '' : '-'.$direction }}" aria-hidden="true"></i>
                </a>
            @else
                {{ $label }}
            @endif
            <button type="button" class="risk-column-help" data-risk-column-help
                title="{{ $description }}" aria-label="{{ $label }}说明">?</button>
        </th>
    @endforeach
    <th scope="col" class="finance-ui-operation">操作</th>
</tr></thead>
