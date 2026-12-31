<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if ($schema->hasTable('danbao_general_placement_link_submissions') && ! $schema->hasColumn('danbao_general_placement_link_submissions', 'submission_type')) {
            $schema->table('danbao_general_placement_link_submissions', function (Blueprint $table): void {
                $table->string('submission_type', 20)->default('new')->after('report_no')->index();
            });
        }
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if ($schema->hasTable('danbao_general_placement_link_submissions') && $schema->hasColumn('danbao_general_placement_link_submissions', 'submission_type')) {
            $schema->table('danbao_general_placement_link_submissions', fn (Blueprint $table): mixed => $table->dropColumn('submission_type'));
        }
    }
};
