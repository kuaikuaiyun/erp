@php
    $columns = [
        'project' => '项目名', 'media' => '媒体', 'department' => '团队', 'manager' => '负责人',
        'order_count' => '订单量', 'revenue' => '销售额', 'aov' => '客单价', 'ad_spend' => '广告费',
        'service_fee' => '服务费', 'store_fee' => '店铺手续费 (USD)', 'misc_fee_rmb' => '杂费 (RMB)',
        'roi' => 'ROI', 'profit_rmb' => '毛利 (RMB)',
    ];
    $rate = $filters['exchange_rate'];
    $imageTitles = ['department'=>'运营部门', 'ad_spend'=>'实际广告费', 'store_fee'=>'店铺手续费'];
    $grandLabel = '毛利合计（不含 Shopify 订阅）';
    $grandAmount = '¥'.number_format($sections->sum('total.profit_rmb'), 2);
@endphp
<div id="ds-content">
    <h4 id="ds-period" data-title="{{ ($selectedProject ?? '') === '' ? '全项目汇总' : $projectOptions[$selectedProject].'汇总' }}">{{ $filters['date_from'] }} 至 {{ $filters['date_to'] }} · {{ $timezoneOptions[$filters['timezone']] }}</h4>
    <p class="ds-note" data-image-text="本次汇率 1 USD = {{ $rate }} RMB。未标注金额均为美元。实际广告费已含服务费，杂费从毛利中扣除，不计入 ROI。">本次汇率 1 USD = {{ $rate }} RMB。未标注金额均为美元。广告费不含服务费，杂费从毛利中扣除，不计入 ROI。</p>
    @forelse($sections as $code => $section)
        @php
            $formula = $section['formula'];
            $headers = $columns;
            $hints = [
                'order_count'=>'所选期间内各运营人员的订单量相加。',
                'revenue'=>'按项目运营报表统计各运营人员的销售额，再相加，单位为美元。',
                'aov'=>'销售额 ÷ 订单量。汇总行使用销售额合计和订单量合计计算，订单量为 0 时显示「—」。',
                'ad_spend'=>'实际广告费 − 服务费。表中广告费和服务费分列显示。',
                'service_fee'=>'各条广告费明细的手续费相加。每条手续费取实际广告费减去账面广告费，最低为 0。',
                'misc_fee_rmb'=>'各运营人员的人民币杂费相加。按人民币从毛利中扣除。',
                'roi'=>'销售额合计 ÷（广告费合计 + 服务费合计）。实际广告费不大于 0 时显示「—」。',
                'store_fee'=>'销售额 × '.($formula['store_fee_rate'] * 100).'%'.($code === 'fuzhuang' ? '，郑州单包服装免收' : '').'。按人员计算后相加。',
                'profit_rmb'=>'（销售额 × '.($formula['gross_margin_rate'] * 100).'% − 广告费 − 服务费 − 店铺手续费）× '.$rate.' − 人民币杂费。按人员计算后相加。',
            ];
            foreach ($formula['department_margin_rates'] ?? [] as $department => $margin) {
                $hints['profit_rmb'] .= $department.'按销售额的 '.($margin * 100).'% 计算。';
            }
        @endphp
        <div class="ds-box ds-table-wrap">
            <table class="ds-table">
                <caption>{{ $section['name'] }} · {{ $section['rows']->count() }} 个部门</caption>
                <thead><tr>
                    @foreach($headers as $key => $title)
                        <th scope="col" @isset($hints[$key]) data-formula="{{ $hints[$key] }}" @endisset
                            @if($code === 'fuzhuang' && in_array($key, ['store_fee', 'profit_rmb'], true)) data-image-skip @endif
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
                                $text = match ($key) {
                                    'project' => $tag === 'tfoot' ? '汇总' : $section['name'],
                                    'media', 'department', 'manager' => $value ?? '—',
                                    'order_count' => number_format($value),
                                    default => $value === null ? '—' : number_format($value, 2),
                                };
                            @endphp
                            <td data-label="{{ $title }}" @class(['ds-loss'=>$key==='profit_rmb' && $value<0])
                                @if($key === 'ad_spend') data-image-text="{{ number_format($value + $line['service_fee'], 2) }}" @endif>{{ $text }}</td>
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
