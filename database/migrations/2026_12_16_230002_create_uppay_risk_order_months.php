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
        Schema::connection($this->getConnection())->create('uppay_risk_order_months', function (Blueprint $table): void {
            $table->char('month', 7)->primary();
            $table->char('revision', 64);
            $table->date('orders_from');
            $table->date('orders_to');
            $table->longText('inputs');
            $table->timestamp('received_at');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('uppay_risk_order_months');
    }
};
