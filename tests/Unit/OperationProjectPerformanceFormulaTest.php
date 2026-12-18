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

    public function test_the_three_project_formulas_use_the_operating_exchange_rate(): void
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
            'store_fee_rate' => 0.015,
            'usd_to_rmb_rate' => 6.5,
        ], OperationProjectCatalog::performanceFormula('baokuan-general'));
        self::assertNull(OperationProjectCatalog::performanceFormula('fuzhuang'));
    }
}
