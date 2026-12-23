<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Portals\Assistant\Http\Controllers\AppLovinAccountStatisticsController;
use App\Portals\Assistant\OperationDashboardDepartmentScopeService;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

class OperationDashboardDepartmentScopeTest extends TestCase
{
    public function test_dashboard_requires_explicit_department_access_except_for_boss(): void
    {
        config([
            'database.default' => 'scope_test',
            'admin.database.connection' => 'scope_test',
            'database.connections.scope_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
        ]);
        DB::statement('CREATE TABLE admin_roles (id INTEGER PRIMARY KEY, slug TEXT)');
        DB::statement("INSERT INTO admin_roles VALUES (1, 'administrator'), (2, 'east'), (3, 'west')");
        DB::statement('CREATE TABLE operation_dashboard_department_scopes (
            id INTEGER PRIMARY KEY, user_id INTEGER, department_id INTEGER,
            created_by INTEGER, created_at TEXT, updated_at TEXT
        )');
        $service = app(OperationDashboardDepartmentScopeService::class);
        $boss = (new AdminUser())->forceFill(['id' => 1, 'username' => 'kky_boss']);
        $viewer = new class extends AdminUser {
            public function isAdministrator(): bool
            {
                return true;
            }
        };
        $viewer->forceFill(['id' => 2, 'username' => 'other_admin']);

        $this->assertEqualsCanonicalizing([2, 3], $service->visibleDepartmentIds($boss));
        $this->assertFalse($service->canManage($viewer));
        $this->assertSame([], $service->visibleDepartmentIds($viewer));
        $accounts = new ReflectionMethod(AppLovinAccountStatisticsController::class, 'accounts');
        $this->assertEmpty($accounts->invoke(app(AppLovinAccountStatisticsController::class), $viewer, 'dashboard'));

        $service->save($viewer, [2], $boss);
        $this->assertSame([2], $service->visibleDepartmentIds($viewer));
        $service->save($viewer, [], $boss);
        $this->assertSame([], $service->visibleDepartmentIds($viewer));
        $service->save($viewer, [3], $boss);
        DB::table('admin_roles')->where('id', 3)->delete();
        $this->assertSame([], $service->visibleDepartmentIds($viewer));
    }
}
