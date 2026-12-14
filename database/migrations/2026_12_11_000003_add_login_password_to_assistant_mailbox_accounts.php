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
        if ($schema->hasTable('assistant_mailbox_accounts') && ! $schema->hasColumn('assistant_mailbox_accounts', 'login_password')) {
            $schema->table('assistant_mailbox_accounts', fn (Blueprint $table) => $table->text('login_password')->nullable()->after('provider'));
        }
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if ($schema->hasTable('assistant_mailbox_accounts') && $schema->hasColumn('assistant_mailbox_accounts', 'login_password')) {
            $schema->table('assistant_mailbox_accounts', fn (Blueprint $table) => $table->dropColumn('login_password'));
        }
    }
};
