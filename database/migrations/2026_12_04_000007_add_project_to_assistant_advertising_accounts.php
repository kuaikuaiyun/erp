<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if ($schema->hasTable('assistant_advertising_accounts') && !$schema->hasColumn('assistant_advertising_accounts', 'project_id')) {
            $schema->table('assistant_advertising_accounts', fn (Blueprint $table) => $table->unsignedBigInteger('project_id')->nullable()->after('assistant_department_id')->index());
        }
    }
    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if ($schema->hasTable('assistant_advertising_accounts') && $schema->hasColumn('assistant_advertising_accounts', 'project_id')) {
            $schema->table('assistant_advertising_accounts', fn (Blueprint $table) => $table->dropColumn('project_id'));
        }
    }
};
