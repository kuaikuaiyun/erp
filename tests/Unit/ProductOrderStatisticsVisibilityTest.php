<?php

namespace Tests\Unit;

use App\Models\AdminUser;
use App\Portals\Aikaipin\Http\Controllers\ProductOrderStatisticsController;
use ReflectionClass;
use Tests\TestCase;

class ProductOrderStatisticsVisibilityTest extends TestCase
{
    public function test_regular_users_are_scoped_to_products_they_created(): void
    {
        $query = $this->publicationQuery(canViewAllStatistics: false);

        $this->assertStringContainsString('created_by', $query->toSql());
        $this->assertContains(42, $query->getBindings());
    }

    public function test_supervisors_are_not_scoped_to_one_creator(): void
    {
        $query = $this->publicationQuery(canViewAllStatistics: true);

        $this->assertStringNotContainsString('created_by', $query->toSql());
        $this->assertNotContains(42, $query->getBindings());
    }

    private function publicationQuery(bool $canViewAllStatistics): \Illuminate\Database\Eloquent\Builder
    {
        $controller = (new ReflectionClass(ProductOrderStatisticsController::class))
            ->newInstanceWithoutConstructor();
        $user = new AdminUser();
        $user->setAttribute('id', 42);
        $filters = [
            'keyword' => '',
            'platform' => '',
            'created_by' => '',
            'published_by' => '',
            'store_id' => 0,
        ];

        return (new ReflectionClass($controller))
            ->getMethod('publicationQuery')
            ->invoke($controller, $filters, $user, $canViewAllStatistics);
    }
}
