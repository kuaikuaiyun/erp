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
        Schema::connection($this->getConnection())->create('operation_aliexpress_publications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('selection_product_id');
            $table->string('supplier_product_id', 32);
            $table->unsignedBigInteger('assistant_domain_store_id');
            $table->unsignedBigInteger('published_by');
            $table->string('published_by_name');
            $table->string('title');
            $table->string('currency', 3);
            $table->json('variants');
            $table->string('publish_status', 12);
            $table->string('status', 24);
            $table->string('shop_domain')->nullable();
            $table->string('shopify_product_id')->nullable();
            $table->string('shopify_admin_url')->nullable();
            $table->longText('checkpoint')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['supplier_product_id', 'assistant_domain_store_id'], 'op_ae_product_store_unique');
        });
    }

    public function down(): void
    {
        Schema::connection($this->getConnection())->dropIfExists('operation_aliexpress_publications');
    }
};
