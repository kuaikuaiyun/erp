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

    private function catalogFixture(): array
    {
        config(['admin.database.connection' => null, 'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $this->withoutMiddleware();
        $this->createSourceTables();
        DB::table('assistant_domain_stores')->insert([
            ['id' => 1, 'project' => '单包百货项目', 'shop_name' => 'A', 'domain' => 'a.example', 'owner_user_id' => 31],
            ['id' => 2, 'project' => '单包百货', 'shop_name' => 'B', 'domain' => 'b.example', 'owner_user_id' => 30],
        ]);
        $this->addOrder(1, 1, 'first', 'paid', '2025-12-31 23:59:59');
        $this->addOrder(2, 2, 'second', 'paid', '2026-01-01 00:00:00');
        $this->addOrder(3, 1, 'third', 'paid', '2026-01-05 12:00:00');
        foreach ([[1, 11], [1, 12], [2, 13], [3, 11]] as [$order, $product]) {
            DB::table('fashion_logistics_order_items')->insert([
                'fashion_logistics_order_id' => $order, 'product_id' => $product, 'product_name' => 'Test '.$product,
                'quantity' => 1, 'sku' => 'CODE-'.$product,
            ]);
        }
        $user = \Mockery::mock(AdminUser::class)->makePartial();
        $user->id = 30;
        $user->shouldReceive('isAdministrator')->andReturn(true);
        $entry = \Mockery::mock(PortalEntryController::class);
        $entry->shouldReceive('portalContext')->andReturn(['portal' => new Portal(['code' => 'uppay']), 'user' => $user]);
        $this->app->instance(PortalEntryController::class, $entry);
        $store = app(ProductAnalysisStore::class);
        $store->record([$store->matches(['first'])->first()->first()], 30);
        $products = $store->products([])->getCollection()->keyBy('identity_value');

        return [$store, $products[11]->group_id, $products[12]->group_id, $products[13]->group_id];
    }

    public function test_tags_merge_and_undo_recount_orders_and_keep_original_payment_buckets(): void
    {
        [$store, $a, $b, $c] = $this->catalogFixture();
        $path = '/uppay/product-analysis/';
        $this->getJson($path.'list?view=tags')->assertOk()->assertJsonPath('total', '1');
        $this->getJson($path.'totals?view=tags')->assertJsonPath('pending_count', '3')->assertJsonPath('rate', '33.33%');
        $this->postJson($path.'catalog/assign', ['ids' => [$a, $b], 'tag_name' => '沙发'])->assertOk();
        $this->postJson($path.'catalog/assign', ['ids' => [$c], 'tag_name' => '家居'])->assertOk();
        $tag = DB::table('uppay_product_tags')->where('name', '沙发')->value('id');
        $group = $store->products(['view' => 'tags', 'tag' => $tag])->items()[0];
        self::assertEquals([2, 2, 1], [$group->product_count, $group->order_count, $group->dispute_count]);
        $this->getJson($path.'totals?view=tags')->assertJsonPath('tag_count', '2')->assertJsonPath('pending_count', '0');
        $this->getJson($path.'detail?tag='.$tag.'&tab=overview')->assertOk();
        $this->getJson($path.'detail?tag='.$tag.'&tab=trend&unit=month')->assertOk()->assertSee('2025-12')->assertSee('2026-01');
        $this->getJson($path.'detail?tag='.$tag.'&tab=orders&period_from=2025-12-01&period_to=2025-12-31')
            ->assertOk()->assertSee('first')->assertDontSee('third');
        $this->postJson($path.'catalog/merge', ['ids' => [$a, $b, $c]])->assertOk()->assertSee('UP000');
        $preview = app(\App\Portals\Uppay\ProductCatalog::class)->preview([$a, $b, $c]);
        $merge = ['ids' => [$a, $b, $c], 'main' => $a, 'image' => $c, 'title' => 'Merged',
            'tag_name' => '沙发', 'version' => $preview['version']];
        $this->postJson($path.'catalog/merge', ['version' => str_repeat('0', 64)] + $merge)->assertUnprocessable();
        $this->postJson($path.'catalog/merge', $merge)->assertOk();
        $this->postJson($path.'catalog/merge', $merge)->assertUnprocessable();
        $root = $store->products(['q' => ProductAnalysisStore::code($b)])->items()[0];
        self::assertEquals([$a, 3, 1, 2], [$root->group_id, $root->order_count, $root->dispute_count, $root->store_count]);
        self::assertSame(1, $store->products(['q' => 'CODE-13', 'minimum' => 3])->total());
        self::assertSame(0, $store->products(['view' => 'pending'])->total());
        self::assertSame(1, $store->metrics(['owner' => 30])->order_count);
        $url = $path.'detail?product='.$a.'&tab=';
        $this->getJson($url.'sources')->assertOk()->assertSee('CODE-13');
        $this->getJson($url.'history')->assertOk()->assertSee('Merged');
        $this->getJson($url.'orders')->assertOk()->assertSee('Fixture owner')->assertSee('Fixture administrator');
        $weeks = $store->detail(['product' => $a, 'tab' => 'trend', 'unit' => 'week'])['rows'];
        self::assertEquals(['2026-01-05', '2025-12-29'], $weeks->pluck('start')->all());
        self::assertEquals([1, 2], $weeks->pluck('order_count')->all());
        self::assertSame(3, $store->detail(['product' => $a, 'tab' => 'trend', 'unit' => 'day'])['rows']->total());
        $undo = ['product' => $a, 'event' => $root->last_merge_id, 'revision' => $root->revision];
        $this->postJson($path.'catalog/undo', $undo)->assertOk();
        $this->postJson($path.'catalog/undo', $undo)->assertUnprocessable();
        self::assertSame(3, $store->products([])->total());
        self::assertSame(2, $store->products(['view' => 'tags'])->total());
    }

    public function test_ai_workbook_export_and_reimport_revalidate_the_preview(): void
    {
        [$store, $a, $b, $c] = $this->catalogFixture();
        $path = '/uppay/product-analysis/catalog/';
        $this->postJson($path.'assign', ['ids' => [$b], 'tag_name' => 'Existing'])->assertOk();
        $temp = tempnam(sys_get_temp_dir(), 'uppay-test-');
        try {
            foreach (['pending' => 2, 'selected' => 1, 'all' => 3] as $scope => $count) {
                $export = $this->postJson($path.'export', ['scope' => $scope, 'ids' => [$a]])->assertOk();
                file_put_contents($temp, $export->streamedContent());
                $book = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($temp);
                self::assertSame($count + 1, $book->getSheet(0)->getHighestDataRow());
                self::assertSame('Existing', (string) $book->getSheet(1)->getCell('A2')->getValue());
            }
            $sheet = $book->getSheet(0);
            $sheet->fromArray([
                [ProductAnalysisStore::code($a), 'Test 11', 'Table'],
                [ProductAnalysisStore::code($b), 'Test 12', 'Replace'],
                [ProductAnalysisStore::code($c), 'Test 13', 'A'],
                [ProductAnalysisStore::code($c), 'Test 13', 'B'],
                ['UP999999', 'Missing', 'Table'],
            ], null, 'A2');
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($temp);
            $upload = fn () => ['file' => new \Illuminate\Http\UploadedFile($temp, 'ai.xlsx', null, null, true)];
            $preview = $this->postJson($path.'import', $upload())->assertOk()->assertJsonPath('ready', 1)
                ->assertJsonPath('rows.1.status', 'skip')->assertJsonPath('rows.2.status', 'duplicate')
                ->assertJsonPath('rows.4.status', 'unknown');
            $this->postJson($path.'import', $upload() + ['version' => $preview->json('version'), 'overwrite' => 1])->assertUnprocessable();
            $this->postJson($path.'import', $upload() + ['version' => $preview->json('version')])->assertOk();
            self::assertSame(1, $store->products(['view' => 'pending'])->total());
            $this->postJson($path.'import', $upload() + ['version' => $preview->json('version')])->assertUnprocessable();
            $this->assertDatabaseMissing('uppay_product_tags', ['name' => 'Replace']);
        } finally {
            unlink($temp);
        }
    }

    public function test_repeated_merges_can_be_undone_after_source_lines_are_recreated(): void
    {
        [$store, $a, $b, $c] = $this->catalogFixture();
        $catalog = app(\App\Portals\Uppay\ProductCatalog::class);
        $catalog->assign([$a => 'One', $b => 'Two'], 30);
        $merge = function ($main, $other, $title) use ($catalog) {
            $preview = $catalog->preview([$main, $other]);
            $catalog->merge([
                'ids' => [$main, $other], 'main' => $main, 'image' => $other, 'title' => $title,
                'tag_name' => 'Home', 'version' => $preview['version'],
            ], 30);
        };
        $merge($a, $b, 'First merge');
        $merge($c, $a, 'Combined');
        $alias = ProductAnalysisStore::code($b);
        $this->assertSame($c, $store->products(['q' => $alias, 'shop' => 2])->items()[0]->group_id);
        $line = DB::table('fashion_logistics_order_items')->where('product_id', 12)->first();
        DB::table('fashion_logistics_order_items')->where('id', $line->id)->delete();
        unset($line->id);
        DB::table('fashion_logistics_order_items')->insert((array) $line);
        $store->invalidate();
        $combined = $store->products([])->items()[0];
        $this->assertEquals([3, 1], [$combined->order_count, $combined->dispute_count]);
        $catalog->undo($c, $combined->last_merge_id, $combined->revision, 30);
        $this->assertSame(2, $store->products([])->total());
        $restored = $store->products(['q' => $alias])->items()[0];
        $this->assertEquals([$a, 'First merge', 2], [$restored->group_id, $restored->product_name, $restored->order_count]);
        $catalog->undo($a, $restored->last_merge_id, $restored->revision, 30);
        $this->assertSame('Two', $store->products(['q' => $alias])->items()[0]->tag_name);
        $this->assertDatabaseCount('uppay_products', 3);
    }

    public function test_catalog_writes_and_ai_workbooks_require_an_administrator(): void
    {
        [, $a, $b] = $this->catalogFixture();
        $entry = \Mockery::mock(PortalEntryController::class);
        $user = \Mockery::mock(AdminUser::class);
        $user->shouldReceive('isAdministrator')->andReturn(false);
        $entry->shouldReceive('portalContext')->andReturn(['portal' => new Portal(['code' => 'uppay']), 'user' => $user]);
        $this->app->instance(PortalEntryController::class, $entry);
        foreach (['tag', 'assign', 'merge', 'undo', 'export', 'import'] as $action) {
            $this->postJson('/uppay/product-analysis/catalog/'.$action, [
                'ids' => [$a, $b], 'tag_name' => 'Private', 'scope' => 'all',
            ])->assertForbidden();
        }
        $this->assertDatabaseCount('uppay_product_changes', 0);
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
            $table->string('external_item_id')->nullable();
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
        (require database_path('migrations/2026_12_16_230003_create_uppay_product_catalog.php'))->up();
    }
}
