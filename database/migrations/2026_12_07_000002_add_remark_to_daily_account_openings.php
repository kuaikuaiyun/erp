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

        if ($schema->hasTable('daily_account_openings') && ! $schema->hasColumn('daily_account_openings', 'remark')) {
            $schema->table('daily_account_openings', function (Blueprint $table): void {
                $table->text('remark')->nullable()->after('bcid')->comment('备注信息');
            });
        }
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);

        if ($schema->hasTable('daily_account_openings') && $schema->hasColumn('daily_account_openings', 'remark')) {
            $schema->table('daily_account_openings', function (Blueprint $table): void {
                $table->dropColumn('remark');
            });
        }
    }
};
