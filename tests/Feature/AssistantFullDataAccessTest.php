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
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\AssistantStoreOwnerService;
use App\Portals\Assistant\AssistantStoreOwnerTimelineService;
use App\Portals\Assistant\AssistantStoreTeamService;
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
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AssistantFullDataAccessTest extends TestCase
{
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
        $permissions = app(AssistantDomainStorePermissions::class);
        $defaults = array_fill_keys(AssistantDomainStorePermissions::ACTIONS, true);
        $disabled = array_fill_keys(AssistantDomainStorePermissions::ACTIONS, false);
        $portal = new Portal(['code' => 'zhuli']);
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')
            ->andReturn(['portal' => $portal, 'user' => $this->user]);
        $controller = app(DomainStoreController::class);

        $this->memberships([[4, 'deputy']]);
        self::assertFalse($permissions->forConfiguration($this->user)[35]['assign_owner']);
        $settingsRequest = Request::create('/domain-stores/department-permissions/35', 'PUT', [
            'permissions' => array_fill_keys(AssistantDomainStorePermissions::ACTIONS, '0'),
        ]);
        self::assertSame(302, $controller->updateDepartmentOperationPermissions($settingsRequest, 35)->getStatusCode());
        self::assertSame($disabled, $permissions->forConfiguration($this->user)[35]);
        self::assertSame($defaults, $permissions->forUser($this->user));

        $this->memberships([[13, 'manager']]);
        self::assertSame($defaults, $permissions->forUser($this->user));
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

    public function test_store_ownership_can_be_granted_without_edit_and_keeps_the_store_scope(): void
    {
        foreach ([
            '2026_12_04_000003_create_assistant_store_department_permissions.php',
            '2026_12_04_000004_add_assign_owner_to_assistant_store_department_permissions.php',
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
        self::assertTrue($permissions->forConfiguration($this->user)[35]['assign_owner']);
        $permissions->save($this->user, 35, [...$disabled, 'assign_owner' => true]);
        $this->user->systemAdministrator = false;
        self::assertSame([...$disabled, 'assign_owner' => true], $permissions->forUser($this->user));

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
        $controller->edit(Request::create('/domain-stores/3/edit'), AssistantDomainStore::query()->findOrFail(3));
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

    public function test_store_ownership_permission_controls_all_history_time_edits(): void
    {
        foreach ([
            '2026_12_04_000003_create_assistant_store_department_permissions.php',
            '2026_12_04_000004_add_assign_owner_to_assistant_store_department_permissions.php',
            '2026_10_30_000003_create_assistant_domain_store_owner_histories.php',
        ] as $migrationFile) {
            (require database_path('migrations/'.$migrationFile))->up();
        }
        Schema::create('assistant_domain_store_change_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('domain_store_id');
            $table->timestamps();
        });
        DB::table('assistant_store_department_permissions')->insert([
            'department_id' => 35, 'edit' => false, 'assign_owner' => true, 'updated_by' => $this->user->getKey(),
        ]);
        $this->memberships([[35, 'manager']]);
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')
            ->andReturn(['portal' => new Portal(['code' => 'zhuli']), 'user' => $this->user]);
        $timeline = $this->mock(AssistantStoreOwnerTimelineService::class);
        $timeline->shouldReceive('reschedule')->twice();
        $controller = app(DomainStoreController::class);
        $store = AssistantDomainStore::query()->findOrFail(3);
        $histories = collect(['baseline', 'assigned'])->map(
            fn (string $event, int $index) => AssistantDomainStoreOwnerHistory::query()->create([
                'assistant_domain_store_id' => $store->getKey(),
                'event' => $event,
                'effective_from' => '2026-01-0'.($index + 1).' 00:00:00',
            ]),
        );

        $historyRequest = Request::create('/domain-stores/3/history', 'GET', ['scope' => 'owner']);
        $html = $controller->history($historyRequest, $store)->getData(true)['html'];
        self::assertSame(2, substr_count($html, 'data-owner-history-time-form'));

        $updateRequest = Request::create('/domain-stores/3/owner-histories/effective-time', 'PATCH', [
            'effective_from' => '2025-12-31T12:00',
        ]);
        foreach ($histories as $history) {
            self::assertSame(200, $controller->updateOwnerHistoryEffectiveTime($updateRequest, $store, $history)->getStatusCode());
        }

        DB::table('assistant_store_department_permissions')->where('department_id', 35)->update(['assign_owner' => false]);
        $html = $controller->history($historyRequest, $store)->getData(true)['html'];
        self::assertStringNotContainsString('data-owner-history-time-form', $html);

        $this->expectException(HttpException::class);
        $controller->updateOwnerHistoryEffectiveTime($updateRequest, $store, $histories->first());
    }

    public function test_child_managers_and_deputies_are_scoped_across_domain_stores_shopify_and_assets(): void
    {
        foreach (['manager', 'deputy'] as $position) {
            $this->memberships([[35, $position]]);
            self::assertFalse($this->authorization->canManageAllDomainStores($this->user));
            self::assertTrue($this->authorization->canManageQuickOptions($this->user));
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

        $controller = app(FashionStoreAnalyticsController::class);
        $method = new \ReflectionMethod($controller, 'visibleTeamOptions');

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
            self::assertSame(['Shared', 'Team A', 'Team C'], $method->invoke($controller, $this->user, $project), $projectCode);
            $this->user->systemAdministrator = true;
            self::assertSame(['Shared', 'Team A', 'Team B', 'Team C', 'Unassigned Store'], $method->invoke($controller, $this->user, $project), $projectCode);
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

    public function test_domain_store_keyword_search_includes_history_within_the_users_scope(): void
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

        $controller = app(DomainStoreController::class);
        $filters = new \ReflectionMethod($controller, 'filters');
        $storeQuery = new \ReflectionMethod($controller, 'storeQuery');
        $ids = function (array $parameters) use ($controller, $filters, $storeQuery): array {
            $request = Request::create('/', 'GET', $parameters);

            return $storeQuery->invoke($controller, $this->user, $filters->invoke($controller, $request))
                ->orderBy('id')->pluck('id')->all();
        };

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
            self::assertSame([1, 2, 3, 4], $this->storeIds(DomainStoreController::class, 'scopedStoreQuery'));
            self::assertSame([1, 2, 3, 4], $this->storeIds(ShopifyAnalyticsController::class, 'visibleShopifyStores'));
            self::assertTrue(app(AssetManagerDepartmentScope::class)->all($this->user));
        }
        $this->memberships([]);
        $this->user->systemAdministrator = true;
        self::assertTrue($this->authorization->canManageAllDomainStores($this->user));
        self::assertSame([1, 2, 3, 4], $this->storeIds(ShopifyAnalyticsController::class, 'visibleShopifyStores'));
    }

    public function test_root_member_plus_child_manager_does_not_gain_full_access(): void
    {
        $this->memberships([[4, 'member'], [35, 'manager']]);
        self::assertFalse($this->authorization->canManageAllDomainStores($this->user));
        self::assertTrue($this->authorization->canManageQuickOptions($this->user));
        self::assertSame([1, 3], $this->storeIds(ShopifyAnalyticsController::class, 'visibleShopifyStores'));
        $this->memberships([[35, 'member']]);
        self::assertFalse($this->authorization->canManageQuickOptions($this->user));
        self::assertSame([1, 3], $this->storeIds(ShopifyAnalyticsController::class, 'visibleShopifyStores'));
    }

    public function test_other_root_managers_and_ambiguous_child_memberships_do_not_gain_full_access(): void
    {
        $this->memberships([[99, 'manager']]);
        self::assertFalse($this->authorization->canManageAllDomainStores($this->user));
        self::assertSame([], $this->storeIds(ShopifyAnalyticsController::class, 'visibleShopifyStores'));
        $this->memberships([[35, 'manager'], [13, 'deputy']]);
        self::assertFalse($this->authorization->canManageAllDomainStores($this->user));
        self::assertSame([], $this->storeIds(ShopifyAnalyticsController::class, 'visibleShopifyStores'));
    }
}
