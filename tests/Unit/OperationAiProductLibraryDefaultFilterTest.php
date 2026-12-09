<?php

namespace Tests\Unit;

use App\Portals\Operation\Http\Controllers\OperationAiProductLibraryController;
use Illuminate\Http\Request;
use ReflectionClass;
use Tests\TestCase;

class OperationAiProductLibraryDefaultFilterTest extends TestCase
{
    public function test_operation_product_library_defaults_to_shopify(): void
    {
        $this->assertSame('shopify', $this->filters([])['source']);
    }

    public function test_all_and_shopline_options_are_preserved(): void
    {
        $this->assertSame('', $this->filters(['source' => ''])['source']);
        $this->assertSame('shopline', $this->filters(['source' => 'shopline'])['source']);
    }

    /** @param array<string, string> $query */
    private function filters(array $query): array
    {
        $controller = (new ReflectionClass(OperationAiProductLibraryController::class))
            ->newInstanceWithoutConstructor();

        return (new ReflectionClass($controller))
            ->getMethod('filters')
            ->invoke($controller, Request::create('/operation/ai-product-library', 'GET', $query));
    }
}
