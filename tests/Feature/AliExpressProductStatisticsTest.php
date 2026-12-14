<?php

namespace Tests\Feature;

use App\Models\AliExpressSelectionSku;
use App\Models\LogisticsOrder;
use App\Models\LogisticsOrderItem;
use App\Portals\Logistics\LogisticsOrderItemService;
use App\Portals\Logistics\LogisticsProductStatisticsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class AliExpressProductStatisticsTest extends TestCase
{
    private const PRODUCT_ID = '1005011587308259';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'admin.database.connection' => null]);
        DB::purge('sqlite');
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', static fn (...$values) => in_array(null, $values, true) ? null : implode('', $values));

        foreach ([new LogisticsOrder(), new LogisticsOrderItem()] as $model) {
            Schema::create($model->getTable(), function (Blueprint $table) use ($model): void {
                $table->id();
                foreach (array_diff($model->getFillable(), ['aliexpress_product_id']) as $field) {
                    $table->text($field)->nullable();
                }
                $table->timestamps();
            });
        }
        (require database_path('migrations/2026_12_14_000002_add_aliexpress_product_id_to_logistics_order_items.php'))->up();

        Schema::create('aliexpress_selection_products', function (Blueprint $table): void {
            $table->id();
            $table->string('supplier_product_id', 32);
        });
        Schema::create('aliexpress_selection_skus', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('sku');
            $table->string('sku_key')->unique();
            $table->boolean('is_enabled');
        });
        Schema::create('logistics_tongtu_sku_mappings', function (Blueprint $table): void {
            $table->id();
            foreach (['shopify_sku', 'status', 'tongtu_product_code', 'tongtu_sku', 'tongtu_product_name', 'tongtu_product_packing_name'] as $field) {
                $table->string($field)->nullable();
            }
        });
    }

    public function test_new_orders_snapshot_active_exact_smt_mappings_and_do_not_reassign_old_lines(): void
    {
        $selectionId = $this->selection(self::PRODUCT_ID, ['SMT-RED', 'SMT-BLUE', 'ORDINARY']);
        DB::table('aliexpress_selection_skus')->insert([
            'product_id' => $selectionId, 'sku' => 'SMT-DISABLED',
            'sku_key' => AliExpressSelectionSku::keyFor('SMT-DISABLED'), 'is_enabled' => false,
        ]);
        $payload = $this->payload([' SMT-RED ', 'SMT-BLUE', 'ORDINARY', 'SMT-DISABLED', 'SMT-red']);
        $service = app(LogisticsOrderItemService::class);
        $new = $this->order('101');
        $old = $this->order('100');
        $service->syncFromShopifyPayload($old, $payload);
        $service->syncFromShopifyPayload($new, $payload, snapshotAliExpressProducts: true);
        $expected = [
            'SMT-RED' => self::PRODUCT_ID, 'SMT-BLUE' => self::PRODUCT_ID, 'ORDINARY' => null,
            'SMT-DISABLED' => null, 'SMT-red' => null,
        ];
        $this->assertSame($expected, $new->items()->orderBy('id')->pluck('aliexpress_product_id', 'shopify_sku')->all());

        DB::table('aliexpress_selection_products')->where('id', $selectionId)->update(['supplier_product_id' => '778899']);
        $service->syncFromShopifyPayload($new, $payload);
        $service->syncFromShopifyPayload($old, $payload);
        $this->assertSame($expected, $new->items()->orderBy('id')->pluck('aliexpress_product_id', 'shopify_sku')->all());
        $this->assertSame(0, $old->items()->whereNotNull('aliexpress_product_id')->count());
        $this->assertSame(0, $new->items()->whereNotNull('tongtu_product_code')->count());
    }

    public function test_products_group_across_stores_and_count_each_order_once_with_legacy_fallbacks(): void
    {
        $this->selection(self::PRODUCT_ID, ['SMT-RED', 'SMT-BLUE']);
        $service = app(LogisticsOrderItemService::class);
        $service->syncFromShopifyPayload($this->order('101', 'North'), $this->payload(['SMT-RED', 'SMT-BLUE', 'ORDINARY']), true);
        $service->syncFromShopifyPayload($this->order('102', 'South'), $this->payload(['SMT-BLUE']), true);
        $service->syncFromShopifyPayload($this->order('100'), $this->payload(['SMT-RED']));
        DB::table('logistics_tongtu_sku_mappings')->insert([
            ['shopify_sku' => 'ordinary', 'status' => 'matched', 'tongtu_product_code' => self::PRODUCT_ID],
        ]);
        $statistics = app(LogisticsProductStatisticsService::class);
        $filters = ['include_aliexpress_products' => true];
        $aliExpressKey = 'aliexpress-product:'.self::PRODUCT_ID;
        $tongtuKey = 'tongtu-product-code:'.self::PRODUCT_ID;
        $legacyKey = 'shopify-sku:smt-red';
        $keys = [$aliExpressKey, $tongtuKey, $legacyKey];
        $this->assertEquals([
            $aliExpressKey => 2, $legacyKey => 1, $tongtuKey => 1,
        ], $statistics->relatedOrderCountsQuery($filters, $keys)->pluck('order_count', 'product_key')->all());
        $this->assertEquals([
            $aliExpressKey => 2, $tongtuKey => 1,
        ], $statistics->relatedOrderCountsQuery($filters + ['match_status' => 'matched'], $keys)->pluck('order_count', 'product_key')->all());
        $this->assertEquals([
            $legacyKey => 1,
        ], $statistics->relatedOrderCountsQuery($filters + ['match_status' => 'unmatched'], $keys)->pluck('order_count', 'product_key')->all());
        $this->assertEquals([
            $legacyKey => 2, $tongtuKey => 1,
        ], $statistics->relatedOrderCountsQuery([], $keys)->pluck('order_count', 'product_key')->all());

        $aggregate = (new ReflectionMethod($statistics, 'metricCandidateQuery'))->invoke($statistics, $filters + ['keyword' => self::PRODUCT_ID]);
        $row = $aggregate->where('items.product_key', $aliExpressKey)->first();
        $this->assertEquals(3, $row->sales);
        $this->assertEquals(40, $row->revenue);
        $this->assertEquals(2, $row->shop_count);
    }

    private function selection(string $productId, array $skus): int
    {
        $id = DB::table('aliexpress_selection_products')->insertGetId(['supplier_product_id' => $productId]);
        foreach ($skus as $sku) {
            DB::table('aliexpress_selection_skus')->insert([
                'product_id' => $id, 'sku' => $sku, 'sku_key' => AliExpressSelectionSku::keyFor($sku), 'is_enabled' => true,
            ]);
        }

        return $id;
    }

    private function order(string $id, string $store = 'North'): LogisticsOrder
    {
        return LogisticsOrder::query()->create([
            'shopify_order_id' => $id, 'store_name' => $store,
            'procurement_channel' => LogisticsOrder::PROCUREMENT_ALIEXPRESS, 'paid_amount_usd' => 24,
        ]);
    }

    private function payload(array $skus): array
    {
        return ['lineItems' => ['nodes' => array_map(static fn (int $index, string $sku): array => [
            'id' => 'gid://shopify/LineItem/'.(700 + $index), 'sku' => $sku, 'title' => 'Test product', 'quantity' => 1,
        ], array_keys($skus), $skus)]];
    }
}
