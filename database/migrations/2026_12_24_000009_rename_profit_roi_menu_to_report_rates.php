<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->renameMenu('ROI及店铺手续费', 'fa-line-chart');
    }

    public function down(): void
    {
        $this->renameMenu('设置ROI比例', 'fa-line-chart');
    }

    private function renameMenu(string $title, string $icon): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $db->transaction(function () use ($db, $title, $icon): void {
            $db->table(config('admin.database.menu_table'))
                ->where('uri', 'configuration/revenue-percentages')
                ->update(['title' => $title, 'icon' => $icon, 'updated_at' => now()]);
            $db->table(config('admin.database.permissions_table'))
                ->where('slug', 'configuration.revenue-percentages')
                ->update(['name' => $title, 'updated_at' => now()]);
        });
    }
};
