<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $connection = config('admin.database.connection') ?: config('database.default');
        $schema = Schema::connection($connection);
        if (!$schema->hasTable('assistant_advertising_accounts') || !$schema->hasTable('assistant_domain_stores') || !$schema->hasTable('assistant_projects')) return;
        $db = DB::connection($connection);
        $rows = $db->table('assistant_advertising_accounts as account')->join('assistant_domain_stores as store', 'store.id', '=', 'account.assistant_domain_store_id')
            ->whereNull('account.project_id')->whereNotNull('store.project')->select('account.id','account.assistant_department_id','store.project')->get();
        foreach ($rows as $row) {
            $decoded = is_string($row->project) ? json_decode($row->project, true) : $row->project;
            $names = is_array($decoded) ? $decoded : [is_string($decoded) ? $decoded : $row->project];
            $projectIds = $db->table('assistant_projects')->where('assistant_department_id', $row->assistant_department_id)->whereIn('name', array_filter(array_map('trim', $names)))->pluck('id')->unique();
            if ($projectIds->count() === 1) $db->table('assistant_advertising_accounts')->where('id', $row->id)->update(['project_id'=>$projectIds->first(),'updated_at'=>now()]);
        }
    }
    public function down(): void {}
};
