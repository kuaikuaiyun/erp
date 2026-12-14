<?php

namespace Tests\Unit;

use App\Models\AssistantAdvertisingAgency;
use App\Models\AssistantAdvertisingMedia;
use App\Portals\Assistant\Http\Controllers\AdvertisingAccountController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdvertisingAccountMediaRepairTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.database.connection' => 'repair', 'database.connections.repair' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        Storage::fake('local');
        $db = DB::connection('repair');
        $db->statement('CREATE TABLE admin_roles (id INTEGER, parent_id INTEGER, slug TEXT, sort INTEGER, name TEXT)');
        $db->statement("INSERT INTO admin_roles VALUES (23, 22, 'dept-23', 23, 'Team')");
        $db->statement('CREATE TABLE assistant_dept_operation_scopes (assistant_department_id INTEGER, operation_department_id INTEGER)');
        $db->statement('INSERT INTO assistant_dept_operation_scopes VALUES (13, 23)');
        $db->statement('CREATE TABLE assistant_advertising_agencies (id INTEGER, assistant_department_id INTEGER, name TEXT, advertising_media_id INTEGER, is_enabled INTEGER)');
        $db->statement('CREATE TABLE assistant_advertising_media (id INTEGER, assistant_department_id INTEGER, name TEXT, is_enabled INTEGER)');
        $db->statement("INSERT INTO assistant_advertising_agencies VALUES (19,13,'Agency',3,1),(23,13,'Agency',5,1),(42,14,'Agency',8,1)");
        $db->statement("INSERT INTO assistant_advertising_media VALUES (3,13,'Google',1),(5,13,'MediaGo',1),(8,14,'MediaGo',1)");
        $db->statement('CREATE TABLE operation_reports (id INTEGER PRIMARY KEY, operation_department_id INTEGER, report_date TEXT, status TEXT, deleted_at TEXT, advertising_rows TEXT)');
        $db->statement('CREATE TABLE admin_users (id INTEGER PRIMARY KEY)');
        $db->statement('INSERT INTO admin_users VALUES (31)');
        $db->statement('CREATE TABLE admin_role_users (role_id INTEGER, user_id INTEGER)');
        $db->statement('INSERT INTO admin_role_users VALUES (23,31)');
        $db->statement("CREATE TABLE fashion_advertising_reports (id INTEGER, status TEXT, deleted_at TEXT, project_code TEXT DEFAULT 'fuzhuang', submitter_id INTEGER DEFAULT 31, report_date TEXT DEFAULT '2026-11-25')");
        $db->statement('CREATE TABLE fashion_ad_spend_entries (fashion_advertising_report_id INTEGER, account_number TEXT, agency TEXT, media TEXT, id INTEGER PRIMARY KEY, account_name TEXT)');
        $db->statement('CREATE TABLE assistant_advertising_accounts (id INTEGER PRIMARY KEY, assistant_department_id INTEGER, operation_department_id INTEGER, account_number TEXT, account_name TEXT, agency TEXT, media TEXT, advertising_agency_id INTEGER, advertising_media_id INTEGER, is_enabled INTEGER, updated_at TEXT, created_at TEXT, timezone TEXT, store_domain TEXT, assistant_domain_store_id INTEGER)');
        $db->statement("INSERT INTO assistant_advertising_accounts VALUES (1,13,23,'39491','Demo','Agency','Google',19,3,1,NULL,NULL,'+08:00',NULL,NULL)");
        $db->statement('ALTER TABLE assistant_advertising_accounts ADD COLUMN operator_user_id INTEGER');
        foreach (['2026-11-21', '2026-11-22'] as $date) {
            $db->table('operation_reports')->insert(['operation_department_id' => 23, 'status' => 'approved', 'report_date' => $date,
                'advertising_rows' => json_encode([['account_number' => '39491', 'account_name' => 'Demo', 'agency' => 'agency', 'media_source' => 'MediaGo']])]);
        }
    }

    public function test_preview_then_correct_both_ids_without_changing_timezone(): void
    {
        $table = DB::connection('repair')->table('assistant_advertising_accounts');
        $this->artisan('advertising:repair-account-media')->assertSuccessful();
        $this->assertSame('Google', $table->value('media'));
        $this->artisan('advertising:repair-account-media --apply')->assertSuccessful();
        $row = $table->first();
        $this->assertSame(['MediaGo', 23, 5, '+08:00'], [$row->media, $row->advertising_agency_id, $row->advertising_media_id, $row->timezone]);
        $this->artisan('advertising:repair-account-media --apply')->assertSuccessful();
        $this->assertCount(1, Storage::disk('local')->files('advertising-repairs'));
    }

    public function test_backfilled_copy_uses_original_approved_spend_and_its_own_department_configuration(): void
    {
        $db = DB::connection('repair');
        $db->statement("INSERT INTO admin_roles VALUES (30, NULL, 'dept-30', 30, 'Other')");
        $db->statement('INSERT INTO assistant_dept_operation_scopes VALUES (14,30)');
        $table = $db->table('assistant_advertising_accounts');
        $table->insert([
            'id' => 2, 'assistant_department_id' => 14, 'operation_department_id' => 23,
            'account_number' => '39491', 'account_name' => 'Demo', 'agency' => 'Agency',
            'media' => 'Google', 'is_enabled' => 1,
        ]);
        $table->insert([
            'id' => 3, 'assistant_department_id' => 15, 'operation_department_id' => 30,
            'account_number' => '39491', 'account_name' => 'Demo', 'agency' => 'Agency',
            'media' => 'Google', 'is_enabled' => 1,
        ]);
        $db->statement("INSERT INTO assistant_advertising_media VALUES (9,15,'MediaGo',1)");
        $db->statement("INSERT INTO assistant_advertising_agencies VALUES (43,15,'Agency',9,1)");

        $migration = require database_path('migrations/2026_12_14_000006_reconcile_advertising_media_from_full_summary.php');
        $migration->up();
        $this->assertSame([23, 42, null], $table->orderBy('id')->pluck('advertising_agency_id')->all());
        $this->assertSame([5, 8, null], $table->pluck('advertising_media_id')->all());
        $this->assertSame(['MediaGo', 'MediaGo', 'Google'], $table->pluck('media')->all());
        $this->artisan('advertising:repair-account-media --apply')->expectsOutputToContain('可修正 0 条')->assertSuccessful();
        $this->assertCount(1, Storage::disk('local')->files('advertising-repairs'));
    }

    public function test_conflicting_approved_spend_is_not_rewritten(): void
    {
        $db = DB::connection('repair');
        $db->statement("INSERT INTO fashion_advertising_reports (id,status,deleted_at) VALUES (1,'approved',NULL)");
        $db->statement("INSERT INTO fashion_ad_spend_entries (fashion_advertising_report_id,account_number,agency,media) VALUES (1,'39491','Agency','NewsBreak')");
        $this->artisan('advertising:repair-account-media --apply')->assertSuccessful();
        $this->assertSame('Google', $db->table('assistant_advertising_accounts')->value('media'));
    }

    public function test_fashion_only_long_number_and_history_access(): void
    {
        $db = DB::connection('repair');
        $number = '2097964092279660545';
        $table = $db->table('assistant_advertising_accounts');
        $table->update(['operation_department_id' => null, 'operator_user_id' => 31, 'account_number' => $number]);
        $db->statement("INSERT INTO assistant_advertising_media VALUES (10,13,'NewsBreak',1)");
        $db->statement("INSERT INTO assistant_advertising_agencies VALUES (24,13,'Agency',10,1)");
        $db->statement("INSERT INTO fashion_advertising_reports (id,status,deleted_at) VALUES (1,'approved',NULL),(2,'pending',NULL),(3,'approved','2026-12-01'),(4,'rejected',NULL)");
        foreach ([1,2,3,4] as $id) {
            $db->table('fashion_ad_spend_entries')->insert(['fashion_advertising_report_id' => $id, 'account_number' => $number,
                'account_name' => 'Demo', 'agency' => 'Agency', 'media' => $id === 1 ? 'NewsBreak' : 'Google']);
        }
        $history = app(\App\Portals\Assistant\AdvertisingAccountHistory::class);
        $this->assertSame([], $history->lookup($table->get(), [99]));
        $row = $history->lookup(\App\Models\AssistantAdvertisingAccount::all(), [23])[$number];
        $this->assertSame(['2026-11-25', 1, ['newsbreak'=>'NewsBreak']], [$row['latest'], $row['count'], $row['media']]);
        $this->artisan('advertising:repair-account-media --apply')->assertSuccessful();
        $this->assertSame('Google', $table->value('media'));
        $db->statement("INSERT INTO fashion_advertising_reports (id,status,report_date) VALUES (5,'approved','2026-11-26')");
        $db->table('fashion_ad_spend_entries')->insert(['fashion_advertising_report_id' => 5, 'account_number' => $number,
            'account_name' => 'Demo', 'agency' => 'Agency', 'media' => 'NewsBreak']);
        $migration = require database_path('migrations/2026_12_14_000005_reconcile_backfilled_advertising_media.php');
        $migration->up();
        $this->assertSame('NewsBreak', $table->value('media'));
    }

    public function test_repeated_same_day_and_mixed_account_names_are_not_auto_corrected(): void
    {
        $db = DB::connection('repair');
        $history = app(\App\Portals\Assistant\AdvertisingAccountHistory::class);
        $table = $db->table('assistant_advertising_accounts');
        $db->table('operation_reports')->update(['report_date' => '2026-11-22']);
        $this->assertSame('insufficient', $history->assess($table->get(), [23])[1]['reason']);
        $db->table('operation_reports')->insert(['operation_department_id' => 23, 'status' => 'approved', 'report_date' => '2026-11-23',
            'advertising_rows' => json_encode([['account_number' => '39491', 'account_name' => 'Demo', 'agency' => 'agency', 'media_source' => 'MediaGo']])]);
        $db->table('operation_reports')->insert(['operation_department_id' => 23, 'status' => 'approved', 'report_date' => '2026-11-24',
            'advertising_rows' => json_encode([['account_number' => '39491', 'account_name' => 'Other', 'agency' => 'agency', 'media_source' => 'MediaGo']])]);
        $review = $history->assess($table->get(), [23])[1];
        $this->assertSame('identity', $review['reason']);
        $this->assertCount(2, $review['history']['details']);
        $this->artisan('advertising:repair-account-media --apply')->assertSuccessful();
        $this->assertSame('Google', $table->value('media'));
    }

    public function test_different_media_on_similar_ids_vetoes_even_targeted_repair(): void
    {
        $db = DB::connection('repair');
        $db->statement("INSERT INTO assistant_advertising_accounts (id,assistant_department_id,operation_department_id,account_number,account_name,agency,media,is_enabled)
            VALUES (2,13,23,'39-491','Demo','Agency','Google',1)");
        $db->table('operation_reports')->insert(['operation_department_id' => 23, 'status' => 'approved', 'report_date' => '2026-11-25',
            'advertising_rows' => json_encode([['account_number' => '39-491', 'account_name' => 'Demo', 'agency' => 'agency', 'media_source' => 'Google']])]);
        $table = $db->table('assistant_advertising_accounts');
        $review = app(\App\Portals\Assistant\AdvertisingAccountHistory::class)->assess($table->get(), [23])[1];
        $this->assertSame('variant', $review['reason']);
        $this->artisan('advertising:repair-account-media --number=39491 --apply')->assertSuccessful();
        $this->assertSame('Google', $table->where('id', 1)->value('media'));
    }

    public function test_manual_and_missing_accounts_stay_unchanged(): void
    {
        $db = DB::connection('repair');
        $table = $db->table('assistant_advertising_accounts');
        $table->update(['operation_department_id' => null]);
        $this->artisan('advertising:repair-account-media --apply')->assertSuccessful();
        $this->assertSame('Google', $table->value('media'));
        $table->update(['operation_department_id' => 23, 'account_number' => '3949']);
        $this->artisan('advertising:repair-account-media --apply')->expectsOutputToContain('无已审核明细 1 条')->assertSuccessful();
        $this->assertSame(['Google'], $db->table('assistant_advertising_accounts')->pluck('media')->all());
    }

    public function test_initial_fashion_backfill_only_uses_approved_spend_in_bound_department(): void
    {
        $db = DB::connection('repair');
        $db->statement('ALTER TABLE fashion_ad_spend_entries ADD COLUMN assistant_domain_store_id INTEGER');
        $db->statement('ALTER TABLE fashion_ad_spend_entries ADD COLUMN store_domain TEXT');
        $db->statement("INSERT INTO fashion_advertising_reports (id,status) VALUES (1,'approved'),(2,'pending')");
        $db->statement("INSERT INTO fashion_ad_spend_entries (fashion_advertising_report_id,account_number,agency,media,account_name)
            VALUES (1,'123','Agency','MediaGo','A'),(2,'456','Agency','MediaGo','B')");
        $migration = require database_path('migrations/2026_12_04_000003_create_assistant_advertising_accounts.php');
        $migration->up();
        $this->assertSame([13], $db->table('assistant_advertising_accounts')->where('account_number','123')->pluck('assistant_department_id')->all());
        $this->assertFalse($db->table('assistant_advertising_accounts')->where('account_number','456')->exists());
    }

    public function test_backfill_and_manual_selection_resolve_agency_by_medium_within_department(): void
    {
        $migration = require database_path('migrations/2026_12_04_000004_backfill_operation_advertising_accounts.php');
        $migration->up();
        $this->assertSame(23, DB::connection('repair')->table('assistant_advertising_accounts')->value('advertising_agency_id'));
        $class = new \ReflectionClass(AdvertisingAccountController::class);
        $resolved = $class->getMethod('agencyForMedia')->invoke($class->newInstanceWithoutConstructor(),
            AssistantAdvertisingAgency::find(19), AssistantAdvertisingMedia::find(5));
        $this->assertSame(23, $resolved->id);
    }
}
