<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function getConnection()
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = $db->getSchemaBuilder();
        if (! $schema->hasTable('logistics_orders')) {
            return;
        }

        $columns = collect($schema->getColumns('logistics_orders'))->keyBy('name');
        $indexes = collect($schema->getIndexes('logistics_orders'))->keyBy('name');

        // LogisticsOrderPaymentReferenceService still looks up both identifiers.
        $schema->table('logistics_orders', function (Blueprint $table) use ($columns, $indexes): void {
            foreach (['bill_number', 'payment_gateway_order_id'] as $column) {
                $old = 'finance_match_'.$column.'_idx';
                $new = 'lo_'.$column.'_idx';
                if (! $columns->has($column)) {
                    continue;
                }
                if ($indexes->has($old) && ! $indexes->has($new)) {
                    $table->renameIndex($old, $new);
                } elseif (! $indexes->contains(fn ($index) => ($index['columns'][0] ?? null) === $column)) {
                    $table->index($column, $new);
                }
            }
        });

        // These three stored expressions were installed only on MySQL-compatible servers.
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $changes = [];
        foreach (['logistics_finance_credit_date_idx', 'finance_non_paypal_date_idx', 'finance_credit_filter_choices_idx'] as $index) {
            if ($indexes->has($index)) {
                $changes[] = 'DROP INDEX '.$index;
            }
        }
        foreach (['finance_is_credit_card', 'finance_is_non_paypal', 'finance_credit_occurred_at'] as $column) {
            if (isset($columns[$column]['generation']['expression'])) {
                $changes[] = 'DROP COLUMN '.$column;
            }
        }
        if ($changes) {
            // Do not fall back to a blocking table copy on a busy order database.
            $table = $db->getQueryGrammar()->wrapTable('logistics_orders');
            $previous = (int) $db->selectOne('SELECT @@SESSION.lock_wait_timeout AS timeout_value', [], false)->timeout_value;
            try {
                $db->statement('SET SESSION lock_wait_timeout = 5');
                $db->statement('ALTER TABLE '.$table.' '.implode(', ', $changes).', ALGORITHM=INPLACE, LOCK=NONE');
            } finally {
                $db->statement('SET SESSION lock_wait_timeout = '.$previous);
            }
        }
    }

    public function down(): void
    {
        // The shared lookup indexes are still needed. No source order columns were removed.
    }
};
