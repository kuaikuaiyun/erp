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
        Schema::connection($this->getConnection())->table('aliexpress_procurement_order_updates', function (Blueprint $table): void {
            $table->json('fee_details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('aliexpress_procurement_order_updates', function (Blueprint $table): void {
            $table->dropColumn('fee_details');
        });
    }
};
