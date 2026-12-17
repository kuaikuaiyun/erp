<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = $db->getSchemaBuilder();
        if (!$schema->hasTable('uppay_product_categories')) {
            $schema->create('uppay_product_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name', 80)->unique();
                $table->boolean('is_service')->default(false);
            });
        }
        if (!$schema->hasColumn('uppay_product_tags', 'category_id')) {
            $schema->table('uppay_product_tags', function (Blueprint $table) {
                $table->unsignedBigInteger('category_id')->nullable()->index();
            });
        }

        // Preserve existing tag IDs, including those in merge snapshots.
        $categories = $db->table('uppay_product_categories');
        $name = __('uppay_catalog.service_category', [], 'zh-CN');
        $categories->insertOrIgnore(['name' => $name, 'is_service' => true]);
        $service = $categories->where('name', $name)->value('id');
        $db->table('uppay_product_tags')->whereNull('category_id')
            ->whereIn($db->raw('LOWER(TRIM(name))'), \App\Portals\Uppay\ProductCatalog::serviceNames())
            ->update(['category_id' => $service]);
    }

    public function down(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = $db->getSchemaBuilder();
        if ($db->table('uppay_product_tags')->whereNotNull('category_id')->exists()
            || $db->table('uppay_product_categories')->count() > 1) {
            throw new RuntimeException(__('uppay_catalog.has_changes'));
        }
        $schema->table('uppay_product_tags', function (Blueprint $table) {
            $table->dropIndex(['category_id']);
            $table->dropColumn('category_id');
        });
        $schema->dropIfExists('uppay_product_categories');
    }
};
