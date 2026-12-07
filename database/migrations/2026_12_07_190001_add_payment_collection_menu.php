<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const URI = 'configuration/payment-collection';

    public function up(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $db->transaction(function () use ($db): void {
            $menus = config('admin.database.menu_table');
            $role = $db->table(config('admin.database.roles_table'))->where('slug', 'administrator')->value('id');
            $parent = $db->table($menus)->where('uri', 'configuration/basic')->value('parent_id');
            if (! $parent || ! $role) {
                throw new RuntimeException(__('payment_collection.menu_missing'));
            }
            if ($db->table($menus)->where('uri', self::URI)->exists()) {
                return;
            }

            $id = $db->table($menus)->insertGetId([
                'parent_id' => $parent, 'order' => 91, 'title' => __('payment_collection.title', [], 'zh-CN'),
                'icon' => 'fa-bar-chart', 'uri' => self::URI, 'permission' => null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $pivot = config('admin.database.role_menu_table');
            $row = ['role_id' => $role, 'menu_id' => $id];
            foreach (['created_at', 'updated_at'] as $column) {
                if ($db->getSchemaBuilder()->hasColumn($pivot, $column)) {
                    $row[$column] = now();
                }
            }
            $db->table($pivot)->insert($row);
        });
    }

    public function down(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $db->transaction(function () use ($db): void {
            $menus = $db->table(config('admin.database.menu_table'))->where('uri', self::URI);
            $db->table(config('admin.database.role_menu_table'))->whereIn('menu_id', $menus->pluck('id'))->delete();
            $menus->delete();
        });
    }
};
