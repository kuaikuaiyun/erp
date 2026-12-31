<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $now = now();
        foreach ([
            ['danbao-general', 'danbao_general_product_skus', '产品 SKU 管理', '/danbao-general/placement-link-submissions/product-skus', 'fa-barcode', 26],
            ['danbao-review', 'danbao_review_product_skus', '产品 SKU 管理', '/danbao-review/placement-link-reviews/product-skus', 'fa-barcode', 11],
        ] as [$portalCode, $code, $title, $path, $icon, $sort]) {
            $portalId = $db->table('portals')->where('code', $portalCode)->value('id');
            if (! $portalId) continue;
            $values = ['parent_id' => 0, 'title' => $title, 'title_key' => '', 'path' => $path, 'icon' => $icon, 'sort' => $sort, 'is_enabled' => 1, 'updated_at' => $now];
            $existing = $db->table('portal_menus')->where(['portal_id' => $portalId, 'code' => $code])->value('id');
            $existing
                ? $db->table('portal_menus')->where('id', $existing)->update($values)
                : $db->table('portal_menus')->insert(['portal_id' => $portalId, 'code' => $code, ...$values, 'created_at' => $now]);
        }
    }

    public function down(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        foreach (['danbao_general_product_skus', 'danbao_review_product_skus'] as $code) $db->table('portal_menus')->where('code', $code)->delete();
    }
};
