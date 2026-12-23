<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_xe_usd_rates', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->date('day');
            $table->string('currency', 4);
            $table->decimal('usd_rate', 30, 18)->nullable();
            $table->unsignedSmallInteger('sample_count')->nullable();
            $table->json('samples')->nullable();
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();

            $table->primary(['day', 'currency']);
            $table->index(['currency', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_xe_usd_rates');
    }
};
