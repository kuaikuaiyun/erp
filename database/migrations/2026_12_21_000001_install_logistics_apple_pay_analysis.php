<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MENU = 'logistics_apple_pay_analysis';

    public function getConnection(): ?string
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());
        if (!$schema->hasColumn('logistics_credit_card_refunds', 'refund_payment_type')) {
            $schema->table('logistics_credit_card_refunds', function (Blueprint $table): void {
                $table->string('refund_payment_type', 16)->nullable()->index('cc_refund_payment_type_idx');
            });
        }

        $db = DB::connection($this->getConnection());
        $portalId = $db->table('portals')->where('code', 'wuliu')->value('id');
        $creditMenu = $db->table('portal_menus')->where('portal_id', $portalId)
            ->where('code', 'logistics_credit_card_analysis')->first();
        if (!$creditMenu) {
            return;
        }

        $menu = $db->table('portal_menus')->where('portal_id', $portalId)->where('code', self::MENU);
        if ($menu->exists()) {
            $menu->update(['is_enabled' => true, 'updated_at' => now()]);

            return;
        }

        $db->table('portal_menus')->insert([
            'portal_id' => $portalId,
            'parent_id' => $creditMenu->parent_id,
            'code' => self::MENU,
            'title' => Lang::get('credit_card_analysis.apple_pay.title', [], 'zh-CN'),
            'title_key' => 'credit_card_analysis.apple_pay.title',
            'path' => '/apple-pay-analysis',
            'permission_slug' => $creditMenu->permission_slug,
            'icon' => 'fa-apple',
            'sort' => $creditMenu->sort + 1,
            'is_enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        $portalId = $db->table('portals')->where('code', 'wuliu')->value('id');
        $db->table('portal_menus')->where('portal_id', $portalId)->where('code', self::MENU)
            ->update(['is_enabled' => false, 'updated_at' => now()]);
        // Keep the payment type recorded by imports, including when rolling back the menu.
    }
};
