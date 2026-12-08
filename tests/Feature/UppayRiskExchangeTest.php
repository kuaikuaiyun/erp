<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Portal;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portal\Services\PortalAccessService;
use App\Portals\Uppay\RiskStore;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UppayRiskExchangeTest extends TestCase
{
    public function test_scope_grants_control_portal_access_and_details(): void
    {
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'admin.database.connection' => null, 'admin.database.roles_table' => 'admin_roles',
            'uppay_risk.push_token_sha256' => hash('sha256', $token = str_repeat('t', 48)),
        ]);
        DB::purge('sqlite');
        $this->withoutMiddleware();
        Schema::create('portals', function (Blueprint $table): void {
            $table->id();
            $table->string('code');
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
            $table->string('short_name')->nullable();
        });
        DB::table('portals')->insert(['id' => 1, 'code' => 'uppay']);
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
        $portal = new Portal(['code' => 'uppay', 'status' => Portal::STATUS_ENABLED]);
        $store = app(RiskStore::class);
        $access = app(PortalAccessService::class);
        $context = $this->mock(PortalEntryController::class);
        $context->shouldReceive('portalContext')->withArgs(fn ($request, $adminOnly) => $adminOnly)
            ->andReturn(['portal' => $portal, 'user' => $admin]);
        $context->shouldReceive('portalContext')->withArgs(fn ($request, $adminOnly) => !$adminOnly)
            ->andReturn(['portal' => $portal, 'user' => $user]);
        $permissions = '/uppay/risk-permissions';
        $form = ['scope_form_complete' => '1'];

        $this->assertFalse($access->canEnter($portal, $user));
        $this->assertCount(0, $store->visibleAlerts($user, 10)->get());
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
        $this->postJson($permissions, $form + ['user_id' => $user->id, 'regions' => [$legacyRegion], 'teams' => [$legacyDepartment->id]])
            ->assertUnprocessable()->assertJsonValidationErrors(['regions.0', 'teams.0']);

        $this->post($permissions, $form + ['user_id' => $admin->id, 'regions' => [$shenzhen]])->assertForbidden();
        $this->post($permissions, $form + ['user_id' => $user->id, 'regions' => [$shenzhen], 'q' => $user->username])
            ->assertRedirect(route('uppay.risk.permissions', ['q' => $user->username]));
        $this->assertTrue($access->canEnter($portal, $user));
        $this->assertFalse($access->canEnter($portal, $sameName));
        $this->assertSame([30, 40, 50, 60, 70, 80, 120], $store->visibleAlerts($user, 10)->orderBy('orders')->pluck('orders')->all());

        $this->post($permissions, $form + ['user_id' => $user->id, 'regions' => [$shenzhen], 'teams' => [$scope->id]])
            ->assertRedirect(route('uppay.risk.permissions'));
        $this->assertSame([40, 50, 60, 70, 80, 120], $store->visibleAlerts($user, 10)->orderBy('orders')->pluck('orders')->all());
        $outside = DB::table('uppay_risk_alerts')->where('orders', 20)->value('id');
        $this->get('/uppay/risk/10/alerts/'.$outside)->assertNotFound();

        $projects = DB::table('uppay_risk_projects')->pluck('id', 'label');
        $domains = DB::table('uppay_risk_domains')->pluck('id', 'label');
        $this->assertArrayHasKey('normal.example', $domains->all());
        $this->assertArrayHasKey('暂无预警项目', $projects->all());

        $project = $projects['单包服装'];
        $domain = $domains['shared.example'];
        $this->post($permissions, $form + ['user_id' => $user->id, 'projects' => [$project]])
            ->assertRedirect(route('uppay.risk.permissions'));
        $this->assertSame([20, 30, 40, 50, 70, 80, 120], $store->visibleAlerts($user, 10)->orderBy('orders')->pluck('orders')->all());

        $this->post($permissions, $form + ['user_id' => $user->id, 'domains' => [$domains['normal.example']]])
            ->assertRedirect(route('uppay.risk.permissions'));
        $this->assertTrue($access->canEnter($portal, $user));
        $this->assertCount(0, $store->visibleAlerts($user, 10)->get());

        $this->post($permissions, $form + [
            'user_id' => $user->id, 'regions' => [$shenzhen], 'teams' => [$scope->id], 'projects' => [$project], 'domains' => [$domain],
        ])->assertRedirect(route('uppay.risk.permissions'));
        $this->assertSame([50, 80], $store->visibleAlerts($user, 10)->orderBy('orders')->pluck('orders')->all());

        $mixed = DB::table('uppay_risk_alerts')->where('orders', 120)->value('id');
        $this->get('/uppay/risk/10/alerts/'.$mixed)->assertNotFound();

        $this->post($permissions, $form + [
            'user_id' => $user->id, 'regions' => [$shenzhen], 'teams' => [$scope->id], 'projects' => [$project],
            'domains' => [$domain, $domains['other.example']],
        ])->assertRedirect(route('uppay.risk.permissions'));
        $this->assertSame([40, 50, 80, 120], $store->visibleAlerts($user, 10)->orderBy('orders')->pluck('orders')->all());

        $this->withToken($token)->postJson($url, array_replace($payload, ['source_id' => 11, 'alerts' => []]))
            ->assertOk()->assertJsonPath('status', 'published');
        $this->assertCount(0, $store->visibleAlerts($user, 10)->get());
        $this->assertSame(0, DB::table('uppay_risk_alert_domains')->count());
        $this->assertSame($domain, DB::table('uppay_risk_domains')->where('label', 'shared.example')->value('id'));

        $this->post($permissions, $form + ['user_id' => $user->id])
            ->assertRedirect(route('uppay.risk.permissions'));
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
