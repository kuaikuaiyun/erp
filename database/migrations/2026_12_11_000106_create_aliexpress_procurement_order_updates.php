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
        Schema::connection($this->getConnection())->create('aliexpress_procurement_order_updates', function (Blueprint $table): void {
            $table->string('order_id', 32)->primary();
            $table->unsignedBigInteger('purchase_account_id')->nullable();
            $table->string('order_status', 64)->nullable();
            $table->string('payment_status', 32)->nullable();
            $table->string('shipping_status', 32)->nullable();
            $table->json('tracking_numbers')->nullable();
            $table->char('event_hash', 64);
            $table->unsignedInteger('revision')->default(0);
            $table->boolean('check_payment')->default(false);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('next_sync_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('aliexpress_procurement_order_updates');
    }
};
