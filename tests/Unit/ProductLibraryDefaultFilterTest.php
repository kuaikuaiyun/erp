<?php

namespace Tests\Unit;

use App\Portals\Aikaipin\Http\Controllers\ProductLibraryController;
use Illuminate\Http\Request;
use ReflectionClass;
use Tests\TestCase;

class ProductLibraryDefaultFilterTest extends TestCase
{
    public function test_product_library_defaults_to_shopify(): void
    {
        $this->assertSame('shopify', $this->filters([])['source']);
    }

    public function test_explicit_platform_filters_are_preserved(): void
    {
        $this->assertSame('', $this->filters(['source' => ''])['source']);
        $this->assertSame('xshoppy', $this->filters(['source' => 'xshoppy'])['source']);
        $this->assertSame('shopline', $this->filters(['source' => 'shopline'])['source']);
    }

    /** @param array<string, string> $query */
    private function filters(array $query): array
    {
        $controller = (new ReflectionClass(ProductLibraryController::class))
            ->newInstanceWithoutConstructor();

        return (new ReflectionClass($controller))
            ->getMethod('productFilters')
            ->invoke($controller, Request::create('/product-library', 'GET', $query));
    }
}
