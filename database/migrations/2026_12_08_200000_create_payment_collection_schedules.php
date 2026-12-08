<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_collection_schedules', function (Blueprint $table): void {
            $table->string('project_key', 64)->primary();
            $table->unsignedInteger('interval_minutes')->nullable();
            $table->unsignedBigInteger('anchor_at')->nullable();
            $table->dateTime('configured_at', 6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_collection_schedules');
    }
};
