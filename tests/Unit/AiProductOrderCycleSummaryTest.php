<?php

namespace Tests\Unit;

use App\Models\AiProductShopifyPublication;
use App\Portals\Aikaipin\AiProductOrderStatisticsService;
use App\Portals\Aikaipin\Http\Controllers\ProductOrderStatisticsController;
use Carbon\CarbonImmutable;
use ReflectionClass;
use Tests\TestCase;

class AiProductOrderCycleSummaryTest extends TestCase
{
    public function test_order_statistics_accepts_normalized_and_chinese_paid_statuses(): void
    {
        $service = new AiProductOrderStatisticsService();
        $sql = (new ReflectionClass($service))
            ->getMethod('eligiblePaymentStatusSql')
            ->invoke($service, 'orders');

        foreach (['paid', 'partially_paid', 'partially_refunded', 'refunded', '已付款', '部分付款', '部分退款', '已退款'] as $status) {
            $this->assertStringContainsString("'{$status}'", $sql);
        }
        $this->assertStringContainsString("LOWER(TRIM(COALESCE(orders.payment_status, '')))", $sql);
    }

    public function test_cycle_summary_keeps_new_product_denominator_and_deduplicates_listing_records(): void
    {
        $publications = collect();
        $id = 1;
        for ($productId = 1; $productId <= 20; $productId++) {
            for ($storeId = 1; $storeId <= 5; $storeId++) {
                $publications->push(new AiProductShopifyPublication([
                    'id' => $id++,
                    'aikaipin_product_id' => $productId,
                    'assistant_domain_store_id' => $storeId,
                    'platform' => 'shopify',
                    'published_at' => '2026-12-02 00:00:00',
                ]));
            }
        }
        // A retry/variant for the same product, platform and store must not
        // increase the product × platform × store listing count.
        $publications->push(new AiProductShopifyPublication([
            'id' => $id,
            'aikaipin_product_id' => 1,
            'assistant_domain_store_id' => 1,
            'platform' => 'shopify',
            'published_at' => '2026-12-03 00:00:00',
        ]));

        $newOrders = collect(range(1, 150))->map(function (int $order) use ($publications): array {
            $productId = (($order - 1) % 10) + 1;
            $publication = $publications->firstWhere('aikaipin_product_id', $productId);
            return ['id' => $order, 'revenue' => 38.2, 'items' => [['publication_id' => (int) $publication->id]]];
        });
        $allOrders = $newOrders->concat(collect(range(151, 230))->map(
            fn (int $order): array => ['id' => $order, 'revenue' => 33.15, 'items' => []],
        ));

        $reflection = new ReflectionClass(ProductOrderStatisticsController::class);
        $controller = $reflection->newInstanceWithoutConstructor();
        $summary = $reflection->getMethod('cycleSummary')->invoke(
            $controller,
            collect(range(1, 20)),
            $publications,
            $newOrders,
            $allOrders,
            CarbonImmutable::parse('2026-12-01', 'UTC'),
            CarbonImmutable::parse('2026-12-09', 'UTC'),
        );

        $this->assertSame(20, $summary['new_product_count']);
        $this->assertSame(10, $summary['converted_new_product_count']);
        $this->assertSame(50.0, $summary['conversion_rate']);
        $this->assertSame(100, $summary['new_publication_count']);
        $this->assertSame(5.0, $summary['average_publications']);
        $this->assertSame(150, $summary['new_order_count']);
        $this->assertEqualsWithDelta(5730.0, $summary['new_revenue'], 0.001);
        $this->assertSame(230, $summary['all_order_count']);
        $this->assertEqualsWithDelta(8382.0, $summary['all_revenue'], 0.001);
    }
}
