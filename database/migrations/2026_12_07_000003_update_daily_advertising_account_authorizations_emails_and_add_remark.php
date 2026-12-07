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

        if (! $schema->hasTable('daily_advertising_account_authorizations')) {
            return;
        }

        $schema->table('daily_advertising_account_authorizations', function (Blueprint $table): void {
            $table->string('new_email')->nullable()->change();
        });

        if (! $schema->hasColumn('daily_advertising_account_authorizations', 'remark')) {
            $schema->table('daily_advertising_account_authorizations', function (Blueprint $table): void {
                $table->text('remark')->nullable()->after('old_email_abandoned')->comment('备注信息');
            });
        }
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);

        if (! $schema->hasTable('daily_advertising_account_authorizations')) {
            return;
        }

        if ($schema->hasColumn('daily_advertising_account_authorizations', 'remark')) {
            $schema->table('daily_advertising_account_authorizations', function (Blueprint $table): void {
                $table->dropColumn('remark');
            });
        }

        $schema->table('daily_advertising_account_authorizations', function (Blueprint $table): void {
            $table->string('new_email')->nullable(false)->change();
        });
    }
};
