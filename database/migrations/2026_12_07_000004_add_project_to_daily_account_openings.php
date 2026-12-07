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

        if (! $schema->hasTable('daily_account_openings')) {
            return;
        }

        if (! $schema->hasColumn('daily_account_openings', 'project_id')) {
            $schema->table('daily_account_openings', function (Blueprint $table): void {
                $table->unsignedBigInteger('project_id')->nullable()->after('operation_department_name')->index();
                $table->string('project_name')->nullable()->after('project_id');
            });
        }
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);

        if ($schema->hasTable('daily_account_openings') && $schema->hasColumn('daily_account_openings', 'project_id')) {
            $schema->table('daily_account_openings', function (Blueprint $table): void {
                $table->dropColumn(['project_id', 'project_name']);
            });
        }
    }
};
