@php
    $accountTimezoneMode = $accountTimezoneMode ?? false;
    $profitKey = $accountTimezoneMode ? 'profit_usd' : 'profit_rmb';
    $profitTitle = $accountTimezoneMode ? '毛利 (USD)' : '毛利 (RMB)';
    $rate = $filters['exchange_rate'];
    $currency = ($filters['currency'] ?? 'rmb') === 'usd' ? 'usd' : 'rmb';
    $currencyLabel = $currency === 'usd' ? 'USD' : 'RMB';
    $displayAmount = static function (string $key, mixed $value) use ($currency, $rate): mixed {
        if ($value === null || !is_numeric($value)) return $value;
        $value = (float) $value;
        $sourceRmb = $key === 'misc_fee_rmb' || $key === 'profit_rmb';
        if ($currency === 'rmb' && !$sourceRmb) return $value * $rate;
        if ($currency === 'usd' && $sourceRmb) return $rate > 0 ? $value / $rate : 0.0;
        return $value;
    };
    $columns = [
        'project' => '项目名', 'media' => '媒体', 'department' => '团队', 'manager' => '负责人',
        'order_count' => '订单量', 'revenue' => '销售额 ('.$currencyLabel.')', 'aov' => '客单价 ('.$currencyLabel.')', 'ad_spend' => '广告费 ('.$currencyLabel.')',
        'service_fee' => '服务费 ('.$currencyLabel.')', 'store_fee' => '店铺手续费 ('.$currencyLabel.')', 'misc_fee_rmb' => '杂费 ('.$currencyLabel.')',
        'roi' => 'ROI', $profitKey => '毛利 ('.$currencyLabel.')',
    ];
    $imageTitles = ['department'=>'运营部门', 'ad_spend'=>'实际广告费', 'store_fee'=>'店铺手续费'];
    $grandLabel = '毛利合计';
    $grandValue = $displayAmount($profitKey, $sections->sum(fn ($section) => $section['total'][$profitKey] ?? 0));
    $grandAmount = ($currency === 'usd' ? '$' : '¥').number_format($grandValue, 2);
@endphp
<div id="ds-content">
    <h4 id="ds-period" data-title="{{ ($selectedProject ?? '') === '' ? '全项目汇总' : $projectOptions[$selectedProject].'汇总' }}">{{ $filters['date_from'] }} 至 {{ $filters['date_to'] }} · {{ $timezoneOptions[$filters['timezone']] }}</h4>
    <p class="ds-note" data-image-text="{{ $accountTimezoneMode ? '账号时区 ROI 模式，订单和金额按广告账号时区统计。毛利按美元显示，不进行人民币换算。' : '本次汇率 1 USD = '.$rate.' RMB。未标注金额均为美元。实际广告费已含服务费，杂费从毛利中扣除，不计入 ROI。' }}">{{ $accountTimezoneMode ? '账号时区 ROI 模式，订单和金额按广告账号时区统计。毛利按美元显示，不进行人民币换算。' : '本次汇率 1 USD = '.$rate.' RMB。未标注金额均为美元。广告费不含服务费，杂费从毛利中扣除，不计入 ROI。' }}</p>
    @forelse($sections as $code => $section)
        @php
            $formula = $section['formula'];
            $headers = $columns;
            if ($code === 'shopify') {
                $headers = array_slice($columns, 0, 6, true) + ['product_cost_usd' => '商品总成本 ('.$currencyLabel.')'] + array_slice($columns, 6, null, true);
            }
            $hints = [
                'order_count'=>'所选期间内各运营人员的订单量相加。',
                'revenue'=>'按项目运营报表统计各运营人员的销售额，再相加，单位为美元。',
                'aov'=>'销售额 ÷ 订单量。汇总行使用销售额合计和订单量合计计算，订单量为 0 时显示「—」。',
                'ad_spend'=>'实际广告费 − 服务费。表中广告费和服务费分列显示。',
                'service_fee'=>'各条广告费明细的手续费相加。每条手续费取实际广告费减去账面广告费，最低为 0。',
                'misc_fee_rmb'=>'各运营人员的人民币杂费相加。按人民币从毛利中扣除。',
                'roi'=>'销售额合计 ÷（广告费合计 + 服务费合计）。实际广告费不大于 0 时显示「—」。',
                'store_fee'=>'营业额 × 配置手续费百分比，按人员计算后相加。',
                $profitKey=> $code === 'shopify'
                    ? '订阅项目毛利 = 销售额 − 实际广告费 − 商品总成本，单位为美元。'
                    : ($accountTimezoneMode ? '营业额 / 配置 ROI − 实际广告费 − 店铺手续费 − 美元杂费，按人员计算后相加。' : '营业额 / 配置 ROI − 实际广告费 − 店铺手续费，按人员计算后相加。'),
                'product_cost_usd'=>'商品总成本 = 商品采购成本 + 运费成本 + 退货成本 + 续费成本，单位为美元。',
            ];
        @endphp
        <div class="ds-box ds-table-wrap">
            <table class="ds-table">
                <caption>{{ $section['name'] }} · {{ $section['rows']->count() }} 个部门</caption>
                <thead><tr>
                    @foreach($headers as $key => $title)
                        <th scope="col" @isset($hints[$key]) data-formula="{{ $hints[$key] }}" @endisset
                            @if($code === 'fuzhuang' && in_array($key, ['store_fee', $profitKey], true)) data-image-skip @endif
                            @isset($imageTitles[$key]) data-image-text="{{ $imageTitles[$key] }}" @endisset>{{ $title }}</th>
                    @endforeach
                </tr></thead>
                @foreach(['tbody'=>$section['rows'], 'tfoot'=>[$section['total']]] as $tag => $lines)
                    <{{ $tag }}>
                    @foreach($lines as $line)
                        <tr>
                        @foreach($headers as $key => $title)
                            @php
                                $value = $line[$key] ?? null;
                                if ($key === 'product_cost_usd' && $code !== 'shopify') {
                                    $value = null;
                                }
                                $value = $displayAmount($key, $value);
                                $text = match ($key) {
                                    'project' => $tag === 'tfoot' ? '汇总' : $section['name'],
                                    'media', 'department', 'manager' => $value ?? '—',
                                    'order_count' => number_format($value),
                                    default => $value === null ? '—' : number_format($value, 2),
                                };
                            @endphp
                            <td data-label="{{ $title }}" @class(['ds-loss'=>$key===$profitKey && $value<0])
                                @if($key === 'ad_spend') data-image-text="{{ number_format($value + (float) $displayAmount('service_fee', $line['service_fee'] ?? 0), 2) }}" @endif>{{ $text }}</td>
                        @endforeach
                        </tr>
                    @endforeach
                    </{{ $tag }}>
                @endforeach
            </table>
        </div>
    @empty
        <div class="ds-box text-center" style="padding:36px">所选范围内暂无可汇总的业绩数据</div>
    @endforelse
    @if($sections->isNotEmpty())
        <div class="ds-grand" data-image-text="{{ $grandLabel }}  {{ $grandAmount }}">
            <span>{{ $grandLabel }}</span>
            <strong>{{ $grandAmount }}</strong>
        </div>
    @endif
</div>
