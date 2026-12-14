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
            ->when($this->option('number'), fn ($q, $numbers) => $q->whereIn('account_number', $numbers))
            ->get(['id', 'assistant_department_id', 'operation_department_id', 'operator_user_id', 'account_number', 'account_name',
                'agency', 'advertising_agency_id', 'advertising_media_id', 'media', 'updated_at']);
        $evidence = [];
        foreach ($accounts->groupBy('assistant_department_id') as $id => $group) {
            $evidence[$id] = $history->lookup($group, $owners->operationIdsForAssistantDepartment($id));
        }

        $pairs = $db->table('assistant_advertising_agencies as a')
            ->join('assistant_advertising_media as m', 'm.id', '=', 'a.advertising_media_id')
            ->whereColumn('m.assistant_department_id', 'a.assistant_department_id')
            ->where('a.is_enabled', true)->where('m.is_enabled', true)
            ->get(['a.id', 'a.assistant_department_id', 'a.name', 'a.advertising_media_id', 'm.name as media'])
            ->groupBy(fn ($a) => $this->key($a->assistant_department_id, mb_strtolower($a->media), $a->name));

        $changes = [];
        $skipped = 0;
        $missing = 0;
        foreach ($accounts as $account) {
            $rows = $evidence[$account->assistant_department_id][trim($account->account_number)] ?? null;
            if (! $rows) {
                $missing++;
                $this->verboseSkip($account, [], '绑定部门内无已审核汇总明细');
                continue;
            }
            $media = array_keys($rows['media']);
            $target = $pairs->get($this->key($account->assistant_department_id, $media[0], $account->agency));
            if ($media === [mb_strtolower(trim($account->media))] && $target?->count() === 1
                && (int) $target->first()->id === (int) $account->advertising_agency_id
                && (int) $target->first()->advertising_media_id === (int) $account->advertising_media_id) continue;

            $reason = match (true) {
                count($media) !== 1 || $media[0] === '' => '已审核报表存在多个社媒或社媒为空',
                empty($rows['matched']) => '缺少同名、同代理、同归属的历史回填依据',
                ! $target || $target->count() !== 1 => '未找到唯一的启用代理与社媒组合',
                default => null,
            };
            if ($reason !== null) {
                $this->verboseSkip($account, $media, $reason);
                $skipped++;
                continue;
            }
            $pair = $target->first();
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

    private function key(int $department, string $number, string $agency): string
    {
        return $department.'|'.trim($number).'|'.mb_strtolower(trim($agency));
    }
}
