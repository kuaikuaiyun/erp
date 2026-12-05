<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->table('internal_messages', function (Blueprint $table): void {
                $table->string('kind', 32)->nullable();
                $table->boolean('popup')->default(false);
                $table->unsignedBigInteger('logistics_order_id')->nullable();
                $table->index(['logistics_order_id', 'kind'], 'internal_order_message_idx');
                $table->index(['sender_user_id', 'id'], 'internal_sender_history_idx');
            });
    }

    public function down(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->table('internal_messages', function (Blueprint $table): void {
                $table->dropIndex('internal_order_message_idx');
                $table->dropIndex('internal_sender_history_idx');
                $table->dropColumn(['kind', 'popup', 'logistics_order_id']);
            });
    }
};
