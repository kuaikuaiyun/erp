<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->table('logistics_orders', function (Blueprint $table): void {
            $table->index(['procurement_channel', 'id'], 'logistics_orders_procurement_channel_idx');
        });
        $schema->table('logistics_order_items', function (Blueprint $table): void {
            $table->string('shopify_source_sku', 255)->nullable();
            $table->unsignedInteger('shopify_current_quantity')->nullable();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->table('logistics_order_items', function (Blueprint $table): void {
            $table->dropColumn(['shopify_source_sku', 'shopify_current_quantity']);
        });
        $schema->table('logistics_orders', function (Blueprint $table): void {
            $table->dropIndex('logistics_orders_procurement_channel_idx');
        });
    }
};
