<?php

namespace Tests\Feature;

use App\Admin\Controllers\OperationLogController;
use App\Http\Middleware\EnforceDingTalkSession;
use App\Http\Middleware\RecordPortalOperation;
use App\Models\AdminUser;
use App\Support\AdminOperation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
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

    public function test_status_filter_combines_with_source_and_handles_old_logs(): void
    {
        $logs = DB::connection('sqlite')->table('admin_operation_log');
        foreach (['正常响应 · 200', '处理失败 · 200', '请求失败 · 404', '校验未通过', '{}', 'invalid'] as $id => $result) {
            $logs->insert(['user_id' => 7, 'method' => 'GET', 'path' => 'admin/sample-'.$id,
                'input' => $id < 4 ? json_encode(['_audit' => 1, 'fields' => [], 'result' => $result]) : $result]);
        }
        $logs->insert(['user_id' => 7, 'method' => 'GET', 'path' => '@portal/1/other-system',
            'input' => json_encode(['_audit' => 1, 'fields' => [], 'result' => '请求失败 · 404'])]);
        request()->query->set('source_system', 'admin');
        foreach (['failed' => [1, 2, 3], '请求失败' => [2], '正常响应' => [0], '历史未记录' => [4], '旧记录无法解析' => [5]] as $status => $expected) {
            request()->query->set('operation_status', $status);
            $controller = new class extends OperationLogController {
                public function renderList(): string
                {
                    return $this->grid()->render();
                }
            };
            $html = $controller->renderList();
            $this->assertStringContainsString('操作状态', $html);
            $this->assertStringNotContainsString('other-system', $html);
            foreach (range(0, 5) as $id) {
                $this->assertSame(in_array($id, $expected, true), str_contains($html, 'admin/sample-'.$id), $status.' #'.$id);
            }
        }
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

    public function test_web_portals_log_source_menu_decision_and_safe_record_ids(): void
    {
        config(['portals.main_domain' => 'www.erp.test', 'portals.root_domain' => 'erp.test']);
        $db = DB::connection('sqlite');
        $db->statement('create table portals (id integer primary key, code text, name text)');
        $db->statement('create table portal_menus (id integer primary key, portal_id integer, title text, path text, sort integer, is_enabled integer)');
        $db->statement("insert into portals values (1,'assistant','助理系统'), (2,'ops','运营系统')");
        $db->statement("insert into portal_menus values (3,1,'广告费审核','/audit-reviews',1,1)");
        $this->withoutMiddleware(EnforceDingTalkSession::class);
        Route::middleware('web')->post('/audit-reviews/{report}/review', fn () => response()->json(['success' => true]))->name('audit.review');
        Route::middleware('web')->get('/audit-reviews/pending-count', fn () => response('1'));
        Route::middleware('web')->get('/audit-skus/{linkSku}/product-image', fn () => response('', 404))
            ->name('product-requests.link-skus.product-image');
        Route::middleware('web')->get('/audit-export/{token}', fn () => response('ok'))->name('audit.export');

        $this->postJson('http://assistant.erp.test/audit-reviews/1642/review', [
            'decision' => 'approved', 'review_reason' => 'SECRET', 'password' => 'SECRET',
        ])->assertOk();
        $this->get('http://assistant.erp.test/audit-reviews/pending-count')->assertOk();
        $this->get('http://ops.erp.test/audit-skus/1547/product-image')->assertNotFound();
        $log = OperationLog::sole();
        $this->assertSame('@portal/1/audit-reviews/1642/review', $log->path);
        $this->assertStringNotContainsString('SECRET', $log->input);
        $data = AdminOperation::read($log->input);
        $this->assertSame('助理系统', $data['system']);
        $this->assertSame('广告费审核 · 提交审核结果', $data['operation']);
        $this->assertSame('通过', $data['fields']['审核选择']);
        $this->get('http://ops.erp.test/audit-export/SECRET?signature=SECRET')->assertOk();
        $export = OperationLog::latest('id')->first();
        $this->assertStringNotContainsString('SECRET', $export->path.$export->input);
        $this->assertSame('运营系统', AdminOperation::read($export->input)['system']);

        $controller = new class extends OperationLogController {
            public function renderList(): string
            {
                return $this->grid()->render();
            }
        };
        request()->query->set('source_system', '1');
        $html = $controller->renderList();
        $this->assertStringContainsString('广告费审核 · 提交审核结果', $html);
        $this->assertStringNotContainsString('audit.export · 导出', $html);

        Route::middleware('web')->get('/audit-skus/{linkSku}', fn () => response('', 404))->name('audit.show');
        $this->get('http://ops.erp.test/audit-skus/1547')->assertNotFound();
        $failure = OperationLog::where('path', '@portal/2/audit-skus/1547')->sole();
        $this->assertSame('请求失败 · 404', AdminOperation::read($failure->input)['result']);
    }

    public function test_web_logger_skips_the_existing_admin_middleware_group(): void
    {
        $request = Request::create('/admin/organization/departments');
        $request->setRouteResolver(fn () => app('router')->getRoutes()->match($request));
        app(RecordPortalOperation::class)->handle($request, fn ($request) =>
            app(LogOperation::class)->handle($request, fn () => response('ok'))
        );
        $this->assertSame(1, OperationLog::count());
    }
}
