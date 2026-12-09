<?php

namespace Tests\Unit;

use App\Portals\Logistics\AbnormalOrderService;
use ReflectionClass;
use Tests\TestCase;

class AbnormalOrderBrushOwnerFilterTest extends TestCase
{
    public function test_abnormal_order_query_excludes_assigned_and_fallback_brush_owners(): void
    {
        $service = new AbnormalOrderService();
        $reflection = new ReflectionClass($service);
        $reflection->getProperty('cachedKeys')->setValue($service, [
            'skus' => [],
            'product_codes' => [],
        ]);

        $query = $service->query();
        $sql = $query->toSql();

        $this->assertStringContainsString('assigned_owner_name', $sql);
        $this->assertStringContainsString('user_name', $sql);
        $this->assertSame(2, collect($query->getBindings())->filter(
            static fn (mixed $binding): bool => $binding === '%刷单%'
        )->count());
    }
}
