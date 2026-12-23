<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const URI = 'configuration/revenue-percentages';
    private const PERMISSION = 'configuration.revenue-percentages';

    public function up(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $db->transaction(function () use ($db): void {
            $menus = config('admin.database.menu_table');
            $permissions = config('admin.database.permissions_table');
            $parent = $db->table($menus)->where('uri', 'configuration/basic')->value('parent_id');
            $role = $db->table(config('admin.database.roles_table'))->where('slug', 'administrator')->value('id');
            if (! $parent || ! $role) {
                throw new RuntimeException('未找到配置中心菜单或管理员角色。');
            }

            $timestamps = ['created_at' => now(), 'updated_at' => now()];
            $permission = $db->table($permissions)->where('slug', self::PERMISSION)->value('id')
                ?? $db->table($permissions)->insertGetId([
                    'slug' => self::PERMISSION, 'name' => '营业额比例设置',
                    'http_method' => 'GET,POST', 'http_path' => '/'.self::URI,
                ] + $timestamps);
            $menu = $db->table($menus)->where('uri', self::URI)->value('id')
                ?? $db->table($menus)->insertGetId([
                    'parent_id' => $parent, 'order' => 104, 'title' => '营业额比例设置',
                    'icon' => 'fa-percent', 'uri' => self::URI, 'permission' => self::PERMISSION,
                ] + $timestamps);

            foreach (['role_menu_table' => ['menu_id' => $menu], 'role_permissions_table' => ['permission_id' => $permission]] as $key => $pivot) {
                $table = config('admin.database.'.$key);
                $pivot['role_id'] = $role;
                if (! $db->table($table)->where($pivot)->exists()) {
                    $db->table($table)->insert($pivot + $timestamps);
                }
            }
        });
    }

    public function down(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $db->transaction(function () use ($db): void {
            $menus = $db->table(config('admin.database.menu_table'))->where('uri', self::URI);
            $permissions = $db->table(config('admin.database.permissions_table'))->where('slug', self::PERMISSION);
            $db->table(config('admin.database.role_menu_table'))->whereIn('menu_id', $menus->pluck('id'))->delete();
            foreach (['role_permissions_table', 'user_permissions_table'] as $key) {
                $db->table(config('admin.database.'.$key))->whereIn('permission_id', $permissions->pluck('id'))->delete();
            }
            $menus->delete();
            $permissions->delete();
        });
    }
};
