<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_work_orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('owner_id');
            $table->string('source_id', 80)->unique();
            $table->string('requester_name', 100);
            $table->string('title', 160);
            $table->text('description');
            $table->unsignedBigInteger('remote_id')->nullable()->unique();
            $table->string('remote_number', 80)->nullable();
            $table->string('remote_status', 24)->nullable();
            $table->unsignedBigInteger('remote_updated_ms')->default(0);
            $table->uuid('submission_id')->nullable();
            $table->timestamps();
            $table->index(['owner_id', 'id']);
            $table->index(['owner_id', 'submission_id']);
        });

        Schema::create('erp_work_order_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_order_id')->constrained('erp_work_orders')->cascadeOnDelete();
            $table->string('event_key', 160)->unique();
            $table->string('kind', 32);
            $table->string('state', 16);
            $table->json('payload');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->uuid('lease')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->timestamps();
            $table->index(['state', 'available_at', 'id'], 'erp_work_order_event_delivery');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_work_order_events');
        Schema::dropIfExists('erp_work_orders');
    }
};
