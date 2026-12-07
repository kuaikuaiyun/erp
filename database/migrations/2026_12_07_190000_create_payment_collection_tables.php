<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_collection_batches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('project_key', 64);
            $table->date('stat_date');
            $table->string('status', 24);
            $table->char('payload_hash', 64);
            $table->dateTime('received_at', 6);
            $table->index(['project_key', 'stat_date']);
        });

        Schema::create('payment_collection_daily', function (Blueprint $table): void {
            $table->id();
            $table->string('project_key', 64);
            $table->date('stat_date');
            $table->string('project_name', 160);
            $table->string('channel_name', 100);
            $table->string('provider', 16);
            $table->string('status', 24)->default('pending');
            $table->dateTime('attempted_at', 6)->nullable();
            $table->dateTime('covered_until')->nullable();
            $table->dateTime('collected_at', 6)->nullable();
            $table->dateTime('received_at', 6)->nullable();
            $table->unsignedInteger('total_orders')->nullable();
            $table->unsignedInteger('success_orders')->nullable();
            $table->unsignedInteger('rate_orders')->nullable();
            $table->decimal('reported_rate', 7, 4)->nullable();
            $table->string('currency', 3)->nullable();
            $table->unique(['stat_date', 'project_key'], 'payment_collection_day_project_unique');
        });

        Schema::create('payment_collection_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('daily_id')->constrained('payment_collection_daily')->cascadeOnDelete();
            $table->string('site', 255);
            $table->string('dimension', 16);
            $table->unsignedInteger('total_orders');
            $table->unsignedInteger('success_orders');
            $table->unsignedInteger('rate_orders')->nullable();
            $table->decimal('reported_rate', 7, 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_collection_details');
        Schema::dropIfExists('payment_collection_daily');
        Schema::dropIfExists('payment_collection_batches');
    }
};
