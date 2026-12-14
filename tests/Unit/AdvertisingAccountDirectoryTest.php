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
            agency TEXT, media TEXT, timezone TEXT, is_enabled INTEGER, updated_at TEXT)');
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

    public function test_deleting_one_variant_preserves_the_other_and_blocks_cross_department_deletion(): void
    {
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')->andReturn([
            'user' => new AdminUser(), 'portal' => (new Portal())->forceFill(['code' => 'zhuli']),
        ]);
        $this->mock(AssistantAdvertisingScopeService::class)->shouldReceive('selectedDepartment')
            ->andReturn((new Department())->forceFill(['id' => 13]));
        $controller = app(AdvertisingAccountController::class);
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
