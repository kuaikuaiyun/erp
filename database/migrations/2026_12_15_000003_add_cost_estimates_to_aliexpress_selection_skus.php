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
            $table->decimal('supplier_original_price', 18, 4)->nullable();
            $table->decimal('estimated_shipping_fee', 18, 4)->nullable();
            $table->decimal('estimated_tax_fee', 18, 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('aliexpress_selection_skus', function (Blueprint $table): void {
            $table->dropColumn(['supplier_original_price', 'estimated_shipping_fee', 'estimated_tax_fee']);
        });
    }
};
