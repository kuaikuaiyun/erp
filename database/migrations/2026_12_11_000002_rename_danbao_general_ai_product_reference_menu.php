<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        $db = DB::connection($connection);
        $now = now();

        if ($schema->hasTable('portals') && $schema->hasTable('portal_menus')) {
            $portalId = $db->table('portals')->where('code', 'danbao-general')->value('id');
            if ($portalId) {
                $db->table('portal_menus')
                    ->where('portal_id', $portalId)
                    ->where('code', 'danbao_general_ai_product_reference')
                    ->update(['title' => 'AI开品', 'updated_at' => $now]);
            }
        }

        $permissions = config('admin.database.permissions_table');
        if ($schema->hasTable($permissions)) {
            $db->table($permissions)
                ->where('slug', 'portal.danbao-general.ai_product_reference')
                ->update(['name' => '[单包百货运营系统] AI开品', 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        $db = DB::connection($connection);
        $now = now();

        if ($schema->hasTable('portals') && $schema->hasTable('portal_menus')) {
            $portalId = $db->table('portals')->where('code', 'danbao-general')->value('id');
            if ($portalId) {
                $db->table('portal_menus')
                    ->where('portal_id', $portalId)
                    ->where('code', 'danbao_general_ai_product_reference')
                    ->update(['title' => 'AI开品参考', 'updated_at' => $now]);
            }
        }

        $permissions = config('admin.database.permissions_table');
        if ($schema->hasTable($permissions)) {
            $db->table($permissions)
                ->where('slug', 'portal.danbao-general.ai_product_reference')
                ->update(['name' => '[单包百货运营系统] AI开品参考', 'updated_at' => $now]);
        }
    }
};
