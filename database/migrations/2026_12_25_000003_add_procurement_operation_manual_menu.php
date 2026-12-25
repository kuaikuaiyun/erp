<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PORTAL_CODE = 'caigou';
    private const MENU_CODE = 'procurement_operation_manuals';

    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if (! $schema->hasTable('portals') || ! $schema->hasTable('portal_menus')) {
            return;
        }

        $database = DB::connection($connection);
        $portalId = $database->table('portals')->where('code', self::PORTAL_CODE)->value('id');
        if (! $portalId) {
            return;
        }

        $timestamp = now();
        $values = [
            'parent_id' => 0,
            'title' => '操作手册',
            'title_key' => 'assistant.procurement_operation_manual.menu',
            'path' => '/procurement/operation-manuals',
            'icon' => 'fa-book',
            'sort' => 30,
            'is_enabled' => true,
            'updated_at' => $timestamp,
        ];

        $existing = $database->table('portal_menus')
            ->where('portal_id', $portalId)
            ->where('code', self::MENU_CODE)
            ->first(['id']);

        if ($existing) {
            $database->table('portal_menus')->where('id', $existing->id)->update($values);
            return;
        }

        $database->table('portal_menus')->insert([
            'portal_id' => $portalId,
            'code' => self::MENU_CODE,
            ...$values,
            'created_at' => $timestamp,
        ]);
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        if (! Schema::connection($connection)->hasTable('portal_menus')) {
            return;
        }

        DB::connection($connection)->table('portal_menus')
            ->where('code', self::MENU_CODE)
            ->where('path', '/procurement/operation-manuals')
            ->delete();
    }
};
