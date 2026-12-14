<?php

namespace App\Console\Commands;

use App\Models\AssistantAdvertisingAccount;
use App\Portals\Assistant\AssistantStoreOwnerService;
use App\Portals\Assistant\AdvertisingAccountHistory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class RepairAdvertisingAccountMedia extends Command
{
    protected $signature = 'advertising:repair-account-media {--number=*} {--apply : 备份并写入核对通过的记录}';
    protected $description = '按已审核运营报表核对历史回填的广告账号社媒，默认仅预览';

    public function handle(AssistantStoreOwnerService $owners, AdvertisingAccountHistory $history): int
    {
        $db = (new AssistantAdvertisingAccount)->getConnection();
        $accounts = $db->table('assistant_advertising_accounts')
            ->where('is_enabled', true)
            ->get(['id', 'assistant_department_id', 'operation_department_id', 'operator_user_id', 'account_number', 'account_name',
                'agency', 'advertising_agency_id', 'advertising_media_id', 'media', 'updated_at']);
        $results = $history->assess($accounts, $owners->allAdvertisingDepartmentIds());
        $numbers = $this->option('number');
        $changes = [];
        $skipped = 0;
        $missing = 0;
        foreach ($accounts as $account) {
            if ($numbers && ! in_array($account->account_number, $numbers, true)) continue;
            $result = $results[$account->id];
            $pair = $result['target'];
            if (! $pair) {
                if ($result['reason'] === null) continue;
                if ($result['reason'] === 'missing') $missing++;
                else $skipped++;
                $this->verboseSkip($account, $result['history']['media'] ?? [], __('advertising.review_'.$result['reason'], [], 'zh-CN'));
                continue;
            }
            $changes[] = ['before' => $account, 'after' => [
                'advertising_agency_id' => $pair->id,
                'advertising_media_id' => $pair->advertising_media_id,
                'media' => $pair->media,
            ]];
        }

        $this->info('可修正 '.count($changes).' 条，待核对 '.$skipped.' 条，无已审核明细 '.$missing.' 条');
        foreach (collect($changes)->countBy(fn ($change) => $change['before']->media.' → '.$change['after']['media']) as $label => $count) {
            $this->line($label.' × '.$count);
        }
        if (! $changes || ! $this->option('apply')) return self::SUCCESS;

        $file = 'advertising-repairs/'.Str::uuid().'.json';
        if (! Storage::disk('local')->put($file, json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))) {
            throw new RuntimeException('无法保存修正前记录，已停止。');
        }
        $this->line('备份文件 '.$file);
        $db->transaction(function () use ($changes, $db) {
            foreach ($changes as $change) {
                $query = $db->table('assistant_advertising_accounts')->where('is_enabled', true);
                foreach ($change['before'] as $key => $value) {
                    $query->where($key, $value);
                }
                if ($query->update($change['after'] + ['updated_at' => now()]) !== 1) {
                    throw new RuntimeException('核对期间账号已变更，已回滚。');
                }
            }
        });
        $this->info('广告账号社媒已修正。');

        return self::SUCCESS;
    }

    private function verboseSkip(object $account, array $media, string $reason): void
    {
        if ($this->output->isVerbose()) {
            $this->line('待核对 #'.$account->id.' '.$account->account_number.' '.$account->media.' → '.implode('/', $media).'  '.$reason);
        }
    }
}
