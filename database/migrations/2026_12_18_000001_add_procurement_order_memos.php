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
        $schema = Schema::connection($this->getConnection());
        $schema->table('aliexpress_procurement_items', function (Blueprint $table): void {
            $table->mediumText('order_memo')->nullable();
        });
        $schema->table('aliexpress_procurement_apps', function (Blueprint $table): void {
            $table->boolean('order_memo_enabled')->default(true);
            $table->text('order_memo_en')->nullable();
            $table->text('order_memo_zh')->nullable();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());
        $schema->table('aliexpress_procurement_apps', function (Blueprint $table): void {
            $table->dropColumn(['order_memo_enabled', 'order_memo_en', 'order_memo_zh']);
        });
        $schema->table('aliexpress_procurement_items', function (Blueprint $table): void {
            $table->dropColumn('order_memo');
        });
    }
};
