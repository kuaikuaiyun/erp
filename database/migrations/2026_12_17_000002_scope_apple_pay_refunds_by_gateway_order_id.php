<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'logistics_credit_card_refunds';
    private const OLD_INDEX = 'cc_refund_order_reference_unique';
    private const NEW_INDEX = 'cc_refund_order_reference_gateway_unique';

    public function up(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));

        if (!$schema->hasColumn(self::TABLE, 'payment_gateway_order_id')) {
            $schema->table(self::TABLE, function (Blueprint $table): void {
                $table->string('payment_gateway_order_id', 255)->default('');
            });
        }
        if (!$schema->hasIndex(self::TABLE, self::NEW_INDEX)) {
            $schema->table(self::TABLE, function (Blueprint $table): void {
                $table->unique(['logistics_order_id', 'refund_reference', 'payment_gateway_order_id'], self::NEW_INDEX);
            });
        }
        if ($schema->hasIndex(self::TABLE, self::OLD_INDEX)) {
            $schema->table(self::TABLE, function (Blueprint $table): void {
                $table->dropUnique(self::OLD_INDEX);
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection(config('admin.database.connection') ?: config('database.default'));

        // Restore the old constraint before removing the gateway ID. If refund references
        // now repeat across payments of an order, the database rejects this rollback.
        if (!$schema->hasIndex(self::TABLE, self::OLD_INDEX)) {
            $schema->table(self::TABLE, function (Blueprint $table): void {
                $table->unique(['logistics_order_id', 'refund_reference'], self::OLD_INDEX);
            });
        }
        $schema->table(self::TABLE, function (Blueprint $table): void {
            $table->dropUnique(self::NEW_INDEX);
            $table->dropColumn('payment_gateway_order_id');
        });
    }
};
