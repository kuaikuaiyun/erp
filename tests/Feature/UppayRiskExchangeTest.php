<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Portal;
use App\Portal\Services\PortalAccessService;
use App\Portals\Uppay\RiskStore;
use Encore\Admin\Facades\Admin;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UppayRiskExchangeTest extends TestCase
{
    public function test_portal_access_and_risk_data_scope_are_authorized_independently(): void
    {
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'admin.database.connection' => null, 'admin.database.roles_table' => 'admin_roles',
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'portals.main_domain' => 'admin.erp.test', 'portals.root_domain' => 'erp.test', 'portals.scheme' => 'http',
            'uppay_risk.push_token_sha256' => hash('sha256', $token = str_repeat('t', 48)),
        ]);
        DB::purge('sqlite');
        $this->withoutMiddleware();
        (require database_path('migrations/2026_09_28_000004_create_system_settings_tables.php'))->up();
        Schema::create('portals', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
            $table->string('name');
            $table->string('status')->default('enabled');
        });
        Schema::create('portal_departments', function (Blueprint $table): void {
            $table->unsignedInteger('portal_id');
            $table->unsignedInteger('department_id');
            $table->boolean('includes_descendants')->default(false);
        });
        Schema::create('portal_menus', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('portal_id');
            $table->unsignedInteger('parent_id');
            foreach (['code', 'title', 'title_key', 'path', 'icon'] as $column) $table->string($column);
            $table->integer('sort');
            $table->boolean('is_enabled');
            $table->timestamps();
        });
        Schema::create('admin_roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->unsignedInteger('parent_id')->nullable();
            $table->string('short_name')->nullable();
        });
        DB::table('portals')->insert(['id' => 1, 'code' => 'uppay', 'name' => 'Uppay']);
        DB::table('admin_roles')->insert(['id' => 1, 'name' => '深圳一部', 'slug' => 'sz1', 'short_name' => 'SZ1']);
        Schema::create('admin_users', function (Blueprint $table): void {
            $table->id();
            $table->string('username')->unique();
            $table->string('name');
            $table->boolean('status');
        });
        Schema::create('admin_role_users', function (Blueprint $table): void {
            $table->unsignedInteger('user_id');
            $table->unsignedInteger('role_id');
            $table->string('position')->nullable();
            $table->string('position_slot')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });
        DB::table('admin_users')->insert([
            ['id' => 21, 'username' => 'risk_admin', 'name' => '管理员', 'status' => 1],
            ['id' => 22, 'username' => 'risk_shenzhen', 'name' => '同名员工', 'status' => 1],
            ['id' => 23, 'username' => 'risk_xiamen', 'name' => '同名员工', 'status' => 1],
        ]);
        DB::table('admin_roles')->insert(['id' => 2, 'name' => '系统管理员', 'slug' => 'administrator']);
        DB::table('admin_role_users')->insert(['user_id' => 21, 'role_id' => 2]);
        (require database_path('migrations/2026_12_08_230004_install_uppay_risk_exchange.php'))->up();
        (require database_path('migrations/2026_12_08_230005_add_uppay_risk_team_scopes.php'))->up();
        (require database_path('migrations/2026_12_08_230006_group_uppay_risk_menus.php'))->up();
        (require database_path('migrations/2026_12_08_230007_add_uppay_risk_account_filter.php'))->up();
        (require database_path('migrations/2026_12_08_230008_add_uppay_risk_source_check.php'))->up();
        (require database_path('migrations/2026_12_08_230009_add_uppay_risk_project_and_domain_grants.php'))->up();
        DB::table('uppay_risk_regions')->insert(['label' => 'AI开品']);
        (require database_path('migrations/2026_12_08_230010_verify_uppay_risk_scope_catalogs.php'))->up();
        (require database_path('migrations/2026_12_09_000001_create_portal_members_table.php'))->up();
        (require database_path('migrations/2026_12_09_230001_create_uppay_risk_display_snapshots.php'))->up();

        $url = '/api/v1/uppay/ye-risk/batches/10';
        $alerts = [
            $this->alert('深圳', '深圳团队', 80),
            $this->alert('厦门', '厦门总部', 20),
            $this->alert('深圳', '深圳一部', 30),
            $this->alert('深圳', '深圳团队', 40, ['domain' => 'other.example', 'domains' => ['other.example']]),
            $this->alert('深圳', '深圳团队', 60, ['project' => '单包百货']),
            $this->alert('深圳', '深圳团队', 120, ['dimension' => 'department', 'domain' => '深圳团队', 'domains' => ['shared.example', 'other.example']]),
            $this->alert('深圳', '深圳团队', 50, ['dimension' => 'owner', 'domain' => '示例运营']),
            $this->alert('深圳', '深圳团队', 70, ['dimension' => 'region', 'domain' => '深圳', 'domains' => []]),
        ];
        $payload = ['channel' => 'ye', 'source_id' => 10, 'orders_from' => '2026-11-20',
            'orders_to' => '2026-11-30', 'regions' => ['深圳', '厦门'], 'alerts' => $alerts,
            'teams' => ['深圳团队', '厦门总部', '深圳一部', '无预警团队'],
            'projects' => ['暂无预警项目'], 'domains' => ['normal.example']];
        $this->postJson($url, $payload)->assertUnauthorized();
        $this->withToken($token)->postJson($url, array_replace($payload, ['regions' => ['厦门']]))
            ->assertUnprocessable()->assertJsonValidationErrors('alerts.0.region');
        $this->withToken($token)->postJson($url, array_replace($payload, ['teams' => ['厦门总部']]))
            ->assertUnprocessable()->assertJsonValidationErrors('alerts.0.team');
        $this->withToken($token)->postJson($url, $payload)->assertOk()->assertJsonPath('status', 'published');
        $this->withToken($token)->postJson($url, $payload)->assertOk()->assertJsonPath('status', 'duplicate');
        $this->withToken($token)->postJson($url, array_replace($payload, ['source_id' => 9, 'alerts' => []]))
            ->assertOk()->assertJsonPath('status', 'superseded');

        $admin = AdminUser::query()->findOrFail(21);
        $user = AdminUser::query()->findOrFail(22);
        $sameName = AdminUser::query()->findOrFail(23);
        $portal = Portal::query()->findOrFail(1);
        $store = app(RiskStore::class);
        $access = app(PortalAccessService::class);
        $riskBase = 'http://uppay.erp.test/uppay';
        $permissions = $riskBase.'/risk-permissions';
        $riskUrl = $riskBase.'/risk/10';
        $form = ['scope_form_complete' => '1'];
        $saveScope = function (array $input) use ($admin, $permissions, $form, $user) {
            Admin::guard()->setUser($admin);

            return $this->post($permissions, $form + $input + ['user_id' => $user->id]);
        };

        $this->assertFalse($access->canEnter($portal, $user));
        $this->assertCount(0, $store->visibleAlerts($user, 10)->get());
        $portal->memberGrants()->create(['user_id' => $user->id, 'granted_by' => $admin->id]);
        $this->assertTrue($access->canEnter($portal, $user));
        $this->assertSame([$portal->id], $access->accessiblePortalsFor($user)->modelKeys());
        Admin::guard()->setUser($user);
        $this->get($riskUrl)->assertOk()
            ->assertViewHas('batch', fn ($batch): bool => $batch === null)
            ->assertSee(__('portal.uppay.no_data_scope'))->assertDontSee('shared.example');
        $this->get($permissions)->assertViewHas('noticeType', 'restricted');
        $portal->memberGrants()->delete();

        $shenzhen = $store->regions()->where('label', '深圳')->value('id');
        $scope = $store->teams()->where('label', '深圳团队')->first();
        $this->assertNotNull($scope);
        $this->assertSame(['厦门', '深圳'], $store->regions()->where('is_verified', true)->orderBy('label')->pluck('label')->all());
        $this->assertTrue($store->teams()->where('label', '无预警团队')->where('is_verified', true)->exists());

        $legacyDepartment = $store->teams()->where('scope_key', 'department:1')->first();
        $realTeam = $store->teams()->where('label', '深圳一部')->where('is_verified', true)->first();
        $this->assertNotSame($legacyDepartment->id, $realTeam->id);
        $this->assertNull($realTeam->department_id);
        $this->assertSame($realTeam->id, DB::table('uppay_risk_alerts')->where('orders', 30)->value('team_scope_id'));

        $legacyRegion = $store->regions()->where('label', 'AI开品')->value('id');
        Admin::guard()->setUser($admin);
        $this->postJson($permissions, $form + ['user_id' => $user->id, 'regions' => [$legacyRegion], 'teams' => [$legacyDepartment->id]])
            ->assertUnprocessable()->assertJsonValidationErrors(['regions.0', 'teams.0']);

        $saveScope(['user_id' => $admin->id, 'regions' => [$shenzhen]])->assertForbidden();
        $saveScope(['regions' => [$shenzhen], 'q' => $user->username])
            ->assertRedirect(route('uppay.risk.permissions', ['q' => $user->username]));
        $this->assertFalse($access->canEnter($portal, $user));
        $this->assertSame([], $access->accessiblePortalsFor($user)->modelKeys());
        Admin::guard()->setUser($user);
        $this->get($riskUrl)->assertViewHas('noticeType', 'denied')->assertDontSee('shared.example');

        $portal->memberGrants()->create(['user_id' => $user->id, 'granted_by' => $admin->id]);
        $this->assertTrue($access->canEnter($portal, $user));
        $this->assertFalse($access->canEnter($portal, $sameName));
        $this->assertSame([30, 40, 50, 60, 70, 80, 120], $store->visibleAlerts($user, 10)->orderBy('orders')->pluck('orders')->all());
        $this->get($riskUrl)->assertOk()->assertViewHas('dataAuthorized', true)->assertDontSee(__('portal.uppay.no_data_scope'));

        $saveScope(['regions' => [$shenzhen], 'teams' => [$scope->id]])
            ->assertRedirect(route('uppay.risk.permissions'));
        $this->assertSame([40, 50, 60, 70, 80, 120], $store->visibleAlerts($user, 10)->orderBy('orders')->pluck('orders')->all());
        $outside = DB::table('uppay_risk_alerts')->where('orders', 20)->value('id');
        Admin::guard()->setUser($user);
        $this->get($riskUrl.'/alerts/'.$outside)->assertNotFound();

        $projects = DB::table('uppay_risk_projects')->pluck('id', 'label');
        $domains = DB::table('uppay_risk_domains')->pluck('id', 'label');
        $this->assertArrayHasKey('normal.example', $domains->all());
        $this->assertArrayHasKey('暂无预警项目', $projects->all());

        $project = $projects['单包服装'];
        $domain = $domains['shared.example'];
        $saveScope(['projects' => [$project]])
            ->assertRedirect(route('uppay.risk.permissions'));
        $this->assertSame([20, 30, 40, 50, 70, 80, 120], $store->visibleAlerts($user, 10)->orderBy('orders')->pluck('orders')->all());

        $saveScope(['domains' => [$domains['normal.example']]])
            ->assertRedirect(route('uppay.risk.permissions'));
        $this->assertTrue($access->canEnter($portal, $user));
        $this->assertCount(0, $store->visibleAlerts($user, 10)->get());

        $saveScope([
            'regions' => [$shenzhen], 'teams' => [$scope->id], 'projects' => [$project], 'domains' => [$domain],
        ])->assertRedirect(route('uppay.risk.permissions'));
        $this->assertSame([50, 80], $store->visibleAlerts($user, 10)->orderBy('orders')->pluck('orders')->all());

        $mixed = DB::table('uppay_risk_alerts')->where('orders', 120)->value('id');
        Admin::guard()->setUser($user);
        $this->get($riskUrl.'/alerts/'.$mixed)->assertNotFound();

        $saveScope([
            'regions' => [$shenzhen], 'teams' => [$scope->id], 'projects' => [$project],
            'domains' => [$domain, $domains['other.example']],
        ])->assertRedirect(route('uppay.risk.permissions'));
        $this->assertSame([40, 50, 80, 120], $store->visibleAlerts($user, 10)->orderBy('orders')->pluck('orders')->all());

        Admin::guard()->setUser($user);
        $riskPage = $riskUrl.'?dimension=domain&currency=USD';
        $this->call('HEAD', $riskPage)->assertOk()->assertHeader('X-Uppay-Risk-Source-Id', '10');
        $this->call('HEAD', $riskBase.'/risk/20')->assertOk()->assertHeader('X-Uppay-Risk-Source-Id', '0');
        $this->withToken($token)->postJson($url, array_replace($payload, [
            'source_id' => 11,
            'alerts' => array_map(fn ($orders) => $this->alert('深圳', '深圳团队', $orders, [
                'ratio' => '0.'.(500 - $orders),
            ]), range(101, 123)),
        ]))->assertOk()->assertJsonPath('status', 'published');
        $refreshHeaders = ['X-Uppay-Risk-Refresh' => '1'];
        $this->get($riskPage.'&per_page=10&page=2', $refreshHeaders)->assertOk()
            ->assertSee('data-risk-source-id="11" data-risk-page-number="2"', false)
            ->assertSeeText('显示 11–20 条，共 23 条');
        $this->get($riskPage.'&per_page=10&page=4', $refreshHeaders)->assertOk()
            ->assertSee('data-risk-page-number="3"', false)->assertSeeText('显示 21–23 条，共 23 条');
        $this->get($riskPage.'&per_page=10&page=2&check_sort=orders&check_sort_direction=asc', $refreshHeaders)
            ->assertOk()->assertViewHas('alerts', fn ($page) => $page->pluck('orders')->all() === range(111, 120))
            ->assertSee('aria-sort="ascending"', false)->assertSee('data-risk-column-help', false)
            ->assertSee('check_sort_direction=desc#risk-sort-orders', false);
        $this->get($riskPage.'&per_page=10&check_sort=ratio&check_sort_direction=asc', $refreshHeaders)
            ->assertOk()->assertViewHas('alerts', fn ($page) => $page->pluck('orders')->all() === range(123, 114));

        $this->withToken($token)->postJson($url, array_replace($payload, ['source_id' => 12, 'alerts' => []]))
            ->assertOk()->assertJsonPath('status', 'published');
        $this->call('HEAD', $riskPage)->assertOk()->assertHeader('X-Uppay-Risk-Source-Id', '12');
        $this->get($riskPage.'&per_page=10&page=2', $refreshHeaders)->assertOk()
            ->assertSee('data-risk-source-id="12" data-risk-page-number="1"', false)
            ->assertSeeText('当前范围内暂无红黄预警。');
        $this->assertCount(0, $store->visibleAlerts($user, 10)->get());
        $this->assertSame(0, DB::table('uppay_risk_alert_domains')->count());
        $this->assertSame($domain, DB::table('uppay_risk_domains')->where('label', 'shared.example')->value('id'));

        $reference = ['dimension' => 'domain', 'project' => '单包服装', 'currency' => 'USD', 'peers' => 61,
            'median' => '0.088004218393286987', 'trimmed_mean' => '0.097857603527397637',
            'yellow_line' => '0.107592687498757252', 'red_line' => '0.123206828952999733'];
        $allowed = ['domain' => 'shared.example', 'owner' => '示例运营', 'team' => '深圳团队', 'region' => '深圳'];
        $outside = ['domain' => 'outside.example', 'owner' => '外部运营', 'team' => '厦门总部', 'region' => '厦门'];
        $result = ['orders' => 208, 'settled' => 208, 'ratio' => '0.126031022529892523', 'status' => 'red'];
        $check = ['id' => 3268, 'checked_at' => '2026-12-09 09:37:00', 'orders_from' => '2026-11-22', 'orders_to' => '2026-12-02',
            'covered_through' => '2026-12-02', 'range_label' => '下单后第 0–10 天', 'references' => [$reference], 'rows' => [
                ['domain' => 'shared.example', 'owner' => '示例运营', 'links' => [$allowed]] + $result + $reference,
                ['domain' => 'outside.example', 'owner' => '外部运营', 'links' => [$outside]] + $result + $reference,
                ['domain' => 'non-alert.example', 'owner' => '示例运营', 'status' => 'normal', 'links' => [$allowed]] + $result + $reference,
                ['dimension' => 'owner', 'domain' => '混合运营', 'owner' => '混合运营', 'links' => [$allowed, $outside]] + $result + $reference,
            ]];
        $displayUrl = '/api/v1/uppay/ye-risk/display/10';
        $displayPayload = ['revision' => $revision = str_repeat('a', 64), 'accounts' => [
            ['account' => '', 'label' => '全部账户', 'check' => $check],
            ['account' => 'account-example', 'label' => '示例通道账户', 'check' => ['id' => 4000] + $check],
        ]];
        $this->postJson($displayUrl, $displayPayload, ['Authorization' => ''])->assertUnauthorized();
        $this->withToken($token)->postJson($displayUrl, $displayPayload)->assertOk()->assertJsonPath('status', 'published');
        $this->withToken($token)->postJson($displayUrl, $displayPayload)->assertOk()->assertJsonPath('status', 'duplicate');
        $this->call('HEAD', $riskPage)->assertOk()->assertHeader('X-Uppay-Risk-Source-Id', $revision);

        Admin::guard()->setUser($admin);
        $this->get($riskPage, $refreshHeaders)->assertOk()
            ->assertViewHas('alerts', fn ($alerts) => $alerts->pluck('domain')->all() === ['shared.example', 'outside.example'])
            ->assertSeeText('12.32%')->assertSeeText('检查 #3268');
        $this->get($riskPage.'&account=account-example', $refreshHeaders)->assertOk()
            ->assertSeeText('检查 #4000')->assertSeeText('示例通道账户');
        Admin::guard()->setUser($user);
        $this->get($riskPage, $refreshHeaders)->assertOk()
            ->assertViewHas('alerts', fn ($alerts) => $alerts->pluck('domain')->all() === ['shared.example'])
            ->assertSeeText('12.32%')->assertDontSeeText('outside.example');
        $this->get($riskUrl.'?dimension=owner', $refreshHeaders)->assertOk()->assertDontSeeText('混合运营');
        $this->get($riskUrl.'/checks/'.$revision.'/alerts/1')->assertNotFound();
        $this->get($riskUrl.'/checks/'.$revision.'/alerts/3')->assertNotFound();
        $this->get($riskUrl.'/checks/'.$revision.'/alerts/0')->assertOk()->assertSeeText('12.32%');
        $viewRevision = $this->call('HEAD', $riskPage)->assertOk()->headers->get('X-Uppay-Risk-View-Revision');
        $saveScope(['domains' => [$domain]])->assertRedirect(route('uppay.risk.permissions'));
        Admin::guard()->setUser($user);
        $narrower = $this->call('HEAD', $riskPage)->assertOk()->assertHeader('X-Uppay-Risk-Source-Id', $revision);
        $this->assertNotSame($viewRevision, $narrower->headers->get('X-Uppay-Risk-View-Revision'));

        $saveScope([])->assertRedirect(route('uppay.risk.permissions'));
        $this->assertTrue($access->canEnter($portal, $user));
        Admin::guard()->setUser($user);
        $this->call('HEAD', $riskPage)->assertOk()->assertHeader('X-Uppay-Risk-Source-Id', '0');
        $this->get($riskPage, $refreshHeaders)->assertOk()->assertViewHas('batch', fn ($batch) => $batch === null)
            ->assertViewHas('dataAuthorized', false)->assertSee(__('portal.uppay.no_data_scope'))
            ->assertDontSee('shared.example')->assertDontSee('12.32%');
        $this->get($riskUrl.'/checks/'.$revision.'/alerts/0')->assertNotFound();
        $portal->memberGrants()->delete();
        $this->assertFalse($access->canEnter($portal, $user));
    }

    private function alert(string $region, string $team, int $orders, array $overrides = []): array
    {
        return $overrides + [
            'dimension' => 'domain', 'domain' => 'shared.example', 'domains' => ['shared.example'], 'owner' => '示例运营',
            'project' => '单包服装', 'currency' => 'USD', 'region' => $region, 'team' => $team, 'status' => 'red',
            'orders' => $orders, 'settled' => $orders, 'ratio' => '0.210', 'yellow_line' => '0.12', 'red_line' => '0.16',
            'peers' => 5, 'median' => '0.09', 'trimmed_mean' => '0.10',
        ];
    }
}
