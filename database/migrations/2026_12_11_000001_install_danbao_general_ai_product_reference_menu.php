<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSION = 'portal.danbao-general.ai_product_reference';

    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if (! $schema->hasTable('portals') || ! $schema->hasTable('portal_menus')) {
            return;
        }

        $db = DB::connection($connection);
        $portalId = $db->table('portals')->where('code', 'danbao-general')->value('id');
        if (! $portalId) {
            return;
        }

        $now = now();
        $permissions = config('admin.database.permissions_table');
        if ($schema->hasTable($permissions)) {
            $db->table($permissions)->updateOrInsert(['slug' => self::PERMISSION], [
                'name' => '[单包百货运营系统] AI开品',
                'http_method' => 'GET,POST',
                'http_path' => "/danbao-general/ai-product-reference\r\n/danbao-general/ai-product-reference/*",
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $permissionId = $db->table($permissions)->where('slug', self::PERMISSION)->value('id');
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

        $db->table('portal_menus')->updateOrInsert(
            ['portal_id' => $portalId, 'code' => 'danbao_general_ai_product_reference'],
            [
                'parent_id' => 0,
                'title' => 'AI开品',
                'title_key' => '',
                'path' => '/danbao-general/ai-product-reference',
                'permission_slug' => self::PERMISSION,
                'icon' => 'fa-cubes',
                'sort' => 24,
                'is_enabled' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        $db = DB::connection($connection);
        if ($schema->hasTable('portal_menus')) {
            $portalId = $schema->hasTable('portals')
                ? $db->table('portals')->where('code', 'danbao-general')->value('id')
                : null;
            if ($portalId) {
                $db->table('portal_menus')->where([
                    'portal_id' => $portalId,
                    'code' => 'danbao_general_ai_product_reference',
                ])->delete();
            }
        }

        $permissions = config('admin.database.permissions_table');
        if ($schema->hasTable($permissions)) {
            $permissionId = $db->table($permissions)->where('slug', self::PERMISSION)->value('id');
            $pivot = config('admin.database.role_permissions_table');
            if ($permissionId && $schema->hasTable($pivot)) {
                $db->table($pivot)->where('permission_id', $permissionId)->delete();
            }
            $db->table($permissions)->where('slug', self::PERMISSION)->delete();
        }
    }
};
