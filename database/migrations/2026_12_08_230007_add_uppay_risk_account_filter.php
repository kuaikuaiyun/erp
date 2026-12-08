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
        Schema::connection($this->getConnection())->table('uppay_risk_alerts', function (Blueprint $table): void {
            $table->string('account', 191)->default('');
            $table->index(['period', 'account', 'dimension'], 'uppay_risk_account_dimension');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('uppay_risk_alerts', function (Blueprint $table): void {
            $table->dropIndex('uppay_risk_account_dimension');
            $table->dropColumn('account');
        });
    }
};
