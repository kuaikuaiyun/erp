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
        Schema::connection($this->getConnection())->table('aliexpress_procurement_items', function (Blueprint $table): void {
            $table->dateTime('shopify_fulfillment_started_at')->nullable();
            $table->string('shopify_fulfillment_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('aliexpress_procurement_items', function (Blueprint $table): void {
            $table->dropColumn(['shopify_fulfillment_started_at', 'shopify_fulfillment_id']);
        });
    }
};
