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
        Schema::connection($this->getConnection())->create('uppay_risk_date_queries', function (Blueprint $table): void {
            $table->char('id', 64)->primary();
            $table->unsignedTinyInteger('period');
            $table->char('revision', 64);
            $table->unsignedBigInteger('check_id');
            $table->string('account', 191);
            $table->date('orders_from');
            $table->date('orders_to');
            $table->date('covered_through');
            $table->timestamp('created_at')->index();
            $table->timestamp('received_at')->nullable()->index();
            $table->longText('accounts')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('uppay_risk_date_queries');
    }
};
