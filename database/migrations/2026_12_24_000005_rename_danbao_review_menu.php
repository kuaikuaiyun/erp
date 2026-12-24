<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $portalId = $db->table('portals')->where('code', 'danbao-review')->value('id');
        if ($portalId) {
            $db->table('portal_menus')
                ->where('portal_id', $portalId)
                ->where('code', 'danbao_review_placement_link_reviews')
                ->update(['title' => '投放链接审核', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $portalId = $db->table('portals')->where('code', 'danbao-review')->value('id');
        if ($portalId) {
            $db->table('portal_menus')
                ->where('portal_id', $portalId)
                ->where('code', 'danbao_review_placement_link_reviews')
                ->update(['title' => '单包百货投放链接审核', 'updated_at' => now()]);
        }
    }
};
