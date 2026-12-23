<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $schema = $db->getSchemaBuilder();
        $schema->create('danbao_product_leaders', function (Blueprint $table) {
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('assigned_by');
            $table->timestamp('created_at');
            $table->primary(['user_id', 'department_id']);
        });

        if (!$schema->hasTable('portal_menus') || !$schema->hasTable('portals')) return;
        $portalId = $db->table('portals')->where('code', 'danbao-general')->value('id');
        $library = $db->table('portal_menus')->where('portal_id', $portalId)
            ->where('code', 'danbao_general_ai_product_reference')->first();
        if (!$library) return;

        $common = [
            'portal_id' => $portalId, 'permission_slug' => $library->permission_slug,
            'title_key' => '', 'is_enabled' => $library->is_enabled, 'created_at' => now(), 'updated_at' => now(),
        ];
        $parent = $db->table('portal_menus')->insertGetId($common + [
            'code' => 'danbao_general_ai_opening', 'title' => 'AI开品', 'path' => '#',
            'parent_id' => $library->parent_id, 'icon' => 'fa-cubes', 'sort' => $library->sort,
        ]);
        $db->table('portal_menus')->where('id', $library->id)->update([
            'title' => 'AI产品库', 'parent_id' => $parent, 'icon' => 'fa-database', 'sort' => 2, 'updated_at' => now(),
        ]);
        foreach ([
            ['danbao_general_ai_leaders', '组长配置', 'leaders', 'fa-users', 1],
            ['danbao_general_ai_placement', '投放测评', 'placement-evaluations', 'fa-line-chart', 3],
        ] as [$code, $title, $path, $icon, $sort]) {
            $db->table('portal_menus')->insert($common + compact('code', 'title', 'icon', 'sort') + [
                'parent_id' => $parent, 'path' => rtrim($library->path, '/').'/'.$path,
            ]);
        }
    }

    public function down(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $schema = $db->getSchemaBuilder();
        $schema->dropIfExists('danbao_product_leaders');
        if (!$schema->hasTable('portal_menus') || !$schema->hasTable('portals')) return;
        $portalId = $db->table('portals')->where('code', 'danbao-general')->value('id');
        $menus = $db->table('portal_menus')->where('portal_id', $portalId);
        $parent = (clone $menus)->where('code', 'danbao_general_ai_opening')->first();
        if (!$parent) return;
        (clone $menus)->where('code', 'danbao_general_ai_product_reference')->update([
            'title' => 'AI开品', 'parent_id' => $parent->parent_id, 'icon' => 'fa-cubes',
            'sort' => $parent->sort, 'updated_at' => now(),
        ]);
        (clone $menus)->whereIn('code', ['danbao_general_ai_leaders', 'danbao_general_ai_placement'])->delete();
        $menus->where('id', $parent->id)->delete();
    }
};
