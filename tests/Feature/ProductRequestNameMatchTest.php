<?php

namespace Tests\Feature;

use App\Portals\ProductRequests\Http\Controllers\ProductRequestController;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

class ProductRequestNameMatchTest extends TestCase
{
    public function test_old_exact_and_phrase_matches_survive_three_hundred_newer_partial_matches(): void
    {
        config(['admin.database.connection' => 'dedupe_test', 'database.connections.dedupe_test' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        $db = DB::connection('dedupe_test');
        $db->statement('CREATE TABLE product_request_link_skus (id INTEGER PRIMARY KEY, product_name TEXT, supplier_url_hash TEXT, skus TEXT)');
        $table = $db->table('product_request_link_skus');
        $table->insert([
            ['product_name' => '猫毛清理器', 'supplier_url_hash' => 'original', 'skus' => 'ZZGlove260908-1pc'],
            ['product_name' => '多功能猫毛清理器', 'supplier_url_hash' => 'phrase', 'skus' => 'B'],
            ['product_name' => '猫毛清理器', 'supplier_url_hash' => 'empty', 'skus' => ''],
        ]);
        foreach (array_chunk(range(1, 310), 100) as $ids) {
            $table->insert(array_map(fn ($id) => [
                'product_name' => '清洁器', 'supplier_url_hash' => "partial-$id", 'skus' => "sku-$id",
            ], $ids));
        }

        $controller = app(ProductRequestController::class);
        $matches = (new ReflectionMethod($controller, 'linkSkuNameMatches'))->invoke($controller, '猫毛清理器', 3);
        $this->assertSame(['original', 'phrase', 'partial-310'], $matches->pluck('supplier_url_hash')->all());
    }
}
