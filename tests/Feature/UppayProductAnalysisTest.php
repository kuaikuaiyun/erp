<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Portal;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Uppay\ProductAnalysisStore;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UppayProductAnalysisTest extends TestCase
{
    public function test_disputes_are_imported_once_and_counted_per_distinct_product_and_store(): void
    {
        config(['admin.database.connection' => null, 'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $this->withoutMiddleware();
        $this->createSourceTables();

        DB::table('assistant_domain_stores')->insert([
            ['id' => 1, 'project' => '单包百货项目', 'shop_name' => 'A', 'domain' => 'a.example'],
            ['id' => 2, 'project' => '单包百货运营系统', 'shop_name' => 'B', 'domain' => 'b.example'],
            ['id' => 3, 'project' => '单包服装项目', 'shop_name' => 'C', 'domain' => 'c.example'],
        ]);
        DB::table('assistant_domain_stores')->where('id', 1)->update([
            'owner_user_id' => 31, 'team' => json_encode(['Fixture team']),
        ]);
        $this->addOrder(1, 1, '#0007', 'paid', '2026-11-30 23:59:59');
        $this->addOrder(2, 1, '0008', 'refunded', '2026-11-01 00:00:00');
        $this->addOrder(3, 2, '0007', 'paid', '2026-11-30 10:00:00');
        $this->addOrder(4, 3, '0009', 'paid', '2026-11-30 10:00:00');
        $this->addOrder(5, 1, '0010', 'pending', '2026-11-30 10:00:00');
        $this->addOrder(6, 1, '0011', 'paid', '2026-12-01 00:00:00');
        foreach ([[1, 99, '原商品名称'], [1, 99, '原商品名称'], [1, 100, '沙发靠垫'],
            [2, 99, '新款沙发'], [3, 99, '另一家沙发'], [4, 99, '服装'], [5, 99, '未付款'], [6, 99, '新款沙发']] as [$order, $product, $name]) {
            DB::table('fashion_logistics_order_items')->insert([
                'fashion_logistics_order_id' => $order, 'product_id' => $product, 'product_name' => $name, 'quantity' => 1,
                'sku' => 'SKU-'.$product,
            ]);
        }

        $user = \Mockery::mock(AdminUser::class)->makePartial();
        $user->id = 30;
        $user->shouldReceive('isAdministrator')->andReturn(false, true);
        $entry = \Mockery::mock(PortalEntryController::class);
        $entry->shouldReceive('portalContext')->andReturn(['portal' => new Portal(['code' => 'uppay']), 'user' => $user]);
        $this->app->instance(PortalEntryController::class, $entry);
        $payload = ['numbers' => "#0007\r\n0007\n0009\n0010\n0008"];
        $preview = '/uppay/product-analysis/preview';
        $import = '/uppay/product-analysis/import';

        $this->postJson($import, $payload + ['orders' => [0 => 1]])->assertForbidden();
        $this->postJson($preview, $payload)->assertOk()->assertJsonPath('duplicates', 1)
            ->assertJsonCount(2, 'lines.0.matches')->assertJsonCount(0, 'lines.1.matches')
            ->assertJsonCount(0, 'lines.2.matches')->assertJsonPath('lines.3.matches.0.id', '2');
        $this->postJson($import, $payload + ['orders' => [0 => 4]])->assertUnprocessable();
        $summaryQuery = http_build_query(['q' => '沙发', 'from' => '2026-11-01', 'to' => '2026-11-30']);
        $listUrl = '/uppay/product-analysis/list?'.$summaryQuery;
        $totalsUrl = '/uppay/product-analysis/totals?'.$summaryQuery;
        $this->getJson($listUrl)->assertOk()->assertJsonPath('total', '3');
        $this->getJson($totalsUrl)->assertOk()->assertJsonPath('rate', '0.00%');
        $this->postJson($import, $payload + ['orders' => [0 => 1]])->assertOk();
        $this->getJson($totalsUrl)->assertOk()->assertJsonPath('rate', '33.33%');
        $refreshed = $this->getJson($listUrl)->assertOk()->json('html');
        self::assertStringContainsString('50.00%', $refreshed);
        self::assertStringContainsString('100.00%', $refreshed);
        $this->postJson($import, $payload + ['orders' => [0 => 1]])->assertOk();
        $this->assertDatabaseCount(ProductAnalysisStore::DISPUTES, 1);
        $this->assertDatabaseHas(ProductAnalysisStore::DISPUTES, ['external_order_id' => '1', 'imported_by' => 30]);

        $store = app(ProductAnalysisStore::class);
        $filters = ['from' => '2026-11-01', 'to' => '2026-11-30'];
        $products = $store->products($filters + ['q' => '沙发']);
        self::assertSame(3, $products->total());
        $db = DB::connection();
        $db->enableQueryLog();
        try {
            $store->products($filters + ['q' => '沙发', 'page' => 2, 'sort' => 'dispute_rate', 'direction' => 'asc']);
            $store->orderTotals($filters + ['q' => '沙发']);
            self::assertSame([], $db->getQueryLog());
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }
        self::assertEquals(['order_count' => 3, 'dispute_count' => 1], (array) $store->orderTotals($filters));
        self::assertEquals(['order_count' => 3, 'dispute_count' => 1], (array) $store->orderTotals($filters + ['q' => '沙发']));
        self::assertEquals(['order_count' => 2, 'dispute_count' => 1], (array) $store->orderTotals($filters + ['q' => '新款']));
        self::assertEquals(['order_count' => 0, 'dispute_count' => 0], (array) $store->orderTotals($filters + ['q' => '无匹配']));
        $rows = $products->getCollection()->keyBy('product_name');
        self::assertEquals([2, 1, 50], [$rows['新款沙发']->order_count, $rows['新款沙发']->dispute_count, $rows['新款沙发']->dispute_rate]);
        self::assertEquals(1, $rows['沙发靠垫']->dispute_count);
        self::assertEquals(0, $rows['另一家沙发']->dispute_count);
        foreach (['order_count' => [1, 1, 2], 'dispute_count' => [0, 1, 1], 'dispute_rate' => [0, 50, 100]] as $sort => $ascending) {
            foreach (['asc' => $ascending, 'desc' => array_reverse($ascending)] as $direction => $expected) {
                $sorted = $store->products($filters + ['q' => '沙发', 'sort' => $sort, 'direction' => $direction]);
                self::assertEquals($expected, $sorted->getCollection()->pluck($sort)->all());
            }
        }
        $this->getJson('/uppay/product-analysis?direction=invalid')
            ->assertUnprocessable()->assertJsonValidationErrors('direction');

        $detailUrl = '/uppay/product-analysis/detail?'.http_build_query([
            'store_id' => 1, 'platform' => 'shopline', 'identity_type' => 'product', 'identity_value' => '99',
            'from' => '2026-11-01', 'to' => '2026-11-30', 'per_page' => 5,
        ]);
        $overview = $this->getJson($detailUrl.'&tab=overview')->assertOk()->json('html');
        self::assertStringContainsString('<code>99</code>', $overview);
        self::assertStringContainsString('50.00%', $overview);

        $orders = $this->getJson($detailUrl.'&tab=orders&page=3')->assertOk()->json('html');
        self::assertSame(1, substr_count($orders, '#0007'));
        self::assertStringContainsString('0008', $orders);
        self::assertStringContainsString('SKU-99', $orders);
        self::assertStringContainsString('a.example', $orders);
        self::assertStringContainsString('Fixture owner', $orders);
        self::assertStringContainsString('Fixture team', $orders);
        self::assertStringContainsString('USD 123.45', $orders);
        self::assertStringContainsString('Fixture payment', $orders);
        self::assertStringNotContainsString('0011', $orders);
        self::assertStringContainsString('>2</td>', $orders);
        $filtered = $this->getJson($detailUrl.'&tab=orders&keyword=0008')->assertOk()->json('html');
        self::assertStringNotContainsString('#0007', $filtered);
        $disputes = $this->getJson($detailUrl.'&tab=disputes')->assertOk()->json('html');
        self::assertStringContainsString('#0007', $disputes);
        self::assertStringNotContainsString('0008', $disputes);
        self::assertStringContainsString('Fixture administrator', $disputes);
        self::assertStringContainsString('Fixture owner', $disputes);
    }

    private function addOrder(int $id, int $store, string $number, string $status, string $paidAt): void
    {
        DB::table('fashion_logistics_orders')->insert([
            'id' => $id, 'assistant_domain_store_id' => $store, 'order_number' => $number, 'external_order_id' => (string) $id,
            'source_platform' => 'shopline', 'payment_status' => $status, 'paid_at_utc' => $paidAt,
            'payment_method_title' => 'Fixture payment', 'currency' => 'USD', 'total_amount' => 123.45,
        ]);
    }

    private function createSourceTables(): void
    {
        Schema::create((new AdminUser())->getTable(), function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('username');
        });
        DB::table((new AdminUser())->getTable())->insert([
            ['id' => 30, 'name' => 'Fixture administrator', 'username' => 'fixture_admin'],
            ['id' => 31, 'name' => 'Fixture owner', 'username' => 'fixture_owner'],
        ]);
        Schema::create('assistant_domain_stores', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->json('team')->nullable();
            foreach (['project', 'shop_name', 'domain'] as $field) {
                $table->string($field);
            }
        });
        Schema::create('fashion_logistics_orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('assistant_domain_store_id');
            foreach (['order_number', 'external_order_id', 'source_platform', 'payment_status', 'status',
                'payment_method', 'payment_method_title', 'currency'] as $field) {
                $table->string($field)->nullable();
            }
            $table->decimal('total_amount', 18, 4)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('paid_at_utc')->nullable();
        });
        Schema::create('fashion_logistics_order_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('fashion_logistics_order_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('variation_id')->nullable();
            $table->string('sku')->nullable();
            $table->string('product_name');
            $table->string('image_url')->nullable();
            $table->integer('quantity');
        });
        Schema::create('portals', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
        });
        DB::table('portals')->insert(['code' => 'uppay']);
        Schema::create('portal_menus', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('portal_id');
            $table->unsignedInteger('parent_id');
            foreach (['code', 'title', 'title_key', 'path', 'icon', 'permission_slug'] as $field) {
                $table->string($field);
            }
            $table->integer('sort');
            $table->boolean('is_enabled');
            $table->timestamps();
        });
        Schema::create(config('admin.database.permissions_table'), function (Blueprint $table): void {
            $table->id();
            foreach (['name', 'slug', 'http_path', 'http_method'] as $field) {
                $table->string($field);
            }
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_10_000002_install_uppay_product_analysis.php'))->up();
    }
}
