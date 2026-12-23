<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Department;
use App\Models\Portal;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\DepartmentPerformanceSummary as Summary;
use App\Portals\Assistant\Http\Controllers\FashionOperationReportController;
use App\Portals\Assistant\OperationDashboardDepartmentScopeService;
use App\Portals\Fashion\OperationProjectCatalog;
use App\Services\SystemSettingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DepartmentPerformanceSummaryTest extends TestCase
{
    public function test_department_options_intersect_project_tree_with_viewer_access(): void
    {
        $departments = collect([
            [1, 0, '单包服装运营部门'], [2, 1, '厦门'], [3, 2, '厦门一部'],
            [4, 0, '爆款服装运营部门'], [5, 4, '深圳一部'],
        ])->map(fn ($row) => (new Department())->forceFill([
            'id' => $row[0], 'parent_id' => $row[1], 'name' => $row[2], 'sort' => $row[0],
        ]));
        $controller = app(FashionOperationReportController::class);
        $options = new \ReflectionMethod($controller, 'departmentOptions');
        $ids = OperationProjectCatalog::departmentIds('fuzhuang', $departments);
        $this->assertSame([1, 2, 3], $options->invoke($controller, $departments, $ids, null)->pluck('id')->all());
        $this->assertSame([3], $options->invoke($controller, $departments, $ids, [3, 5])->pluck('id')->all());
        $this->assertEmpty($options->invoke($controller, $departments, $ids, []));
        $ids = OperationProjectCatalog::departmentIds('baokuan-fashion', $departments);
        $this->assertSame([5], $options->invoke($controller, $departments, $ids, [3, 5])->pluck('id')->all());
    }

    public function test_project_filter_cannot_request_a_project_outside_the_dashboard_menu(): void
    {
        $viewer = $this->createMock(AdminUser::class);
        $viewer->method('isAdministrator')->willReturn(false);
        $scopes = $this->createMock(OperationDashboardDepartmentScopeService::class);
        $scopes->method('visibleDepartmentIds')->willReturn([2]);
        $this->app->instance(OperationDashboardDepartmentScopeService::class, $scopes);
        $portal = (object) ['code' => 'yunying-kanban', 'menus' => collect([
            (object) ['is_enabled' => true, 'path' => '/operation-dashboard/fashion-operation-reports'],
        ])];
        $entry = $this->createMock(PortalEntryController::class);
        $entry->method('portalContext')->willReturn(['user' => $viewer, 'portal' => $portal]);
        $this->app->instance(PortalEntryController::class, $entry);
        $route = app('router')->getRoutes()->getByName('operation-dashboard.department-summary');
        $request = Request::create('/', 'GET', ['project_code' => 'danbao-general', '_report_async' => 1]);
        $request->setRouteResolver(fn () => $route);
        try {
            app(FashionOperationReportController::class)->index($request);
            $this->fail('Expected the project filter to deny access.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_project_access_is_derived_from_visible_portal_reports_only(): void
    {
        $menus = collect([
            (object) ['is_enabled' => true, 'path' => '/assistant/fashion-operation-reports?project_code=danbao-general'],
            (object) ['is_enabled' => false, 'path' => '/assistant/fashion-operation-reports?project_code=baokuan-general'],
            (object) ['is_enabled' => true, 'path' => '/operation-dashboard/fashion-operation-reports'],
        ]);
        $this->assertSame(['danbao-general'], array_values(Summary::projects('zhuli', $menus, false)));
        $this->assertSame(['fuzhuang'], Summary::projects('yunying-kanban', $menus, false));
        $this->assertSame([], Summary::projects('zhuli', collect(), false));
        $this->assertCount(4, Summary::projects('zhuli', collect(), true));
    }

    public function test_department_and_project_totals_use_all_revenue_and_weighted_ratios(): void
    {
        $rows = collect([
            $this->row(10, 2, 100, 50, 'Facebook'),
            $this->row(10, 1, 80, 10, 'Pinterest'),
            $this->row(11, 1, 60, 0, 'Pinterest'),
        ]);
        $report = Summary::project('danbao-general', $rows, collect([10 => '主管甲']), 6.5);
        $this->assertCount(2, $report['rows']);
        $first = $report['rows']->first();
        $this->assertSame('主管甲', $first['manager']);
        $this->assertSame('合并媒体', $first['media']);
        $this->assertSame(60.0, $first['aov']);
        $this->assertSame(3.0, $first['roi']);
        $this->assertNull($report['rows']->last()['roi']);
        $this->assertSame(4.0, $report['total']['roi']);
        $this->assertSame(240.0, $report['total']['revenue']);
        $this->assertSame(4.0, $report['total']['service_fee']);
        $this->assertSame(56.0, $report['total']['ad_spend']);
    }

    public function test_project_summaries_apply_project_rates_and_deduct_service_fee_only_once(): void
    {
        $rows = collect([['misc_fee_rmb'=>10] + $this->row(1, 2, 200, 105, 'Google')]);
        foreach (['danbao-general'=>107.0, 'baokuan-fashion'=>-55.5, 'baokuan-general'=>-120.5] as $code => $profit) {
            $section = Summary::project($code, $rows, collect(), 6.5);
            $this->assertSame($profit, $section['rows']->first()['profit_rmb']);
            $this->assertSame($profit, $section['total']['profit_rmb']);
        }
    }

    public function test_single_fashion_department_fees_and_grand_total(): void
    {
        $rows = collect([$this->row(10, 2, 100, 50, 'Pinterest')]);
        $fashion = Summary::project('fuzhuang', collect([
            ['department'=>'西安单包服装'] + $this->row(1, 9, 450.94, 318.11, 'Facebook'),
            ['department'=>'单包服装郑州运营部'] + $this->row(2, 587, 22825.94, 13273.75, 'Google'),
        ]), collect(), 6.5);
        $this->assertSame(4.51, $fashion['total']['store_fee']);
        $this->assertSame(0.0, $fashion['rows']->first()['store_fee']);
        $this->assertSame(-265.08, $fashion['rows']->last()['profit_rmb']);
        $data = ['filters'=>['date_from'=>'2026-12-20', 'date_to'=>'2026-12-20', 'timezone'=>'-08:00', 'exchange_rate'=>6.5],
            'timezoneOptions'=>['-08:00'=>'UTC-8'], 'sections'=>collect(['fuzhuang'=>$fashion])];
        $view = 'portals.assistant.fashion-operation-reports.department-tables';
        $this->view($view, $data)->assertSee('单包服装')->assertSee('<tfoot>', false)
            ->assertSee('店铺手续费')->assertSee('毛利')->assertSee('销售额 × 62.5%')->assertSee('¥6,185.93')->assertSee('1 USD = 6.5 RMB')
            ->assertSee('data-image-text="实际广告费"', false)->assertSee('data-image-text="318.11"', false)
            ->assertSee('316.11')->assertSee('data-image-text="毛利合计（不含 Shopify 订阅）  ¥6,185.93"', false);
        $data['sections']->put('danbao-general', Summary::project('danbao-general', $rows, collect(), 6.5));
        $viewResult = $this->view($view, $data);
        $viewResult->assertSee('<strong>¥6,260.68</strong>', false)
            ->assertSee('data-image-text="毛利合计（不含 Shopify 订阅）  ¥6,260.68"', false);
        $this->assertSame(2, substr_count((string) $viewResult, 'data-image-skip'));
        $data['sections'] = collect();
        $this->view($view, $data)->assertSee('暂无可汇总');
    }

    public function test_summary_rate_write_requires_assistant_portal_and_summary_menu(): void
    {
        $user = $this->createMock(AdminUser::class);
        $user->method('isAdministrator')->willReturn(false);
        $portal = (new Portal())->forceFill(['code'=>'zhuli'])->setRelation('menus', collect());
        $entry = $this->createMock(PortalEntryController::class);
        $entry->method('portalContext')->willReturn(compact('user', 'portal'));
        $this->app->instance(PortalEntryController::class, $entry);
        $settings = $this->createMock(SystemSettingService::class);
        $settings->expects($this->never())->method('saveSummaryExchangeRate');
        $this->app->instance(SystemSettingService::class, $settings);
        $url = route('assistant.department-summary.exchange-rate');
        $this->post($url, ['summary_exchange_rate'=>'7'])->assertForbidden();
        $portal->code = 'yunying-kanban';
        $this->post($url, ['summary_exchange_rate'=>'7'])->assertNotFound();
    }

    public function test_saved_rate_replaces_cached_default_and_recalculates_profit_and_misc_cost(): void
    {
        config(['database.default'=>'summary_test', 'admin.database.connection'=>'summary_test',
            'database.connections.summary_test'=>['driver'=>'sqlite', 'database'=>':memory:'], 'cache.default'=>'array']);
        DB::statement('CREATE TABLE system_settings (id INTEGER PRIMARY KEY, key TEXT UNIQUE, value TEXT,
            is_encrypted INTEGER, updated_by_admin_user_id INTEGER, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE system_setting_change_logs (id INTEGER PRIMARY KEY, key TEXT, action TEXT,
            old_value TEXT, new_value TEXT, is_encrypted INTEGER, admin_user_id INTEGER, admin_username TEXT,
            ip_address TEXT, user_agent TEXT, created_at TEXT, updated_at TEXT)');
        $settings = app(SystemSettingService::class);
        $this->assertSame(6.5, $settings->summaryExchangeRate());
        $admin = new class extends AdminUser {
            public function isAdministrator(): bool
            {
                return true;
            }
        };
        $admin->forceFill(['id'=>1, 'username'=>'admin']);
        $entry = $this->createMock(PortalEntryController::class);
        $viewer = new class extends AdminUser {
            public function isAdministrator(): bool
            {
                return false;
            }
        };
        $viewer->forceFill(['id'=>2, 'username'=>'assistant']);
        $portal = (new Portal())->forceFill(['code'=>'zhuli'])->setRelation('menus', collect([
            (object) ['is_enabled'=>true, 'path'=>'/assistant/fashion-operation-reports?project_code=danbao-general'],
        ]));
        $entry->method('portalContext')->willReturn(['user'=>$viewer, 'portal'=>$portal]);
        $this->app->instance(PortalEntryController::class, $entry);
        $url = route('assistant.department-summary.exchange-rate');
        $this->post($url, ['summary_exchange_rate'=>'0'])->assertSessionHasErrors('summary_exchange_rate');
        $this->assertSame(6.5, $settings->summaryExchangeRate());
        $this->from(route('assistant.department-summary'))->post($url, ['summary_exchange_rate'=>'7'])
            ->assertRedirect(route('assistant.department-summary'))->assertSessionHas('summary_rate_saved');
        $this->assertSame(7.0, $settings->summaryExchangeRate());
        $this->assertSame(2, DB::table('system_setting_change_logs')->value('admin_user_id'));
        $this->assertArrayNotHasKey('summary_exchange_rate', $settings->basicConfiguration());
        $settings->saveBasicConfiguration(['login_expiration_seconds'=>86400], $admin, null, null);
        $this->assertSame(7.0, $settings->summaryExchangeRate());
        $rows = collect([['misc_fee_rmb'=>70] + $this->row(1, 1, 100, 40, 'Google')]);
        $total = Summary::project('danbao-general', $rows, collect(), $settings->summaryExchangeRate())['total'];
        $this->assertSame(80.5, $total['profit_rmb']);
        $this->assertEquals(2.5, $total['roi']);
    }

    public function test_excel_examples_and_department_override_use_configured_rate_and_one_percent_fee(): void
    {
        foreach ([
            ['danbao-general', 32.98, 180.88, 60, -1184.18],
            ['baokuan-fashion', 1466.62, 486.77, 152.55, 1470.57],
        ] as [$project, $sales, $spend, $misc, $profit]) {
            $rows = collect([['misc_fee_rmb' => $misc] + $this->row(1, 1, $sales, $spend, 'Google')]);
            $total = Summary::project($project, $rows, collect(), 7)['total'];
            $this->assertSame($profit, $total['profit_rmb']);
            $this->assertEqualsWithDelta($sales / $spend, $total['roi'], 0.00001);
        }

        $rows = collect([
            ['department' => '爆款百货孵化二部'] + $this->row(1, 1, 100, 20, 'Google'),
            $this->row(2, 1, 100, 20, 'Google'),
        ]);
        $total = Summary::project('baokuan-general', $rows, collect(), 7)['total'];
        $this->assertSame(2.0, $total['store_fee']);
        $this->assertSame(476.0, $total['profit_rmb']);
    }

    private function row(int $id, int $orders, float $sales, float $cost, string $media): array
    {
        return ['department_id'=>$id, 'department'=>'同名部门', 'order_count'=>$orders, 'revenue'=>$sales,
            'total_cost_usd'=>$cost, 'ad_spend'=>$cost, 'media'=>collect([['name'=>$media]]),
            'service_fee'=>min(2, $cost), 'misc_fee_rmb'=>0];
    }
}
