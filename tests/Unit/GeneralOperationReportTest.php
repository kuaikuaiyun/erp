<?php

namespace Tests\Unit;

use App\Models\FashionAdSpendEntry;
use App\Portals\Fashion\OperationProjectCatalog;
use Tests\TestCase;

class GeneralOperationReportTest extends TestCase
{
    public function test_single_fashion_divides_revenue_by_roi_before_deducting_actual_spend(): void
    {
        $formula = OperationProjectCatalog::departmentFormula(
            OperationProjectCatalog::performanceFormula('fuzhuang'), '单包服装郑州运营部'
        );
        $result = OperationProjectCatalog::generalReportFees($formula, 4413.95, 3062.17, 0);
        $this->assertSame(-2515.82, $result['profit_rmb']);
    }

    public function test_five_percent_service_fee_is_deducted_once_for_each_project(): void
    {
        $entry = new FashionAdSpendEntry(['book_spend_usd' => 100, 'actual_spend_usd' => 105]);
        $this->assertSame(5.0, $entry->fee_usd);
        foreach ([
            ['fuzhuang', '郑州', 0.0, 95.38],
            ['fuzhuang', '深圳', 2.0, 82.38],
            ['danbao-general', '郑州', 2.0, 82.38],
            ['baokuan-fashion', '深圳', 2.0, 82.38],
            ['baokuan-general', '深圳', 2.0, 82.38],
        ] as [$code, $department, $storeFee, $profit]) {
            $formula = OperationProjectCatalog::departmentFormula(OperationProjectCatalog::performanceFormula($code), $department);
            $result = OperationProjectCatalog::generalReportFees($formula, 200, (float) $entry->actual_spend_usd, 10);
            $this->assertSame($storeFee, $result['store_fee']);
            $this->assertSame($profit, $result['profit_rmb']);
        }
    }

    public function test_single_general_uses_unrounded_store_fee_and_sums_displayed_profits(): void
    {
        $formula = OperationProjectCatalog::performanceFormula('danbao-general');
        $rows = collect([[0, 35.35], [48.04, 6.82], [294.21, 122.23], [193.48, 72.03]])
            ->map(fn ($values) => OperationProjectCatalog::generalReportFees($formula, $values[0], $values[1], 0));

        $this->assertSame([0.0, 0.48, 2.94, 1.93], $rows->pluck('store_fee')->all());
        $this->assertSame([-229.78, 141.80, 345.39, 281.42], $rows->pluck('profit_rmb')->all());
        $this->assertSame(538.83, round($rows->sum('profit_rmb'), 2));
    }

    public function test_popular_general_deducts_actual_spend_once_and_misc_in_rmb(): void
    {
        $formula = OperationProjectCatalog::performanceFormula('baokuan-general');
        $entry = new FashionAdSpendEntry(['book_spend_usd' => 100, 'actual_spend_usd' => 105.79]);
        $this->assertSame(5.79, $entry->fee_usd);
        $result = OperationProjectCatalog::generalReportFees($formula, 179.96, (float) $entry->actual_spend_usd, 10);
        $this->assertSame(1.80, $result['store_fee']);
        $this->assertSame(-0.40, $result['profit_rmb']);
        $this->assertSame(-10.0, OperationProjectCatalog::generalReportFees($formula, 0, 0, 10)['profit_rmb']);
    }
}
