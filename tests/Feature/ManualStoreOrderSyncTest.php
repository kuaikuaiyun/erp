<?php

namespace Tests\Feature;

use App\Jobs\SyncOperationStoreOrders;
use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\Portal;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Fashion\Http\Controllers\StoreController;
use App\Portals\Fashion\ManualStoreOrderSync;
use App\Portals\FashionLogistics\ShoplineOrderSyncService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
            $table->string('shopline_app_token')->nullable();
            $table->string('project');
            $table->unsignedBigInteger('owner_user_id');
            $table->string('user_name')->default('');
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

    public function test_shopline_lock_reports_busy_and_allows_retry_without_duplicate_jobs(): void
    {
        Bus::fake();
        $store = AssistantDomainStore::query()->findOrFail(318);
        $progress = app(ManualStoreOrderSync::class);
        $lock = Cache::lock('fashion-logistics:shopline-sync', 60);
        $this->assertTrue($lock->get());

        try {
            $this->assertTrue($progress->start($store)['active']);
            $this->assertTrue($progress->start($store)['active']);
            Bus::assertDispatchedTimes(SyncOperationStoreOrders::class, 1);
            $job = Bus::dispatched(SyncOperationStoreOrders::class)->first();
            $job->handle($progress);
            $this->assertSame([
                'status' => 'failed',
                'active' => false,
                'message' => '当前建站系统正在同步订单，请稍等后再试。',
            ], $progress->status(318));
        } finally {
            $lock->release();
        }

        $sync = Mockery::mock(ShoplineOrderSyncService::class);
        $sync->shouldReceive('syncAll')->once()->with(318, 60, true, true)
            ->andReturn(['success' => 1, 'created' => 2, 'updated' => 3]);
        $this->instance(ShoplineOrderSyncService::class, $sync);
        $progress->start($store);
        $job->handle($progress);
        Bus::dispatched(SyncOperationStoreOrders::class)->last()->handle($progress);
        $this->assertSame('同步完成，新增 2 单，更新 3 单。', $progress->statuses([$store])[318]['message']);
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
        $sync = Mockery::mock(ShoplineOrderSyncService::class);
        $sync->shouldReceive('syncAll')->once()->with(318, 60, true, true)
            ->andReturn(['success' => 1, 'created' => 3, 'updated' => 2]);
        $this->instance(ShoplineOrderSyncService::class, $sync);

        $progress = app(ManualStoreOrderSync::class);
        $this->assertSame('queued', $progress->start(AssistantDomainStore::query()->findOrFail(318))['status']);
        $this->assertSame(1, DB::table('jobs')->where('queue', 'fashion-orders')->count());
        $this->artisan('queue:work', ['connection' => 'fashion_orders', '--queue' => 'fashion-orders', '--once' => true])
            ->assertExitCode(0);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame('同步完成，新增 3 单，更新 2 单。', $progress->status(318)['message']);
    }
}
