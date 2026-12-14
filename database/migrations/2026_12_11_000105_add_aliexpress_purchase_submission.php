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
            $table->dateTime('purchase_started_at')->nullable();
            $table->unsignedBigInteger('purchase_account_id')->nullable();
            $table->text('purchase_order_ids')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('aliexpress_procurement_items', function (Blueprint $table): void {
            $table->dropColumn(['purchase_started_at', 'purchase_account_id', 'purchase_order_ids']);
        });
    }
};
