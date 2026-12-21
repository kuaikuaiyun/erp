<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceDingTalkSession;
use App\Models\AdminUser;
use App\Models\AliExpressSelectionProduct;
use App\Models\AliExpressSelectionSku;
use App\Models\Department;
use App\Models\OperationAliExpressPublication;
use App\Models\Portal;
use App\Portals\AliExpress\DropshipApiClient;
use App\Portals\Logistics\ShopifyOrderSyncService;
use App\Portals\Operation\AliExpressProductImageProxy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OperationAliExpressProductLibraryTest extends TestCase
{
    private const URL = 'http://yunying.erp.test/operation/overseas-catalog';
    private const MIGRATION = 'migrations/2026_12_15_000002_install_operation_aliexpress_product_library.php';
    private const MENU = 'operation_aliexpress_product_library';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('b', 32)),
            'database.default' => 'sqlite',
            'cache.default' => 'array',
            'database.connections.sqlite.database' => ':memory:',
            'admin.database.connection' => null,
            'portals.main_domain' => 'erp.test',
            'portals.root_domain' => 'erp.test',
            'portals.scheme' => 'http',
        ]);
        DB::purge('sqlite');
        Http::preventStrayRequests();
        $this->withoutMiddleware(EnforceDingTalkSession::class);

        require_once database_path('migrations/2016_01_04_173148_create_admin_tables.php');
        (new \CreateAdminTables())->up();
        DB::table('admin_roles')->insert(['name' => 'Administrator', 'slug' => 'administrator']);
        Schema::table('admin_users', fn (Blueprint $table) => $table->integer('status')->default(1));
        foreach ([
            '2026_09_28_000004_create_system_settings_tables.php',
            '2026_09_28_000008_install_department_organization_management.php',
            '2026_09_29_000010_install_portal_platform.php',
            '2026_10_14_000003_add_short_name_to_admin_roles.php',
            '2026_10_29_000003_add_portal_menu_page_permissions.php',
            '2026_11_26_000003_install_aliexpress_dropshipping.php',
            '2026_12_11_000100_add_aliexpress_procurement_configuration.php',
            '2026_12_11_000101_add_aliexpress_supplier_sku_attr.php',
            '2026_12_11_000102_add_aliexpress_selection_sku_details.php',
            '2026_12_15_000003_add_cost_estimates_to_aliexpress_selection_skus.php',
            '2026_12_18_000002_add_shipping_pending_to_aliexpress_selection_skus.php',
            '2026_12_15_000004_create_operation_aliexpress_publications.php',
            '2026_12_15_000005_add_reference_tax_rate_to_aliexpress_procurement_apps.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }

        $operations = Portal::create(['code' => 'yunying', 'name' => '运营系统', 'status' => Portal::STATUS_ENABLED]);
        $procurement = Portal::create(['code' => 'caigou', 'name' => '采购系统', 'status' => Portal::STATUS_ENABLED]);
        $operations->menus()->create([
            'code' => 'operation_ai_opening', 'title' => 'AI开品', 'title_key' => '',
            'path' => '#', 'sort' => 12, 'parent_id' => 0, 'is_enabled' => true,
        ]);
        (require database_path(self::MIGRATION))->up();
        (require database_path('migrations/2026_12_16_000002_rename_operation_overseas_catalog.php'))->up();

        $user = new AdminUser();
        $user->forceFill(['username' => 'operator', 'name' => 'Operator', 'password' => 'unused', 'status' => 1])->save();
        $team = Department::create(['name' => 'Operations', 'slug' => 'operations']);
        $user->departments()->attach($team->id, ['position' => 'member', 'is_primary' => true]);
        foreach ([$operations, $procurement] as $portal) {
            $portal->departmentGrants()->create(['department_id' => $team->id, 'includes_descendants' => false]);
        }
        DB::table('admin_role_permissions')->insert([
            'role_id' => $team->id,
            'permission_id' => DB::table('admin_permissions')->where('slug', 'portal.yunying.aliexpress_product_library')->value('id'),
        ]);
        $this->actingAs($user, config('admin.auth.guard'));
    }

    public function test_enabled_skus_only_and_dialogs_exclude_procurement_fields(): void
    {
        $this->product(1001, '保温水杯', ['Black', 'White', 'Blue', 'Green', 'Hidden']);
        $this->product(1002, '停用产品', ['Hidden']);
        $list = $this->get(self::URL)->assertOk()->assertSee('海外货盘')
            ->assertSee('保温水杯')->assertSee('SMT-1001-Black')->assertSee('4 个规格')->assertSee('展开全部规格')
            ->assertDontSee('参考页')->assertSee('/operation/overseas-catalog', false)
            ->assertSee('/operation/overseas-catalog/media/', false)->assertSeeInOrder(['ae-group-grid" hidden', 'SMT-1001-Green'], false)
            ->assertDontSee('停用产品')->assertViewHas('products', fn ($p) => $p->total() === 1 && $p->perPage() === 50);
        $detail = $this->get(self::URL.'/1/detail')->assertOk()->assertSee('SMT-1001-Green')
            ->assertSee('创建时间')->assertDontSee('data-copy-material', false);
        $publish = $this->get(self::URL.'/1/publish')->assertOk()->assertSee('SMT-1001-Green')
            ->assertSee('复制选中 SKU')->assertSee('复制上架资料')->assertSee('data-all-variants', false);
        foreach ([$list, $detail, $publish] as $response) {
            $response->assertDontSee('Hidden')->assertDontSee('internal-note')
                ->assertDontSee('速卖通')->assertDontSee('原链接')->assertDontSee('aliexpress.com')->assertDontSee('alicdn.com')
                ->assertDontSee('supplier-secret')->assertDontSee('718.91');
        }
        $this->get(self::URL.'?keyword=Hidden')->assertViewHas('products', fn ($p) => $p->total() === 0);
        $this->get(self::URL.'/2/detail')->assertNotFound();
        AliExpressSelectionSku::query()->where('product_id', 1)->update(['is_enabled' => false]);
        $this->get(self::URL.'/1/publish')->assertNotFound();
        $this->post(self::URL.'/1/publish')->assertStatus(405);
    }

    public function test_compact_list_ignores_old_quote_filters_and_ranges_use_only_complete_enabled_rows_per_currency(): void
    {
        $full = $this->product(1001, 'Case full', ['One', 'Two', 'Three', 'Hidden']);
        $partial = $this->product(1002, 'Case partial', ['One', 'Two']);
        $this->product(1003, 'Other');
        $cost = ['supplier_original_price' => '9', 'estimated_shipping_fee' => '0', 'estimated_tax_fee' => '0'];
        $full->skus()->where('is_enabled', true)->update($cost);
        $full->skus()->where('attribute', 'Two')->update(['supplier_original_price' => '15']);
        $full->skus()->where('attribute', 'Three')->update(['supplier_currency' => 'EUR']);
        $partial->skus()->where('attribute', 'One')->update($cost);
        $this->get(self::URL.'?quote=full')->assertOk()->assertSee('USD 9.00 – 15.00')->assertSee('EUR 9.00')
            ->assertSee('免费')->assertSee('Case partial')->assertSee('Other')
            ->assertSee('data-layout="compact"', false)->assertSee('aria-expanded="false"', false)
            ->assertDontSee('ae-library-bar')->assertDontSee('data-display')->assertDontSee('name="quote"', false)
            ->assertSee('已核价')->assertSee('部分核价')->assertSee('未核价');
        $this->get(self::URL.'?keyword=Case&quote=partial')->assertOk()->assertSee('Case partial')
            ->assertSee('Case full')->assertDontSee('Other');
        $full->skus()->where('attribute', 'One')->update(['shipping_pending' => true]);
        $this->get(self::URL.'?keyword=Case%20full')->assertOk()->assertSee('0.00（待核实）')
            ->assertSee('免费')->assertSee('部分核价');
    }

    public function test_search_pagination_and_shanghai_date_filters_include_sku_only_updates(): void
    {
        $first = $this->product(1001, '保温水杯', ['Blue', 'Hidden']);
        foreach (range(1002, 1022) as $number) {
            $this->product($number, '杯子'.$number);
        }
        $first->skus()->where('is_enabled', false)->update(['updated_at' => '2026-12-14 16:00:00']);
        $this->get(self::URL.'?per_page=20&keyword=杯')->assertOk()
            ->assertSeeInOrder(['保温水杯', '2026-12-15 00:00:00', '杯子1022'])
            ->assertViewHas('products', fn ($p) => $p->count() === 20 && $p->total() === 22
                && str_contains($p->nextPageUrl(), 'per_page=20') && str_contains(urldecode($p->nextPageUrl()), 'keyword=杯'));
        $this->get(self::URL.'?per_page=20&page=2')->assertOk()->assertViewHas('products', fn ($p) => $p->count() === 2);
        $this->get(self::URL.'?from=2026-12-15&to=2026-12-15')->assertSee('保温水杯')->assertDontSee('杯子1022');
        $this->get(self::URL.'?to=2026-12-14')->assertDontSee('保温水杯')->assertSee('杯子1022');
        $this->get(self::URL.'?keyword=Blue')->assertSee('保温水杯')->assertDontSee('杯子1022');
        $this->get(self::URL.'?keyword=B_ue')->assertViewHas('products', fn ($p) => $p->total() === 0);
        $this->get(self::URL.'?keyword=1001')->assertViewHas('products', fn ($p) => $p->total() === 1);
        $this->get(self::URL.'?from=2026-12-15&to=2026-12-01')->assertRedirect(self::URL)->assertSessionHas('library_error');
    }

    public function test_images_fall_back_and_invalid_supplier_links_are_not_rendered(): void
    {
        $product = $this->product(1001, '保温水杯');
        $product->update(['supplier_url' => 'https://example.org/item/1001.html']);
        $product->skus()->update(['supplier_product_image_url' => null]);
        $list = $this->get(self::URL)->assertSee('/operation/overseas-catalog/media/')->assertDontSee('alicdn.com')->assertDontSee('example.org');
        $imageUrl = 'http://yunying.erp.test'.$list->viewData('products')->first()['image'];
        $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aW4sAAAAASUVORK5CYII=');
        Http::preventStrayRequests();
        Http::fake([
            'https://ae01.alicdn.com/Black.jpg' => Http::sequence()
                ->push($pixel, 200, ['Content-Type' => 'image/png'])
                ->push($pixel, 200, ['Content-Type' => 'image/png'])
                ->push('', 302, ['Location' => 'https://example.org/image.jpg'])
                ->push('<svg xmlns="http://www.w3.org/2000/svg"/>', 200, ['Content-Type' => 'image/svg+xml']),
        ]);
        for ($times = 0; $times < 2; $times++) {
            $response = $this->get($imageUrl)->assertOk()->assertHeader('Content-Type', 'image/png')->assertContent($pixel);
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
        $this->get($imageUrl)->assertStatus(502)->assertHeaderMissing('Location');
        $this->get($imageUrl)->assertStatus(502);
        $this->get(self::URL.'/media/invalid-token')->assertNotFound();
        Http::assertSentCount(4);
        $product->skus()->update(['supplier_image_url' => 'https://example.org/image.jpg']);
        $this->get(self::URL.'/1/detail')->assertSee('暂无图片')->assertDontSee('example.org');
    }

    public function test_catalog_restricts_menu_and_all_actions_even_for_another_administrator(): void
    {
        $portal = Portal::where('code', 'yunying')->firstOrFail();
        $menu = $portal->menus->firstWhere('code', self::MENU);
        $this->assertSame('海外货盘', $menu->title);
        $this->assertSame('/operation/overseas-catalog', $menu->path);
        $this->assertDatabaseHas('admin_permissions', ['name' => '[运营系统] 海外货盘']);
        $auth = app(\App\Portal\Services\PortalMenuAuthorizationService::class);
        $imageUrl = 'http://yunying.erp.test'.AliExpressProductImageProxy::url('https://ae01.alicdn.com/Black.jpg');
        $other = new AdminUser();
        $other->forceFill(['username' => 'other', 'name' => 'Other', 'password' => 'unused', 'status' => 1])->save();
        $other->departments()->attach(Department::where('slug', 'operations')->firstOrFail()->id, ['position' => 'member', 'is_primary' => true]);
        foreach ([false, true] as $admin) {
            if ($admin) {
                $other->roles()->attach(DB::table('admin_roles')->where('slug', 'administrator')->value('id'));
            }
            $actor = $other->fresh();
            $this->actingAs($actor, config('admin.auth.guard'));
            $this->assertSame($admin, $actor->isAdministrator());
            $this->assertFalse($auth->canAccess($actor, $menu, $portal));
            $this->assertFalse($auth->visibleMenus($portal, $actor)->contains('code', self::MENU));
            foreach (['', '/1/detail', '/1/publish'] as $suffix) {
                $this->get(self::URL.$suffix)->assertForbidden();
            }
            $this->get($imageUrl)->assertForbidden();
            foreach (['preview', 'review', 'shopify'] as $action) {
                $this->postJson(self::URL.'/1/'.$action)->assertForbidden();
            }
        }
    }

    public function test_catalog_removes_source_from_product_data_and_copy_material(): void
    {
        $this->prepareShopify(description: '<p>Check <strong>the filter</strong> for Ali<strong>Express</strong>, 速<em>卖</em>通.</p>'
            .'<p>See https://www.<em>aliexpress</em>.com/item/1001.html before use.</p>'
            .'<p>Source: ae01.<strong>alicdn</strong>.com</p>');
        $name = '全球速卖通 Case AliExpress https://www.aliexpress.com/item/1001.html';
        AliExpressSelectionProduct::whereKey(1)->update(['name' => $name]);
        foreach (['', '/1/detail', '/1/publish'] as $suffix) {
            $this->get(self::URL.$suffix)->assertOk()->assertSee('海外货盘 Case')
                ->assertDontSee('AliExpress')->assertDontSee('速卖通')->assertDontSee('aliexpress.com');
        }
        $this->get(self::URL)->assertSee('/css/operation-overseas-catalog.css')->assertSee('/js/operation-overseas-catalog.js')
            ->assertDontSee('aliexpress', false);
        $this->postJson(self::URL.'/1/preview')->assertOk()->assertSee('海外货盘 Test case')
            ->assertSee('<p>Check <strong>the filter</strong> for 海外货盘, 海外货盘.</p>', false)
            ->assertSee('<p>See  before use.</p>', false)
            ->assertDontSee('速卖通')->assertDontSee('AliExpress')->assertDontSee('aliexpress.com')
            ->assertDontSee('ae01.')->assertDontSee('alicdn');
        $this->assertSame($name, AliExpressSelectionProduct::findOrFail(1)->name);
    }

    public function test_menu_and_portal_permissions_apply_to_both_list_and_dialogs(): void
    {
        $this->product(1001, '保温水杯');
        $this->get(str_replace('yunying.', 'caigou.', self::URL))->assertNotFound();
        DB::table('portal_menus')->where('code', self::MENU)->update(['is_enabled' => false]);
        $this->get(self::URL.'/1/detail')->assertForbidden();
        DB::table('portal_menus')->where('code', self::MENU)->update(['is_enabled' => true]);
        DB::table('admin_role_permissions')->delete();
        foreach (['', '/1/detail', '/1/publish'] as $suffix) {
            $this->get(self::URL.$suffix)->assertForbidden();
        }
    }

    public function test_menu_installation_is_repeatable_and_rollback_keeps_procurement_data(): void
    {
        $this->product(1001, '保温水杯');
        $migration = require database_path(self::MIGRATION);
        $migration->up();
        $this->assertSame(1, DB::table('portal_menus')->where('code', self::MENU)->count());
        $this->assertDatabaseHas('portal_menus', ['code' => self::MENU, 'sort' => 12, 'parent_id' => 0]);
        $migration->down();
        $this->assertDatabaseMissing('portal_menus', ['code' => self::MENU]);
        $this->assertDatabaseMissing('admin_permissions', ['slug' => 'portal.yunying.aliexpress_product_library']);
        $this->assertDatabaseHas('aliexpress_selection_products', ['supplier_product_id' => '1001']);
        $this->get(self::URL)->assertForbidden();
    }

    private function prepareShopify(bool $wrongProduct = false, ?string $description = null): void
    {
        Schema::create('assistant_domain_stores', function (Blueprint $table) {
            $table->id();
            $table->string('shop_name');
            $table->string('domain');
            $table->string('site_builder');
            $table->string('shop_status');
            $table->integer('owner_user_id')->nullable();
            $table->string('user_name')->nullable();
        });
        foreach (range(1, 10) as $id) {
            DB::table('assistant_domain_stores')->insert([
                'shop_name' => 'Shop '.$id, 'domain' => "store$id.example", 'site_builder' => $id === 9 ? 'Other' : ' Shopify ',
                'shop_status' => $id === 10 ? 'stopped' : 'in_use', 'owner_user_id' => $id === 8 ? 2 : 1,
            ]);
        }
        $product = $this->product(1001, '采购标题', ['Black', 'White', 'Blue', 'Green', 'Hidden']);
        $rows = [];
        foreach (range(1, 6) as $id) {
            $product->skus()->where('id', $id)->update(['supplier_sku' => (string) (9900 + $id), 'supplier_sku_attr' => "14:$id"]);
            $rows[] = [
                'sku_id' => (string) (9900 + $id), 'sku_attr' => $id === 3 ? '14:99' : "14:$id",
                'sku_price' => '718.91', 'sku_available_stock' => $id === 4 ? 0 : 12,
                'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [
                    ['sku_property_name' => 'Color', 'sku_property_value' => "Color$id", 'sku_image' => "https://ae01.alicdn.com/$id.jpg"],
                    ['sku_property_name' => 'Model', 'sku_property_value' => "M$id"],
                ]],
            ];
        }
        $sku = 'SMT-Edited-MiXeD-001';
        $product->skus()->where('id', 1)->update(['sku' => $sku, 'sku_key' => AliExpressSelectionSku::keyFor($sku)]);
        $this->mock(DropshipApiClient::class)->shouldReceive('call')->once()
            ->with('aliexpress.ds.product.get', [
                'product_id' => '1001', 'ship_to_country' => 'US', 'target_currency' => 'USD', 'target_language' => 'EN',
            ])->andReturn(['aliexpress_ds_product_get_response' => ['result' => [
                'ae_item_base_info_dto' => [
                    'product_id' => $wrongProduct ? '888' : '1001', 'subject' => 'Ali Express Test case',
                    'detail' => $description ?? '<p onclick="bad()">Hello 速<strong>卖</strong>通</p><p>https://www.<strong>aliexpress</strong>.com/item/1001.html</p><script>token123</script><img src="https://ae01.alicdn.com/body.jpg">',
                ],
                'ae_multimedia_info_dto' => ['image_urls' => 'https://ae01.alicdn.com/main.jpg;https://invalid.test/evil;https://ae01.alicdn.com/front.jpg'],
                'ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => $rows],
            ]]]);
    }

    public function test_unit_cost_per_sku_uses_saved_original_and_rounds_after_addition(): void
    {
        $this->prepareShopify();
        foreach ([
            1 => ['33.10', '1.99', '1.25', 'USD'],
            2 => ['2.0025', '0', '0.0025', 'EUR'],
            3 => ['5', null, '0', null],
            4 => ['10', '0', '0', null],
        ] as $id => [$price, $shipping, $tax, $currency]) {
            AliExpressSelectionSku::whereKey($id)->update([
                'supplier_original_price' => $price, 'estimated_shipping_fee' => $shipping,
                'estimated_tax_fee' => $tax, 'supplier_currency' => $currency,
            ]);
        }
        AliExpressSelectionSku::whereKey(1)->update(['supplier_price' => '15.87']);
        AliExpressSelectionSku::whereKey(4)->update(['supplier_price' => null]);
        $this->get(self::URL)->assertOk()->assertSee('综合成本')->assertSee('36.34')->assertSee('2.01')
            ->assertSee('未核价')->assertDontSee('718.91');
        $this->get(self::URL.'/1/detail')->assertOk()->assertSee('36.34')->assertSee('10.00');
        $preview = $this->postJson(self::URL.'/1/preview')->assertOk()->assertSee('预填售价')
            ->assertSee('value="151.41"', false)->assertDontSee('value="8.38"', false)
            ->assertSee('成本占比')->assertSee('订阅折扣')->assertSee('恢复公式价');
        $costs = $preview->viewData('costs');
        $preview->assertSee('单件最低有效物流报价（目的地：美国）')->assertDontSee('中国')
            ->assertDontSee('data-foreign')->assertDontSee('<small>请手动定价</small>', false)
            ->assertSee('参考税率 7%')->assertSee('data-calc-picker', false)
            ->assertSeeInOrder(['成本计算明细', '金额（USD）', '采购原价', '33.10', '36.34', '订阅售价', '121.13', '产品原价', '151.41', '预填售价'])
            ->assertDontSee('商品优惠价')->assertDontSee('15.87')
            ->assertSee('免运费')->assertSee('金额（EUR）')->assertSee('查看详细计算规则')
            ->assertSee('(33.10 + 1.99) × 7% =')->assertSee('2.4563 ≈')->assertSee('（总成本价）')
            ->assertSee('按当前税率验算的结果与保存值不同')->assertSee('缺少计税价格或运费');
        $this->assertTrue($costs[1]['check']['different']);
        $this->assertSame('2.46', $costs[1]['check']['rounded']);
        $this->assertNull($costs[3]['check']);
        $this->assertSame('0.70', $costs[4]['check']['rounded']);
        $this->assertTrue($costs[4]['check']['different']);
        $this->assertSame('121.13', $costs[1]['subscription']);
        $this->assertSame('151.41', $costs[1]['prefill']);
        $this->assertSame('2.01', $costs[2]['total']);
        $this->assertSame('6.70', $costs[2]['subscription']);
        $this->assertSame('8.38', $costs[2]['prefill']);
        $this->assertNull($costs[3]['prefill']);
        $this->assertSame('41.66', $costs[4]['prefill']);
        $this->assertSame('USD', $costs[4]['currency']);
    }

    public function test_shopify_receives_the_prefilled_original_price_not_subscription_price(): void
    {
        $this->prepareShopify();
        AliExpressSelectionSku::whereKey(1)->update([
            'supplier_original_price' => '33.10', 'estimated_shipping_fee' => '1.99', 'estimated_tax_fee' => '1.25',
        ]);
        AliExpressSelectionSku::whereKey(2)->update([
            'supplier_original_price' => '30000000', 'estimated_shipping_fee' => '0', 'estimated_tax_fee' => '0',
        ]);
        $page = $this->postJson(self::URL.'/1/preview')->assertOk();
        $this->assertNull($page->viewData('costs')[2]['prefill']);
        $preview = $page->viewData('preview');
        $this->simulateShopify();
        $ticket = $this->postJson(self::URL.'/1/review', [
            'token' => $preview['token'], 'title' => 'Shop title',
            'stores' => [1], 'currency' => 'USD', 'status' => 'DRAFT', 'gallery' => [1, 0],
            'variants' => [['id' => 1, 'price' => $page->viewData('costs')[1]['prefill'], 'quantity' => 1]],
        ])->assertOk()->json('ticket');
        $this->submit(['store' => 1, 'ticket' => $ticket]);
        $this->assertSame('151.41', $this->created[1]['variants'][0]['price']);
    }

    private function previewInput(bool $conflictingNames = false): array
    {
        $this->prepareShopify();
        if ($conflictingNames) {
            DB::table('assistant_domain_stores')->where('id', 1)->update(['user_name' => 'Previous owner']);
            DB::table('assistant_domain_stores')->where('id', 8)->update(['user_name' => 'Operator']);
            DB::table('assistant_domain_stores')->where('id', 7)->update(['owner_user_id' => null, 'user_name' => 'operator']);
        }
        $page = $this->postJson(self::URL.'/1/preview')->assertOk()
            ->assertSee('SMT-Edited-MiXeD-001')->assertSee('Color2')->assertSee('属性不匹配')->assertSee('库存不足')
            ->assertDontSee('718.91')->assertDontSee('9901')->assertDontSee('Color5')->assertDontSee('Color6')
            ->assertDontSee('invalid.test')->assertDontSee('token123')->assertDontSee('onclick')
            ->assertSee('/operation/overseas-catalog/media/')->assertDontSee('alicdn.com')->assertDontSee('data-description', false)
            ->assertSee('store1.example')->assertDontSee('store8.example')->assertDontSee('store9.example')->assertDontSee('store10.example');
        if ($conflictingNames) {
            $page->assertDontSee('store7.example');
        }
        $preview = $page->viewData('preview');

        return [
            'token' => $preview['token'], 'title' => 'Shop title',
            'description' => $preview['description'].'<img src="https://ae01.alicdn.com/foreign.jpg"><a href="https://bad.test">ad</a>',
            'stores' => [1, 2], 'currency' => 'USD', 'status' => 'DRAFT', 'gallery' => [1, 0],
            'variants' => [['id' => 1, 'price' => '18.50', 'quantity' => 8], ['id' => 2, 'price' => '19', 'quantity' => 1]],
        ];
    }

    public function test_mismatched_product_is_not_imported(): void
    {
        $this->prepareShopify(true);
        $this->postJson(self::URL.'/1/preview')->assertOk()->assertSee('无法取得匹配')->assertDontSee('data-form', false);
        $this->assertDatabaseCount('operation_aliexpress_publications', 0);
    }

    public function test_store_choices_and_review_require_owner_id_even_when_names_match(): void
    {
        $input = $this->previewInput(conflictingNames: true);
        foreach ([7, 8] as $id) {
            $this->postJson(self::URL.'/1/review', ['stores' => [1, $id]] + $input)->assertForbidden();
        }
    }

    public function test_administrator_keeps_all_in_use_shopify_stores(): void
    {
        $this->prepareShopify();
        $admin = AdminUser::findOrFail(1);
        $admin->roles()->attach(DB::table('admin_roles')->where('slug', 'administrator')->value('id'));
        $this->actingAs($admin->fresh(), config('admin.auth.guard'));
        $this->postJson(self::URL.'/1/preview')->assertOk()->assertSee('store8.example')
            ->assertDontSee('store9.example')->assertDontSee('store10.example');
    }

    public function test_review_rejects_forged_stale_or_invalid_variants_and_unauthorised_stores(): void
    {
        $input = $this->previewInput();
        $url = self::URL.'/1/review';
        foreach ([['id' => 3], ['id' => 4], ['id' => 5], ['id' => 6], ['quantity' => 13], ['price' => 0],
            ['price' => '2.456'], ['sku' => 'SMT-forged']] as $change) {
            $bad = $input;
            $bad['variants'][0] = array_replace($bad['variants'][0], $change);
            $this->postJson($url, $bad)->assertUnprocessable();
        }
        $this->postJson($url, ['stores' => [8]] + $input)->assertForbidden();
        $this->postJson($url, ['stores' => range(1, 7)] + $input)->assertUnprocessable();
        $this->postJson($url, ['gallery' => [55]] + $input)->assertUnprocessable();
        $ticket = $this->postJson($url, $input)->assertOk()->json('ticket');
        $this->postJson(self::URL.'/1/shopify', ['store' => 3, 'ticket' => $ticket])->assertForbidden();
        AliExpressSelectionSku::where('id', 1)->update(['is_enabled' => false]);
        $this->postJson(self::URL.'/1/shopify', ['store' => 1, 'ticket' => $ticket])->assertUnprocessable();
        $this->travel(11)->minutes();
        $this->postJson($url, $input)->assertUnprocessable()->assertJsonPath('message', __('operation_aliexpress_product_library.expired'));
        $this->assertDatabaseCount('operation_aliexpress_publications', 0);
    }


    private array $events = [];
    private array $created = [];
    private array $updated = [];
    private array $shopErrors = [];

    private function simulateShopify(): void
    {
        $this->mock(ShopifyOrderSyncService::class)->shouldReceive('graphqlForStore')
            ->andReturnUsing(function ($store, $user, $query, $variables) {
                $id = $store->id;
                preg_match('/(?:query|mutation) (Smt\w+)/', $query, $m);
                $op = $m[1];
                $this->events[] = "$id:$op";
                $error = $this->shopErrors[$id] ?? '';
                $domain = ['myshopifyDomain' => "store$id.myshopify.com", 'currencyCode' => $error === 'currency' ? 'EUR' : 'USD'];
                $gid = 'gid://shopify/Product/'.(800 + $id);
                $input = $this->created[$id] ?? null;
                if ($op === 'SmtShop') {
                    $scopes = [['handle' => 'write_products']];
                    if ($error !== 'permission') {
                        $scopes[] = ['handle' => 'write_publications'];
                    }
                    return ['data' => [
                        'shop' => $domain, 'currentAppInstallation' => ['accessScopes' => $scopes],
                        'locations' => ['nodes' => [['id' => 'gid://shopify/Location/1', 'isActive' => true, 'fulfillsOnlineOrders' => true]]],
                    ]];
                }
                if ($op === 'SmtChannels') {
                    return ['data' => ['publications' => ['nodes' => [[
                        'id' => 'gid://shopify/Publication/1', 'catalog' => ['apps' => ['nodes' => [['title' => 'Online Store']]]],
                    ]]]]];
                }
                if ($op === 'SmtExisting') {
                    return ['data' => ['products' => ['nodes' => $input ? [['id' => $gid, 'tags' => $input['tags']]] : []]]];
                }
                if ($op === 'SmtSkus') {
                    return ['data' => ['productVariants' => [
                        'nodes' => $error === 'duplicate' ? [['sku' => 'SMT-Edited-MiXeD-001']] : [], 'pageInfo' => ['hasNextPage' => false],
                    ]]];
                }
                if ($op === 'SmtCreate') {
                    $this->created[$id] = $variables['input'];
                    if ($error === 'timeout') {
                        throw new \RuntimeException('timeout: private transport details');
                    }
                    return ['data' => ['productSet' => ['product' => ['id' => $gid], 'userErrors' => []]]];
                }
                if ($op === 'SmtMedia') {
                    $media = [];
                    foreach ($input['files'] as $index => $file) {
                        $media[$file['originalSource']] = [
                            'id' => 'media'.$index, 'alt' => $file['alt'], 'image' => ['url' => "https://cdn.shopify.com/$index.jpg"],
                            'status' => match ($error) { 'media' => 'FAILED', 'pending' => 'PROCESSING', default => 'READY' },
                        ];
                    }
                    $rows = [];
                    foreach ($input['variants'] as $variant) {
                        $rows[] = ['sku' => $variant['sku'], 'media' => ['nodes' => [$media[$variant['file']['originalSource']]]]];
                    }
                    return ['data' => ['shop' => $domain, 'product' => [
                        'id' => $gid, 'tags' => $input['tags'], 'status' => $this->updated[$id]['status'] ?? 'DRAFT',
                        'media' => ['nodes' => array_reverse(array_values($media))],
                        'variants' => ['nodes' => $rows, 'pageInfo' => ['hasNextPage' => false]],
                    ]]];
                }
                if ($op === 'SmtDetails') {
                    $this->updated[$id] = $variables['product'];
                    return ['data' => ['productUpdate' => ['product' => $variables['product'], 'userErrors' => []]]];
                }
                if ($op === 'SmtPublish') {
                    return ['data' => ['publishablePublish' => ['publishable' => ['publishedOnPublication' => $error !== 'publish'], 'userErrors' => []]]];
                }
                throw new \LogicException($query);
            });
    }

    private function submit(array $data): array
    {
        return $this->postJson(self::URL.'/1/shopify', $data)->assertOk()->json();
    }

    public function test_multiple_stores_share_one_preview_and_publish_only_purchased_combinations(): void
    {
        $input = $this->previewInput();
        $this->simulateShopify();
        $review = $this->postJson(self::URL.'/1/review', $input)->assertOk()->json();
        $this->assertMatchesRegularExpression('#^<p>Hello 海外货盘</p><img src="/operation/overseas-catalog/media/[A-Za-z0-9_-]+" loading="lazy">$#', $review['description']);
        foreach ($review['images'] as $image) {
            $this->assertStringStartsWith('/operation/overseas-catalog/media/', $image);
        }
        $this->shopErrors[2] = 'currency';
        $args = ['store' => 1, 'ticket' => $review['ticket']];
        $first = $this->submit($args);
        $this->assertSame('pending', $first['status']);
        $this->assertSame('duplicate', $this->submit($args)['status']);
        $draft = $this->created[1];
        $this->assertSame('DRAFT', $draft['status']);
        $this->assertSame(['SMT-Edited-MiXeD-001', 'SMT-1001-White'], array_column($draft['variants'], 'sku'));
        $this->assertSame(['Color', 'Model'], array_column($draft['productOptions'], 'name'));
        $this->assertSame(['18.50', '19.00'], array_column($draft['variants'], 'price'));
        $this->assertSame(8, $draft['variants'][0]['inventoryQuantities'][0]['quantity']);
        $this->assertSame('https://ae01.alicdn.com/front.jpg', $draft['files'][0]['originalSource']);
        $this->assertSame($draft['files'][2], $draft['variants'][0]['file']);
        $this->assertStringNotContainsString('718.91', json_encode($draft));
        $resume = ['store' => 1, 'resume' => $first['resume']];
        $this->shopErrors[1] = 'pending';
        $this->assertSame('pending', $this->submit($resume)['status']);
        $this->shopErrors[1] = '';
        $this->assertSame('success', $this->submit($resume)['status']);
        $this->assertSame('DRAFT', $this->updated[1]['status']);
        $this->assertSame('<p>Hello 海外货盘</p><img src="https://cdn.shopify.com/4.jpg">', $this->updated[1]['descriptionHtml']);
        $this->assertNotContains('1:SmtPublish', $this->events);
        $this->assertSame('duplicate', $this->submit($args)['status']);
        $this->assertSame('failed', $this->submit(['store' => 2] + $args)['status']);
        $this->assertArrayNotHasKey(2, $this->created);
        $this->shopErrors[2] = '';
        $this->assertSame('pending', $this->submit(['store' => 2] + $args)['status']);
        $this->assertSame(1, array_count_values($this->events)['1:SmtCreate']);
        $this->assertDatabaseCount('operation_aliexpress_publications', 2);
        $this->assertDatabaseHas('aliexpress_selection_skus', ['id' => 1, 'supplier_sku' => '9901', 'sku' => 'SMT-Edited-MiXeD-001']);
        Http::assertNothingSent();
    }

    public function test_active_checks_permissions_and_resumes_after_media_or_channel_failure_without_recreation(): void
    {
        $input = $this->previewInput();
        $this->simulateShopify();
        $ticket = $this->postJson(self::URL.'/1/review', ['status' => 'ACTIVE'] + $input)->assertOk()->json('ticket');
        $args = ['ticket' => $ticket, 'store' => 1];
        foreach (['permission', 'duplicate'] as $error) {
            $this->shopErrors[1] = $error;
            $this->assertSame('failed', $this->submit($args)['status']);
            $this->assertEmpty($this->created);
        }
        $this->shopErrors[1] = 'media';
        $job = $this->submit($args);
        $this->assertSame('pending', $job['status']);
        $this->assertSame('DRAFT', $this->created[1]['status']);
        $resume = ['store' => 1, 'resume' => $job['resume']];
        $this->assertSame('failed', $this->submit($resume)['status']);
        $this->assertEmpty($this->updated);
        $this->shopErrors[1] = 'publish';
        $this->assertSame('failed', $this->submit($resume)['status']);
        $this->assertSame('ACTIVE', $this->updated[1]['status']);
        $this->shopErrors[1] = '';
        $this->assertSame('success', $this->submit($resume)['status']);
        $this->assertSame(1, array_count_values($this->events)['1:SmtCreate']);
        $this->assertSame(1, array_count_values($this->events)['1:SmtDetails']);
        $this->assertSame(2, array_count_values($this->events)['1:SmtPublish']);
        $this->assertNull(OperationAliExpressPublication::first()->checkpoint);
    }

    public function test_lost_creation_response_only_recovers_the_exact_attempt(): void
    {
        $input = $this->previewInput();
        $this->simulateShopify();
        $ticket = $this->postJson(self::URL.'/1/review', $input)->assertOk()->json('ticket');
        $this->shopErrors[1] = 'timeout';
        $job = $this->submit(['ticket' => $ticket, 'store' => 1]);
        $this->assertSame('failed', $job['status']);
        $this->assertStringNotContainsString('private', $job['message']);
        $this->assertNotEmpty($job['resume']);
        $resume = ['resume' => $job['resume'], 'store' => 1];
        $tags = $this->created[1]['tags'];
        $store = DB::table('assistant_domain_stores')->where('id', 1);
        $store->update(['owner_user_id' => 2, 'user_name' => 'operator']);
        $this->postJson(self::URL.'/1/shopify', $resume)->assertForbidden();
        $store->update(['owner_user_id' => 1]);
        $this->created[1]['tags'] = ['other'];
        $this->assertSame('failed', $this->submit($resume)['status']);
        $this->created[1]['tags'] = $tags;
        $this->assertSame('pending', $this->submit($resume)['status']);
        $this->assertSame('success', $this->submit($resume)['status']);
        $this->assertSame(1, array_count_values($this->events)['1:SmtCreate']);
    }


    public function test_store_access_mapping_lock_and_deadline_are_checked_again_before_create(): void
    {
        $input = $this->previewInput();
        $this->mock(ShopifyOrderSyncService::class)->shouldNotReceive('graphqlForStore');
        $ticket = $this->postJson(self::URL.'/1/review', $input)->assertOk()->json('ticket');
        $args = ['store' => 1, 'ticket' => $ticket];
        $url = self::URL.'/1/shopify';
        $store = DB::table('assistant_domain_stores')->where('id', 1);
        $store->update(['owner_user_id' => 2, 'user_name' => 'Operator']);
        $this->postJson($url, $args)->assertForbidden();
        $store->update(['owner_user_id' => 1, 'shop_status' => 'stopped']);
        $this->postJson($url, $args)->assertForbidden();
        $store->update(['shop_status' => 'in_use']);
        $lock = \Illuminate\Support\Facades\Cache::lock('op-ae:publish:1001:1', 60);
        $this->assertTrue($lock->get());
        $this->postJson($url, $args)->assertUnprocessable()->assertJsonPath('message', __('operation_aliexpress_product_library.busy'));
        $lock->release();
        AliExpressSelectionSku::where('id', 1)->update(['supplier_sku_attr' => '14:66']);
        $this->postJson($url, $args)->assertUnprocessable()->assertJsonPath('message', __('operation_aliexpress_product_library.changed'));
        AliExpressSelectionSku::where('id', 1)->update(['supplier_sku_attr' => '14:1']);
        $this->travel(11)->minutes();
        $this->postJson($url, $args)->assertUnprocessable()->assertJsonPath('message', __('operation_aliexpress_product_library.expired'));
        $this->assertDatabaseCount('operation_aliexpress_publications', 0);
    }


    private function product(int $number, string $name, array $attributes = ['Black']): AliExpressSelectionProduct
    {
        $product = AliExpressSelectionProduct::create([
            'supplier_product_id' => (string) $number, 'supplier_url' => "https://www.aliexpress.com/item/$number.html",
            'name' => $name, 'sku_prefix' => "SMT-$number-", 'remark' => 'internal-note',
            'created_by' => 1, 'updated_by' => 1,
        ]);
        $product->forceFill(['created_at' => '2026-12-10 00:00:00', 'updated_at' => '2026-12-14 15:59:59'])->save();
        foreach ($attributes as $attribute) {
            $sku = "SMT-$number-$attribute";
            $product->skus()->create([
                'sku' => $sku, 'sku_key' => AliExpressSelectionSku::keyFor($sku), 'pinyin' => 'test',
                'attribute' => $attribute, 'package_label' => '', 'supplier_sku' => 'supplier-secret',
                'supplier_image_url' => "https://ae01.alicdn.com/$attribute.jpg",
                'supplier_product_image_url' => 'https://ae01.alicdn.com/main.jpg',
                'supplier_price' => '718.91', 'is_enabled' => $attribute !== 'Hidden',
            ]);
        }
        $product->skus()->update(['updated_at' => '2026-12-14 15:59:59']);

        return $product;
    }
}
