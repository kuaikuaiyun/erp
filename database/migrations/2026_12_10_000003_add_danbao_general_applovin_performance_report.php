<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PROJECT_PERMISSION = 'portal.danbao-general.applovin_performance_reports';

    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if (! $schema->hasTable('portals') || ! $schema->hasTable('portal_menus')) {
            return;
        }

        $db = DB::connection($connection);
        $db->transaction(function () use ($db, $schema): void {
            $now = now();
            $this->addSharedPortalMenu(
                $db, 'zhuli', 'assistant_applovin_reports',
                'assistant_danbao_general_applovin_performance',
                '百货 AppLovin 业绩报表',
                '/assistant/danbao-general-applovin-performance-reports',
                'portal.zhuli.daily.applovin_spends', 5, $now,
            );
            $this->appendPermissionPath($db, $schema, 'portal.zhuli.daily.applovin_spends',
                '/assistant/danbao-general-applovin-performance-reports', $now);

            $this->addSharedPortalMenu(
                $db, 'yunying-kanban', 'dashboard_applovin_data',
                'dashboard_danbao_general_applovin_performance',
                '百货 AppLovin 业绩报表',
                '/operation-dashboard/danbao-general-applovin-performance-reports',
                'portal.yunying-kanban.applovin_spends', 5, $now,
            );
            $this->appendPermissionPath($db, $schema, 'portal.yunying-kanban.applovin_spends',
                '/operation-dashboard/danbao-general-applovin-performance-reports', $now);

            $this->installProjectPortal($db, $schema, $now);
        });
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        $db = DB::connection($connection);
        if (! $schema->hasTable('portals') || ! $schema->hasTable('portal_menus')) {
            return;
        }
        $db->table('portal_menus')->whereIn('code', [
            'assistant_danbao_general_applovin_performance',
            'dashboard_danbao_general_applovin_performance',
            'danbao_general_applovin_performance',
            'danbao_general_applovin_data',
        ])->delete();
    }

    private function addSharedPortalMenu($db, string $portalCode, string $parentCode, string $code,
        string $title, string $path, string $permission, int $sort, $now): void
    {
        $portalId = $db->table('portals')->where('code', $portalCode)->value('id');
        if (! $portalId) return;
        $parentId = $db->table('portal_menus')->where(['portal_id' => $portalId, 'code' => $parentCode])->value('id');
        if (! $parentId) return;
        $db->table('portal_menus')->updateOrInsert(
            ['portal_id' => $portalId, 'code' => $code],
            [
                'parent_id' => $parentId, 'title' => $title, 'title_key' => '', 'path' => $path,
                'permission_slug' => $permission, 'icon' => 'fa-bar-chart', 'sort' => $sort,
                'is_enabled' => 1, 'created_at' => $now, 'updated_at' => $now,
            ],
        );
    }

    private function installProjectPortal($db, $schema, $now): void
    {
        $portalId = $db->table('portals')->where('code', 'danbao-general')->value('id');
        if (! $portalId) return;
        $permissions = config('admin.database.permissions_table');
        $permissionId = null;
        if ($schema->hasTable($permissions)) {
            $db->table($permissions)->updateOrInsert(['slug' => self::PROJECT_PERMISSION], [
                'name' => '[单包百货运营系统] AppLovin业绩报表',
                'http_method' => 'GET',
                'http_path' => "/danbao-general/applovin-performance-reports\r\n/danbao-general/applovin-performance-reports/*",
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $permissionId = $db->table($permissions)->where('slug', self::PROJECT_PERMISSION)->value('id');
            $sourcePermissionId = $db->table($permissions)->where('slug', 'portal.danbao-general.performance_report')->value('id');
            $pivot = config('admin.database.role_permissions_table');
            if ($permissionId && $sourcePermissionId && $schema->hasTable($pivot)) {
                foreach ($db->table($pivot)->where('permission_id', $sourcePermissionId)->pluck('role_id') as $roleId) {
                    $db->table($pivot)->updateOrInsert(
                        ['role_id' => $roleId, 'permission_id' => $permissionId],
                        ['created_at' => $now, 'updated_at' => $now],
                    );
                }
            }
        }

        $parentId = $db->table('portal_menus')->where([
            'portal_id' => $portalId, 'code' => 'danbao_general_applovin_data',
        ])->value('id');
        $parentValues = [
            'parent_id' => 0, 'title' => 'AppLovin数据', 'title_key' => '', 'path' => '#',
            'permission_slug' => self::PROJECT_PERMISSION, 'icon' => 'fa-area-chart', 'sort' => 25,
            'is_enabled' => 1, 'updated_at' => $now,
        ];
        if ($parentId) {
            $db->table('portal_menus')->where('id', $parentId)->update($parentValues);
        } else {
            $parentId = $db->table('portal_menus')->insertGetId([
                'portal_id' => $portalId, 'code' => 'danbao_general_applovin_data',
                ...$parentValues, 'created_at' => $now,
            ]);
        }
        $db->table('portal_menus')->updateOrInsert(
            ['portal_id' => $portalId, 'code' => 'danbao_general_applovin_performance'],
            [
                'parent_id' => $parentId, 'title' => '百货 AppLovin 业绩报表', 'title_key' => '',
                'path' => '/danbao-general/applovin-performance-reports', 'permission_slug' => self::PROJECT_PERMISSION,
                'icon' => 'fa-bar-chart', 'sort' => 1, 'is_enabled' => 1,
                'created_at' => $now, 'updated_at' => $now,
            ],
        );
    }

    private function appendPermissionPath($db, $schema, string $slug, string $path, $now): void
    {
        $permissions = config('admin.database.permissions_table');
        if (! $schema->hasTable($permissions)) return;
        $permission = $db->table($permissions)->where('slug', $slug)->first(['id', 'http_path']);
        if (! $permission) return;
        $paths = collect(preg_split('/\R+/', (string) $permission->http_path))
            ->push($path)->push($path.'/*')->map(fn ($item) => trim((string) $item))
            ->filter()->unique()->values()->implode("\r\n");
        $db->table($permissions)->where('id', $permission->id)->update([
            'http_method' => 'GET,POST', 'http_path' => $paths, 'updated_at' => $now,
        ]);
    }
};
