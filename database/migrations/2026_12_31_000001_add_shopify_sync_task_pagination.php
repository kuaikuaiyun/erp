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

        if (!$schema->hasTable('logistics_shopify_sync_tasks')) {
            return;
        }

        $columns = [
            'shopify_cursor' => fn (Blueprint $table) => $table->text('shopify_cursor')->nullable()->after('last_error'),
            'page_count' => fn (Blueprint $table) => $table->unsignedInteger('page_count')->default(0)->after('shopify_cursor'),
            'processed_order_count' => fn (Blueprint $table) => $table->unsignedInteger('processed_order_count')->default(0)->after('page_count'),
        ];
        foreach ($columns as $column => $definition) {
            if ($schema->hasColumn('logistics_shopify_sync_tasks', $column)) {
                continue;
            }
            $schema->table('logistics_shopify_sync_tasks', function (Blueprint $table) use ($definition): void {
                $definition($table);
            });
        }
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if (!$schema->hasTable('logistics_shopify_sync_tasks')) {
            return;
        }

        $drop = array_values(array_filter(
            ['shopify_cursor', 'page_count', 'processed_order_count'],
            fn (string $column): bool => $schema->hasColumn('logistics_shopify_sync_tasks', $column),
        ));
        if ($drop !== []) {
            $schema->table('logistics_shopify_sync_tasks', fn (Blueprint $table) => $table->dropColumn($drop));
        }
    }
};
