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
        Schema::connection($this->getConnection())->table('logistics_orders', function (Blueprint $table): void {
            $table->string('procurement_channel', 24)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('logistics_orders', function (Blueprint $table): void {
            $table->dropColumn('procurement_channel');
        });
    }
};
