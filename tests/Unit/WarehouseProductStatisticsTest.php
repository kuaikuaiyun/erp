<?php

namespace Tests\Unit;

use App\Portals\Logistics\LogisticsProductStatisticsService;
use ReflectionMethod;
use Tests\TestCase;

class WarehouseProductStatisticsTest extends TestCase
{
    public function test_warehouse_feedback_keeps_distinct_variants_and_first_available_image_and_weight(): void
    {
        $item = (object) [
            'variant_key' => 'tongtu:blue', 'tongtu_sku' => ' Blue ', 'shopify_sku' => ' A ',
            'tongtu_product_code' => 'P1', 'tongtu_product_name' => 'Product',
            'product_image_url' => '', 'sale_weight_gram' => 0,
        ];
        $another = clone $item;
        $another->shopify_sku = 'B';
        $another->product_image_url = 'first.jpg';
        $another->sale_weight_gram = '180.0';
        $repeat = clone $another;
        $repeat->product_image_url = 'later.jpg';
        $repeat->sale_weight_gram = 200;
        $separate = clone $item;
        $separate->variant_key = 'shopify:a';
        $separate->tongtu_sku = null;

        $service = app(LogisticsProductStatisticsService::class);
        $groups = (new ReflectionMethod($service, 'warehouseVariantRows'))
            ->invoke($service, [$item, $another, $repeat, $separate]);

        $this->assertCount(2, $groups);
        $this->assertSame('Blue', $groups['tongtu:blue']['tongtu_sku']);
        $this->assertSame(['A', 'B'], array_values($groups['tongtu:blue']['shopify_skus']));
        $this->assertSame('first.jpg', $groups['tongtu:blue']['product_image_url']);
        $this->assertSame(180.0, $groups['tongtu:blue']['sale_weight_gram']);
        $this->assertSame(0.0, $groups['shopify:a']['sale_weight_gram']);
    }

    public function test_empty_warehouse_status_selection_never_reuses_the_unfiltered_product_cache(): void
    {
        config(['cache.default' => 'array']);
        $service = app(LogisticsProductStatisticsService::class);
        $key = new ReflectionMethod($service, 'statisticsCacheKey');
        $this->assertNotSame(
            $key->invoke($service, 'candidates', []),
            $key->invoke($service, 'candidates', ['include_product_codes' => []])
        );
    }
}
