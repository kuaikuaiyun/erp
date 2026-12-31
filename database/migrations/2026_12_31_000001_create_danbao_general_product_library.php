<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);

        if (! $schema->hasTable('danbao_general_products')) {
            $schema->create('danbao_general_products', function (Blueprint $table): void {
                $table->id();
                $table->string('product_name', 191);
                $table->string('placement_link', 2048);
                $table->string('sku', 191)->unique();
                $table->string('sku_rule', 255);
                $table->json('product_images')->nullable();
                $table->unsignedInteger('first_submitter_id')->nullable()->index();
                $table->string('first_submitter_name', 100)->nullable();
                $table->timestamps();
                $table->index('product_name', 'dg_products_name_index');
            });
        }

        if ($schema->hasTable('danbao_general_placement_link_submissions')) {
            $schema->table('danbao_general_placement_link_submissions', function (Blueprint $table) use ($schema): void {
                if (! $schema->hasColumn('danbao_general_placement_link_submissions', 'product_id')) $table->unsignedBigInteger('product_id')->nullable()->after('report_no')->index();
                if (! $schema->hasColumn('danbao_general_placement_link_submissions', 'sku')) $table->string('sku', 191)->nullable()->after('product_name')->index();
                if (! $schema->hasColumn('danbao_general_placement_link_submissions', 'sku_rule')) $table->string('sku_rule', 255)->nullable()->after('sku');
                if (! $schema->hasColumn('danbao_general_placement_link_submissions', 'product_image_1_path')) $table->string('product_image_1_path', 500)->nullable()->after('sku_rule');
                if (! $schema->hasColumn('danbao_general_placement_link_submissions', 'product_image_2_path')) $table->string('product_image_2_path', 500)->nullable()->after('product_image_1_path');
            });
        }
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if ($schema->hasTable('danbao_general_placement_link_submissions')) {
            $columns = array_filter(['product_id', 'sku', 'sku_rule', 'product_image_1_path', 'product_image_2_path'], fn (string $column): bool => $schema->hasColumn('danbao_general_placement_link_submissions', $column));
            if ($columns !== []) $schema->table('danbao_general_placement_link_submissions', fn (Blueprint $table): mixed => $table->dropColumn($columns));
        }
        $schema->dropIfExists('danbao_general_products');
    }
};
