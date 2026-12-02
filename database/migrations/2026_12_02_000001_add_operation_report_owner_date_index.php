<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));
        if ($schema->hasTable('logistics_orders')) {
            $addOwnerDate = ! $schema->hasIndex('logistics_orders', 'lo_owner_created_report_idx');
            $addCreated = ! $schema->hasIndex('logistics_orders', 'lo_created_report_idx');
            if ($addOwnerDate || $addCreated) {
                $schema->table('logistics_orders', function (Blueprint $table) use ($addOwnerDate, $addCreated): void {
                    if ($addOwnerDate) {
                        $table->index(
                            ['assigned_owner_user_id', 'order_created_at', 'id'],
                            'lo_owner_created_report_idx',
                        );
                    }
                    if ($addCreated) {
                        $table->index(['order_created_at', 'id'], 'lo_created_report_idx');
                    }
                });
            }
        }

        if ($schema->hasTable('assistant_shopify_store_orders')
            && ! $schema->hasIndex('assistant_shopify_store_orders', 'as_shopify_created_report_idx')) {
            $schema->table('assistant_shopify_store_orders', function (Blueprint $table): void {
                $table->index(['shopify_created_at', 'id'], 'as_shopify_created_report_idx');
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));
        if ($schema->hasTable('logistics_orders')) {
            $dropOwnerDate = $schema->hasIndex('logistics_orders', 'lo_owner_created_report_idx');
            $dropCreated = $schema->hasIndex('logistics_orders', 'lo_created_report_idx');
            if ($dropOwnerDate || $dropCreated) {
                $schema->table('logistics_orders', function (Blueprint $table) use ($dropOwnerDate, $dropCreated): void {
                    if ($dropOwnerDate) $table->dropIndex('lo_owner_created_report_idx');
                    if ($dropCreated) $table->dropIndex('lo_created_report_idx');
                });
            }
        }
        if ($schema->hasTable('assistant_shopify_store_orders')
            && $schema->hasIndex('assistant_shopify_store_orders', 'as_shopify_created_report_idx')) {
            $schema->table('assistant_shopify_store_orders', function (Blueprint $table): void {
                $table->dropIndex('as_shopify_created_report_idx');
            });
        }
    }
};
