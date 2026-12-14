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

    public function test_query_string_cannot_switch_the_shopify_library_source(): void
    {
        $this->assertSame('shopify', $this->filters(['source' => ''])['source']);
        $this->assertSame('shopify', $this->filters(['source' => 'shopline'])['source']);
    }

    public function test_danbao_general_library_only_allows_shopline_and_xshoppy(): void
    {
        $this->assertSame(['shopline', 'xshoppy'], $this->filters([], 'danbao-general')['sources']);
        $this->assertSame('', $this->filters(['source' => 'shopify'], 'danbao-general')['source']);
        $this->assertSame('xshoppy', $this->filters(['source' => 'xshoppy'], 'danbao-general')['source']);
        $this->assertSame('shopline', $this->filters(['source' => 'shopline'], 'danbao-general')['source']);
        $this->assertSame('shopify', $this->filters(['source' => 'xshoppy'])['source']);
    }

    /** @param array<string, string> $query */
    private function filters(array $query, ?string $portal = null): array
    {
        $controller = (new ReflectionClass(OperationAiProductLibraryController::class))
            ->newInstanceWithoutConstructor();
        $request = Request::create('/operation/ai-product-library', 'GET', $query);
        if ($portal !== null) {
            $route = new \Illuminate\Routing\Route('GET', '/', static fn () => null);
            $route->defaults('library_portal', $portal);
            $route->bind($request);
            $request->setRouteResolver(static fn () => $route);
        }

        return (new ReflectionClass($controller))
            ->getMethod('filters')
            ->invoke($controller, $request);
    }
}
