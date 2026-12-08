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
        Schema::connection($this->getConnection())->table('uppay_risk_batches', function (Blueprint $table): void {
            $table->unsignedBigInteger('check_id')->nullable();
            $table->timestamp('checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('uppay_risk_batches', function (Blueprint $table): void {
            $table->dropColumn(['check_id', 'checked_at']);
        });
    }
};
