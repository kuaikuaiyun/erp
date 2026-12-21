<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceDingTalkSession;
use App\Models\AdminUser;
use App\Models\AliExpressProcurementAccount;
use App\Models\AliExpressProcurementApp;
use App\Models\AliExpressProcurementItem;
use App\Models\AliExpressProcurementOrderUpdate;
use App\Models\AliExpressSelectionProduct;
use App\Models\AliExpressSelectionSku;
use App\Models\Department;
use App\Models\LogisticsOrder;
use App\Models\Portal;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AliExpressSelectionAndMatchingTest extends TestCase
{
    private const HOST = 'http://caigou.erp.test';
    private const MANAGE = '/aliexpress/selection/manage';
    private const CONFIGURATION = '/aliexpress/configuration';
    private const LINK = 'https://www.aliexpress.com/item/1005007770001.html';
    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    private Portal $portal;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'admin.database.connection' => null,
            'portals.main_domain' => 'erp.test',
            'portals.root_domain' => 'erp.test',
            'portals.scheme' => 'http',
        ]);
        DB::purge('sqlite');
        $this->withoutMiddleware(EnforceDingTalkSession::class);
        $this->travelTo(Carbon::parse('2026-11-26 01:00:00', 'UTC'));

        require_once database_path('migrations/2016_01_04_173148_create_admin_tables.php');
        (new \CreateAdminTables())->up();
        DB::table('admin_roles')->insert(['name' => 'Administrator', 'slug' => 'administrator']);
        Schema::table('admin_users', fn (Blueprint $table) => $table->integer('status')->default(1));
        foreach ([
            '2026_09_28_000004_create_system_settings_tables.php',
            '2026_09_28_000008_install_department_organization_management.php',
            '2026_09_29_000010_install_portal_platform.php',
            '2026_10_14_000003_add_short_name_to_admin_roles.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $this->portal = Portal::create(['code' => 'caigou', 'name' => '入录审核系统', 'status' => Portal::STATUS_ENABLED]);
        (require database_path('migrations/2026_10_29_000003_add_portal_menu_page_permissions.php'))->up();
        (require database_path('migrations/2026_11_26_000003_install_aliexpress_dropshipping.php'))->up();
        (require database_path('migrations/2026_12_11_000100_add_aliexpress_procurement_configuration.php'))->up();
        (require database_path('migrations/2026_12_15_000005_add_reference_tax_rate_to_aliexpress_procurement_apps.php'))->up();
        (require database_path('migrations/2026_12_11_000101_add_aliexpress_supplier_sku_attr.php'))->up();
        (require database_path('migrations/2026_12_11_000102_add_aliexpress_selection_sku_details.php'))->up();
        (require database_path('migrations/2026_12_15_000003_add_cost_estimates_to_aliexpress_selection_skus.php'))->up();
        (require database_path('migrations/2026_12_18_000002_add_shipping_pending_to_aliexpress_selection_skus.php'))->up();
        (require database_path('migrations/2026_12_11_000104_add_purchased_at_to_aliexpress_procurement_items.php'))->up();
        (require database_path('migrations/2026_12_11_000105_add_aliexpress_purchase_submission.php'))->up();
        (require database_path('migrations/2026_12_11_000106_create_aliexpress_procurement_order_updates.php'))->up();
        (require database_path('migrations/2026_12_16_000001_add_fees_to_aliexpress_procurement_order_updates.php'))->up();
        (require database_path('migrations/2026_12_18_000001_add_procurement_order_memos.php'))->up();
        (require database_path('migrations/2026_12_14_000000_add_shopify_fulfillment_to_aliexpress_procurement_items.php'))->up();
        (require database_path('migrations/2026_12_14_000001_add_aliexpress_shopify_tracking_queue.php'))->up();

        Schema::create('logistics_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('source_shop_domain');
            $table->string('store_name')->nullable();
            $table->unsignedBigInteger('assistant_domain_store_id')->nullable();
            $table->string('shopify_order_id');
            $table->string('shopify_order_number');
            foreach (['tongtu_order_number', 'assigned_owner_name', 'operator_name', 'group_names', 'is_add_on',
                'subscription_type', 'subscription_status', 'subscription_origin_order_id', 'payment_method',
                'payment_type', 'payment_gateway', 'collection_account', 'collection_account_email'] as $column) {
                $table->string($column)->nullable();
            }
            $table->dateTime('order_created_at')->nullable();
            $table->decimal('paid_amount_usd', 20, 4)->nullable();
            $table->string('payment_status')->nullable();
            $table->dateTime('refunded_at')->nullable();
            $table->decimal('shopify_refund_amount_usd', 20, 4)->nullable();
            $table->decimal('channel_refund_amount_usd', 20, 4)->nullable();
            $table->text('shopify_payload');
            $table->timestamps();
        });
        Schema::create('logistics_order_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('logistics_order_id');
            $table->string('shopify_line_item_id');
            $table->string('shopify_variant_id')->nullable();
            $table->string('shopify_sku')->nullable();
            $table->string('product_title')->nullable();
            $table->string('tongtu_product_code')->nullable();
            $table->string('tongtu_sku')->nullable();
            $table->decimal('tongtu_goods_weight_gram', 15, 4)->nullable();
            $table->decimal('tongtu_package_weight_gram', 15, 4)->nullable();
            $table->decimal('quantity', 15, 4)->nullable();
            $table->decimal('line_revenue_usd', 20, 4)->nullable();
        });
        (require database_path('migrations/2026_12_11_000107_add_procurement_channel_to_logistics_orders.php'))->up();
        (require database_path('migrations/2026_12_11_000108_add_procurement_source_to_logistics_order_items.php'))->up();
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    public function test_selection_creates_stable_skus_and_resolves_duplicate_product_links(): void
    {
        $this->signIn('entry', ['aliexpress_selection_manage']);
        DB::table('portal_menus')->where('code', 'aliexpress_procurement_group')->update(['title' => '速卖通采购']);
        $this->get(self::HOST.self::MANAGE)->assertOk()
            ->assertDontSee('速卖通')->assertDontSee('AliExpress')
            ->assertSee('<section class="content-header"><h1>选品维护 <small>', false)
            ->assertSee('海外货盘')->assertDontSee('采购配置')
            ->assertSee('data-ae-form-url=', false)->assertSee('data-ae-dialog', false);
        $this->get(self::HOST.self::MANAGE.'/create')->assertRedirect(self::HOST.self::MANAGE);
        $this->get(self::HOST.self::MANAGE.'/create', self::AJAX)->assertOk()
            ->assertDontSee('速卖通')->assertDontSee('aliexpress.com')->assertSee('获取海外货盘规格')
            ->assertSee('HP-20261126-')->assertSee('data-ae-editor', false)
            ->assertSee('<tbody data-ae-rows>', false)->assertSee('<tr data-ae-row data-tax-price=', false)
            ->assertDontSee('盒量')->assertDontSee('[package_label]', false)->assertDontSee('<html', false);

        $data = ['supplier_url' => self::LINK.'?spm=first', 'name' => '保温水杯', 'rows' => [
            $this->row('heise') + ['package_label' => '1pc'], $this->row('baise'),
        ]];
        $this->postJson(self::HOST.self::MANAGE, $data, self::AJAX)->assertOk()->assertExactJson(['saved' => true]);
        $this->get(self::HOST.self::MANAGE.'?keyword=保温水杯&per_page=20&page=1')->assertOk()
            ->assertSee('已保存海外货盘商品资料。')->assertSee('保温水杯');
        $product = AliExpressSelectionProduct::query()->sole();
        $black = $product->skus->first();
        $white = $product->skus->last();
        $this->assertSame(self::LINK, $product->supplier_url);
        $this->assertSame('HP-20261126-baowenbei-heise', $black->sku);
        $this->assertSame('', $black->package_label);
        $this->assertSame('HP-20261126-baowenbei-baise', $white->sku);

        $url = self::HOST.self::MANAGE.'/lookup?'.http_build_query(['supplier_url' => self::LINK.'?utm_source=second']);
        $this->getJson($url)->assertOk()->assertJsonPath('existing.id', $product->id);
        $this->postJson(self::HOST.self::MANAGE, $data)->assertUnprocessable()->assertJsonValidationErrors('supplier_url');
        $this->postJson(self::HOST.self::MANAGE, array_replace($data, ['supplier_url' => str_replace('7770001', '7770002', self::LINK)]))
            ->assertUnprocessable()->assertJsonValidationErrors('rows.0.pinyin');
        $this->assertDatabaseCount('aliexpress_selection_products', 1);

        $product->update(['sku_prefix' => 'SMT-TEAM-20261126-']);
        $legacySku = 'SMT-TEAM-20261126-baowenbei-heise-1pc';
        $oldHp = 'HP-录入部门-20261126-baowenbei-baise';
        $white->update(['sku' => $oldHp, 'sku_key' => AliExpressSelectionSku::keyFor($oldHp)]);
        $black->update(['sku' => $legacySku, 'sku_key' => AliExpressSelectionSku::keyFor($legacySku), 'package_label' => '1pc']);
        $this->travel(1)->day();
        $this->get(self::HOST.self::MANAGE.'/'.$product->id.'/edit', self::AJAX)->assertOk()
            ->assertSee('data-prefix="HP-20261126-"', false)
            ->assertSee($black->sku)->assertDontSee('<html', false);
        $this->putJson(self::HOST.self::MANAGE.'/'.$product->id, array_replace($data, ['rows' => [
            ['id' => $black->id, 'supplier_sku' => 'sku-100', 'is_enabled' => '1'],
            ['id' => $white->id, 'supplier_sku' => 'sku-200', 'is_enabled' => '0'],
            $this->row('lanse'),
        ]]), self::AJAX)->assertOk()->assertExactJson(['saved' => true]);
        $this->assertDatabaseHas('aliexpress_selection_skus', ['id' => $white->id, 'sku' => $oldHp, 'sku_key' => AliExpressSelectionSku::keyFor($oldHp), 'is_enabled' => false]);
        $this->assertSame('HP-20261126-', $product->refresh()->sku_prefix);
        $this->assertDatabaseHas('aliexpress_selection_skus', ['id' => $black->id, 'sku' => $legacySku, 'package_label' => '1pc', 'supplier_sku' => 'sku-100']);
        $this->assertDatabaseHas('aliexpress_selection_skus', ['sku' => 'HP-20261126-baowenbei-lanse', 'package_label' => '']);

        $product->update(['name' => 'AliExpress 保温水杯', 'remark' => '全球速卖通 备注']);
        $this->get(self::HOST.self::MANAGE.'/'.$product->id.'/edit', self::AJAX)->assertOk()
            ->assertSee('海外货盘 保温水杯')->assertSee('海外货盘 备注')->assertDontSee('速卖通')->assertDontSee('AliExpress');
        $this->signIn('browse', ['aliexpress_selection_browse']);
        $this->get(self::HOST.'/aliexpress/selection')->assertOk()->assertSee($black->sku)->assertDontSee($white->sku)
            ->assertSee('海外货盘 保温水杯')->assertSee('海外货盘 备注')->assertDontSee('速卖通')->assertDontSee('AliExpress')
            ->assertSee('<section class="content-header"><h1>选品查看 <small>', false)
            ->assertSee('data-ae-details-template', false)->assertSee('复制 SKU')->assertDontSee('录入商品');
        $this->postJson(self::HOST.self::MANAGE, $data)->assertForbidden();
        $this->get(self::HOST.self::MANAGE.'/'.$product->id.'/edit', self::AJAX)->assertForbidden();
        $this->getJson($url)->assertForbidden();
    }

    public function test_only_managers_can_delete_unused_products_with_their_skus(): void
    {
        $this->signIn('manager', ['aliexpress_selection_manage']);
        $manage = self::HOST.self::MANAGE;
        $this->postJson($manage, ['supplier_url' => self::LINK, 'name' => '水杯',
            'rows' => [$this->row('black'), $this->row('white')]])->assertOk();
        $product = AliExpressSelectionProduct::query()->sole();
        $url = $manage.'/'.$product->id;
        $this->get($manage)->assertOk()->assertSee('确定永久删除选品「水杯」及其全部 2 条 SKU 吗？');
        $this->signIn('viewer', ['aliexpress_selection_browse']);
        $this->delete($url)->assertForbidden();
        $this->signIn('editor', ['aliexpress_selection_manage']);
        $line = DB::table('logistics_order_items')->insertGetId([
            'logistics_order_id' => 1, 'shopify_line_item_id' => '700', 'shopify_sku' => $product->skus->last()->sku,
        ]);
        $this->from($manage)->delete($url)->assertRedirect($manage)->assertSessionHas('error');
        $this->assertSame(2, $product->skus()->count());
        DB::table('logistics_order_items')->where('id', $line)->delete();
        $this->from($manage)->delete($url)->assertRedirect($manage)->assertSessionHas('success');
        $this->assertDatabaseCount('aliexpress_selection_products', 0);
        $this->assertDatabaseCount('aliexpress_selection_skus', 0);
    }

    public function test_selection_browse_can_be_disabled_without_affecting_selection_maintenance(): void
    {
        $this->signIn('selection-menu', ['aliexpress_selection_manage', 'aliexpress_selection_browse']);
        $browse = self::HOST.'/aliexpress/selection';
        $manage = self::HOST.self::MANAGE;
        $migration = require database_path('migrations/2026_12_11_000103_disable_aliexpress_selection_browse.php');

        $this->get($browse)->assertOk();
        $migration->up();
        $this->get($browse)->assertForbidden();
        $this->get($manage)->assertOk()->assertSee('选品维护')->assertDontSee('选品查看');
        $this->get($manage.'/create', self::AJAX)->assertOk();

        $migration->down();
        $this->get($browse)->assertOk();
    }

    public function test_matcher_uses_raw_lines_respects_cutoff_and_never_duplicates_store_order_lines(): void
    {
        $this->signIn('entry', ['aliexpress_selection_manage', 'aliexpress_procurement']);
        $this->post(self::HOST.self::MANAGE, ['supplier_url' => self::LINK, 'name' => '保温水杯', 'rows' => [
            $this->row('heise'), $this->row('baise', '0'),
        ]])->assertRedirect(self::HOST.self::MANAGE);
        $black = 'HP-20261126-baowenbei-heise';
        $white = 'HP-20261126-baowenbei-baise';
        AliExpressSelectionSku::query()->where('sku', $black)->update(['supplier_sku_attr' => '14:771#A;200:3']);

        $this->travel(2)->minutes();
        $order = $this->order('store-a.myshopify.com', '2026-11-25T20:01:00-05:00', [$black, 'SMT-NOT-RECORDED', 'ORDINARY']);
        $this->order('store-b.myshopify.com', '2026-11-26T09:01:00+08:00', [$black, $white]);
        $this->order('old.myshopify.com', '2026-11-26T08:59:59+08:00', [$black]);

        $this->artisan('aliexpress:match-orders')->assertSuccessful();
        $this->artisan('aliexpress:match-orders')->assertSuccessful();
        $this->assertDatabaseCount('aliexpress_procurement_items', 4);
        $this->assertDatabaseHas('aliexpress_procurement_items', [
            'logistics_order_id' => $order, 'logistics_order_item_id' => 1, 'shopify_order_id' => '98765432101234567',
            'shopify_line_item_id' => '700', 'sku' => $black, 'shop_domain' => 'store-a.myshopify.com', 'quantity' => 2,
        ]);
        $this->assertDatabaseMissing('aliexpress_procurement_items', ['shop_domain' => 'old.myshopify.com']);

        DB::table('logistics_orders')->where('id', $order)->update([
            'tongtu_order_number' => 'store-a-1001', 'assigned_owner_name' => '测试归属人',
            'operator_name' => '测试运营', 'group_names' => '测试团队', 'subscription_status' => '已订阅',
            'subscription_origin_order_id' => '98765432101234560', 'payment_status' => '已付款',
            'payment_method' => 'Card', 'payment_type' => 'credit_card', 'payment_gateway' => 'Test Gateway',
            'collection_account_email' => 'test@example.com',
        ]);
        DB::table('logistics_order_items')->where('logistics_order_id', $order)->where('id', 1)->update([
            'tongtu_product_code' => 'PCL-TEST', 'tongtu_sku' => 'TONGTU-TEST',
            'tongtu_goods_weight_gram' => 15.5, 'tongtu_package_weight_gram' => 22,
        ]);

        $this->get(self::HOST.'/aliexpress/procurement?status=ready')->assertOk()
            ->assertSee('<section class="content-header"><h1>待采购 <small>', false)
            ->assertSee('海外货盘')->assertDontSee('速卖通')->assertDontSee('AliExpress')
            ->assertViewHas('summary', ['ready' => 2, 'exception' => 2])
            ->assertSee('data-count-url="/aliexpress/procurement/pending-count"', false)
            ->assertSee('store-a.myshopify.com')->assertSee('store-b.myshopify.com')->assertDontSee('SMT-NOT-RECORDED')
            ->assertSee('订单信息')->assertSee('出单产品明细')->assertSee('采购状态与操作')
            ->assertSee('测试归属人')->assertSee('原始 SKU')->assertSee('商品行 ID')
            ->assertSeeInOrder(['海外货盘规格 SKU：', 'supplier-heise', '海外货盘原始规格：', '14:771#A;200:3'])
            ->assertDontSee('订阅信息')->assertDontSee('订阅复购原订单ID')->assertDontSee('98765432101234560')
            ->assertDontSee('通途：')->assertDontSee('store-a-1001')->assertDontSee('PCL：')->assertDontSee('PCL-TEST')
            ->assertDontSee('通途 SKU')->assertDontSee('TONGTU-TEST')->assertDontSee('商品重量')->assertDontSee('包裹重量')
            ->assertSee('Card (信用卡)')->assertSee('test@example.com')
            ->assertSee($black)->assertDontSee('CORRECTED-IN-ERP')->assertSee('data-ae-purchase', false)
            ->assertSee('一键采购')->assertSee('data-preview-url', false)
            ->assertSee('data-ae-procurement-check-all', false)->assertSee('data-ae-procurement-check value=', false);
        $this->getJson(self::HOST.'/aliexpress/procurement/pending-count')->assertOk()->assertExactJson(['count' => 2]);
        $this->get(self::HOST.'/aliexpress/procurement?status=exception')->assertOk()
            ->assertSee('选品规格已停用')->assertSee('未找到对应的有效 SKU 映射')
            ->assertSee('海外货盘原始规格：</b><span>—</span>', false);

        $payload = json_decode(DB::table('logistics_orders')->where('id', $order)->value('shopify_payload'), true);
        $payload['displayFinancialStatus'] = 'PARTIALLY_REFUNDED';
        DB::table('logistics_orders')->where('id', $order)->update(['shopify_payload' => json_encode($payload), 'updated_at' => now()]);
        $this->artisan('aliexpress:match-orders')->assertSuccessful();
        $this->assertSame('order_refunded', AliExpressProcurementItem::query()->where('logistics_order_id', $order)->firstOrFail()->source_issue);
        $this->get(self::HOST.'/aliexpress/procurement')->assertOk()->assertViewHas('summary', ['ready' => 1, 'exception' => 3]);

        AliExpressProcurementItem::query()->where('shop_domain', 'store-b.myshopify.com')->where('sku', $black)
            ->update(['purchased_at' => now()]);
        $this->artisan('aliexpress:match-orders')->assertSuccessful();

        $this->get(self::HOST.'/aliexpress/procurement?status=purchased')->assertOk()
            ->assertViewHas('summary', ['ready' => 0, 'exception' => 3])
            ->assertSee('store-b.myshopify.com')->assertDontSee('store-a.myshopify.com')
            ->assertSee('data-ae-purchase disabled', false)->assertSee('已采购')->assertDontSee('一键采购');
        $this->getJson(self::HOST.'/aliexpress/procurement/pending-count')->assertOk()->assertExactJson(['count' => 0]);
        $this->get(self::HOST.'/aliexpress/procurement?status=ready')->assertOk()
            ->assertDontSee('store-b.myshopify.com');
    }

    public function test_mixed_procurement_order_displays_ordinary_products_without_queuing_them(): void
    {
        $this->signIn('mixed-order-viewer', ['aliexpress_procurement']);
        $orderId = $this->order('mixed.myshopify.com', '2026-11-26T09:01:00+08:00', ['SMT-VARIANT', 'ORDINARY-CABLE']);
        LogisticsOrder::query()->whereKey($orderId)->update(['procurement_channel' => LogisticsOrder::PROCUREMENT_ALIEXPRESS]);
        $tongtuId = $this->order('tongtu.myshopify.com', '2026-11-26T09:01:00+08:00', ['SMT-ADDED-LATER']);
        LogisticsOrder::query()->whereKey($tongtuId)->update(['procurement_channel' => LogisticsOrder::PROCUREMENT_TONGTU]);

        $this->travel(2)->minutes();
        $this->artisan('aliexpress:match-orders')->assertSuccessful();
        $this->assertDatabaseCount('aliexpress_procurement_items', 0);
        $this->get(self::HOST.'/aliexpress/procurement')->assertOk()
            ->assertSeeInOrder(['SMT-VARIANT', '此订单的其他商品', 'ORDINARY-CABLE'])
            ->assertDontSee('SMT-ADDED-LATER');
        $this->get(self::HOST.'/aliexpress/procurement?status=exception')->assertOk()->assertSee('SMT-VARIANT');
        $this->assertDatabaseCount('aliexpress_procurement_items', 0);

        // A row created by the old matcher must not override the live order's cancellation.
        $line = DB::table('logistics_order_items')->where('logistics_order_id', $orderId)->orderBy('id')->value('id');
        $order = LogisticsOrder::query()->findOrFail($orderId);
        $oldRow = app(\App\Portals\AliExpress\OrderMatchService::class)->sourceItem($order, $line);
        $oldRow->save();
        $payload = json_decode($order->shopify_payload, true);
        $payload['cancelledAt'] = '2026-11-26T09:05:00+08:00';
        $order->update(['shopify_payload' => json_encode($payload)]);
        $this->get(self::HOST.'/aliexpress/procurement?status=exception')->assertOk()
            ->assertViewHas('items', fn ($items) => $items->count() === 1 && $items->first()->source_issue === 'order_cancelled');
    }

    public static function procurementSources(): array
    {
        return ['historical record' => [false], 'order entry' => [true]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('procurementSources')]
    public function test_purchase_reads_local_source_and_submits_each_line_only_once(bool $direct): void
    {
        $this->signIn('purchaser', ['aliexpress_selection_manage', 'aliexpress_procurement']);
        $domain = 'test-shop.myshopify.com';
        $sku = 'HP-20261126-baowenbei-heise';
        $this->post(self::HOST.self::MANAGE, ['supplier_url' => self::LINK, 'name' => '测试商品', 'rows' => [
            array_replace($this->row('heise'), ['supplier_sku' => '12000050882519282', 'supplier_sku_attr' => '14:3']),
        ]])->assertRedirect();
        AliExpressProcurementApp::query()->create(['id' => AliExpressProcurementApp::CONFIGURATION_ID, 'app_key' => 'key', 'app_secret' => 'secret']);
        $account = AliExpressProcurementAccount::query()->create(['name' => '测试账号', 'buyer_identifier' => 'buyer', 'access_token' => 'token', 'is_enabled' => true]);
        $this->travel(2)->minutes();
        $order = $this->order($domain, '2026-11-26T09:01:00+08:00', [$sku, $sku]);
        $url = self::HOST.'/aliexpress/procurement';
        if ($direct) {
            LogisticsOrder::query()->whereKey($order)->update(['procurement_channel' => LogisticsOrder::PROCUREMENT_ALIEXPRESS]);
            [$item, $second] = DB::table('logistics_order_items')->where('logistics_order_id', $order)->orderBy('id')->pluck('id')->all();
            $itemUrl = $url.'/orders/'.$order.'/items/'.$item;
            $secondUrl = $url.'/orders/'.$order.'/items/'.$second;
            $this->get($url.'?status=ready')->assertOk()->assertSee($itemUrl.'/preview', false);
            $this->assertDatabaseCount('aliexpress_procurement_items', 0);
        } else {
            $this->artisan('aliexpress:match-orders')->assertSuccessful();
            [$item, $second] = AliExpressProcurementItem::query()->orderBy('id')->pluck('id')->all();
            $itemUrl = $url.'/'.$item;
            $secondUrl = $url.'/'.$second;
        }
        $sourceOrder = DB::table('logistics_orders')->where('id', $order);
        $payload = json_decode($sourceOrder->value('shopify_payload'), true);
        $payload['shippingAddress'] = ['name' => 'Test Recipient', 'phone' => '+12025550100',
            'country' => 'United States', 'city' => 'Washington', 'province' => 'District of Columbia'];
        $sourceOrder->update(['shopify_payload' => json_encode($payload)]);
        $submitted = 0;
        $availableStock = 8;
        Http::preventStrayRequests();
        Http::fake(['https://api-sg.aliexpress.com/sync' => function ($request) use (&$submitted, &$availableStock, $direct) {
            return match ($request['method']) {
                'aliexpress.ds.product.get' => Http::response(['result' => [
                    'ae_item_base_info_dto' => ['product_id' => '1005007770001', 'currency_code' => 'USD'],
                    'ae_item_sku_info_dtos' => [[
                        'sku_id' => '12000050882519282', 'sku_attr' => '14:3', 'sku_available_stock' => $availableStock,
                    ]],
                ]]),
                'aliexpress.trade.buy.placeorder' => ++$submitted === 1
                    ? Http::response(['aliexpress_trade_buy_placeorder_response' => ['result' => ['is_success' => true, 'order_list' => ['12345678901234567890']]]])
                    : ($direct ? Http::response(['error_response' => ['sub_msg' => 'order_memo is too long']]) : Http::failedConnection()),
            };
        }]);
        $confirmation = $this->postJson($itemUrl.'/preview')->assertOk()
            ->assertJsonPath('order_memo', AliExpressProcurementApp::DEFAULT_MEMO_EN."\n\n".AliExpressProcurementApp::DEFAULT_MEMO_ZH)
            ->assertJsonPath('address.contact_person', 'Test Recipient')->assertJsonPath('country_name', 'United States')
            ->assertExactJsonStructure([
                'address' => ['contact_person', 'mobile_no', 'country', 'province', 'city', 'address', 'address2', 'zip', 'full_name'],
                'country_name', 'address_problems', 'sku', 'quantity', 'supplier_sku', 'sku_attr', 'account', 'confirmation', 'order_memo',
            ])->assertJsonPath('address_problems', ['country_code' => '缺少收货国家代码', 'address' => '缺少街道门牌', 'zip' => '缺少邮编'])
            ->assertJsonPath('supplier_sku', '12000050882519282')->assertJsonPath('sku_attr', '14:3')->json('confirmation');
        Http::assertNothingSent();
        $this->assertFalse(Route::has('aliexpress.procurement.freight'));
        $this->get($url)->assertOk()->assertDontSee('发货测试')->assertDontSee('发货国家代码')
            ->assertSee('data-purchase-field="order_memo"', false)->assertDontSee('name="order_memo"', false);

        $input = ['confirmation' => $confirmation, 'address' => ['contact_person' => 'Test Recipient', 'mobile_no' => '+12025550100',
            'country' => 'US', 'city' => 'Washington', 'province' => 'District of Columbia', 'address' => 'Test Street', 'zip' => '20001']];
        $incomplete = $input;
        unset($incomplete['address']['zip']);
        $this->postJson($itemUrl.'/purchase', $incomplete)->assertUnprocessable()->assertJsonValidationErrors(['address.zip']);
        $this->postJson($secondUrl.'/purchase', $input)->assertUnprocessable()
            ->assertJsonPath('errors.purchase.0', __('aliexpress.purchase.confirmation_changed'));
        $payload['lineItems']['nodes'][0]['sku'] = 'OTHER-SKU';
        $sourceOrder->update(['shopify_payload' => json_encode($payload)]);
        $this->postJson($itemUrl.'/purchase', $input)->assertUnprocessable();
        $this->assertSame(0, $submitted);
        $payload['lineItems']['nodes'][0]['sku'] = $sku;
        $sourceOrder->update(['shopify_payload' => json_encode($payload)]);
        Http::assertNothingSent();
        $app = AliExpressProcurementApp::query()->sole();
        $app->update(['order_memo_en' => 'Neutral packaging.', 'order_memo_zh' => '中性包装。']);
        $this->postJson($itemUrl.'/purchase', $input)->assertUnprocessable()
            ->assertJsonPath('errors.purchase.0', __('aliexpress.purchase.confirmation_changed'));
        Http::assertNothingSent();
        $expectedMemo = "Neutral packaging.\n\n中性包装。";
        $input['confirmation'] = $this->postJson($itemUrl.'/preview')->assertOk()
            ->assertJsonPath('order_memo', $expectedMemo)->json('confirmation');
        $input['order_memo'] = 'unauthorized note';
        $availableStock = 1;
        $this->postJson($itemUrl.'/purchase', $input)->assertUnprocessable()
            ->assertJsonPath('errors.purchase.0', __('aliexpress.purchase.variant_changed'));
        $this->assertSame(0, $submitted);
        $availableStock = 8;
        if ($direct) {
            $this->assertDatabaseCount('aliexpress_procurement_items', 0);
        }
        $this->postJson($itemUrl.'/purchase', $input)->assertOk()->assertJsonPath('orders.0', '12345678901234567890');
        $this->postJson($itemUrl.'/purchase', $input)->assertUnprocessable();
        $this->assertDatabaseHas('aliexpress_procurement_items', ['logistics_order_id' => $order, 'shopify_line_item_id' => '700', 'purchase_account_id' => $account->id, 'purchase_order_ids' => '["12345678901234567890"]']);
        $this->assertNotNull(AliExpressProcurementOrderUpdate::query()->findOrFail('12345678901234567890')->next_sync_at);
        $this->assertSame($payload, json_decode(DB::table('logistics_orders')->where('id', $order)->value('shopify_payload'), true));
        $this->assertDatabaseHas('aliexpress_procurement_items', ['shopify_line_item_id' => '700', 'order_memo' => $expectedMemo]);
        Http::assertSent(function ($request) use ($expectedMemo) {
            if ($request['method'] !== 'aliexpress.trade.buy.placeorder') return false;
            $payload = json_decode($request['param_place_order_request4_open_api_d_t_o'], true);
            return data_get($payload, 'logistics_address.address') === 'Test Street'
                && data_get($payload, 'logistics_address.phone_country') === '+1'
                && data_get($payload, 'logistics_address.mobile_no') === '2025550100'
                && data_get($payload, 'product_items.0.sku_attr') === '14:3'
                && data_get($payload, 'product_items.0.product_count') === 2
                && data_get($payload, 'product_items.0.order_memo') === $expectedMemo
                && !array_key_exists('logistics_service_name', $payload['product_items'][0]);
        });

        $app->update(['order_memo_enabled' => $direct, 'order_memo_en' => 'Updated']);
        $input['confirmation'] = $this->postJson($secondUrl.'/preview')->assertOk()
            ->assertJsonPath('order_memo', $direct ? "Updated\n\n中性包装。" : null)->json('confirmation');
        $this->postJson($secondUrl.'/purchase', $input)->assertUnprocessable()
            ->assertJsonPath('errors.purchase.0', __($direct ? 'aliexpress.purchase.memo_rejected' : 'aliexpress.purchase.pending_review'));
        if (!$direct) {
            Http::assertSent(fn ($request) => $request['method'] === 'aliexpress.trade.buy.placeorder'
                && !array_key_exists('order_memo', json_decode($request['param_place_order_request4_open_api_d_t_o'], true)['product_items'][0]));
        }
        $this->postJson($secondUrl.'/purchase', $input)->assertUnprocessable();
        $this->assertSame(2, $submitted);
        $unconfirmed = AliExpressProcurementItem::query()->where('logistics_order_id', $order)->where('shopify_line_item_id', '701')->sole();
        $this->assertNotNull($unconfirmed->purchase_started_at);
        $this->assertNull($unconfirmed->purchased_at);
        $this->get(self::HOST.'/aliexpress/procurement?status=pending_review')->assertOk()
            ->assertSee('待核对')->assertSee('采购信息')->assertDontSee('测试账号')->assertDontSee('物流单号：');
        $this->get(self::HOST.'/aliexpress/procurement?status=purchased')->assertOk()
            ->assertSee('查看下单备注')->assertSee($expectedMemo)
            ->assertSeeInOrder(['采购信息', '采购账号：', '测试账号', '海外货盘单号：', '12345678901234567890', '付款状态：', '待付款', '物流单号：', '待回传', '已采购']);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '.myshopify.com')
            || ($request['method'] ?? null) === 'aliexpress.logistics.buyer.freight.calculate');
    }

    public function test_manual_shopify_tracking_push_only_fulfills_the_selected_procurement_line(): void
    {
        $this->assertShopifyTrackingPush(automatic: false);
    }

    public function test_queued_shopify_tracking_push_fulfills_once_without_notifying_the_customer(): void
    {
        $this->assertShopifyTrackingPush(automatic: true);
    }

    public function test_uncertain_shopify_tracking_push_remains_blocked_until_review(): void
    {
        $this->assertShopifyTrackingPush(automatic: true, uncertain: true);
    }

    private function assertShopifyTrackingPush(bool $automatic, bool $uncertain = false): void
    {
        $this->signIn('tracking-purchaser', ['aliexpress_procurement']);
        Schema::create('assistant_domain_stores', function (Blueprint $table): void {
            $table->id();
            $table->string('shop_login_url');
            $table->string('shopify_client_id');
            $table->string('shopify_client_secret');
        });
        Schema::create('logistics_shopify_connections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('assistant_domain_store_id');
            foreach (['shop_domain', 'access_token', 'status', 'webhook_secret'] as $field) {
                $table->string($field);
            }
            $table->dateTime('token_expires_at');
            $table->timestamps();
        });
        $domain = 'send-test.myshopify.com';
        $store = DB::table('assistant_domain_stores')->insertGetId([
            'shop_login_url' => 'https://'.$domain, 'shopify_client_id' => 'client', 'shopify_client_secret' => 'secret',
        ]);
        DB::table('logistics_shopify_connections')->insert([
            'assistant_domain_store_id' => $store, 'shop_domain' => $domain, 'access_token' => 'test-token',
            'status' => 'token_ready', 'webhook_secret' => 'secret', 'token_expires_at' => now()->addHour(),
        ]);
        $order = $this->order($domain, '2026-11-26T09:01:00+08:00', ['SMT-MANUAL', 'NORMAL-SKU']);
        DB::table('logistics_orders')->where('id', $order)->update(['assistant_domain_store_id' => $store]);
        $this->travel(2)->minutes();
        $this->artisan('aliexpress:match-orders')->assertSuccessful();
        $item = AliExpressProcurementItem::query()->sole();
        $purchase = '8217509332055622';
        $item->forceFill([
            'purchase_account_id' => 1, 'purchased_at' => now(), 'purchase_order_ids' => json_encode([$purchase]),
        ])->save();
        DB::table('aliexpress_procurement_order_updates')->insert([
            'order_id' => $purchase, 'purchase_account_id' => 1, 'shipping_status' => 'shipped',
            'event_hash' => hash('sha256', $purchase),
            'tracking_numbers' => json_encode(['TEST-AE-000001']),
            'shopify_tracking_verified' => $automatic,
        ]);
        $page = ['hasNextPage' => false];
        $lines = [];
        foreach (['SMT-MANUAL', 'NORMAL-SKU'] as $index => $sku) {
            $lines[] = [
                'id' => 'gid://shopify/FulfillmentOrderLineItem/'.(80 + $index),
                'remainingQuantity' => 2, 'requiresShipping' => true,
                'lineItem' => [
                    'id' => 'gid://shopify/LineItem/'.(700 + $index),
                    'sku' => $sku, 'quantity' => 2, 'currentQuantity' => 2,
                ],
            ];
        }
        $target = ['data' => [
            'shop' => ['myshopifyDomain' => $domain],
            'currentAppInstallation' => ['accessScopes' => [['handle' => 'write_merchant_managed_fulfillment_orders']]],
            'order' => [
                'id' => 'gid://shopify/Order/98765432101234567', 'cancelledAt' => null, 'displayFinancialStatus' => 'PAID',
                'fulfillmentOrders' => ['pageInfo' => $page, 'nodes' => [[
                    'id' => 'gid://shopify/FulfillmentOrder/77',
                    'supportedActions' => [['action' => 'CREATE_FULFILLMENT']],
                    'lineItems' => ['pageInfo' => $page, 'nodes' => $lines],
                ]]],
            ],
        ]];
        $withoutScope = $target;
        $withoutScope['data']['currentAppInstallation']['accessScopes'] = [];
        $shopifyReplies = Http::sequence();
        if (!$automatic) {
            $shopifyReplies->push($withoutScope)->push($target)->push(['data' => ['fulfillmentCreate' => [
                'fulfillment' => null, 'userErrors' => [['message' => 'Test rejection']],
            ]]]);
        }
        $shopifyReplies->push($target)->push($uncertain
            ? ['data' => ['fulfillmentCreate' => null]]
            : ['data' => ['fulfillmentCreate' => [
                'fulfillment' => ['id' => 'gid://shopify/Fulfillment/99'], 'userErrors' => [],
            ]]]);
        Http::preventStrayRequests();
        Http::fake(['https://'.$domain.'/admin/api/*/graphql.json' => $shopifyReplies]);

        $this->artisan('aliexpress:push-shopify-tracking', ['id' => $item->id])->assertSuccessful();
        Http::assertNothingSent();
        $this->assertNull($item->fresh()->shopify_fulfillment_started_at);

        $arguments = ['id' => $item->id, '--submit' => true];
        $statusesUrl = self::HOST.'/aliexpress/procurement/statuses?ids[]='.$item->id;
        if ($automatic) {
            $this->artisan('aliexpress:push-queued-shopify-tracking')->assertSuccessful();
            Http::assertNothingSent();
            app(\App\Portals\AliExpress\ShopifyTrackingPush::class)->enqueueShipment($purchase);
            $this->assertNotNull($item->fresh()->shopify_fulfillment_queued_at);
            $this->artisan('aliexpress:push-queued-shopify-tracking')->assertSuccessful();
            $this->artisan('aliexpress:push-queued-shopify-tracking')->assertSuccessful();
        } else {
            $this->artisan('aliexpress:push-shopify-tracking', $arguments)->assertFailed();
            $this->assertNull($item->fresh()->shopify_fulfillment_started_at);
            $this->assertStringContainsString('缺少履约写入权限', $this->getJson($statusesUrl)->assertOk()->json((string) $item->id));
            $this->artisan('aliexpress:push-shopify-tracking', $arguments)->assertFailed();
            $this->assertNull($item->fresh()->shopify_fulfillment_started_at);
            $this->assertStringContainsString('Test rejection', $this->getJson($statusesUrl)->assertOk()->json((string) $item->id));
            $this->artisan('aliexpress:push-shopify-tracking', $arguments)->assertSuccessful();
        }
        if ($uncertain) {
            $this->assertNull($item->fresh()->shopify_fulfillment_id);
            $this->assertNotNull($item->fresh()->shopify_fulfillment_started_at);
            $html = $this->getJson($statusesUrl)->assertOk()->json((string) $item->id);
            $this->assertStringContainsString('待核对', $html);
            $this->assertStringContainsString('未返回可确认的履约 ID', $html);
            $this->artisan('aliexpress:push-shopify-tracking', $arguments)->assertFailed();
            app(\App\Portals\AliExpress\ShopifyTrackingPush::class)->enqueueShipment($purchase);
            $this->artisan('aliexpress:push-queued-shopify-tracking')->assertSuccessful();
        } else {
            $this->assertSame('gid://shopify/Fulfillment/99', $item->fresh()->shopify_fulfillment_id);
            $this->assertNull($item->fresh()->shopify_fulfillment_error);
            $this->assertStringContainsString('已回传', $this->getJson($statusesUrl)->assertOk()->json((string) $item->id));
            $this->artisan('aliexpress:push-shopify-tracking', $arguments)->assertSuccessful();
        }
        $this->assertNull($item->fresh()->shopify_fulfillment_queued_at);
        Http::assertSentCount($automatic ? 2 : 5);
        $mutations = Http::recorded(fn ($request) => str_contains($request['query'], 'mutation PushAliExpressTracking'));
        $this->assertCount($automatic ? 1 : 2, $mutations);
        foreach ($mutations as [$request]) {
            $this->assertSame([
                'notifyCustomer' => false,
                'lineItemsByFulfillmentOrder' => [[
                    'fulfillmentOrderId' => 'gid://shopify/FulfillmentOrder/77',
                    'fulfillmentOrderLineItems' => [['id' => 'gid://shopify/FulfillmentOrderLineItem/80', 'quantity' => 2]],
                ]],
                'trackingInfo' => ['number' => 'TEST-AE-000001'],
            ], $request['variables']['fulfillment']);
        }
    }

    public function test_signed_procurement_webhooks_sync_payment_shipping_and_delayed_tracking(): void
    {
        $this->signIn('webhook-purchaser', ['aliexpress_procurement']);
        AliExpressProcurementApp::query()->create([
            'id' => AliExpressProcurementApp::CONFIGURATION_ID, 'app_key' => 'test-key', 'app_secret' => 'test-secret',
        ]);
        AliExpressProcurementAccount::query()->create([
            'name' => 'Other', 'buyer_identifier' => 'other', 'access_token' => 'other-token', 'is_enabled' => true,
        ]);
        $account = AliExpressProcurementAccount::query()->create([
            'name' => '采购测试', 'buyer_identifier' => 'buyer', 'access_token' => 'buyer-token', 'is_enabled' => true,
        ]);
        $order = $this->order('webhook-shop.myshopify.com', '2026-11-26T09:01:00+08:00', ['SMT-WEBHOOK']);
        $originalOrder = DB::table('logistics_orders')->where('id', $order)->first();
        $this->travel(2)->minutes();
        $this->artisan('aliexpress:match-orders')->assertSuccessful();
        $item = AliExpressProcurementItem::query()->sole();
        $orderId = '12345678901234567890';
        $item->forceFill([
            'purchase_account_id' => $account->id, 'purchased_at' => now(), 'purchase_order_ids' => json_encode([$orderId]),
        ])->save();

        $push = function (string $body, bool $signed = true) {
            $signature = $signed ? strtoupper(hash_hmac('sha256', 'test-key'.$body, 'test-secret')) : str_repeat('0', 64);

            return $this->call('POST', '/api/aliexpress/webhooks/procurement', server: [
                'HTTP_AUTHORIZATION' => $signature, 'CONTENT_TYPE' => 'application/json',
            ], content: $body);
        };
        $orderResponse = fn (array $result) => ['aliexpress_trade_ds_order_get_response' => ['result' => $result]];
        Http::preventStrayRequests();
        Http::fake(['https://api-sg.aliexpress.com/sync' => Http::sequence()
            ->push($orderResponse(['order_status' => 'PLACE_ORDER_SUCCESS', 'logistics_status' => 'NO_LOGISTICS']))
            ->push($orderResponse(['order_status' => 'WAIT_SELLER_SEND_GOODS',
                'order_amount' => ['amount' => '17.00', 'currency_code' => 'USD'],
                'child_order_list' => ['aeop_child_order_info' => [
                    ['sale_fee' => ['amount' => '10.10', 'currency_code' => 'USD']],
                    ['sale_fee' => ['amount' => '5.79', 'currency_code' => 'USD']],
                ]],
            ]))
            ->push($orderResponse(['order_status' => 'WAIT_BUYER_ACCEPT_GOODS', 'logistics_status' => 'SELLER_SEND_GOODS']))
            ->push($orderResponse([
                'order_status' => 'WAIT_BUYER_ACCEPT_GOODS',
                'logistics_info_list' => ['aeop_order_logistics_info' => [
                    ['logistics_no' => 'TRACK-001'], ['logistics_no' => 'TRACK-002'], ['logistics_no' => 'TRACK-001'],
                ]],
            ])),
        ]);

        $payment = '{"message_type":51,"data":{"trade_order_id":'.$orderId.'}}';
        $push($payment, false)->assertUnauthorized();
        $push('{"message_type":0}')->assertOk();
        $this->assertDatabaseCount('aliexpress_procurement_order_updates', 0);
        $push($payment)->assertOk();
        $push($payment)->assertOk();
        Http::assertNothingSent();
        $this->artisan('aliexpress:sync-procurement-orders')->assertSuccessful();
        $push($payment)->assertOk();
        $this->artisan('aliexpress:sync-procurement-orders')->assertSuccessful();
        Http::assertSentCount(1);
        $update = AliExpressProcurementOrderUpdate::query()->findOrFail($orderId);
        $this->assertSame('PLACE_ORDER_SUCCESS', $update->order_status);
        $this->assertSame('awaiting_payment', $update->payment_status);
        $this->assertNull($update->shipping_status);
        $this->assertSame([], $update->tracking_numbers);

        $this->travel(1)->minutes();
        $this->artisan('aliexpress:sync-procurement-orders')->assertSuccessful();
        Http::assertSentCount(2);
        $this->assertDatabaseHas('aliexpress_procurement_order_updates', [
            'order_id' => $orderId, 'purchase_account_id' => $account->id,
            'payment_status' => 'paid', 'shipping_status' => 'awaiting_shipment',
        ]);
        $url = self::HOST.'/aliexpress/procurement';
        $this->get($url)->assertOk()->assertSeeInOrder(['付款状态：', '已付款', '发货状态：', '待发货']);

        $push(json_encode(['messageType' => '53', 'data' => ['orderId' => $orderId]]))->assertOk();
        $this->artisan('aliexpress:sync-procurement-orders')->assertSuccessful();
        $update->refresh();
        $this->assertSame('shipped', $update->shipping_status);
        $this->assertSame([], $update->tracking_numbers);
        $this->assertNotNull($update->next_sync_at);
        $this->assertNull($item->fresh()->shopify_fulfillment_queued_at);

        $this->travel(1)->minutes();
        $this->artisan('aliexpress:sync-procurement-orders')->assertSuccessful();
        $this->assertSame(['TRACK-001', 'TRACK-002'], $update->fresh()->tracking_numbers);
        $this->assertNull($update->fresh()->next_sync_at);
        $this->assertNotNull($item->fresh()->shopify_fulfillment_queued_at);
        Http::assertSentCount(4);
        foreach (Http::recorded() as [$request]) {
            $this->assertSame('aliexpress.trade.ds.order.get', $request['method']);
            $this->assertSame(['order_id' => $orderId], json_decode($request['single_order_query'], true));
            $this->assertSame('buyer-token', $request['access_token']);
        }
        $this->assertEquals($originalOrder, DB::table('logistics_orders')->where('id', $order)->first());

        $statusesUrl = $url.'/statuses?ids[]='.$item->id;
        $html = $this->getJson($statusesUrl)->assertOk()->json((string) $item->id);
        $this->assertStringContainsString('已发货', $html);
        $this->assertStringContainsString('TRACK-001', $html);
        $this->assertStringContainsString('等待回传', $html);
        $fees = $this->getJson($statusesUrl.'&include_fees=1')->assertOk()->json('fees.'.$item->id);
        $this->assertStringContainsString('15.89 USD', $fees);
        $this->assertStringContainsString('17.00 USD', $fees);
        $this->signIn('webhook-selection-only', ['aliexpress_selection_manage']);
        $this->getJson($statusesUrl)->assertForbidden();
        $this->getJson($url.'/pending-count')->assertForbidden();
    }

    public function test_payment_timeout_corrects_paid_order_and_saves_fees_without_shipping(): void
    {
        $this->signIn('timeout-buyer', ['aliexpress_procurement']);
        AliExpressProcurementApp::create(['id' => 1, 'app_key' => 'key', 'app_secret' => 'secret']);
        $account = AliExpressProcurementAccount::create([
            'name' => 'Buyer', 'buyer_identifier' => 'buyer', 'access_token' => 'token', 'is_enabled' => true,
        ]);
        $this->order('timeout.myshopify.com', '2026-11-26T09:01:00+08:00', ['SMT-TIMEOUT']);
        $this->travel(2)->minutes();
        $this->artisan('aliexpress:match-orders')->assertSuccessful();
        $item = AliExpressProcurementItem::query()->sole();
        $id = '8217243563245622';
        $item->forceFill(['purchase_account_id' => $account->id, 'purchased_at' => now(), 'purchase_order_ids' => json_encode([$id])])->save();
        AliExpressProcurementOrderUpdate::registerOrder($id, schedule: false);
        AliExpressProcurementOrderUpdate::whereKey($id)->update(['payment_status' => 'paid', 'order_status' => 'FINISH']);
        $usd = fn ($value) => ['amount' => $value, 'currency_code' => 'USD'];
        Http::preventStrayRequests();
        Http::fake(['https://api-sg.aliexpress.com/sync' => Http::response(['result' => [
            'order_status' => 'FINISH', 'order_amount' => $usd('17.00'),
            'child_order_list' => ['aeop_child_order_info' => [[
                'end_reason' => 'PAYMENT_TIMEOUT_BUYER', 'sale_fee' => $usd('15.89'),
                'shipping_fee' => $usd('1.99'), 'shipping_discount_fee' => $usd('1.99'),
                'sale_discount_fee' => $usd('0'), 'actual_shipping_fee' => $usd('0'), 'actual_tax_fee' => $usd('1.11'),
            ]]],
        ]])]);
        $this->artisan('aliexpress:sync-procurement-orders', ['--order-id' => $id])->assertSuccessful();
        $update = AliExpressProcurementOrderUpdate::findOrFail($id);
        $this->assertSame('payment_timeout', $update->payment_status);
        $this->assertSame('closed', $update->shipping_status);
        $this->assertFalse($update->shopify_tracking_verified);
        $this->assertNull($update->next_sync_at);
        $this->assertNull($item->fresh()->shopify_fulfillment_queued_at);
        $this->get(self::HOST.'/aliexpress/procurement')->assertOk()->assertSeeInOrder([
            '采购费用明细', '未付款（超时关闭）', '商品小计', '15.89 USD', '商品优惠', '0.00 USD',
            '原始运费', '1.99 USD', '运费优惠', '1.99 USD', '实际运费', '0.00 USD', '实际税费', '1.11 USD', '订单总额', '17.00 USD',
        ]);
    }

    public function test_administrator_can_manage_credentials_without_exposing_them_on_the_list(): void
    {
        $admin = new AdminUser();
        $admin->forceFill(['username' => 'administrator', 'name' => 'Administrator', 'password' => 'unused', 'status' => 1])->save();
        $admin->roles()->attach(DB::table('admin_roles')->where('slug', 'administrator')->value('id'));
        $this->actingAs($admin, config('admin.auth.guard'));

        $url = self::HOST.self::CONFIGURATION;
        $this->assertSame(1, $admin->getKey());
        $this->get($url)->assertOk()->assertSeeInOrder(['海外货盘', '选品维护', '选品查看', '待采购', '采购配置'])
            ->assertSee('参考税率（%）')->assertDontSee('美国参考税率');
        $this->get($url.'/application/edit', self::AJAX)->assertOk()->assertSee('data-ae-editor', false)->assertSee('value="7.00"', false)
            ->assertSee('自动附带采购备注')->assertSee(AliExpressProcurementApp::DEFAULT_MEMO_ZH)->assertSee('data-memo-stats', false)
            ->assertSee('参考税率（%）')->assertDontSee('美国参考税率');
        $this->putJson($url.'/application', ['app_key' => 'test-key', 'app_secret' => 'plain-secret'])->assertOk();
        $this->assertSame('7.00', AliExpressProcurementApp::query()->sole()->reference_tax_rate);
        $memoConfig = ['app_key' => 'test-key', 'app_secret' => 'plain-secret', 'order_memo_enabled' => '1', 'order_memo_en' => 'Neutral'];
        $this->putJson($url.'/application', $memoConfig)->assertUnprocessable()->assertJsonValidationErrors('order_memo_zh');
        $this->putJson($url.'/application', $memoConfig + ['order_memo_zh' => '中性包装'])->assertOk();
        $this->assertSame("Neutral\n\n中性包装", AliExpressProcurementApp::query()->sole()->orderMemo());
        $this->putJson($url.'/application', ['app_key' => 'test-key', 'app_secret' => 'plain-secret', 'reference_tax_rate' => '100.01'])
            ->assertUnprocessable()->assertJsonValidationErrors('reference_tax_rate');
        $this->putJson($url.'/application', ['app_key' => 'test-key', 'app_secret' => 'plain-secret', 'reference_tax_rate' => '8.25'])->assertOk();
        $this->putJson($url.'/application', ['app_key' => 'test-key', 'app_secret' => 'updated-secret'])->assertOk();
        $this->assertDatabaseCount('aliexpress_procurement_apps', 1);
        $this->assertDatabaseHas('aliexpress_procurement_apps', ['app_secret' => 'updated-secret']);
        $this->get($url)->assertOk()->assertSee('8.25%')->assertSee('预览备注')->assertDontSee('updated-secret');
        $this->get($url.'/application/edit', self::AJAX)->assertOk()->assertSee('type="password"', false)
            ->assertSee('data-secret-toggle', false)->assertSee('data-memo-live', false);

        $this->get($url.'/accounts/create', self::AJAX)->assertOk()->assertSee('data-ae-editor', false);
        $data = ['name' => 'Buyer One', 'buyer_identifier' => '10001', 'access_token' => 'plain-token',
            'refresh_token' => 'plain-refresh', 'access_token_expires_at' => '2026-12-11T16:20', 'is_enabled' => true];
        $this->postJson($url.'/accounts', $data)->assertOk()->assertExactJson(['saved' => true]);
        $this->postJson($url.'/accounts', $data)->assertUnprocessable()->assertJsonValidationErrors('buyer_identifier');
        $this->postJson($url.'/accounts', array_replace($data, ['name' => 'Buyer Two', 'buyer_identifier' => '10002']))->assertOk();
        $this->assertDatabaseHas('aliexpress_procurement_accounts', ['buyer_identifier' => '10001',
            'access_token' => 'plain-token', 'refresh_token' => 'plain-refresh', 'access_token_expires_at' => '2026-12-11 08:20:00']);

        $id = DB::table('aliexpress_procurement_accounts')->where('buyer_identifier', '10001')->value('id');
        $edit = $this->get($url.'/accounts/'.$id.'/edit', self::AJAX)->assertOk()->assertSee('plain-token')->assertSee('2026-12-11T16:20');
        $this->assertStringContainsString('no-store', $edit->headers->get('Cache-Control'));
        $this->putJson($url.'/accounts/'.$id, array_replace($data, ['access_token' => 'new-token', 'is_enabled' => false]))->assertOk();
        $this->get($url.'?status=disabled')->assertOk()->assertDontSee('updated-secret')->assertSee('Buyer One')->assertDontSee('new-token')
            ->assertDontSee('plain-refresh')->assertSee('2026-12-11 16:20')->assertDontSee('Buyer Two')->assertSee('未设置到期时间');
        $this->travel(10)->days();
        $this->get($url.'?keyword=Buyer%20One')->assertOk()->assertSee('7 天内到期')->assertDontSee('Buyer Two');
        $this->travel(7)->days();
        $this->get($url)->assertOk()->assertSee('已过期');
        $this->get($url.'?keyword=missing')->assertOk()->assertSee('清除筛选');
    }

    public function test_other_administrators_cannot_view_or_change_procurement_configuration(): void
    {
        $admin = new AdminUser();
        $admin->forceFill(['id' => 2, 'username' => 'other-admin', 'name' => 'Admin', 'password' => 'unused', 'status' => 1])->save();
        $admin->roles()->attach(DB::table('admin_roles')->where('slug', 'administrator')->value('id'));
        $this->actingAs($admin, config('admin.auth.guard'));
        $this->assertTrue($admin->isAdministrator());
        $url = self::HOST.self::CONFIGURATION;
        $this->get(self::HOST.'/aliexpress/procurement')->assertOk()->assertDontSee('采购配置');
        $this->get($url)->assertForbidden();
        $this->get($url.'/application/edit', self::AJAX)->assertForbidden();
        $this->putJson($url.'/application', [
            'app_key' => 'key', 'app_secret' => 'secret', 'order_memo_enabled' => '0',
        ])->assertForbidden();
        $this->assertDatabaseCount('aliexpress_procurement_apps', 0);
        $this->get($url.'/accounts/create', self::AJAX)->assertForbidden();
        $this->postJson($url.'/accounts', [])->assertForbidden();
        $this->get($url.'/accounts/1/edit', self::AJAX)->assertForbidden();
        $this->putJson($url.'/accounts/1', [])->assertForbidden();
    }

    public function test_procurement_configuration_is_unavailable_to_delegated_procurement_users(): void
    {
        $this->signIn('buyer', ['aliexpress_procurement']);
        $url = self::HOST.self::CONFIGURATION;

        $this->get(self::HOST.'/aliexpress/procurement')->assertOk()->assertSee('海外货盘')->assertDontSee('采购配置');
        $this->get($url)->assertForbidden();
        $this->get($url.'/application/edit', self::AJAX)->assertForbidden();
        $this->putJson($url.'/application', ['app_key' => 'test-key', 'app_secret' => 'plain-secret'])->assertForbidden();
        $this->get($url.'/accounts/create', self::AJAX)->assertForbidden();
        $this->postJson($url.'/accounts', [])->assertForbidden();
        $this->assertDatabaseCount('aliexpress_procurement_apps', 0);
        $this->assertDatabaseCount('aliexpress_procurement_accounts', 0);
    }

    public function test_selection_operator_can_fetch_variants_and_save_both_supplier_sku_values(): void
    {
        $this->signIn('selection', ['aliexpress_selection_manage']);
        $manage = self::HOST.self::MANAGE;
        $lookup = $manage.'/variants?'.http_build_query(['supplier_url' => self::LINK.'?spm=source']);
        Http::preventStrayRequests();

        $this->get($manage.'/create', self::AJAX)->assertOk()->assertSee('获取海外货盘规格')
            ->assertSee('data-ae-select-all-variants', false)->assertSee('价格')->assertSee('币种')
            ->assertSee('成本价（原价）')->assertSee('参考地区：美国')
            ->assertDontSee('查询配送');
        $this->getJson($lookup)->assertUnprocessable()->assertJsonValidationErrors('supplier_url');
        $this->getJson($manage.'/variants?'.http_build_query(['supplier_url' => 'https://aliexpress.com.example.test/item/1005007770001.html']))
            ->assertUnprocessable()->assertJsonValidationErrors('supplier_url');

        AliExpressProcurementApp::query()->create(['id' => 1, 'app_key' => 'test-key', 'app_secret' => 'signing-secret']);
        foreach ([['expired', true, now()->subDay()], ['disabled', false, null], ['valid', true, now()->addDay()]] as [$account, $enabled, $expires]) {
            AliExpressProcurementAccount::query()->create([
                'name' => $account, 'buyer_identifier' => $account, 'access_token' => $account.'-token',
                'access_token_expires_at' => $expires, 'is_enabled' => $enabled,
            ]);
        }
        $productReply = ['aliexpress_ds_product_get_response' => ['result' => [
            'ae_item_base_info_dto' => ['product_id' => '1005007770001', 'currency_code' => 'USD'],
            'ae_multimedia_info_dto' => ['image_urls' => '0;http://ae01.alicdn.com/kf/main.jpg;https://ae01.alicdn.com/kf/other.jpg'],
            'ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => [[
                'sku_id' => 12000050882519282, 'id' => '14:1', 'sku_attr' => '14:771#A;200:3',
                'offer_sale_price' => '4.99', 'sku_price' => '6.00', 'currency_code' => 'EUR',
                'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [[
                    'sku_property_name' => 'Color', 'sku_property_value' => 'Beige', 'sku_image' => '//ae-pic-a1.aliexpress-media.com/kf/beige.jpg',
                ]]],
            ], [
                'sku_id' => '12000050882519283', 'id' => '14:772', 'sku_price' => '5.75',
                'ae_sku_property_dtos' => [[
                    'sku_property_name' => 'Color', 'sku_property_value' => 'Black', 'sku_image' => 'https://alicdn.com.example.test/black.jpg',
                ]],
            ], ['sku_id' => '12000050882519284'], ['sku_id' => '12000050882519285', 'offer_sale_price' => 0], [
                'sku_id' => '12000059605135387', 'offer_sale_price' => '23.09', 'sku_price' => '44.09',
                'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [
                    ['sku_property_name' => 'Size', 'sku_property_value' => 'XS'],
                    ['sku_property_id' => 200007763, 'sku_property_name' => 'Ships From', 'sku_property_value' => 'United States'],
                ]],
            ], [
                'sku_id' => '12000059605135388', 'sku_price' => '23.09',
                'ae_sku_property_dtos' => [['sku_property_id' => '200007763', 'sku_property_value' => 'China']],
            ]]],
        ]]];
        Http::fake(['https://api-sg.aliexpress.com/sync' => function ($request) use ($productReply) {
            if ($request['method'] === 'aliexpress.ds.product.get') {
                return Http::response($productReply);
            }
            $this->assertSame('aliexpress.logistics.buyer.freight.calculate', $request['method']);
            $params = json_decode($request['param_aeop_freight_calculate_for_buyer_d_t_o'], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame([
                'country_code' => 'US', 'product_id' => 1005007770001, 'sku_id' => $params['sku_id'],
                'product_num' => 1, 'send_goods_country_code' => $params['sku_id'] === 12000059605135387 ? 'US' : 'CN',
            ], $params);
            $offers = match ($params['sku_id']) {
                12000050882519282 => [[1.99, 'USD', 0]],
                12000050882519283 => [[3.50, 'USD', 0], [1.99, 'USD', 0], [0, 'USD', 1]],
                12000050882519285 => [[0, 'USD', 0]],
                12000059605135387 => [[0.0, 'CNY', 0]],
                12000059605135388 => [[1.99, 'CNY', 0]],
                default => [],
            };

            return Http::response(['aliexpress_logistics_buyer_freight_calculate_response' => ['result' => $offers === []
                ? ['success' => false, 'error_desc' => 'No available delivery service']
                : ['success' => true, 'aeop_freight_calculate_result_for_buyer_d_t_o_list' => [
                    'aeop_freight_calculate_result_for_buyer_dto' => array_map(fn ($offer) => [
                        'freight' => ['amount' => $offer[0], 'currency_code' => $offer[1]], 'error_code' => $offer[2],
                    ], $offers),
                ]],
            ]]);
        }]);

        $this->getJson($lookup)->assertOk()->assertExactJson([
            'product_id' => '1005007770001', 'product_image_url' => 'https://ae01.alicdn.com/kf/main.jpg', 'variants' => [
                ['sku_id' => '12000050882519282', 'sku_attr' => '14:771#A;200:3', 'label' => 'Color: Beige', 'image_url' => 'https://ae-pic-a1.aliexpress-media.com/kf/beige.jpg', 'price' => '6.00', 'original_price' => '6.00', 'currency' => 'EUR', 'estimated_shipping_fee' => '0.00', 'shipping_error' => '运费币种与规格币种不同', 'estimated_tax_fee' => '0.42'],
                ['sku_id' => '12000050882519283', 'sku_attr' => '14:772', 'label' => 'Color: Black', 'image_url' => null, 'price' => '5.75', 'original_price' => '5.75', 'currency' => 'USD', 'estimated_shipping_fee' => '1.99', 'shipping_error' => null, 'estimated_tax_fee' => '0.54'],
                ['sku_id' => '12000050882519284', 'sku_attr' => '', 'label' => '', 'image_url' => null, 'price' => null, 'original_price' => null, 'currency' => 'USD', 'estimated_shipping_fee' => '0.00', 'shipping_error' => 'No available delivery service', 'estimated_tax_fee' => null],
                ['sku_id' => '12000050882519285', 'sku_attr' => '', 'label' => '', 'image_url' => null, 'price' => null, 'original_price' => null, 'currency' => 'USD', 'estimated_shipping_fee' => '0.00', 'shipping_error' => null, 'estimated_tax_fee' => null],
                ['sku_id' => '12000059605135387', 'sku_attr' => '', 'label' => 'Size: XS / Ships From: United States', 'image_url' => null, 'price' => '44.09', 'original_price' => '44.09', 'currency' => 'USD', 'estimated_shipping_fee' => '0.00', 'shipping_error' => null, 'estimated_tax_fee' => '3.09'],
                ['sku_id' => '12000059605135388', 'sku_attr' => '', 'label' => 'China', 'image_url' => null, 'price' => '23.09', 'original_price' => '23.09', 'currency' => 'USD', 'estimated_shipping_fee' => '0.00', 'shipping_error' => '运费币种与规格币种不同', 'estimated_tax_fee' => '1.62'],
            ],
        ]);
        AliExpressProcurementApp::query()->sole()->update(['reference_tax_rate' => '8.25']);
        $this->getJson($lookup)->assertOk()->assertJsonPath('variants.1.estimated_tax_fee', '0.64')
            ->assertJsonPath('variants.0.estimated_tax_fee', '0.50');
        Http::assertSent(function ($request): bool {
            $params = $request->data();
            $signature = $params['sign'];
            unset($params['sign']);
            ksort($params, SORT_STRING);
            $message = '';
            foreach ($params as $key => $value) {
                $message .= $key.$value;
            }

            return $request->url() === 'https://api-sg.aliexpress.com/sync'
                && $params['access_token'] === 'valid-token' && $params['method'] === 'aliexpress.ds.product.get'
                && !isset($params['app_secret']) && $signature === strtoupper(hash_hmac('sha256', $message, 'signing-secret'));
        });

        $row = array_replace($this->row('beige'), [
            'supplier_sku' => '12000050882519282', 'supplier_sku_attr' => '14:771#A;200:3', 'supplier_variant_product_id' => '1005007770001',
            'supplier_price' => '4.99', 'supplier_currency' => 'EUR', 'supplier_image_url' => 'https://ae-pic-a1.aliexpress-media.com/kf/beige.jpg',
            'supplier_original_price' => '6.00', 'estimated_shipping_fee' => '1.25', 'estimated_tax_fee' => '0',
            'supplier_product_image_url' => 'https://ae01.alicdn.com/kf/main.jpg',
        ]);
        $data = ['supplier_url' => self::LINK, 'name' => '测试商品', 'rows' => [$row]];
        $this->postJson($manage, array_replace($data, ['supplier_url' => str_replace('7770001', '7770002', self::LINK)]))
            ->assertUnprocessable()->assertJsonValidationErrors('rows.0.supplier_sku');
        $this->postJson($manage, array_replace($data, ['rows' => [array_replace($row, ['estimated_shipping_fee' => '-1', 'estimated_tax_fee' => '0.00001'])]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['rows.0.estimated_shipping_fee', 'rows.0.estimated_tax_fee']);
        $this->postJson($manage, $data)->assertOk();
        $product = AliExpressSelectionProduct::query()->sole();
        $sku = $product->skus->sole();
        $this->assertSame('HP-20261126-baowenbei-beige', $sku->sku);
        $this->assertSame('12000050882519282', $sku->supplier_sku);
        $this->assertSame('14:771#A;200:3', $sku->supplier_sku_attr);
        $this->assertSame('6.00', $sku->supplier_price);
        $this->assertSame('6.0000', $sku->supplier_original_price);
        $this->assertSame('1.2500', $sku->estimated_shipping_fee);
        $this->assertSame('0.6000', $sku->estimated_tax_fee);
        $this->assertSame('EUR', $sku->supplier_currency);
        $this->assertSame('https://ae-pic-a1.aliexpress-media.com/kf/beige.jpg', $sku->supplier_image_url);
        $listing = $this->get($manage)->assertOk()
            ->assertSee('src="https://ae01.alicdn.com/kf/main.jpg"', false)
            ->assertSee('src="https://ae-pic-a1.aliexpress-media.com/kf/beige.jpg"', false);
        foreach (['6.00 EUR', '1.25 EUR', '0.60 EUR'] as $amount) {
            $this->assertSame(2, substr_count($listing->getContent(), '<dd>'.$amount.'</dd>'));
        }
        $this->get($manage.'/'.$product->id.'/edit', self::AJAX)->assertOk()->assertSee($sku->supplier_sku_attr)
            ->assertSee('value="6.0000"', false)->assertSee('value="1.25"', false)->assertSee('value="0.60"', false);

        $this->assertNull($sku->shipping_pending);
        $sku->update(['supplier_price' => '4.99', 'estimated_tax_fee' => '0.51']);
        $this->putJson($manage.'/'.$product->id, array_replace($data, ['rows' => [[
            'id' => $sku->id, 'supplier_sku' => $sku->supplier_sku, 'is_enabled' => '1',
            'estimated_shipping_fee' => '1.25', 'estimated_tax_fee' => '0.51',
        ]]]))->assertOk();
        $this->assertSame('0.5100', $sku->refresh()->estimated_tax_fee);
        $this->putJson($manage.'/'.$product->id, array_replace($data, ['rows' => [[
            'id' => $sku->id, 'supplier_sku' => $sku->supplier_sku, 'is_enabled' => '1',
            'estimated_shipping_fee' => '0.00', 'estimated_tax_fee' => '0.41', 'shipping_pending' => '1',
        ]]]))->assertOk();
        $this->assertTrue($sku->refresh()->shipping_pending);
        $this->assertSame('0.5000', $sku->estimated_tax_fee);
        $this->get($manage)->assertOk()->assertSee('待核实');
        $this->get($manage.'/'.$product->id.'/edit', self::AJAX)->assertOk()
            ->assertSee('data-tax-price="6.0000"', false)->assertSee('data-tax-rate="8.25"', false)
            ->assertSee('data-ae-estimated-fee="estimated_tax_fee" readonly', false)
            ->assertDontSee('data-ae-estimated-fee="estimated_shipping_fee" readonly', false)
            ->assertSee('data-shipping-pending value="1"', false);
        $this->putJson($manage.'/'.$product->id, array_replace($data, ['rows' => [[
            'id' => $sku->id, 'supplier_sku' => $sku->supplier_sku, 'is_enabled' => '1',
            'estimated_shipping_fee' => '2.50', 'estimated_tax_fee' => null,
        ]]]))->assertOk();
        $this->assertSame('4.99', $sku->refresh()->supplier_price);
        $this->assertSame('6.0000', $sku->supplier_original_price);
        $this->assertSame('2.5000', $sku->estimated_shipping_fee);
        $this->assertFalse($sku->shipping_pending);
        $this->assertSame('0.7000', $sku->estimated_tax_fee);

        $this->putJson($manage.'/'.$product->id, array_replace($data, ['rows' => [[
            'id' => $sku->id, 'supplier_sku' => $sku->supplier_sku, 'is_enabled' => '1',
            'supplier_variant_product_id' => '1005007770001', 'supplier_price' => '5.50', 'supplier_currency' => 'USD',
            'supplier_product_image_url' => 'https://ae01.alicdn.com/kf/main.jpg',
        ]]]))->assertUnprocessable()->assertJsonValidationErrors('rows.0.supplier_original_price');
        $this->putJson($manage.'/'.$product->id, array_replace($data, ['rows' => [[
            'id' => $sku->id, 'supplier_sku' => $sku->supplier_sku, 'is_enabled' => '1',
            'supplier_variant_product_id' => '1005007770001', 'supplier_original_price' => '5.50', 'supplier_currency' => 'USD',
            'supplier_product_image_url' => 'https://ae01.alicdn.com/kf/main.jpg',
        ]]]))->assertOk();
        $this->assertSame('HP-20261126-baowenbei-beige', $sku->refresh()->sku);
        $this->assertSame('5.50', $sku->supplier_price);
        $this->assertNull($sku->estimated_shipping_fee);
        $this->assertSame('14:771#A;200:3', $sku->supplier_sku_attr);

        $this->signIn('variants-browse', ['aliexpress_selection_browse']);
        $this->get(self::HOST.'/aliexpress/selection')->assertOk()->assertSee('SKU 规格明细')->assertSee('复制 SKU')
            ->assertDontSee('5.50')->assertDontSee('https://ae01.alicdn.com/kf/main.jpg')->assertDontSee('相关订单')
            ->assertDontSee('class="ae-sku-costs"', false);
        $this->getJson($lookup)->assertForbidden();
        Http::assertSentCount(14); // Two lookups, each with one product request and six SKU quotes.
    }

    public function test_selection_does_not_expose_a_freight_route(): void
    {
        $this->assertFalse(Route::has('aliexpress.selection.freight'));
    }

    public function test_sku_order_dialog_deduplicates_order_amounts_and_checks_procurement_permission(): void
    {
        $this->signIn('orders', ['aliexpress_selection_manage', 'aliexpress_procurement']);
        $manage = self::HOST.self::MANAGE;
        $this->postJson($manage, ['supplier_url' => self::LINK, 'name' => 'Long product name', 'rows' => array_map(
            fn ($number) => $this->row('variant'.$number), range(1, 6),
        )])->assertOk();
        $product = AliExpressSelectionProduct::query()->sole();
        $sku = $product->skus->first();
        $list = $this->get($manage)->assertOk()->assertSee('+1')->assertSee('相关订单');
        $this->assertMatchesRegularExpression('/<ul[^>]+data-ae-sku-preview-list[^>]*>(.*?)<\/ul>/s', $list->getContent());
        preg_match('/<ul[^>]+data-ae-sku-preview-list[^>]*>(.*?)<\/ul>/s', $list->getContent(), $matches);
        $this->assertSame(5, substr_count($matches[1], '<li>'));
        $this->assertStringNotContainsString($product->skus->last()->sku, $matches[1]);

        $old = $this->order('old.myshopify.com', '2026-11-20T09:00:00+08:00', [$sku->sku, $sku->sku, 'ORDINARY']);
        $new = $this->order('new.myshopify.com', '2026-11-26T09:05:00+08:00', [$sku->sku, 'OTHER']);
        DB::table('logistics_orders')->where('id', $old)->update(['order_created_at' => '2026-11-20 01:00:00', 'paid_amount_usd' => 40, 'payment_status' => '已付款']);
        DB::table('logistics_orders')->where('id', $new)->update(['order_created_at' => '2026-11-26 01:05:00', 'paid_amount_usd' => 60, 'payment_status' => '部分退款']);
        DB::table('logistics_order_items')->where(['logistics_order_id' => $old, 'shopify_line_item_id' => 'gid://shopify/LineItem/700'])
            ->update(['shopify_sku' => $sku->sku, 'quantity' => 2, 'line_revenue_usd' => 17]);
        DB::table('logistics_order_items')->where(['logistics_order_id' => $old, 'shopify_line_item_id' => 'gid://shopify/LineItem/701'])
            ->update(['shopify_sku' => $sku->sku, 'quantity' => 1, 'line_revenue_usd' => 8]);
        DB::table('logistics_order_items')->where(['logistics_order_id' => $old, 'shopify_line_item_id' => 'gid://shopify/LineItem/702'])
            ->update(['shopify_sku' => strtoupper($sku->sku), 'quantity' => 1, 'line_revenue_usd' => 15]);
        $item = DB::table('logistics_order_items')->where(['logistics_order_id' => $new, 'shopify_line_item_id' => 'gid://shopify/LineItem/700'])->first();
        DB::table('logistics_order_items')->where('id', $item->id)->update(['line_revenue_usd' => 10]);
        DB::table('aliexpress_procurement_items')->insert([
            'source_key' => hash('sha256', 'new|order|700'), 'logistics_order_id' => $new, 'logistics_order_item_id' => $item->id,
            'shop_domain' => 'new.myshopify.com', 'store_name' => 'New shop', 'shopify_order_id' => '98765432101234567',
            'shopify_line_item_id' => '700', 'sku' => $sku->sku, 'sku_key' => $sku->sku_key,
            'quantity' => 2, 'order_created_at' => '2026-11-26 01:05:00',
        ]);

        $url = self::HOST.'/aliexpress/procurement/sku/'.$sku->id.'/orders';
        $this->get($url, self::AJAX)->assertOk()->assertSee('100.00')->assertSee('35.00')->assertSee('部分退款')
            ->assertSee('old.myshopify.com')->assertSee('new.myshopify.com')->assertViewHas('summary', fn ($summary) =>
                (int) $summary->order_count === 2 && (int) $summary->sku_quantity === 5
                && (float) $summary->order_amount === 100.0 && (float) $summary->sku_amount === 35.0);

        $this->signIn('selection-only', ['aliexpress_selection_manage']);
        $this->get($manage)->assertOk()->assertDontSee('相关订单');
        $this->get($url, self::AJAX)->assertForbidden();
    }

    private function signIn(string $name, array $codes): void
    {
        $department = Department::create(['name' => $name, 'short_name' => 'TEAM', 'slug' => $name]);
        $user = new AdminUser();
        $user->forceFill(['username' => $name, 'name' => $name, 'password' => 'unused', 'status' => 1])->save();
        $user->departments()->attach($department->id, ['position' => 'member', 'is_primary' => true]);
        $this->portal->departmentGrants()->create(['department_id' => $department->id, 'includes_descendants' => false]);
        $permissions = DB::table('admin_permissions')->whereIn('slug', array_map(fn ($code) => 'portal.caigou.'.$code, $codes))->pluck('id');
        foreach ($permissions as $permission) {
            DB::table('admin_role_permissions')->insert(['role_id' => $department->id, 'permission_id' => $permission]);
        }
        $this->actingAs($user, config('admin.auth.guard'));
    }

    private function row(string $attribute, string $enabled = '1'): array
    {
        return ['pinyin' => 'baowenbei', 'attribute' => $attribute, 'supplier_sku' => 'supplier-'.$attribute, 'is_enabled' => $enabled];
    }

    private function order(string $domain, string $createdAt, array $skus): int
    {
        $lines = [];
        foreach ($skus as $index => $sku) {
            $lines[] = ['id' => 'gid://shopify/LineItem/'.(700 + $index), 'sku' => $sku, 'quantity' => 2, 'title' => '水杯'];
        }
        $id = DB::table('logistics_orders')->insertGetId([
            'source_shop_domain' => $domain, 'shopify_order_id' => '98765432101234567', 'shopify_order_number' => '1001',
            'shopify_payload' => json_encode(['createdAt' => $createdAt, 'displayFinancialStatus' => 'PAID', 'lineItems' => ['nodes' => $lines]]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($lines as $index => $line) {
            DB::table('logistics_order_items')->insert([
                'logistics_order_id' => $id, 'shopify_line_item_id' => $line['id'], 'shopify_variant_id' => 'gid://shopify/ProductVariant/33',
                'shopify_sku' => $index === 0 ? 'CORRECTED-IN-ERP' : 'SMT-CHANGED-IN-ERP',
                'shopify_source_sku' => $line['sku'], 'shopify_current_quantity' => $line['quantity'],
            ]);
        }

        return $id;
    }
}
