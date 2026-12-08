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
            $table->string('platform', 20)->default('shopify')->after('assistant_domain_store_id')->index();
            $table->string('external_product_id', 100)->nullable()->after('platform')->index();
            $table->string('external_variant_id', 100)->nullable()->after('external_product_id');
            $table->string('platform_admin_url', 500)->nullable()->after('external_variant_id');
        });
    }

    public function down(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));
        if (! $schema->hasTable('ai_product_shopify_publications')) return;

        $schema->table('ai_product_shopify_publications', function (Blueprint $table): void {
            $table->dropIndex(['platform']);
            $table->dropIndex(['external_product_id']);
            $table->dropColumn(['platform', 'external_product_id', 'external_variant_id', 'platform_admin_url']);
        });
    }
};
