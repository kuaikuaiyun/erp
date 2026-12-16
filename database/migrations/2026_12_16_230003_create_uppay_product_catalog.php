<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
        if (!$schema->hasTable('uppay_product_tags')) {
            $schema->create('uppay_product_tags', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 80)->unique();
            });
        }
        if (!$schema->hasTable('uppay_products')) {
            $schema->create('uppay_products', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('store_id');
                $table->string('platform', 30);
                $table->string('identity_type', 16);
                $table->string('identity_value', 255);
                $table->unique(['store_id', 'platform', 'identity_type', 'identity_value'], 'uppay_product_source');
                $table->unsignedBigInteger('merged_into')->nullable()->index();
                $table->unsignedBigInteger('tag_id')->nullable()->index();
                $table->string('title', 500)->nullable();
                $table->string('image_url', 1000)->nullable();
                $table->unsignedBigInteger('last_merge_id')->nullable();
                $table->unsignedBigInteger('revision')->default(0);
            });
        }
        if (!$schema->hasTable('uppay_product_changes')) {
            $schema->create('uppay_product_changes', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->unsignedBigInteger('actor_id');
                $table->string('action', 24);
                $table->json('payload');
                $table->timestamp('created_at');
                $table->index(['product_id', 'id']);
            });
        }
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = $db->getSchemaBuilder();
        if ($schema->hasTable('uppay_product_changes') && $db->table('uppay_product_changes')->exists()) {
            throw new RuntimeException(__('uppay_catalog.has_changes'));
        }
        $schema->dropIfExists('uppay_product_changes');
        $schema->dropIfExists('uppay_products');
        $schema->dropIfExists('uppay_product_tags');
    }
};
