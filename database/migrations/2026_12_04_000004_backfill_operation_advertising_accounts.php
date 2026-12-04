<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if (! $schema->hasTable('assistant_advertising_accounts') || ! $schema->hasTable('operation_reports')) return;

        $database = DB::connection($connection);
        $database->table('operation_reports')->whereNotNull('advertising_rows')->orderByDesc('id')
            ->select(['advertising_rows'])->chunk(200, function ($reports) use ($database): void {
                foreach ($reports as $report) {
                    $rows = json_decode((string) $report->advertising_rows, true);
                    if (! is_array($rows)) continue;
                    foreach ($rows as $row) {
                        $number = trim((string) ($row['account_number'] ?? ''));
                        if ($number === '') continue;
                        $agency = ! empty($row['agency_id'])
                            ? $database->table('assistant_advertising_agencies')->where('id', (int) $row['agency_id'])->first()
                            : $database->table('assistant_advertising_agencies')->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) ($row['agency'] ?? '')))])->first();
                        if (! $agency) continue;
                        $mediaName = $database->table('assistant_advertising_media')->where('id', $agency->advertising_media_id)->value('name');
                        $database->table('assistant_advertising_accounts')->updateOrInsert(
                            ['assistant_department_id' => $agency->assistant_department_id, 'account_number' => $number],
                            ['advertising_agency_id' => $agency->id, 'advertising_media_id' => $agency->advertising_media_id,
                                'agency' => $agency->name, 'media' => $mediaName ?: trim((string) ($row['media_source'] ?? '')),
                                'account_name' => trim((string) ($row['account_name'] ?? '')), 'assistant_domain_store_id' => $row['assistant_domain_store_id'] ?? null,
                                'store_domain' => $row['store_domain'] ?? null, 'timezone' => $row['timezone'] ?? '-08:00',
                                'is_enabled' => 1, 'created_at' => now(), 'updated_at' => now()]
                        );
                    }
                }
            });
    }

    public function down(): void {}
};
