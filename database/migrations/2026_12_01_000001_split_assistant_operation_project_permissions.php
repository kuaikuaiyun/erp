<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PORTAL_CODE = 'zhuli';

    /**
     * Keep the existing single-package fashion permissions unchanged so current
     * grants continue to work. Every other project gets its own permission.
     *
     * @var array<string, array{name: string, path: string, menus: array<int, string>}>
     */
    private const SPLIT_PERMISSIONS = [
        'portal.zhuli.danbao_general_reports' => [
            'name' => '[助理系统] 单包百货项目',
            'path' => '/assistant/fashion-store-analytics\r\n/assistant/fashion-operation-reports',
            'menus' => [
                'assistant_danbao_general_store_analytics',
                'assistant_danbao_general_operation_reports',
            ],
        ],
        'portal.zhuli.baokuan_fashion_reports' => [
            'name' => '[助理系统] 爆款服装项目',
            'path' => '/assistant/fashion-store-analytics\r\n/assistant/fashion-operation-reports',
            'menus' => [
                'assistant_baokuan_fashion_store_analytics',
                'assistant_baokuan_fashion_operation_reports',
            ],
        ],
        'portal.zhuli.baokuan_general_reports' => [
            'name' => '[助理系统] 爆款百货项目',
            'path' => '/assistant/fashion-store-analytics\r\n/assistant/fashion-operation-reports',
            'menus' => [
                'assistant_baokuan_general_store_analytics',
                'assistant_baokuan_general_operation_reports',
            ],
        ],
        'portal.zhuli.danbao_general_ad_reviews' => [
            'name' => '[助理系统] 单包百货广告费审核',
            'path' => '/assistant/fashion-advertising-reviews\r\n/assistant/fashion-advertising-reviews/*',
            'menus' => ['assistant_danbao_general_advertising_reviews'],
        ],
        'portal.zhuli.baokuan_fashion_ad_reviews' => [
            'name' => '[助理系统] 爆款服装广告费审核',
            'path' => '/assistant/fashion-advertising-reviews\r\n/assistant/fashion-advertising-reviews/*',
            'menus' => ['assistant_baokuan_fashion_advertising_reviews'],
        ],
        'portal.zhuli.baokuan_general_ad_reviews' => [
            'name' => '[助理系统] 爆款百货广告费审核',
            'path' => '/assistant/fashion-advertising-reviews\r\n/assistant/fashion-advertising-reviews/*',
            'menus' => ['assistant_baokuan_general_advertising_reviews'],
        ],
    ];

    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        $permissionsTable = config('admin.database.permissions_table');

        if (! $schema->hasTable('portals')
            || ! $schema->hasTable('portal_menus')
            || ! $schema->hasTable($permissionsTable)
            || ! $schema->hasColumn('portal_menus', 'permission_slug')) {
            return;
        }

        $db = DB::connection($connection);
        $db->transaction(function () use ($db, $permissionsTable): void {
            $portalId = $db->table('portals')->where('code', self::PORTAL_CODE)->value('id');
            if (! $portalId) {
                return;
            }

            $now = now();
            foreach (self::SPLIT_PERMISSIONS as $slug => $definition) {
                $permission = $db->table($permissionsTable)->where('slug', $slug)->first(['id']);
                $values = [
                    'name' => $definition['name'],
                    'http_method' => 'GET,POST',
                    'http_path' => $definition['path'],
                    'updated_at' => $now,
                ];

                if ($permission) {
                    $db->table($permissionsTable)->where('id', $permission->id)->update($values);
                } else {
                    $db->table($permissionsTable)->insert([
                        'slug' => $slug,
                        ...$values,
                        'created_at' => $now,
                    ]);
                }

                $db->table('portal_menus')
                    ->where('portal_id', $portalId)
                    ->whereIn('code', $definition['menus'])
                    ->update([
                        'permission_slug' => $slug,
                        'updated_at' => $now,
                    ]);
            }
        });
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        $permissionsTable = config('admin.database.permissions_table');

        if (! $schema->hasTable('portals')
            || ! $schema->hasTable('portal_menus')
            || ! $schema->hasTable($permissionsTable)) {
            return;
        }

        $db = DB::connection($connection);
        $db->transaction(function () use ($db, $schema, $permissionsTable): void {
            $portalId = $db->table('portals')->where('code', self::PORTAL_CODE)->value('id');
            $now = now();

            if ($portalId) {
                foreach (self::SPLIT_PERMISSIONS as $slug => $definition) {
                    $sharedSlug = str_ends_with($slug, '_ad_reviews')
                        ? 'portal.zhuli.fashion_advertising_reviews'
                        : 'portal.zhuli.fashion_operation_reports';

                    $db->table('portal_menus')
                        ->where('portal_id', $portalId)
                        ->whereIn('code', $definition['menus'])
                        ->update([
                            'permission_slug' => $sharedSlug,
                            'updated_at' => $now,
                        ]);
                }
            }

            $permissionIds = $db->table($permissionsTable)
                ->whereIn('slug', array_keys(self::SPLIT_PERMISSIONS))
                ->pluck('id');

            foreach ([
                config('admin.database.role_permissions_table'),
                config('admin.database.user_permissions_table'),
                'admin_department_permission_scopes',
                'admin_user_permission_overrides',
            ] as $table) {
                if ($schema->hasTable($table) && $permissionIds->isNotEmpty()) {
                    $db->table($table)->whereIn('permission_id', $permissionIds)->delete();
                }
            }

            if ($permissionIds->isNotEmpty()) {
                $db->table($permissionsTable)->whereIn('id', $permissionIds)->delete();
            }
        });
    }
};
