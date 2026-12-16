<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private function assistantMenus(): Builder
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $portalId = $db->table('portals')->where('code', 'zhuli')->value('id');
        if (!$portalId) {
            throw new RuntimeException('Missing portal: zhuli');
        }

        return $db->table('portal_menus')->where('portal_id', $portalId);
    }

    public function up(): void
    {
        $menus = $this->assistantMenus();
        $original = (clone $menus)->where('code', 'assistant_domain_stores')->first();
        if (!$original) {
            throw new RuntimeException('Missing menu: assistant_domain_stores');
        }

        // Menus are ordered by sort, then id. Keep the next sibling's sort unchanged.
        if ($menus->where('code', 'assistant_domain_stores_v2')->exists()) {
            return;
        }
        $menus->insert([
            'portal_id' => $original->portal_id,
            'parent_id' => $original->parent_id,
            'code' => 'assistant_domain_stores_v2',
            'title' => null,
            'title_key' => 'assistant.domain_stores_v2.title',
            'path' => '/domain-stores-v2',
            'icon' => 'fa-globe',
            'sort' => $original->sort,
            'is_enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $this->assistantMenus()->where('code', 'assistant_domain_stores_v2')->delete();
    }
};
