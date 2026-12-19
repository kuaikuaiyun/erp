<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        $db = DB::connection($connection);

        if (! $schema->hasTable('daily_shopline_renewals')) {
            $schema->create('daily_shopline_renewals', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('operator_user_id')->index();
                $table->string('operator_name', 100);
                $table->unsignedBigInteger('operation_department_id')->nullable()->index();
                $table->string('operation_department_name', 100)->nullable();
                $table->unsignedBigInteger('assistant_project_id')->index();
                $table->string('project_name');
                $table->string('store_name');
                $table->string('domain', 253);
                $table->string('item_name', 100)->index();
                $table->text('remark')->nullable();
                $table->string('status', 20)->default('pending')->index();
                $table->text('response_text')->nullable();
                $table->unsignedBigInteger('processed_by')->nullable();
                $table->string('processed_by_name', 100)->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! $schema->hasTable('portals') || ! $schema->hasTable('portal_menus')) {
            return;
        }

        $now = now();
        $menus = [
            [
                'portal' => 'daily-report', 'code' => 'daily_report_shopline_renewal',
                'title' => 'shopline套餐续费和佣金支付', 'path' => '/operation/daily-submissions/shopline-renewal',
                'icon' => 'fa-credit-card', 'sort' => 7, 'slug' => 'portal.daily-report.shopline_renewal',
                'parent' => null,
            ],
            [
                'portal' => 'zhuli', 'code' => 'assistant_daily_shopline_renewals',
                'title' => 'shopline套餐续费和佣金支付处理', 'path' => '/assistant/daily-submissions/shopline-renewals',
                'icon' => 'fa-credit-card', 'sort' => 7, 'slug' => 'portal.zhuli.daily.shopline_renewal',
                'parent' => 'assistant_daily_submissions',
            ],
        ];

        foreach ($menus as $menu) {
            $portalId = $db->table('portals')->where('code', $menu['portal'])->value('id');
            if (! $portalId) continue;
            $parentId = $menu['parent']
                ? $db->table('portal_menus')->where(['portal_id' => $portalId, 'code' => $menu['parent']])->value('id')
                : 0;
            $values = [
                'parent_id' => $parentId ?: 0, 'title' => $menu['title'], 'title_key' => '',
                'path' => $menu['path'], 'icon' => $menu['icon'], 'sort' => $menu['sort'],
                'is_enabled' => 1, 'updated_at' => $now,
            ];
            if ($schema->hasColumn('portal_menus', 'permission_slug')) {
                $values['permission_slug'] = $menu['slug'];
            }
            $db->table('portal_menus')->updateOrInsert(
                ['portal_id' => $portalId, 'code' => $menu['code']],
                [...$values, 'created_at' => $now],
            );
            $this->ensurePermission($db, $schema, $menu['slug'], '['.$menu['title'].'] 页面权限', $now);
        }
    }

    private function ensurePermission($db, $schema, string $slug, string $name, $now): void
    {
        $permissions = config('admin.database.permissions_table');
        $source = str_replace('shopline_renewal', 'purchase_renewal', $slug);
        $pivot = config('admin.database.role_permissions_table');
        if (! $schema->hasTable($permissions)) return;
        $permissionId = $db->table($permissions)->where('slug', $slug)->value('id');
        if (! $permissionId) {
            $permissionId = $db->table($permissions)->insertGetId([
                'name' => $name, 'slug' => $slug, 'http_method' => '', 'http_path' => '',
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        // 初始权限沿用对应门户的采购/续费，之后可以独立授权。
        $sourceId = $db->table($permissions)->where('slug', $source)->value('id');
        if (!$sourceId) return;
        foreach ([$pivot, config('admin.database.user_permissions_table'), 'admin_department_permission_scopes', 'admin_user_permission_overrides'] as $table) {
            if (!$table || !$schema->hasTable($table)) continue;
            foreach ($db->table($table)->where('permission_id', $sourceId)->get() as $grant) {
                $row = (array) $grant;
                unset($row['id']);
                $row['permission_id'] = $permissionId;
                $db->table($table)->insertOrIgnore($row);
            }
        }
    }

    public function down(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        if ($db->getSchemaBuilder()->hasTable('portal_menus')) {
            $db->table('portal_menus')->whereIn('code', [
                'daily_report_shopline_renewal', 'assistant_daily_shopline_renewals',
            ])->update(['is_enabled' => 0]);
        }
        // 保留已提报的记录和授权，重新部署时恢复菜单。
    }
};
