<?php

use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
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

        $db->transaction(function () use ($db, $schema): void {
            if ($schema->hasTable('portals')) {
                $ids = $db->table('portals')->where('code', 'caiwu')->pluck('id');
                if ($ids->isNotEmpty()) {
                    foreach (['portal_menus', 'portal_members', 'portal_departments', 'portal_home_folder_portals'] as $table) {
                        if ($schema->hasTable($table)) {
                            $db->table($table)->whereIn('portal_id', $ids)->delete();
                        }
                    }
                    // Keep the immutable portal_change_logs audit trail.
                    $db->table('portals')->whereIn('id', $ids)->delete();
                }
            }

            $permissions = config('admin.database.permissions_table', 'admin_permissions');
            if (! $schema->hasTable($permissions)) {
                return;
            }
            $ids = $db->table($permissions)->whereIn('slug', ['finance.view', 'finance.manage'])->pluck('id');
            if ($ids->isEmpty()) {
                return;
            }
            foreach ([
                config('admin.database.role_permissions_table', 'admin_role_permissions'),
                config('admin.database.user_permissions_table', 'admin_user_permissions'),
                'admin_user_permission_overrides', 'admin_department_permission_scopes',
            ] as $table) {
                if ($schema->hasTable($table)) {
                    $db->table($table)->whereIn('permission_id', $ids)->delete();
                }
            }
            $db->table($permissions)->whereIn('id', $ids)->delete();
        });

        // The retired database queue used the same connection/table settings as the default database queue.
        $this->removeJobs(
            DB::connection(config('queue.connections.database.connection')),
            config('queue.connections.database.table', 'jobs'),
        );
        if (in_array(config('queue.failed.driver'), ['database', 'database-uuids'], true)) {
            $this->removeJobs(DB::connection(config('queue.failed.database')), config('queue.failed.table', 'failed_jobs'));
        }
    }

    private function removeJobs(Connection $db, string $table): void
    {
        if (! $db->getSchemaBuilder()->hasTable($table)) {
            return;
        }

        $db->table($table)->where('queue', 'finance-orders')->select(['id', 'payload'])
            ->chunkById(200, function ($rows) use ($db, $table): void {
                $ids = $rows->filter(static function ($row): bool {
                    $payload = json_decode($row->payload, true);
                    $class = $payload['data']['commandName'] ?? $payload['displayName'] ?? null;

                    return $class === 'App\Jobs\SyncFinancePayPalOrders';
                })->pluck('id');
                if ($ids->isNotEmpty()) {
                    $db->table($table)->where('queue', 'finance-orders')->whereIn('id', $ids)->delete();
                }
            });
    }

    public function down(): void
    {
        // Do not restore obsolete grants or enqueue jobs whose handler no longer exists.
    }
};
