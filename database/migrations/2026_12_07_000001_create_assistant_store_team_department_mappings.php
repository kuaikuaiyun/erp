<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->create('assistant_store_team_department_mappings', function (Blueprint $table): void {
                $table->unsignedBigInteger('operation_department_id')->primary();
                $table->string('team', 100)->index();
            });
    }

    public function down(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->dropIfExists('assistant_store_team_department_mappings');
    }
};
