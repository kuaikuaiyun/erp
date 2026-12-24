<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $db = DB::connection($connection);
        $now = now();

        $operationPortalId = $db->table('portals')->where('code', 'danbao-general')->value('id');
        if ($operationPortalId) {
            $parentId = $db->table('portal_menus')
                ->where('portal_id', $operationPortalId)
                ->where('code', 'danbao_general_ai_opening')
                ->value('id');
            $values = [
                'parent_id' => $parentId ?: 0,
                'title' => '投放链接审核',
                'title_key' => '',
                'path' => '/danbao-general/placement-link-submissions',
                'icon' => 'fa-link',
                'sort' => 4,
                'is_enabled' => 1,
                'updated_at' => $now,
            ];
            $existing = $db->table('portal_menus')->where([
                'portal_id' => $operationPortalId,
                'code' => 'danbao_general_placement_link_submissions',
            ])->value('id');
            $existing
                ? $db->table('portal_menus')->where('id', $existing)->update($values)
                : $db->table('portal_menus')->insert(['portal_id' => $operationPortalId, 'code' => 'danbao_general_placement_link_submissions', ...$values, 'created_at' => $now]);
        }

        $reviewPortalId = $db->table('portals')->where('code', 'caigou')->value('id');
        if ($reviewPortalId) {
            $values = [
                'parent_id' => 0,
                'title' => '单包百货投放链接审核',
                'title_key' => '',
                'path' => '/caigou/danbao-general-placement-link-reviews',
                'icon' => 'fa-gavel',
                'sort' => 41,
                'is_enabled' => 1,
                'updated_at' => $now,
            ];
            $existing = $db->table('portal_menus')->where([
                'portal_id' => $reviewPortalId,
                'code' => 'danbao_general_placement_link_reviews',
            ])->value('id');
            $existing
                ? $db->table('portal_menus')->where('id', $existing)->update($values)
                : $db->table('portal_menus')->insert(['portal_id' => $reviewPortalId, 'code' => 'danbao_general_placement_link_reviews', ...$values, 'created_at' => $now]);
        }
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $db = DB::connection($connection);
        foreach (['danbao-general', 'caigou'] as $portalCode) {
            $portalId = $db->table('portals')->where('code', $portalCode)->value('id');
            if ($portalId) {
                $db->table('portal_menus')->where('portal_id', $portalId)->whereIn('code', [
                    'danbao_general_placement_link_submissions',
                    'danbao_general_placement_link_reviews',
                ])->delete();
            }
        }
    }
};
