<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('erp_work_orders', function (Blueprint $table): void {
            $table->string('priority', 12)->nullable();
            $table->string('ticket_type', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('erp_work_orders', function (Blueprint $table): void {
            $table->dropColumn(['priority', 'ticket_type']);
        });
    }
};
