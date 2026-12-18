<?php

namespace Tests\Unit;

use App\Portals\Fashion\OperationProjectCatalog;
use App\Portals\Fashion\PerformanceCalculationHints;
use PHPUnit\Framework\TestCase;

class PerformanceCalculationHintsTest extends TestCase
{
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
