<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->create('danbao_product_assignments', function (Blueprint $table) {
                $table->foreignId('product_id')->constrained('aikaipin_products')->cascadeOnDelete();
                $table->unsignedBigInteger('department_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('assigned_by');
                $table->timestamp('created_at');
                $table->primary(['product_id', 'department_id', 'user_id']);
                $table->index(['user_id', 'department_id', 'product_id'], 'danbao_product_viewer_idx');
            });
    }

    public function down(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->dropIfExists('danbao_product_assignments');
    }
};
