<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Only tables owned by the retired ERP portal. The outbound sync API owns
    // finance_sync_pending, finance_sync_records and finance_sync_state.
    private const TABLES = [
        'finance_application_tracking', 'finance_balance_snapshots',
        'finance_card_transaction_details',
        'finance_credit_record_fields', 'finance_credit_settlement_entries',
        'finance_credit_statement_fields', 'finance_credit_usd_rates',
        'finance_domain_groups', 'finance_exchange_rates', 'finance_monthly_exchange_rates',
        // The account table references credit_account_groups through card_group_id.
        'finance_payment_accounts', 'finance_credit_account_groups',
        'finance_payment_balances', 'finance_payment_transactions',
        'finance_paypal_account_profiles', 'finance_paypal_list_amounts',
        'finance_paypal_list_publications', 'finance_paypal_list_rows',
        'finance_paypal_record_fields', 'finance_paypal_transaction_fields',
        'finance_paypal_transaction_incentives', 'finance_paypal_transaction_items',
        'finance_period_locks', 'finance_read_model_jobs', 'finance_read_model_versions',
        'finance_records', 'finance_report_snapshot_rows', 'finance_settlement_supplements',
        'finance_source_extensions', 'finance_source_storage', 'finance_summary_amounts',
        'finance_summary_changes', 'finance_summary_facts', 'finance_summary_periods',
        'finance_summary_publications', 'finance_summary_source_revisions',
        'finance_sync_logs', 'finance_sync_pages', 'finance_transaction_storage',
        'finance_transaction_type_mappings', 'finance_transaction_types', 'finance_transactions',
        'finance_worldpay_adjustment_events', 'finance_worldpay_record_fields',
        'finance_worldpay_releases', 'finance_worldpay_settlement_events',
        'finance_xuzong_refund_events', 'finance_xuzong_settlement_events', 'finance_ye_record_fields',
    ];

    public function getConnection()
    {
        return config('admin.database.connection') ?: config('database.default');
    }

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $schema = $db->getSchemaBuilder();
        // Unscoped listings can include unrelated schemas visible to this login.
        $database = match ($db->getDriverName()) {
            'mysql', 'mariadb' => $db->getDatabaseName(),
            'sqlite' => 'main',
            default => throw new RuntimeException('Unsupported ERP database driver.'),
        };
        $existing = array_flip($schema->getTableListing($database, false));
        $prefix = $db->getTablePrefix();
        $targets = [];

        // Resolve every name before the first DROP. Do not discard two copies of
        // the same table if an environment has also restored an old backup.
        foreach (self::TABLES as $table) {
            $archive = 'retired_erp_'.$table;
            if (isset($existing[$prefix.$table], $existing[$prefix.$archive])) {
                throw new RuntimeException("Both $table and $archive exist. Check the backup and resolve the duplicate before retrying.");
            }
            if (isset($existing[$prefix.$table])) {
                $targets[] = $table;
            } elseif (isset($existing[$prefix.$archive])) {
                $targets[] = $archive;
            }
        }

        foreach ($targets as $table) {
            $schema->dropIfExists($table);
        }
    }

    public function down(): void
    {
        // The only recovery path for retired business data is a database backup.
    }
};
