<?php

namespace Tests\Unit;

use App\Portals\Fashion\OperationProjectCatalog;
use PHPUnit\Framework\TestCase;

class OperationProjectPerformanceFormulaTest extends TestCase
{
    public function test_danbao_fashion_uses_its_domain_store_project(): void
    {
        self::assertSame(['单包服装项目'], OperationProjectCatalog::storeProjectNames(
            OperationProjectCatalog::get('fuzhuang')
        ));
    }

    public function test_four_project_formulas_use_the_operating_exchange_rate(): void
    {
        self::assertSame([
            'gross_margin_rate' => 0.625,
            'store_fee_rate' => 0.01,
            'usd_to_rmb_rate' => 6.5,
        ], OperationProjectCatalog::performanceFormula('danbao-general'));
        self::assertSame([
            'gross_margin_rate' => 0.50,
            'store_fee_rate' => 0.01,
            'usd_to_rmb_rate' => 6.5,
        ], OperationProjectCatalog::performanceFormula('baokuan-fashion'));
        self::assertSame([
            'gross_margin_rate' => 0.45,
            'store_fee_rate' => 0.01,
            'usd_to_rmb_rate' => 6.5,
            'department_margin_rates' => ['孵化二部' => 0.65],
        ], OperationProjectCatalog::performanceFormula('baokuan-general'));
        $formula = OperationProjectCatalog::performanceFormula('fuzhuang');
        self::assertSame(0.625, $formula['gross_margin_rate']);
        self::assertSame(6.5, $formula['usd_to_rmb_rate']);
        self::assertSame(0.0, OperationProjectCatalog::departmentFormula($formula, '单包服装郑州运营部')['store_fee_rate']);
        self::assertSame(0.01, OperationProjectCatalog::departmentFormula($formula, '西安')['store_fee_rate']);
        self::assertSame(0.01, OperationProjectCatalog::departmentFormula(OperationProjectCatalog::performanceFormula('danbao-general'), '郑州')['store_fee_rate']);
    }
}
