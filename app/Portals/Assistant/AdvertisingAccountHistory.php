<?php

namespace App\Portals\Assistant;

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
        $byNumber = $accounts->toBase()->keyBy(fn ($account) => trim((string) $account->account_number))->except('');
        if ($byNumber->isEmpty() || ! $departmentIds) return [];

        $result = [];
        $record = function ($number, $agency, $name, $media, $date, $operationId, $submitterId) use ($byNumber, &$result) {
            $number = trim((string) $number);
            $account = $byNumber->get($number);
            if (! $account) return;
            $medium = trim((string) $media);
            $result[$number]['media'][mb_strtolower($medium)] = $medium;
            $result[$number]['latest'] = max($result[$number]['latest'] ?? '', $date);
            $result[$number]['count'] = ($result[$number]['count'] ?? 0) + 1;

            // Only historical backfills retain ownership fields. Manual entries are read-only here.
            $sameOwner = $operationId !== null
                ? (int) $account->operation_department_id === (int) $operationId && $operationId > 0
                : (int) $account->operator_user_id === (int) $submitterId && $submitterId > 0;
            if ($sameOwner && trim((string) $name) !== '' && trim($account->account_name) === trim($name)
                && mb_strtolower(trim($account->agency)) === mb_strtolower(trim((string) $agency))) {
                $result[$number]['matched'] = true;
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
                            $row['media_source'] ?? '', $report->getRawOriginal('report_date'), $report->operation_department_id, null);
                    }
                }
            });

        FashionAdvertisingReport::query()->where('status', FashionAdvertisingReport::STATUS_APPROVED)
            ->whereIn('project_code', array_keys(OperationProjectCatalog::all()))
            ->whereHas('submitter.departments', fn ($q) => $q->whereIn('admin_roles.id', $departmentIds))
            ->select('id', 'report_date', 'submitter_id')
            ->with(['adSpendEntries' => fn ($q) => $q->select('id', 'fashion_advertising_report_id', 'account_number', 'agency', 'account_name', 'media')
                ->whereIn(DB::raw('TRIM(account_number)'), $byNumber->keys()->map(fn ($key) => (string) $key)->all())])
            ->chunkById(200, function ($reports) use ($record) {
                foreach ($reports as $report) {
                    foreach ($report->adSpendEntries as $entry) {
                        $record($entry->account_number, $entry->agency, $entry->account_name, $entry->media,
                            $report->getRawOriginal('report_date'), null, $report->submitter_id);
                    }
                }
            });

        return $result;
    }
}
