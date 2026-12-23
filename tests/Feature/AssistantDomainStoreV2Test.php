<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Portal;
use App\Models\PortalMenu;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portal\Services\PortalMenuAuthorizationService;
use App\Portals\Assistant\Http\Controllers\DomainStoreV2Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Tests\TestCase;

class AssistantDomainStoreV2Test extends TestCase
{
    private function context(int $id, string $portalCode = 'zhuli'): array
    {
        return [
            'portal' => new Portal(['code' => $portalCode]),
            'user' => (new AdminUser())->forceFill(['id' => $id]),
        ];
    }

    public function test_migration_adds_one_translated_sibling_and_rolls_back_only_that_entry(): void
    {
        config(['admin.database.connection' => null, 'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $db = DB::connection();
        $db->statement('CREATE TABLE portals (id INTEGER PRIMARY KEY, code TEXT)');
        $db->statement('CREATE TABLE portal_menus (
            id INTEGER PRIMARY KEY, portal_id INTEGER, parent_id INTEGER, code TEXT, title TEXT, title_key TEXT,
            path TEXT, icon TEXT, sort INTEGER, is_enabled INTEGER, created_at TEXT, updated_at TEXT, UNIQUE(portal_id, code)
        )');
        $db->table('portals')->insert(['id' => 8, 'code' => 'zhuli']);
        $db->table('portal_menus')->insert([
            'portal_id' => 8, 'parent_id' => 0, 'code' => 'assistant_domain_stores',
            'path' => '/domain-stores', 'sort' => 10, 'is_enabled' => 1, 'title_key' => 'assistant.domain_stores.menu',
        ]);
        $migration = require database_path('migrations/2026_12_15_000001_install_assistant_domain_stores_v2_menu.php');
        $migration->up();
        $migration->up();
        $portal = Portal::findOrFail(8);
        $this->assertSame(['assistant_domain_stores', 'assistant_domain_stores_v2'], $portal->menus->pluck('code')->all());
        $menu = $portal->menus->last();
        $this->assertSame('/domain-stores-v2', $menu->path);
        foreach (['zh-CN', 'en'] as $locale) {
            app()->setLocale($locale);
            $html = view('portal.partials.menu', [
                'portal' => $portal, 'user' => $this->context(1)['user'],
                'menu' => $menu, 'menus' => $portal->menus,
                'portalOrigin' => 'http://localhost', 'canManagePortalMenus' => true,
            ])->render();
            $this->assertStringContainsString(e(__('assistant.domain_stores_v2.title')), $html);
            $this->assertSame(1, substr_count($html, '/domain-stores-v2'));
        }
        $migration->down();
        $this->assertSame(['assistant_domain_stores'], $portal->menus()->pluck('code')->all());
    }

    public function test_menu_is_restricted_to_account_one_even_for_other_administrators(): void
    {
        $auth = app(PortalMenuAuthorizationService::class);
        $menu = (new PortalMenu())->forceFill([
            'id' => 12, 'parent_id' => 0, 'code' => 'assistant_domain_stores_v2',
            'path' => '/domain-stores-v2', 'is_enabled' => true, 'permission_slug' => 'portal.zhuli.assistant_domain_stores_v2',
        ]);
        foreach ([[1, 'zhuli', true], [2, 'zhuli', false], [1, 'yunying', false]] as [$id, $code, $expected]) {
            $portal = (new Portal(['code' => $code]))->setRelation('menus', collect([$menu]));
            foreach ([true, false] as $admin) {
                $user = $this->createMock(AdminUser::class);
                $user->method('getKey')->willReturn($id);
                $user->method('isAdministrator')->willReturn($admin);
                $this->assertSame($expected, $auth->canAccess($user, $menu, $portal));
                $this->assertSame($expected, $auth->visibleMenus($portal, $user)->isNotEmpty());
            }
        }
    }

    public function test_domain_renewal_window_includes_today_and_day_ten_in_shanghai(): void
    {
        config(['admin.database.connection' => null, 'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $this->travelTo(now('UTC')->setDate(2026, 12, 21)->setTime(16, 1));
        DB::statement('CREATE TABLE assistant_domain_stores (id INTEGER PRIMARY KEY, domain_expires_at DATE, domain_renewal_reminder_exempt INTEGER)');
        DB::statement("INSERT INTO assistant_domain_stores VALUES
            (1,'2026-12-21',0),(2,'2026-12-22',0),(3,'2027-01-01',0),(4,'2027-01-02',0),(5,'2026-12-25',1),(6,NULL,0)");
        $this->assertSame([2, 3], \App\Models\AssistantDomainStore::query()->dueForDomainRenewal()->orderBy('id')->pluck('id')->all());
    }

    public function test_both_locales_have_matching_keys_and_preview_status_codes(): void
    {
        $zh = require lang_path('zh-CN/assistant.php');
        $en = require lang_path('en/assistant.php');
        $this->assertSame(array_keys(Arr::dot($zh['domain_stores_v2'])), array_keys(Arr::dot($en['domain_stores_v2'])));
        $this->assertCount(21, $zh['domain_stores_v2']['fields']);
        $this->assertNotSame($zh['domain_stores_v2']['title'], $en['domain_stores_v2']['title']);
        $this->assertSame(['pending', 'inactive'], array_keys($en['domain_stores_v2']['options']['order_alert']));
    }

    public function test_direct_url_is_restricted_even_when_the_portal_has_granted_entry(): void
    {
        $entries = $this->mock(PortalEntryController::class);
        $entries->shouldReceive('portalContext')->twice()->andReturn(
            $this->context(2), $this->context(1, 'yunying'),
        );
        $this->withoutMiddleware();
        $this->get('/domain-stores-v2')->assertForbidden();
        $this->get('/domain-stores-v2')->assertNotFound();
    }

    public function test_account_one_receives_preview_data_without_store_tables(): void
    {
        $entries = $this->mock(PortalEntryController::class);
        $entries->shouldReceive('portalContext')->once()->andReturn($this->context(1));
        $view = app()->call([app(DomainStoreV2Controller::class), '__invoke'], [
            'request' => Request::create('/domain-stores-v2'),
        ]);
        $this->assertInstanceOf(View::class, $view);
        $this->assertSame('portals.assistant.domain-stores-v2.index', $view->name());
        $this->assertGreaterThan(20, count($view['stores']));
        foreach ($view['stores'] as $store) {
            $this->assertStringEndsWith('.example.com', $store['domain']);
            $this->assertStringEndsWith('@example.com', $store['email']);
        }
    }
}
