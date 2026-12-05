<?php

namespace Tests\Feature;

use App\Jobs\SyncOperationStoreOrders;
use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\Portal;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Fashion\Http\Controllers\StoreController;
use App\Portals\Fashion\ManualStoreOrderSync;
use App\Models\FashionLogisticsSyncState;
use App\Portals\FashionLogistics\ShoplineSyncShards;
use App\Portals\FashionLogistics\XShoppyOrderSyncService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ManualStoreOrderSyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('assistant_domain_stores', function (Blueprint $table): void {
            $table->id();
            $table->string('site_builder');
            $table->string('shop_status');
            $table->string('shop_name')->default('fixture-shop');
            $table->string('shopline_app_token')->nullable();
            $table->string('xshoppy_api_key')->nullable();
            $table->string('xshoppy_password')->nullable();
            $table->string('project');
            $table->unsignedBigInteger('owner_user_id');
            $table->string('user_name')->default('');
        });
        Schema::create('fashion_logistics_sync_states', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('assistant_domain_store_id')->unique();
            $table->string('status')->nullable();
            $table->dateTime('last_started_at')->nullable();
            $table->dateTime('last_cursor_at')->nullable();
            $table->dateTime('last_succeeded_at')->nullable();
            $table->unsignedInteger('last_created_count')->default(0);
            $table->unsignedInteger('last_updated_count')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
        DB::table('assistant_domain_stores')->insert([
            'id' => 318,
            'site_builder' => 'shopline',
            'shop_status' => 'in_use',
            'shopline_app_token' => 'fixture-token',
            'project' => '爆款百货项目',
            'owner_user_id' => 10,
        ]);
    }

    public function test_shopline_lock_reports_busy_and_allows_retry_without_duplicate_requests(): void
    {
        Bus::fake();
        $store = AssistantDomainStore::query()->findOrFail(318);
        $progress = app(ManualStoreOrderSync::class);
        $lock = Cache::lock('fashion-logistics:shopline-store-sync:318', 60);
        $this->assertTrue($lock->get());
        $shards = app(ShoplineSyncShards::class);

        try {
            $this->assertTrue($progress->start($store)['active']);
            $firstRequest = $progress->shoplineRequests([318])[318]['id'];
            $this->assertTrue($progress->start($store)['active']);
            $this->assertSame($firstRequest, $progress->shoplineRequests([318])[318]['id']);
            Bus::assertNothingDispatched();
            $shards->run(318 % ShoplineSyncShards::count());
            $this->assertSame([
                'status' => 'failed',
                'active' => false,
                'message' => '当前店铺正在同步订单，请稍等后再试。',
            ], $progress->status(318));
        } finally {
            $lock->release();
        }

        Http::fake(['*' => Http::response(['orders' => []])]);
        $progress->start($store);
        $shards->run(318 % ShoplineSyncShards::count());
        Http::assertSent(fn ($request) => str_contains($request->url(), 'updated_at_min=2000-01-01'));
        $this->assertSame('同步完成，新增 0 单，更新 0 单。', $progress->statuses([$store])[318]['message']);
    }

    public function test_unsupported_and_unconfigured_stores_do_not_enqueue(): void
    {
        Bus::fake();
        $store = AssistantDomainStore::query()->findOrFail(318);
        $store->site_builder = 'shoplazza';
        $progress = app(ManualStoreOrderSync::class);
        $this->assertSame('暂不支持', $progress->start($store)['message']);

        $store->site_builder = 'shopline';
        $store->shopline_app_token = null;
        $this->assertSame('店铺未配置 API 凭据，请配置后重试。', $progress->start($store)['message']);
        Bus::assertNothingDispatched();
    }

    public function test_start_and_status_enforce_project_and_store_ownership(): void
    {
        Bus::fake();
        $store = AssistantDomainStore::query()->findOrFail(318);
        $progress = app(ManualStoreOrderSync::class);
        $entry = Mockery::mock(PortalEntryController::class);
        $controller = new StoreController($entry);
        $user = Mockery::mock(AdminUser::class)->makePartial();
        $user->shouldReceive('isAdministrator')->andReturn(false);
        $entry->shouldReceive('portalContext')->andReturnUsing(fn (Request $request) => [
            'portal' => new Portal(['code' => $request->route('operation_project')]),
            'user' => $user,
        ]);

        foreach (['baokuan-general' => 11, 'danbao-general' => 10] as $project => $userId) {
            $user->setRawAttributes(['id' => $userId, 'username' => 'operator', 'name' => 'Operator']);
            $request = Request::create("/{$project}/stores/318/order-sync");
            $route = new \Illuminate\Routing\Route('GET', "/{$project}/stores/{store}/order-sync", []);
            $route->defaults('operation_project', $project)->bind($request);
            $request->setRouteResolver(fn () => $route);

            foreach (['startOrderSync', 'orderSyncStatus'] as $method) {
                try {
                    $controller->{$method}($request, $store, $progress);
                    $this->fail('Expected the store scope to reject the request.');
                } catch (HttpException $error) {
                    $this->assertSame(403, $error->getStatusCode());
                }
            }
        }
        Bus::assertNothingDispatched();
    }

    public function test_database_queue_worker_consumes_manual_full_history_job(): void
    {
        Schema::create('jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        DB::table('assistant_domain_stores')->where('id', 318)->update([
            'site_builder' => 'xshoppy', 'xshoppy_api_key' => 'key', 'xshoppy_password' => 'password',
        ]);
        $sync = Mockery::mock(XShoppyOrderSyncService::class);
        $sync->shouldReceive('syncStore')->once()->withArgs(fn ($store, $days, $full, $all) => $store->getKey() === 318 && $full && $all)
            ->andReturn(['created' => 3, 'updated' => 2]);
        $this->instance(XShoppyOrderSyncService::class, $sync);

        $progress = app(ManualStoreOrderSync::class);
        $this->assertSame('queued', $progress->start(AssistantDomainStore::query()->findOrFail(318))['status']);
        $this->assertSame(1, DB::table('jobs')->where('queue', 'fashion-orders')->count());
        $this->artisan('queue:work', ['connection' => 'fashion_orders', '--queue' => 'fashion-orders', '--once' => true])
            ->assertExitCode(0);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame('同步完成，新增 3 单，更新 2 单。', $progress->status(318)['message']);
    }

    public function test_shard_prioritizes_manual_then_first_sync_and_skips_a_failure_until_due(): void
    {
        config(['fashion_logistics.shopline.shards' => 3, 'fashion_logistics.shopline.interval_minutes' => 10]);
        $this->freezeTime();
        foreach ([321 => 'ordinary', 324 => 'new', 325 => 'other-shard'] as $id => $handle) {
            DB::table('assistant_domain_stores')->insert([
                'id' => $id, 'site_builder' => 'shopline', 'shop_name' => $handle,
                'shop_status' => 'in_use', 'shopline_app_token' => 'token',
                'owner_user_id' => 10, 'project' => '爆款百货项目',
            ]);
        }
        FashionLogisticsSyncState::query()->create([
            'assistant_domain_store_id' => 321, 'last_started_at' => now()->subMinutes(15),
            'last_cursor_at' => now()->subMinutes(15),
        ]);
        Http::fake([
            'https://new.myshopline.com/*' => Http::response([], 429),
            '*' => Http::response(['orders' => []]),
        ]);
        app(ManualStoreOrderSync::class)->start(AssistantDomainStore::query()->findOrFail(318));
        $shards = app(ShoplineSyncShards::class);
        $shards->run(0);
        $shards->run(0);
        $this->assertSame(['fixture-shop', 'new', 'ordinary'], Http::recorded()->map(
            fn ($call) => explode('.', parse_url($call[0]->url(), PHP_URL_HOST))[0]
        )->all());
        $cards = $shards->snapshot();
        $this->assertSame(['idle', 'stale', 'stale'], array_column($cards, 'status'));
        $this->assertSame([0, 1, 0], array_column($cards, 'pending'));
        $this->assertSame('failed', FashionLogisticsSyncState::query()->where('assistant_domain_store_id', 324)->sole()->status);
        $this->travel(10)->minutes();
        $shards->run(0);
        $this->assertCount(2, Http::recorded(fn ($request) => str_contains($request->url(), 'new.myshopline.com')));
    }

    public function test_heartbeat_shows_the_current_manual_store_and_excludes_it_from_pending(): void
    {
        config(['fashion_logistics.shopline.shards' => 3]);
        $shards = app(ShoplineSyncShards::class);
        $progress = app(ManualStoreOrderSync::class);
        Cache::put(ShoplineSyncShards::PAUSE_KEY, true);
        $progress->start(AssistantDomainStore::query()->findOrFail(318));
        Http::fake(function () use ($shards) {
            $card = $shards->snapshot()[0];
            $this->assertSame('running', $card['status']);
            $this->assertSame('fixture-shop', $card['current']['handle']);
            $this->assertSame('manual', $card['current']['type']);
            $this->assertSame(0, $card['pending']);

            return Http::response(['orders' => []]);
        });
        $shards->run(0);

        $this->assertSame('success', $progress->status(318)['status']);
        $this->assertSame('paused', $shards->snapshot()[0]['status']);
    }
}
