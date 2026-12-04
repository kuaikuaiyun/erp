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
        if (!$schema->hasTable('portals') || !$schema->hasTable('portal_menus')) return;
        $db = DB::connection($connection);
        $portalId = $db->table('portals')->where('code', 'zhuli')->value('id');
        if (!$portalId) return;
        $now = now();
        $values = ['parent_id' => 0, 'title' => '杂费管理', 'title_key' => '', 'path' => '/assistant/operation-misc-fees', 'icon' => 'fa-money', 'sort' => 9, 'is_enabled' => 1, 'updated_at' => $now];
        if ($schema->hasColumn('portal_menus', 'permission_slug')) $values['permission_slug'] = '';
        $db->table('portal_menus')->updateOrInsert(['portal_id' => $portalId, 'code' => 'assistant_operation_misc_fees'], [...$values, 'created_at' => $now]);
    }

    public function down(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $portalId = $db->table('portals')->where('code', 'zhuli')->value('id');
        if ($portalId) $db->table('portal_menus')->where(['portal_id' => $portalId, 'code' => 'assistant_operation_misc_fees'])->delete();
    }
};
