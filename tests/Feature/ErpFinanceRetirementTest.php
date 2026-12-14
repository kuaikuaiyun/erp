<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ErpFinanceRetirementTest extends TestCase
{
    public function test_retirement_is_scoped_and_repeatable(): void
    {
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'admin.database.connection' => null,
            'queue.connections.database.connection' => 'sqlite', 'queue.connections.database.table' => 'jobs',
            'queue.failed.driver' => 'database-uuids', 'queue.failed.database' => 'sqlite',
        ]);
        DB::statement('CREATE TABLE portals (id INTEGER PRIMARY KEY, code TEXT)');
        DB::statement("INSERT INTO portals VALUES (1,'caiwu'),(2,'uppay')");
        DB::statement('CREATE TABLE admin_permissions (id INTEGER PRIMARY KEY, slug TEXT)');
        DB::statement("INSERT INTO admin_permissions VALUES (1,'finance.view'),(2,'uppay.view'),(3,'finance.manage')");
        $children = ['portal_menus', 'portal_departments', 'portal_members', 'portal_home_folder_portals'];
        $grants = ['admin_role_permissions', 'admin_user_permissions', 'admin_department_permission_scopes', 'admin_user_permission_overrides'];
        foreach (array_merge($children, $grants) as $table) {
            $key = in_array($table, $children, true) ? 'portal_id' : 'permission_id';
            DB::statement("CREATE TABLE $table ($key INTEGER)");
            DB::statement("INSERT INTO $table VALUES (1),(2)");
        }
        foreach (['jobs', 'failed_jobs'] as $table) {
            DB::statement("CREATE TABLE $table (id INTEGER PRIMARY KEY, queue TEXT, payload TEXT)");
            foreach (['App\Jobs\SyncFinancePayPalOrders', 'App\Jobs\ProcessShopifyWebhookJob'] as $class) {
                DB::table($table)->insert(['queue' => 'finance-orders', 'payload' => json_encode(['data' => ['commandName' => $class]])]);
            }
        }
        $protected = [
            'finance_sync_pending', 'finance_sync_records', 'finance_sync_state',
            'uppay_risk_batches', 'uppay_risk_display_snapshots', 'payment_paypal_account_risk_snapshots',
            'finance_unknown', 'retired_erp_finance_unknown',
        ];
        $retired = ['finance_application_tracking', 'finance_records', 'finance_sync_logs', 'retired_erp_finance_sync_pages'];
        foreach (array_merge($protected, $retired) as $table) {
            DB::statement("CREATE TABLE $table (id INTEGER PRIMARY KEY)");
            DB::statement("INSERT INTO $table VALUES (42)");
        }
        DB::statement('PRAGMA foreign_keys = ON');
        DB::statement("ATTACH DATABASE ':memory:' AS unrelated");
        DB::statement('CREATE TABLE unrelated.retired_erp_finance_records (id INTEGER PRIMARY KEY)');
        DB::statement('INSERT INTO unrelated.retired_erp_finance_records VALUES (99)');
        foreach (['', 'retired_erp_'] as $prefix) {
            DB::statement("CREATE TABLE {$prefix}finance_credit_account_groups (id INTEGER PRIMARY KEY)");
            DB::statement("CREATE TABLE {$prefix}finance_payment_accounts (card_group_id INTEGER REFERENCES {$prefix}finance_credit_account_groups(id))");
            DB::statement("INSERT INTO {$prefix}finance_credit_account_groups VALUES (1)");
            DB::statement("INSERT INTO {$prefix}finance_payment_accounts VALUES (1)");
        }
        DB::statement('CREATE TABLE logistics_orders (id INTEGER PRIMARY KEY, bill_number TEXT, payment_gateway_order_id TEXT)');
        DB::statement('CREATE INDEX finance_match_bill_number_idx ON logistics_orders (bill_number)');
        DB::statement('CREATE TRIGGER fs_logistics_orders_insert AFTER INSERT ON logistics_orders BEGIN INSERT INTO finance_sync_pending VALUES (NEW.id); END');

        $portal = require database_path('migrations/2026_12_14_000001_retire_erp_finance_portal.php');
        $drop = require database_path('migrations/2026_12_14_000004_drop_retired_erp_finance_tables.php');
        $indexes = require database_path('migrations/2026_12_14_000003_clean_logistics_order_indexes.php');
        try {
            $drop->up();
            self::fail('Two copies of one table must stop the migration before any DROP.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('Both finance_payment_accounts', $exception->getMessage());
        }
        self::assertSame(42, DB::table('finance_application_tracking')->value('id'));
        foreach (['finance_payment_accounts', 'finance_credit_account_groups'] as $table) {
            self::assertTrue(Schema::hasTable($table));
            Schema::drop($table);
            $retired[] = 'retired_erp_'.$table;
        }
        for ($i = 0; $i < 2; $i++) {
            $portal->up();
            $indexes->up();
            $drop->up();
        }

        self::assertSame(['uppay'], DB::table('portals')->pluck('code')->all());
        self::assertSame(['uppay.view'], DB::table('admin_permissions')->pluck('slug')->all());
        foreach (['portal_id' => $children, 'permission_id' => $grants, 'id' => ['jobs', 'failed_jobs']] as $key => $tables) {
            foreach ($tables as $table) {
                self::assertSame([2], DB::table($table)->pluck($key)->all(), $table);
            }
        }
        foreach ($protected as $table) {
            self::assertSame(42, DB::table($table)->value('id'));
        }
        foreach ($retired as $table) {
            self::assertFalse(Schema::hasTable($table), $table);
        }
        self::assertSame(99, DB::table('unrelated.retired_erp_finance_records')->value('id'));
        self::assertTrue(Schema::hasIndex('logistics_orders', 'lo_bill_number_idx'));
        self::assertTrue(Schema::hasIndex('logistics_orders', 'lo_payment_gateway_order_id_idx'));
        DB::table('logistics_orders')->insert(['id' => 43]);
        $this->assertDatabaseHas('finance_sync_pending', ['id' => 43]);

        self::assertArrayNotHasKey('caiwu', config('portals.main_domain_paths'));
        self::assertFalse(Route::has('finance.home'));
        self::assertTrue(Route::has('uppay.risk.index'));
        self::assertTrue(Route::has('finance-sync.snapshot'));
        self::assertSame('publishDisplay', Route::getRoutes()->match(
            \Illuminate\Http\Request::create('/api/v1/uppay/ye-risk/display/10', 'POST')
        )->getActionMethod());
    }
}
