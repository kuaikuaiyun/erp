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
        Schema::connection($this->getConnection())->table('logistics_order_items', function (Blueprint $table): void {
            $table->string('aliexpress_product_id', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('logistics_order_items', function (Blueprint $table): void {
            $table->dropColumn('aliexpress_product_id');
        });
    }
};
