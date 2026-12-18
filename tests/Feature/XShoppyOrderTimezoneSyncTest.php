<?php

namespace Tests\Feature;

use App\Models\AssistantDomainStore;
use App\Models\FashionLogisticsOrder;
use App\Models\FashionLogisticsSyncState;
use App\Portals\FashionLogistics\ShoplineOrderSyncService;
use App\Portals\FashionLogistics\XShoppyOrderSyncService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class XShoppyOrderTimezoneSyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'admin.database.connection' => null]);
        app('db')->purge('sqlite');

        Schema::create('assistant_domain_stores', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('site_builder', 50)->nullable();
            $table->string('shop_name', 191)->nullable();
            $table->string('domain', 191)->nullable();
            $table->string('shop_login_url', 500)->nullable();
            $table->string('xshoppy_api_key', 191)->nullable();
            $table->string('xshoppy_password', 191)->nullable();
            $table->string('shopline_app_token', 500)->nullable();
            $table->timestamps();
        });
        Schema::create('fashion_logistics_sync_states', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('assistant_domain_store_id')->unique();
            $table->string('status', 30)->nullable();
            $table->dateTime('last_started_at')->nullable();
            $table->dateTime('last_succeeded_at')->nullable();
            $table->dateTime('last_cursor_at')->nullable();
            $table->unsignedInteger('last_created_count')->default(0);
            $table->unsignedInteger('last_updated_count')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
        Schema::create('fashion_logistics_orders', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('assistant_domain_store_id');
            $table->string('source_platform', 30);
            $table->string('store_name', 191)->nullable();
            $table->string('source_domain', 191)->nullable();
            $table->string('marketing_source', 40)->nullable();
            $table->string('external_order_id', 191);
            $table->string('order_number', 191)->nullable();
            $table->string('status', 50)->nullable();
            $table->string('payment_status', 50)->nullable();
            $table->string('fulfillment_status', 50)->nullable();
            $table->string('currency', 20)->nullable();
            $table->decimal('total_amount', 18, 4)->default(0);
            $table->decimal('shipping_amount', 18, 4)->default(0);
            $table->decimal('discount_amount', 18, 4)->default(0);
            $table->decimal('tax_amount', 18, 4)->default(0);
            $table->string('payment_method', 191)->nullable();
            $table->string('payment_method_title', 191)->nullable();
            $table->string('transaction_id', 191)->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('customer_name', 191)->nullable();
            $table->string('customer_email', 191)->nullable();
            $table->string('customer_phone', 100)->nullable();
            $table->string('shipping_country', 100)->nullable();
            $table->string('shipping_state', 100)->nullable();
            $table->string('shipping_city', 100)->nullable();
            $table->text('shipping_address')->nullable();
            $table->text('customer_note')->nullable();
            $table->dateTime('source_order_created_at')->nullable();
            $table->string('source_order_timezone', 100)->nullable();
            $table->dateTime('order_created_at_utc')->nullable();
            $table->dateTime('order_created_at')->nullable();
            $table->dateTime('order_modified_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('paid_at_utc')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->json('source_payload')->nullable();
            $table->dateTime('source_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['assistant_domain_store_id', 'source_platform', 'external_order_id'], 'fashion_order_store_platform_external_unique');
        });
        Schema::create('fashion_logistics_order_items', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('fashion_logistics_order_id');
            $table->string('external_item_id', 191)->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('variation_id')->nullable();
            $table->string('product_name', 500)->nullable();
            $table->string('sku', 191)->nullable();
            $table->decimal('quantity', 18, 4)->default(0);
            $table->decimal('subtotal', 18, 4)->default(0);
            $table->decimal('total', 18, 4)->default(0);
            $table->decimal('total_tax', 18, 4)->default(0);
            $table->string('image_url', 1000)->nullable();
            $table->json('meta_data')->nullable();
            $table->timestamps();
        });
    }

    public function test_uses_login_url_host_and_preserves_xshoppy_china_api_times_without_shop_request(): void
    {
        $store = AssistantDomainStore::query()->create([
            'site_builder' => 'xshoppy',
            'shop_name' => 'Timezone Store',
            'domain' => 'public-store.example',
            'shop_login_url' => 'https://api-host.example/admin/',
            'xshoppy_api_key' => 'key',
            'xshoppy_password' => 'secret',
        ]);

        Http::fake(function () {
            return Http::response([[
                'id' => 'order-1',
                'number' => 'order-1',
                'status' => 'processing',
                'currency' => 'USD',
                'total' => '10.00',
                'date_created' => '2026-11-06 02:15:08',
                'date_modified' => '2026-11-06 02:17:41',
                'date_paid' => '2026-11-06 02:17:39',
                'billing' => ['first_name' => 'Cookie', 'last_name' => 'Cremone'],
                'line_items' => [],
            ]], 200);
        });

        app(XShoppyOrderSyncService::class)->syncStore($store);

        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api-host.example/wp-json/wc/v3/orders'));

        $order = FashionLogisticsOrder::query()->sole();
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/wp-json/wc/v3/shop'));
        $this->assertNull($order->source_order_timezone);
        $this->assertSame('2026-11-06 02:15:08', $order->source_order_created_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-05 18:15:08', $order->order_created_at_utc?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-06 02:15:08', $order->order_created_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-06 02:17:39', $order->paid_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-06 02:17:39', $order->paid_at_utc?->format('Y-m-d H:i:s'));
    }

    public function test_incremental_sync_queries_thirty_days_before_and_after_now_in_beijing_time(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-10-10 04:00:00', 'UTC'));

        $store = AssistantDomainStore::query()->create([
            'site_builder' => 'xshoppy',
            'shop_name' => 'Cursor Window Store',
            'shop_login_url' => 'https://api-host.example/admin/',
            'xshoppy_api_key' => 'key',
            'xshoppy_password' => 'secret',
        ]);
        FashionLogisticsSyncState::query()->create([
            'assistant_domain_store_id' => $store->getKey(),
            'last_cursor_at' => '2026-11-10 02:31:52',
        ]);
        Http::fake(fn () => Http::response([], 200));

        app(XShoppyOrderSyncService::class)->syncStore($store);

        Http::assertSent(function ($request): bool {
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?: '', $query);

            return ($query['after'] ?? null) === '2026-09-10T12:00:00'
                && ($query['before'] ?? null) === '2026-11-09T12:00:00';
        });
    }

    public function test_initial_full_and_all_history_sync_keep_their_original_time_ranges(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-10-10 04:00:00', 'UTC'));

        foreach (['initial', 'full', 'all'] as $mode) {
            $store = AssistantDomainStore::query()->create([
                'site_builder' => 'xshopy',
                'shop_name' => $mode,
                'shop_login_url' => 'https://api-host.example/admin/',
                'xshoppy_api_key' => 'key',
                'xshoppy_password' => 'secret',
            ]);
            if ($mode !== 'initial') {
                FashionLogisticsSyncState::query()->create([
                    'assistant_domain_store_id' => $store->getKey(),
                    'last_cursor_at' => '2026-10-09 04:00:00',
                ]);
            }
            Http::fake(fn () => Http::response([], 200));

            app(XShoppyOrderSyncService::class)->syncStore($store, 60, $mode !== 'initial', $mode === 'all');

            Http::assertSent(function ($request) use ($mode): bool {
                parse_str(parse_url($request->url(), PHP_URL_QUERY) ?: '', $query);

                return ($query['after'] ?? null) === ($mode === 'full' ? '2026-08-11T12:00:00' : '2000-01-01T08:00:00')
                    && ($query['before'] ?? null) === '2026-10-10T12:01:00';
            });
        }
    }

    public function test_xshopy_sync_omits_status_filter_and_paginates_paid_orders_without_duplicates(): void
    {
        $store = AssistantDomainStore::query()->create([
            'site_builder' => 'xshopy',
            'shop_name' => 'Status Compatibility Store',
            'shop_login_url' => 'https://api-host.example/admin/',
            'xshoppy_api_key' => 'key',
            'xshoppy_password' => 'secret',
        ]);
        FashionLogisticsSyncState::query()->create([
            'assistant_domain_store_id' => $store->getKey(),
            'last_cursor_at' => '2026-11-20 00:00:00',
        ]);
        Http::fake(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?: '', $query);
            // This API returns an empty successful body when status=all is sent.
            if (array_key_exists('status', $query)) return Http::response('', 200);

            if ((int) ($query['page'] ?? 0) === 1) {
                return Http::response(array_map(fn (int $id): array => [
                    'id' => 'page-one-'.$id,
                    'status' => $id === 100 ? 'pending' : 'processing',
                    'line_items' => [],
                ], range(1, 100)), 200);
            }

            return Http::response([[
                'id' => 'keraat261120232653441',
                'status' => 'processing',
                'date_created' => '2026-11-20 23:26:53',
                'date_modified' => '2026-11-20 23:45:25',
                'date_paid' => '2026-11-20 23:45:24',
                'total' => '29.15',
                'line_items' => [],
            ]], 200);
        });

        $service = app(XShoppyOrderSyncService::class);
        $first = $service->syncStore($store);
        $this->assertSame(['created' => 100, 'updated' => 0, 'pages' => 2], $first);
        $second = $service->syncStore($store);
        $this->assertSame(['created' => 0, 'updated' => 100, 'pages' => 2], $second);
        $this->assertSame(100, FashionLogisticsOrder::query()->count());
        $this->assertFalse(FashionLogisticsOrder::query()->where('external_order_id', 'page-one-100')->exists());
        $order = FashionLogisticsOrder::query()->where('external_order_id', 'keraat261120232653441')->sole();
        $this->assertSame('2026-11-20 23:45:24', $order->paid_at?->format('Y-m-d H:i:s'));
        Http::assertSentCount(4);
        Http::assertNotSent(function ($request): bool {
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?: '', $query);

            return array_key_exists('status', $query);
        });
    }

    public function test_shopline_reads_to_the_current_cutoff_and_stores_china_payment_time(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-11-16 05:00:00', 'UTC'));
        $store = AssistantDomainStore::query()->create([
            'site_builder' => 'shopline',
            'shop_name' => 'shopline-test',
            'shopline_app_token' => 'token',
        ]);
        FashionLogisticsSyncState::query()->create([
            'assistant_domain_store_id' => $store->getKey(),
            'last_cursor_at' => '2026-11-10 02:31:52',
        ]);
        $payload = json_encode(['orders' => [[
            'id' => 'shopline-order-1',
            'name' => '1001',
            'status' => 'open',
            'financial_status' => 'paid',
            'currency' => 'USD',
            'current_total_price' => '37.98',
            'created_at' => '2026-11-09T21:44:40-05:00',
            'processed_at' => '2026-11-09T21:45:37-05:00',
            'updated_at' => '2026-11-09T21:45:39-05:00',
            'line_items' => [],
            'payment_details' => [['pay_seq' => 'long-payment-reference']],
        ]]], JSON_THROW_ON_ERROR);
        Http::fake(fn () => Http::response(str_replace('"long-payment-reference"', '23078392492633432208847254', $payload), 200));

        app(ShoplineOrderSyncService::class)->syncStore($store);

        Http::assertSent(function ($request): bool {
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?: '', $query);

            return ($query['updated_at_min'] ?? null) === '2026-11-10T02:26:52Z'
                && ($query['updated_at_max'] ?? null) === '2026-11-16T05:00:00Z';
        });
        $order = FashionLogisticsOrder::query()->where('source_platform', 'shopline')->sole();
        $this->assertSame('2026-11-10 10:45:37', $order->paid_at_utc?->format('Y-m-d H:i:s'));
        $this->assertSame('23078392492633432208847254', $order->source_payload['payment_details'][0]['pay_seq']);
    }

    public function test_shopline_resumes_a_partial_window_before_advancing_the_cursor(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-05 10:00:00', 'UTC'));
        $store = AssistantDomainStore::query()->create([
            'site_builder' => 'shopline', 'shop_name' => 'shopline-test', 'shopline_app_token' => 'token',
        ]);
        $state = FashionLogisticsSyncState::query()->create([
            'assistant_domain_store_id' => $store->getKey(),
            'last_cursor_at' => '2026-12-01 10:00:00',
        ]);
        Http::fakeSequence()
            ->push(['orders' => []], 200, ['Link' => '<https://shopline-test.myshopline.com/orders.json?page_info=next-token>; rel="next"'])
            ->push(['orders' => []], 200)
            ->push(['orders' => []], 200);

        $sync = app(ShoplineOrderSyncService::class);
        $this->assertFalse($sync->syncStore($store, pageLimit: 1)['complete']);
        $this->assertSame('partial', $state->refresh()->status);
        $this->assertSame('2026-12-01 10:00:00', $state->last_cursor_at->toDateTimeString());
        $this->travel(1)->minute();
        $this->assertTrue($sync->syncStore($store, pageLimit: 1)['complete']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'page_info=next-token'));
        $this->assertSame('2026-12-05 10:00:00', $state->refresh()->last_cursor_at->toDateTimeString());
        $this->assertTrue($sync->syncStore($store, pageLimit: 1)['complete']);
        $this->assertSame('2026-12-05 10:01:00', $state->refresh()->last_cursor_at->toDateTimeString());
    }

    public function test_shopline_replay_keeps_unchanged_order_items_and_ignores_older_payloads(): void
    {
        $store = AssistantDomainStore::query()->create([
            'site_builder' => 'shopline', 'shop_name' => 'shopline-test', 'shopline_app_token' => 'token',
        ]);
        $payload = [
            'id' => '1001', 'financial_status' => 'paid', 'updated_at' => '2026-12-05T10:00:00Z',
            'line_items' => [['id' => '1', 'name' => 'Product', 'quantity' => 1, 'price' => '12.99']],
        ];
        Http::fakeSequence()->push(['orders' => [$payload]])->push(['orders' => [$payload]])
            ->push(['orders' => [array_replace($payload, ['financial_status' => 'unpaid', 'updated_at' => '2026-12-05T09:00:00Z'])]]);
        $sync = app(ShoplineOrderSyncService::class);
        $this->assertSame(1, $sync->syncStore($store, allHistory: true)['created']);
        $order = FashionLogisticsOrder::query()->sole();
        $item = $order->items()->sole()->getKey();
        $this->assertSame(0, $sync->syncStore($store, allHistory: true)['updated']);
        $this->assertSame(0, $sync->syncStore($store, allHistory: true)['updated']);
        $this->assertSame('paid', $order->refresh()->payment_status);
        $this->assertSame($item, $order->items()->sole()->getKey());
    }
}
