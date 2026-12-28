<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const HISTORY_INDEX = 'ads_own_hist_store_range_idx';
    private const FASHION_ORDER_INDEX = 'flo_paid_store_platform_idx';
    private const SHOPIFY_ORDER_INDEX = 'as_shopify_created_store_idx';

    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);

        if ($schema->hasTable('assistant_domain_store_owner_histories')
            && ! $schema->hasIndex('assistant_domain_store_owner_histories', self::HISTORY_INDEX)) {
            $schema->table('assistant_domain_store_owner_histories', function (Blueprint $table): void {
                // The report joins by store and effective interval. Including the
                // end of the interval avoids a second table lookup for open/closed rows.
                $table->index(
                    ['assistant_domain_store_id', 'effective_from', 'effective_to', 'id'],
                    self::HISTORY_INDEX,
                );
            });
        }

        if ($schema->hasTable('fashion_logistics_orders')
            && ! $schema->hasIndex('fashion_logistics_orders', self::FASHION_ORDER_INDEX)) {
            $schema->table('fashion_logistics_orders', function (Blueprint $table): void {
                // Project reports filter a date range first, then join the store and
                // normalize the source platform.
                $table->index(
                    ['paid_at_utc', 'assistant_domain_store_id', 'source_platform'],
                    self::FASHION_ORDER_INDEX,
                );
            });
        }

        if ($schema->hasTable('assistant_shopify_store_orders')
            && ! $schema->hasIndex('assistant_shopify_store_orders', self::SHOPIFY_ORDER_INDEX)) {
            $schema->table('assistant_shopify_store_orders', function (Blueprint $table): void {
                $table->index(
                    ['shopify_created_at', 'assistant_domain_store_id'],
                    self::SHOPIFY_ORDER_INDEX,
                );
            });
        }
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);

        foreach ([
            'assistant_domain_store_owner_histories' => self::HISTORY_INDEX,
            'fashion_logistics_orders' => self::FASHION_ORDER_INDEX,
            'assistant_shopify_store_orders' => self::SHOPIFY_ORDER_INDEX,
        ] as $tableName => $index) {
            if (! $schema->hasTable($tableName) || ! $schema->hasIndex($tableName, $index)) {
                continue;
            }

            $schema->table($tableName, fn (Blueprint $table) => $table->dropIndex($index));
        }
    }
};
