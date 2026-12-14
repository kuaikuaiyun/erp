<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        if (! Schema::connection($connection)->hasTable('portal_menus')) {
            return;
        }

        DB::connection($connection)->table('portal_menus')
            ->whereIn('code', [
                'assistant_danbao_general_applovin_performance',
                'dashboard_danbao_general_applovin_performance',
                'danbao_general_applovin_performance',
            ])
            ->update([
                'title' => '百货 AppLovin 业绩报表',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        if (! Schema::connection($connection)->hasTable('portal_menus')) {
            return;
        }

        DB::connection($connection)->table('portal_menus')
            ->whereIn('code', [
                'assistant_danbao_general_applovin_performance',
                'dashboard_danbao_general_applovin_performance',
                'danbao_general_applovin_performance',
            ])
            ->update([
                'title' => '单包百货 AppLovin 业绩报表',
                'updated_at' => now(),
            ]);
    }
};
