<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PATH = '/operation/payment-dashboard';

    private const PERMISSION = 'portal.yunying.payment_dashboard';

    public function up(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $db->transaction(function () use ($db): void {
            $portalId = $db->table('portals')->where('code', 'yunying')->value('id');
            if ($portalId === null) {
                return;
            }
            $now = now();
            $db->table(config('admin.database.permissions_table'))->insertOrIgnore([
                'name' => __('payment_collection.portal.permissions.yunying', [], 'zh-CN'),
                'slug' => self::PERMISSION,
                'http_method' => 'GET',
                'http_path' => self::PATH,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $db->table('portal_menus')->insertOrIgnore([
                'portal_id' => $portalId,
                'parent_id' => 0,
                'code' => 'payment_dashboard',
                'title' => __('payment_collection.portal.title', [], 'zh-CN'),
                'title_key' => 'payment_collection.portal.title',
                'path' => self::PATH,
                'permission_slug' => self::PERMISSION,
                'icon' => 'fa-credit-card',
                'sort' => 35,
                'is_enabled' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $db->transaction(function () use ($db): void {
            $db->table('portal_menus')->where('permission_slug', self::PERMISSION)->where('path', self::PATH)
                ->whereIn('portal_id', $db->table('portals')->where('code', 'yunying')->select('id'))->delete();
            $permission = $db->table(config('admin.database.permissions_table'))->where('slug', self::PERMISSION);
            $id = (clone $permission)->value('id');
            if ($id === null) {
                return;
            }
            foreach ([
                config('admin.database.role_permissions_table'),
                config('admin.database.user_permissions_table'),
                'admin_department_permission_scopes',
                'admin_user_permission_overrides',
            ] as $table) {
                if ($db->getSchemaBuilder()->hasTable($table)) {
                    $db->table($table)->where('permission_id', $id)->delete();
                }
            }
            $permission->delete();
        });
    }
};
