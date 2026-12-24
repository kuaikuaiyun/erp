<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $portalId = $db->table('portals')->where('code', 'danbao-general')->value('id');
        if (! $portalId) return;
        $db->table('portal_menus')->where('portal_id', $portalId)->where('code', 'danbao_general_placement_link_submissions')->update(['parent_id' => 0, 'sort' => 25, 'updated_at' => now()]);
        $db->table('portal_menus')->where('portal_id', $portalId)->where('code', 'danbao_general_applovin_data')->update(['sort' => 26, 'updated_at' => now()]);
    }

    public function down(): void {}
};
