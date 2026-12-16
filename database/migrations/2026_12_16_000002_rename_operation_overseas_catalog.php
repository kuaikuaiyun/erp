<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        $this->renameCatalog(Lang::get('operation_aliexpress_product_library.title', [], 'zh-CN'), '/operation/overseas-catalog');
    }

    public function down(): void
    {
        $this->renameCatalog('速卖通产品库', '/operation/aliexpress-product-library');
    }

    private function renameCatalog(string $title, string $path): void
    {
        $db = DB::connection($this->getConnection());
        $portal = $db->table('portals')->where('code', 'yunying')->first();
        if (!$portal) {
            throw new RuntimeException(Lang::get('operation_aliexpress_product_library.portal_missing', [], 'zh-CN'));
        }

        $db->transaction(function () use ($db, $portal, $title, $path): void {
            $db->table('portal_menus')->where('portal_id', $portal->id)
                ->where('code', 'operation_aliexpress_product_library')
                ->update(['title' => $title, 'path' => $path, 'updated_at' => now()]);
            $db->table(config('admin.database.permissions_table'))
                ->where('slug', 'portal.yunying.aliexpress_product_library')
                ->update(['name' => '['.$portal->name.'] '.$title, 'updated_at' => now()]);
        });
    }
};
