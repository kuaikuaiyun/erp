<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const LOGS = 'assistant_domain_store_change_logs';
    private const BACKUP = '$.team.before_152_iteabw_z1';

    public function up(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));

        $db->transaction(function () use ($db) {
            $stores = $db->table('assistant_domain_stores')
                ->where('shop_name', '152-iteabw-z1')
                ->where('domain', 'lumielia.com')
                ->lockForUpdate()->get(['id', 'team']);

            if ($stores->count() !== 1 || json_decode($stores->first()->team ?? 'null') !== ['雨果团队']) {
                return;
            }

            // Match the list's ordering before checking the transition, never an older match.
            $log = $db->table(self::LOGS)
                ->where('domain_store_id', $stores->first()->id)
                ->where('event', 'updated')
                ->whereJsonContainsKey('changes->team')
                ->latest('created_at')->latest('id')
                ->lockForUpdate()->first(['id', 'changes']);

            $team = json_decode($log->changes ?? 'null', true, 512, JSON_THROW_ON_ERROR)['team'] ?? null;
            if (($team['before'] ?? null) !== ['蒋总团队'] || ($team['after'] ?? null) !== ['雨果团队']
                || array_key_exists('before_152_iteabw_z1', $team)) {
                return;
            }

            // Preserve the original array on this log so rollback cannot alter unrelated null values.
            $db->table(self::LOGS)->where('id', $log->id)->update([
                'changes' => DB::raw("JSON_SET(changes, '".self::BACKUP."', JSON_EXTRACT(changes, '$.team.before'), '$.team.before', NULL)"),
            ]);
        });
    }

    public function down(): void
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $db->table(self::LOGS)
            ->where('event', 'updated')
            ->whereIn('domain_store_id', $db->table('assistant_domain_stores')
                ->select('id')->where('shop_name', '152-iteabw-z1')->where('domain', 'lumielia.com'))
            ->whereJsonContainsKey('changes->team->before_152_iteabw_z1')
            ->whereNull('changes->team->before')
            ->update([
                'changes' => DB::raw("JSON_REMOVE(JSON_SET(changes, '$.team.before', JSON_EXTRACT(changes, '".self::BACKUP."')), '".self::BACKUP."')"),
            ]);
    }
};
