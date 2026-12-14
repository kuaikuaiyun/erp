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
        $schema->table('aliexpress_procurement_items', function (Blueprint $table): void {
            $table->dateTime('shopify_fulfillment_queued_at')->nullable()->index();
            $table->text('shopify_fulfillment_error')->nullable();
        });
        $schema->table('aliexpress_procurement_order_updates', function (Blueprint $table): void {
            $table->boolean('shopify_tracking_verified')->default(false);
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->table('aliexpress_procurement_order_updates', function (Blueprint $table): void {
            $table->dropColumn('shopify_tracking_verified');
        });
        $schema->table('aliexpress_procurement_items', function (Blueprint $table): void {
            $table->dropIndex(['shopify_fulfillment_queued_at']);
            $table->dropColumn(['shopify_fulfillment_queued_at', 'shopify_fulfillment_error']);
        });
    }
};
