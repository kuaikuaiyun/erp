<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\AssistantDomainStoreChangeLog;
use App\Models\AssetResource;
use App\Models\AssetCodexRenewal;
use App\Models\AssetIpfoxyAccount;
use App\Models\Department;
use App\Models\Portal;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantDomainStorePermissions;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\Http\Controllers\DomainStoreController;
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
        });
        Schema::create('admin_role_users', function (Blueprint $t): void {
            $t->unsignedBigInteger('role_id'); $t->unsignedBigInteger('user_id'); $t->string('position');
            $t->string('position_slot')->nullable(); $t->boolean('is_primary')->default(false); $t->timestamps();
        });
        Schema::create('assistant_domain_stores', function (Blueprint $t): void {
            $t->id(); $t->string('site_builder')->default('shopify'); $t->timestamps();
        });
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
        $permissions = app(AssistantDomainStorePermissions::class);
        $defaults = array_fill_keys(AssistantDomainStorePermissions::ACTIONS, true);
        $disabled = array_fill_keys(AssistantDomainStorePermissions::ACTIONS, false);
        $portal = new Portal(['code' => 'zhuli']);
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')
            ->andReturn(['portal' => $portal, 'user' => $this->user]);
        $controller = app(DomainStoreController::class);

        $this->memberships([[4, 'deputy']]);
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
            'ownerOptions' => [], 'assignOwnerBatch' => [], 'clearOwnerBatch' => [],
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
            'project' => 'Visible Project',
            'erp' => json_encode(['Legacy ERP']),
            'wallet' => 'Wallet A',
        ]);
        DB::table('assistant_domain_stores')->where('id', 2)->update([
            'site_builder' => 'private-builder',
            'team' => json_encode(['Private Team']),
            'project' => 'Private Project',
            'wallet' => 'Private Wallet',
        ]);
        DB::table('assistant_domain_stores')->where('id', 3)->update([
            'site_builder' => 'shopline',
            'team' => json_encode(['Shared Team']),
            'wallet' => 'Shared Wallet',
        ]);

        $controller = app(DomainStoreController::class);
        $method = new \ReflectionMethod($controller, 'visibleStoreFilterChoices');
        $choices = $method->invoke($controller, $this->user);

        self::assertSame(['shopify', 'shopline'], $choices['site_builder']);
        self::assertSame(['Shared Team', 'Team A'], $choices['team']);
        self::assertSame(['Visible Project'], $choices['project']);
        self::assertSame(['Legacy ERP'], $choices['erp']);
        self::assertSame(['Shared Wallet', 'Wallet A'], $choices['wallet']);
        self::assertSame([], $choices['paypal']);

        $this->user->systemAdministrator = true;
        self::assertContains('Private Wallet', $method->invoke($controller, $this->user)['wallet']);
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
