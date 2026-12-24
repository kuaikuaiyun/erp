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
        if ($schema->hasTable('aikaipin_manual_order_statistic_assignments')) return;

        $schema->create('aikaipin_manual_order_statistic_assignments', function (Blueprint $table): void {
            $table->id();
            $table->string('sku', 191);
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('store_name', 191)->nullable();
            $table->unsignedInteger('creator_id');
            $table->string('creator_name', 100)->nullable();
            $table->unsignedInteger('assigned_by')->nullable();
            $table->string('assigned_by_name', 100)->nullable();
            $table->unsignedInteger('matched_item_count')->default(0);
            $table->unsignedInteger('matched_order_count')->default(0);
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['sku', 'store_id'], 'aikaipin_manual_order_sku_store_idx');
            $table->index(['creator_id', 'created_at'], 'aikaipin_manual_order_creator_time_idx');
        });
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        Schema::connection($connection)->dropIfExists('aikaipin_manual_order_statistic_assignments');
    }
};
