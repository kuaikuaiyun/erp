<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\AssistantDomainStoreOperationHistory;
use App\Models\FashionLogisticsOrder;
use App\Models\Portal;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\FashionLogistics\Http\Controllers\FashionOrderController;
use App\Portals\FashionLogistics\Http\Controllers\NbcOrderController;
use App\Portals\FashionLogistics\Http\Controllers\ShoplineOrderController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

class FashionLogisticsOrderLoadingTest extends TestCase
{
    private bool $mayViewOrders = true;

    private bool $isAdministrator = false;

    protected function setUp(): void
    {
        parent::setUp();
        NbcFashionOrderSyncTest::createNbcSchema();
        (require database_path('migrations/2026_12_21_000001_create_store_operation_histories.php'))->up();
        Schema::create('admin_users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('username');
        });
        $user = Mockery::mock(AdminUser::class)->makePartial();
        $user->setRawAttributes(['id' => 1, 'name' => 'Owner One', 'username' => 'owner1']);
        $user->shouldReceive('isAdministrator')->andReturnUsing(fn () => $this->isAdministrator);
        $user->shouldReceive('can')->with('portal.fuzhuangwuliu.orders')->andReturnUsing(fn () => $this->mayViewOrders);
        $entry = Mockery::mock(PortalEntryController::class);
        $entry->shouldReceive('portalContext')->andReturn([
            'portal' => new Portal(['code' => 'fuzhuangwuliu']),
            'user' => $user,
        ]);
        $this->app->instance(PortalEntryController::class, $entry);
    }

    private function makeOrder(string $platform, string $number, int $owner = 1): FashionLogisticsOrder
    {
        $store = AssistantDomainStore::query()->create([
            'site_builder' => $platform,
            'shop_status' => AssistantDomainStore::SHOP_STATUS_IN_USE,
            'shop_name' => $number,
            'owner_user_id' => $owner,
            'xshoppy_password' => 'store-credential-marker',
        ]);
        $order = FashionLogisticsOrder::query()->create([
            'assistant_domain_store_id' => $store->id,
            'source_platform' => $platform,
            'external_order_id' => $number,
            'order_number' => $number,
            'status' => 'processing',
            'payment_status' => '230',
            'order_created_at' => '2026-11-19 07:34:14',
            'order_created_at_utc' => '2026-11-18 23:34:14',
            'shipping_address' => 'detail-address-marker',
            'source_payload' => ['marker' => 'raw-detail-marker'],
        ]);
        foreach (range(1, 3) as $index) {
            $order->items()->create([
                'product_name' => 'Product '.$index,
                'sku' => $number.'-'.$index,
                'quantity' => 1,
                'image_url' => 'https://example.test/detail-image-'.$index.'.jpg',
            ]);
        }

        return $order;
    }

    private function history(FashionLogisticsOrder $order, array $attributes = []): AssistantDomainStoreOperationHistory
    {
        return AssistantDomainStoreOperationHistory::query()->create($attributes + [
            'assistant_domain_store_id' => $order->assistant_domain_store_id,
            'shop_name' => 'History store',
            'domain' => 'history.example.test',
            'team' => [],
            'effective_from' => '2026-11-01 00:00:00',
            'event' => 'initial',
        ]);
    }

    public static function lists(): array
    {
        return [
            'XShoppy' => ['xshoppy', 'orders', FashionOrderController::class],
            'Shopline' => ['shopline', 'shopline-orders', ShoplineOrderController::class],
            'NBC' => ['nbc', 'nbc-orders', NbcOrderController::class],
            'ShopYY' => ['shopyy', 'nbc-orders', NbcOrderController::class],
        ];
    }

    public function test_shopline_sync_monitor_routes_are_super_admin_only(): void
    {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->getJson('/fashion-logistics/shopline-orders/sync-status')->assertForbidden();
        $this->getJson('/fashion-logistics/shopline-orders/shard-status')->assertForbidden();

        $this->isAdministrator = true;
        config(['fashion_logistics.shopline.shards' => 3]);
        $this->getJson('/fashion-logistics/shopline-orders/shard-status')
            ->assertOk()->assertJsonCount(3, 'shards')->assertJsonPath('shards.0.status', 'stale');

        $controller = $this->app->make(ShoplineOrderController::class);
        $data = $controller->index(Request::create('/fashion-logistics/shopline-orders'))->getData();
        $source = file_get_contents(resource_path('views/portals/fashion-logistics/shopline-orders/index.blade.php'));
        $source = str_replace("@extends('portal.layout')", '', $source)."\n@yield('content')";
        $data['errors'] = new ViewErrorBag;
        $this->assertStringContainsString('data-shopline-shards', Blade::render($source, $data, true));
    }

    #[DataProvider('lists')]
    public function test_list_only_loads_product_summaries_and_can_search_later_items(string $platform, string $page, string $controller): void
    {
        $match = $this->makeOrder($platform, 'first');
        $match->update(['source_domain' => 'order-platform.example.test']);
        $match->store->forceFill([
            'shop_name' => 'Store profile name',
            'domain' => 'store-profile.example.test',
            'shop_login_url' => 'https://store-login.example.test/admin',
            'user_name' => 'Store user',
            'team' => ['Current store team'],
            'region' => 'xiamen',
        ])->save();
        $this->history($match, [
            'owner_user_id' => 9, 'owner_name_snapshot' => 'Historical owner',
            'operation_department_name_snapshot' => 'Historical department',
            'team' => ['Store Team A', 'Store Team B'], 'region' => 'shenzhen',
            'domain' => 'historical-store.example.test', 'project' => 'Historical project',
        ]);
        $this->makeOrder($platform, 'second');
        $controller = $this->app->make($controller);
        $path = '/fashion-logistics/'.$page;
        $data = $controller->index(Request::create($path))->getData();

        $this->assertCount(2, $data['orders']);
        foreach ($data['orders'] as $order) {
            $this->assertArrayNotHasKey('source_payload', $order->getAttributes());
            $this->assertArrayNotHasKey('shipping_address', $order->getAttributes());
            $this->assertSame(3, (int) $order->items_count);
            $this->assertSame([$order->order_number.'-1', $order->order_number.'-2'], $order->items->pluck('sku')->all());
            $this->assertArrayNotHasKey('image_url', $order->items->first()->getAttributes());
        }
        $data['errors'] = new ViewErrorBag;
        $source = file_get_contents(resource_path('views/portals/fashion-logistics/'.$page.'/index.blade.php'));
        $source = str_replace("@extends('portal.layout')", '', $source)."\n@yield('content')";
        $html = Blade::render($source, $data, true);
        $this->assertStringNotContainsString('data-fashion-order-payload', $html);
        $this->assertStringNotContainsString('raw-detail-marker', $html);
        $this->assertStringNotContainsString('detail-address-marker', $html);
        $this->assertStringNotContainsString('detail-image-', $html);
        $this->assertStringContainsString('data-fashion-export', $html);
        $this->assertStringContainsString('店铺信息', $html);
        preg_match_all('~<td class="fashion-order-store-info">(.*?)</td>~s', $html, $storeCells);
        $this->assertCount(2, $storeCells[1]);
        [$blankStoreCell, $filledStoreCell] = $storeCells[1];
        $this->assertSame(7, substr_count($blankStoreCell, '>—</span>'));
        $this->assertStringContainsString('未匹配运营历史', $blankStoreCell);
        $this->assertStringContainsString('地区：</span>', $blankStoreCell);
        $this->assertStringContainsString('>深圳</span>', $filledStoreCell);
        foreach (['Store profile name', 'historical-store.example.test', 'https://store-login.example.test/admin', 'Historical owner', 'Historical department', 'Store user', 'Store Team A / Store Team B', 'Historical project'] as $value) {
            $this->assertStringContainsString($value, $filledStoreCell);
        }
        $this->assertStringNotContainsString('store-profile.example.test', $filledStoreCell);
        $this->assertStringNotContainsString('order-platform.example.test', $html);
        if ($platform === 'shopline') {
            $this->assertStringNotContainsString('id="shopline-sync-modal"', $html);
        }

        $filtered = $controller->index(Request::create($path, 'GET', ['keyword' => 'first-3']))->getData();
        $this->assertSame([$match->id], $filtered['orders']->pluck('id')->all());
    }

    #[DataProvider('lists')]
    public function test_order_exports_include_visible_records_and_detail_columns(string $platform, string $page): void
    {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $order = $this->makeOrder($platform, 'filtered-order');
        $order->store->forceFill(['domain' => 'customer-store.example', 'region' => 'shenzhen'])->save();
        $this->history($order, ['region' => 'shenzhen', 'domain' => 'historical-store.example']);
        $order->update([
            'transaction_id' => '392223405719552000', 'payment_method_title' => 'Card export',
            'currency' => 'USD', 'total_amount' => '80.86', 'shipping_amount' => '7.99',
            'discount_amount' => '36.99', 'tax_amount' => '0.50', 'store_name' => 'Synced store name',
            'source_order_created_at' => '2026-11-19 07:34:14', 'paid_at' => '2026-11-19 07:35:12',
            'paid_at_utc' => '2026-11-19 07:35:12', 'order_modified_at' => '2026-11-19 07:35:13',
            'completed_at' => '2026-11-19 07:35:14', 'source_synced_at' => '2026-11-19 07:35:15',
            'customer_name' => 'Export customer', 'customer_email' => 'export@example.test', 'customer_phone' => '0012345678',
            'source_payload' => ['transaction' => ['currency_code' => 'EUR', 'amount' => '43.87'], 'marker' => 'export-raw-marker'],
        ]);
        $other = $this->makeOrder($platform, 'excluded-by-filter');
        $outside = $this->makeOrder($platform, 'outside-owner-scope', 2);
        $path = '/fashion-logistics/'.$page.'/export';

        if ($platform === 'xshoppy') {
            foreach (range(1, 21) as $index) {
                $this->makeOrder($platform, 'multiple-pages-'.$index);
            }
            $allMatching = $this->post($path, ['export_scope' => 'filtered', 'keyword' => 'multiple-pages-', 'per_page' => 20]);
            $allMatching->assertOk();
            $this->assertSame(22, substr_count($this->workbookSheet($allMatching->streamedContent()), '<row r='));
        }

        $response = $this->post($path, ['export_scope' => 'filtered', 'keyword' => 'filtered-order']);
        $response->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $xml = $this->workbookSheet($response->streamedContent());
        foreach (['filtered-order', 'historical-store.example', '深圳', 'Export customer', 'export@example.test', '0012345678',
            'Card export', '392223405719552000', '7.99', '36.99', '0.5', '2026-11-19 07:34:14', '2026-11-19 07:35:14'] as $value) {
            $this->assertStringContainsString('>'.$value.'<', $xml);
        }
        $this->assertStringContainsString("Product 1\nProduct 2\nProduct 3<", $xml);
        if (in_array($platform, ['nbc', 'shopyy'], true)) {
            $this->assertStringContainsString('>43.87<', $xml);
            $this->assertStringContainsString('>EUR<', $xml);
        }
        foreach (['outside-owner-scope', 'excluded-by-filter', 'export-raw-marker', 'store-credential-marker'] as $value) {
            $this->assertStringNotContainsString($value, $xml);
        }

        $selected = $this->post($path, ['export_scope' => 'selected', 'selected_ids' => [$other->id, $outside->id]]);
        $selected->assertOk();
        $xml = $this->workbookSheet($selected->streamedContent());
        $this->assertStringContainsString('excluded-by-filter', $xml);
        $this->assertStringNotContainsString('outside-owner-scope', $xml);
        $this->assertStringNotContainsString('filtered-order', $xml);

        $this->post($path, ['export_scope' => 'selected', 'selected_ids' => [$outside->id]])->assertUnprocessable();
        $this->mayViewOrders = false;
        $this->post($path, ['export_scope' => 'filtered'])->assertForbidden();
    }

    #[DataProvider('lists')]
    public function test_region_and_payment_date_filters_use_the_selected_timezone_for_lists_and_exports(string $platform, string $page, string $controller): void
    {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        foreach ([
            'before-start' => ['shenzhen', '2026-12-15 15:59:59', 1],
            'at-start' => ['shenzhen', '2026-12-15 16:00:00', 1],
            'before-end' => ['shenzhen', '2026-12-16 15:59:59', 1],
            'at-end' => ['shenzhen', '2026-12-16 16:00:00', 1],
            'other-region' => ['xiamen', '2026-12-15 18:00:00', 1],
            'unset-region' => [null, '2026-12-15 18:00:00', 1],
            'no-payment' => ['shenzhen', null, 1],
            'outside-owner' => ['shenzhen', '2026-12-15 18:00:00', 2],
        ] as $number => [$region, $paidAt, $owner]) {
            $order = $this->makeOrder($platform, $number, $owner);
            $this->history($order, ['region' => $region]);
            $order->update(['paid_at_utc' => $paidAt]);
        }

        $path = '/fashion-logistics/'.$page;
        $controller = $this->app->make($controller);
        $filters = ['region' => 'shenzhen', 'date_from' => '2026-12-15', 'date_to' => '2026-12-15'];
        $orderNumbers = static fn (array $query) => $controller->index(Request::create($path, 'GET', $query))
            ->getData()['orders']->pluck('order_number')->all();

        $this->assertEqualsCanonicalizing(['before-start', 'at-start'], $orderNumbers($filters));
        $this->assertSame(['unset-region'], $orderNumbers(array_replace($filters, ['region' => 'unset'])));

        $filters['timezone'] = '-08:00';
        $this->assertEqualsCanonicalizing(['at-start', 'before-end'], $orderNumbers($filters));

        $response = $this->post($path.'/export', [...$filters, 'export_scope' => 'filtered']);
        $response->assertOk();
        $xml = $this->workbookSheet($response->streamedContent());
        $this->assertSame(3, substr_count($xml, '<row r='));
        $this->assertStringContainsString('>at-start<', $xml);
        $this->assertStringContainsString('>before-end<', $xml);
    }

    #[DataProvider('lists')]
    public function test_operating_history_is_resolved_at_order_creation_and_reflects_corrections(string $platform, string $page, string $controller): void
    {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $before = $this->makeOrder($platform, 'before-handover');
        $at = $this->makeOrder($platform, 'at-handover');
        $missing = $this->makeOrder($platform, 'missing-order-time');
        $before->store->update(['region' => 'xiamen', 'user_name' => 'Current store user']);
        $before->update([
            'order_created_at_utc' => '2026-11-18 23:59:59', 'paid_at_utc' => '2026-11-19 09:00:00',
            'source_domain' => 'order-source.example',
        ]);
        $at->update(['assistant_domain_store_id' => $before->assistant_domain_store_id, 'order_created_at_utc' => '2026-11-19 00:00:00']);
        $missing->update(['assistant_domain_store_id' => $before->assistant_domain_store_id, 'order_created_at_utc' => null]);

        $earlier = $this->history($before, [
            'effective_to' => '2026-11-19 00:00:00',
            'owner_user_id' => 8, 'owner_name_snapshot' => 'Former operator', 'region' => 'shenzhen',
            'domain' => 'former-store.example', 'project' => 'Former project',
        ]);
        $this->history($before, [
            'effective_from' => '2026-11-19 00:00:00',
            'owner_user_id' => 1, 'owner_name_snapshot' => 'New operator', 'region' => 'xiamen',
            'domain' => 'next-store.example', 'project' => 'Next project',
        ]);

        $controller = $this->app->make($controller);
        $path = '/fashion-logistics/'.$page;
        $list = fn (array $filters = []) => $controller->index(Request::create($path, 'GET', $filters))->getData();
        $detail = fn (FashionLogisticsOrder $order) => $controller->show(Request::create($path.'/'.$order->id), $order)->getData(true)['operating_history'];
        $this->assertSame('Former operator', $detail($before)['owner']);
        $this->assertSame('former-store.example', $detail($before)['shop_domain']);
        $this->assertSame('Former project', $detail($before)['project']);
        $this->assertSame('New operator', $detail($at)['owner']);
        $this->assertSame('未匹配运营历史', $detail($missing)['owner']);
        $this->assertNull($detail($missing)['shop_domain']);
        $this->assertNull($detail($missing)['project']);

        $earlier->update([
            'owner_user_id' => 9, 'owner_name_snapshot' => 'Corrected operator',
            'operation_department_name_snapshot' => 'Corrected department',
            'team' => ['Corrected team'], 'region' => 'zhengzhou',
            'domain' => 'corrected-store.example', 'project' => 'Corrected project',
        ]);
        $this->assertSame([
            'owner' => 'Corrected operator', 'operation_department' => 'Corrected department',
            'team' => 'Corrected team', 'region' => '郑州',
            'shop_domain' => 'corrected-store.example', 'project' => 'Corrected project',
        ], $detail($before));
        $this->assertSame('New operator', $detail($at)['owner']);
        $this->assertSame('next-store.example', $detail($at)['shop_domain']);
        $this->assertSame('Next project', $detail($at)['project']);

        $this->isAdministrator = true;
        $filters = ['operator_id' => 9, 'region' => 'zhengzhou'];
        $data = $list($filters);
        $this->assertSame([$before->id], $data['orders']->pluck('id')->all());
        $this->assertEqualsCanonicalizing([1, 9], $data['operators']->pluck('id')->all());
        $this->assertSame('Corrected operator', $data['orders']->first()->operation_owner_name);
        $this->assertSame('corrected-store.example', $data['orders']->first()->operation_domain);
        $this->assertSame('Corrected project', $data['orders']->first()->operation_project);
        $this->assertCount(0, $list(['operator_id' => 8])['orders']);
        $response = $this->post($path.'/export', [...$filters, 'export_scope' => 'filtered']);
        $response->assertOk();
        $xml = $this->workbookSheet($response->streamedContent());
        foreach (['before-handover', 'Corrected operator', 'Corrected department', 'Corrected team', '郑州', 'Current store user',
            'corrected-store.example', 'Corrected project', 'order-source.example'] as $value) {
            $this->assertStringContainsString('>'.$value.'<', $xml);
        }
        $this->assertStringNotContainsString('>at-handover<', $xml);

        $this->history($before, ['effective_from' => '2026-11-18 00:00:00', 'effective_to' => '2026-11-19 00:00:00']);
        $this->assertSame('未匹配运营历史', $detail($before)['owner']);
        $this->assertCount(0, $list($filters)['orders']);
    }

    private function workbookSheet(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'fashion-export-test-');
        file_put_contents($path, $content);
        $zip = new ZipArchive;
        $opened = $zip->open($path);
        try {
            $this->assertTrue($opened);
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertIsString($sheet);

            return $sheet;
        } finally {
            if ($opened === true) {
                $zip->close();
            }
            unlink($path);
        }
    }

    public function test_shopline_payment_references_are_preserved_in_the_list_detail_and_excel(): void
    {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $firstPayment = ['pay_channel_deal_id' => '392236957150871552', 'pay_seq' => '23078392492633432208847254',
            'pay_merchant_order_id' => '2407839247925662227254-601'];
        $secondPayment = ['pay_channel_deal_id' => '00001234', 'pay_merchant_order_id' => '00000002-01'];
        $order = $this->makeOrder('shopline', 'paid-order');
        $order->update(['transaction_id' => 'original-transaction', 'source_payload' => [
            'payment_details' => [$firstPayment, $secondPayment], 'marker' => 'private-order-marker',
        ]]);
        $singlePayment = $this->makeOrder('shopline', 'single-payment');
        $singlePayment->update(['source_payload' => ['payment_details' => '{"pay_seq":23078392492633432208847255}']]);
        $missing = $this->makeOrder('shopline', 'no-payment-refs');
        $path = '/fashion-logistics/shopline-orders';

        $data = $this->app->make(ShoplineOrderController::class)->index(Request::create($path))->getData();
        $data['errors'] = new ViewErrorBag;
        $source = file_get_contents(resource_path('views/portals/fashion-logistics/shopline-orders/index.blade.php'));
        $source = str_replace("@extends('portal.layout')", '', $source)."\n@yield('content')";
        $html = Blade::render($source, $data, true);
        $this->assertStringContainsString('支付信息', $html);
        foreach ($firstPayment + ['second_channel' => '00001234', 'single_seq' => '23078392492633432208847255'] as $value) {
            $this->assertStringContainsString($value, $html);
        }
        $this->assertStringNotContainsString('private-order-marker', $html);

        $this->getJson($path.'/'.$order->id)->assertOk()
            ->assertJsonPath('order.transaction_id', 'original-transaction')
            ->assertJsonPath('order.shopline_payment_references.pay_channel_deal_id', ['392236957150871552', '00001234'])
            ->assertJsonPath('order.shopline_payment_references.pay_seq', ['23078392492633432208847254', null])
            ->assertJsonPath('order.shopline_payment_references.pay_merchant_order_id', ['2407839247925662227254-601', '00000002-01']);
        $this->getJson($path.'/'.$missing->id)->assertOk()->assertJsonPath('order.shopline_payment_references.pay_seq', []);

        $export = $this->post($path.'/export', ['export_scope' => 'selected', 'selected_ids' => [$order->id]]);
        $export->assertOk();
        $xml = $this->workbookSheet($export->streamedContent());
        foreach (['支付渠道交易号', '支付流水号', '商户支付订单号'] as $label) {
            $this->assertStringContainsString($label, $xml);
        }
        $this->assertStringContainsString("t=\"inlineStr\"><is><t xml:space=\"preserve\">392236957150871552\n00001234</t>", $xml);
        $this->assertStringContainsString("23078392492633432208847254\n</t>", $xml);
        $this->assertStringContainsString("2407839247925662227254-601\n00000002-01</t>", $xml);
        $this->assertStringNotContainsString('private-order-marker', $xml);
    }

    public function test_xshoppy_detail_route_only_serves_visible_orders_to_permitted_users(): void
    {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $own = $this->makeOrder('xshoppy', 'own');
        $other = $this->makeOrder('xshoppy', 'other', 2);
        $shopline = $this->makeOrder('shopline', 'shopline');

        $response = $this->getJson('/fashion-logistics/orders/'.$own->id)
            ->assertOk()
            ->assertJsonPath('order.order_created_at', '2026-11-19 07:34:14')
            ->assertJsonPath('order.shipping_address', 'detail-address-marker')
            ->assertJsonPath('order.source_payload.marker', 'raw-detail-marker')
            ->assertJsonCount(3, 'items')
            ->assertJsonPath('items.2.image_url', 'https://example.test/detail-image-3.jpg');
        $this->assertStringNotContainsString('store-credential-marker', $response->getContent());

        $this->getJson('/fashion-logistics/orders/'.$other->id)->assertForbidden();
        $this->getJson('/fashion-logistics/orders/'.$shopline->id)->assertNotFound();
        $this->mayViewOrders = false;
        $this->getJson('/fashion-logistics/orders/'.$own->id)->assertForbidden();
    }
}
