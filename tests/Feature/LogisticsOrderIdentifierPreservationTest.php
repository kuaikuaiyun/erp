<?php

namespace Tests\Feature;

use App\Models\AssistantDomainStore;
use App\Models\LogisticsOrder;
use App\Models\LogisticsShopifyConnection;
use App\Models\AssistantAdvertisingMedia;
use App\Portals\Assistant\AssistantStoreOwnerTimelineService;
use App\Portals\Logistics\{ShopifyOrderSyncService,LogisticsOrderItemService,TongtuSkuMappingService,LogisticsTrackingService,LogisticsOrderPaymentReferenceService,PayPalOrderAssociationService};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LogisticsOrderIdentifierPreservationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','admin.database.connection'=>null]);
        DB::purge('sqlite');
        Http::preventStrayRequests();
        Schema::create((new LogisticsOrder())->getTable(), function (Blueprint $table): void {
            $table->increments('id');
            foreach ((new LogisticsOrder())->getFillable() as $field) $table->text($field)->nullable();
            $table->timestamps();
        });
        Schema::create((new AssistantAdvertisingMedia())->getTable(), function (Blueprint $table): void {
            $table->increments('id'); $table->string('name'); $table->boolean('is_enabled')->default(true); $table->integer('sort')->default(0);
        });
        $this->mock(LogisticsOrderItemService::class)->shouldReceive('syncFromShopifyPayload')->andReturnNull();
        $this->mock(TongtuSkuMappingService::class)->shouldReceive('scheduleForOrder')->andReturnNull();
        $this->mock(LogisticsTrackingService::class)->shouldReceive('scheduleForOrder')->andReturnNull();
        $this->mock(LogisticsOrderPaymentReferenceService::class)->shouldReceive('syncFromAttributes')->andReturn(0);
        $this->mock(PayPalOrderAssociationService::class)->shouldReceive('reconcileOrder')->andReturn(0);
        $this->mock(AssistantStoreOwnerTimelineService::class)->shouldReceive('applySnapshotIfMissing')->andReturnNull();
    }

    public function test_sync_keeps_manual_number_and_generates_only_for_new_or_empty_orders(): void
    {
        $store = (new AssistantDomainStore())->forceFill(['id'=>1,'shop_name'=>'测试','tongtu_prefix'=>'a']);
        $sync = app(ShopifyOrderSyncService::class);
        $method = new \ReflectionMethod($sync,'persistOrder');
        $payload = ['legacyResourceId'=>'123','name'=>'#1001','displayFinancialStatus'=>'PAID','createdAt'=>'2026-11-10T00:00:00Z'];
        $first = $method->invoke($sync,$store,$payload,'test.myshopify.com')['order'];
        self::assertSame(LogisticsOrder::PROCUREMENT_TONGTU, $first->procurement_channel);
        self::assertSame('a-1001',$first->tongtu_order_number);
        $first->update(['tongtu_order_number'=>'人工-77']);
        $store->tongtu_prefix = 'b';
        $updated = $method->invoke($sync,$store,$payload,'test.myshopify.com')['order'];
        self::assertSame($first->getKey(),$updated->getKey());
        self::assertSame('人工-77',$updated->tongtu_order_number);
        self::assertSame(1,LogisticsOrder::query()->count());
        $updated->update(['tongtu_order_number'=>null]);
        self::assertSame('b-1001',$method->invoke($sync,$store,$payload,'test.myshopify.com')['order']->tongtu_order_number);
        Http::assertNothingSent();
    }

    public function test_shopify_ingestion_routes_on_active_products_from_all_pages_and_preserves_existing_orders(): void
    {
        $store = (new AssistantDomainStore())->forceFill(['id' => 1, 'shop_name' => '测试', 'tongtu_prefix' => 'store']);
        $sync = app(ShopifyOrderSyncService::class);
        $persist = new \ReflectionMethod($sync, 'persistOrder');
        $domain = 'test.myshopify.com';
        $connection = new LogisticsShopifyConnection(['shop_domain' => $domain, 'access_token' => 'test-token']);
        $payload = ['legacyResourceId' => '124', 'name' => '#1002', 'displayFinancialStatus' => 'PAID', 'lineItems' => [
            'nodes' => [['id' => 'gid://shopify/LineItem/700', 'sku' => 'STANDARD-1', 'quantity' => 2]],
            'pageInfo' => ['hasNextPage' => true, 'endCursor' => 'line-page-1'],
        ]];
        Http::fake(['https://'.$domain.'/*' => Http::response(['data' => ['order' => ['lineItems' => [
            'nodes' => [['id' => 'gid://shopify/LineItem/701', 'sku' => ' SMT-MIXED ', 'quantity' => 1, 'currentQuantity' => 1]],
            'pageInfo' => ['hasNextPage' => false, 'endCursor' => 'line-page-2'],
        ]]]])]);

        $order = $persist->invoke($sync, $store, $payload, $domain, $connection)['order'];
        self::assertSame(LogisticsOrder::PROCUREMENT_ALIEXPRESS, $order->procurement_channel);
        self::assertNull($order->tongtu_order_number);
        self::assertCount(2, json_decode($order->shopify_payload, true)['lineItems']['nodes']);
        Http::assertSent(fn ($request) => $request['variables'] === ['id' => 'gid://shopify/Order/124', 'after' => 'line-page-1']);

        $payload['lineItems'] = ['nodes' => [
            ['sku' => 'STANDARD-1', 'quantity' => 2],
            ['sku' => 'SMT-REMOVED', 'quantity' => 1, 'currentQuantity' => 0],
        ]];
        self::assertSame(LogisticsOrder::PROCUREMENT_ALIEXPRESS, $persist->invoke($sync, $store, $payload, $domain)['order']->procurement_channel);
        self::assertSame(LogisticsOrder::PROCUREMENT_TONGTU,
            $persist->invoke($sync, $store, array_replace($payload, ['legacyResourceId' => '125']), $domain)['order']->procurement_channel);

        $legacy = LogisticsOrder::query()->create(['shopify_order_id' => '126', 'source_shop_domain' => $domain, 'tongtu_order_number' => 'legacy-1004']);
        $payload['lineItems']['nodes'][1]['currentQuantity'] = 1;
        $persist->invoke($sync, $store, array_replace($payload, ['legacyResourceId' => '126']), $domain);
        self::assertNull($legacy->fresh()->procurement_channel);
        self::assertSame('legacy-1004', $legacy->fresh()->tongtu_order_number);
    }

    public function test_order_sync_keeps_street_postcode_and_country_code_in_both_sources(): void
    {
        $sync = app(ShopifyOrderSyncService::class);
        foreach (['ordersQuery', 'singleOrderQuery'] as $method) {
            $query = (new \ReflectionMethod($sync, $method))->invoke($sync);
            self::assertMatchesRegularExpression('/shippingAddress\s*\{[^}]*\bcountryCodeV2\b[^}]*\baddress1\b[^}]*\baddress2\b[^}]*\bzip\b/', $query);
        }

        $payload = (new \ReflectionMethod($sync, 'normaliseWebhookOrder'))->invoke($sync, [
            'line_items' => [['id' => 700, 'sku' => 'SMT-TEST', 'quantity' => 1]],
            'shipping_address' => ['address1' => 'Test Street', 'address2' => 'Unit 5', 'zip' => '01234', 'country_code' => 'US'],
        ], '123');
        self::assertSame('Test Street', $payload['shippingAddress']['address1']);
        self::assertSame('Unit 5', $payload['shippingAddress']['address2']);
        self::assertSame('01234', $payload['shippingAddress']['zip']);
        self::assertSame('US', $payload['shippingAddress']['countryCodeV2']);
    }

    public function test_single_order_address_command_preserves_existing_sku_and_does_not_print_address(): void
    {
        $storeTable = (new AssistantDomainStore())->getTable();
        Schema::create($storeTable, function (Blueprint $table): void {
            $table->id();
            $table->string('shop_login_url');
            $table->string('shopify_client_id');
            $table->string('shopify_client_secret');
        });
        Schema::create((new LogisticsShopifyConnection())->getTable(), function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('assistant_domain_store_id');
            $table->string('shop_domain');
            $table->string('status');
            $table->string('access_token');
            $table->string('webhook_secret');
            $table->dateTime('token_expires_at');
            $table->timestamps();
        });
        $domain = 'test.myshopify.com';
        $storeId = DB::table($storeTable)->insertGetId([
            'shop_login_url' => $domain, 'shopify_client_id' => 'shop-client', 'shopify_client_secret' => 'shop-secret',
        ]);
        LogisticsShopifyConnection::query()->create([
            'assistant_domain_store_id' => $storeId, 'shop_domain' => $domain, 'status' => LogisticsShopifyConnection::STATUS_TOKEN_READY,
            'access_token' => 'test-token', 'token_expires_at' => now()->addHour(), 'webhook_secret' => 'shop-secret',
        ]);
        $payload = [
            'shippingAddress' => ['name' => 'Test Recipient'],
            'lineItems' => ['nodes' => [['id' => 'gid://shopify/LineItem/700', 'sku' => 'SMT-LOCAL-TEST']]],
        ];
        $order = LogisticsOrder::query()->create([
            'assistant_domain_store_id' => $storeId, 'source_shop_domain' => $domain,
            'shopify_order_id' => '123', 'shopify_payload' => json_encode($payload),
        ]);
        $address = ['name' => 'Test Recipient', 'address1' => 'Test Street', 'address2' => null, 'zip' => '01234', 'countryCodeV2' => 'US'];
        Http::fake(['https://test.myshopify.com/admin/api/*/graphql.json' => Http::response([
            'data' => ['order' => ['id' => 'gid://shopify/Order/123', 'shippingAddress' => $address]],
        ])]);

        $this->artisan('logistics:sync-shopify-order-address', ['id' => $order->id])
            ->expectsOutput('address1  已取得')->expectsOutput('address2  为空')->doesntExpectOutputToContain('Test Street')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['variables']['id'] === 'gid://shopify/Order/123'
            && str_contains($request['query'], 'address1 address2 zip'));
        $after = $order->fresh();
        $payload['shippingAddress'] = $address;
        self::assertSame($payload, json_decode($after->shopify_payload, true));
        self::assertTrue($after->updated_at->equalTo($order->updated_at));
    }
}
