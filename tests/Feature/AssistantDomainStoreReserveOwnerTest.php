<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\AssistantDomainStoreOwnerHistory;
use App\Models\Department;
use App\Models\LogisticsOrder;
use App\Models\Portal;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantDomainStoreHistoryService;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\AssistantStoreOwnerTimelineService;
use App\Portals\Assistant\Http\Controllers\DomainStoreController;
use App\Portals\Assistant\StoreOperations;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AssistantDomainStoreReserveOwnerTest extends TestCase
{
    private DomainStoreController $controller;
    private AdminUser $actor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'admin.database.connection' => null]);
        app('db')->purge('sqlite');
        app()->setLocale('zh-CN');
        Schema::create('assistant_domain_stores', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('owner_user_id')->nullable();
            $t->unsignedBigInteger('owner_operation_department_id')->nullable();
            $t->unsignedBigInteger('owner_department_id')->nullable();
            $t->timestamps();
        });
        Schema::create('admin_roles', function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->string('slug');
            $t->unsignedBigInteger('parent_id')->nullable(); $t->integer('sort')->default(0); $t->timestamps();
        });
        Schema::create('admin_users', function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->string('username'); $t->integer('status')->default(1); $t->timestamps();
        });
        Schema::create('admin_role_users', function (Blueprint $t): void {
            $t->unsignedBigInteger('role_id'); $t->unsignedBigInteger('user_id');
            $t->string('position')->default('member'); $t->string('position_slot')->nullable();
            $t->boolean('is_primary')->default(true); $t->timestamps();
        });
        Schema::create('assistant_dept_operation_scopes', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('assistant_department_id'); $t->unsignedBigInteger('operation_department_id'); $t->timestamps();
        });
        Schema::create('assistant_domain_store_owner_histories', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('assistant_domain_store_id');
            $t->unsignedBigInteger('owner_user_id')->nullable(); $t->string('owner_name_snapshot')->nullable();
            $t->unsignedBigInteger('operation_department_id')->nullable(); $t->string('operation_department_name_snapshot')->nullable();
            $t->string('event'); $t->dateTime('effective_from'); $t->dateTime('effective_to')->nullable();
            $t->unsignedBigInteger('actor_id')->nullable(); $t->string('actor_name_snapshot')->nullable(); $t->timestamps();
        });
        Schema::create('logistics_orders', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('assistant_domain_store_id'); $t->dateTime('order_created_at');
            $t->unsignedBigInteger('assigned_owner_user_id')->nullable(); $t->string('assigned_owner_name')->nullable();
            $t->dateTime('owner_assignment_effective_from')->nullable(); $t->dateTime('owner_assignment_resolved_at')->nullable(); $t->timestamps();
        });
        $authorization = $this->mock(AssistantPortalAuthorizationService::class);
        $authorization->shouldReceive('canAssignStoreOwners')->andReturn(true)->byDefault();
        $authorization->shouldReceive('canManageAllDomainStores')->andReturn(true)->byDefault();
        $this->controller = app(DomainStoreController::class);
        $this->actor = new AdminUser(['name' => 'Assistant', 'username' => 'assistant']);
        $this->actor->id = 100;
    }

    private function invoke(string $method, mixed ...$args): mixed
    {
        return (new \ReflectionMethod($this->controller, $method))->invoke($this->controller, ...$args);
    }

    public function test_explicit_reserve_persists_null_ids_and_null_history_without_changing_access_owner(): void
    {
        $request = Request::create('/', 'POST', ['operation_department_id' => 'reserve']);
        $owner = $this->invoke('ownerAssignmentForRequest', $request, $this->actor);
        $department = $this->invoke('ownerOperationDepartmentIdForRequest', $request, null, $owner);
        $store = AssistantDomainStore::create(['owner_user_id' => $owner, 'owner_operation_department_id' => $department, 'owner_department_id' => 5]);
        $history = app(AssistantStoreOwnerTimelineService::class)->ensureBaseline($store, $this->actor);
        self::assertNull($store->fresh()->owner_user_id);
        self::assertNull($store->fresh()->owner_operation_department_id);
        self::assertSame(5, (int) $store->fresh()->owner_department_id);
        self::assertNull($history->owner_user_id);
        self::assertNull($history->operation_department_id);
    }

    public function test_empty_or_partial_assignment_still_fails_without_selecting_reserve(): void
    {
        foreach ([[], ['operation_department_id' => 22], ['owner_user_id' => 9], ['operation_department_id' => '', 'owner_user_id' => '']] as $input) {
            try {
                $this->invoke('ownerAssignmentForRequest', Request::create('/', 'POST', $input), $this->actor);
                self::fail('An explicit Reserve selection or complete real assignment is required.');
            } catch (ValidationException $e) {
                self::assertNotEmpty($e->errors());
            }
        }
    }

    public function test_reserve_rejects_a_real_owner_in_the_same_request(): void
    {
        $this->expectException(ValidationException::class);
        $this->invoke('ownerAssignmentForRequest', Request::create('/', 'POST', [
            'operation_department_id' => 'reserve', 'owner_user_id' => 9,
        ]), $this->actor);
    }

    public function test_editing_a_reserve_store_displays_its_current_effective_time(): void
    {
        $store = AssistantDomainStore::create(['owner_user_id' => null, 'owner_operation_department_id' => null]);
        app(AssistantStoreOwnerTimelineService::class)->ensureBaseline($store, $this->actor, Carbon::parse('2026-01-01'));
        $form = $this->invoke('ownerAssignmentFormData', $this->actor, $store);
        self::assertTrue($form['ownerIsReserve']);
        self::assertTrue($form['legacyUnassigned']);
        self::assertNull($form['storedOwnerDepartmentValue']);
        $edit = Request::create('/', 'PUT', ['operation_department_id' => '', 'remark' => 'note']);
        self::assertNull($this->invoke('ownerAssignmentForRequest', $edit, $this->actor, $store));
        self::assertNull($form['ownerOperationDepartmentId']);
        self::assertNull($form['ownerUserId']);
        self::assertSame('2026-01-01T08:00', $form['ownerEffectiveAt']);
        self::assertFalse($form['ownershipChanged']);
        $new = $this->invoke('ownerAssignmentFormData', $this->actor);
        self::assertFalse($new['ownerIsReserve']);
        self::assertFalse($new['legacyUnassigned']);
    }

    public function test_single_editor_rejects_the_retired_reserve_option(): void
    {
        foreach ([null, new AssistantDomainStore(['owner_user_id' => 9])] as $store) {
            try {
                $this->invoke('validatedData', Request::create('/', 'POST', ['operation_department_id' => 'reserve']), $store);
                self::fail('The single editor should reject the reserve option.');
            } catch (ValidationException $error) {
                self::assertArrayHasKey('operation_department_id', $error->errors());
            }
        }
    }

    public function test_filling_a_real_owner_keeps_earlier_orders_in_reserve_and_allows_return_to_reserve(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-19 10:00:00', 'UTC'));
        try {
            $department = Department::create(['name' => 'Operations', 'slug' => 'dept-000022']);
            $owner = AdminUser::create(['name' => 'Operator', 'username' => 'operator', 'status' => 1]);
            \Illuminate\Support\Facades\DB::table('admin_role_users')->insert(['role_id' => $department->id, 'user_id' => $owner->id]);
            \Illuminate\Support\Facades\DB::table('assistant_dept_operation_scopes')->insert(['assistant_department_id' => 5, 'operation_department_id' => $department->id]);
            $request = Request::create('/', 'POST', ['operation_department_id' => $department->id, 'owner_user_id' => $owner->id]);
            self::assertSame($owner->id, $this->invoke('ownerAssignmentForRequest', $request, $this->actor));
            $store = AssistantDomainStore::create(['owner_user_id' => null, 'owner_operation_department_id' => null]);
            $timeline = app(AssistantStoreOwnerTimelineService::class);
            $timeline->ensureBaseline($store, $this->actor, Carbon::parse('2026-11-19 08:00:00', 'UTC'));
            $early = LogisticsOrder::create(['assistant_domain_store_id' => $store->id, 'order_created_at' => '2026-11-19 09:00:00']);
            $later = LogisticsOrder::create(['assistant_domain_store_id' => $store->id, 'order_created_at' => '2026-11-19 10:30:00']);
            $timeline->assign($store, $owner, $department, now(), $this->actor);
            self::assertNull($early->fresh()->assigned_owner_user_id);
            self::assertSame($owner->id, (int) $later->fresh()->assigned_owner_user_id);
            self::assertSame($owner->id, (int) $store->fresh()->owner_user_id);
            $reserve = Request::create('/', 'POST', ['operation_department_id' => 'reserve']);
            self::assertNull($this->invoke('ownerAssignmentForRequest', $reserve, $this->actor, $store));
            self::assertNull($this->invoke('ownerOperationDepartmentIdForRequest', $reserve, $store, null));
            Carbon::setTestNow(Carbon::parse('2026-11-19 11:00:00', 'UTC'));
            $timeline->assign($store, null, null, now(), $this->actor);
            self::assertNull($store->fresh()->owner_user_id);
            self::assertNull($store->fresh()->owner_operation_department_id);
            self::assertSame($owner->id, (int) $later->fresh()->assigned_owner_user_id);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_reserve_does_not_allow_an_unauthorized_user_to_clear_an_existing_owner(): void
    {
        app(AssistantPortalAuthorizationService::class)->shouldReceive('canAssignStoreOwners')->andReturn(false);
        $store = new AssistantDomainStore(['owner_user_id' => 9, 'owner_operation_department_id' => 22]);
        $request = Request::create('/', 'POST', ['operation_department_id' => 'reserve']);
        self::assertSame(9, $this->invoke('ownerAssignmentForRequest', $request, $this->actor, $store));
        self::assertSame(22, $this->invoke('ownerOperationDepartmentIdForRequest', $request, $store, 9));
    }

    public function test_new_store_ignores_client_supplied_check_and_purchase_results(): void
    {
        Schema::table('assistant_domain_stores', function (Blueprint $table): void {
            $table->string('shop_name');
            $table->string('domain');
        });
        $input = [
            'shop_name' => 'Demo', 'domain' => 'demo.example', 'site_builder' => 'nbc', 'shop_login_url' => 'admin.example.com',
            'domain_expires_at' => '2027-01-01', 'email_bound' => '0', 'project' => 'Test',
            'shop_status' => AssistantDomainStore::SHOP_STATUS_IN_USE,
        ];
        foreach ([$input, $input + ['domain_check_status' => 'normal', 'email_purchased' => '1']] as $values) {
            $validated = $this->invoke('validatedData', Request::create('/', 'POST', $values));
            self::assertSame(AssistantDomainStore::DOMAIN_CHECK_NOT_CHECKED, $validated['domain_check_status']);
            self::assertFalse($validated['email_purchased']);
        }
    }

    public function test_only_the_v1_mapping_action_records_team_changes(): void
    {
        Schema::table('admin_users', fn (Blueprint $t) => $t->unsignedBigInteger('company_id')->nullable());
        Schema::table('assistant_domain_stores', function (Blueprint $t): void {
            foreach (['shop_name', 'domain', 'team', 'region', 'project'] as $field) $t->string($field)->nullable();
        });
        Schema::create('assistant_store_team_regions', function (Blueprint $t): void {
            $t->string('team')->primary();
            $t->string('region');
        });
        Schema::create('assistant_store_team_company_mappings', function (Blueprint $t): void {
            $t->unsignedBigInteger('company_id')->primary();
            $t->string('team');
        });
        (require database_path('migrations/2026_12_21_000001_create_store_operation_histories.php'))->up();
        $this->mock(AssistantDomainStoreHistoryService::class)->shouldReceive('recordUpdated')->twice();
        $owner = AdminUser::create(['name' => 'Owner', 'username' => 'owner']);
        $owner->forceFill(['company_id' => 10])->save();
        $department = Department::create(['name' => 'Operations', 'slug' => 'dept-000022']);
        $store = AssistantDomainStore::create(['owner_user_id' => $owner->id, 'owner_operation_department_id' => $department->id,
            'shop_name' => 'A', 'domain' => 'a.test', 'team' => ['Old']]);
        $ops = app(\App\Portals\Assistant\StoreOperations::class);
        $ops->baseline($store, now()->subDay());
        $teams = app(\App\Portals\Assistant\AssistantStoreTeamService::class);
        $store->getConnection()->table('assistant_store_team_company_mappings')->insert(['team' => 'New', 'company_id' => 10]);
        $teams->syncForAccounts([$owner->id], 10, $this->actor);
        self::assertSame(['New'], $store->fresh()->team);
        self::assertSame(1, $ops->rows($store)->count());

        $revision = $teams->revision($teams->mappings(), 'New', [10], 'xiamen', null);
        $teams->replaceTeam('New', [10], $revision, $this->actor, 'xiamen');
        self::assertSame(2, $ops->rows($store)->count());
        self::assertSame('xiamen', $ops->rows($store)->get()->last()->region);
    }

    private function operationFixture(): array
    {
        Schema::table('assistant_domain_stores', function (Blueprint $t): void {
            foreach (['shop_name', 'domain', 'project', 'shop_status', 'domain_check_status', 'remark', 'erp', 'last_operator_name', 'team', 'region'] as $column) {
                $t->string($column)->nullable();
            }
            $t->boolean('email_bound')->default(false);
            $t->boolean('email_purchased')->default(false);
            $t->string('domain_check_root')->nullable();
            $t->timestamp('domain_checked_at')->nullable();
            $t->unsignedSmallInteger('domain_check_http_status')->nullable();
            $t->string('domain_check_message')->nullable();
            $t->unsignedBigInteger('last_operator_id')->nullable();
        });
        Schema::create('assistant_domain_store_department_accesses', function (Blueprint $t): void {
            $t->unsignedBigInteger('domain_store_id');
            $t->unsignedBigInteger('department_id');
            $t->timestamps();
        });
        $authorization = app(AssistantPortalAuthorizationService::class);
        $authorization->shouldReceive('assertAssistantPortal')->andReturnNull();
        $authorization->shouldReceive('assistantChildDepartments')->andReturn(collect());
        $authorization->shouldReceive('isAssistantDepartmentMember')->andReturn(false);
        $authorization->shouldReceive('canManageQuickOptions')->andReturn(true);
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')
            ->andReturn(['portal' => new Portal(['code' => 'zhuli']), 'user' => $this->actor]);
        $department = Department::create(['name' => 'Operations', 'slug' => 'dept-000022']);
        $original = AdminUser::create(['name' => 'Original', 'username' => 'original']);
        $replacement = AdminUser::create(['name' => 'Replacement', 'username' => 'replacement']);
        $replacement->forceFill(['status' => AdminUser::STATUS_BANNED])->save();
        \Illuminate\Support\Facades\DB::table('admin_role_users')->insert(['role_id' => $department->id, 'user_id' => $replacement->id]);
        \Illuminate\Support\Facades\DB::table('assistant_dept_operation_scopes')->insert(['assistant_department_id' => 5, 'operation_department_id' => $department->id]);
        $store = AssistantDomainStore::create(['owner_user_id' => $original->id, 'owner_operation_department_id' => $department->id]);
        $this->travelTo(Carbon::parse('2026-12-21 04:00:00', 'UTC'));
        (require database_path('migrations/2026_12_21_000001_create_store_operation_histories.php'))->up();
        $store->forceFill(['shop_name' => 'Demo', 'domain' => 'now.test', 'team' => ['A'],
            'project' => 'Demo', 'region' => 'xiamen'])->save();
        $legacy = app(AssistantStoreOwnerTimelineService::class)->ensureBaseline($store, $this->actor, now()->subMonth());
        return [$store, $department, $original, $replacement, $legacy];
    }

    public function test_batch_preview_and_confirmation_check_the_resulting_builder_and_login_for_each_store(): void
    {
        [$first] = $this->operationFixture();
        Schema::table('assistant_domain_stores', function (Blueprint $table): void {
            $table->string('site_builder')->nullable();
            $table->string('shop_login_url')->nullable();
        });
        $first->forceFill(['site_builder' => 'nbc', 'shop_login_url' => 'demo.example/admin'])->save();
        $second = AssistantDomainStore::create(['shop_name' => 'Second', 'domain' => 'second.test', 'site_builder' => '店匠']);
        $this->mock(AssistantDomainStoreHistoryService::class)->shouldReceive('recordUpdated')->once();
        $controller = app(DomainStoreController::class);
        $send = fn ($data) => $controller->updateBatch(Request::create('/', 'POST', $data +
            ['review' => 'preview', 'selected_ids' => [$first->id]], [], [], ['HTTP_ACCEPT' => 'application/json']))->getData(true);
        $both = ['fields' => ['site_builder'], 'values' => ['site_builder' => 'shopify'],
            'selected_ids' => [$first->id, $second->id]];
        $preview = $send($both);
        self::assertNull($preview['confirmation']);
        self::assertNull($preview['rows'][0]['error']);
        self::assertSame(__('assistant.domain_stores.validation.login_url_required'), $preview['rows'][1]['error']);
        try {
            $send(['review' => 'save', 'confirmation' => 'forged'] + $both);
            self::fail('An incomplete batch cannot be saved');
        } catch (\Illuminate\Validation\ValidationException $error) {
            self::assertArrayHasKey('confirmation', $error->errors());
        }
        self::assertSame('nbc', $first->fresh()->site_builder);
        self::assertSame('店匠', $second->fresh()->site_builder);
        $clear = ['fields' => ['shop_login_url'], 'clear' => ['shop_login_url']];
        self::assertNull($send($clear)['confirmation']);
        self::assertNotNull($send(['fields' => ['shop_login_url', 'site_builder'],
            'values' => ['site_builder' => '店匠']] + $clear)['confirmation']);
        $second->forceFill(['site_builder' => 'shopyy'])->save();
        self::assertNull($send(['selected_ids' => [$second->id], 'fields' => ['remark'], 'values' => ['remark' => 'example']])['confirmation']);
        $fix = ['selected_ids' => [$second->id], 'fields' => ['shop_login_url'], 'values' => ['shop_login_url' => 'admin.second.test']];
        $ok = $send($fix);
        self::assertNotNull($ok['confirmation']);
        $saved = $send(['confirmation' => $ok['confirmation'], 'review' => 'save'] + $fix);
        self::assertSame(1, $saved['updated_count']);
        self::assertSame('admin.second.test', $second->fresh()->shop_login_url);
    }

    public function test_batch_review_blocks_a_mixed_conflict_and_requires_explicit_clear(): void
    {
        [$first] = $this->operationFixture();
        $second = AssistantDomainStore::create(['shop_name' => 'Second', 'domain' => 'second.test', 'project' => 'Demo']);
        $first->forceFill(['remark' => 'old'])->save();
        $ops = app(\App\Portals\Assistant\StoreOperations::class);
        $ops->baseline($first, now()->subDays(5), $this->actor);
        $ops->baseline($second, now()->subDay(), $this->actor);
        $this->mock(AssistantDomainStoreHistoryService::class)->shouldReceive('recordUpdated')->once();
        $controller = app(DomainStoreController::class);
        $send = fn ($params) => $controller->updateBatch(Request::create('/', 'POST', $params +
            ['selected_ids' => [$first->id, $second->id]], [], [], ['HTTP_ACCEPT' => 'application/json']))->getData(true);
        $blocked = $send(['review' => 'preview', 'fields' => ['project'], 'values' => ['project' => 'Next'],
            'operation_effective_at' => '2026-12-19T12:00']);
        self::assertNull($blocked['confirmation']);
        self::assertNull($blocked['rows'][0]['error']);
        self::assertNotEmpty($blocked['rows'][1]['error']);
        self::assertSame('Demo', $first->fresh()->project);
        self::assertSame('Demo', $second->fresh()->project);
        try {
            $send(['review' => 'preview', 'fields' => ['remark'], 'values' => ['remark' => '']]);
            self::fail('Blank input must not clear data');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertArrayHasKey('values.remark', $e->errors());
        }
        $clear = ['fields' => ['remark'], 'clear' => ['remark']];
        $preview = $send(['review' => 'preview'] + $clear);
        self::assertSame('old', $first->fresh()->remark);
        self::assertFalse($preview['rows'][0]['timeline']);
        self::assertSame([], $preview['rows'][1]['changes']);
        $result = $send(['confirmation' => $preview['confirmation']] + $clear);
        self::assertSame(1, $result['updated_count']);
        self::assertNull($first->fresh()->remark);
        self::assertSame(1, $ops->rows($first)->count());
        self::assertSame(1, $ops->rows($second)->count());
    }

    public function test_batch_reviews_are_read_only_and_stale_confirmation_is_rejected(): void
    {
        [$store, $dept, $original, $replacement] = $this->operationFixture();
        $this->mock(AssistantDomainStoreHistoryService::class)->shouldReceive('recordUpdated')->twice();
        Schema::create('assistant_store_team_regions', function (Blueprint $table) {
            $table->string('team');
            $table->string('region');
        });
        $ops = app(\App\Portals\Assistant\StoreOperations::class);
        $ops->baseline($store, now()->subDays(5), $this->actor);
        $controller = app(DomainStoreController::class);
        $send = fn ($method, $params) => $controller->$method(Request::create('/', 'POST', $params, [], [],
            ['HTTP_ACCEPT' => 'application/json']))->getData(true);
        $params = ['selected_ids' => [$store->id], 'fields' => ['project'], 'values' => ['project' => 'Next'],
            'operation_effective_at' => '2026-12-19T12:00'];
        $blocked = $send('updateBatch', ['review' => 'preview', 'operation_effective_at' => '2026-12-01T12:00'] + $params);
        self::assertNull($blocked['confirmation']);
        $review = $send('updateBatch', ['review' => 'preview'] + $params);
        self::assertTrue($review['rows'][0]['timeline']);
        self::assertSame('Demo', $store->fresh()->project);
        self::assertCount(1, $ops->rows($store)->get());
        $store->forceFill(['remark' => 'changed elsewhere'])->save();
        try {
            $send('updateBatch', ['confirmation' => $review['confirmation']] + $params);
            self::fail('Accepted a stale review');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertArrayHasKey('confirmation', $e->errors());
        }
        $review = $send('updateBatch', ['review' => 'preview'] + $params);
        $send('updateBatch', ['confirmation' => $review['confirmation']] + $params);
        self::assertSame('Next', $store->fresh()->project);
        self::assertCount(2, $ops->rows($store)->get());
        $assign = ['selected_ids' => [$store->id], 'owner_effective_at' => '2026-12-20T12:00',
            'operation_department_id' => $dept->id, 'owner_user_id' => $replacement->id];
        $order = LogisticsOrder::create(['assistant_domain_store_id' => $store->id, 'order_created_at' => '2026-12-21 01:00:00']);
        $preview = $send('assignOwnerBatch', ['review' => 'preview'] + $assign);
        self::assertSame(1, $preview['rows'][0]['orders']);
        self::assertSame($original->id, $store->fresh()->owner_user_id);
        self::assertNull($order->fresh()->assigned_owner_user_id);
        $send('assignOwnerBatch', ['confirmation' => $preview['confirmation']] + $assign);
        self::assertSame($replacement->id, $store->fresh()->owner_user_id);
        self::assertSame($replacement->id, $order->fresh()->assigned_owner_user_id);
        self::assertCount(3, $ops->rows($store)->get());
    }

    public function test_operation_baseline_preview_backfill_edit_and_stale_submission(): void
    {
        [$store, $department, $original, $replacement, $legacy] = $this->operationFixture();
        $order = LogisticsOrder::create(['assistant_domain_store_id' => $store->id, 'order_created_at' => '2026-12-10 09:30:00']);
        $order->forceFill(['assigned_owner_user_id' => $original->id, 'assigned_owner_name' => $original->name])->save();
        $store->refresh();
        $order->refresh();
        $legacy->refresh();
        $unchanged = function () use ($store, $legacy, $order) {
            self::assertSame($store->getRawOriginal(), $store->fresh()->getRawOriginal());
            self::assertSame(1, $store->ownerHistories()->count());
            self::assertSame($legacy->getRawOriginal(), $legacy->fresh()->getRawOriginal());
            self::assertSame($order->getRawOriginal(), $order->fresh()->getRawOriginal());
        };
        $this->mock(AssistantDomainStoreHistoryService::class)->shouldReceive('recordUpdated')->times(5);
        $ops = app(\App\Portals\Assistant\StoreOperations::class);
        $this->artisan('assistant:initialize-store-operations')->assertSuccessful();
        self::assertCount(0, $ops->rows($store)->get());
        $this->artisan('assistant:initialize-store-operations', ['--apply' => true])->assertSuccessful();
        $this->artisan('assistant:initialize-store-operations', ['--apply' => true])->assertSuccessful();
        $ops->record($store, null, $this->actor, 'edited');
        self::assertCount(1, $ops->rows($store)->get());
        $initial = $ops->rows($store)->first();
        self::assertSame('2026-12-21 04:00:00', $initial->effective_from->toDateTimeString());
        $controller = app(DomainStoreController::class);
        $send = fn ($params) => $controller->saveOperation(Request::create('/', 'POST', $params), $store, $ops)->getData(true);
        $version = fn () => $ops->version($ops->rows($store)->get());
        $values = [
            'version' => $version(), 'shop_name' => 'Demo', 'domain' => 'old.test', 'project' => 'Earlier',
            'operation_department_id' => $department->id, 'owner_user_id' => $replacement->id,
            'team' => ['Past'], 'region' => 'xian', 'effective_from' => '2026-12-01T08:00:00', 'reason' => 'handover',
        ];
        Schema::create('assistant_store_team_regions', function (Blueprint $t): void {
            $t->string('team'); $t->string('region');
        });
        \Illuminate\Support\Facades\DB::table('assistant_store_team_regions')->insert(['team' => 'A', 'region' => 'xiamen']);
        // An inserted period with another owner must obtain A from configuration, not the current store.
        (require database_path('migrations/2026_12_07_000001_create_assistant_store_team_department_mappings.php'))->up();
        DB::table('assistant_store_team_department_mappings')->insert(['operation_department_id' => $department->id, 'team' => 'A']);
        $preview = $send($values);
        self::assertSame(['A'], $preview['result']['team']);
        self::assertSame('xiamen', $preview['result']['region']);
        self::assertSame('2026-12-21 12:00:00', $preview['until']);
        self::assertSame(1, $ops->rows($store)->count());
        $post = $values + ['confirmation' => $preview['confirmation']];
        $send($post);
        self::assertSame('now.test', $store->fresh()->domain);
        self::assertSame($original->id, $store->fresh()->owner_user_id);
        $first = $ops->rows($store)->first();
        self::assertTrue($first->effective_to->eq($initial->effective_from));
        self::assertSame($replacement->id, $first->owner_user_id);
        $unchanged();

        foreach ([$post, ['version' => $version()] + $values,
            ['version' => $version(), 'id' => $first->id, 'effective_from' => '2026-12-21T12:00:00'] + $values,
            ['version' => $version(), 'effective_from' => '2027-01-01T00:00:00'] + $values] as $invalid) {
            try {
                $send($invalid);
                self::fail('Invalid history accepted');
            } catch (ValidationException $e) {
                self::assertArrayHasKey('owner_effective_at', $e->errors());
            }
        }
        Schema::create('assistant_store_team_company_mappings', function (Blueprint $t): void {
            $t->string('team'); $t->unsignedBigInteger('company_id');
        });
        Schema::table('admin_users', fn (Blueprint $t) => $t->unsignedBigInteger('company_id')->nullable());
        $replacement->forceFill(['company_id' => 88])->save();
        \Illuminate\Support\Facades\DB::table('assistant_store_team_company_mappings')->insert(['team' => 'B', 'company_id' => 88]);
        \Illuminate\Support\Facades\DB::table('assistant_store_team_regions')->insert(['team' => 'B', 'region' => 'xian']);
        $edit = ['id' => $first->id, 'version' => $version(), 'domain' => 'corrected.test',
            'effective_from' => '2026-12-02T00:00:00'] + $values;
        $send($edit + ['confirmation' => $send($edit)['confirmation']]);
        self::assertSame('old.test', $first->fresh()->revisions[0]['domain']);
        self::assertSame(['B'], $first->fresh()->team);
        self::assertSame('xian', $first->fresh()->region);
        self::assertSame('corrected.test', $first->fresh()->domain);
        self::assertSame('2026-12-01 16:00:00', $first->fresh()->effective_from->toDateTimeString());
        $unchanged();
        self::assertSame(2, $ops->rows($store)->count());
        $this->travel(1)->hours();
        $middle = ['effective_from' => '2026-12-14T02:00:00', 'version' => $version(),
            'domain' => 'middle.test'] + $values;
        self::assertSame(['B'], $send($middle)['result']['team']);
        self::assertSame('xian', $send($middle)['result']['region']);
        $send($middle + ['confirmation' => $send($middle)['confirmation']]);
        self::assertSame('2026-12-13 18:00:00', $first->fresh()->effective_to->toDateTimeString());
        $unchanged();
        self::assertSame('now.test', $store->fresh()->domain);
        self::assertSame('2026-12-21 04:00:00', $first->fresh()->updated_at->toDateTimeString());

        Schema::create('assistant_domain_store_quick_options', function (Blueprint $t): void {
            $t->string('field'); $t->string('value');
        });
        $response = $controller->operations(Request::create('/'), $store, $ops)->getData(true);
        self::assertSame('now.test', $response['rows'][0]['domain']);
        self::assertSame($version(), $response['version']);
        $current = ['id' => $initial->id, 'version' => $version(), 'owner_user_id' => $original->id,
            'effective_from' => '2026-12-21T12:00:00', 'domain' => 'new.test'] + $values;
        $result = $send($current);
        self::assertNull($result['ownership']);
        self::assertSame('now.test', $result['current']['domain']);
        $unchanged();
        self::assertTrue($send($current + ['confirmation' => $result['confirmation']])['current']);
        self::assertSame('new.test', $store->fresh()->domain);
        self::assertSame('new.test', $initial->fresh()->domain);
        self::assertSame('Earlier', $store->fresh()->project);
        self::assertSame(['A'], $initial->fresh()->team);
        self::assertSame('xiamen', $initial->fresh()->region);
        self::assertSame($legacy->getRawOriginal(), $legacy->fresh()->getRawOriginal());
        self::assertSame($order->getRawOriginal(), $order->fresh()->getRawOriginal());

        $early = LogisticsOrder::create(['assistant_domain_store_id' => $store->id, 'order_created_at' => '2026-12-21 04:00:00']);
        $late = LogisticsOrder::create(['assistant_domain_store_id' => $store->id, 'order_created_at' => '2026-12-21 04:10:00']);
        $handover = ['version' => $version(), 'owner_user_id' => $replacement->id] + $current;
        $result = $send($handover);
        self::assertSame('assign', $result['ownership']['action']);
        self::assertSame(2, $result['ownership']['count']);
        self::assertSame($original->id, $store->fresh()->owner_user_id);
        self::assertNull($early->fresh()->assigned_owner_user_id);
        $send($handover + ['confirmation' => $result['confirmation']]);
        self::assertSame($replacement->id, $store->fresh()->owner_user_id);
        self::assertSame($replacement->id, $early->fresh()->assigned_owner_user_id);
        self::assertSame($replacement->id, $late->fresh()->assigned_owner_user_id);
        self::assertSame(2, $store->ownerHistories()->count());

        $move = ['version' => $version(), 'effective_from' => '2026-12-21T12:10:00'] + $handover;
        $result = $send($move);
        self::assertSame('move', $result['ownership']['action']);
        self::assertSame('2026-12-21 12:00:00', $result['ownership']['from']);
        $send($move + ['confirmation' => $result['confirmation']]);
        self::assertSame('2026-12-21 04:10:00', $legacy->fresh()->effective_to->toDateTimeString());
        self::assertSame($original->id, $early->fresh()->assigned_owner_user_id);
        self::assertSame($replacement->id, $late->fresh()->assigned_owner_user_id);
        self::assertSame($order->getRawOriginal(), $order->fresh()->getRawOriginal());

        \Illuminate\Support\Facades\DB::table('admin_role_users')->insert(['role_id' => $department->id, 'user_id' => $original->id]);
        $correct = ['version' => $version(), 'owner_user_id' => $original->id] + $move;
        $result = $send($correct);
        self::assertSame('correct', $result['ownership']['action']);
        $send($correct + ['confirmation' => $result['confirmation']]);
        self::assertSame(2, $store->ownerHistories()->count());
        self::assertSame($original->id, $late->fresh()->assigned_owner_user_id);
        self::assertSame($original->id, $initial->fresh()->owner_user_id);
        self::assertSame($original->id, $store->fresh()->owner_user_id);
        $new = ['version' => $version(), 'effective_from' => '2026-12-21T12:30:00',
            'domain' => 'another.test', 'owner_user_id' => $original->id] + $values;
        $result = $send($new);
        self::assertNull($result['ownership']);
        self::assertSame('new.test', $store->fresh()->domain);
        $send($new + ['confirmation' => $result['confirmation']]);
        $store->refresh();
        self::assertSame('another.test', $store->domain);
        self::assertSame(4, $ops->rows($store)->count());
        self::assertSame('2026-12-21 04:30:00', $initial->fresh()->effective_to->toDateTimeString());
        self::assertSame(2, $store->ownerHistories()->count());
        $this->expectException(ValidationException::class);
        $store->project = 'New';
        $ops->record($store, null, $this->actor, 'edited');
    }

    private function locationFixture(bool $manual): array
    {
        [$store, $dept, $owner] = $this->operationFixture();
        Schema::table('admin_users', fn (Blueprint $t) => $t->unsignedBigInteger('company_id')->nullable());
        Schema::create('assistant_domain_store_quick_options', function (Blueprint $t) {
            $t->string('field'); $t->string('value');
        });
        Schema::create('assistant_store_team_company_mappings', function (Blueprint $t) {
            $t->unsignedBigInteger('company_id'); $t->string('team');
        });
        Schema::create('assistant_store_team_regions', function (Blueprint $t) {
            $t->string('team'); $t->string('region');
        });
        DB::table('assistant_store_team_regions')->insert([
            ['team' => 'ZZ', 'region' => 'zhengzhou'],
            ['team' => 'XA', 'region' => 'xian'],
            ['team' => 'SZ', 'region' => 'shenzhen'],
        ]);
        if ($manual) {
            $dept->update(['name' => '刷单备用部门']);
        } else {
            $owner->forceFill(['company_id' => 42])->save();
            DB::table('assistant_store_team_company_mappings')->insert(['company_id' => 42, 'team' => 'ZZ']);
        }

        $ops = app(StoreOperations::class);
        $past = clone $store;
        $past->team = $manual ? ['XA'] : [];
        $past->region = null;
        $ops->baseline($past, now()->subDays(5), $this->actor);
        $ops->record($store, now()->subDay(), $this->actor, 'edited');
        $controller = app(DomainStoreController::class);
        $read = fn () => $controller->operations(Request::create('/'), $store, $ops)->getData(true);
        $send = fn ($data) => $controller->saveOperation(Request::create('/', 'POST', $data), $store, $ops)->getData(true);
        $history = $read();
        $row = $history['rows'][1];
        $input = [
            'version' => $history['version'], 'id' => $row['id'], 'effective_from' => $row['from'],
            'shop_name' => $row['shop_name'], 'domain' => $row['domain'], 'project' => $row['project'],
            'owner_user_id' => $owner->id, 'operation_department_id' => $dept->id,
            'team' => ['forged'], 'region' => 'shenzhen', 'reason' => 'correction',
        ];
        return [$store, $read, $send, $input];
    }

    public function test_operation_editor_fills_missing_location_and_keeps_history_isolated(): void
    {
        [$store, $read, $send, $input] = $this->locationFixture(false);
        $before = $store->fresh()->getRawOriginal();
        $history = $read();
        $id = $input['id'];
        // The original owner is no longer in the department picker.
        self::assertSame([], $history['rows'][1]['team']);
        self::assertSame(['manual' => false, 'team' => ['ZZ'], 'region' => 'zhengzhou'], $history['editDefaults'][$id]);
        $preview = $send($input);
        self::assertSame(['ZZ'], $preview['result']['team']);
        self::assertSame('zhengzhou', $preview['result']['region']);
        self::assertSame([], $read()['rows'][1]['team']);
        $send($input + ['confirmation' => $preview['confirmation']]);
        $after = $read();
        self::assertSame(['ZZ'], $after['rows'][1]['team']);
        self::assertSame('zhengzhou', $after['rows'][1]['region']);
        self::assertSame($history['rows'][0], $after['rows'][0]);
        self::assertSame($before, $store->fresh()->getRawOriginal());
    }

    public function test_operation_editor_rematches_the_pair_when_only_one_location_field_is_present(): void
    {
        [$store, $read, $send, $input] = $this->locationFixture(false);
        $before = $store->fresh()->getRawOriginal();
        $row = app(StoreOperations::class)->rows($store)->first();
        $match = ['team' => ['ZZ'], 'region' => 'zhengzhou'];
        foreach ([['team' => ['XA'], 'region' => null], ['team' => [], 'region' => 'xian']] as $partial) {
            $row->update($partial);
            $history = $read();
            self::assertSame(['manual' => false] + $match, $history['editDefaults'][$row->id]);
            self::assertSame($partial, $row->fresh()->only(['team', 'region']));
            $preview = $send($input);
            self::assertSame($match['team'], $preview['result']['team']);
            self::assertSame($match['region'], $preview['result']['region']);
            self::assertSame($partial, $row->fresh()->only(['team', 'region']));
        }
        $send($input + ['confirmation' => $preview['confirmation']]);
        self::assertSame($match, $row->fresh()->only(['team', 'region']));
        self::assertSame($before, $store->fresh()->getRawOriginal());
        self::assertSame($history['rows'][0], $read()['rows'][0]);
    }

    public function test_operation_editor_preserves_original_values_without_a_complete_match(): void
    {
        [$store, $read, $send, $input] = $this->locationFixture(false);
        $row = app(StoreOperations::class)->rows($store)->first();
        $row->update(['team' => [], 'region' => 'xian']);
        DB::table('assistant_store_team_regions')->where('team', 'ZZ')->delete();
        self::assertSame(['manual' => false, 'team' => [], 'region' => 'xian', 'preserved' => true], $read()['editDefaults'][$row->id]);
        self::assertSame([], $send($input)['result']['team']);
        self::assertSame('xian', $send($input)['result']['region']);
        $row->update(['team' => ['XA'], 'region' => null]);
        self::assertSame(['manual' => false, 'team' => ['XA'], 'region' => null, 'preserved' => true], $read()['editDefaults'][$row->id]);
        self::assertSame(['XA'], $send($input)['result']['team']);
        self::assertNull($send($input)['result']['region']);
    }

    public function test_live_operation_replaces_leftover_reserve_team_by_department_after_confirmation_only(): void
    {
        $this->mock(AssistantDomainStoreHistoryService::class)->shouldReceive('recordUpdated')->once();
        [$store, $read, $send, $input] = $this->locationFixture(false);
        $ops = app(StoreOperations::class);
        $live = $ops->rows($store)->get()->last();
        $input['id'] = $live->id;
        $input['effective_from'] = $read()['rows'][0]['from'];
        AdminUser::whereKey($input['owner_user_id'])->update(['company_id' => null]);
        (require database_path('migrations/2026_12_07_000001_create_assistant_store_team_department_mappings.php'))->up();
        $table = 'assistant_store_team_department_mappings';
        DB::table($table)->insert(['operation_department_id' => $input['operation_department_id'], 'team' => '蒋总团队']);
        DB::table('assistant_store_team_regions')->insert(['team' => '蒋总团队', 'region' => 'jiang']);
        $legacy = ['team' => ['刷单备用团队'], 'region' => null];
        $store->forceFill($legacy)->save();
        $live->update($legacy);
        $before = $store->ownerHistories()->get()->toArray();
        $history = $read();
        self::assertSame(['刷单备用团队'], $history['rows'][0]['team']);
        self::assertNull($history['rows'][0]['region']);
        self::assertSame(['manual' => false, 'team' => ['蒋总团队'], 'region' => 'jiang'], $history['editDefaults'][$live->id]);
        $preview = $send($input);
        self::assertSame(['蒋总团队'], $preview['result']['team']);
        self::assertSame('jiang', $preview['result']['region']);
        self::assertNull($preview['ownership']);
        self::assertSame($legacy, $store->fresh()->only(['team', 'region']));
        self::assertSame($legacy, $live->fresh()->only(['team', 'region']));

        $post = ['confirmation' => $preview['confirmation']] + $input;
        DB::table($table)->update(['team' => 'XA']);
        try {
            $send($post);
            self::fail('A changed department mapping must invalidate the preview');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('owner_effective_at', $e->errors());
        }
        DB::table($table)->update(['team' => '蒋总团队']);
        self::assertTrue($send($post)['current']);
        self::assertSame(['team' => ['蒋总团队'], 'region' => 'jiang'], $store->fresh()->only(['team', 'region']));
        self::assertSame(['蒋总团队'], $read()['rows'][0]['team']);
        self::assertSame('jiang', $read()['rows'][0]['region']);
        self::assertSame($history['rows'][1], $read()['rows'][1]);
        self::assertSame($before, $store->ownerHistories()->get()->toArray());
    }

    public function test_operation_company_precedes_department_even_for_a_complete_historical_pair(): void
    {
        [$store, $read, $send, $input] = $this->locationFixture(false);
        (require database_path('migrations/2026_12_07_000001_create_assistant_store_team_department_mappings.php'))->up();
        DB::table('assistant_store_team_department_mappings')->insert(['operation_department_id' => $input['operation_department_id'], 'team' => 'SZ']);
        $row = app(StoreOperations::class)->rows($store)->first();
        $row->update(['team' => ['刷单备用团队']]);
        self::assertSame(['ZZ'], $read()['editDefaults'][$row->id]['team']);
        self::assertSame('zhengzhou', $send($input)['result']['region']);
        $row->update(['region' => 'xiamen']);
        self::assertSame(['ZZ'], $read()['editDefaults'][$row->id]['team']);
        self::assertSame('zhengzhou', $send($input)['result']['region']);
        self::assertSame(['ZZ'], $send($input)['result']['team']);
    }

    public function test_corrected_company_replaces_both_old_values_only_on_the_confirmed_period(): void
    {
        [$store, $read, $send, $input] = $this->locationFixture(false);
        $row = app(StoreOperations::class)->rows($store)->first();
        $original = ['team' => ['蒋总团队'], 'region' => 'jiang'];
        $row->update($original);
        DB::table('assistant_store_team_company_mappings')->where('company_id', 42)->update(['team' => '雨果团队']);
        DB::table('assistant_store_team_regions')->insert([
            ['team' => '蒋总团队', 'region' => 'jiang'], ['team' => '雨果团队', 'region' => 'yuguo'],
        ]);

        $before = $store->fresh()->getRawOriginal();
        $history = $read();
        $expected = ['team' => ['雨果团队'], 'region' => 'yuguo'];
        self::assertSame(['manual' => false] + $expected, $history['editDefaults'][$row->id]);
        self::assertSame($original['team'], $history['rows'][1]['team']);
        self::assertSame($original['region'], $history['rows'][1]['region']);
        $preview = $send($input);
        self::assertSame($expected['team'], $preview['result']['team']);
        self::assertSame($expected['region'], $preview['result']['region']);
        self::assertFalse($preview['locationPreserved']);
        self::assertSame($original, $row->fresh()->only(['team', 'region']));

        $post = ['confirmation' => $preview['confirmation']] + $input;
        DB::table('assistant_store_team_regions')->where('team', '雨果团队')->delete();
        self::assertSame(['manual' => false] + $original + ['preserved' => true], $read()['editDefaults'][$row->id]);
        $fallback = $send($input);
        self::assertTrue($fallback['locationPreserved']);
        self::assertSame($original['team'], $fallback['result']['team']);
        self::assertSame($original['region'], $fallback['result']['region']);
        try {
            $send($post);
            self::fail('The company mapping changed after preview');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('owner_effective_at', $e->errors());
        }
        self::assertSame($original, $row->fresh()->only(['team', 'region']));
        DB::table('assistant_store_team_regions')->insert(['team' => '雨果团队', 'region' => 'yuguo']);
        self::assertFalse($send($post)['current']);
        self::assertSame($expected, $row->fresh()->only(['team', 'region']));
        self::assertSame($history['rows'][0], $read()['rows'][0]);
        self::assertSame($before, $store->fresh()->getRawOriginal());
    }

    public function test_new_and_changed_operation_owners_never_inherit_another_team_without_a_match(): void
    {
        [$store, $read, $send, $input] = $this->locationFixture(false);
        $dept = $input['operation_department_id'];
        $owner = AdminUser::where('username', 'replacement')->firstOrFail();
        $input['owner_user_id'] = $owner->id;
        $new = ['id' => null, 'effective_from' => '2026-12-19 12:00:00'] + $input;
        $row = app(StoreOperations::class)->rows($store)->first();
        $row->update(['team' => ['刷单备用团队'], 'region' => 'xiamen']);
        foreach ([$input, $new] as $request) {
            $preview = $send($request);
            self::assertSame([], $preview['result']['team']);
            self::assertNull($preview['result']['region']);
        }
        Schema::create('assistant_store_team_department_mappings', function (Blueprint $t) {
            $t->unsignedBigInteger('operation_department_id'); $t->string('team');
        });
        $mappings = DB::table('assistant_store_team_department_mappings');
        $mappings->insert(['operation_department_id' => $dept, 'team' => 'XA']);
        self::assertSame('XA', collect($read()['owners'][$dept])->firstWhere('id', $owner->id)['team']);
        foreach ([$input, $new] as $request) {
            $preview = $send($request);
            self::assertSame(['XA'], $preview['result']['team']);
            self::assertSame('xian', $preview['result']['region']);
        }
        $owner->forceFill(['company_id' => 999])->save();
        self::assertNull(collect($read()['owners'][$dept])->firstWhere('id', $owner->id)['team']);
        self::assertSame([], $send($input)['result']['team']);
        $owner->forceFill(['company_id' => null])->save();
        $mappings->insert(['operation_department_id' => $dept, 'team' => 'SZ']);
        self::assertNull(collect($read()['owners'][$dept])->firstWhere('id', $owner->id)['team']);
        self::assertSame([], $send($new)['result']['team']);
        self::assertSame(['刷单备用团队'], $row->fresh()->team);
    }

    public function test_manual_region_relinks_team_and_rechecks_mapping_at_confirmation(): void
    {
        [$store, $read, $send, $input] = $this->locationFixture(true);
        $before = $store->fresh()->getRawOriginal();
        self::assertSame(['manual' => true, 'team' => [], 'region' => null], $read()['editDefaults'][$input['id']]);
        self::assertSame('SZ', $read()['teamsByRegion']['shenzhen']);
        $preview = $send($input);
        self::assertSame(['SZ'], $preview['result']['team']);
        self::assertSame('shenzhen', $preview['result']['region']);
        $post = $input + ['confirmation' => $preview['confirmation']];
        DB::table('assistant_store_team_regions')->where('team', 'SZ')->update(['team' => 'New']);
        try {
            $send($post);
            self::fail('A changed mapping must invalidate the preview');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('owner_effective_at', $e->errors());
        }
        DB::table('assistant_store_team_regions')->insert(['team' => 'SZ', 'region' => 'shenzhen']);
        self::assertArrayNotHasKey('shenzhen', $read()['teamsByRegion']);
        foreach (['shenzhen', 'xiamen'] as $region) {
            try {
                $send(['region' => $region] + $input);
                self::fail('Ambiguous or missing team mapping accepted');
            } catch (ValidationException $e) {
                self::assertArrayHasKey('region', $e->errors());
            }
        }
        DB::table('assistant_store_team_regions')->where('team', 'New')->delete();
        $send($post);
        self::assertSame(['SZ'], $read()['rows'][1]['team']);
        self::assertSame('shenzhen', $read()['rows'][1]['region']);
        self::assertSame($before, $store->fresh()->getRawOriginal());
    }

    public function test_reserve_history_relinks_an_existing_team_for_the_same_region_only_on_confirmation(): void
    {
        [$store, $read, $send, $input] = $this->locationFixture(true);
        $row = app(StoreOperations::class)->rows($store)->first();
        $row->update(['region' => 'shenzhen', 'team' => ['XA']]);
        $before = $store->fresh()->getRawOriginal();
        $history = $read();
        $input['version'] = $history['version'];
        self::assertSame(['XA'], $history['rows'][1]['team']);
        self::assertSame(['manual' => true, 'team' => ['SZ'], 'region' => 'shenzhen'], $history['editDefaults'][$row->id]);

        $preview = $send($input);
        self::assertSame(['SZ'], $preview['result']['team']);
        self::assertSame('shenzhen', $preview['result']['region']);
        self::assertNull($preview['current']);
        self::assertNull($preview['ownership']);
        self::assertSame($history['rows'], $read()['rows']);
        $send($input + ['confirmation' => $preview['confirmation']]);
        $after = $read();
        self::assertSame(['SZ'], $after['rows'][1]['team']);
        self::assertSame('shenzhen', $after['rows'][1]['region']);
        self::assertSame($history['rows'][0], $after['rows'][0]);
        self::assertSame($before, $store->fresh()->getRawOriginal());

        $row->update(['team' => []]);
        $input['version'] = $read()['version'];
        self::assertSame(['SZ'], $send($input)['result']['team']);
    }

    public function test_unchanged_reserve_region_rejects_missing_or_ambiguous_mappings_even_with_a_stored_team(): void
    {
        [$store, $read, $send, $input] = $this->locationFixture(true);
        $row = app(StoreOperations::class)->rows($store)->first();
        $row->update(['region' => 'shenzhen', 'team' => ['XA']]);
        $input['version'] = $read()['version'];
        $preview = $send($input);
        $mapping = DB::table('assistant_store_team_regions');
        $mapping->insert(['team' => 'Other', 'region' => 'shenzhen']);
        foreach ([true, false] as $ambiguous) {
            if (!$ambiguous) {
                $mapping->where('region', 'shenzhen')->delete();
            }
            self::assertSame([], $read()['editDefaults'][$row->id]['team']);
            foreach ([$input, $input + ['confirmation' => $preview['confirmation']]] as $post) {
                try {
                    $send($post);
                    self::fail('Expected a single team matching the original region');
                } catch (ValidationException $e) {
                    self::assertSame([__('assistant.operations.region_team_ambiguous')], $e->errors()['region']);
                }
            }
            self::assertSame(['XA'], $row->fresh()->team);
        }
    }

    public function test_reserve_region_fills_the_live_store_without_creating_a_handover(): void
    {
        $this->mock(AssistantDomainStoreHistoryService::class)->shouldReceive('recordUpdated')->once();
        [$store, $read, $send, $input] = $this->locationFixture(true);
        $row = $read()['rows'][0];
        $oldOwnership = $store->ownerHistories()->get()->toArray();
        $live = ['id' => $row['id'], 'effective_from' => $row['from']] + $input;
        $preview = $send($live);
        self::assertNull($preview['ownership']);
        self::assertSame(['SZ'], $preview['result']['team']);
        self::assertSame(['A'], $store->fresh()->team);
        $send($live + ['confirmation' => $preview['confirmation']]);
        self::assertSame(['SZ'], $store->fresh()->team);
        self::assertSame('shenzhen', $store->fresh()->region);
        self::assertSame($oldOwnership, $store->ownerHistories()->get()->toArray());

        $new = ['id' => null, 'version' => $read()['version'], 'effective_from' => '2026-12-19 12:00:00',
            'region' => 'xian', 'owner_user_id' => AdminUser::where('username', 'replacement')->firstOrFail()->id] + $input;
        self::assertSame(['XA'], $send($new)['result']['team']);
    }

    public function test_overlapping_owners_block_preview_and_a_stale_handover_then_allow_return_after_repair(): void
    {
        [$store, $dept, $current, $prior, $latest] = $this->operationFixture();
        $latest->update(['effective_from' => '2026-12-19 05:10:00']);
        Schema::create('assistant_store_team_regions', function (Blueprint $table) {
            $table->string('team');
            $table->string('region');
        });
        $ops = app(\App\Portals\Assistant\StoreOperations::class);
        $ops->baseline($store, $latest->effective_from);
        $this->mock(AssistantDomainStoreHistoryService::class)->shouldReceive('recordUpdated')->once();
        $controller = app(DomainStoreController::class);
        $values = [
            'version' => $ops->version($ops->rows($store)->get()), 'shop_name' => 'Demo', 'domain' => 'now.test',
            'project' => 'Demo', 'operation_department_id' => $dept->id, 'owner_user_id' => $prior->id,
            'effective_from' => '2026-12-20T12:00:00', 'reason' => 'handover',
        ];
        $send = fn ($extra = []) => $controller->saveOperation(
            Request::create('/', 'POST', $extra + $values), $store, $ops
        )->getData(true);
        $firstPreview = $send();
        $stuck = $store->ownerHistories()->create([
            'event' => 'assigned', 'owner_user_id' => $prior->id, 'operation_department_id' => $dept->id,
            'owner_name_snapshot' => $prior->name, 'effective_from' => '2026-12-10 04:27:00',
        ]);
        $timeline = app(AssistantStoreOwnerTimelineService::class);
        $at = Carbon::parse('2026-12-20 04:00:00', 'UTC');
        self::assertSame($current->id, $timeline->resolveAt($store, $at)['owner_user_id']);
        foreach ([fn () => $send(), fn () => $send(['confirmation' => $firstPreview['confirmation']]),
            fn () => $timeline->assign($store, $prior, $dept, $at, $this->actor, appendOnly: true)] as $attempt) {
            try {
                $attempt();
                self::fail('An overlapping assignment was accepted');
            } catch (ValidationException $e) {
                $error = $e->errors()['owner_effective_at'][0];
                foreach ([$prior->name, $current->name, '2026-12-10 12:27:00', '2026-12-19 13:10:00'] as $value) {
                    self::assertStringContainsString($value, $error);
                }
            }
        }
        $batch = $controller->assignOwnerBatch(Request::create('/', 'POST', [
            'review' => 'preview', 'selected_ids' => [$store->id], 'owner_user_id' => $prior->id,
            'operation_department_id' => $dept->id, 'owner_effective_at' => '2026-12-20T12:00',
        ], [], [], ['HTTP_ACCEPT' => 'application/json']))->getData(true);
        self::assertNull($batch['confirmation']);
        self::assertStringContainsString($prior->name, $batch['rows'][0]['error']);
        self::assertSame(1, $ops->rows($store)->count());
        self::assertSame(2, $store->ownerHistories()->count());
        self::assertSame($current->id, $store->fresh()->owner_user_id);

        $stuck->update(['effective_to' => $latest->effective_from]);
        $preview = $send();
        self::assertSame('assign', $preview['ownership']['action']);
        $send(['confirmation' => $preview['confirmation']]);
        self::assertTrue($latest->fresh()->effective_to->eq($at));
        self::assertSame($current->id, $timeline->resolveAt($store, $at->copy()->subSecond())['owner_user_id']);
        self::assertSame($prior->id, $timeline->resolveAt($store, $at)['owner_user_id']);
        self::assertSame(1, $store->ownerHistories()->whereNull('effective_to')->count());
        self::assertSame(2, $ops->rows($store)->count());
        try {
            $send(['confirmation' => $preview['confirmation']]);
            self::fail('A repeated confirmation was accepted');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('owner_effective_at', $e->errors());
        }
        self::assertSame(3, $store->ownerHistories()->count());
    }

    public function test_empty_legacy_interval_is_not_an_overlap_or_a_second_assignment(): void
    {
        [$store, $dept, $current, $next, $baseline] = $this->operationFixture();
        $store->ownerHistories()->create([
            'owner_user_id' => $next->id, 'operation_department_id' => $dept->id, 'event' => 'assigned',
            'effective_from' => $baseline->effective_from, 'effective_to' => $baseline->effective_from,
        ]);
        $timeline = app(AssistantStoreOwnerTimelineService::class);
        self::assertTrue($timeline->assign($store, $next, $dept, now(), $this->actor, appendOnly: true));
        self::assertSame(1, $store->ownerHistories()->whereNull('effective_to')->count());
        self::assertTrue($baseline->fresh()->effective_to->eq(now()));
    }

    public function test_brush_region_required_on_save(): void
    {
        $store = new AssistantDomainStore(['owner_operation_department_id' => 3]);
        $store->setRelation('ownerOperationDepartment', new Department(['name' => '刷单备用部门']));
        $store->region = 'xian';
        $this->invoke('requireBrushRegion', $store);
        $store->region = null;
        $this->expectException(ValidationException::class);
        $this->invoke('requireBrushRegion', $store);
    }

    public function test_daily_store_edit_only_appends_a_new_assignment_even_before_operations_initialization(): void
    {
        Schema::table('assistant_domain_stores', function (Blueprint $t): void {
            foreach (['shop_name', 'domain', 'project', 'shop_status', 'domain_check_status', 'remark', 'erp', 'last_operator_name'] as $column) {
                $t->string($column)->nullable();
            }
            $t->boolean('email_bound')->default(false);
            $t->boolean('email_purchased')->default(false);
            $t->string('domain_check_root')->nullable();
            $t->timestamp('domain_checked_at')->nullable();
            $t->unsignedSmallInteger('domain_check_http_status')->nullable();
            $t->string('domain_check_message')->nullable();
            $t->unsignedBigInteger('last_operator_id')->nullable();
        });
        Schema::create('assistant_domain_store_department_accesses', function (Blueprint $t): void {
            $t->unsignedBigInteger('domain_store_id');
            $t->unsignedBigInteger('department_id');
            $t->timestamps();
        });
        $authorization = app(AssistantPortalAuthorizationService::class);
        $authorization->shouldReceive('assertAssistantPortal')->andReturnNull();
        $authorization->shouldReceive('assistantChildDepartments')->andReturn(collect());
        $authorization->shouldReceive('isAssistantDepartmentMember')->andReturn(false);
        $authorization->shouldReceive('canManageQuickOptions')->andReturn(true);
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')
            ->andReturn(['portal' => new Portal(['code' => 'zhuli']), 'user' => $this->actor]);
        $this->mock(AssistantDomainStoreHistoryService::class)->shouldReceive('recordUpdated')->times(3);
        $controller = app(DomainStoreController::class);

        $department = Department::create(['name' => 'Operations', 'slug' => 'dept-000022']);
        $original = AdminUser::create(['name' => 'Original', 'username' => 'original']);
        $replacement = AdminUser::create(['name' => 'Replacement', 'username' => 'replacement']);
        $replacement->forceFill(['status' => AdminUser::STATUS_BANNED])->save();
        \Illuminate\Support\Facades\DB::table('admin_role_users')->insert(['role_id' => $department->id, 'user_id' => $replacement->id]);
        \Illuminate\Support\Facades\DB::table('assistant_dept_operation_scopes')->insert(['assistant_department_id' => 5, 'operation_department_id' => $department->id]);
        $store = AssistantDomainStore::create(['owner_user_id' => $original->id, 'owner_operation_department_id' => $department->id]);
        $timeline = app(AssistantStoreOwnerTimelineService::class);
        $first = $timeline->ensureBaseline($store, $this->actor, Carbon::parse('2026-01-01 09:33:00', 'UTC'));
        $first->update(['effective_to' => '2026-01-03 09:33:00']);
        $last = $store->ownerHistories()->create([
            'owner_user_id' => $original->id,
            'owner_name_snapshot' => $original->name,
            'operation_department_id' => $department->id,
            'event' => AssistantDomainStoreOwnerHistory::EVENT_TRANSFERRED,
            'effective_from' => '2026-01-03 09:33:00',
        ]);
        $inside = LogisticsOrder::create(['assistant_domain_store_id' => $store->id, 'order_created_at' => '2026-01-02 10:00:00']);
        $outside = LogisticsOrder::create(['assistant_domain_store_id' => $store->id, 'order_created_at' => '2026-01-03 09:33:00']);

        $base = [
            'shop_name' => 'xm-13', 'domain' => 'example.test', 'project' => 'Project', 'remark' => 'Updated note',
            'shop_status' => AssistantDomainStore::SHOP_STATUS_IN_USE,
            'email_bound' => '0', 'operation_department_id' => $department->id, 'owner_user_id' => $original->id, 'modal' => '1',
        ];
        $save = fn (array $data) => $controller->update(Request::create('/domain-stores/'.$store->id, 'PUT',
            array_replace($base, $data), [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']), $store);

        $importRequest = Request::create('/', 'POST', ['operation_department_id' => $department->id, 'owner_user_id' => $replacement->id]);
        try {
            $this->invoke('ownerAssignmentForRequest', $importRequest, $this->actor, null, false);
            self::fail('Import should still exclude disabled accounts.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('owner_user_id', $e->errors());
        }

        // A check completed after the modal opened must survive a stale status submitted on save.
        $store->update([
            'domain' => 'example.test', 'domain_check_status' => AssistantDomainStore::DOMAIN_CHECK_NORMAL,
            'domain_check_root' => 'example.test', 'domain_checked_at' => '2026-01-04 01:02:03',
            'domain_check_http_status' => 200, 'domain_check_message' => 'ok',
        ]);
        self::assertSame(200, $save(['owner_effective_at' => '2026-01-03T17:33', 'domain_check_status' => 'failed'])->getStatusCode());
        self::assertSame(AssistantDomainStore::DOMAIN_CHECK_NORMAL, $store->fresh()->domain_check_status);
        self::assertSame('example.test', $store->fresh()->domain_check_root);
        self::assertSame('Updated note', $store->fresh()->remark);
        self::assertSame(2, $store->ownerHistories()->count());
        foreach (['', '2026-01-01T17:33', '2026-01-02T17:33', '2026-01-03T17:33', '2999-01-01T17:33'] as $time) {
            try {
                $save(['owner_user_id' => $replacement->id, 'owner_effective_at' => $time, 'remark' => 'Must not save']);
                self::fail('Expected the effective time to be rejected.');
            } catch (ValidationException $e) {
                self::assertArrayHasKey('owner_effective_at', $e->errors());
            }
            self::assertSame('Updated note', $store->fresh()->remark);
            self::assertSame(2, $store->ownerHistories()->count());
        }

        $later = LogisticsOrder::create(['assistant_domain_store_id' => $store->id, 'order_created_at' => '2026-01-04 09:33:00']);
        self::assertSame(200, $save(['owner_user_id' => $replacement->id, 'owner_effective_at' => '2026-01-04T17:33'])->getStatusCode());
        self::assertSame($original->id, (int) $first->fresh()->owner_user_id);
        self::assertSame('2026-01-03 09:33:00', $first->fresh()->effective_to->format('Y-m-d H:i:s'));
        self::assertSame('2026-01-04 09:33:00', $last->fresh()->effective_to->format('Y-m-d H:i:s'));
        self::assertSame($original->id, (int) $last->fresh()->owner_user_id);
        self::assertSame($replacement->id, (int) $store->fresh()->owner_user_id);
        self::assertSame(3, $store->ownerHistories()->count());
        self::assertNull($inside->fresh()->owner_assignment_resolved_at);
        self::assertSame($replacement->id, (int) $later->fresh()->assigned_owner_user_id);
        self::assertSame(AdminUser::STATUS_BANNED, (int) $replacement->fresh()->status);
        self::assertNull($outside->fresh()->owner_assignment_resolved_at);
        self::assertSame(200, $save(['owner_user_id' => $replacement->id, 'domain' => 'new.example.test'])->getStatusCode());
        $saved = $store->fresh();
        self::assertSame(AssistantDomainStore::DOMAIN_CHECK_NOT_CHECKED, $saved->domain_check_status);
        foreach (['domain_check_root', 'domain_checked_at', 'domain_check_http_status', 'domain_check_message'] as $field) {
            self::assertNull($saved->$field);
        }
        self::assertSame(3, $store->ownerHistories()->count());
    }
}
