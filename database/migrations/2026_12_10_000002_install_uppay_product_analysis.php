<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MENU = 'uppay_product_analysis';
    private const PERMISSION = 'portal.uppay.product_analysis';
    private const PATH = '/uppay/product-analysis';

    public function getConnection(): ?string
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());
        if (! $schema->hasTable('uppay_product_disputes')) {
            $schema->create('uppay_product_disputes', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('store_id');
                $table->string('source_platform', 30);
                $table->string('external_order_id', 100);
                $table->string('order_number', 100);
                $table->unsignedBigInteger('imported_by');
                $table->timestamp('created_at');
                $table->unique(['store_id', 'source_platform', 'external_order_id'], 'uppay_disputes_source_order_unique');
            });
        }

        $db = DB::connection($this->getConnection());
        $db->transaction(function () use ($db): void {
            $portal = $db->table('portals')->where('code', 'uppay')->value('id');
            if (! $portal) {
                throw new RuntimeException(__('uppay_products.portal_missing'));
            }
            $title = Lang::get('uppay_products.title', [], 'zh-CN');
            $now = now();
            $db->table(config('admin.database.permissions_table'))->insertOrIgnore([
                'slug' => self::PERMISSION, 'name' => $title, 'http_path' => self::PATH, 'http_method' => 'GET',
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $db->table('portal_menus')->insertOrIgnore([
                'portal_id' => $portal, 'parent_id' => 0, 'code' => self::MENU, 'title' => $title,
                'title_key' => 'uppay_products.title', 'path' => self::PATH, 'icon' => 'fa-bar-chart',
                'permission_slug' => self::PERMISSION, 'sort' => 20, 'is_enabled' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = Schema::connection($this->getConnection());
        if ($schema->hasTable('uppay_product_disputes') && $db->table('uppay_product_disputes')->exists()) {
            throw new RuntimeException(__('uppay_products.rollback_has_disputes'));
        }
        $portal = $db->table('portals')->where('code', 'uppay')->value('id');
        $db->table('portal_menus')->where('portal_id', $portal)->where('code', self::MENU)->delete();
        $permissions = $db->table(config('admin.database.permissions_table'))->where('slug', self::PERMISSION);
        $permission = (clone $permissions)->value('id');
        if ($permission) {
            foreach ([config('admin.database.role_permissions_table'), config('admin.database.user_permissions_table'),
                'admin_department_permission_scopes', 'admin_user_permission_overrides'] as $table) {
                if ($schema->hasTable($table)) {
                    $db->table($table)->where('permission_id', $permission)->delete();
                }
            }
            $permissions->delete();
        }
        $schema->dropIfExists('uppay_product_disputes');
    }
};
