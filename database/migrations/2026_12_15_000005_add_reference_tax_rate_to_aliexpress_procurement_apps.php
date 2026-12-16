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
        Schema::connection($this->getConnection())->table('aliexpress_procurement_apps', function (Blueprint $table): void {
            $table->decimal('reference_tax_rate', 5, 2)->default(7);
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->table('aliexpress_procurement_apps', function (Blueprint $table): void {
            $table->dropColumn('reference_tax_rate');
        });
    }
};
