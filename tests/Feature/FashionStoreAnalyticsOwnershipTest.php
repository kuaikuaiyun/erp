<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Portal;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\Http\Controllers\FashionStoreAnalyticsController;
use App\Portals\Fashion\OperationProjectCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FashionStoreAnalyticsOwnershipTest extends TestCase
{
    private FashionStoreAnalyticsController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'admin.database.connection' => null]);
        DB::purge('sqlite');
        app()->setLocale('zh-CN');
        DB::statement('CREATE TABLE admin_users (id INTEGER PRIMARY KEY, name TEXT, username TEXT, status INTEGER)');
        DB::statement('CREATE TABLE assistant_domain_stores (
            id INTEGER PRIMARY KEY, shop_name TEXT, domain TEXT, site_builder TEXT, team TEXT, project TEXT,
            owner_user_id INTEGER, user_name TEXT, email_purchased INTEGER DEFAULT 0,
            email_purchase_reminder_exempt INTEGER DEFAULT 0, email_purchase_reminder_exempt_reason TEXT)');
        DB::statement('CREATE TABLE fashion_logistics_orders (
            id INTEGER PRIMARY KEY, assistant_domain_store_id INTEGER, source_platform TEXT, payment_status TEXT,
            total_amount NUMERIC, paid_at_utc DATETIME, order_created_at_utc DATETIME, source_synced_at DATETIME)');
        (require database_path('migrations/2026_10_30_000003_create_assistant_domain_store_owner_histories.php'))->up();

        $user = new class extends AdminUser {
            public function isAdministrator(): bool { return true; }
        };
        $portal = (new Portal(['code' => 'zhuli']))->setRelation('menus', collect());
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

    public function test_all_projects_split_by_payment_instant_and_count_each_store_once(): void
    {
        $this->pay('2026-11-01 00:00:00', 10);
        $this->pay('2026-12-07 09:32:59', 20);
        $this->pay('2026-12-07 09:33:00', 60);
        $this->pay('2026-12-07 16:00:00', 400);
        $this->pay(null, 900);
        $this->pay('2026-12-07 08:00:00', 500, platform: 'nbc', status: '100');
        $this->store(2, 'Other project');
        $this->pay('2026-12-07 10:00:00', 800, store: 2);

        foreach (OperationProjectCatalog::all() as $code => $project) {
            DB::table('assistant_domain_stores')->where('id', 1)->update(['project' => $project['store_projects'][0]]);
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
            self::assertSame(['Former'], $this->report(['project_code' => $code, 'to_date' => '2026-11-30'])['stores']->pluck('owner_name')->all());
            self::assertSame(['Current'], $this->report(['project_code' => $code, 'from_date' => '2026-12-08', 'to_date' => '2026-12-08'])['stores']->pluck('owner_name')->all());
        }
    }

    public function test_uncovered_and_cleared_payments_never_use_the_current_owner_and_overlaps_do_not_duplicate(): void
    {
        $this->history(11, 'Former', '2026-12-07 09:33:00', '2026-12-07 10:00:00');
        $this->history(null, null, '2026-12-07 10:00:00');
        $this->pay('2026-01-01 00:00:00', 3);
        $this->pay('2026-12-07 09:33:00', 7);
        $this->pay('2026-12-07 10:00:00', 11);
        $params = ['from_date' => '2026-01-01'];
        $data = $this->report($params);
        self::assertSame(3, $data['summary']['orders_count']);
        self::assertSame(21.0, $data['summary']['total_sales']);
        $assigned = $this->report($params + ['owner_assignment' => 'assigned']);
        self::assertSame(['Former'], $assigned['stores']->pluck('owner_name')->all());
        self::assertSame(7.0, $assigned['summary']['total_sales']);
        $unassigned = $this->report($params + ['owner_assignment' => 'unassigned']);
        self::assertSame([null], $unassigned['stores']->pluck('owner_name')->all());
        self::assertSame(14.0, $unassigned['summary']['total_sales']);
        $csv = $this->csv($params + ['owner_assignment' => 'unassigned']);
        self::assertCount(1, $csv);
        self::assertSame(['未归属', 'Asia/Shanghai', '2', '14.00'], array_slice($csv[0], 6, 4));
    }

    public function test_csv_preserves_both_owners_on_handover_day_and_pads_empty_dates_without_reusing_sales(): void
    {
        $this->pay('2026-12-07 09:32:59', 10, platform: 'shopyy', status: '230');
        $this->pay('2026-12-07 09:33:00', 30);
        $this->pay('2026-12-07 16:00:00', 40);
        $params = ['from_date' => '2026-12-06', 'to_date' => '2026-12-08'];
        $stores = $this->csv($params);
        self::assertSame(['Former', 'Current'], array_column($stores, 6));
        self::assertSame(['10.00', '70.00'], array_column($stores, 9));
        self::assertSame(['10.00', '35.00'], array_column($stores, 10));
        $daily = $this->csv($params + ['group_by' => 'date']);
        self::assertSame(['2026-12-06', '2026-12-07', '2026-12-07', '2026-12-08'], array_column($daily, 0));
        self::assertSame(['', 'Former', 'Current', 'Current'], array_column($daily, 5));
        self::assertSame(['0.00', '10.00', '30.00', '40.00'], array_column($daily, 8));
        self::assertSame(['', '2026-12-07 17:32:59', '2026-12-07 17:33:00', '2026-12-08 00:00:00'], array_column($daily, 10));
        $utc = $this->csv($params + ['group_by' => 'date', 'timezone' => 'UTC']);
        self::assertSame(['0.00', '10.00', '70.00', '0.00'], array_column($utc, 8));
    }

    public function test_store_filters_and_reassignment_do_not_change_the_payment_total(): void
    {
        $this->store(2);
        DB::table('assistant_domain_stores')->where('id', 2)->update(['shop_name' => 'Store 1']);
        $this->pay('2026-12-07 09:32:59', 1000, store: 2);
        $this->history(11, 'Former', '2026-12-09 00:00:00');
        // Synthetic amounts exercise cents and a returning owner without using production orders.
        for ($i = 0; $i < 134; $i++) {
            $this->pay('2026-11-10 00:00:00', 35);
        }
        $this->pay('2026-12-07 09:33:00', 20.05);
        $this->pay('2026-12-09 00:00:00', 14.01);
        $params = ['domain' => 's1.example', 'team' => ['A'], 'to_date' => '2026-12-21'];
        $data = $this->report($params);
        self::assertSame(136, $data['summary']['orders_count']);
        self::assertSame(4724.06, round($data['summary']['total_sales'], 2));
        self::assertSame(34.74, round($data['summary']['average_order_value'], 2));
        self::assertSame(1, $data['summary']['stores_count']);
        self::assertSame(2, $data['stores']->total());
        self::assertSame([135, 1], $data['stores']->pluck('analytics_orders_count')->all());
        self::assertSame(['4704.01', '20.05'], array_column($this->csv($params), 9));
    }

    public function test_empty_stores_keep_current_owner_and_export_across_chunk_boundary(): void
    {
        for ($id = 2; $id <= 101; $id++) {
            $this->store($id);
        }
        $this->pay('2026-12-07 09:32:59', 20);
        $this->pay('2026-12-07 09:33:00', 60);
        $data = $this->report();
        self::assertSame(101, $data['summary']['stores_count']);
        self::assertSame(1, $data['summary']['active_stores_count']);
        self::assertSame(102, $data['stores']->total());
        $rows = $this->csv([]);
        self::assertCount(102, $rows);
        self::assertSame('Store 101', $rows[101][2]);
        self::assertSame('Current', $rows[101][6]);
        self::assertSame('0', $rows[101][8]);
        $daily = $this->csv(['from_date' => '2026-12-07', 'group_by' => 'date']);
        self::assertCount(102, $daily);
        self::assertSame(['Former', 'Current', 'Current'], array_slice(array_column($daily, 5), 0, 3));
        self::assertSame('Store 101', $daily[101][1]);
        self::assertSame('0.00', $daily[101][8]);
    }

    private function store(int $id, string $project = '单包服装项目'): void
    {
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

    private function pay(?string $time, float $amount, int $store = 1, string $platform = 'shopline', string $status = 'paid'): void
    {
        DB::table('fashion_logistics_orders')->insert([
            'assistant_domain_store_id' => $store, 'paid_at_utc' => $time, 'order_created_at_utc' => '2026-10-01 00:00:00',
            'total_amount' => $amount, 'source_platform' => $platform, 'payment_status' => $status, 'source_synced_at' => $time,
        ]);
    }

    private function request(array $params): Request
    {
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
        array_shift($lines);

        return array_map('str_getcsv', $lines);
    }
}
