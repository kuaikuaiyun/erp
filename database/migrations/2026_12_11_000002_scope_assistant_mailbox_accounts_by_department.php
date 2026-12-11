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
        if (! $schema->hasTable('assistant_mailbox_accounts')) return;
        if (! $schema->hasColumn('assistant_mailbox_accounts', 'assistant_department_id')) {
            $schema->table('assistant_mailbox_accounts', fn (Blueprint $table) => $table->unsignedBigInteger('assistant_department_id')->nullable()->after('id')->index());
        }
        $departmentsTable = config('admin.database.roles_table', 'admin_roles');
        $rootId = DB::connection($connection)->table($departmentsTable)->where('slug', 'dept-000004')->whereNull('parent_id')->value('id');
        $defaultId = $rootId ? DB::connection($connection)->table($departmentsTable)->where('parent_id', $rootId)->orderBy('sort')->value('id') : null;
        if ($defaultId) DB::connection($connection)->table('assistant_mailbox_accounts')->whereNull('assistant_department_id')->update(['assistant_department_id' => $defaultId]);
        try { $schema->table('assistant_mailbox_accounts', fn (Blueprint $table) => $table->dropUnique('assistant_mailbox_accounts_email_unique')); } catch (\Throwable) {}
        try { $schema->table('assistant_mailbox_accounts', fn (Blueprint $table) => $table->unique(['assistant_department_id', 'email'], 'assistant_mailbox_department_email_unique')); } catch (\Throwable) {}
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if (! $schema->hasTable('assistant_mailbox_accounts') || ! $schema->hasColumn('assistant_mailbox_accounts', 'assistant_department_id')) return;
        $schema->table('assistant_mailbox_accounts', function (Blueprint $table): void {
            $table->dropUnique('assistant_mailbox_department_email_unique');
            $table->dropColumn('assistant_department_id');
            $table->unique('email');
        });
    }
};
