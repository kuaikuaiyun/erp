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
        Schema::connection($this->getConnection())->table('aliexpress_selection_skus', function (Blueprint $table): void {
            $table->string('supplier_price', 32)->nullable();
            $table->string('supplier_currency', 3)->nullable();
            $table->text('supplier_image_url')->nullable();
            $table->text('supplier_product_image_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('aliexpress_selection_skus', function (Blueprint $table): void {
            $table->dropColumn(['supplier_price', 'supplier_currency', 'supplier_image_url', 'supplier_product_image_url']);
        });
    }
};
