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
        $rolesTable = config('admin.database.roles_table', 'admin_roles');
        $roleUsersTable = config('admin.database.role_users_table', 'admin_role_users');
        $projects = $db->table('assistant_projects')->get(['id','assistant_department_id','name'])->groupBy('assistant_department_id');

        $db->table('assistant_advertising_accounts')->whereNull('project_id')->orderBy('id')->chunkById(200, function ($accounts) use ($db, $projects, $rolesTable, $roleUsersTable): void {
            foreach ($accounts as $account) {
                $departmentNames = collect();
                if ($account->operation_department_id) {
                    $name = $db->table($rolesTable)->where('id', $account->operation_department_id)->value('name');
                    if ($name) $departmentNames->push((string)$name);
                }
                if ($departmentNames->isEmpty() && $account->operator_user_id) {
                    $departmentNames = $db->table($rolesTable.' as roles')->join($roleUsersTable.' as users', 'users.role_id', '=', 'roles.id')
                        ->where('users.user_id', $account->operator_user_id)->where('roles.slug', '!=', 'system')->pluck('roles.name');
                }

                $candidateNames = $departmentNames->map(function (string $name): ?string {
                    $name = mb_strtolower(trim($name));
                    if (str_contains($name, '订阅')) return 'shopify订阅';
                    if (str_contains($name, '单包服装')) return '单包服装项目';
                    if (str_contains($name, '单包百货')) return '单包百货项目';
                    if (str_contains($name, '爆品服装') || str_contains($name, '爆款服装')) return '爆品服装';
                    if (str_contains($name, '爆品百货') || str_contains($name, '爆款百货')) return '爆品百货';
                    return null;
                })->filter()->unique()->values();
                if ($candidateNames->count() !== 1) continue;
                $project = $projects->get($account->assistant_department_id, collect())->first(fn ($item) => mb_strtolower(trim($item->name)) === mb_strtolower($candidateNames->first()));
                if ($project) $db->table('assistant_advertising_accounts')->where('id', $account->id)->update(['project_id'=>$project->id,'updated_at'=>now()]);
            }
        });
    }

    public function down(): void {}
};
