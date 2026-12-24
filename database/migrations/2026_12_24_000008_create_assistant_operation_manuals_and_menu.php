<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        $db = DB::connection($connection);

        if (! $schema->hasTable('assistant_operation_manuals')) {
            $schema->create('assistant_operation_manuals', function (Blueprint $table): void {
                $table->id();
                $table->string('title', 191);
                $table->longText('html_content');
                $table->string('original_filename', 191)->nullable();
                $table->unsignedBigInteger('uploaded_by')->nullable();
                $table->string('uploaded_by_name', 100)->nullable();
                $table->timestamps();
                $table->index('uploaded_by');
            });
        }

        if (! $schema->hasTable('portals') || ! $schema->hasTable('portal_menus')) return;
        $portalId = $db->table('portals')->where('code', 'zhuli')->value('id');
        if (! $portalId) return;
        $now = now();
        $db->table('portal_menus')->updateOrInsert(
            ['portal_id' => $portalId, 'code' => 'assistant_operation_manuals'],
            [
                'parent_id' => 0,
                'title' => '操作手册',
                'title_key' => '',
                'path' => '/assistant/operation-manuals',
                'permission_slug' => null,
                'icon' => 'fa-book',
                'sort' => 98,
                'is_enabled' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        $db = DB::connection($connection);
        if ($schema->hasTable('portals') && $schema->hasTable('portal_menus')) {
            $portalId = $db->table('portals')->where('code', 'zhuli')->value('id');
            if ($portalId) $db->table('portal_menus')->where(['portal_id' => $portalId, 'code' => 'assistant_operation_manuals'])->delete();
        }
        $schema->dropIfExists('assistant_operation_manuals');
    }
};
