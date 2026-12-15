<?php

namespace Tests\Feature;

use App\Admin\Controllers\OperationLogController;
use App\Models\AdminUser;
use App\Support\AdminOperation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Ladmin\Auth\Database\OperationLog;
use Ladmin\Facades\Admin;
use Ladmin\Middleware\LogOperation;
use Tests\TestCase;

class AdminOperationLogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.database.connection' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $db = DB::connection('sqlite');
        $db->statement('create table admin_users (id integer primary key, name text, username text)');
        $db->statement('create table admin_operation_log (id integer primary key, user_id integer, path text, method text, ip text, input text, created_at text, updated_at text)');
        $db->table('admin_users')->insert(['id' => 7, 'name' => '测试', 'username' => 'sample']);
        Admin::guard()->setUser(AdminUser::findOrFail(7));
    }

    public function test_grid_displays_beijing_time_without_changing_stored_timestamps(): void
    {
        $logs = DB::connection('sqlite')->table('admin_operation_log');
        $timestamps = ['2026-12-15 07:28:56', '2026-12-31 16:00:00', null, '0000-00-00 00:00:00'];
        foreach ($timestamps as $time) {
            $logs->insert(['user_id' => 7, 'method' => 'GET', 'path' => 'kky', 'input' => '{}', 'created_at' => $time]);
        }
        $controller = new class extends OperationLogController {
            public function renderList(): string
            {
                return $this->grid()->render();
            }
        };
        $html = $controller->renderList();
        $this->assertStringContainsString('2026-12-15 15:28:56', $html);
        $this->assertStringContainsString('2027-01-01 00:00:00', $html);
        $this->assertStringNotContainsString('-0001-', $html);
        $this->assertSame(2, substr_count($html, '—'));
        $this->assertSame($timestamps, $logs->orderBy('id')->pluck('created_at')->all());
    }

    public function test_legacy_filters_are_readable_and_escaped(): void
    {
        $data = AdminOperation::read(json_encode(['organization-accounts_name' => '李<清>', 'password' => 'secret']));
        $this->assertSame('账号管理 · 查询', AdminOperation::describe('GET', 'kky/organization/accounts', $data['fields']));
        $html = view('admin.operation-log.details', $data)->render();
        $this->assertStringContainsString('李&lt;清&gt;', $html);
        $this->assertStringNotContainsString('secret', $html);
        $this->assertSame('访问后台首页', AdminOperation::describe('GET', 'admin', []));
        $this->assertSame('历史未记录', AdminOperation::read('{}')['result']);
    }

    public function test_account_change_captures_actor_and_values_without_credentials(): void
    {
        $request = Request::create('/admin/organization/accounts/7', 'PUT', [
            'name' => '新名称', 'password' => 'secret', 'nested' => ['token' => 'secret'],
        ]);
        app(LogOperation::class)->handle($request, function () {
            DB::connection('sqlite')->table('admin_users')->where('id', 7)->update(['name' => '新名称']);
            admin_success('账号', '已保存');
            return redirect('/admin');
        });
        $raw = OperationLog::sole()->input;
        $this->assertStringNotContainsString('secret', $raw);
        $data = AdminOperation::read($raw);
        $this->assertSame('测试 (@sample)', $data['actor']);
        $this->assertSame('测试 → 新名称', $data['changes']['名称']);
        $this->assertSame('处理成功 · 302', $data['result']);
    }

    public function test_department_scope_changes_include_the_page_name(): void
    {
        $db = DB::connection('sqlite');
        $db->statement('create table admin_roles (id integer primary key, name text)');
        $db->statement('create table admin_permissions (id integer primary key, name text)');
        $db->statement('create table admin_role_permissions (role_id integer, permission_id integer)');
        $db->statement('create table admin_department_permission_scopes (role_id integer, permission_id integer, scope text)');
        $db->statement("insert into admin_roles values (2, '测试部')");
        $db->statement("insert into admin_permissions values (5, '广告审核')");
        $db->statement('insert into admin_role_permissions values (2, 5)');
        $request = Request::create('/admin/organization/departments/2/permissions', 'PUT');
        app(LogOperation::class)->handle($request, function () use ($db) {
            $db->statement("insert into admin_department_permission_scopes values (2, 5, 'descendants')");
            return redirect('/admin');
        });
        $data = AdminOperation::read(OperationLog::sole()->input);
        $this->assertSame('测试部', $data['target']);
        $this->assertSame('仅本部门 → 本部门及下级', $data['changes']['页面 #5 广告审核']);
        $this->assertSame('重定向 · 302', $data['result']);
    }

    public function test_failed_request_and_excluded_paths(): void
    {
        $middleware = app(LogOperation::class);
        $middleware->handle(Request::create('/admin/organization/accounts', 'POST'), fn () => response()->json(['status' => false]));
        $this->assertSame('处理失败 · 200', AdminOperation::read(OperationLog::sole()->input)['result']);
        config(['admin.operation_log.except' => ['admin/auth/logs*']]);
        $middleware->handle(Request::create('/admin/auth/logs'), fn () => response('ok'));
        $this->assertSame(1, OperationLog::count());
    }
}
