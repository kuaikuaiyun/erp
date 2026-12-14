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
        $scopes = $database->table('assistant_dept_operation_scopes')->get()->groupBy('operation_department_id');
        $parents = $database->table(config('admin.database.roles_table'))->pluck('parent_id', 'id');
        $seen = [];
        $database->table('operation_reports')->whereNull('deleted_at')->where('status', 'approved')->whereNotNull('advertising_rows')->orderByDesc('id')
            ->select(['operation_department_id', 'advertising_rows'])->chunk(200, function ($reports) use ($database, $parents, $scopes, &$seen): void {
                foreach ($reports as $report) {
                    $rows = json_decode((string) $report->advertising_rows, true);
                    if (! is_array($rows)) continue;
                    foreach ($rows as $row) {
                        $number = trim((string) ($row['account_number'] ?? ''));
                        if ($number === '') continue;
                        $department = $report->operation_department_id;
                        $allowed = collect([$department, $parents[$department] ?? null])->filter()
                            ->flatMap(fn ($id) => $scopes->get($id, collect())->pluck('assistant_department_id'))->unique();
                        $media = mb_strtolower(trim((string) ($row['media_source'] ?? '')));
                        $agencyName = mb_strtolower(trim((string) ($row['agency'] ?? '')));
                        if ($allowed->isEmpty() || $media === '' || $agencyName === '') continue;
                        $matches = $database->table('assistant_advertising_agencies as a')
                            ->join('assistant_advertising_media as m', 'm.id', '=', 'a.advertising_media_id')
                            ->whereColumn('m.assistant_department_id', 'a.assistant_department_id')
                            ->whereIn('a.assistant_department_id', $allowed)
                            ->whereRaw('LOWER(TRIM(a.name)) = ?', [$agencyName])
                            ->whereRaw('LOWER(TRIM(m.name)) = ?', [$media])
                            ->when(! empty($row['agency_id']), fn ($query) => $query->where('a.id', (int) $row['agency_id']))
                            ->limit(2)->get(['a.*', 'm.name as media_name']);
                        if ($matches->count() !== 1) continue;
                        $agency = $matches->first();
                        $key = $agency->assistant_department_id.'|'.$number;
                        if (isset($seen[$key])) continue;
                        $seen[$key] = true;
                        $database->table('assistant_advertising_accounts')->updateOrInsert(
                            ['assistant_department_id' => $agency->assistant_department_id, 'account_number' => $number],
                            ['advertising_agency_id' => $agency->id, 'advertising_media_id' => $agency->advertising_media_id,
                                'agency' => $agency->name, 'media' => $agency->media_name,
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
