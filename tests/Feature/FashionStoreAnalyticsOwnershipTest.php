<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\Portal;
use App\Models\PortalMenu;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\Http\Controllers\FashionStoreAnalyticsController;
use App\Portals\Assistant\Http\Controllers\StoreEmailPurchaseReminderController;
use App\Portals\Fashion\OperationProjectCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FashionStoreAnalyticsOwnershipTest extends TestCase
{
    private FashionStoreAnalyticsController $controller;
    private AdminUser $viewer;
    private Portal $portal;
    private string $projectCode = 'danbao-general';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'admin.database.connection' => null]);
        DB::purge('sqlite');
        app()->setLocale('zh-CN');
        $db = DB::connection()->getPdo();
        $db->sqliteCreateFunction('JSON_UNQUOTE', static fn ($value) => $value);
        $db->sqliteCreateFunction('REGEXP', static fn ($pattern, $value) => preg_match('/'.$pattern.'/', (string) $value));
        DB::statement('CREATE TABLE admin_users (id INTEGER PRIMARY KEY, name TEXT, username TEXT, status INTEGER)');
        DB::statement('CREATE TABLE assistant_domain_stores (
            id INTEGER PRIMARY KEY, shop_name TEXT, domain TEXT, site_builder TEXT, team TEXT, project TEXT,
            owner_user_id INTEGER, user_name TEXT, email_purchased INTEGER DEFAULT 0,
            email_purchase_reminder_exempt INTEGER DEFAULT 0, email_purchase_reminder_exempt_reason TEXT,
            email_purchase_reminder_exempted_by INTEGER, email_purchase_reminder_exempted_at DATETIME,
            created_at DATETIME, updated_at DATETIME)');
        DB::statement('CREATE TABLE fashion_logistics_orders (
            id INTEGER PRIMARY KEY, assistant_domain_store_id INTEGER, source_platform TEXT, payment_status TEXT,
            total_amount NUMERIC, source_payload TEXT, paid_at_utc DATETIME, order_created_at_utc DATETIME, source_synced_at DATETIME)');
        (require database_path('migrations/2026_10_30_000003_create_assistant_domain_store_owner_histories.php'))->up();

        $user = new class extends AdminUser {
            public function isAdministrator(): bool { return (int) $this->getKey() === 1; }
        };
        $this->viewer = $user;
        $user->id = 1;
        $this->portal = $portal = (new Portal(['code' => 'zhuli']))->setRelation('menus', collect([
            'assistant_fashion_store_analytics', 'assistant_danbao_general_store_analytics',
            'assistant_baokuan_fashion_store_analytics', 'assistant_baokuan_general_store_analytics',
        ])->map(fn ($code) => new PortalMenu(['code' => $code, 'is_enabled' => true])));
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')->andReturn(compact('user', 'portal'));
        $this->controller = app(FashionStoreAnalyticsController::class);

        DB::table('admin_users')->insert([
            ['id' => 11, 'name' => 'Former (renamed)', 'status' => AdminUser::STATUS_BANNED],
            ['id' => 12, 'name' => 'Current', 'status' => AdminUser::STATUS_ACTIVE],
        ]);
        $this->store(1);
        $this->history(11, 'Former', '2026-01-20 02:29:00', '2026-12-07 09:33:00');
        $this->history(12, 'Current', '2026-12-07 09:33:00');
    }

    public function test_three_projects_follow_operation_periods_and_count_each_store_once(): void
    {
        $this->seedGeneral();
        $this->pay('2026-11-01 00:00:00', 10);
        $this->pay('2026-12-07 17:32:59', 20);
        $this->pay('2026-12-07 17:33:00', 60);
        $this->pay('2026-12-08 00:00:00', 400);
        $this->pay(null, 900);
        $this->pay('2026-12-07 08:00:00', 500, platform: 'nbc', status: '100');
        $this->store(2, 'Other project');
        $this->pay('2026-12-07 10:00:00', 800, store: 2);

        foreach (array_diff_key(OperationProjectCatalog::all(), ['fuzhuang' => true]) as $code => $project) {
            DB::table('assistant_domain_stores')->where('id', 1)->update(['project' => $project['store_projects'][0]]);
            DB::table('assistant_domain_store_operation_histories')->update(['project' => $project['store_projects'][0]]);
            $data = $this->report(['project_code' => $code]);
            $summary = $data['summary'];
            self::assertSame(1, $summary['stores_count']);
            self::assertSame(1, $summary['active_stores_count']);
            self::assertSame(1, $summary['email_purchase_reminder_count']);
            self::assertSame(3, $summary['orders_count']);
            self::assertSame(90.0, $summary['total_sales']);
            self::assertSame(30.0, $summary['average_order_value']);
            self::assertSame(2, $data['stores']->total());
            $rows = $data['stores']->getCollection()->keyBy('owner_name');
            self::assertSame(2, $rows['Former']->analytics_orders_count);
            self::assertSame(30, $rows['Former']->analytics_total_sales);
            self::assertSame(15.0, $rows['Former']->analytics_average_order_value);
            self::assertSame('2026-12-07 09:32:59', $rows['Former']->analytics_last_paid_at);
            self::assertSame(60, $rows['Current']->analytics_total_sales);
            self::assertSame([
                'from' => '2026-11-01 00:00:00', 'to' => '2026-12-07 17:32:59',
                'original_from' => '2026-01-20 10:29:00', 'original_to' => '2026-12-07 17:32:59',
            ], $rows['Former']->ownership_period);
            self::assertSame([
                'from' => '2026-12-07 17:33:00', 'to' => '2026-12-07 23:59:59',
                'original_from' => '2026-12-07 17:33:00', 'original_to' => null,
            ], $rows['Current']->ownership_period);
            self::assertSame(['Former'], $this->report(['project_code' => $code, 'to_date' => '2026-11-30'])['stores']->pluck('owner_name')->all());
            self::assertSame(['Current'], $this->report(['project_code' => $code, 'from_date' => '2026-12-08', 'to_date' => '2026-12-08'])['stores']->pluck('owner_name')->all());
        }
    }

    public function test_table_shows_clipped_periods_and_original_history_on_hover(): void
    {
        $this->seedGeneral();
        $this->pay('2026-12-07 17:32:59', 10);
        $this->pay('2026-12-07 17:33:00', 20);
        $data = $this->report(['to_date' => '2026-12-21']);
        $source = file_get_contents(resource_path('views/portals/assistant/fashion-store-analytics/index.blade.php'));
        $html = Blade::render(str_replace("@extends('portal.layout')", '', $source).'@yield("content")', $data);
        self::assertStringContainsString('<th>归属时间段</th>', $html);
        self::assertStringContainsString('2026-11-01 00:00:00<br>', $html);
        self::assertStringContainsString('至 2026-12-07 17:32:59', $html);
        self::assertStringContainsString('2026-12-07 17:33:00<br>', $html);
        self::assertStringContainsString('至 2026-12-21 23:59:59', $html);
        self::assertStringContainsString('title="原始归属时间为 2026-01-20 10:29:00 至 2026-12-07 17:32:59（Asia/Shanghai）"', $html);
        self::assertStringContainsString('title="原始归属自 2026-12-07 17:33:00 生效，未设置结束时间（Asia/Shanghai）"', $html);
    }

    public function test_uncovered_and_cleared_payments_never_use_the_current_owner_and_overlaps_do_not_duplicate(): void
    {
        $this->enableOperations('danbao-general');
        $this->operation('2026-12-07 09:00:00', '2026-12-07 10:00:00', ['owner_name_snapshot' => 'Former']);
        $this->operation('2026-12-07 09:33:00', '2026-12-07 10:00:00');
        $this->operation('2026-12-07 10:00:00', null, ['owner_user_id' => null, 'owner_name_snapshot' => null]);
        $this->pay('2026-01-01 00:00:00', 3);
        $this->pay('2026-12-07 17:32:59', 7);
        $this->pay('2026-12-07 17:33:00', 90);
        $this->pay('2026-12-07 18:00:00', 11);
        $params = ['from_date' => '2026-01-01'];
        $data = $this->report($params);
        self::assertSame(2, $data['unmatchedPayments']);
        self::assertSame(2, $data['summary']['orders_count']);
        self::assertSame(18.0, $data['summary']['total_sales']);
        $assigned = $this->report($params + ['owner_assignment' => 'assigned']);
        self::assertSame(['Former'], $assigned['stores']->pluck('owner_name')->all());
        self::assertSame(7.0, $assigned['summary']['total_sales']);
        $unassigned = $this->report($params + ['owner_assignment' => 'unassigned']);
        self::assertSame([null], $unassigned['stores']->pluck('owner_name')->all());
        self::assertSame(11.0, $unassigned['summary']['total_sales']);
        $csv = $this->csv($params + ['owner_assignment' => 'unassigned']);
        self::assertCount(1, $csv);
        self::assertSame(['未归属', 'Asia/Shanghai', '1', '11.00'], array_slice($csv[0], 6, 4));
        self::assertSame(['2026-12-07 18:00:00', '2026-12-07 23:59:59'], array_slice($csv[0], -2));
    }

    public function test_csv_preserves_both_owners_on_handover_day_and_pads_empty_dates_without_reusing_sales(): void
    {
        $this->seedGeneral();
        $this->pay('2026-12-07 17:32:59', 10, platform: 'shopyy', status: '230', payload: '{"transaction":{"amount":"10.00"}}');
        $this->pay('2026-12-07 17:33:00', 30);
        $this->pay('2026-12-08 00:00:00', 40);
        $params = ['from_date' => '2026-12-06', 'to_date' => '2026-12-08'];
        $stores = $this->csv($params);
        self::assertSame(['Former', 'Current'], array_column($stores, 6));
        self::assertSame(['10.00', '70.00'], array_column($stores, 9));
        self::assertSame(['10.00', '35.00'], array_column($stores, 10));
        self::assertSame(['2026-12-06 00:00:00', '2026-12-07 17:32:59'], array_slice($stores[0], -2));
        self::assertSame(['2026-12-07 17:33:00', '2026-12-08 23:59:59'], array_slice($stores[1], -2));
        $daily = $this->csv($params + ['group_by' => 'date']);
        self::assertSame(['2026-12-06', '2026-12-07', '2026-12-07', '2026-12-08'], array_column($daily, 0));
        self::assertSame(['', 'Former', 'Current', 'Current'], array_column($daily, 5));
        self::assertSame(['0.00', '10.00', '30.00', '40.00'], array_column($daily, 8));
        self::assertSame(['', '2026-12-07 17:32:59', '2026-12-07 17:33:00', '2026-12-08 00:00:00'], array_column($daily, 10));
        self::assertSame(['', '2026-12-07 00:00:00', '2026-12-07 17:33:00', '2026-12-08 00:00:00'], array_column($daily, 12));
        self::assertSame(['', '2026-12-07 17:32:59', '2026-12-07 23:59:59', '2026-12-08 23:59:59'], array_column($daily, 13));
        $utc = $this->csv($params + ['group_by' => 'date', 'timezone' => 'UTC']);
        self::assertSame(['0.00', '10.00', '70.00', '0.00'], array_column($utc, 8));
        self::assertSame(['2026-12-07 00:00:00', '2026-12-07 09:32:59'], array_slice($utc[1], -2));
        self::assertSame(['2026-12-07 09:33:00', '2026-12-07 23:59:59'], array_slice($utc[2], -2));
    }

    public function test_store_filters_and_reassignment_do_not_change_the_payment_total(): void
    {
        $this->seedGeneral(true);
        $this->store(2);
        DB::table('assistant_domain_stores')->where('id', 2)->update(['shop_name' => 'Store 1']);
        $this->pay('2026-12-07 17:32:59', 1000, store: 2);
        $this->operation('2026-11-01 00:00:00', null, [
            'assistant_domain_store_id' => 2, 'shop_name' => 'Store 1', 'domain' => 's2.example', 'team' => '["A"]',
        ]);
        // Synthetic amounts exercise cents and a returning owner without using production orders.
        for ($i = 0; $i < 134; $i++) {
            $this->pay('2026-11-10 00:00:00', 35);
        }
        $this->pay('2026-12-07 17:33:00', 20.05);
        $this->pay('2026-12-09 08:00:00', 14.01);
        $params = ['domain' => 's1.example', 'team' => ['A'], 'to_date' => '2026-12-21'];
        $data = $this->report($params);
        self::assertSame(136, $data['summary']['orders_count']);
        self::assertSame(4724.06, round($data['summary']['total_sales'], 2));
        self::assertSame(34.74, round($data['summary']['average_order_value'], 2));
        self::assertSame(1, $data['summary']['stores_count']);
        self::assertSame(3, $data['stores']->total());
        self::assertSame([134, 1, 1], $data['stores']->pluck('analytics_orders_count')->all());
        self::assertSame(['Former', 'Current', 'Former'], $data['stores']->pluck('owner_name')->all());
        $csv = $this->csv($params);
        self::assertSame(['4690.00', '20.05', '14.01'], array_column($csv, 9));
        self::assertSame(['2026-11-01 00:00:00', '2026-12-07 17:33:00', '2026-12-09 08:00:00'], array_column($csv, 13));
        self::assertSame(['2026-12-07 17:32:59', '2026-12-09 07:59:59', '2026-12-21 23:59:59'], array_column($csv, 14));
    }

    public function test_project_change_in_the_middle_of_a_day_never_leaks_the_other_project_or_counts_a_payment_twice(): void
    {
        $this->enableOperations('danbao-general');
        $this->operation('2026-11-01 00:00:00', '2026-12-08 10:20:11', ['project' => '深圳爆款百货']);
        $this->operation('2026-12-08 10:20:11', null, [
            'project' => '深圳单包百货', 'domain' => 'new.example', 'shop_name' => 'New store',
            'owner_user_id' => 12, 'owner_name_snapshot' => 'New owner', 'team' => '["New team"]',
        ]);
        $this->pay('2026-12-08 18:20:10', 10);
        $this->pay('2026-12-08 18:20:11', 20);
        $this->signInAsAssistant();
        $params = ['from_date' => '2026-12-07', 'to_date' => '2026-12-08'];
        $old = $params + ['project_code' => 'baokuan-general'];
        $before = $this->report($old);
        self::assertSame(['Earlier'], $before['teamOptions']);
        self::assertSame(0, $before['summary']['email_purchase_reminder_count']);
        self::assertSame(10.0, $before['summary']['total_sales']);
        self::assertSame('2026-12-08 18:20:10', $before['stores']->first()->ownership_period['to']);
        self::assertSame(['Earlier owner'], array_column($this->csv($old), 6));
        $daily = $this->csv($old + ['group_by' => 'date']);
        self::assertSame(['0.00', '10.00'], array_column($daily, 8));
        self::assertSame(['earlier.example', 'earlier.example'], array_column($daily, 2));
        $after = $this->report($params);
        self::assertSame(20.0, $after['summary']['total_sales']);
        self::assertSame(1, $after['summary']['email_purchase_reminder_count']);
        self::assertEquals(20, $after['emailReminderStores']->first()->analytics_total_sales);
        self::assertSame('2026-12-08 18:20:11', $after['stores']->first()->ownership_period['from']);
        self::assertSame(['New owner'], array_column($this->csv($params), 6));
        self::assertSame(['0.00', '20.00'], array_column($this->csv($params + ['group_by' => 'date']), 8));
    }

    public function test_empty_stores_keep_current_owner_and_export_across_chunk_boundary(): void
    {
        $this->seedGeneral();
        for ($id = 2; $id <= 101; $id++) {
            $this->store($id);
        }
        $this->pay('2026-12-07 17:32:59', 20);
        $this->pay('2026-12-07 17:33:00', 60);
        $data = $this->report();
        self::assertSame(101, $data['summary']['stores_count']);
        self::assertSame(1, $data['summary']['active_stores_count']);
        self::assertSame(102, $data['stores']->total());
        $rows = $this->csv([]);
        self::assertCount(102, $rows);
        self::assertSame('Store 101', $rows[101][2]);
        self::assertSame('Current', $rows[101][6]);
        self::assertSame('0', $rows[101][8]);
        self::assertSame(['', ''], array_slice($rows[101], -2));
        $daily = $this->csv(['from_date' => '2026-12-07', 'group_by' => 'date']);
        self::assertCount(102, $daily);
        self::assertSame(['Former', 'Current', 'Current'], array_slice(array_column($daily, 5), 0, 3));
        self::assertSame('Store 101', $daily[101][1]);
        self::assertSame('0.00', $daily[101][8]);
        self::assertSame(['', ''], array_slice($daily[101], -2));
    }

    private function seedGeneral(bool $returns = false): void
    {
        $this->enableOperations('danbao-general');
        $store = ['shop_name' => 'Store 1', 'domain' => 's1.example', 'team' => '["A"]'];
        $former = $store + ['owner_name_snapshot' => 'Former'];
        $this->operation('2026-01-20 02:29:00', '2026-12-07 09:33:00', $former);
        $this->operation('2026-12-07 09:33:00', $returns ? '2026-12-09 00:00:00' : null,
            $store + ['owner_user_id' => 12, 'owner_name_snapshot' => 'Current']);
        if ($returns) {
            $this->operation('2026-12-09 00:00:00', null, $former);
        }
    }

    private function enableOperations(string $code = 'fuzhuang'): void
    {
        $this->projectCode = $code;
        DB::table('assistant_domain_stores')->where('id', 1)->update([
            'project' => OperationProjectCatalog::get($code)['store_projects'][0],
        ]);
        DB::statement('ALTER TABLE assistant_domain_stores ADD COLUMN owner_operation_department_id INTEGER');
        DB::statement('ALTER TABLE assistant_domain_stores ADD COLUMN region TEXT');
        DB::statement('CREATE TABLE admin_roles (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, parent_id INTEGER, sort INTEGER)');
        (require database_path('migrations/2026_12_21_000001_create_store_operation_histories.php'))->up();
    }

    private function signInAsAssistant(): void
    {
        $this->viewer->id = 2;
        DB::statement('CREATE TABLE admin_role_users (user_id INTEGER, role_id INTEGER, position TEXT,
            position_slot TEXT, is_primary INTEGER, created_at DATETIME, updated_at DATETIME)');
        DB::statement('CREATE TABLE assistant_domain_store_department_accesses (domain_store_id INTEGER, department_id INTEGER)');
        DB::table('admin_roles')->insert([
            ['id' => 4, 'name' => 'Assistant', 'slug' => 'dept-000004', 'parent_id' => null],
            ['id' => 35, 'name' => 'Visible', 'slug' => 'dept-000035', 'parent_id' => 4],
            ['id' => 13, 'name' => 'Private', 'slug' => 'dept-000013', 'parent_id' => 4],
        ]);
        DB::table('admin_role_users')->insert(['user_id' => 2, 'role_id' => 35, 'position' => 'member']);
        DB::table('assistant_domain_store_department_accesses')->insert([
            ['domain_store_id' => 1, 'department_id' => 35],
            ['domain_store_id' => 2, 'department_id' => 13],
        ]);
    }

    private function operation(string $start, ?string $end, array $values = []): void
    {
        DB::table('assistant_domain_store_operation_histories')->insert($values + [
            'assistant_domain_store_id' => 1, 'shop_name' => 'Earlier store', 'domain' => 'earlier.example',
            'owner_user_id' => 11, 'owner_name_snapshot' => 'Earlier owner', 'operation_department_name_snapshot' => 'Original dept',
            'team' => '["Earlier"]', 'region' => 'zhengzhou', 'project' => OperationProjectCatalog::get($this->projectCode)['store_projects'][0],
            'event' => 'initial', 'effective_from' => $start, 'effective_to' => $end,
        ]);
    }

    private function html(array $data): string
    {
        $source = file_get_contents(resource_path('views/portals/assistant/fashion-store-analytics/index.blade.php'));
        return Blade::render(str_replace("@extends('portal.layout')", '', $source).'@yield("content")', $data);
    }

    public function test_project_selects_the_matching_rule_for_all_viewers_even_on_bookmarked_urls(): void
    {
        $this->enableOperations();
        $this->operation('2026-11-01 00:00:00', null);
        $this->pay('2026-12-07 13:00:00', 25);
        foreach ([1, 2] as $id) {
            if ($id === 2) $this->signInAsAssistant();
            foreach ([[], ['statistics' => 'operations'], ['statistics' => 'legacy', 'project_code' => 'fuzhuang']] as $params) {
                $data = $this->report($params);
                self::assertSame('fuzhuang', $data['filters']['project_code']);
                self::assertSame(['Earlier owner'], $data['stores']->pluck('owner_name')->all());
                self::assertSame(['Earlier owner'], array_column($this->csv($params), 6));
                $html = $this->html($data);
                self::assertStringNotContainsString('fashion-version-switch', $html);
                self::assertStringNotContainsString('name="statistics"', $html);
                self::assertStringNotContainsString('fashion-analytics-region', $html);
                self::assertStringNotContainsString('新版统计', $html);
                self::assertStringContainsString('data-email-reminder-form', $html);
                self::assertSame(1, $data['summary']['email_purchase_reminder_count']);
            }
        }
        foreach (['danbao-general', 'baokuan-fashion', 'baokuan-general'] as $code) {
            $params = ['project_code' => $code, 'statistics' => 'operations'];
            DB::table('assistant_domain_stores')->where('id', 1)->update(['project' => OperationProjectCatalog::get($code)['store_projects'][0]]);
            self::assertSame($code, $this->report($params)['filters']['project_code']);
            self::assertSame([], $this->csv($params));
        }
    }

    public static function migratedProjects(): array
    {
        return [
            'single general' => ['danbao-general', 'assistant_danbao_general_store_analytics', '深圳单包百货'],
            'hot fashion' => ['baokuan-fashion', 'assistant_baokuan_fashion_store_analytics', '爆款服装'],
            'hot general' => ['baokuan-general', 'assistant_baokuan_general_store_analytics', '深圳爆款百货'],
        ];
    }

    #[DataProvider('migratedProjects')]
    public function test_each_project_enforces_visible_menu_and_department_for_all_read_paths(string $code, string $menu, string $alias): void
    {
        $this->enableOperations($code);
        $this->store(2);
        $this->operation('2026-11-01 00:00:00', null, ['project' => $alias, 'team' => '[]', 'region' => null]);
        $this->operation('2026-11-01 00:00:00', null, [
            'assistant_domain_store_id' => 2, 'project' => $alias, 'team' => '["Private team"]',
            'region' => 'xiamen', 'owner_name_snapshot' => 'Private owner', 'domain' => 'private.example',
        ]);
        $this->pay('2026-11-01 07:30:00', 800, store: 2); // Missing history, also outside the viewer's scope.
        $this->pay('2026-11-01 08:00:00', 900, store: 2);
        $this->pay('2026-11-01 08:00:00', 15);
        $this->signInAsAssistant();
        $this->portal->setRelation('menus', $this->portal->menus->where('code', $menu)->values());
        $params = ['statistics' => 'legacy', 'projects' => ['单包服装项目'], 'department_id' => 13];
        $data = $this->report($params);
        self::assertSame([1], $data['stores']->pluck('id')->all());
        self::assertSame([1], $data['emailReminderStores']->pluck('id')->all());
        self::assertSame(15.0, $data['summary']['total_sales']);
        self::assertSame(1, $data['summary']['orders_count']);
        self::assertSame(0, $data['unmatchedPayments']);
        self::assertSame(['A'], $data['teamOptions']);
        $html = $this->html($data);
        self::assertStringNotContainsString('Private', $html);
        self::assertStringNotContainsString('private.example', $html);
        self::assertStringContainsString('id="fashion-analytics-region"', $html);
        self::assertStringContainsString('name="project_code" value="'.$code.'"', $html);
        self::assertStringNotContainsString('fashion-version-switch', $html);
        $unset = ['team' => ['__unset__'], 'region' => '__unset__', 'to_date' => '2026-11-01'];
        self::assertSame(['Earlier owner'], $this->report($unset)['stores']->pluck('owner_name')->all());
        self::assertSame(['15.00'], array_column($this->csv($unset), 9));
        self::assertSame(['15.00'], array_column($this->csv($unset + ['group_by' => 'date']), 8));
        foreach ([['domain' => 'private.example'], ['team' => ['Private team']], ['region' => 'xiamen']] as $filter) {
            self::assertSame(0, $this->report($filter)['stores']->total());
            self::assertSame([], $this->csv($filter));
        }

        $this->projectCode = 'fuzhuang'; // Exercise the URL without a project_code as well.
        foreach (['index', 'export'] as $action) {
            foreach ([null, ...array_diff(array_keys(OperationProjectCatalog::all()), [$code]), 'unknown'] as $other) {
                try {
                    $this->controller->$action($this->request($other === null ? [] : ['project_code' => $other]));
                    self::fail('Accessed another project');
                } catch (HttpException $e) {
                    self::assertSame($other === 'unknown' ? 404 : 403, $e->getStatusCode());
                }
            }
        }
        $this->portal->menus->first()->is_enabled = false;
        $this->expectException(HttpException::class);
        $this->controller->export($this->request(['project_code' => $code]));
    }

    #[DataProvider('migratedProjects')]
    public function test_revenue_is_consistent_for_list_summary_reminders_and_both_exports(string $code, string $menu, string $alias): void
    {
        $this->enableOperations($code);
        $this->signInAsAssistant();
        $this->portal->setRelation('menus', $this->portal->menus->where('code', $menu)->values());
        $this->operation('2026-11-01 00:00:00', null, ['project' => $alias]);
        $time = '2026-12-07 10:30:00';
        $this->pay($time, 80, platform: 'NBC', status: '230', payload: '{"transaction":{"amount":"12.50"}}');
        $this->pay($time, 90, platform: 'ShopYY', status: '230', payload: '{"transaction":{"amount":7.50}}');
        $this->pay($time, 70, platform: 'shopyy', status: '230', payload: '{}');
        $this->pay($time, 50, platform: 'nbc', status: '230', payload: '{"transaction":{"amount":"invalid"}}');
        $this->pay($time, 10, payload: '{"transaction":{"amount":"999"}}');
        $this->pay($time, 600, platform: 'shopyy', status: '100', payload: '{"transaction":{"amount":"500"}}');
        $params = ['from_date' => '2026-12-07'];
        $data = $this->report($params);
        $expected = $code === 'baokuan-fashion' ? 300.0 : 30.0;
        self::assertSame(5, $data['summary']['orders_count']);
        self::assertSame($expected, $data['summary']['total_sales']);
        self::assertSame($expected / 5, $data['summary']['average_order_value']);
        self::assertEquals($expected / 5, $data['stores']->first()->analytics_average_order_value);
        self::assertEquals($expected, $data['stores']->first()->analytics_total_sales);
        self::assertEquals($expected, $data['emailReminderStores']->first()->analytics_total_sales);
        $totals = ['5', number_format($expected, 2), number_format($expected / 5, 2)];
        self::assertSame($totals, array_slice($this->csv($params)[0], 8, 3));
        self::assertSame($totals, array_slice($this->csv($params + ['group_by' => 'date'])[0], 7, 3));
        $earlier = $this->report(['to_date' => '2026-11-10']);
        self::assertSame(0, $earlier['summary']['orders_count']);
        self::assertSame(1, $earlier['summary']['email_purchase_reminder_count']);
    }

    public function test_reminders_check_the_current_project_store_permission_and_shopify_access_at_save_time(): void
    {
        $this->enableOperations('danbao-general');
        $this->store(2);
        $this->signInAsAssistant();
        $this->portal->setRelation('menus', $this->portal->menus->where('code', 'assistant_danbao_general_store_analytics')->values());
        $action = app(StoreEmailPurchaseReminderController::class);
        $store = AssistantDomainStore::findOrFail(1);
        $other = AssistantDomainStore::findOrFail(2);
        $request = static fn (?string $code, int $exempt = 1) => Request::create('/reminder', 'PATCH',
            ['exempt' => $exempt] + ($code === null ? [] : ['project_code' => $code]));
        $action($request('danbao-general'), $store);
        self::assertTrue($store->fresh()->email_purchase_reminder_exempt);
        self::assertSame(2, $store->fresh()->email_purchase_reminder_exempted_by);

        DB::table('assistant_domain_stores')->where('id', 1)->update(['project' => '爆款百货项目']);
        foreach ([[$store, 'danbao-general'], [$store, 'baokuan-general'], [$store, null], [$other, 'danbao-general']] as [$target, $code]) {
            try {
                $action($request($code, $target->id === 1 ? 0 : 1), $target);
                self::fail('Changed a reminder without store and current project access');
            } catch (HttpException $e) {
                self::assertSame(403, $e->getStatusCode());
            }
        }
        self::assertTrue($store->fresh()->email_purchase_reminder_exempt);
        self::assertFalse($other->fresh()->email_purchase_reminder_exempt);

        $this->portal->menus->push(new PortalMenu(['code' => 'assistant_shopify_analytics', 'is_enabled' => true]));
        try {
            $action($request(null, 0), $store);
            self::fail('The Shopify form cannot manage another platform');
        } catch (HttpException $e) {
            self::assertSame(403, $e->getStatusCode());
        }
        DB::table('assistant_domain_stores')->where('id', 1)->update(['site_builder' => 'shopify']);
        $action($request(null, 0), $store);
        self::assertFalse($store->fresh()->email_purchase_reminder_exempt);
    }

    public function test_missing_history_and_unauthorized_accounts_cannot_fall_back_to_old_statistics(): void
    {
        foreach ([503, 403] as $status) {
            if ($status === 403) {
                $this->enableOperations();
                $this->signInAsAssistant();
                DB::table('admin_role_users')->where('user_id', 2)->delete();
            }
            foreach (array_keys(OperationProjectCatalog::all()) as $code) {
                foreach (['index', 'export'] as $action) {
                    try {
                        $this->controller->$action($this->request(['project_code' => $code]));
                        self::fail('Unexpected access');
                    } catch (HttpException $e) {
                        self::assertSame($status, $e->getStatusCode());
                    }
                }
            }
        }
    }

    public function test_clothing_uses_shanghai_payments_at_exact_handover_and_midnight_for_both_exports(): void
    {
        $this->enableOperations();
        $this->operation('2026-11-30 16:00:00', '2026-12-07 09:33:00', ['project' => '郑州单包项目']);
        $this->operation('2026-12-07 09:33:00', null, [
            'owner_user_id' => 12, 'owner_name_snapshot' => 'Later owner', 'team' => '["Later"]',
            'project' => '郑州-单包项目', 'domain' => 'later.example', 'region' => 'xiamen',
        ]);
        $this->pay('2026-12-07 16:10:00', 10);
        $this->pay('2026-12-07 17:32:59', 20, platform: 'nbc', status: '230');
        $this->pay('2026-12-07 17:33:00', 40, platform: 'shopyy', status: '230');
        $this->pay('2026-12-07 17:40:00', 80, platform: 'xshoppy');
        $this->pay('2026-12-07 23:59:59', 160);
        $this->pay('2026-12-08 00:00:00', 320);
        $this->pay('2026-12-07 17:40:00', 1000, platform: 'nbc', status: '100');
        $params = ['from_date' => '2026-12-07', 'sort' => 'domain', 'direction' => 'asc'];
        $data = $this->report($params);
        self::assertSame(1, $data['summary']['stores_count']);
        self::assertSame(1, $data['summary']['active_stores_count']);
        self::assertSame(5, $data['summary']['orders_count']);
        self::assertSame(310.0, $data['summary']['total_sales']);
        self::assertSame(62.0, $data['summary']['average_order_value']);
        self::assertSame(['Earlier owner', 'Later owner'], $data['stores']->pluck('owner_name')->all());
        self::assertSame([2, 3], $data['stores']->pluck('analytics_orders_count')->all());
        self::assertSame('2026-12-07 17:32:59', $data['stores']->first()->ownership_period['to']);
        self::assertSame('2026-12-07 17:33:00', $data['stores']->last()->ownership_period['from']);
        $html = $this->html($data);
        self::assertSame(['zhengzhou', 'xiamen'], $data['stores']->pluck('region')->all());
        self::assertSame(['郑州单包项目', '郑州-单包项目'], $data['stores']->pluck('project')->all());
        self::assertSame('Original dept', $data['stores']->first()->operation_department_name);
        self::assertStringNotContainsString('Original dept', $html);
        self::assertStringNotContainsString('项目原名', $html);
        self::assertStringContainsString('<th>操作</th>', $html);
        self::assertStringContainsString('2026-12-07 23:59', $html);
        self::assertSame(3, substr_count($html, 'data-email-reminder-form data-exempt="1"'));
        $csv = $this->csv($params);
        self::assertSame(['Earlier', 'Later'], array_column($csv, 5));
        self::assertSame(['Earlier owner', 'Later owner'], array_column($csv, 6));
        self::assertSame(['30.00', '280.00'], array_column($csv, 9));
        self::assertSame('2026-12-07 23:59:59', $csv[1][11]);
        $days = $this->csv($params + ['group_by' => 'date', 'to_date' => '2026-12-08']);
        self::assertSame(['2026-12-07', '2026-12-07', '2026-12-08'], array_column($days, 0));
        self::assertSame(['30.00', '280.00', '320.00'], array_column($days, 8));
        self::assertSame('2026-12-08 00:00:00', $days[2][10]);
        $utc = $this->csv($params + ['timezone' => 'UTC', 'group_by' => 'date']);
        self::assertSame(['30.00', '600.00'], array_column($utc, 8));
        self::assertSame('2026-12-07 16:00:00', $utc[1][10]);
        self::assertSame(5, $this->report(['from_date' => '2026-12-07'])['summary']['orders_count']);
    }

    public function test_clothing_scopes_store_and_history_filters_before_listing_aggregating_and_exporting(): void
    {
        $this->enableOperations();
        $this->store(2);
        DB::table('assistant_domain_stores')->where('id', 1)->update(['project' => '单包百货项目']);
        $this->operation('2026-11-01 00:00:00', '2026-11-20 00:00:00', ['project' => 'shopline单包服装项目']);
        $this->operation('2026-11-20 00:00:00', null, ['project' => '单包百货项目', 'team' => '["Other project"]']);
        $this->operation('2026-11-01 00:00:00', null, ['assistant_domain_store_id' => 2, 'team' => '["Private"]']);
        $this->pay('2026-11-10 12:00:00', 90);
        $this->pay('2026-11-21 12:00:00', 10);
        $this->pay('2026-11-10 12:00:00', 990, store: 2);
        $this->pay('2026-11-01 06:00:00', 990, store: 2);
        $this->signInAsAssistant();
        $params = ['project_code' => 'fuzhuang'];
        $data = $this->report($params);
        self::assertSame(['Earlier'], $data['teamOptions']);
        self::assertSame(90.0, $data['summary']['total_sales']);
        self::assertSame(0, $data['unmatchedPayments']);
        self::assertSame(['earlier.example'], $data['stores']->pluck('domain')->all());
        self::assertSame(0, $data['summary']['email_purchase_reminder_count']);
        self::assertStringNotContainsString('data-email-reminder-form data-exempt', $this->html($data));
        self::assertSame(['90.00'], array_column($this->csv($params), 9));
        $matched = $params + ['team' => ['Earlier'], 'shop_name' => 'Earlier', 'domain' => 'earlier.', 'region' => 'zhengzhou'];
        self::assertSame(1, $this->report($matched)['summary']['orders_count']);
        self::assertCount(1, $this->csv($matched));
        foreach ([['team' => ['Private']], ['team' => ['A']], ['region' => 'xiamen'], ['domain' => 's1.example'], ['email_purchased' => '1']] as $filter) {
            self::assertSame(0, $this->report($params + $filter)['stores']->total());
        }
    }

    public function test_unmatched_and_other_project_payments_never_fall_back_to_the_current_owner(): void
    {
        $this->enableOperations();
        $this->store(2);
        $this->operation('2026-11-03 00:00:00', '2026-11-06 00:00:00');
        $this->operation('2026-11-04 00:00:00', '2026-11-05 00:00:00', ['project' => '单包百货项目']);
        $this->operation('2026-11-06 00:00:00', '2026-11-07 00:00:00', ['project' => '']);
        $this->operation('2026-11-07 00:00:00', '2026-11-08 00:00:00', ['project' => '单包百货项目']);
        $this->operation('2026-11-08 00:00:00', null, ['owner_user_id' => null, 'owner_name_snapshot' => null, 'team' => '[]', 'region' => null]);
        foreach ([2, 4, 6, 7, 8] as $day) {
            $this->pay("2026-11-0{$day} 12:00:00", $day);
        }
        $params = ['project_code' => 'fuzhuang'];
        $data = $this->report($params);
        self::assertSame(3, $data['unmatchedPayments']);
        self::assertStringContainsString('3 笔付款', $this->html($data));
        self::assertSame(1, $data['summary']['orders_count']);
        self::assertSame(8.0, $data['summary']['total_sales']);
        self::assertSame(2, $data['summary']['stores_count']);
        self::assertSame('Current', $this->report($params + ['owner_assignment' => 'assigned'])['stores']->first()->owner_name);
        $unset = $params + ['owner_assignment' => 'unassigned', 'region' => '__unset__', 'team' => ['__unset__']];
        self::assertSame([1], $this->report($unset)['stores']->pluck('id')->all());
        self::assertSame(['8.00'], array_column($this->csv($unset), 9));
    }

    public function test_clothing_paginates_and_exports_transferred_stores_once_across_chunks(): void
    {
        $this->enableOperations();
        for ($id = 2; $id <= 101; $id++) {
            $this->store($id, $id === 101 ? '单包百货项目' : '单包服装项目');
        }
        $this->operation('2026-11-01 00:00:00', '2026-12-08 00:00:00', [
            'assistant_domain_store_id' => 101, 'project' => '索引单包服装项目',
        ]);
        $this->pay('2026-12-07 17:40:00', 10, store: 101);
        $params = ['from_date' => '2026-12-06', 'region' => '', 'per_page' => 20];
        $request = $this->request($params);
        $request->query->set('region', null); // ConvertEmptyStringsToNull on an unfiltered form.
        $data = $this->controller->index($request)->getData();
        self::assertSame(101, $data['stores']->total());
        self::assertSame(6, $data['stores']->lastPage());
        self::assertSame(1, $data['summary']['active_stores_count']);
        self::assertSame(101, $data['stores']->first()->id);
        $csv = $this->csv($params);
        self::assertCount(101, $csv);
        self::assertSame('earlier.example', $csv[100][3]);
        $daily = $this->csv($params + ['group_by' => 'date']);
        self::assertCount(202, $daily);
        self::assertSame(['Earlier store', 'earlier.example', 'Shopline', '', ''], array_slice($daily[200], 1, 5));
        self::assertSame('0.00', $daily[200][8]);
        self::assertSame('10.00', $daily[201][8]);
        self::assertSame('Earlier owner', $daily[201][5]);
        self::assertSame(100, $this->report($params + ['team' => ['A']])['summary']['stores_count']);
    }

    private function store(int $id, ?string $project = null): void
    {
        $project ??= OperationProjectCatalog::get($this->projectCode)['store_projects'][0];
        DB::table('assistant_domain_stores')->insert([
            'id' => $id, 'shop_name' => 'Store '.$id, 'project' => $project, 'site_builder' => 'shopline',
            'domain' => 's'.$id.'.example', 'owner_user_id' => 12, 'user_name' => 'Legacy', 'team' => '["A"]',
        ]);
    }

    private function history(?int $id, ?string $name, string $from, ?string $until = null): void
    {
        DB::table('assistant_domain_store_owner_histories')->insert([
            'assistant_domain_store_id' => 1, 'owner_user_id' => $id, 'owner_name_snapshot' => $name,
            'event' => $id === null ? 'cleared' : 'assigned', 'effective_from' => $from, 'effective_to' => $until,
        ]);
    }

    private function pay(?string $time, float $amount, int $store = 1, string $platform = 'shopline', string $status = 'paid', ?string $payload = null): void
    {
        DB::table('fashion_logistics_orders')->insert([
            'assistant_domain_store_id' => $store, 'paid_at_utc' => $time, 'order_created_at_utc' => '2026-10-01 00:00:00',
            'total_amount' => $amount, 'source_payload' => $payload, 'source_platform' => $platform, 'payment_status' => $status, 'source_synced_at' => $time,
        ]);
    }

    private function request(array $params): Request
    {
        if ($this->projectCode !== 'fuzhuang') {
            $params += ['project_code' => $this->projectCode];
        }
        return Request::create('/assistant/fashion-store-analytics', 'GET', $params + [
            'from_date' => '2026-11-01', 'to_date' => '2026-12-07', 'timezone' => 'Asia/Shanghai',
        ]);
    }

    private function report(array $params = []): array
    {
        return $this->controller->index($this->request($params))->getData();
    }

    private function csv(array $params): array
    {
        $response = $this->controller->export($this->request($params));
        ob_start();
        try {
            $response->sendContent();
            $lines = explode("\n", trim(ob_get_contents()));
        } finally {
            ob_end_clean();
        }
        $headers = str_getcsv(array_shift($lines));
        self::assertCount(($params['group_by'] ?? '') === 'date' ? 14 : 15, $headers);
        self::assertSame(['归属开始时间', '归属结束时间'], array_slice($headers, -2));
        if (isset($lines[0])) {
            self::assertCount(count($headers), str_getcsv($lines[0]));
        }

        return array_map('str_getcsv', $lines);
    }
}
