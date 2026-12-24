<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));
        if ($schema->hasTable('danbao_general_placement_link_submissions') && ! $schema->hasColumn('danbao_general_placement_link_submissions', 'review_image_path')) {
            $schema->table('danbao_general_placement_link_submissions', function (Blueprint $table): void {
                $table->string('review_image_path', 500)->nullable()->after('review_remark');
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));
        if ($schema->hasTable('danbao_general_placement_link_submissions') && $schema->hasColumn('danbao_general_placement_link_submissions', 'review_image_path')) {
            $schema->table('danbao_general_placement_link_submissions', fn (Blueprint $table): mixed => $table->dropColumn('review_image_path'));
        }
    }
};
