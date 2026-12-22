<?php

namespace Tests\Unit;

use App\Portals\Fashion\OperationProjectCatalog;
use App\Portals\Fashion\Http\Controllers\PerformanceReportController;
use App\Portals\Fashion\PerformanceCalculationHints;
use PHPUnit\Framework\TestCase;

class PerformanceCalculationHintsTest extends TestCase
{
    public function test_mixed_fashion_summary_only_charges_non_exempt_sales(): void
    {
        $controller = (new \ReflectionClass(PerformanceReportController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty($controller, 'project'))->setValue($controller, OperationProjectCatalog::get('fuzhuang'));
        $calculate = new \ReflectionMethod($controller, 'performanceFinancials');
        $formula = OperationProjectCatalog::performanceFormula('fuzhuang');
        $entries = collect([['book_spend_usd' => 18, 'actual_spend_usd' => 20, 'misc_fee_rmb' => 5]]);
        $result = $calculate->invoke($controller, 300.0, $entries, $formula, null, 200.0);
        self::assertSame(1.0, $result['store_fee']);
        self::assertSame(1077.25, $result['profit_rmb']);
    }

    public function test_manual_rate_recalculates_profit_and_daily_misc_without_changing_revenue(): void
    {
        $controller = (new \ReflectionClass(PerformanceReportController::class))->newInstanceWithoutConstructor();
        $calculate = new \ReflectionMethod($controller, 'performanceFinancials');
        $formula = OperationProjectCatalog::performanceFormula('danbao-general');
        $formula['usd_to_rmb_rate'] = $formula['misc_exchange_rate'] = 7.25;
        $entries = collect([['book_spend_usd' => 18, 'actual_spend_usd' => 20]]);
        $fees = [['amount_rmb' => 14.50, 'amount_usd' => 2.23]];
        $result = $calculate->invoke($controller, 100.0, $entries, $formula, $fees);

        self::assertSame(2.0, $result['misc_fee_usd']);
        self::assertSame(100 / 22, $result['total_roi']);
        self::assertSame(286.38, $result['profit_rmb']);
        $hints = PerformanceCalculationHints::financials($result + [
            'revenue' => 100, 'misc_fee_detail' => ['source' => 'assistant', 'exchange_rate' => 7.25],
        ], $formula, '运营当日');
        self::assertStringContainsString('¥14.50 ÷ 7.25 = $2.00', $hints['misc_fee']);
        self::assertStringContainsString('× 7.25 − ¥14.50 = ¥286.38', $hints['profit']);
    }

    public function test_daily_hints_use_all_stores_and_include_misc_in_roi(): void
    {
        $formula = OperationProjectCatalog::performanceFormula('danbao-general');
        $data = [
            'revenue' => 43.87, 'operator_daily_revenue' => 100.25,
            'actual_ad_spend' => 50, 'book_ad_spend' => 48, 'service_fee' => 2,
            'misc_fee_rmb' => 6.5, 'misc_fee_usd' => 1,
            'misc_fee_detail' => ['source' => 'assistant', 'exchange_rate' => 6.5],
            'total_roi' => 100.25 / 51,
        ] + OperationProjectCatalog::generalReportFees($formula, 100.25, 50, 6.5);
        $hints = PerformanceCalculationHints::financials($data, $formula, '运营当日');
        self::assertStringContainsString('$100.25 ÷ ($50.00 + $1.00) = 1.97', $hints['roi']);
        self::assertStringContainsString('$50.00 − $48.00 = $2.00', $hints['service_fee']);
        self::assertStringContainsString('¥6.50 ÷ 6.5 = $1.00', $hints['misc_fee']);
        self::assertStringContainsString('$100.25 × 1% = $1.00', $hints['store_fee']);
        self::assertStringContainsString('$100.25 × 62.5% − $50.00 − $100.25 × 1%', $hints['profit']);
        self::assertStringContainsString('$43.87 ÷ 2 = $21.94', PerformanceCalculationHints::sales(43.87, 2, '本店当日')['average']);
    }

    public function test_empty_summary_explains_missing_roi(): void
    {
        $data = array_fill_keys(['revenue', 'actual_ad_spend', 'book_ad_spend', 'service_fee',
            'misc_fee_rmb', 'misc_fee_usd', 'store_fee', 'profit_rmb'], 0);
        $data['total_roi'] = null;
        $hints = PerformanceCalculationHints::financials($data, OperationProjectCatalog::performanceFormula('danbao-general'), '汇总');
        self::assertStringContainsString('不计算 ROI', $hints['roi']);
        self::assertStringContainsString('没有订单', PerformanceCalculationHints::sales(0, 0, '汇总')['average']);
    }
}
