<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->table('logistics_orders', function (Blueprint $table): void {
                $table->timestamp('manual_delivery_marked_at')->nullable();
                $table->index('manual_delivery_marked_at', 'logistics_orders_manual_delivery_idx');
            });
    }

    public function down(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->table('logistics_orders', function (Blueprint $table): void {
                $table->dropIndex('logistics_orders_manual_delivery_idx');
                $table->dropColumn('manual_delivery_marked_at');
            });
    }
};
