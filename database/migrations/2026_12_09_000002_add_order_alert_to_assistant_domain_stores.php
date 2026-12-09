<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->table('assistant_domain_stores', function (Blueprint $table): void {
                $table->boolean('order_alert')->default(false)->index();
            });
    }

    public function down(): void
    {
        Schema::connection(config('admin.database.connection') ?: config('database.default'))
            ->table('assistant_domain_stores', function (Blueprint $table): void {
                $table->dropIndex(['order_alert']);
                $table->dropColumn('order_alert');
            });
    }
};
