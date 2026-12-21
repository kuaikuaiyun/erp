<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'product_request_link_skus';
    private const INDEX = 'link_skus_supplier_pcl_unique';

    public function up(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));
        $schema->table(self::TABLE, function (Blueprint $table) {
            $table->unique(['supplier_url_hash', 'pcl_product_no'], self::INDEX);
            $table->dropUnique(['supplier_url_hash']);
        });
    }

    public function down(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));
        if ($schema->getConnection()->table(self::TABLE)->groupBy('supplier_url_hash')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('已有同链接多条 PCL 记录，请先人工核对，不能直接回滚到链接唯一。');
        }
        $schema->table(self::TABLE, function (Blueprint $table) {
            $table->unique('supplier_url_hash');
            $table->dropUnique(self::INDEX);
        });
    }
};
