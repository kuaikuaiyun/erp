<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceDingTalkSession;
use App\Http\Middleware\RequireSystemAdministrator;
use App\Models\AdminUser;
use App\Models\Department;
use App\Models\Portal;
use App\PaymentCollection\DashboardController;
use App\Services\OperationTaskPendingCountService;
use Carbon\CarbonImmutable;
use Encore\Admin\Layout\Content;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PaymentCollectionTest extends TestCase
{
    private const URL = '/api/integrations/v1/payment-collection';
    private const TOKEN = 'local-test-token-12345678901234567890';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'payment_collection.token' => self::TOKEN,
        ]);
        (require database_path('migrations/2026_12_07_190000_create_payment_collection_tables.php'))->up();
        (require database_path('migrations/2026_12_08_200000_create_payment_collection_schedules.php'))->up();
        (require database_path('migrations/2026_12_08_210000_add_payment_collection_amounts.php'))->up();
        (require database_path('migrations/2026_12_08_220000_add_payment_collection_interception_rate.php'))->up();
        Schema::create('dingtalk_companies', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('corp_id')->nullable();
            $table->boolean('enabled')->default(true);
            $table->softDeletes();
        });
        (require database_path('migrations/2026_12_08_230000_create_payment_collection_company_bindings.php'))->up();
        $this->portalBindingsMigration()->up();
        CarbonImmutable::setTestNow('2026-12-07 10:00:00 UTC');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function snapshot(array $overrides = []): array
    {
        return $overrides + [
            'batch_id' => (string) Str::uuid(), 'project_key' => 'sample-project',
            'project_name' => 'Test project', 'channel_name' => 'Test channel', 'provider' => 'payzl',
            'stat_date' => '2026-12-07', 'attempted_at' => '2026-12-07T09:32:00.000000Z', 'status' => 'success',
            'covered_until' => '2026-12-07 17:30:00', 'currency' => 'GBP',
            'totals' => ['total_orders' => 20, 'success_orders' => 12, 'rate_orders' => 15],
            'details' => [['site' => 'example.test', 'dimension' => 'site', 'total_orders' => 20, 'success_orders' => 12, 'rate_orders' => 15]],
        ];
    }

    public function test_upload_auth_and_idempotency(): void
    {
        $payload = $this->snapshot();
        $this->postJson(self::URL, $payload)->assertUnauthorized();
        $this->withToken(self::TOKEN)->postJson(self::URL, $payload)->assertOk()->assertJsonPath('result', 'updated');
        $this->postJson(self::URL, $payload)->assertOk()->assertJsonPath('result', 'duplicate');
        $this->postJson(self::URL, ['project_name' => 'Different'] + $payload)->assertConflict();
        $this->assertDatabaseCount('payment_collection_batches', 1);
        $this->assertDatabaseCount('payment_collection_daily', 1);
        $this->assertDatabaseCount('payment_collection_details', 1);
        $this->assertDatabaseHas('payment_collection_daily', ['rate_orders' => 15, 'total_orders' => 20]);
    }

    public function test_fintrixtech_accepts_order_currency_amounts_and_deduplicated_denominator(): void
    {
        $totals = [
            'total_orders' => 5, 'success_orders' => 2, 'rate_orders' => 4,
            'amounts' => [['currency' => 'AUD', 'total_amount' => '70.00', 'success_amount' => '25.00', 'success_orders' => 2]],
        ];
        $this->withToken(self::TOKEN)->postJson(self::URL, $this->snapshot([
            'provider' => 'fintrixtech', 'totals' => $totals,
            'details' => [['site' => 'Visa', 'dimension' => 'cardType'] + $totals],
        ]))->assertOk()->assertJsonPath('result', 'updated');
        $this->assertDatabaseHas('payment_collection_daily', [
            'provider' => 'fintrixtech', 'total_orders' => 5, 'rate_orders' => 4,
        ]);
        $this->assertDatabaseHas('payment_collection_details', ['site' => 'Visa', 'dimension' => 'cardType']);
    }

    public function test_adyen_accepts_original_currencies_and_payment_methods(): void
    {
        $totals = [
            'total_orders' => 29, 'success_orders' => 27, 'rate_orders' => 29,
            'amounts' => [
                ['currency' => 'USD', 'total_amount' => '1012.39', 'success_amount' => '943.97', 'success_orders' => 23],
                ['currency' => 'GBP', 'total_amount' => '73.92', 'success_amount' => '73.92', 'success_orders' => 3],
                ['currency' => 'ILS', 'total_amount' => '97.76', 'success_amount' => '97.76', 'success_orders' => 1],
            ],
        ];
        $this->withToken(self::TOKEN)->postJson(self::URL, $this->snapshot([
            'provider' => 'adyen', 'currency' => null, 'totals' => $totals,
            'details' => [
                ['site' => 'Apple Pay - Visa', 'dimension' => 'hppPaymentMethod',
                    'total_orders' => 23, 'success_orders' => 23, 'rate_orders' => 23],
                ['site' => 'Card declined', 'dimension' => 'failureReason',
                    'total_orders' => 2, 'success_orders' => 0, 'rate_orders' => null],
            ],
        ]))->assertOk()->assertJsonPath('result', 'updated');

        $this->assertDatabaseHas('payment_collection_daily', [
            'provider' => 'adyen', 'total_orders' => 29, 'success_orders' => 27, 'rate_orders' => 29,
        ]);
        $this->assertDatabaseHas('payment_collection_details', ['site' => 'Apple Pay - Visa', 'dimension' => 'hppPaymentMethod']);
        $id = DB::table('payment_collection_daily')->where('provider', 'adyen')->value('id');
        $failure = app(\App\PaymentCollection\DashboardData::class)->details($id)->firstWhere('dimension', 'failureReason');
        $this->assertSame('Card declined', $failure->site);
        $this->assertSame(2, $failure->total_orders);
        $this->assertTrue(app(\App\PaymentCollection\DashboardData::class)->overview()['projects']->first()['failure_details']);
    }

    public function test_old_coverage_cannot_replace_latest_snapshot_and_failed_attempt_preserves_counts(): void
    {
        $this->withToken(self::TOKEN)->postJson(self::URL, $this->snapshot())->assertOk();
        $verification = $this->snapshot(['status' => 'verification', 'attempted_at' => '2026-12-07T09:45:00.000000Z']);
        unset($verification['covered_until'], $verification['currency'], $verification['totals'], $verification['details']);
        $this->postJson(self::URL, $verification)->assertOk()->assertJsonPath('result', 'status_saved');
        $this->postJson(self::URL, $this->snapshot([
            'attempted_at' => '2026-12-07T09:10:00.000000Z', 'covered_until' => '2026-12-07 17:00:00', 'details' => [],
        ]))->assertOk()->assertJsonPath('result', 'stale');
        $this->assertDatabaseHas('payment_collection_daily', [
            'status' => 'verification', 'covered_until' => '2026-12-07 17:30:00', 'rate_orders' => 15,
        ]);
        $this->assertDatabaseCount('payment_collection_details', 1);

        $this->postJson(self::URL, $this->snapshot([
            'attempted_at' => '2026-12-07T09:50:00.000000Z', 'covered_until' => '2026-12-07 17:45:00',
            'totals' => ['total_orders' => 25, 'success_orders' => 20, 'rate_orders' => null, 'reported_rate' => '88.02'],
            'details' => [],
        ]))->assertOk()->assertJsonPath('result', 'updated');
        $this->assertDatabaseHas('payment_collection_daily', ['status' => 'success', 'rate_orders' => null, 'reported_rate' => '88.02']);
        $this->assertDatabaseCount('payment_collection_details', 0);
    }

    public function test_a_zero_order_snapshot_is_a_success_and_invalid_coverage_is_rejected(): void
    {
        $this->withToken(self::TOKEN)->postJson(self::URL, $this->snapshot([
            'totals' => ['total_orders' => 0, 'success_orders' => 0, 'rate_orders' => 0], 'details' => [],
        ]))->assertOk();
        $this->postJson(self::URL, $this->snapshot(['covered_until' => '2026-12-08 00:00:00']))->assertUnprocessable();
        $this->assertDatabaseHas('payment_collection_daily', ['status' => 'success', 'rate_orders' => 0]);
        $this->assertDatabaseCount('payment_collection_batches', 1);
    }

    public function test_fortunex_payment_method_is_accepted_and_exposed_with_its_own_dashboard_label(): void
    {
        $method = [
            'site' => 'Wallet', 'dimension' => 'hppPaymentMethod',
            'total_orders' => 20, 'success_orders' => 12, 'rate_orders' => 15,
        ];
        $this->withToken(self::TOKEN)->postJson(self::URL, $this->snapshot([
            'provider' => 'fortunex',
            'details' => [array_replace($method, ['dimension' => 'invalid'])],
        ]))->assertUnprocessable()->assertJsonValidationErrors('details.0.dimension');
        $this->postJson(self::URL, $this->snapshot([
            'provider' => 'fortunex', 'details' => [$method, array_replace($method, ['dimension' => 'cardType'])],
        ]))->assertOk()->assertJsonPath('result', 'updated');

        $id = DB::table('payment_collection_daily')->value('id');
        $request = Request::create('/configuration/payment-collection', 'GET', ['detail' => $id]);
        $details = app(DashboardController::class)->index($request, new Content)->getData(true);
        $this->assertSame('hppPaymentMethod', $details[0]['dimension']);
        $this->assertSame('cardType', $details[1]['dimension']);
        $this->assertSame('支付方式', __('payment_collection.dimensions.hppPaymentMethod', [], 'zh-CN'));
        $this->assertSame('Payment method', __('payment_collection.dimensions.hppPaymentMethod', [], 'en'));
    }

    public function test_dashboard_view_renders_in_the_default_locale(): void
    {
        $endpoint = route(config('admin.route.prefix').'.configuration.payment-collection');
        $view = view('admin.configuration.payment-collection', [
            'projects' => collect(), 'channels' => collect(), 'days' => ['today' => '2026-12-07', 'yesterday' => '2026-12-06'],
            'companies' => collect(),
        ])->render();
        $this->assertStringContainsString('data-payment-collection', $view);
        $this->assertStringContainsString('class="flt-card flt-filters" data-loading="off"', $view);
        $this->assertStringContainsString($endpoint, $view);
        $this->assertStringContainsString('data-payment-all', $view);
        $this->assertStringContainsString('data-payment-jump data-loading="off"', $view);
        $this->assertStringContainsString('data-payment-summary="today"', $view);
        $this->assertStringContainsString('data-payment-summary="yesterday"', $view);
        $this->assertStringContainsString('data-payment-bind-open', $view);
        $this->assertStringContainsString('name="project_key"', $view);
        $this->assertStringContainsString('name="portal_codes[]"', $view);
    }

    public function test_company_bindings_are_many_to_many_and_saves_only_change_the_selected_company_and_project(): void
    {
        $this->withToken(self::TOKEN)->postJson(self::URL, $this->snapshot())->assertOk();
        $this->postJson(self::URL, $this->snapshot(['project_key' => 'other-project']))->assertOk();
        $first = DB::table('dingtalk_companies')->insertGetId(['name' => 'First company']);
        $second = DB::table('dingtalk_companies')->insertGetId(['name' => 'Second company']);
        $route = config('admin.route.prefix').'.configuration.payment-collection.company-bindings';
        $this->assertContains(RequireSystemAdministrator::class, app('router')->getRoutes()->getByName($route)->gatherMiddleware());
        $url = route($route);
        $this->withoutMiddleware();

        $firstBatch = ['company_id' => $first, 'project_key' => 'sample-project', 'add' => ['fuzhuang', 'yunying'], 'remove' => []];
        $this->putJson($url, $firstBatch)->assertOk()->assertJsonPath('portal_codes', ['fuzhuang', 'yunying']);
        $this->putJson($url, $firstBatch)->assertOk();
        $secondBatch = ['company_id' => $second, 'project_key' => 'sample-project', 'add' => ['fuzhuang'], 'remove' => []];
        $this->putJson($url, $secondBatch)->assertOk();
        $this->putJson($url, array_replace($secondBatch, ['company_id' => $first, 'project_key' => 'other-project']))->assertOk();
        $this->assertDatabaseCount('payment_collection_portal_bindings', 4);
        $this->assertSame(['fuzhuang'], $this->dashboardData()['companies']->firstWhere('id', (string) $second)['portal_codes_by_project']['sample-project']);

        $this->putJson($url, array_replace($firstBatch, ['add' => [], 'remove' => ['fuzhuang']]))
            ->assertOk()->assertJsonPath('portal_codes', ['yunying']);
        $this->assertDatabaseHas('payment_collection_portal_bindings', ['company_id' => $second, 'project_key' => 'sample-project']);
        $this->assertDatabaseHas('payment_collection_portal_bindings', [
            'company_id' => $first, 'portal_code' => 'yunying', 'project_key' => 'sample-project',
        ]);
        $this->putJson($url, array_replace($firstBatch, ['add' => [], 'remove' => ['yunying']]))
            ->assertOk()->assertJsonPath('portal_codes', []);
        $this->assertDatabaseHas('payment_collection_portal_bindings', [
            'company_id' => $first, 'portal_code' => 'fuzhuang', 'project_key' => 'other-project',
        ]);
        $this->assertDatabaseCount('payment_collection_portal_bindings', 2);
        $this->assertDatabaseCount('payment_collection_daily', 2);
    }

    public function test_invalid_binding_changes_leave_existing_bindings_intact(): void
    {
        $this->withToken(self::TOKEN)->postJson(self::URL, $this->snapshot())->assertOk();
        $company = DB::table('dingtalk_companies')->insertGetId(['name' => 'Company']);
        $disabled = DB::table('dingtalk_companies')->insertGetId(['name' => 'Disabled', 'corp_id' => 'disabled', 'enabled' => false]);
        $url = route(config('admin.route.prefix').'.configuration.payment-collection.company-bindings');
        $this->withoutMiddleware();
        $binding = ['company_id' => $company, 'project_key' => 'sample-project', 'add' => ['fuzhuang'], 'remove' => []];
        $this->putJson($url, $binding)->assertOk();
        $this->putJson($url, array_replace($binding, ['company_id' => $disabled]))
            ->assertUnprocessable()->assertJsonValidationErrors('company_id');
        $this->putJson($url, array_replace($binding, ['project_key' => 'unknown-project']))
            ->assertUnprocessable()->assertJsonValidationErrors('project_key');
        $this->putJson($url, array_replace($binding, ['remove' => ['fuzhuang']]))
            ->assertUnprocessable()->assertJsonValidationErrors('add');
        $this->putJson($url, array_replace($binding, ['add' => ['baokuan-general']]))
            ->assertUnprocessable()->assertJsonValidationErrors('add.0');
        $this->assertDatabaseCount('payment_collection_portal_bindings', 1);
        $this->assertDatabaseHas('payment_collection_portal_bindings', ['company_id' => $company, 'project_key' => 'sample-project']);
    }

    public function test_operation_portals_use_the_signed_in_company_for_dashboard_and_details(): void
    {
        $operator = $this->installOperationDashboard();
        $this->withToken(self::TOKEN)->postJson(self::URL, $this->snapshot([
            'project_name' => 'Company A project', 'channel_name' => 'Company A channel',
        ]))->assertOk();
        $this->postJson(self::URL, $this->snapshot([
            'project_key' => 'other-project', 'project_name' => 'Company B project', 'channel_name' => 'Company B channel',
            'details' => [[
                'site' => 'private.example.test', 'dimension' => 'site',
                'total_orders' => 20, 'success_orders' => 12, 'rate_orders' => 15,
            ]],
        ]))->assertOk();
        $projectA = DB::table('payment_collection_daily')->where('project_key', 'sample-project')->value('id');
        $projectB = DB::table('payment_collection_daily')->where('project_key', 'other-project')->value('id');
        $companyA = DB::table('dingtalk_companies')->insertGetId(['name' => 'Company A', 'enabled' => false]);
        $companyB = DB::table('dingtalk_companies')->insertGetId(['name' => 'Company B']);
        DB::table('payment_collection_company_bindings')->insert([
            ['company_id' => $companyA, 'project_key' => 'sample-project'],
            ['company_id' => $companyB, 'project_key' => 'other-project'],
        ]);
        $this->portalBindingsMigration()->down();
        $this->portalBindingsMigration()->up();

        $operator->company_id = $companyA;
        $operator->save();
        $this->actingAs($operator, config('admin.auth.guard'));

        $fashion = 'http://fuzhuang.erp.test/fashion/payment-dashboard';
        $general = 'http://danbao-general.erp.test/danbao-general/payment-dashboard';
        $shopify = 'http://yunying.erp.test/operation/payment-dashboard';
        $this->get($shopify)->assertOk()->assertSee(__('payment_collection.portal.no_projects'))->assertDontSee('Company A project');
        $this->getJson($shopify.'?detail='.$projectA)->assertNotFound();
        DB::table('payment_collection_portal_bindings')->insert([
            'company_id' => $companyA, 'portal_code' => 'yunying', 'project_key' => 'other-project',
        ]);
        $this->get($shopify)->assertOk()->assertSee('Company B project')->assertDontSee('Company A project');
        $this->getJson($shopify.'?detail='.$projectB)->assertOk()->assertJsonPath('0.site', 'private.example.test');
        $this->getJson($shopify.'?detail='.$projectA)->assertNotFound();
        $this->getJson('http://fuzhuang.erp.test/operation/payment-dashboard?detail='.$projectB)->assertNotFound();
        foreach ([$fashion, $general] as $url) {
            $this->get($url.'?company_id='.$companyB)->assertOk()
                ->assertSee(__('payment_collection.portal.title'))
                ->assertSee('data-endpoint="'.$url.'"', false)
                ->assertSee('data-payment-all')
                ->assertSee('data-payment-jump')
                ->assertSee('Company A project')
                ->assertSee('Company A channel')
                ->assertDontSee('Company B project')
                ->assertDontSee('Company B channel')
                ->assertDontSee('class="flt-card flt-filters"', false)
                ->assertDontSee('data-payment-companies')
                ->assertDontSee('data-payment-bind-open');
            $this->getJson($url.'?detail='.$projectA)->assertOk()->assertJsonPath('0.site', 'example.test');
            $this->getJson($url.'?detail='.$projectB.'&company_id='.$companyB)->assertNotFound();
        }

        $this->getJson('http://danbao-general.erp.test/fashion/payment-dashboard?detail='.$projectA)->assertNotFound();
        $this->getJson('http://baokuan-general.erp.test/danbao-general/payment-dashboard?detail='.$projectA)->assertNotFound();
        $this->getJson($general.'?detail=invalid')->assertUnprocessable();

        $operator->company_id = $companyB;
        $operator->save();
        $this->get($general)->assertOk()->assertSee('Company B project')->assertDontSee('Company A project');
        $this->getJson($general.'?detail='.$projectA)->assertNotFound();
        $this->getJson($general.'?detail='.$projectB)->assertOk()->assertJsonPath('0.site', 'private.example.test');

        DB::table('payment_collection_portal_bindings')->where('company_id', $companyB)->delete();
        $this->get($general)->assertOk()->assertSee(__('payment_collection.portal.no_projects'));
        $this->getJson($general.'?detail='.$projectB)->assertNotFound();

        $operator->company_id = null;
        $operator->save();
        $this->get($general)->assertOk()->assertSee(__('payment_collection.portal.no_company'));
        $this->getJson($general.'?detail='.$projectA)->assertNotFound();

        $operator->company_id = $companyA;
        $operator->save();
        DB::table('dingtalk_companies')->where('id', $companyA)->update(['deleted_at' => now()]);
        $this->get($general)->assertOk()->assertSee(__('payment_collection.portal.no_company'));
        $this->getJson($general.'?detail='.$projectA)->assertNotFound();
    }

    public function test_payment_dashboard_menu_grants_are_required_and_limited_to_the_three_portals(): void
    {
        $operator = $this->installOperationDashboard();
        $this->assertDatabaseCount('portal_menus', 3);
        $generalPermission = DB::table('admin_permissions')->where('slug', 'portal.danbao-general.payment_dashboard')->value('id');
        DB::table('admin_role_permissions')->where('permission_id', $generalPermission)->delete();
        $this->actingAs($operator, config('admin.auth.guard'));

        $fashion = 'http://fuzhuang.erp.test/fashion/payment-dashboard';
        $general = 'http://danbao-general.erp.test/danbao-general/payment-dashboard';
        $this->get($fashion)->assertOk();
        $this->get($general)->assertForbidden();
        $this->getJson($general.'?detail=1')->assertForbidden();

        DB::table('portal_menus')->where('path', '/fashion/payment-dashboard')->update(['is_enabled' => false]);
        $this->get($fashion)->assertForbidden();
        $this->getJson($fashion.'?detail=1')->assertForbidden();

        $this->shopifyDashboardMigration()->down();
        $this->assertDatabaseCount('portal_menus', 2);
        $this->assertDatabaseMissing('admin_permissions', ['slug' => 'portal.yunying.payment_dashboard']);
        $this->operationDashboardMigration()->down();
        $this->assertDatabaseCount('portal_menus', 0);
        $this->assertDatabaseMissing('admin_permissions', ['slug' => 'portal.fuzhuang.payment_dashboard']);
    }

    private function installOperationDashboard(): AdminUser
    {
        $this->withoutMiddleware(EnforceDingTalkSession::class);
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'admin.database.connection' => 'sqlite',
            'portals.main_domain' => 'www.erp.test',
            'portals.root_domain' => 'erp.test',
        ]);
        require_once database_path('migrations/2016_01_04_173148_create_admin_tables.php');
        (new \CreateAdminTables)->up();
        DB::table('admin_roles')->insert(['name' => 'Administrator', 'slug' => 'administrator']);
        (require database_path('migrations/2026_09_28_000004_create_system_settings_tables.php'))->up();
        (require database_path('migrations/2026_09_28_000008_install_department_organization_management.php'))->up();
        (require database_path('migrations/2026_09_29_000010_install_portal_platform.php'))->up();
        (require database_path('migrations/2026_10_29_000003_add_portal_menu_page_permissions.php'))->up();
        Schema::table('admin_users', fn (Blueprint $table) => $table->unsignedBigInteger('company_id')->nullable());

        $department = Department::create(['name' => 'Test ops', 'slug' => 'test-ops']);
        foreach (['fuzhuang', 'danbao-general', 'yunying', 'baokuan-general'] as $code) {
            $portal = Portal::create(['code' => $code, 'name' => $code, 'status' => Portal::STATUS_ENABLED]);
            $portal->departmentGrants()->create(['department_id' => $department->id, 'includes_descendants' => true]);
        }
        $this->operationDashboardMigration()->up();
        $this->operationDashboardMigration()->up();
        $this->shopifyDashboardMigration()->up();
        $this->shopifyDashboardMigration()->up();
        foreach (DB::table('admin_permissions')->where('slug', 'like', 'portal.%.payment_dashboard')->pluck('id') as $id) {
            DB::table('admin_role_permissions')->insert(['role_id' => $department->id, 'permission_id' => $id]);
        }

        $operator = AdminUser::create(['username' => 'test-ops', 'name' => 'Test ops', 'password' => 'unused']);
        $operator->roles()->attach($department);
        $this->mock(OperationTaskPendingCountService::class)->shouldReceive('forUser')->andReturn([
            'recaps' => 0, 'tests' => 0, 'rejected_recaps' => 0, 'rejected_tests' => 0,
        ]);

        return $operator;
    }

    private function operationDashboardMigration(): Migration
    {
        return require database_path('migrations/2026_12_08_230001_add_operation_payment_dashboard_menus.php');
    }

    private function portalBindingsMigration(): Migration
    {
        return require database_path('migrations/2026_12_16_230004_create_payment_collection_portal_bindings.php');
    }

    private function shopifyDashboardMigration(): Migration
    {
        return require database_path('migrations/2026_12_16_230005_add_shopify_operation_payment_dashboard_menu.php');
    }

    public function test_amounts_keep_currency_and_precision_in_the_dashboard_and_details(): void
    {
        $amounts = [
            ['currency' => 'GBP', 'total_amount' => '80.00', 'success_amount' => '55.20', 'success_orders' => 2],
            ['currency' => 'USD', 'total_amount' => '130.40', 'success_amount' => '100.01', 'success_orders' => 10],
        ];
        $payload = $this->snapshot();
        $this->withToken(self::TOKEN)->postJson(self::URL, $payload)->assertOk();
        $this->assertSame([], $this->dashboardData()['projects']->first()['periods']['today']['amounts']);
        $this->assertNull($this->dashboardData()['projects']->first()['periods']['today']['reported_block_rate']);
        $payload['batch_id'] = (string) Str::uuid();
        $payload['attempted_at'] = '2026-12-07T09:40:00.000000Z';
        $payload['totals']['amounts'] = $amounts;
        $payload['totals']['reported_block_rate'] = '1.2500';
        $payload['details'][0]['amounts'] = [$amounts[1]];
        $payload['details'][0]['reported_block_rate'] = 0;
        $bad = $payload;
        $bad['totals']['amounts'][] = $amounts[0];
        $this->postJson(self::URL, $bad)->assertUnprocessable();
        $this->postJson(self::URL, $payload)->assertOk()->assertJsonPath('result', 'updated');
        $this->postJson(self::URL, $payload)->assertOk()->assertJsonPath('result', 'duplicate');
        $project = $this->dashboardData()['projects']->first();
        $this->assertSame($amounts, $project['periods']['today']['amounts']);
        $this->assertSame(1.25, (float) $project['periods']['today']['reported_block_rate']);
        $this->assertSame([], $project['periods']['yesterday']['amounts']);

        $request = Request::create('/configuration/payment-collection', 'GET', ['detail' => $project['periods']['today']['id']]);
        $details = app(DashboardController::class)->index($request, new Content)->getData(true);
        $this->assertSame([$amounts[1]], $details[0]['amounts']);
        $this->assertNotNull($details[0]['reported_block_rate']);
        $this->assertSame(0.0, (float) $details[0]['reported_block_rate']);
        $this->assertDatabaseCount('payment_collection_daily', 1);
    }

    public function test_dashboard_keeps_today_and_yesterday_on_the_same_project_without_reusing_an_older_snapshot(): void
    {
        $this->withToken(self::TOKEN)->postJson(self::URL, $this->snapshot())->assertOk();
        $this->postJson(self::URL, $this->snapshot([
            'stat_date' => '2026-12-06', 'covered_until' => '2026-12-06 23:59:59',
            'totals' => ['total_orders' => 0, 'success_orders' => 0, 'rate_orders' => 0], 'details' => [],
        ]))->assertOk();
        $this->postJson(self::URL, $this->snapshot([
            'project_key' => 'older-project', 'stat_date' => '2026-12-05', 'covered_until' => '2026-12-05 23:59:59',
        ]))->assertOk();

        $data = $this->dashboardData();
        $projects = $data['projects']->keyBy('key');
        $this->assertSame(['today' => '2026-12-07', 'yesterday' => '2026-12-06'], $data['days']);
        $this->assertSame(20, $projects['sample-project']['periods']['today']['total']);
        $this->assertSame(0, $projects['sample-project']['periods']['yesterday']['total']);
        $this->assertSame('fresh', $projects['sample-project']['periods']['yesterday']['status']);
        $this->assertNull($projects['older-project']['periods']['yesterday']['total']);
        $this->assertSame('uncollected', $projects['older-project']['periods']['yesterday']['status']);
    }

    public function test_dashboard_respects_project_schedule_and_ignores_older_schedule_updates(): void
    {
        $this->withToken(self::TOKEN)->postJson(self::URL, $this->snapshot([
            'covered_until' => '2026-12-07 16:00:00',
        ]))->assertOk();
        $this->assertSame('stale', $this->dashboardData()['projects']->first()['periods']['today']['status']);

        $schedule = [
            'status' => 'schedule', 'project_keys' => ['sample-project'],
            'configured_at' => '2026-12-07T07:45:00.000000Z', 'interval_minutes' => 120,
            'anchor_at' => CarbonImmutable::parse('2026-12-07 08:00:00', 'UTC')->timestamp,
        ];
        $this->postJson(self::URL, $schedule)->assertOk();
        $this->postJson(self::URL, array_replace($schedule, ['interval_minutes' => 45]))->assertUnprocessable();
        $this->postJson(self::URL, array_replace($schedule, [
            'interval_minutes' => null, 'anchor_at' => null, 'configured_at' => '2026-12-07T07:30:00.000000Z',
        ]))->assertOk();
        $this->assertDatabaseHas('payment_collection_schedules', ['project_key' => 'sample-project', 'interval_minutes' => 120]);
        $this->assertDatabaseCount('payment_collection_daily', 1);
        $this->assertSame('fresh', $this->dashboardData()['projects']->first()['periods']['today']['status']);

        CarbonImmutable::setTestNow('2026-12-07 10:06:00 UTC');
        $this->assertSame('stale', $this->dashboardData()['projects']->first()['periods']['today']['status']);
        $this->postJson(self::URL, array_replace($schedule, [
            'interval_minutes' => null, 'anchor_at' => null, 'configured_at' => '2026-12-07T10:06:00.000000Z',
        ]))->assertOk();
        $this->assertSame('fresh', $this->dashboardData()['projects']->first()['periods']['today']['status']);
    }

    private function dashboardData(): array
    {
        $content = new class extends Content
        {
            public $view;

            public function body($content)
            {
                $this->view = $content;

                return $this;
            }
        };
        app(DashboardController::class)->index(Request::create('/configuration/payment-collection'), $content);
        return $content->view->getData();
    }

    public function test_menu_migration_adds_only_the_payment_collection_entry_to_configuration_center(): void
    {
        config(['admin.database.connection' => null]);
        $menus = config('admin.database.menu_table');
        $roles = config('admin.database.roles_table');
        $roleMenu = config('admin.database.role_menu_table');
        Schema::create($menus, function (Blueprint $table): void {
            $table->id();
            $table->integer('parent_id');
            $table->integer('order')->default(0);
            $table->string('title');
            $table->string('icon')->nullable();
            $table->string('uri');
            $table->string('permission')->nullable();
            $table->timestamps();
        });
        Schema::create($roles, function (Blueprint $table): void {
            $table->id();
            $table->string('slug');
        });
        Schema::create($roleMenu, function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('menu_id');
            $table->timestamps();
        });
        $role = DB::table($roles)->insertGetId(['slug' => 'administrator']);
        DB::table($menus)->insert(['parent_id' => 42, 'title' => 'Basic configuration', 'uri' => 'configuration/basic']);

        $migration = require database_path('migrations/2026_12_07_190001_add_payment_collection_menu.php');
        $migration->up();
        $migration->up();
        $entry = DB::table($menus)->where('uri', 'configuration/payment-collection')->firstOrFail();
        $this->assertSame(42, $entry->parent_id);
        $this->assertDatabaseHas($roleMenu, ['role_id' => $role, 'menu_id' => $entry->id]);
        $this->assertDatabaseCount($menus, 2);

        $migration->down();
        $this->assertDatabaseHas($menus, ['uri' => 'configuration/basic']);
        $this->assertDatabaseCount($menus, 1);
        $this->assertDatabaseCount($roleMenu, 0);
    }
}
