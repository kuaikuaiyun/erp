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
        $db->statement('CREATE TABLE admin_roles (id INTEGER, parent_id INTEGER, slug TEXT)');
        $db->statement("INSERT INTO admin_roles VALUES (23, 22, 'dept-23')");
        $db->statement('CREATE TABLE assistant_dept_operation_scopes (assistant_department_id INTEGER, operation_department_id INTEGER)');
        $db->statement('INSERT INTO assistant_dept_operation_scopes VALUES (13, 23)');
        $db->statement('CREATE TABLE assistant_advertising_agencies (id INTEGER, assistant_department_id INTEGER, name TEXT, advertising_media_id INTEGER, is_enabled INTEGER)');
        $db->statement('CREATE TABLE assistant_advertising_media (id INTEGER, assistant_department_id INTEGER, name TEXT, is_enabled INTEGER)');
        $db->statement("INSERT INTO assistant_advertising_agencies VALUES (19,13,'Agency',3,1),(23,13,'Agency',5,1),(42,14,'Agency',8,1)");
        $db->statement("INSERT INTO assistant_advertising_media VALUES (3,13,'Google',1),(5,13,'MediaGo',1),(8,14,'MediaGo',1)");
        $db->statement('CREATE TABLE operation_reports (id INTEGER PRIMARY KEY, operation_department_id INTEGER, status TEXT, deleted_at TEXT, advertising_rows TEXT)');
        $db->statement('CREATE TABLE fashion_advertising_reports (id INTEGER, status TEXT, deleted_at TEXT)');
        $db->statement('CREATE TABLE fashion_ad_spend_entries (fashion_advertising_report_id INTEGER, account_number TEXT, agency TEXT, media TEXT)');
        $db->statement('CREATE TABLE assistant_advertising_accounts (id INTEGER PRIMARY KEY, assistant_department_id INTEGER, operation_department_id INTEGER, account_number TEXT, account_name TEXT, agency TEXT, media TEXT, advertising_agency_id INTEGER, advertising_media_id INTEGER, is_enabled INTEGER, updated_at TEXT, created_at TEXT, timezone TEXT, store_domain TEXT, assistant_domain_store_id INTEGER)');
        $db->statement("INSERT INTO assistant_advertising_accounts VALUES (1,13,23,'39491','Demo','Agency','Google',19,3,1,NULL,NULL,'+08:00',NULL,NULL)");
        $db->table('operation_reports')->insert(['operation_department_id' => 23, 'status' => 'approved',
            'advertising_rows' => json_encode([['account_number' => '39491', 'account_name' => 'Demo', 'agency' => 'agency', 'media_source' => 'MediaGo']])]);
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

    public function test_conflicting_approved_spend_is_not_rewritten(): void
    {
        $db = DB::connection('repair');
        $db->statement("INSERT INTO fashion_advertising_reports VALUES (1,'approved',NULL)");
        $db->statement("INSERT INTO fashion_ad_spend_entries VALUES (1,'39491','Agency','NewsBreak')");
        $this->artisan('advertising:repair-account-media --apply')->assertSuccessful();
        $this->assertSame('Google', $db->table('assistant_advertising_accounts')->value('media'));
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
