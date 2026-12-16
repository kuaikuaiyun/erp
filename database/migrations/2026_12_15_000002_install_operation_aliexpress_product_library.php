<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;

return new class extends Migration
{
    private const MENU = 'operation_aliexpress_product_library';
    private const PERMISSION = 'portal.yunying.aliexpress_product_library';
    private const TITLE = 'operation_aliexpress_product_library.title';

    public function getConnection(): ?string
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $portal = $db->table('portals')->where('code', 'yunying')->first();
        if (!$portal) {
            throw new RuntimeException(Lang::get('operation_aliexpress_product_library.portal_missing', [], 'zh-CN'));
        }

        $db->transaction(function () use ($db, $portal): void {
            $title = Lang::get(self::TITLE, [], 'zh-CN');
            $permissions = $db->table(config('admin.database.permissions_table'));
            if (!$permissions->where('slug', self::PERMISSION)->exists()) {
                $permissions->insert([
                    'name' => '['.$portal->name.'] '.$title,
                    'slug' => self::PERMISSION, 'http_method' => '', 'http_path' => '',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            $menus = $db->table('portal_menus')->where('portal_id', $portal->id);
            if ((clone $menus)->where('code', self::MENU)->exists()) {
                return;
            }

            // Siblings sort by sort, then id. Keep all existing menu positions intact.
            $sort = $menus->where('code', 'operation_ai_opening')->value('sort') ?? 6;
            $db->table('portal_menus')->insert([
                'portal_id' => $portal->id, 'parent_id' => 0, 'code' => self::MENU,
                'title' => $title, 'title_key' => self::TITLE,
                'path' => '/operation/aliexpress-product-library',
                'permission_slug' => self::PERMISSION, 'icon' => 'fa-cubes',
                'sort' => $sort, 'is_enabled' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        $db->transaction(function () use ($db): void {
            $portalId = $db->table('portals')->where('code', 'yunying')->value('id');
            $db->table('portal_menus')->where('portal_id', $portalId)->where('code', self::MENU)->delete();

            $permission = $db->table(config('admin.database.permissions_table'))->where('slug', self::PERMISSION);
            $id = $permission->value('id');
            if ($id && !$db->table('portal_menus')->where('permission_slug', self::PERMISSION)->exists()) {
                $db->table(config('admin.database.role_permissions_table'))->where('permission_id', $id)->delete();
                $db->table(config('admin.database.user_permissions_table'))->where('permission_id', $id)->delete();
                $db->table('admin_user_permission_overrides')->where('permission_id', $id)->delete();
                $permission->delete();
            }
        });
    }
};
