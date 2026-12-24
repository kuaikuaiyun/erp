<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Portal;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Aikaipin\AikaipinPortalAuthorizationService;
use App\Portals\Aikaipin\Http\Controllers\ProductOrderStatisticsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class AikaipinSkuStatisticsTest extends TestCase
{
    private ProductOrderStatisticsController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sku_test', 'admin.database.connection'=>'sku_test',
            'database.connections.sku_test'=>['driver'=>'sqlite', 'database'=>':memory:'], 'app.timezone'=>'UTC']);
        DB::connection()->getPdo()->sqliteCreateFunction('SUBSTRING_INDEX', static fn ($s, $delimiter, $n) =>
            $s === null ? null : last(explode($delimiter, $s)), 3);
        DB::unprepared(<<<'SQL'
            CREATE TABLE aikaipin_products (id INTEGER PRIMARY KEY, product_code TEXT, name TEXT, images TEXT, sku TEXT,
                created_by INTEGER, created_by_name TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE ai_product_shopify_publications (id INTEGER PRIMARY KEY, aikaipin_product_id INTEGER, platform TEXT,
                assistant_domain_store_id INTEGER, status TEXT, published_at TEXT, published_by INTEGER, published_by_name TEXT,
                shopify_product_id TEXT, shopify_variant_id TEXT, external_product_id TEXT, sku TEXT);
            CREATE TABLE aikaipin_product_pages (id INTEGER PRIMARY KEY, aikaipin_product_id INTEGER, name TEXT, shopify_data TEXT,
                is_default INTEGER, created_at TEXT, updated_at TEXT);
            CREATE TABLE assistant_domain_stores (id INTEGER PRIMARY KEY, shop_name TEXT, domain TEXT, site_builder TEXT);
            CREATE TABLE assistant_shopify_store_orders (id INTEGER PRIMARY KEY, assistant_domain_store_id INTEGER,
                shopify_order_id TEXT, is_test INTEGER, shopify_cancelled_at TEXT);
            CREATE TABLE logistics_orders (id INTEGER PRIMARY KEY, assistant_domain_store_id INTEGER, paid_at TEXT,
                payment_status TEXT, shopify_order_number TEXT, shopify_order_id TEXT, store_name TEXT, source_shop_domain TEXT);
            CREATE TABLE logistics_order_items (id INTEGER PRIMARY KEY, logistics_order_id INTEGER, shopify_product_id TEXT,
                shopify_variant_id TEXT, shopify_sku TEXT COLLATE NOCASE, tongtu_sku TEXT, tongtu_product_code TEXT,
                quantity INTEGER, line_revenue_usd REAL, product_title TEXT, variant_title TEXT);
            INSERT INTO assistant_domain_stores VALUES (1,'Store','shop.example','shopify');
            INSERT INTO aikaipin_products (id,product_code,sku,created_by,created_at) VALUES
                (335,'kky-335',' AI-A,AI-A，AI-B;AI-DUPLICATE',42,'2026-12-18'), (336,'kky-336','AI-DUPLICATE',99,'2026-12-18'),
                (337,'kky-337','AI-ORIGINAL',42,'2026-12-18');
            INSERT INTO aikaipin_product_pages VALUES (1,335,'AI Product 335','{"title":"AI Product 335"}',1,'2026-12-18','2026-12-18');
            INSERT INTO ai_product_shopify_publications VALUES (1,337,'shopify',1,'success','2026-12-19',42,'User','pkg',NULL,'pkg','AI-ORIGINAL');
            INSERT INTO logistics_orders (id,assistant_domain_store_id,paid_at,payment_status,shopify_order_id) VALUES
                (1,1,'2026-12-21 09:00:00','paid','o1'), (2,1,'2026-12-21 10:00:00','paid','o2'),
                (3,1,'2026-12-21 10:00:00','pending','o3'), (4,1,'2026-12-21 10:00:00','paid','o4'),
                (5,1,'2026-12-22 00:00:00','paid','o5'), (6,1,'2026-12-21 10:00:00','paid','o6');
            INSERT INTO assistant_shopify_store_orders VALUES (1,1,'o2',1,NULL),(2,1,'o4',0,'2026-12-21');
            INSERT INTO logistics_order_items (id,logistics_order_id,shopify_product_id,shopify_sku,quantity,line_revenue_usd) VALUES
                (1,1,'p1','AI-A',2,20),(2,1,'p2','AI-B',1,15),(3,1,'pkg','AI-A',1,7),(4,1,'p3','AI-DUPLICATE',1,500),
                (5,2,'p1','AI-A',1,500),(6,3,'p1','AI-A',1,500),(7,4,'p1','AI-A',1,500),(8,5,'p1','AI-A',1,500),
                (9,6,'different','AI-ORIGINAL',1,500);
        SQL);
        $user = new class extends AdminUser {
            public function isAdministrator(): bool { return true; }
        };
        $user->forceFill(['id'=>42]);
        $portal = (new Portal())->forceFill(['code'=>'aikaipin'])->setRelation('menus', collect());
        $entry = $this->createMock(PortalEntryController::class);
        $entry->method('portalContext')->willReturn(compact('user', 'portal'));
        $this->app->instance(PortalEntryController::class, $entry);
        $this->controller = app(ProductOrderStatisticsController::class);
    }

    public function test_regular_creator_cannot_read_another_creators_fallback_and_store_filter_is_respected(): void
    {
        $authorization = $this->createMock(AikaipinPortalAuthorizationService::class);
        $authorization->method('canViewAllOrderStatistics')->willReturn(false);
        $this->app->instance(AikaipinPortalAuthorizationService::class, $authorization);
        $controller = app(ProductOrderStatisticsController::class);
        $range = ['date_from'=>'2026-12-18', 'date_to'=>'2026-12-21', 'keyword'=>'335'];
        $own = Request::create('/', 'GET', $range + ['store_id'=>1]);
        $this->assertSame(1, $controller->index($own)['products']->total());
        $this->assertSame(0, $controller->index(Request::create('/', 'GET', $range + ['store_id'=>2]))['products']->total());
        DB::table('aikaipin_products')->where('id', 335)->update(['created_by'=>99]);
        $this->assertSame(0, $controller->index($own)['products']->total());
        $this->expectException(NotFoundHttpException::class);
        $controller->productDetails($own, 335);
    }

    public function test_product_with_publications_also_counts_unclaimed_sku_lines_across_stores(): void
    {
        DB::table('assistant_domain_stores')->insert(['id'=>2, 'shop_name'=>'Other', 'site_builder'=>'shopify']);
        DB::table('logistics_orders')->where('id', 6)->update(['assistant_domain_store_id'=>2]);
        DB::table('logistics_order_items')->insert([
            'id'=>10, 'logistics_order_id'=>1, 'shopify_sku'=>'AI-ORIGINAL',
            'shopify_product_id'=>'other', 'quantity'=>2, 'line_revenue_usd'=>6,
        ]);
        $filters = ['keyword'=>'337', 'date_from'=>'2026-12-19', 'date_to'=>'2026-12-21'];
        $request = Request::create('/', 'GET', $filters);
        $view = $this->controller->index($request);
        $this->assertSame(2, $view['products']->first()->order_statistics['order_count']);
        $this->assertSame(513.0, $view['summary']['all_revenue']);
        $details = $this->controller->productDetails($request, 337)->getData(true);
        $this->assertSame(2, $details['summary']['order_count']);
        $this->assertSame(2, $details['summary']['store_count']);
        $this->assertEquals(513, $details['summary']['revenue']);
        $this->assertEquals(7, $details['publications'][0]['revenue']);
        $this->assertSame(1, $details['publications'][0]['order_count']);
        $other = $this->controller->index(Request::create('/', 'GET', $filters + ['store_id'=>2]));
        $this->assertSame(1, $other['summary']['new_order_count']);
        $this->assertSame(0, $other['summary']['new_publication_count']);
        $published = $this->controller->index(Request::create('/', 'GET', $filters + ['published_by'=>42]));
        $this->assertSame(7.0, $published['summary']['all_revenue']);
    }

    public function test_mixed_order_is_counted_once_and_publication_has_priority_even_when_filtered(): void
    {
        $range = ['date_from'=>'2026-12-18','date_to'=>'2026-12-21'];
        $view = $this->controller->index(Request::create('/', 'GET', $range));
        // o6 的商品 ID 不匹配上架记录，但 original 是 337 独有的 SKU。
        $this->assertSame(2, $view['summary']['all_order_count']);
        $this->assertSame(542.0, $view['summary']['new_revenue']);
        $this->assertSame(1, $view['summary']['new_publication_count']);
        $this->assertSame(2, $view['summary']['converted_new_product_count']);
        $request = Request::create('/', 'GET', $range + ['keyword'=>'335','platform'=>'shopify','created_by'=>42]);
        $view = $this->controller->index($request);
        $this->assertSame(35.0, $view['summary']['all_revenue']);
        $this->assertSame(1, $view['products']->first()->order_statistics['order_count']);
        $details = $this->controller->productDetails($request, 335)->getData(true);
        $this->assertSame([], $details['publications']);
        $this->assertCount(1, $details['orders']);
        $this->assertEquals(3, $details['summary']['item_quantity']);
        $this->assertEquals(35, $details['summary']['revenue']);
        $this->assertSame(1, $details['summary']['store_count']);
        $this->expectException(NotFoundHttpException::class);
        $this->controller->productDetails(Request::create('/', 'GET', $range + ['published_by'=>42]), 335);
    }

    public function test_only_ai_prefixed_skus_are_fallback_matched_and_conflicts_are_marked(): void
    {
        DB::table('aikaipin_products')->insert([
            'id'=>338, 'product_code'=>'kky-338', 'sku'=>'LEGACY-338', 'created_by'=>42, 'created_at'=>'2026-12-18',
        ]);
        DB::table('logistics_order_items')->insert([
            'id'=>11, 'logistics_order_id'=>1, 'shopify_sku'=>'LEGACY-338',
            'shopify_product_id'=>'legacy', 'quantity'=>1, 'line_revenue_usd'=>999,
        ]);
        $range = ['date_from'=>'2026-12-18', 'date_to'=>'2026-12-21'];

        $legacy = $this->controller->index(Request::create('/', 'GET', $range + ['keyword'=>'338']));
        $this->assertSame(0, $legacy['summary']['all_order_count']);

        $conflict = $this->controller->index(Request::create('/', 'GET', $range + ['keyword'=>'335']));
        $row = $conflict['products']->first();
        $this->assertTrue($row->sku_conflict);
        $this->assertSame(35.0, $row->order_statistics['revenue']);
    }

    public function test_fallback_matches_ai_sku_in_tongtu_fields(): void
    {
        DB::table('logistics_orders')->insert([
            'id'=>7, 'assistant_domain_store_id'=>1, 'paid_at'=>'2026-12-21 11:00:00', 'payment_status'=>'paid', 'shopify_order_id'=>'o7',
        ]);
        DB::table('logistics_order_items')->insert([
            'id'=>12, 'logistics_order_id'=>7, 'shopify_sku'=>'SHOPIFY-OTHER', 'tongtu_sku'=>'AI-A',
            'shopify_product_id'=>'other', 'quantity'=>1, 'line_revenue_usd'=>9,
        ]);
        $service = app(\App\Portals\Aikaipin\AiProductOrderStatisticsService::class);
        $items = $service->skuItems(
            $service->uniqueSkuOwners(),
            ['store_id'=>0, 'platform'=>''],
            new \Carbon\CarbonImmutable('2026-12-21 00:00:00', 'UTC'),
            new \Carbon\CarbonImmutable('2026-12-22 00:00:00', 'UTC'),
        );

        $this->assertSame(335, (int) $items->firstWhere('item_id', 12)->product_id);
    }

    public function test_fallback_matches_unique_reference_page_title_when_sku_is_different(): void
    {
        DB::table('aikaipin_products')->insert([
            'id'=>339, 'product_code'=>'kky-339', 'sku'=>'LEGACY-339', 'created_by'=>42, 'created_at'=>'2026-12-18',
        ]);
        DB::table('aikaipin_product_pages')->insert([
            'id'=>2, 'aikaipin_product_id'=>339, 'name'=>'Reference Product',
            'shopify_data'=>json_encode(['title'=>'Reference Product']), 'is_default'=>1,
            'created_at'=>'2026-12-18', 'updated_at'=>'2026-12-18',
        ]);
        DB::table('logistics_orders')->insert([
            'id'=>8, 'assistant_domain_store_id'=>1, 'paid_at'=>'2026-12-21 12:00:00', 'payment_status'=>'paid', 'shopify_order_id'=>'o8',
        ]);
        DB::table('logistics_order_items')->insert([
            'id'=>13, 'logistics_order_id'=>8, 'shopify_sku'=>'SHOPIFY-OTHER', 'product_title'=>'Reference Product',
            'shopify_product_id'=>'other', 'quantity'=>1, 'line_revenue_usd'=>11,
        ]);
        $service = app(\App\Portals\Aikaipin\AiProductOrderStatisticsService::class);
        $items = $service->skuItems(
            $service->uniqueSkuOwners(),
            ['store_id'=>0, 'platform'=>''],
            new \Carbon\CarbonImmutable('2026-12-21 00:00:00', 'UTC'),
            new \Carbon\CarbonImmutable('2026-12-22 00:00:00', 'UTC'),
            $service->skuOwnership()['reference_owners'],
        );

        $this->assertSame(339, (int) $items->firstWhere('item_id', 13)->product_id);
        $this->assertSame('reference', $items->firstWhere('item_id', 13)->match_type);
    }
}
