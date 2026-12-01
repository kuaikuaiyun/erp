<?php

namespace App\Portals\Assistant;

use App\Portals\Logistics\StreamedXlsxWriter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OperationReportDashboardExportService
{
    public function __construct(private readonly StreamedXlsxWriter $writer) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function response(
        string $mode,
        array $rows,
        string $dateFrom,
        string $dateTo,
        string $downloadToken = '',
    ): StreamedResponse {
        $detail = $mode === 'detail';
        $filename = sprintf(
            'shopify-operation-report-%s_%s_%s.xlsx',
            $detail ? 'details' : 'list',
            $dateFrom,
            $dateTo,
        );

        if ($downloadToken !== '') {
            Cache::put($this->progressKey($downloadToken), [
                'status' => 'processing',
                'progress' => 5,
            ], now()->addMinutes(15));
        }

        return $this->writer->response(
            $filename,
            $detail ? '列表明细' : '列表数据',
            $detail ? $this->detailColumns() : $this->summaryColumns(),
            $detail ? $this->detailRows($rows) : $this->summaryRows($rows),
            showGridlines: false,
            fontName: 'Microsoft YaHei',
            onComplete: $downloadToken === '' ? null : function () use ($downloadToken): void {
                Cache::put($this->progressKey($downloadToken), [
                    'status' => 'complete',
                    'progress' => 100,
                ], now()->addMinutes(5));
            },
        );
    }

    /** @return array{status:string,progress:int} */
    public function progress(string $downloadToken): array
    {
        $progress = Cache::get($this->progressKey($downloadToken));

        return is_array($progress)
            ? [
                'status' => (string) ($progress['status'] ?? 'processing'),
                'progress' => (int) ($progress['progress'] ?? 0),
            ]
            : ['status' => 'waiting', 'progress' => 0];
    }

    private function progressKey(string $downloadToken): string
    {
        return 'assistant:operation-report-export:'.$downloadToken;
    }

    /** @return list<array{label:string,width:int}> */
    private function summaryColumns(): array
    {
        return $this->columns([
            ['统计范围', 24], ['运营部门', 24], ['运营人员', 16], ['店铺数量', 12], ['店铺域名', 42],
            ['首单订阅单量', 15], ['首单总量', 12], ['首单订阅率', 15],
            ['广告费($)', 15], ['首单总营业额($)', 18], ['首单客单价($)', 16], ['首单总成本($)', 17],
            ['首单总亏损率', 16], ['媒体 / 单量 / 广告费 / ROI', 48], ['首单总 ROI', 14],
            ['续费单量', 12], ['续费总营业额($)', 18],
        ]);
    }

    /** @return list<array{label:string,width:int}> */
    private function detailColumns(): array
    {
        return $this->columns([
            ['统计范围', 24], ['运营部门', 24], ['运营人员', 16], ['店铺域名', 34], ['分摊广告费($)', 16],
            ['首单订阅单量', 15], ['首单订阅营业额($)', 19],
            ['首单普通单量', 15], ['首单普通营业额($)', 19], ['首单合计单量', 15], ['首单合计营业额($)', 19],
            ['首单总采购费($)', 18], ['首单总运费($)', 16], ['首单交易退货费($)', 20], ['首单总成本($)', 17],
            ['续费单量', 12], ['续费营业额($)', 17], ['店铺媒体 / 单量 / ROI', 42], ['店铺首单 ROI', 16],
        ]);
    }

    /**
     * @param  list<array{0:string,1:int}>  $definitions
     * @return list<array{label:string,width:int}>
     */
    private function columns(array $definitions): array
    {
        return array_map(
            static fn (array $definition): array => ['label' => $definition[0], 'width' => $definition[1]],
            $definitions,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return callable(): iterable<array{kind:string,height:int,cells:list<array{value:mixed,type:string,align:string,wrap?:bool}>}>
     */
    private function summaryRows(array $rows): callable
    {
        return function () use ($rows): iterable {
            $groups = collect($rows)->groupBy(fn (array $row): string => (string) ($row['_report_id'] ?? ''));
            foreach ($groups as $group) {
                /** @var Collection<int, array<string, mixed>> $group */
                $row = $group->first();
                $domains = collect($row['shop_domains'] ?? $group->pluck('shop_domain')->all())
                    ->map(fn ($domain): string => trim((string) $domain))->filter()->unique()->values();
                $values = [
                    $row['date'] ?? '', $row['operation_department_name'] ?? '', $row['operator_name'] ?? '',
                    $domains->count(), $domains->implode("\n"),
                    (int) ($row['daily_first_subscription_orders'] ?? 0), (int) ($row['daily_first_total_orders'] ?? 0),
                    $this->ratio($row['daily_first_subscription_orders'] ?? 0, $row['daily_first_total_orders'] ?? 0),
                    (float) ($row['report_actual_ad_spend'] ?? 0), (float) ($row['daily_first_total_revenue'] ?? 0),
                    $row['daily_first_average_order_value'] ?? null, (float) ($row['daily_first_total_cost'] ?? 0),
                    $row['daily_first_loss_rate'] ?? null, $this->mediaSummary($row), $row['daily_first_roi'] ?? null,
                    (int) ($row['daily_renewal_orders'] ?? 0), (float) ($row['daily_renewal_revenue'] ?? 0),
                ];

                yield $this->row($values, [3, 5, 6, 15], [7, 12], [8, 9, 10, 11, 16], [14], [4, 13]);
            }
        };
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return callable(): iterable<array{kind:string,height:int,cells:list<array{value:mixed,type:string,align:string,wrap?:bool}>}>
     */
    private function detailRows(array $rows): callable
    {
        return function () use ($rows): iterable {
            foreach ($rows as $row) {
                $values = [
                    $row['date'] ?? '', $row['operation_department_name'] ?? '', $row['operator_name'] ?? '',
                    $row['shop_domain'] ?? '', (float) ($row['allocated_actual_ad_spend'] ?? 0),
                    (int) ($row['first_subscription_orders'] ?? 0),
                    (float) ($row['first_subscription_revenue'] ?? 0), (int) ($row['first_normal_orders'] ?? 0),
                    (float) ($row['first_normal_revenue'] ?? 0), (int) ($row['first_total_orders'] ?? 0),
                    (float) ($row['first_total_revenue'] ?? 0), (float) ($row['first_purchase_cost'] ?? 0),
                    (float) ($row['first_shipping_cost'] ?? 0), (float) ($row['first_return_fee'] ?? 0),
                    (float) ($row['first_total_cost'] ?? 0), (int) ($row['renewal_orders'] ?? 0),
                    (float) ($row['renewal_revenue'] ?? 0), $this->storeMediaSummary($row), $row['store_first_roi'] ?? null,
                ];

                yield $this->row($values, [5, 7, 9, 15], [], [4, 6, 8, 10, 11, 12, 13, 14, 16], [18], [17]);
            }
        };
    }

    /**
     * @param  list<mixed>  $values
     * @param  list<int>  $quantityIndexes
     * @param  list<int>  $percentageIndexes
     * @param  list<int>  $moneyIndexes
     * @param  list<int>  $decimalIndexes
     * @param  list<int>  $wrapIndexes
     * @return array{kind:string,height:int,cells:list<array{value:mixed,type:string,align:string,wrap?:bool}>}
     */
    private function row(array $values, array $quantityIndexes, array $percentageIndexes, array $moneyIndexes, array $decimalIndexes, array $wrapIndexes): array
    {
        $lineCount = 1;
        foreach ($wrapIndexes as $wrapIndex) {
            $lineCount = max($lineCount, substr_count((string) ($values[$wrapIndex] ?? ''), "\n") + 1);
        }

        return [
            'kind' => 'report',
            'height' => min(84, 26 + (($lineCount - 1) * 15)),
            'cells' => array_map(function ($value, int $cellIndex) use ($quantityIndexes, $percentageIndexes, $moneyIndexes, $decimalIndexes, $wrapIndexes): array {
                $type = in_array($cellIndex, $quantityIndexes, true) ? 'quantity'
                    : (in_array($cellIndex, $percentageIndexes, true) ? 'percentage'
                        : (in_array($cellIndex, $moneyIndexes, true) ? 'money'
                            : (in_array($cellIndex, $decimalIndexes, true) ? 'decimal' : 'text')));

                return [
                    'value' => $value,
                    'type' => $type,
                    'align' => $type === 'text' ? 'left' : 'right',
                    'wrap' => in_array($cellIndex, $wrapIndexes, true),
                ];
            }, $values, array_keys($values)),
        ];
    }

    private function ratio(mixed $numerator, mixed $denominator): ?float
    {
        return (float) $denominator > 0 ? (float) $numerator / (float) $denominator : null;
    }

    /** @param array<string, mixed> $row */
    private function mediaSummary(array $row): string
    {
        return collect($row['daily_media_names'] ?? [])->map(function ($media, int $index) use ($row): string {
            $orders = (int) ($row['daily_media_order_counts'][$index] ?? 0);
            $spend = (float) ($row['daily_media_ad_spends'][$index] ?? 0);
            $roi = $row['daily_media_rois'][$index] ?? null;

            return sprintf('%s | 单量 %d | 广告费 $%.2f | ROI %s', $media, $orders, $spend, $roi === null ? '-' : number_format((float) $roi, 2));
        })->implode("\n");
    }

    /** @param array<string, mixed> $row */
    private function storeMediaSummary(array $row): string
    {
        return collect($row['store_media_names'] ?? [])->map(function ($media, int $index) use ($row): string {
            $orders = (int) ($row['store_media_order_counts'][$index] ?? 0);
            $roi = $row['store_media_rois'][$index] ?? null;

            return sprintf('%s | 单量 %d | ROI %s', $media, $orders, $roi === null ? '-' : number_format((float) $roi, 2));
        })->implode("\n");
    }
}
