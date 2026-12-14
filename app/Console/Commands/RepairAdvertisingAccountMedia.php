<?php

namespace App\Console\Commands;

use App\Models\AssistantAdvertisingAccount;
use App\Portals\Assistant\AssistantStoreOwnerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class RepairAdvertisingAccountMedia extends Command
{
    protected $signature = 'advertising:repair-account-media {--number=*} {--apply : 备份并写入核对通过的记录}';
    protected $description = '按已审核运营报表核对历史回填的广告账号社媒，默认仅预览';

    public function handle(AssistantStoreOwnerService $owners): int
    {
        $db = (new AssistantAdvertisingAccount)->getConnection();
        $accounts = $db->table('assistant_advertising_accounts')
            ->where('is_enabled', true)->whereNotNull('operation_department_id')
            ->when($this->option('number'), fn ($q, $numbers) => $q->whereIn('account_number', $numbers))
            ->get(['id', 'assistant_department_id', 'operation_department_id', 'account_number', 'account_name',
                'agency', 'advertising_agency_id', 'advertising_media_id', 'media', 'updated_at']);
        $byKey = $accounts->groupBy(fn ($a) => $this->key($a->operation_department_id, $a->account_number, $a->agency));
        $evidence = [];
        $legacy = [];
        $db->table('operation_reports')->whereNull('deleted_at')->where('status', 'approved')->whereNotNull('advertising_rows')
            ->whereIn('operation_department_id', $accounts->pluck('operation_department_id')->unique())
            ->select('id', 'operation_department_id', 'advertising_rows')
            ->chunkById(200, function ($reports) use ($byKey, &$evidence, &$legacy) {
                foreach ($reports as $report) {
                    foreach (json_decode($report->advertising_rows, true, 512, JSON_THROW_ON_ERROR) ?? [] as $row) {
                        $key = $this->key($report->operation_department_id, $row['account_number'] ?? '', $row['agency'] ?? '');
                        if (! $byKey->has($key)) continue;
                        $media = mb_strtolower(trim($row['media_source'] ?? ''));
                        if ($media === '') continue;
                        $evidence[$key][$media] = true;
                        // Require a matching legacy row affected by the old name-only lookup.
                        if (empty($row['agency_id'])) {
                            $legacy[$key][trim($row['account_name'] ?? '')] = true;
                        }
                    }
                }
            });

        // Other projects may share the same account. Conflicting approved spend blocks a change.
        $otherMedia = [];
        $db->table('fashion_ad_spend_entries as e')
            ->join('fashion_advertising_reports as r', 'r.id', '=', 'e.fashion_advertising_report_id')
            ->whereNull('r.deleted_at')->where('r.status', 'approved')
            ->select('e.account_number', 'e.agency', 'e.media')->distinct()
            ->orderBy('e.account_number')->cursor()->each(function ($row) use (&$otherMedia) {
                $medium = mb_strtolower(trim($row->media));
                if ($medium !== '') $otherMedia[$this->key(0, $row->account_number, $row->agency)][$medium] = true;
            });

        $pairs = $db->table('assistant_advertising_agencies as a')
            ->join('assistant_advertising_media as m', 'm.id', '=', 'a.advertising_media_id')
            ->whereColumn('m.assistant_department_id', 'a.assistant_department_id')
            ->where('a.is_enabled', true)->where('m.is_enabled', true)
            ->get(['a.id', 'a.assistant_department_id', 'a.name', 'a.advertising_media_id', 'm.name as media'])
            ->groupBy(fn ($a) => $this->key($a->assistant_department_id, mb_strtolower($a->media), $a->name));

        $changes = [];
        $skipped = 0;
        $departments = [];
        foreach ($accounts as $account) {
            $department = $account->operation_department_id;
            $key = $this->key($department, $account->account_number, $account->agency);
            $media = array_keys($evidence[$key] ?? []);
            if (! $media || $media === [mb_strtolower(trim($account->media))]) continue;
            $departments[$department] ??= $owners->assistantDepartmentIdsForOperationDepartment($department);
            $target = $pairs->get($this->key($account->assistant_department_id, $media[0], $account->agency));
            $other = array_keys($otherMedia[$this->key(0, $account->account_number, $account->agency)] ?? []);
            $reason = match (true) {
                count($media) !== 1 || array_diff($other, $media) !== [] => '已审核报表存在多个社媒',
                ! in_array((int) $account->assistant_department_id, $departments[$department], true) => '运营部门与助理部门绑定不符',
                ! isset($legacy[$key][trim($account->account_name)]) => '缺少同名账号的旧回填依据',
                ! $target || $target->count() !== 1 => '未找到唯一的启用代理与社媒组合',
                default => null,
            };
            if ($reason !== null) {
                $this->verboseSkip($account, $media, $other, $reason);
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

        $this->info('可修正 '.count($changes).' 条，待核对 '.$skipped.' 条');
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

    private function verboseSkip(object $account, array $media, array $other, string $reason): void
    {
        if ($this->output->isVerbose()) {
            $this->line('待核对 #'.$account->id.' '.$account->account_number.' '.$account->media.' → '.implode('/', array_unique([...$media, ...$other])).'  '.$reason);
        }
    }

    private function key(int $department, string $number, string $agency): string
    {
        return $department.'|'.trim($number).'|'.mb_strtolower(trim($agency));
    }
}
