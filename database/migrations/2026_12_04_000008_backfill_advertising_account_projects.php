<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if (!$schema->hasTable('assistant_advertising_accounts') || !$schema->hasTable('assistant_projects')) return;
        $db = DB::connection($connection);
        $projectNames = [
            'fuzhuang'=>'单包服装项目', 'danbao-general'=>'单包百货项目',
            'baokuan-fashion'=>'爆品服装', 'baokuan-general'=>'爆品百货',
            'kunpeng-shopify'=>'shopify订阅',
        ];
        $candidates = [];

        if ($schema->hasTable('fashion_ad_spend_entries') && $schema->hasTable('fashion_advertising_reports')) {
            $rows = $db->table('fashion_ad_spend_entries as e')->join('fashion_advertising_reports as r', 'r.id', '=', 'e.fashion_advertising_report_id')
                ->whereNotNull('e.account_number')->select('e.account_number','r.project_code')->distinct()->get();
            foreach ($rows as $row) {
                $projectName = $projectNames[$row->project_code] ?? null; if (!$projectName) continue;
                foreach ($db->table('assistant_projects')->where('name', $projectName)->get(['id','assistant_department_id']) as $project) {
                    $accountId = $db->table('assistant_advertising_accounts')->where('assistant_department_id', $project->assistant_department_id)->where('account_number', trim((string)$row->account_number))->value('id');
                    if ($accountId) $candidates[(int)$accountId][(int)$project->id] = true;
                }
            }
        }

        if ($schema->hasTable('operation_reports')) {
            $shopifyProjects = $db->table('assistant_projects')->whereRaw('LOWER(TRIM(name)) = ?', ['shopify订阅'])->get(['id','assistant_department_id'])->keyBy('assistant_department_id');
            $db->table('operation_reports')->whereNotNull('advertising_rows')->select('advertising_rows')->orderBy('id')->chunk(200, function ($reports) use ($db, $shopifyProjects, &$candidates): void {
                foreach ($reports as $report) foreach ((array)json_decode((string)$report->advertising_rows, true) as $row) {
                    $number = trim((string)($row['account_number'] ?? '')); if ($number === '') continue;
                    foreach ($shopifyProjects as $assistantDepartmentId => $project) {
                        $accountId = $db->table('assistant_advertising_accounts')->where('assistant_department_id', $assistantDepartmentId)->where('account_number', $number)->value('id');
                        if ($accountId) $candidates[(int)$accountId][(int)$project->id] = true;
                    }
                }
            });
        }

        foreach ($candidates as $accountId => $projectIds) {
            // A unique source menu is reliable. Conflicting cross-project use remains unassigned for manual confirmation.
            if (count($projectIds) === 1) $db->table('assistant_advertising_accounts')->where('id', $accountId)->whereNull('project_id')->update(['project_id'=>(int)array_key_first($projectIds),'updated_at'=>now()]);
        }
    }

    public function down(): void {}
};
