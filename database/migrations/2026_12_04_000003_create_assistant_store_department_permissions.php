<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->create('assistant_store_department_permissions', function (Blueprint $table): void {
                $table->unsignedBigInteger('department_id')->primary();
                $table->boolean('create')->default(true);
                $table->boolean('import')->default(true);
                $table->boolean('export')->default(true);
                $table->boolean('edit')->default(true);
                $table->boolean('delete')->default(true);
                $table->unsignedBigInteger('updated_by');
                $table->timestamps();
            });
    }

    public function down(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->dropIfExists('assistant_store_department_permissions');
    }
};
