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
    public function test_custom_dates_allocate_fees_before_converting_and_use_only_eligible_domain_peers(): void
    {
        $row = [
            'day' => '2026-11-26', 'last' => '2026-11-26 01:00:00', 'account' => 'one',
            'link' => ['domain' => 'first.example', 'owner' => '甲', 'department' => '团队', 'region' => '地区'],
            'currency' => 'EUR', 'project' => '服装', 'fee_team' => '团队', 'settlement' => '100',
            'orders' => 20, 'settled' => 20, 'estimate' => '200', 'logistics' => '14', 'cny' => '7',
            'cost' => '10', 'platform' => '2', 'subject' => '99',
        ];
        $second = ['link' => ['domain' => 'second.example'] + $row['link'], 'platform' => null] + $row;
        $month = [
            'orders' => [$row, $second, ['account' => 'two', 'cost' => '999'] + $row],
            'pools' => [['project' => '服装', 'currency' => 'EUR', 'teams' => null, 'basis' => '1000', 'amount' => '10']],
            'rates' => ['EUR' => ['2026-11-26' => '2']],
        ];
        $result = (new \App\Portals\Uppay\RiskOrderCalculator())->calculate([$month], 'one', '2026-11-26', '2026-11-30', ['first.example' => '乙']);
        $rows = collect($result['rows']);
        $first = $rows->firstWhere('domain', 'first.example');
        $this->assertSame(2, $first['peers']);
        $this->assertSame('0.150000000000000000', $first['ratio']);
        $this->assertSame('0.145000000000000000', $first['yellow_line']);
        $this->assertSame('0.147000000000000000', $first['red_line']);
        $this->assertSame('red', $first['status']);
        $owner = $rows->firstWhere('dimension', 'owner');
        $this->assertSame('0.130000000000000000', $owner['ratio']);
        $this->assertSame('乙', $owner['links'][0]['owner']);
        $this->assertSame($first['ratio'], $owner['links'][0]['metrics']['ratio']);
    }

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
        (require database_path('migrations/2026_12_16_230001_create_uppay_risk_date_queries.php'))->up();
        (require database_path('migrations/2026_12_16_230002_create_uppay_risk_order_months.php'))->up();
        DB::table('uppay_risk_display_snapshots')->where('period', 60)->update([
            'check_id' => 1, 'revision' => str_repeat('f', 64), 'accounts' => json_encode([
                ['account' => '', 'label' => '全部账户', 'check' => [
                    'id' => 1, 'checked_at' => '2026-12-01 01:00:00', 'orders_from' => '2026-10-01', 'orders_to' => '2026-12-01',
                    'covered_through' => '2026-12-01', 'range_label' => '下单后第 0–60 天', 'references' => [], 'rows' => [[
                        'dimension' => 'domain', 'project' => '单包服装', 'domain' => 'backfill.example', 'owner' => '示例运营',
                        'currency' => 'USD', 'status' => 'red', 'orders' => 60, 'settled' => 60, 'ratio' => '0.150',
                        'peers' => 5, 'median' => '0.09', 'trimmed_mean' => '0.10', 'yellow_line' => '0.11', 'red_line' => '0.12',
                        'links' => [['domain' => 'backfill.example', 'owner' => '示例运营', 'team' => '深圳团队', 'region' => '深圳']],
                    ]],
                ]],
            ], JSON_THROW_ON_ERROR),
        ]);
        (require database_path('migrations/2026_12_10_000003_create_uppay_risk_remediation.php'))->up();
        $this->assertDatabaseHas('uppay_risk_remediation_groups', ['domain' => 'backfill.example']);
        (require database_path('migrations/2026_12_10_000004_add_uppay_risk_channels.php'))->up();
        $this->assertDatabaseHas('uppay_risk_remediation_groups', ['domain' => 'backfill.example', 'channel' => 'ye']);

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
        $this->get($riskUrl.'?export=xlsx')->assertForbidden();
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
            ->assertDontSee('type="hidden" name="page"', false)
            ->assertSeeText('显示 11–20 条，共 23 条');
        $download = $this->get($riskPage.'&per_page=10&page=2&check_sort=orders&check_sort_direction=asc&export=xlsx')
            ->assertOk()->assertDownload();
        $file = tempnam(sys_get_temp_dir(), 'risk');
        try {
            file_put_contents($file, $download->streamedContent());
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet();
            $this->assertSame(24, $sheet->getHighestDataRow());
            $this->assertSame(101, $sheet->getCell('O2')->getValue());
            $this->assertSame(123, $sheet->getCell('O24')->getValue());
        } finally {
            unlink($file);
        }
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
                ['domain' => 'unsettled.example', 'owner' => '示例运营', 'status' => 'unsettled', 'settled' => 205, 'links' => [$allowed]] + $result + $reference,
                ['dimension' => 'owner', 'domain' => '混合运营', 'owner' => '混合运营', 'links' => [$allowed, $outside]] + $result + $reference,
            ]];
        $displayUrl = '/api/v1/uppay/ye-risk/display/10';
        $displayPayload = ['revision' => $revision = str_repeat('a', 64), 'accounts' => [
            ['account' => '', 'label' => '全部账户', 'check' => $check],
            ['account' => 'account-example', 'label' => '示例通道账户', 'check' => ['id' => 4000, 'orders_to' => '2026-12-01', 'rows' => [$check['rows'][0]]] + $check],
            ['account' => 'pending-account', 'label' => '待检查账户', 'check' => null],
        ]];
        $this->postJson($displayUrl, $displayPayload, ['Authorization' => ''])->assertUnauthorized();
        $this->withToken($token)->postJson($displayUrl, $displayPayload)->assertOk()->assertJsonPath('status', 'published');
        $this->withToken($token)->postJson($displayUrl, $displayPayload)->assertOk()->assertJsonPath('status', 'duplicate');
        $this->call('HEAD', $riskPage)->assertOk()->assertHeader('X-Uppay-Risk-Source-Id', $revision);

        Admin::guard()->setUser($admin);
        $this->get($riskPage, $refreshHeaders)->assertOk()
            ->assertViewHas('alerts', fn ($alerts) => $alerts->pluck('domain')->all() === ['shared.example', 'outside.example'])
            ->assertSeeText('12.32%')->assertSeeText('检查 #3268')->assertSeeText('查看最新结果');
        $this->get($riskPage.'&account=account-example', $refreshHeaders)->assertOk()
            ->assertViewHas('alerts', fn ($alerts) => $alerts->pluck('domain')->all() === ['shared.example'])
            ->assertSeeText('检查 #4000')->assertSeeText('示例通道账户')->assertSeeText('2026-11-22 至 2026-12-01')
            ->assertSee('<dt>最新账单交易日</dt><dd>2026-12-02</dd>', false);
        $accountExport = $this->get($riskPage.'&account=account-example&export=xlsx')->assertOk()->assertDownload();
        $file = tempnam(sys_get_temp_dir(), 'risk');
        try {
            file_put_contents($file, $accountExport->streamedContent());
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet();
            $this->assertSame(2, $sheet->getHighestDataRow());
            $this->assertSame('示例通道账户', $sheet->getCell('A2')->getValue());
            $this->assertSame('shared.example', $sheet->getCell('E2')->getValue());
        } finally {
            unlink($file);
        }
        $this->get($riskPage.'&account=pending-account', $refreshHeaders)->assertOk()
            ->assertSeeText('尚未收到检查结果。')->assertDontSeeText('检查 #3268');
        $this->get($riskPage.'&status=yellow', $refreshHeaders)->assertOk()
            ->assertSeeText('暂无符合所选预警状态的记录。')->assertSeeText('共 3 笔')->assertSeeText('检查参考线');
        $this->get($riskUrl.'/checks/'.$revision.'/alerts/0?account=account-example')->assertOk()
            ->assertSeeText('示例通道账户')->assertSeeText('检查 #4000')->assertSeeText('61')
            ->assertSeeText('按原始精度超过P85 红线 12.32%')->assertSeeText('2026-11-22 至 2026-12-01');

        foreach ([20, 30, 60, 90] as $period) {
            $periodRevision = hash('sha256', (string) $period);
            $periodCheck = ['id' => 4100 + $period, 'range_label' => '下单后第 0–'.$period.' 天'] + $check;
            $this->withToken($token)->postJson('/api/v1/uppay/ye-risk/display/'.$period, [
                'revision' => $periodRevision,
                'accounts' => [['account' => '', 'label' => '全部账户', 'check' => $periodCheck]],
            ])->assertOk()->assertJsonPath('status', 'published');
            $periodUrl = $riskBase.'/risk/'.$period;
            $this->call('HEAD', $periodUrl)->assertOk()->assertHeader('X-Uppay-Risk-Source-Id', $periodRevision);
            $this->get($periodUrl.'?dimension=owner&check_sort=ratio')->assertOk()
                ->assertSeeText('检查 #'.(4100 + $period))->assertSeeText($periodCheck['range_label'])
                ->assertViewHas('alerts', fn ($alerts) => $alerts->pluck('domain')->all() === ['混合运营']);
        }
        Admin::guard()->setUser($user);
        $this->get($riskPage, $refreshHeaders)->assertOk()
            ->assertViewHas('alerts', fn ($alerts) => $alerts->pluck('domain')->all() === ['shared.example'])
            ->assertSeeText('12.32%')->assertDontSeeText('outside.example');
        $this->get($riskUrl.'?dimension=owner', $refreshHeaders)->assertOk()->assertDontSeeText('混合运营');
        $this->get($riskUrl.'/checks/'.$revision.'/alerts/1')->assertNotFound();
        $this->get($riskUrl.'/checks/'.$revision.'/alerts/4')->assertNotFound();
        $this->get($riskUrl.'/checks/'.$revision.'/alerts/0')->assertOk()->assertSeeText('12.32%');
        $datesUrl = $riskPage.'&order_from=2026-11-26&order_to=2026-12-02';
        $this->get($riskPage.'&order_from=2026-11-21&order_to=2026-12-02')->assertUnprocessable();
        $this->get($datesUrl, $refreshHeaders)->assertOk()->assertSeeText('订单数据尚未同步完整')
            ->assertSee('min="2026-11-22" max="2026-12-02"', false)->assertSeeText('近 7 天')
            ->assertDontSeeText('近 20 天')->assertDontSeeText('shared.example')->assertDontSeeText('导出');
        $this->get($datesUrl.'&export=xlsx')->assertStatus(409);
        $ordersUrl = '/api/v1/uppay/ye-risk/display/orders';
        $order = static fn ($day, $link, $cost) => [
            'day' => $day, 'last' => $day.' 01:00:00', 'account' => 'account-example',
            'currency' => 'USD', 'project' => '单包服装', 'orders' => 21, 'settled' => 21,
            'estimate' => '100', 'settlement' => '100', 'cost' => $cost, 'subject' => '0',
            'platform' => '0', 'logistics' => '0', 'cny' => null, 'fee_team' => $link['team'],
            'link' => ['domain' => $link['domain'], 'owner' => $link['owner'], 'department' => $link['team'], 'region' => $link['region']],
        ];
        $nov = ['from' => '2026-11-22', 'to' => '2026-11-30', 'previous' => null, 'revision' => str_repeat('b', 64),
            'orders' => [$order('2026-11-25', $allowed, '99'), $order('2026-11-26', $allowed, '20'), $order('2026-11-27', $outside, '1')],
            'rates' => [], 'pools' => [['project' => '单包服装', 'currency' => 'USD', 'teams' => ['深圳团队'], 'basis' => '500', 'amount' => '10']]];
        $dec = ['from' => '2026-12-01', 'to' => '2026-12-02', 'revision' => str_repeat('c', 64),
            'orders' => [$order('2026-12-02', $allowed, '10')], 'pools' => []] + $nov;
        $this->postJson($ordersUrl, $nov, ['Authorization' => ''])->assertUnauthorized();
        $this->withToken($token)->postJson($ordersUrl, ['orders' => $dec['orders']] + $nov)->assertUnprocessable();
        $env = $this->app['env'];
        $this->app['env'] = 'production';
        try {
            $this->withToken($token)->postJson('http://uppay.erp.test'.$ordersUrl, $nov)->assertForbidden();
            $this->withToken($token)->getJson('https://uppay.erp.test/api/v1/uppay/ye-risk/display')
                ->assertOk()->assertJsonPath('order_gzip', true)->assertJsonCount(0, 'order_months');
            $this->call('POST', 'https://uppay.erp.test'.$ordersUrl, [], [], [], [
                'CONTENT_TYPE' => 'application/gzip', 'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            ], gzencode(json_encode($nov, JSON_THROW_ON_ERROR)))->assertOk()->assertJsonPath('status', 'published');
        } finally {
            $this->app['env'] = $env;
        }
        $this->withToken($token)->postJson($ordersUrl, $nov)->assertOk()->assertJsonPath('status', 'duplicate');
        $this->withToken($token)->postJson($ordersUrl, ['revision' => str_repeat('d', 64)] + $nov)->assertOk()->assertJsonPath('status', 'superseded');
        $this->get($datesUrl, $refreshHeaders)->assertOk()->assertSeeText('订单数据尚未同步完整');
        $this->withToken($token)->postJson($ordersUrl, $dec)->assertOk()->assertJsonPath('status', 'published');
        $this->get($datesUrl, $refreshHeaders)->assertOk()->assertSeeText('16.00%')
            ->assertSeeText('最近订单同步')->assertSeeText('ERP 按所选日期计算');
        $job = DB::table('uppay_risk_date_queries')->sole()->id;
        $this->call('HEAD', $datesUrl)->assertHeader('X-Uppay-Risk-Source-Id', $job);
        $this->get($datesUrl, $refreshHeaders)->assertOk()->assertSeeText('2026-11-26 至 2026-12-02')
            ->assertViewHas('alerts', fn ($alerts) => $alerts->pluck('orders')->all() === [42])
            ->assertDontSeeText('outside.example')->assertDontSeeText('订单数据尚未同步完整');
        $this->get($riskUrl.'/checks/'.$job.'/alerts/1')->assertOk()->assertSeeText('2026-11-26 至 2026-12-02');
        $this->get($riskUrl.'/checks/'.$job.'/alerts/0')->assertNotFound();
        $this->get($datesUrl.'&export=xlsx')->assertOk()->assertDownload();
        $this->get($riskPage, $refreshHeaders)->assertOk()->assertViewHas('alerts', fn ($alerts) => $alerts->pluck('orders')->all() === [208]);
        $ledger = $riskBase.'/risk/remediation';
        $cases = DB::table('uppay_risk_remediation_cases as cases')
            ->join('uppay_risk_remediation_groups as groups', 'groups.id', '=', 'cases.group_id');
        $case = (clone $cases)->where('domain', 'shared.example')->sole(['cases.*']);
        $outsideCase = (clone $cases)->where('domain', 'outside.example')->sole(['cases.*']);
        $checks = DB::table('uppay_risk_remediation_checks')->where('case_id', $case->id);
        $this->assertEqualsCanonicalizing([10, 20, 30, 60, 90], (clone $checks)->distinct()->pluck('period')->all());
        $this->assertSame(6, (clone $checks)->count());
        $domainUrl = $ledger.'/domain/shared.example';
        $this->get($ledger)->assertOk()->assertSeeText('整改台账')->assertSeeText('域名负责人')
            ->assertSeeText('示例运营')->assertSeeText('待认领')->assertSeeText('10天 · 红色异常')
            ->assertDontSeeText('outside.example')->assertDontSeeText('混合运营');
        $this->get($domainUrl)->assertOk()->assertSeeText('10天、20天、30天、60天、90天')->assertSeeText('去处理');
        $this->get($ledger.'/domain/outside.example')->assertNotFound();
        $this->get($riskPage)->assertOk()->assertSeeText('整改 · 待处理');
        $this->get($ledger.'/'.$outsideCase->id)->assertNotFound();
        $this->postJson($ledger.'/'.$outsideCase->id, ['action' => 'start'])->assertNotFound();

        $caseUrl = $ledger.'/'.$case->id;
        $this->get($caseUrl)->assertOk()->assertSee('method="post" data-loading="off"', false)
            ->assertSee('name="action" value="start"', false);
        $this->postJson($caseUrl, [])->assertUnprocessable()->assertJsonValidationErrors('action')
            ->assertJsonMissingValidationErrors('note');
        $this->postJson($caseUrl, ['action' => 'start'])->assertRedirect();
        $this->postJson($caseUrl, ['action' => 'start'])->assertUnprocessable();
        $this->postJson($caseUrl, ['action' => 'submit'])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->postJson($caseUrl, ['action' => 'submit', 'note' => '调整站点售后分类并核对退款'])->assertRedirect();
        $this->get($caseUrl)->assertOk()->assertSeeText('调整站点售后分类并核对退款')->assertSeeText('待复核');
        $this->postJson($caseUrl, ['action' => 'close', 'note' => '等待复核'])->assertUnprocessable();

        $publishDomain = function (int $period, int $checkId, string $day, string $status, string $ratio, bool $includeRow = true) use ($token, $check): string {
            $row = array_replace($check['rows'][0], compact('status', 'ratio'));
            $checkData = [
                'id' => $checkId, 'covered_through' => $day, 'orders_to' => $day,
                'range_label' => '下单后第 0–'.$period.' 天', 'rows' => $includeRow ? [$row] : [],
            ] + $check;
            $scopes = [['account' => '', 'label' => '全部账户', 'check' => $checkData]];
            if ($period === 10) $scopes[] = ['account' => 'account-example', 'label' => '示例通道账户', 'check' => $checkData];
            $version = hash('sha256', json_encode($scopes, JSON_THROW_ON_ERROR));
            $this->withToken($token)->postJson('/api/v1/uppay/ye-risk/display/'.$period, ['revision' => $version, 'accounts' => $scopes])
                ->assertOk()->assertJsonPath('status', 'published');

            return $version;
        };
        // Keep the published status even if the supplied numbers would classify it differently.
        $version = $publishDomain(10, 3268, '2026-12-02', 'red', '0.010000000000000001');
        $this->get($riskUrl.'/checks/'.$job.'/alerts/1')->assertNotFound();
        $this->get($datesUrl, $refreshHeaders)->assertOk()->assertSeeText('16.00%');
        $this->withToken($token)->postJson($ordersUrl, [
            'revision' => str_repeat('e', 64), 'previous' => $dec['revision'],
            'orders' => [$order('2026-12-02', $allowed, '12')],
        ] + $dec)->assertOk()->assertJsonPath('status', 'published');
        $this->get($datesUrl, $refreshHeaders)->assertOk()->assertSeeText('17.00%');
        $this->get($caseUrl)->assertOk()->assertSeeText('预估合计占比 1.00%')->assertSeeText('红色异常');
        $this->withToken($token)->postJson($displayUrl, $displayPayload)->assertOk()->assertJsonPath('status', 'duplicate');
        $this->call('HEAD', $riskPage)->assertOk()->assertHeader('X-Uppay-Risk-Source-Id', $version);
        $this->assertSame(8, (clone $checks)->count());

        $version = $publishDomain(10, 5010, '2026-12-03', 'normal', '0.060');
        foreach ([20, 30, 60, 90] as $period) $publishDomain($period, 5000 + $period, '2026-12-03', 'normal', '0.060');
        $publishDomain(90, 5190, '2026-12-03', 'normal', '0.060', includeRow: false);
        $this->get($caseUrl)->assertOk()->assertSeeText('当前批次未返回');
        $this->postJson($caseUrl, ['action' => 'close', 'note' => '缺少90天结果'])->assertUnprocessable();
        $publishDomain(90, 5290, '2026-12-03', 'normal', '0.060');
        $this->postJson($caseUrl, ['action' => 'close', 'note' => '五个周期及相关账户均恢复'])->assertRedirect();
        $this->get($ledger.'?status=closed')->assertOk()->assertSeeText('shared.example');
        $this->get($caseUrl)->assertOk()->assertSeeText('五个周期及相关账户均恢复');

        $publishDomain(20, 5320, '2026-12-03', 'yellow', '0.110');
        $this->assertSame(1, (clone $cases)->where('domain', 'shared.example')->count());
        $recurrence = $publishDomain(20, 5420, '2026-12-04', 'red', '0.160');
        $publishDomain(30, 5430, '2026-12-04', 'yellow', '0.110');
        $newCase = (clone $cases)->where('domain', 'shared.example')->where('previous_id', $case->id)->sole(['cases.*']);
        $this->assertSame(2, DB::table('uppay_risk_remediation_checks')->where('case_id', $newCase->id)->count());
        $this->get($ledger.'/'.$newCase->id)->assertOk()->assertSeeText('上一轮整改 #'.$case->id);
        $this->get($caseUrl)->assertOk()->assertSeeText('下一轮整改 #'.$newCase->id);
        $this->get($ledger)->assertOk()->assertSeeText('已结案 1 轮')
            ->assertSeeText('20天 · 红色异常')->assertSeeText('30天 · 黄色关注');
        $this->get($ledger.'?status=all&q=shared.example')->assertOk()
            ->assertViewHas('domains', fn ($domains) => $domains->total() === 1)->assertSeeText('已结案 1 单')->assertSeeText('待处理 1 单');
        $oldAlerts = $ledger.'?status=all&alert_from=2026-12-02&alert_to=2026-12-02&per_page=5';
        $this->get($oldAlerts.'&page=9')->assertOk()
            ->assertViewHas('domains', fn ($domains) => $domains->total() === 1 && $domains->perPage() === 5 && $domains->currentPage() === 1)
            ->assertViewHas('roundsByDomain', fn ($rounds) => $rounds->get('shared.example')->pluck('status')->all() === ['closed'])
            ->assertSeeText('所选日期超线周期')->assertSeeText('最近基准日 2026-12-02')
            ->assertSee('name="alert_from" value="2026-12-02"', false);
        $this->get($ledger.'?status=all&alert_from=2026-12-05')->assertOk()
            ->assertViewHas('domains', fn ($domains) => $domains->total() === 0);
        $this->getJson($ledger.'?alert_from=2026-12-04&alert_to=2026-12-02')
            ->assertUnprocessable()->assertJsonValidationErrors('alert_to');
        $this->get($domainUrl)->assertOk()->assertSeeText('2 个预警基准日 · 最近 2026-12-03')
            ->assertSeeText('五个周期及相关账户均恢复', false);

        $otherScope = array_replace($allowed, ['team' => '厦门总部', 'region' => '厦门']);
        $otherScopeCheck = ['id' => 5460, 'rows' => [array_replace($check['rows'][0], ['links' => [$otherScope]])]] + $check;
        $this->withToken($token)->postJson('/api/v1/uppay/ye-risk/display/60', [
            'revision' => hash('sha256', 'other-scope'),
            'accounts' => [['account' => '', 'label' => '全部账户', 'check' => $otherScopeCheck]],
        ])->assertOk()->assertJsonPath('status', 'published');
        $separate = (clone $cases)->where('domain', 'shared.example')->where('groups.channel', 'ye')
            ->where('cases.group_id', '!=', $case->group_id)->sole(['cases.*']);
        $this->assertNull($separate->previous_id);
        $this->get($ledger.'/'.$separate->id)->assertNotFound();
        $this->get($domainUrl)->assertOk()->assertViewHas('openRounds', fn ($rounds) => $rounds->pluck('id')->all() === [$newCase->id]);
        Admin::guard()->setUser($admin);
        $this->get($ledger.'?q=shared.example')->assertOk()->assertViewHas('domains', fn ($domains) => $domains->total() === 1);
        $this->get($domainUrl)->assertOk()->assertViewHas('openRounds', fn ($rounds) => $rounds->count() === 2);
        Admin::guard()->setUser($user);

        $viewRevision = $this->call('HEAD', $riskPage)->assertOk()->headers->get('X-Uppay-Risk-View-Revision');
        $saveScope(['domains' => [$domain]])->assertRedirect(route('uppay.risk.permissions'));
        Admin::guard()->setUser($user);
        $narrower = $this->call('HEAD', $riskPage)->assertOk()->assertHeader('X-Uppay-Risk-Source-Id', $version);
        $this->assertNotSame($viewRevision, $narrower->headers->get('X-Uppay-Risk-View-Revision'));

        $saveScope([])->assertRedirect(route('uppay.risk.permissions'));
        $this->assertTrue($access->canEnter($portal, $user));
        Admin::guard()->setUser($user);
        $this->call('HEAD', $riskPage)->assertOk()->assertHeader('X-Uppay-Risk-Source-Id', '0');
        $this->get($riskPage, $refreshHeaders)->assertOk()->assertViewHas('batch', fn ($batch) => $batch === null)
            ->assertViewHas('dataAuthorized', false)->assertSee(__('portal.uppay.no_data_scope'))
            ->assertDontSee('shared.example')->assertDontSee('12.32%');
        $this->get($riskBase.'/risk/20/checks/'.$recurrence.'/alerts/0')->assertNotFound();
        $this->get($ledger.'/'.$newCase->id)->assertNotFound();
        $this->get($domainUrl)->assertNotFound();
        $portal->memberGrants()->delete();
        $this->assertFalse($access->canEnter($portal, $user));

        Admin::guard()->setUser($admin);
        $ownerRow = array_replace($check['rows'][4], ['group_current_owners' => true, 'links' => [
            array_replace($allowed, ['owner' => '现任运营', 'metrics' => ['orders' => 34, 'settled' => 34, 'ratio' => '0.19']]),
            array_replace($allowed, ['domain' => 'p75.example', 'owner' => '现任运营',
                'metrics' => ['orders' => 12, 'settled' => 12, 'ratio' => $reference['yellow_line']]]),
            array_replace($allowed, ['domain' => 'p85.example', 'owner' => '现任运营',
                'metrics' => ['orders' => 20, 'settled' => 20, 'ratio' => $reference['red_line']]]),
            $outside,
        ]]);
        $ownerRevision = str_repeat('b', 64);
        $this->withToken($token)->postJson('/api/v1/uppay/ye-risk/display/90', ['revision' => $ownerRevision,
            'accounts' => [['account' => '', 'label' => '全部账户', 'check' => ['id' => 6000, 'rows' => [$ownerRow]] + $check]],
        ])->assertOk()->assertJsonPath('status', 'published');
        $this->get($riskBase.'/risk/90?dimension=owner')->assertOk()
            ->assertViewHas('alerts', fn ($alerts) => $alerts->pluck('domain')->sort()->values()->all() === ['外部运营', '现任运营']);
        $this->get($riskBase.'/risk/90/checks/'.$ownerRevision.'/alerts/0?owner_group='.hash('sha256', '现任运营'))
            ->assertOk()->assertSeeText('检查时统计运营 · 混合运营')->assertDontSeeText('outside.example')
            ->assertSee('class="risk-level risk-red" title="超过 P85 红线">19.00%', false)
            ->assertSee('class="risk-level risk-yellow" title="超过 P75 黄线">12.32%', false)
            ->assertDontSee('title="超过 P75 黄线">10.76%', false);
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
