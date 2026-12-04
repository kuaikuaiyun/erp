<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if (! $schema->hasTable('assistant_advertising_accounts')) return;

        if (! $schema->hasColumn('assistant_advertising_accounts', 'operator_user_id')) {
            $schema->table('assistant_advertising_accounts', function (Blueprint $table): void {
                $table->unsignedBigInteger('operator_user_id')->nullable()->after('timezone')->index();
                $table->unsignedBigInteger('operation_department_id')->nullable()->after('operator_user_id')->index();
            });
        }

        $database = DB::connection($connection);
        if ($schema->hasTable('fashion_ad_spend_entries') && $schema->hasTable('fashion_advertising_reports')) {
            $database->table('fashion_ad_spend_entries as spend')
                ->join('fashion_advertising_reports as report', 'report.id', '=', 'spend.fashion_advertising_report_id')
                ->whereNotNull('report.submitter_id')->orderByDesc('report.report_date')->orderByDesc('spend.id')
                ->select(['spend.agency', 'spend.media', 'spend.account_number', 'report.submitter_id'])
                ->chunk(500, function ($rows) use ($database): void {
                    foreach ($rows as $row) {
                        $database->table('assistant_advertising_accounts')
                            ->where('account_number', trim((string) $row->account_number))
                            ->whereRaw('LOWER(TRIM(agency)) = ?', [mb_strtolower(trim((string) $row->agency))])
                            ->whereRaw('LOWER(TRIM(media)) = ?', [mb_strtolower(trim((string) $row->media))])
                            ->whereNull('operator_user_id')->update(['operator_user_id' => (int) $row->submitter_id]);
                    }
                });
        }

        if ($schema->hasTable('operation_reports')) {
            $database->table('operation_reports')->whereNotNull('operator_user_id')->whereNotNull('advertising_rows')
                ->orderByDesc('report_date')->orderByDesc('id')->select(['operator_user_id', 'operation_department_id', 'advertising_rows'])
                ->chunk(200, function ($reports) use ($database): void {
                    foreach ($reports as $report) {
                        $rows = json_decode((string) $report->advertising_rows, true);
                        if (! is_array($rows)) continue;
                        foreach ($rows as $row) {
                            $number = trim((string) ($row['account_number'] ?? ''));
                            if ($number === '') continue;
                            $query = $database->table('assistant_advertising_accounts')->where('account_number', $number);
                            if (! empty($row['agency_id'])) $query->where('advertising_agency_id', (int) $row['agency_id']);
                            $query->whereNull('operator_user_id')->update([
                                'operator_user_id' => (int) $report->operator_user_id,
                                'operation_department_id' => $report->operation_department_id ?: null,
                            ]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if ($schema->hasTable('assistant_advertising_accounts') && $schema->hasColumn('assistant_advertising_accounts', 'operator_user_id')) {
            $schema->table('assistant_advertising_accounts', fn (Blueprint $table) => $table->dropColumn(['operator_user_id', 'operation_department_id']));
        }
    }
};
