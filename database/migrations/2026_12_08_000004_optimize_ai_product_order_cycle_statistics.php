<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));
        if (! $schema->hasTable('ai_product_shopify_publications')) return;

        $schema->table('ai_product_shopify_publications', function (Blueprint $table): void {
            $table->index(
                ['status', 'aikaipin_product_id', 'published_at'],
                'ai_pub_status_product_published_idx',
            );
            $table->index(
                ['status', 'published_by', 'published_at'],
                'ai_pub_status_publisher_time_idx',
            );
        });
    }

    public function down(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));
        if (! $schema->hasTable('ai_product_shopify_publications')) return;

        $schema->table('ai_product_shopify_publications', function (Blueprint $table): void {
            $table->dropIndex('ai_pub_status_product_published_idx');
            $table->dropIndex('ai_pub_status_publisher_time_idx');
        });
    }
};
