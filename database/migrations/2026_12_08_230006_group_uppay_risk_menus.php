<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CHILDREN = ['uppay_risk_10', 'uppay_risk_20', 'uppay_risk_30', 'uppay_risk_60', 'uppay_risk_90'];

    public function getConnection(): ?string
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $portal = $db->table('portals')->where('code', 'uppay')->value('id');
        if (!$portal) return;
        $db->transaction(function () use ($db, $portal): void {
            $menus = $db->table('portal_menus')->where('portal_id', $portal);
            $parent = (clone $menus)->where('code', 'uppay_risk')->value('id');
            $parent ??= $db->table('portal_menus')->insertGetId([
                'portal_id' => $portal, 'parent_id' => 0, 'code' => 'uppay_risk',
                'title' => '域名风控', 'title_key' => 'portal.uppay.risk', 'path' => '#', 'icon' => 'fa-shield', 'sort' => 10,
                'is_enabled' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $menus->whereIn('code', self::CHILDREN)
                ->update(['parent_id' => $parent, 'icon' => 'fa-circle-o', 'updated_at' => now()]);
        });
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        $portal = $db->table('portals')->where('code', 'uppay')->value('id');
        if (!$portal) return;
        $menus = $db->table('portal_menus')->where('portal_id', $portal);
        (clone $menus)->whereIn('code', self::CHILDREN)->update(['parent_id' => 0, 'icon' => 'fa-shield']);
        $parent = (clone $menus)->where('code', 'uppay_risk')->value('id');
        if ($parent && !(clone $menus)->where('parent_id', $parent)->exists()) {
            $menus->where('id', $parent)->delete();
        }
    }
};
