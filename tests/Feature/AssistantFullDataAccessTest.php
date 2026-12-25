<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\AssistantDomainStoreChangeLog;
use App\Models\AssistantDomainStoreOwnerHistory;
use App\Models\AssetResource;
use App\Models\AssetCodexRenewal;
use App\Models\AssetIpfoxyAccount;
use App\Models\Department;
use App\Models\Portal;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantDomainStorePermissions;
use App\Portals\Assistant\AssistantDomainStoreHistoryService;
use App\Portals\Assistant\AssistantEmailPurchaseSyncService;
use App\Portals\Assistant\AssistantFashionOperationAnalyticsService;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\AssistantStoreOwnerService;
use App\Portals\Assistant\AssistantStoreOwnerTimelineService;
use App\Portals\Assistant\AssistantStoreTeamService;
use App\Portals\Assistant\StoreOperations;
use App\Portals\Assistant\Http\Controllers\DomainStoreController;
use App\Portals\Assistant\Http\Controllers\DomainStoreTeamController;
use App\Portals\Assistant\Http\Controllers\FashionOperationReportController;
use App\Portals\Assistant\Http\Controllers\FashionStoreAnalyticsController;
use App\Portals\Assistant\Http\Controllers\ShopifyAnalyticsController;
use App\Portals\AssetManager\AssetManagerDepartmentScope;
use App\Portals\Fashion\OperationProjectCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AssistantFullDataAccessTest extends TestCase
{
    private const HISTORY_PERMISSION = '2026_12_21_000002_add_maintain_operations_to_assistant_store_department_permissions.php';

    private AdminUser $user;
    private AssistantPortalAuthorizationService $authorization;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'admin.database.connection' => null]);
        DB::purge('sqlite');
        Schema::create('admin_roles', function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->string('slug'); $t->unsignedBigInteger('parent_id')->nullable();
            $t->integer('sort')->default(0); $t->timestamps();
        });
        Schema::create('admin_users', function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->string('username'); $t->timestamps();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->integer('status')->default(AdminUser::STATUS_ACTIVE);
        });
        Schema::create('admin_role_users', function (Blueprint $t): void {
            $t->unsignedBigInteger('role_id'); $t->unsignedBigInteger('user_id'); $t->string('position');
            $t->string('position_slot')->nullable(); $t->boolean('is_primary')->default(false); $t->timestamps();
        });
        Schema::create('assistant_domain_stores', function (Blueprint $t): void {
            $t->id(); $t->string('site_builder')->default('shopify'); $t->timestamps();
        });
        (require database_path('migrations/2026_12_10_000003_add_regions_to_assistant_domain_stores.php'))->up();
        Schema::create('assistant_domain_store_department_accesses', function (Blueprint $t): void {
            $t->unsignedBigInteger('domain_store_id'); $t->unsignedBigInteger('department_id'); $t->timestamps();
        });
        foreach (['asset_resources', 'asset_codex_renewals', 'asset_ipfoxy_accounts'] as $table) {
            Schema::create($table, function (Blueprint $t): void {
                $t->id(); $t->unsignedBigInteger('owner_department_id')->nullable(); $t->timestamps();
            });
        }
        foreach ([
            [4, 'Assistant', 'dept-000004', null],
            [35, 'Team A', 'dept-000035', 4],
            [13, 'Team B', 'dept-000013', 4],
            [99, 'Other root', 'outside-root', null],
        ] as [$id, $name, $slug, $parent]) {
            DB::table('admin_roles')->insert(['id' => $id, 'name' => $name, 'slug' => $slug, 'parent_id' => $parent]);
        }
        $this->user = new class extends AdminUser {
            public bool $systemAdministrator = false;
            public function isAdministrator(): bool { return $this->systemAdministrator; }
        };
        $this->user->forceFill(['name' => 'Tester', 'username' => 'tester'])->save();
        $this->authorization = app(AssistantPortalAuthorizationService::class);
        foreach ([1, 2, 3, 4] as $id) DB::table('assistant_domain_stores')->insert(['id' => $id, 'site_builder' => 'shopify']);
        DB::table('assistant_domain_store_department_accesses')->insert([
            ['domain_store_id' => 1, 'department_id' => 35],
            ['domain_store_id' => 2, 'department_id' => 13],
            ['domain_store_id' => 3, 'department_id' => 35],
            ['domain_store_id' => 3, 'department_id' => 13],
        ]);
    }

    private function memberships(array $memberships): void
    {
        DB::table('admin_role_users')->where('user_id', $this->user->id)->delete();
        foreach ($memberships as [$department, $position]) {
            DB::table('admin_role_users')->insert(['user_id' => $this->user->id, 'role_id' => $department, 'position' => $position]);
        }
        $this->user->unsetRelation('roles');
    }

    private function storeIds(string $controller, string $method): array
    {
        $instance = app($controller);
        $query = (new \ReflectionMethod($instance, $method))->invoke($instance, $this->user);

        return $query->orderBy('assistant_domain_stores.id')->pluck('assistant_domain_stores.id')->all();
    }

    public function test_store_operation_permissions_follow_the_actors_department_for_shared_stores(): void
    {
        $migration = require database_path('migrations/2026_12_04_000003_create_assistant_store_department_permissions.php');
        $migration->up();
        DB::table('assistant_store_department_permissions')->insert([
            'department_id' => 35, 'edit' => false, 'updated_by' => $this->user->getKey(),
        ]);
        $ownershipMigration = require database_path('migrations/2026_12_04_000004_add_assign_owner_to_assistant_store_department_permissions.php');
        $ownershipMigration->up();
        (require database_path('migrations/'.self::HISTORY_PERMISSION))->up();
        $permissions = app(AssistantDomainStorePermissions::class);
        $defaults = array_fill_keys(AssistantDomainStorePermissions::ACTIONS, true);
        $disabled = array_fill_keys(AssistantDomainStorePermissions::ACTIONS, false);
        $portal = new Portal(['code' => 'zhuli']);
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')
            ->andReturn(['portal' => $portal, 'user' => $this->user]);
        $controller = app(DomainStoreController::class);

        $this->memberships([[4, 'deputy']]);
        self::assertFalse($permissions->forConfiguration($this->user)[35]['maintain_operations']);
        $settingsRequest = Request::create('/domain-stores/department-permissions/35', 'PUT', [
            'permissions' => array_fill_keys(AssistantDomainStorePermissions::ACTIONS, '0'),
        ]);
        self::assertSame(302, $controller->updateDepartmentOperationPermissions($settingsRequest, 35)->getStatusCode());
        self::assertSame($disabled, $permissions->forConfiguration($this->user)[35]);
        self::assertSame($defaults, $permissions->forUser($this->user));

        $this->memberships([[13, 'manager']]);
        self::assertSame([...$defaults, 'maintain_operations' => false], $permissions->forUser($this->user));
        self::assertSame([2, 3], $this->storeIds(DomainStoreController::class, 'scopedStoreQuery'));

        $this->memberships([[35, 'manager']]);
        self::assertSame($disabled, $permissions->forUser($this->user));
        self::assertSame([1, 3], $this->storeIds(DomainStoreController::class, 'scopedStoreQuery'));
        $request = Request::create('/domain-stores');
        $sharedStore = AssistantDomainStore::query()->findOrFail(3);

        foreach ([
            'create' => [], 'store' => [], 'import' => [], 'importTemplate' => [], 'export' => [],
            'edit' => [$sharedStore], 'update' => [$sharedStore], 'batchEdit' => [], 'updateBatch' => [],
            'checkBatch' => [], 'updateDomainRenewalReminder' => [$sharedStore],
            'syncEmailPurchases' => [], 'saveOperation' => [$sharedStore, app(StoreOperations::class)],
            'ownerOptions' => [], 'assignOwnerBatch' => [], 'clearOwnerBatch' => [], 'addQuickOption' => [], 'removeQuickOption' => [],
            'destroy' => [$sharedStore], 'destroyBatch' => [],
            'updateDepartmentOperationPermissions' => [35],
        ] as $method => $arguments) {
            try {
                $controller->{$method}($request, ...$arguments);
                self::fail($method.' must reject an unauthorized operation.');
            } catch (HttpException $exception) {
                self::assertSame(403, $exception->getStatusCode(), $method);
            }
        }

        $this->user->systemAdministrator = true;
        $permissions->save($this->user, 35, [...$disabled, 'import' => true]);
        self::assertSame($defaults, $permissions->forUser($this->user));
        $this->user->systemAdministrator = false;
        self::assertSame([...$disabled, 'import' => true], $permissions->forUser($this->user));
    }

    public function test_edit_grants_daily_assignment_but_not_operations_corrections_and_keeps_store_scope(): void
    {
        foreach ([
            '2026_12_04_000003_create_assistant_store_department_permissions.php',
            '2026_12_04_000004_add_assign_owner_to_assistant_store_department_permissions.php',
            self::HISTORY_PERMISSION,
            '2026_12_08_000002_create_assistant_store_team_company_mappings.php',
        ] as $migrationFile) {
            (require database_path('migrations/'.$migrationFile))->up();
        }
        Schema::table('assistant_domain_stores', function (Blueprint $table): void {
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('owner_operation_department_id')->nullable();
            $table->unsignedBigInteger('last_operator_id')->nullable();
            $table->string('last_operator_name')->nullable();
            $table->string('team')->nullable();
        });
        $permissions = app(AssistantDomainStorePermissions::class);
        $disabled = array_fill_keys(AssistantDomainStorePermissions::ACTIONS, false);
        $this->memberships([[35, 'manager']]);
        $this->user->systemAdministrator = true;
        $permissions->save($this->user, 35, [...$disabled, 'edit' => true]);
        self::assertFalse($permissions->forConfiguration($this->user)[35]['maintain_operations']);
        $this->user->systemAdministrator = false;
        self::assertSame([...$disabled, 'edit' => true], $permissions->forUser($this->user));

        DB::table('admin_roles')->insert(['id' => 100, 'name' => 'Operations', 'slug' => 'ops-root']);
        DB::table('assistant_store_team_company_mappings')->insert(['company_id' => 200, 'team' => 'Team A']);
        DB::table('assistant_store_team_regions')->insert(['team' => 'Team A', 'region' => 'xiamen']);
        $department = Department::query()->findOrFail(100);
        $candidate = new AdminUser;
        $candidate->forceFill(['name' => 'Operator', 'username' => 'operator', 'company_id' => 200, 'status' => AdminUser::STATUS_BANNED])->save();
        $candidate->departments()->attach($department->id, ['position' => 'member']);

        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')
            ->andReturn(['portal' => new Portal(['code' => 'zhuli']), 'user' => $this->user]);
        $ownerService = $this->partialMock(AssistantStoreOwnerService::class);
        $ownerService->shouldReceive('scopeMap')->andReturn([35 => [100]]);
        $ownerService->shouldReceive('selectableScopeConfigurationDepartments')->andReturn(collect([$department]));

        $timeline = $this->mock(AssistantStoreOwnerTimelineService::class);
        $timeline->shouldReceive('assign')->once()->andReturnUsing(function ($store, $owner, $operationDepartment) {
            $store->owner_user_id = $owner->getKey();
            $store->owner_operation_department_id = $operationDepartment->getKey();

            return true;
        });
        $this->mock(AssistantDomainStoreHistoryService::class)->shouldReceive('recordUpdated')->once();
        $controller = app(DomainStoreController::class);
        $payload = ['selected_ids' => [3], 'operation_department_id' => 100, 'owner_user_id' => $candidate->getKey(), 'owner_effective_at' => '2026-01-01T12:00'];
        $options = $controller->ownerOptions(Request::create('/domain-stores/owners/options', 'POST', $payload));
        self::assertSame($candidate->getKey(), $options->getData(true)['users'][0]['id']);
        self::assertTrue($options->getData(true)['users'][0]['is_disabled']);
        self::assertSame('xiamen', $options->getData(true)['users'][0]['region']);
        self::assertSame(302, $controller->assignOwnerBatch(Request::create('/domain-stores/owners/assign', 'POST', $payload))->getStatusCode());
        self::assertSame($candidate->getKey(), AssistantDomainStore::query()->findOrFail(3)->owner_user_id);
        self::assertSame(['Team A'], AssistantDomainStore::query()->findOrFail(3)->team);

        try {
            $controller->assignOwnerBatch(Request::create('/domain-stores/owners/assign', 'POST', [...$payload, 'selected_ids' => [2]]));
            self::fail('Assignment must reject stores outside the department scope.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('selected_ids', $exception->errors());
        }

        $this->expectException(HttpException::class);
        $controller->saveOperation(Request::create('/', 'POST'), AssistantDomainStore::findOrFail(3), app(StoreOperations::class));
    }

    public function test_team_mapping_previews_and_syncs_only_current_owners_of_matching_companies(): void
    {
        (require database_path('migrations/2026_12_07_000001_create_assistant_store_team_department_mappings.php'))->up();
        (require database_path('migrations/2026_12_08_000002_create_assistant_store_team_company_mappings.php'))->up();
        Schema::table('assistant_domain_stores', function (Blueprint $table): void {
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('owner_operation_department_id')->nullable();
            $table->string('team')->nullable();
            $table->string('shop_name')->nullable();
            $table->string('domain')->nullable();
        });
        Schema::create('assistant_domain_store_quick_options', function (Blueprint $table): void {
            $table->id();
            $table->string('field');
            $table->string('value');
            $table->timestamps();
            $table->unique(['field', 'value']);
        });
        Schema::create('dingtalk_companies', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->softDeletes();
        });
        DB::table('dingtalk_companies')->insert([
            ['id' => 100, 'name' => 'Company A'],
            ['id' => 101, 'name' => 'Company B'],
            ['id' => 200, 'name' => 'Company C'],
        ]);
        DB::table('admin_users')->insert([
            ['id' => 10, 'name' => 'Operator A', 'username' => 'operator-a', 'company_id' => 100],
            ['id' => 11, 'name' => 'Operator B', 'username' => 'operator-b', 'company_id' => 200],
        ]);
        DB::table('assistant_store_team_department_mappings')->insert(['operation_department_id' => 35, 'team' => 'Former team']);
        DB::table('assistant_domain_stores')->where('id', 1)->update([
            'owner_user_id' => 10, 'owner_operation_department_id' => 35, 'team' => json_encode(['Legacy A', 'Legacy B']),
        ]);
        DB::table('assistant_domain_stores')->where('id', 2)->update([
            'owner_user_id' => 11, 'owner_operation_department_id' => 35, 'team' => json_encode(['Legacy C']),
        ]);
        DB::table('assistant_domain_stores')->where('id', 3)->update([
            'owner_user_id' => 10, 'owner_operation_department_id' => 13,
        ]);

        $history = $this->mock(AssistantDomainStoreHistoryService::class);
        $history->shouldReceive('recordUpdated')->times(6);
        $this->user->systemAdministrator = true;
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')
            ->andReturn(['portal' => new Portal(['code' => 'zhuli']), 'user' => $this->user]);
        $controller = app(DomainStoreTeamController::class);
        $teams = app(AssistantStoreTeamService::class);
        foreach (['Team A', 'team a'] as $name) {
            $createRequest = Request::create('/domain-stores/teams', 'POST', ['team' => $name, 'action' => 'create']);
            self::assertSame('Team A', $controller->update($createRequest)->getData()['team']);
        }
        self::assertSame(1, DB::table('assistant_domain_store_quick_options')->count());
        self::assertTrue($teams->mappings()->isEmpty());
        $ajax = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];
        $settingsRequest = Request::create('/domain-stores/teams?team=Team%20A', 'GET', [], [], [], $ajax);
        self::assertSame(['Former team', 'Team A'], $controller->index($settingsRequest)->getData()['teamNames']->all());
        self::assertSame([], $controller->index($settingsRequest)->getData()['selected']);
        $settings = $controller->index($settingsRequest)->getData();
        self::assertSame([100 => 'Company A', 101 => 'Company B', 200 => 'Company C'], $settings['companies']->all());
        self::assertSame([35 => 'Former team'], $settings['legacyMappings']->all());
        self::assertSame('Team A', $controller->index($settingsRequest)->getData()['team']);
        self::assertStringContainsString('name="company_ids[]"', $controller->index($settingsRequest)->render());

        $payload = ['team' => 'Team A', 'company_ids' => [100, 101], 'region' => 'xiamen'];
        $previewRequest = Request::create('/domain-stores/teams', 'POST', [...$payload, 'action' => 'preview']);
        $preview = $controller->update($previewRequest)->getData()['preview'];

        self::assertSame(2, $preview['count']);
        self::assertSame('xiamen', $preview['changes'][0]['new_region']);
        self::assertSame([200], $preview['unmapped']->keys()->all());
        self::assertSame(['Legacy A', 'Legacy B'], AssistantDomainStore::query()->findOrFail(1)->team);
        $applyRequest = Request::create('/domain-stores/teams', 'POST', [...$payload, 'action' => 'apply', 'revision' => $preview['revision']], [], [], $ajax);
        self::assertSame(['refresh' => true], $controller->update($applyRequest)->getData(true));
        self::assertSame([100, 101], $controller->index($settingsRequest)->getData()['selected']);
        self::assertSame(['Team A'], AssistantDomainStore::query()->findOrFail(1)->team);
        self::assertSame(['Team A'], AssistantDomainStore::query()->findOrFail(3)->team);
        self::assertSame(['Legacy C'], AssistantDomainStore::query()->findOrFail(2)->team);
        self::assertSame('xiamen', AssistantDomainStore::query()->findOrFail(1)->region);
        self::assertNull(AssistantDomainStore::query()->findOrFail(2)->region);

        $newStore = new AssistantDomainStore;
        $newStore->owner_operation_department_id = 35;
        $teams->populate($newStore);
        self::assertSame([], $newStore->team);
        $newStore->owner_user_id = 10;
        $teams->populate($newStore);
        self::assertSame(['Team A'], $newStore->team);
        self::assertSame('xiamen', $newStore->region);

        DB::table('assistant_store_team_company_mappings')->insert(['company_id' => 200, 'team' => 'Legacy team']);
        DB::transaction(function () use ($teams): void {
            DB::table('admin_users')->where('id', 11)->update(['company_id' => 101]);
            $teams->syncForAccounts([11], 101, $this->user);
        });
        self::assertSame(['Team A'], AssistantDomainStore::query()->findOrFail(2)->team);

        $removeRequest = Request::create('/domain-stores/teams', 'POST', [
            'team' => 'Team A', 'action' => 'apply', 'company_ids' => [100],
            'revision' => $teams->revision($teams->mappings(), 'Team A', [100], 'xiamen', 'xiamen'),
        ], [], [], $ajax);
        self::assertSame(['refresh' => true], $controller->update($removeRequest)->getData(true));
        self::assertFalse($teams->mappings()->has(101));
        self::assertTrue(DB::table('assistant_domain_store_quick_options')->where('field', 'team')->where('value', 'Team A')->exists());
        $store = AssistantDomainStore::query()->findOrFail(2);
        $teams->sync($store, $this->user);
        self::assertSame(['Team A'], $store->fresh()->team);
        $regionChange = ['team' => 'Team A', 'company_ids' => [100], 'region' => 'shenzhen'];
        $regionPreview = $controller->update(Request::create('/domain-stores/teams', 'POST', [
            ...$regionChange, 'action' => 'preview',
        ]))->getData()['preview'];
        self::assertSame(3, $regionPreview['count']);
        self::assertSame('xiamen', $regionPreview['changes'][0]['before_region']);
        self::assertSame('shenzhen', $regionPreview['changes'][0]['new_region']);
        $controller->update(Request::create('/domain-stores/teams', 'POST', [
            ...$regionChange, 'action' => 'apply', 'revision' => $regionPreview['revision'],
        ], [], [], $ajax));
        self::assertSame('shenzhen', $store->fresh()->region);
        $teams->populate($newStore);
        self::assertSame(['Team A'], $newStore->team);
        self::assertSame('shenzhen', $newStore->region);
        $newStore->owner_user_id = 11;
        $teams->populate($newStore);
        self::assertSame([], $newStore->team);
        self::assertNull($newStore->region);

        $this->user->systemAdministrator = false;
        $this->memberships([[35, 'manager']]);
        try {
            $controller->update($applyRequest);
            self::fail('A child department manager cannot change team mappings.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }

        $this->expectException(ValidationException::class);
        $teams->proposedMappings($teams->mappings(), 'Other team', [100]);
    }

    public function test_manual_region_depends_on_operations_department_and_reserve_state(): void
    {
        (require database_path('migrations/2026_12_08_000002_create_assistant_store_team_company_mappings.php'))->up();
        Schema::table('assistant_domain_stores', function (Blueprint $table): void {
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('owner_operation_department_id')->nullable();
            $table->string('team')->nullable();
        });
        DB::table('admin_roles')->insert([
            ['id' => 100, 'name' => '刷单备用部门', 'slug' => 'reserve-operation'],
            ['id' => 200, 'name' => '普通运营部门', 'slug' => 'normal-operation'],
        ]);
        DB::table('admin_users')->insert([
            ['id' => 10, 'name' => 'Reserve user', 'username' => 'reserve', 'company_id' => 100],
            ['id' => 11, 'name' => 'Regular user', 'username' => 'regular', 'company_id' => 200],
        ]);
        DB::table('assistant_store_team_company_mappings')->insert([
            ['company_id' => 100, 'team' => 'Team A'],
            ['company_id' => 200, 'team' => 'Team A'],
        ]);
        DB::table('assistant_store_team_regions')->insert(['team' => 'Team A', 'region' => 'xiamen']);
        $history = $this->mock(AssistantDomainStoreHistoryService::class);
        $history->shouldReceive('recordUpdated')->times(3);
        $teams = app(AssistantStoreTeamService::class);
        $store = AssistantDomainStore::findOrFail(1);

        $store->owner_user_id = 10;
        $store->owner_operation_department_id = 100;
        $teams->sync($store, $this->user, 'xian');
        self::assertSame('xian', $store->fresh()->region);
        $teams->sync($store, $this->user);
        self::assertSame('xian', $store->fresh()->region);

        $store->owner_user_id = 11;
        $store->owner_operation_department_id = 200;
        $store->unsetRelation('ownerOperationDepartment');
        $teams->sync($store, $this->user, 'yuguo');
        self::assertSame(['Team A'], $store->fresh()->team);
        self::assertSame('xiamen', $store->fresh()->region);

        $store->owner_user_id = null;
        $store->owner_operation_department_id = null;
        $store->unsetRelation('ownerOperationDepartment');
        $teams->sync($store, $this->user, 'zhengzhou');
        self::assertSame(['Team A'], $store->fresh()->team);
        self::assertSame('zhengzhou', $store->fresh()->region);
    }

    public function test_bulk_reserve_can_set_regions_and_blank_keeps_manual_regions(): void
    {
        Schema::table('assistant_domain_stores', function (Blueprint $table): void {
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('owner_operation_department_id')->nullable();
            $table->unsignedBigInteger('last_operator_id')->nullable();
            $table->string('last_operator_name')->nullable();
            $table->string('team')->nullable();
        });
        DB::table('admin_roles')->insert(['id' => 100, 'name' => 'Operations', 'slug' => 'ops-root']);
        DB::table('assistant_domain_stores')->whereIn('id', [1, 3])->update([
            'owner_user_id' => $this->user->id,
            'owner_operation_department_id' => 100,
            'region' => 'xiamen',
        ]);
        DB::table('assistant_domain_stores')->where('id', 2)->update(['region' => 'xian']);

        $this->user->systemAdministrator = true;
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')
            ->andReturn(['portal' => new Portal(['code' => 'zhuli']), 'user' => $this->user]);
        $timeline = $this->mock(AssistantStoreOwnerTimelineService::class);
        $timeline->shouldReceive('assign')->twice()->andReturnUsing(function ($store, $owner, $department) {
            self::assertNull($owner);
            self::assertNull($department);
            $store->owner_user_id = null;
            $store->owner_operation_department_id = null;
            $store->unsetRelation('ownerOperationDepartment');

            return true;
        });
        $this->mock(AssistantDomainStoreHistoryService::class)->shouldReceive('recordUpdated')->times(3);
        $controller = app(DomainStoreController::class);
        $save = fn (array $ids, string $region) => $controller->assignOwnerBatch(Request::create(
            '/domain-stores/owners/assign', 'POST', [
                'selected_ids' => $ids,
                'operation_department_id' => 'reserve',
                'owner_effective_at' => '2026-01-01T12:00',
                'region' => $region,
            ], [], [], ['HTTP_ACCEPT' => 'application/json'],
        ));

        self::assertSame(2, $save([1, 2], 'yuguo')->getData(true)['updated_count']);
        self::assertSame('yuguo', AssistantDomainStore::findOrFail(1)->region);
        self::assertSame('yuguo', AssistantDomainStore::findOrFail(2)->region);
        self::assertSame(1, $save([2, 3], '')->getData(true)['updated_count']);
        self::assertSame('yuguo', AssistantDomainStore::findOrFail(2)->region);
        self::assertNull(AssistantDomainStore::findOrFail(3)->region);
        self::assertNull(AssistantDomainStore::findOrFail(3)->owner_user_id);
    }

    public function test_legacy_assignment_only_grant_becomes_read_only_and_history_can_be_enabled_independently(): void
    {
        foreach ([
            '2026_12_04_000003_create_assistant_store_department_permissions.php',
            '2026_12_04_000004_add_assign_owner_to_assistant_store_department_permissions.php',
            '2026_10_30_000003_create_assistant_domain_store_owner_histories.php',
            '2026_12_21_000001_create_store_operation_histories.php',
            '2026_10_08_000005_create_assistant_domain_store_quick_options_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        $table = 'assistant_store_department_permissions';
        DB::table($table)->insert([
            'department_id' => 35, 'create' => false, 'import' => false, 'export' => false,
            'edit' => false, 'delete' => false, 'assign_owner' => true, 'updated_by' => $this->user->id,
        ]);
        (require database_path('migrations/'.self::HISTORY_PERMISSION))->up();
        self::assertTrue((bool) DB::table($table)->value('assign_owner'));
        $this->memberships([[35, 'manager']]);
        $permissions = app(AssistantDomainStorePermissions::class);
        $disabled = array_fill_keys(AssistantDomainStorePermissions::ACTIONS, false);
        self::assertSame($disabled, $permissions->forUser($this->user));
        self::assertFalse(app(AssistantEmailPurchaseSyncService::class)->canSynchronize($this->user));
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')
            ->andReturn(['portal' => new Portal(['code' => 'zhuli']), 'user' => $this->user]);
        $this->partialMock(AssistantStoreOwnerService::class, function ($mock) {
            $mock->shouldReceive('scopeMap')->andReturn([]);
            $mock->shouldReceive('selectableScopeConfigurationDepartments')->andReturn(collect());
        });
        $controller = app(DomainStoreController::class);
        $store = AssistantDomainStore::findOrFail(3);
        $store->ownerHistories()->create(['event' => 'baseline', 'effective_from' => '2026-01-01 00:00:00']);
        $request = Request::create('/', 'GET', ['scope' => 'owner']);
        $html = $controller->history($request, $store)->getData(true)['html'];
        self::assertStringNotContainsString('data-owner-history-time-form', $html);
        self::assertFalse(app('router')->has('assistant.domain-stores.owner-histories.effective-time'));
        $ops = app(StoreOperations::class);
        $store->forceFill(['shop_name' => 'Shared', 'domain' => 'first.example.com', 'project' => 'P',
            'owner_user_id' => $this->user->id, 'owner_operation_department_id' => 99]);
        $ops->baseline($store, now()->subDays(3), $this->user);
        $store->domain = 'second.example.com';
        $ops->record($store, now()->subDay(), $this->user, 'edited');
        $read = fn () => $controller->operations($request, $store, $ops)->getData(true);
        self::assertFalse($read()['editable']);
        self::assertCount(2, $read()['rows']);
        $this->user->systemAdministrator = true;
        $permissions->save($this->user, 35, [...$disabled, 'maintain_operations' => true]);
        $this->user->systemAdministrator = false;
        self::assertTrue($read()['editable']);
        self::assertFalse($permissions->forUser($this->user)['edit']);
        foreach (['edit' => [$store], 'ownerOptions' => [], 'assignOwnerBatch' => []] as $method => $args) {
            try {
                $controller->{$method}($request, ...$args);
                self::fail($method.' must still require edit permission');
            } catch (HttpException $e) {
                self::assertSame(403, $e->getStatusCode());
            }
        }

        $info = $read();
        $past = $info['rows'][1];
        $data = ['id' => $past['id'], 'version' => $info['version'], 'effective_from' => $past['from'],
            'shop_name' => 'Shared', 'domain' => 'corrected.example.com', 'project' => 'P',
            'owner_user_id' => $this->user->id, 'operation_department_id' => 99, 'reason' => 'Correct old domain'];
        $send = fn (array $values) => $controller->saveOperation(Request::create('/', 'POST', $values), $store, $ops)->getData(true);
        $pending = $data + ['confirmation' => $send($data)['confirmation']];
        DB::table($table)->where('department_id', 35)->update(['maintain_operations' => false, 'edit' => true]);
        try {
            $send($pending);
            self::fail('A revoked history permission must invalidate a pending save.');
        } catch (HttpException $e) {
            self::assertSame(403, $e->getStatusCode());
        }
        self::assertSame('first.example.com', $read()['rows'][1]['domain']);
        DB::table($table)->where('department_id', 35)->update(['maintain_operations' => true, 'edit' => false]);
        self::assertFalse($send($data + ['confirmation' => $send($data)['confirmation']])['current']);
        self::assertSame('corrected.example.com', $read()['rows'][1]['domain']);
        self::assertSame('second.example.com', $read()['rows'][0]['domain']);
    }

    public function test_permission_modal_has_independent_edit_and_history_switches_in_both_languages(): void
    {
        foreach (['zh-CN', 'en'] as $locale) {
            app()->setLocale($locale);
            $html = view('portals.assistant.domain-stores.partials.department-permissions-modal', [
                't' => fn ($key) => __('assistant.domain_stores.'.$key),
                'assistantChildDepartments' => Department::query()->where('parent_id', 4)->get(),
                'departmentOperationPermissions' => [35 => [
                    ...array_fill_keys(AssistantDomainStorePermissions::ACTIONS, false), 'maintain_operations' => true,
                ]],
            ])->render();
            self::assertStringContainsString(__('assistant.domain_stores.operation_permissions.maintain_operations'), $html);
            self::assertStringNotContainsString('assign_owner', $html);
            self::assertStringNotContainsString('data-owner-linked', $html);
            self::assertStringNotContainsString('assistant.domain_stores.operation_permissions.', $html);
            foreach ([35 => ['edit' => false, 'maintain_operations' => true], 13 => ['edit' => true, 'maintain_operations' => false]] as $id => $flags) {
                foreach ($flags as $action => $expected) {
                    self::assertSame(1, preg_match('/<input type="checkbox"[^>]+form="assistant-department-permissions-'.$id.'"[^>]+data-permission-action="'.$action.'"[^>]*>/', $html, $matches));
                    self::assertSame($expected, str_contains($matches[0], 'checked'));
                    self::assertStringNotContainsString('disabled', $matches[0]);
                }
            }
        }
    }

    public function test_child_managers_and_deputies_are_scoped_across_domain_stores_shopify_and_assets(): void
    {
        foreach (['manager', 'deputy'] as $position) {
            $this->memberships([[35, $position]]);
            self::assertFalse($this->authorization->canManageAllDomainStores($this->user));
            self::assertFalse($this->authorization->canManageQuickOptions($this->user));
            self::assertTrue($this->authorization->canSyncEmailPurchases($this->user));
            self::assertTrue($this->authorization->canManageDomainStores($this->user));
            self::assertSame([1, 3], $this->storeIds(DomainStoreController::class, 'scopedStoreQuery'));
            self::assertSame([1, 3], $this->storeIds(ShopifyAnalyticsController::class, 'visibleShopifyStores'));
            $scope = app(AssetManagerDepartmentScope::class);
            self::assertSame([35], array_keys($scope->departments($this->user)));
            foreach ([AssetResource::class, AssetCodexRenewal::class, AssetIpfoxyAccount::class] as $model) {
                $model::query()->delete();
                $table = (new $model)->getTable();
                $mine = DB::table($table)->insertGetId(['owner_department_id' => 35]);
                $other = DB::table($table)->insertGetId(['owner_department_id' => 13]);
                DB::table($table)->insert(['owner_department_id' => null]);
                self::assertSame([$mine], $scope->apply($model::query(), $this->user)->pluck('id')->all());
                self::assertFalse($scope->apply($model::query(), $this->user)->whereKey($other)->exists());
            }
            self::assertSame(35, $scope->owner($this->user, []));
            try {
                $scope->owner($this->user, ['owner_department_id' => 13]);
                self::fail('A child manager cannot write another department.');
            } catch (ValidationException $e) {
                self::assertArrayHasKey('owner_department_id', $e->errors());
            }
        }
    }

    public function test_only_full_managers_can_change_shared_quick_options_even_with_store_edit_permission(): void
    {
        (require database_path('migrations/2026_12_04_000003_create_assistant_store_department_permissions.php'))->up();
        (require database_path('migrations/2026_10_08_000005_create_assistant_domain_store_quick_options_table.php'))->up();
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')
            ->andReturn(['portal' => new Portal(['code' => 'zhuli']), 'user' => $this->user]);
        $controller = app(DomainStoreController::class);
        $option = ['field' => 'project', 'value' => 'Demo'];
        $request = Request::create('/domain-stores/quick-options', 'POST', $option);
        $this->memberships([[4, 'manager']]);
        self::assertSame(200, $controller->addQuickOption($request)->getStatusCode());

        foreach (['manager', 'deputy', 'member'] as $role) {
            $this->memberships([[35, $role]]);
            self::assertTrue(app(AssistantDomainStorePermissions::class)->forUser($this->user)['edit']);
            (new \ReflectionMethod($controller, 'ensureQuickOptionValuesAreAllowed'))
                ->invoke($controller, ['project' => 'Demo'], $this->user);
            foreach (['addQuickOption', 'removeQuickOption'] as $method) {
                try {
                    $controller->{$method}($request);
                    self::fail($method.' must reject child departments.');
                } catch (HttpException $e) {
                    self::assertSame(403, $e->getStatusCode());
                }
            }
        }
        $this->assertDatabaseHas('assistant_domain_store_quick_options', $option);
        $this->memberships([[4, 'deputy']]);
        self::assertSame(200, $controller->removeQuickOption($request)->getStatusCode());
        $this->assertDatabaseMissing('assistant_domain_store_quick_options', $option);
    }

    private function prepareMailboxSync(): AssistantEmailPurchaseSyncService
    {
        (require database_path('migrations/2026_12_04_000003_create_assistant_store_department_permissions.php'))->up();
        (require database_path('migrations/2026_09_30_000013_create_assistant_domain_store_tables.php'))->up();
        (require database_path('migrations/2026_10_13_000002_create_assistant_email_purchase_sync_tables.php'))->up();
        Schema::table('assistant_domain_stores', function (Blueprint $t): void {
            $t->string('email')->nullable();
            $t->boolean('email_purchased')->default(false);
            $t->unsignedBigInteger('last_operator_id')->nullable();
            $t->string('last_operator_name')->nullable();
        });
        foreach ([1 => 'Same@example.com', 2 => 'same@example.com', 3 => 'shared@example.com', 4 => 'other@example.com'] as $id => $address) {
            DB::table('assistant_domain_stores')->where('id', $id)->update(['email' => $address]);
        }
        config(['services.assistant.email_purchase' => [
            'sync_url' => 'https://mail.example.test/list', 'sync_token' => 'test',
        ]]);
        Http::preventStrayRequests();

        return app(AssistantEmailPurchaseSyncService::class);
    }

    public function test_scoped_mailbox_sync_does_not_replace_global_data_or_update_another_store_using_the_same_email(): void
    {
        $sync = $this->prepareMailboxSync();
        Http::fakeSequence()
            ->push(['data' => ['shared@example.com', 'other@example.com']])
            ->push(['data' => ['same@example.com', ' SAME@example.com ', 'unrelated@example.com']])
            ->push(['data' => ['same@example.com', 'shared@example.com']]);
        $this->memberships([[4, 'manager']]);
        self::assertFalse($sync->synchronize($this->user)['scoped']);
        $outside = fn () => DB::table('assistant_domain_stores')->whereIn('id', [2, 4])->orderBy('id')->get()->toArray();
        $untouched = $outside();
        $lastLog = AssistantDomainStoreChangeLog::query()->max('id');
        $snapshot = DB::table('assistant_email_purchase_records')->orderBy('id')->get();
        $this->travel(1)->minute();
        $this->memberships([[35, 'deputy']]);
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')
            ->andReturn(['portal' => new Portal(['code' => 'zhuli']), 'user' => $this->user]);
        $controller = app(DomainStoreController::class);
        $response = $controller->syncEmailPurchases(Request::create('/domain-stores/email-purchases/sync', 'POST'));
        self::assertSame(302, $response->getStatusCode());
        self::assertSame(__('assistant.domain_stores.messages.email_purchase_sync_scoped', [
            'source' => 1, 'matched' => 1, 'unmatched' => 1,
        ]), session('success'));
        self::assertEquals($untouched, $outside());
        self::assertEquals($snapshot, DB::table('assistant_email_purchase_records')->orderBy('id')->get());
        self::assertSame([1, 3], AssistantDomainStoreChangeLog::query()->where('id', '>', $lastLog)->orderBy('id')->pluck('domain_store_id')->all());
        self::assertSame([1 => 'current', 2 => 'never', 3 => 'missing', 4 => 'current'],
            $sync->statusesForStores(AssistantDomainStore::query()->orderBy('id')->get()));
        foreach ([1 => [1, 4], 0 => [2, 3]] as $purchased => $ids) {
            $query = AssistantDomainStore::query();
            $sync->applyPurchaseFilter($query, (bool) $purchased);
            self::assertSame($ids, $query->orderBy('id')->pluck('id')->all());
        }

        // Submitting the same address in a single or batch editor must keep the newer local value.
        $fill = new \ReflectionMethod($controller, 'fillEditedStore');
        foreach ([1 => true, 3 => false] as $id => $expected) {
            $store = AssistantDomainStore::query()->findOrFail($id);
            $fill->invoke($controller, $store, ['email' => strtolower($store->email), 'email_purchased' => !$expected]);
            self::assertSame($expected, $store->email_purchased);
            $fill->invoke($controller, $store, ['email' => 'changed@example.com', 'email_purchased' => !$expected]);
            self::assertSame(!$expected, $store->email_purchased);
        }

        $this->artisan('assistant:email-purchases:sync')->assertSuccessful();
        self::assertSame([1, 2, 3], AssistantDomainStore::query()->where('email_purchased', true)->orderBy('id')->pluck('id')->all());
        self::assertSame(__('assistant.domain_stores.messages.email_purchase_system_actor'), AssistantDomainStore::findOrFail(4)->last_operator_name);
        self::assertTrue($sync->isPurchased('same@example.com'));
        self::assertFalse($sync->isPurchased('other@example.com'));
    }

    public function test_partial_sync_does_not_initialize_the_global_email_list_and_cannot_be_started_by_members(): void
    {
        $sync = $this->prepareMailboxSync();
        Http::fakeSequence()->push(['data' => ['same@example.com', 'shared@example.com', 'other@example.com']]);
        $this->memberships([[35, 'member']]);
        try {
            $sync->synchronize($this->user);
            self::fail('Ordinary members cannot start a sync.');
        } catch (HttpException $e) {
            self::assertSame(403, $e->getStatusCode());
        }
        Http::assertNothingSent();
        $this->memberships([[35, 'manager']]);
        self::assertSame(['scoped' => true, 'source_count' => 2, 'matched_store_count' => 2, 'unmatched_store_count' => 0],
            $sync->synchronize($this->user));
        self::assertSame([1 => 'current', 2 => 'unsynced', 3 => 'current', 4 => 'unsynced'],
            $sync->statusesForStores(AssistantDomainStore::query()->orderBy('id')->get()));
        $this->assertDatabaseCount('assistant_email_purchase_records', 0);
    }

    public function test_mailbox_sync_without_authorized_stores_never_requests_the_source(): void
    {
        $sync = $this->prepareMailboxSync();
        Http::fake();
        $this->memberships([[35, 'manager']]);
        DB::table('assistant_domain_store_department_accesses')->where('department_id', 35)->delete();

        self::assertSame(['scoped' => true, 'source_count' => 0, 'matched_store_count' => 0, 'unmatched_store_count' => 0],
            $sync->synchronize($this->user));
        Http::assertNothingSent();
        $this->assertDatabaseCount('assistant_domain_store_change_logs', 0);
    }

    public function test_repeated_and_failed_department_sync_preserve_store_status_operators_and_history(): void
    {
        $sync = $this->prepareMailboxSync();
        $this->memberships([[35, 'manager']]);
        DB::table('assistant_domain_stores')->where('id', 3)->update(['email' => 'same@example.com']);
        Http::fakeSequence()
            ->push(['data' => ['same@example.com', 'other@example.com']])
            ->push(['data' => ['same@example.com']])
            ->pushStatus(503);
        $result = $sync->synchronize($this->user);
        self::assertSame(1, $result['source_count']);
        self::assertSame(2, $result['matched_store_count']);
        $before = DB::table('assistant_domain_stores')->orderBy('id')->get();
        $this->travel(1)->minute();
        self::assertSame($result, $sync->synchronize($this->user));

        \Illuminate\Support\Facades\Exceptions::fake();
        try {
            $sync->synchronize($this->user);
            self::fail('A failed source response must not count as an empty email list.');
        } catch (\RuntimeException $e) {
            self::assertSame('email_purchase_source_request_failed', $e->getMessage());
        }
        self::assertEquals($before, DB::table('assistant_domain_stores')->orderBy('id')->get());
        $this->assertDatabaseCount('assistant_domain_store_change_logs', 2);
        $this->assertDatabaseHas('assistant_email_purchase_syncs', ['status' => 'failed']);
    }

    public function test_domain_store_filter_choices_only_use_current_values_from_visible_stores(): void
    {
        $this->memberships([[35, 'manager']]);
        Schema::table('assistant_domain_stores', function (Blueprint $table): void {
            foreach (['team', 'project', 'erp', 'credit_card', 'wallet', 'paypal', 'other_payment'] as $field) {
                $table->string($field)->nullable();
            }
        });
        DB::table('assistant_domain_stores')->where('id', 1)->update([
            'team' => json_encode(['Team A', 'Shared Team']),
            'region' => 'xiamen',
            'project' => 'Visible Project',
            'erp' => json_encode(['Legacy ERP']),
            'wallet' => 'Wallet A',
        ]);
        DB::table('assistant_domain_stores')->where('id', 2)->update([
            'site_builder' => 'private-builder',
            'team' => json_encode(['Private Team']),
            'region' => 'yuguo',
            'project' => 'Private Project',
            'wallet' => 'Private Wallet',
        ]);
        DB::table('assistant_domain_stores')->where('id', 3)->update([
            'site_builder' => 'shopline',
            'team' => json_encode(['Shared Team']),
            'region' => 'shenzhen',
            'wallet' => 'Shared Wallet',
        ]);

        $controller = app(DomainStoreController::class);
        $method = new \ReflectionMethod($controller, 'visibleStoreFilterChoices');
        $choices = $method->invoke($controller, $this->user);

        self::assertSame(['shopify', 'shopline'], $choices['site_builder']);
        self::assertSame(['Shared Team', 'Team A'], $choices['team']);
        self::assertSame(['shenzhen', 'xiamen'], $choices['region']);
        self::assertSame(['Visible Project'], $choices['project']);
        self::assertSame(['Legacy ERP'], $choices['erp']);
        self::assertSame(['Shared Wallet', 'Wallet A'], $choices['wallet']);
        self::assertSame([], $choices['paypal']);

        $this->user->systemAdministrator = true;
        self::assertContains('Private Wallet', $method->invoke($controller, $this->user)['wallet']);
    }

    public function test_unset_region_filter_includes_only_visible_stores_with_no_region(): void
    {
        $this->memberships([[35, 'manager']]);
        $stores = DB::table('assistant_domain_stores');
        (clone $stores)->where('id', 2)->update(['region' => '']);
        (clone $stores)->where('id', 3)->update(['region' => '', 'site_builder' => 'shopline']);
        $stores->insert(['id' => 5, 'region' => 'xiamen']);
        DB::table('assistant_domain_store_department_accesses')->insert(['domain_store_id' => 5, 'department_id' => 35]);

        $controller = app(DomainStoreController::class);
        $parseFilters = new \ReflectionMethod($controller, 'filters');
        $storeQuery = new \ReflectionMethod($controller, 'storeQuery');
        $idsFor = function (array $params) use ($controller, $parseFilters, $storeQuery): array {
            $filters = $parseFilters->invoke($controller, Request::create('/domain-stores', 'GET', $params));

            return $storeQuery->invoke($controller, $this->user, $filters)->orderBy('id')->pluck('id')->all();
        };

        self::assertSame([1, 3, 5], $idsFor([]));
        self::assertSame([1, 3], $idsFor(['region' => '__unmatched__']));
        self::assertSame([1], $idsFor(['region' => '__unmatched__', 'site_builder' => ['shopify']]));
        self::assertSame([5], $idsFor(['region' => 'xiamen']));
    }

    public function test_shopify_analytics_team_options_use_all_visible_shopify_stores(): void
    {
        $this->memberships([[35, 'manager']]);
        Schema::table('assistant_domain_stores', function (Blueprint $table): void {
            $table->text('team')->nullable();
        });
        DB::table('assistant_domain_stores')->where('id', 1)->update(['team' => json_encode(['Team A', 'Shared'])]);
        DB::table('assistant_domain_stores')->where('id', 2)->update(['team' => json_encode(['Team B'])]);
        DB::table('assistant_domain_stores')->where('id', 3)->update(['team' => json_encode(['Shared', 'Team C'])]);
        DB::table('assistant_domain_stores')->insert(['id' => 5, 'site_builder' => 'shopline', 'team' => json_encode(['Other platform'])]);
        DB::table('assistant_domain_store_department_accesses')->insert(['domain_store_id' => 5, 'department_id' => 35]);

        $controller = app(ShopifyAnalyticsController::class);
        $method = new \ReflectionMethod($controller, 'visibleTeamOptions');

        self::assertSame(['Shared', 'Team A', 'Team C'], $method->invoke($controller, $this->user));
        $this->user->systemAdministrator = true;
        self::assertSame(['Shared', 'Team A', 'Team B', 'Team C'], $method->invoke($controller, $this->user));
    }

    public function test_fashion_analytics_team_options_follow_project_and_store_access(): void
    {
        $this->memberships([[35, 'manager']]);
        Schema::table('assistant_domain_stores', function (Blueprint $table): void {
            $table->text('team')->nullable();
            $table->string('project')->nullable();
        });

        DB::table('assistant_domain_stores')->insert([
            'id' => 5,
            'team' => json_encode(['Team Outside Project']),
        ]);
        DB::table('assistant_domain_store_department_accesses')->insert(['domain_store_id' => 5, 'department_id' => 35]);

        (require database_path('migrations/2026_12_21_000001_create_store_operation_histories.php'))->up();
        $controller = app(FashionStoreAnalyticsController::class);
        $method = new \ReflectionMethod($controller, 'stores');
        $operations = app(AssistantFashionOperationAnalyticsService::class);
        $visibleTeams = function (string $code) use ($controller, $method, $operations): array {
            $filters = [
                'projects' => $operations->projectNames($code), 'email_purchased' => '',
                'timezone' => 'Asia/Shanghai', 'from_date' => '2026-12-01', 'to_date' => '2026-12-07',
            ];
            return $operations->teams($method->invoke($controller, $this->user, $filters), $filters);
        };

        foreach (array_keys(OperationProjectCatalog::all()) as $projectCode) {
            $project = OperationProjectCatalog::get($projectCode);
            $projectName = OperationProjectCatalog::storeProjectNames($project)[0];
            $otherProject = OperationProjectCatalog::get($projectCode === 'fuzhuang' ? 'baokuan-fashion' : 'fuzhuang');
            DB::table('assistant_domain_stores')->where('id', 5)->update([
                'project' => OperationProjectCatalog::storeProjectNames($otherProject)[0],
            ]);

            foreach ([
                1 => ['Team A', 'Shared'],
                2 => ['Team B'],
                3 => ['Shared', 'Team C'],
                4 => ['Unassigned Store'],
            ] as $id => $teams) {
                DB::table('assistant_domain_stores')->where('id', $id)->update([
                    'project' => $projectName,
                    'team' => json_encode($teams),
                ]);
            }

            $this->user->systemAdministrator = false;
            self::assertSame(['Shared', 'Team A', 'Team C'], $visibleTeams($projectCode), $projectCode);
            $this->user->systemAdministrator = true;
            self::assertSame(['Shared', 'Team A', 'Team B', 'Team C', 'Unassigned Store'], $visibleTeams($projectCode), $projectCode);
        }
    }

    public function test_legacy_import_feedback_survives_the_report_loading_page(): void
    {
        $this->user->systemAdministrator = true;
        $portal = new Portal(['code' => 'zhuli']);
        $portal->setRelation('menus', collect());
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')
            ->andReturn(['portal' => $portal, 'user' => $this->user]);

        $request = Request::create('/assistant/fashion-operation-reports?project_code=danbao-general');
        $session = app('session.store');
        $session->flash('success', 'Imported');
        $session->flash('errors', 'Invalid import file');
        $session->ageFlashData();
        $request->setLaravelSession($session);

        $view = app(FashionOperationReportController::class)->index($request);
        self::assertSame('portals.assistant.fashion-operation-reports.lazy-loading', $view->name());
        $session->ageFlashData();
        self::assertSame('Imported', $session->get('success'));
        self::assertSame('Invalid import file', $session->get('errors'));

        $session->ageFlashData();
        self::assertFalse($session->hasAny(['success', 'errors']));
    }

    private function prepareDomainStoreSearch(): \Closure
    {
        $this->memberships([[35, 'manager']]);
        Schema::table('assistant_domain_stores', function (Blueprint $table): void {
            foreach ([
                'shop_name', 'domain', 'email', 'team', 'project', 'user_name', 'erp', 'credit_card',
                'wallet', 'paypal', 'other_payment', 'shop_login_url', 'payment_card', 'last_operator_name', 'remark',
            ] as $column) {
                $table->string($column)->nullable();
            }
            $table->unsignedBigInteger('owner_user_id')->nullable();
        });
        Schema::create('assistant_domain_store_change_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('domain_store_id');
            $table->string('event');
            $table->text('changes');
            $table->timestamps();
        });

        $controller = app(DomainStoreController::class);
        $filters = new \ReflectionMethod($controller, 'filters');
        $storeQuery = new \ReflectionMethod($controller, 'storeQuery');

        return function (array $parameters) use ($controller, $filters, $storeQuery): array {
            $request = Request::create('/', 'GET', $parameters);

            return $storeQuery->invoke($controller, $this->user, $filters->invoke($controller, $request))
                ->orderBy('id')->pluck('id')->all();
        };
    }

    public function test_only_original_and_current_xshoppy_names_match_within_the_users_scope(): void
    {
        $ids = $this->prepareDomainStoreSearch();
        foreach ([1 => 'xshoppy', 2 => 'xshoppy', 3 => 'shopify'] as $id => $builder) {
            DB::table('assistant_domain_stores')->where('id', $id)->update([
                'site_builder' => $builder, 'shop_name' => 'Current-'.$id, 'project' => 'Project',
            ]);
            foreach ([
                ['imported', null, 'First_Name'],
                ['updated', 'First_Name', 'Middle'],
                ['updated', 'Middle', 'Current-'.$id],
            ] as [$event, $before, $after]) {
                AssistantDomainStoreChangeLog::query()->create([
                    'domain_store_id' => $id, 'event' => $event,
                    'changes' => ['shop_name' => compact('before', 'after')],
                ]);
            }
        }

        $originals = AssistantDomainStore::query()
            ->addSelect(['original_shop_name' => app(AssistantDomainStoreHistoryService::class)->originalXshoppyNameQuery()])
            ->whereIn('id', [1, 3])->orderBy('id')->get()->pluck('original_shop_name', 'id')->all();
        self::assertSame([1 => 'First_Name', 3 => null], $originals);
        foreach (['keyword', 'shop_name'] as $filter) {
            self::assertSame([1], $ids([$filter => 'first_na']));
            self::assertSame([], $ids([$filter => 'Middle']));
            self::assertSame([1, 3], $ids([$filter => 'Current']));
            self::assertSame([], $ids([$filter => 'First_Name', 'project' => ['Other']]));
            self::assertSame([], $ids([$filter => 'First%Name']));
        }
        self::assertSame([1, 3], $ids(['keyword' => 'First_Name,Current-3']));
    }

    public function test_xshoppy_name_uses_the_first_valid_log_and_falls_back_to_the_first_rename(): void
    {
        $ids = $this->prepareDomainStoreSearch();
        DB::table('assistant_domain_stores')->whereIn('id', [1, 3])->update([
            'site_builder' => 'XShoppy', 'shop_name' => 'Now',
        ]);
        foreach ([
            [1, 'updated', 'Later', 'Now', '2026-11-02'],
            [1, 'created', null, 'Start', '2026-11-01'],
            [3, 'imported', null, '  ', '2026-11-01'],
            [3, 'updated', null, 'Unknown', '2026-11-01'],
            [3, 'updated', 'Earliest', 'Second', '2026-11-02'],
            [3, 'updated', 'Second', 'Now', '2026-11-02'],
        ] as [$id, $event, $before, $after, $date]) {
            AssistantDomainStoreChangeLog::query()->forceCreate([
                'domain_store_id' => $id, 'event' => $event, 'created_at' => $date,
                'changes' => ['shop_name' => compact('before', 'after')],
            ]);
        }
        self::assertSame([1], $ids(['shop_name' => 'Start']));
        self::assertSame([], $ids(['shop_name' => 'Later']));
        self::assertSame([3], $ids(['keyword' => 'Earliest']));
        self::assertSame([], $ids(['keyword' => 'Second']));
    }

    public function test_domain_store_keyword_search_includes_history_within_the_users_scope(): void
    {
        $ids = $this->prepareDomainStoreSearch();
        DB::table('assistant_domain_stores')->where('id', 1)->update([
            'domain' => 'current.example', 'team' => json_encode(['Current Team']), 'project' => 'Current Project',
        ]);

        $changes = [
            'domain' => ['before' => 'old.example', 'after' => 'intermediate.example'],
            'team' => ['before' => ['厦门运营团队', 'Shenzhen'], 'after' => ['Current Team']],
            'project' => ['before' => 'Legacy_Project', 'after' => 'Current Project'],
            'remark' => ['before' => 'private-note', 'after' => null],
        ];
        foreach ([
            [1, 'updated', $changes],
            [1, 'updated', ['domain' => ['before' => 'intermediate.example', 'after' => 'current.example']]],
            [2, 'updated', $changes],
            [3, 'imported', $changes],
        ] as [$storeId, $event, $history]) {
            AssistantDomainStoreChangeLog::query()->create([
                'domain_store_id' => $storeId, 'event' => $event, 'changes' => $history,
            ]);
        }

        foreach (['old.example', 'intermediate.example', 'current.example', '厦门运营', 'Legacy_Project', 'old.example,厦门运营'] as $keyword) {
            self::assertSame([1], $ids(['keyword' => $keyword]), $keyword);
        }
        self::assertSame([], $ids(['keyword' => 'private-note']));
        self::assertSame([], $ids(['keyword' => 'LegacyXProject']));
        self::assertSame([], $ids(['domain' => 'old.example']));
        self::assertSame([], $ids(['keyword' => 'old.example', 'team' => ['厦门运营团队']]));
        self::assertSame([], $ids(['keyword' => 'old.example', 'project' => ['Legacy_Project']]));
        self::assertSame([1], $ids(['keyword' => 'old.example', 'project' => ['Current Project']]));
    }

    public function test_root_managers_deputies_and_system_admin_keep_full_access(): void
    {
        foreach (['manager', 'deputy'] as $position) {
            $this->memberships([[4, $position]]);
            self::assertTrue($this->authorization->canManageAllDomainStores($this->user));
            self::assertTrue($this->authorization->canManageQuickOptions($this->user));
            self::assertTrue($this->authorization->canSyncEmailPurchases($this->user));
            self::assertSame([1, 2, 3, 4], $this->storeIds(DomainStoreController::class, 'scopedStoreQuery'));
            self::assertSame([1, 2, 3, 4], $this->storeIds(ShopifyAnalyticsController::class, 'visibleShopifyStores'));
            self::assertTrue(app(AssetManagerDepartmentScope::class)->all($this->user));
        }
        $this->memberships([]);
        $this->user->systemAdministrator = true;
        self::assertTrue($this->authorization->canManageAllDomainStores($this->user));
        self::assertTrue($this->authorization->canManageQuickOptions($this->user));
        self::assertTrue($this->authorization->canSyncEmailPurchases($this->user));
        self::assertSame([1, 2, 3, 4], $this->storeIds(ShopifyAnalyticsController::class, 'visibleShopifyStores'));
    }

    public function test_root_member_plus_child_manager_does_not_gain_full_access(): void
    {
        $this->memberships([[4, 'member'], [35, 'manager']]);
        self::assertFalse($this->authorization->canManageAllDomainStores($this->user));
        self::assertFalse($this->authorization->canManageQuickOptions($this->user));
        self::assertTrue($this->authorization->canSyncEmailPurchases($this->user));
        self::assertSame([1, 3], $this->storeIds(ShopifyAnalyticsController::class, 'visibleShopifyStores'));
        $this->memberships([[35, 'member']]);
        self::assertFalse($this->authorization->canManageQuickOptions($this->user));
        self::assertFalse($this->authorization->canSyncEmailPurchases($this->user));
        self::assertSame([1, 3], $this->storeIds(ShopifyAnalyticsController::class, 'visibleShopifyStores'));
    }

    public function test_other_root_managers_and_ambiguous_child_memberships_do_not_gain_full_access(): void
    {
        $this->memberships([[99, 'manager']]);
        self::assertFalse($this->authorization->canSyncEmailPurchases($this->user));
        self::assertFalse($this->authorization->canManageAllDomainStores($this->user));
        self::assertSame([], $this->storeIds(ShopifyAnalyticsController::class, 'visibleShopifyStores'));
        $this->memberships([[35, 'manager'], [13, 'deputy']]);
        self::assertFalse($this->authorization->canSyncEmailPurchases($this->user));
        self::assertFalse($this->authorization->canManageAllDomainStores($this->user));
        self::assertSame([], $this->storeIds(ShopifyAnalyticsController::class, 'visibleShopifyStores'));
    }
}
