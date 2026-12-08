<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const MENU_CODE = 'payment_dashboard';

    private const PORTAL_PATHS = [
        'fuzhuang' => '/fashion/payment-dashboard',
        'danbao-general' => '/danbao-general/payment-dashboard',
    ];

    public function up(): void
    {
        $database = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $database->transaction(function () use ($database): void {
            $now = now();
            $permissions = config('admin.database.permissions_table');
            $title = __('payment_collection.portal.title', [], 'zh-CN');
            $portals = $database->table('portals')->whereIn('code', array_keys(self::PORTAL_PATHS))
                ->get(['id', 'code']);

            foreach ($portals as $portal) {
                $slug = "portal.{$portal->code}.".self::MENU_CODE;
                $path = self::PORTAL_PATHS[$portal->code];
                $database->table($permissions)->insertOrIgnore([
                    'name' => __('payment_collection.portal.permissions.'.$portal->code, [], 'zh-CN'),
                    'slug' => $slug,
                    'http_method' => 'GET',
                    'http_path' => $path,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $database->table('portal_menus')->insertOrIgnore([
                    'portal_id' => $portal->id,
                    'parent_id' => 0,
                    'code' => self::MENU_CODE,
                    'title' => $title,
                    'title_key' => 'payment_collection.portal.title',
                    'path' => $path,
                    'permission_slug' => $slug,
                    'icon' => 'fa-credit-card',
                    'sort' => 35,
                    'is_enabled' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    public function down(): void
    {
        $database = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $database->transaction(function () use ($database): void {
            $portalCodes = array_keys(self::PORTAL_PATHS);
            $database->table('portal_menus')->where('code', self::MENU_CODE)
                ->whereIn('portal_id', $database->table('portals')->whereIn('code', $portalCodes)->select('id'))
                ->delete();

            $permissions = $database->table(config('admin.database.permissions_table'))
                ->whereIn('slug', array_map(fn (string $code): string => "portal.{$code}.".self::MENU_CODE, $portalCodes));
            $ids = $permissions->pluck('id');
            $schema = $database->getSchemaBuilder();
            foreach ([
                config('admin.database.role_permissions_table'),
                config('admin.database.user_permissions_table'),
                'admin_department_permission_scopes',
                'admin_user_permission_overrides',
            ] as $table) {
                if ($schema->hasTable($table)) {
                    $database->table($table)->whereIn('permission_id', $ids)->delete();
                }
            }
            $permissions->delete();
        });
    }
};
