<?php

namespace App\Portals\Assistant;

use App\Models\AssistantAdvertisingAccount;
use App\Models\FashionAdvertisingReport;
use App\Models\OperationReport;
use App\Portals\Fashion\OperationProjectCatalog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AdvertisingAccountHistory
{
    // Same approval, project and visibility rules as the spend summary.
    // Legacy performance imports have no account number and cannot identify an account.
    public function lookup(Collection $accounts, array $departmentIds): array
    {
        $byNumber = $accounts->toBase()->groupBy(fn ($account) => trim((string) $account->account_number))->except('');
        if ($byNumber->isEmpty() || ! $departmentIds) return [];

        $result = [];
        $record = function ($number, $agency, $name, $media, $date, $operationId, $submitterId, $project) use ($byNumber, &$result) {
            $number = trim((string) $number);
            $candidates = $byNumber->get($number);
            if (! $candidates) return;
            $medium = trim((string) $media);
            $result[$number]['media'][mb_strtolower($medium)] = $medium;
            $result[$number]['latest'] = max($result[$number]['latest'] ?? '', $date);
            $result[$number]['count'] = ($result[$number]['count'] ?? 0) + 1;

            $agency = trim((string) $agency);
            $name = trim((string) $name);
            $key = serialize([$project, $medium, $agency, $name]);
            $group = $result[$number]['details'][$key] ?? [
                'project' => $project, 'media' => $medium, 'agency' => $agency, 'name' => $name,
                'first' => $date, 'latest' => $date, 'count' => 0,
            ];
            $group['first'] = min($group['first'], $date);
            $group['latest'] = max($group['latest'], $date);
            $group['count']++;
            $result[$number]['details'][$key] = $group;

            foreach ($candidates as $account) {
                $sameOwner = $operationId !== null
                    ? (int) $account->operation_department_id === (int) $operationId && $operationId > 0
                    : (int) $account->operator_user_id === (int) $submitterId && $submitterId > 0;
                if ($name === '' || $agency === '' || trim($account->account_name) !== $name
                    || mb_strtolower(trim($account->agency)) !== mb_strtolower($agency)) {
                    $result[$number]['identity_conflict'][$account->id] = true;
                } elseif ($sameOwner && $date) {
                    $result[$number]['matched_dates'][$account->id][$date] = true;
                }
            }
        };

        OperationReport::query()->where('status', OperationReport::STATUS_APPROVED)
            ->whereIn('operation_department_id', $departmentIds)->whereNotNull('advertising_rows')
            ->select('id', 'report_date', 'operation_department_id', 'advertising_rows')
            ->chunkById(200, function ($reports) use ($record) {
                foreach ($reports as $report) {
                    $rows = json_decode($report->getRawOriginal('advertising_rows'), true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
                    foreach ($rows ?? [] as $row) {
                        $record($row['account_number'] ?? '', $row['agency'] ?? '', $row['account_name'] ?? '',
                            $row['media_source'] ?? '', $report->getRawOriginal('report_date'), $report->operation_department_id, null, 'shopify');
                    }
                }
            });

        FashionAdvertisingReport::query()->where('status', FashionAdvertisingReport::STATUS_APPROVED)
            ->whereIn('project_code', array_keys(OperationProjectCatalog::all()))
            ->whereHas('submitter.departments', fn ($q) => $q->whereIn('admin_roles.id', $departmentIds))
            ->select('id', 'report_date', 'submitter_id', 'project_code')
            ->with(['adSpendEntries' => fn ($q) => $q->select('id', 'fashion_advertising_report_id', 'account_number', 'agency', 'account_name', 'media')
                ->whereIn(DB::raw('TRIM(account_number)'), $byNumber->keys()->map(fn ($key) => (string) $key)->all())])
            ->chunkById(200, function ($reports) use ($record) {
                foreach ($reports as $report) {
                    foreach ($report->adSpendEntries as $entry) {
                        $record($entry->account_number, $entry->agency, $entry->account_name, $entry->media,
                            $report->getRawOriginal('report_date'), null, $report->submitter_id, $report->project_code);
                    }
                }
            });

        return $result;
    }

    /** A decision is keyed by account record, never by number alone. */
    public function assess(Collection $accounts, array $departmentIds): array
    {
        $history = $this->lookup($accounts, $departmentIds);
        $pairs = (new AssistantAdvertisingAccount)->getConnection()->table('assistant_advertising_agencies as a')
            ->join('assistant_advertising_media as m', 'm.id', '=', 'a.advertising_media_id')
            ->whereColumn('m.assistant_department_id', 'a.assistant_department_id')
            ->whereIn('a.assistant_department_id', $accounts->pluck('assistant_department_id')->unique())
            ->where('a.is_enabled', true)->where('m.is_enabled', true)
            ->get(['a.id', 'a.assistant_department_id', 'a.name', 'a.advertising_media_id', 'm.name as media'])
            ->groupBy(fn ($a) => $this->pairKey($a->assistant_department_id, $a->media, $a->name));

        // Similar numbers can veto an automatic change, never supply its evidence.
        $variants = [];
        foreach ($accounts as $account) {
            $number = trim($account->account_number);
            $key = AdvertisingAccountDirectory::key($number);
            if ($key !== '' && isset($history[$number])) {
                $variants[$account->assistant_department_id][$key][$number] = $history[$number]['media'];
            }
        }

        $results = [];
        foreach ($accounts as $account) {
            $number = trim($account->account_number);
            $rows = $history[$number] ?? null;
            if (! $rows) {
                $results[$account->id] = ['reason' => 'missing', 'history' => null, 'target' => null];
                continue;
            }
            $media = array_keys($rows['media']);
            $matches = $pairs->get($this->pairKey($account->assistant_department_id, $media[0], $account->agency));
            $target = $matches?->count() === 1 ? $matches->first() : null;
            $consistent = $target && mb_strtolower(trim($account->media)) === $media[0]
                && (int) $target->id === (int) $account->advertising_agency_id
                && (int) $target->advertising_media_id === (int) $account->advertising_media_id;
            $others = $variants[$account->assistant_department_id][AdvertisingAccountDirectory::key($number)] ?? [];
            unset($others[$number]);
            $conflicts = array_filter($others, fn ($values) => array_diff(array_keys($values), $media));
            $reason = match (true) {
                count($media) !== 1 || $media[0] === '' => 'conflict',
                ! empty($conflicts) => 'variant',
                ! empty($rows['identity_conflict'][$account->id]) => 'identity',
                ! $target => 'configuration',
                $consistent => null,
                ! $account->operation_department_id && ! $account->operator_user_id => 'manual',
                count($rows['matched_dates'][$account->id] ?? []) < 2 => 'insufficient',
                default => 'correctable',
            };
            $results[$account->id] = ['reason' => $reason, 'history' => $rows, 'variants' => $conflicts,
                'target' => $reason === 'correctable' ? $target : null];
        }

        return $results;
    }

    private function pairKey(int $department, string $media, string $agency): string
    {
        return serialize([$department, mb_strtolower(trim($media)), mb_strtolower(trim($agency))]);
    }
}
