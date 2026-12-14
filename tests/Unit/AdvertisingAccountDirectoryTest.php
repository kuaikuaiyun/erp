<?php

namespace Tests\Unit;

use App\Models\AdminUser;
use App\Models\AssistantAdvertisingAccount;
use App\Models\Department;
use App\Models\Portal;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AdvertisingAccountDefaultsService;
use App\Portals\Assistant\AdvertisingAccountDirectory;
use App\Portals\Assistant\AssistantAdvertisingScopeService;
use App\Portals\Assistant\Http\Controllers\AdvertisingAccountController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdvertisingAccountDirectoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.database.connection' => 'directory', 'database.connections.directory' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        $db = DB::connection('directory');
        $db->statement('CREATE TABLE assistant_advertising_accounts (id INTEGER PRIMARY KEY, assistant_department_id INTEGER,
            account_number TEXT, account_name TEXT, advertising_agency_id INTEGER, advertising_media_id INTEGER,
            agency TEXT, media TEXT, timezone TEXT, is_enabled INTEGER, updated_at TEXT, created_at TEXT,
            operator_user_id INTEGER, operation_department_id INTEGER, store_domain TEXT)');
        $db->statement('CREATE UNIQUE INDEX assistant_ad_accounts_department_number_unique
            ON assistant_advertising_accounts (assistant_department_id, account_number)');
        (require database_path('migrations/2026_12_14_000007_allow_reusing_disabled_advertising_account_numbers.php'))->up();
        foreach (['8058689668', '805-868-9668', '08058689668', '805 868 9668', '805–868–9668'] as $i => $number) {
            $db->table('assistant_advertising_accounts')->insert([
                'id' => $i + 1, 'assistant_department_id' => $i === 3 ? 14 : 13,
                'account_number' => $number, 'account_name' => 'Example', 'is_enabled' => $i !== 4,
            ]);
        }
    }

    public function test_variants_are_scoped_and_preserve_leading_zeros(): void
    {
        $directory = new AdvertisingAccountDirectory(13);
        $this->assertCount(1, $directory->similarGroups());
        foreach (['8058689668', '805-868-9668', '805 868 9668'] as $number) {
            $this->assertSame([1,2], $directory->search('', '', $number, true)->pluck('id')->all());
        }
        $this->assertSame('', AdvertisingAccountDirectory::key('abc-123'));
        $this->assertSame('n001234567890123456789', AdvertisingAccountDirectory::key('001-234567890123456789'));
    }

    private function controller(): AdvertisingAccountController
    {
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')->andReturn([
            'user' => new AdminUser(), 'portal' => (new Portal())->forceFill(['code' => 'zhuli']),
        ]);
        $this->mock(AssistantAdvertisingScopeService::class)->shouldReceive('selectedDepartment')
            ->andReturn((new Department())->forceFill(['id' => 13]));
        return app(AdvertisingAccountController::class);
    }

    public function test_disabled_number_can_be_reused_for_edit_and_creation_without_reviving_old_bindings(): void
    {
        $db = DB::connection('directory');
        $db->statement('CREATE TABLE assistant_advertising_agencies (id INTEGER PRIMARY KEY, name TEXT,
            assistant_department_id INTEGER, advertising_media_id INTEGER, is_enabled INTEGER)');
        $db->statement('CREATE TABLE assistant_advertising_media (id INTEGER PRIMARY KEY, name TEXT,
            assistant_department_id INTEGER, is_enabled INTEGER)');
        $db->statement("INSERT INTO assistant_advertising_agencies VALUES (1, '代理A', 13, 1, 1)");
        $db->statement("INSERT INTO assistant_advertising_media VALUES (1, 'Google', 13, 1)");
        $controller = $this->controller();
        $number = '805-868-9668';
        $data = ['assistant_department_id' => 13, 'account_number' => $number, 'account_name' => '新账号',
            'advertising_agency_id' => 1, 'advertising_media_id' => 1];
        $old = AssistantAdvertisingAccount::findOrFail(2);
        $old->update(['store_domain' => 'old.example', 'timezone' => '-08:00']);
        $controller->destroy(Request::create('/', 'DELETE', $data), $old);
        $controller->update(Request::create('/', 'PUT', $data), AssistantAdvertisingAccount::findOrFail(1));
        $edited = AssistantAdvertisingAccount::findOrFail(1);
        $this->assertSame($number, $edited->account_number);
        $this->assertFalse($old->fresh()->is_enabled);
        $this->assertSame('old.example', $old->fresh()->store_domain);
        $this->assertNull($edited->timezone);

        $conflict = $controller->update(Request::create('/', 'PUT', $data), AssistantAdvertisingAccount::findOrFail(3));
        $this->assertStringContainsString('代理A', $conflict->getSession()->get('errors')->first('account_number'));
        $this->assertSame('08058689668', AssistantAdvertisingAccount::findOrFail(3)->account_number);

        $controller->destroy(Request::create('/', 'DELETE', $data), $edited);
        $controller->store(Request::create('/', 'POST', $data));
        $current = AssistantAdvertisingAccount::where('account_number', $number)->where('is_enabled', true)->sole();
        $this->assertNull($current->store_domain);
        $this->assertNull($current->timezone);
        $this->assertSame(2, AssistantAdvertisingAccount::where('account_number', $number)->where('is_enabled', false)->count());
        $current->update(['timezone' => '+08:00']);
        $controller->store(Request::create('/', 'POST', $data));
        $this->assertSame('+08:00', $current->fresh()->timezone);
    }

    public function test_deleting_one_variant_preserves_the_other_and_blocks_cross_department_deletion(): void
    {
        $controller = $this->controller();
        $request = Request::create('/', 'DELETE', ['assistant_department_id' => 13, 'account_number' => '805-868-9668']);
        $controller->destroy($request, AssistantAdvertisingAccount::findOrFail(2));
        $this->assertFalse(AssistantAdvertisingAccount::findOrFail(2)->is_enabled);
        $directory = new AdvertisingAccountDirectory(13);
        $this->assertCount(0, $directory->similarGroups());
        $this->assertSame([1,3], $directory->search('', '', '', false)->pluck('id')->all());
        $defaults = app(AdvertisingAccountDefaultsService::class)->forDepartments([13]);
        $this->assertArrayHasKey('8058689668', $defaults);
        $this->assertArrayNotHasKey('805-868-9668', $defaults);

        $this->expectException(HttpException::class);
        $controller->destroy($request, AssistantAdvertisingAccount::findOrFail(4));
    }
}
