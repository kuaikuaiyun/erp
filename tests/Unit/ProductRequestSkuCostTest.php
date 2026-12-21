<?php

namespace Tests\Unit;

use App\Portals\ProductRequests\SkuLogisticsCost;
use Tests\TestCase;

class ProductRequestSkuCostTest extends TestCase
{
    public function test_cost_matches_pcl_examples_and_keeps_zero_distinct_from_missing_values(): void
    {
        $this->assertSame('$7.94', SkuLogisticsCost::display(['price' => '6.7', 'weight' => '311']));
        $this->assertSame('$11.86', SkuLogisticsCost::display(['price' => '10.5', 'weight' => '582']));
        $this->assertSame('$3.08', SkuLogisticsCost::display(['price' => '0', 'weight' => 0]));
        $this->assertSame('缺采购价', SkuLogisticsCost::display(['weight' => 180]));
        $this->assertSame('缺重量', SkuLogisticsCost::display(['price' => 0]));
        $this->assertSame('重量异常', SkuLogisticsCost::display(['price' => 1, 'weight' => -1]));
    }

    public function test_range_only_uses_confirmed_skus_with_complete_costs(): void
    {
        $this->view('portals.product-requests.operation.partials.sku-costs', [
            'skus' => ['blue', 'red', 'green'],
            'values' => [
                'blue' => ['price' => 65, 'weight' => 0],
                'red' => ['price' => 13, 'weight' => 0],
                'green' => ['weight' => 311],
                'removed' => ['price' => 0, 'weight' => 0],
            ],
        ])->assertSee('$5.08 – $13.08')->assertSee('部分缺数据')
            ->assertSeeInOrder(['blue', '$13.08', 'red', '$5.08', 'green', '缺采购价'])
            ->assertDontSee('removed');
    }
}
