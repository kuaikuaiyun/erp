<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['payment_collection_daily', 'payment_collection_details'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->decimal('reported_block_rate', 7, 4)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['payment_collection_details', 'payment_collection_daily'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('reported_block_rate');
            });
        }
    }
};
