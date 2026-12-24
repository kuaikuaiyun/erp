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
            $db->table('portal_menus')->where('portal_id', $operationPortalId)->where('code', 'danbao_general_placement_link_submissions')->update([
                'parent_id' => 0, 'sort' => 25, 'updated_at' => $now,
            ]);
            $db->table('portal_menus')->where('portal_id', $operationPortalId)->where('code', 'danbao_general_applovin_data')->update(['sort' => 26, 'updated_at' => $now]);
        }

        $oldReviewPortalId = $db->table('portals')->where('code', 'caigou')->value('id');
        $portalId = $db->table('portals')->where('code', 'danbao-review')->value('id');
        if (! $portalId) {
            $portalId = $db->table('portals')->insertGetId([
                'code' => 'danbao-review', 'name' => '单包审核系统', 'remark' => '单包百货投放链接审核',
                'status' => 'enabled', 'created_at' => $now, 'updated_at' => $now,
            ]);
        } else {
            $db->table('portals')->where('id', $portalId)->update(['name' => '单包审核系统', 'remark' => '单包百货投放链接审核', 'status' => 'enabled', 'updated_at' => $now]);
        }

        if ($oldReviewPortalId && $db->getSchemaBuilder()->hasTable('portal_departments')) {
            foreach ($db->table('portal_departments')->where('portal_id', $oldReviewPortalId)->get()->all() as $grant) {
                $db->table('portal_departments')->updateOrInsert(
                    ['portal_id' => $portalId, 'department_id' => $grant->department_id],
                    [
                        'includes_descendants' => $grant->includes_descendants,
                        'granted_by' => $grant->granted_by,
                        'granted_at' => $grant->granted_at,
                        'created_at' => $grant->created_at,
                        'updated_at' => $now,
                    ],
                );
            }
        }

        $menuValues = [
            'parent_id' => 0, 'title' => '单包百货投放链接审核', 'title_key' => '',
            'path' => '/danbao-review/placement-link-reviews', 'icon' => 'fa-gavel',
            'sort' => 10, 'is_enabled' => 1, 'updated_at' => $now,
        ];
        $existing = $db->table('portal_menus')->where(['portal_id' => $portalId, 'code' => 'danbao_review_placement_link_reviews'])->value('id');
        $existing
            ? $db->table('portal_menus')->where('id', $existing)->update($menuValues)
            : $db->table('portal_menus')->insert(['portal_id' => $portalId, 'code' => 'danbao_review_placement_link_reviews', ...$menuValues, 'created_at' => $now]);

        if ($oldReviewPortalId) {
            $db->table('portal_menus')->where('portal_id', $oldReviewPortalId)->where('code', 'danbao_general_placement_link_reviews')->delete();
        }
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $db = DB::connection($connection);
        $portalId = $db->table('portals')->where('code', 'danbao-review')->value('id');
        if ($portalId) {
            $db->table('portal_menus')->where('portal_id', $portalId)->where('code', 'danbao_review_placement_link_reviews')->delete();
            if ($db->getSchemaBuilder()->hasTable('portal_departments')) $db->table('portal_departments')->where('portal_id', $portalId)->delete();
            $db->table('portals')->where('id', $portalId)->update(['status' => 'disabled', 'updated_at' => now()]);
        }
    }
};
