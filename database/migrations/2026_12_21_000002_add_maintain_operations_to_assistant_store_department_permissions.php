<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->table('assistant_store_department_permissions', function (Blueprint $table): void {
                // Past assignment grants never imply permission to correct history.
                $table->boolean('maintain_operations')->default(false);
            });
    }

    public function down(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->table('assistant_store_department_permissions', function (Blueprint $table): void {
                $table->dropColumn('maintain_operations');
            });
    }
};
