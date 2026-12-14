<?php

namespace App\Portals\Assistant;

use App\Models\AdminUser;
use App\Models\Department;
use App\Models\FashionAdvertisingReport;
use App\Models\LegacyOperationPerformance;
use App\Portals\Fashion\OperationProjectCatalog;
use Illuminate\Support\Collection;

class LegacyAdvertisingSpendRowsService
{
    /**
     * @param list<int> $departmentIds
     * @param Collection<int,FashionAdvertisingReport> $approvedReports
     * @return Collection<int,array<string,mixed>>
     */
    public function rows(string $dateFrom, string $dateTo, array $departmentIds, Collection $approvedReports): Collection
    {
        if ($departmentIds === []) return collect();

        $departmentNames = Department::business()->whereIn('id', $departmentIds)->pluck('name')->filter()->values();
        $visibleUsers = AdminUser::query()->whereHas('departments', fn ($query) => $query->whereIn('admin_roles.id', $departmentIds))
            ->get(['id', 'username', 'name']);
        $visibleUserIds = $visibleUsers->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $visibleUsernames = $visibleUsers->pluck('username')->filter()->map(fn ($name): string => mb_strtolower(trim((string) $name)))->all();

        $formalKeys = $approvedReports->flatMap(function (FashionAdvertisingReport $report): array {
            $date = $report->report_date->format('Y-m-d');
            return array_filter([
                $report->submitter_id ? 'id:'.(int) $report->submitter_id.'|'.$date : null,
                trim((string) $report->submitter_name) !== '' ? 'name:'.$this->normalize((string) $report->submitter_name).'|'.$date : null,
            ]);
        })->flip();

        return LegacyOperationPerformance::query()
            ->where('project_code', 'danbao-general')
            ->whereBetween('work_date', [$dateFrom, $dateTo])
            ->where('ad_spend_usd', '>', 0)
            ->orderBy('work_date')->orderBy('id')->get()
            ->filter(function (LegacyOperationPerformance $row) use ($visibleUserIds, $visibleUsernames, $departmentNames): bool {
                if ($row->admin_user_id && in_array((int) $row->admin_user_id, $visibleUserIds, true)) return true;
                if (in_array(mb_strtolower(trim((string) $row->submitter_username)), $visibleUsernames, true)) return true;
                if ($departmentNames->contains(fn (string $name): bool => str_contains($name, '单包百货运营部门'))) return true;
                $team = trim((string) $row->team_name);
                if (str_contains($team, '二部单包百货')) {
                    return $departmentNames->contains(fn (string $name): bool => str_contains($name, '深圳二部'));
                }
                if (str_contains($team, '四部单包百货')) {
                    return $departmentNames->contains(fn (string $name): bool => str_contains($name, '深圳四部'));
                }
                if (str_contains($team, '西安单包百货')) {
                    return $departmentNames->contains(fn (string $name): bool => str_contains($name, '西安'));
                }
                return $departmentNames->contains(fn (string $name): bool => trim($name) === trim((string) $row->department_name));
            })
            ->reject(function (LegacyOperationPerformance $row) use ($formalKeys): bool {
                $date = $row->work_date->format('Y-m-d');
                $keys = array_filter([
                    $row->admin_user_id ? 'id:'.(int) $row->admin_user_id.'|'.$date : null,
                    trim((string) $row->employee_name) !== '' ? 'name:'.$this->normalize((string) $row->employee_name).'|'.$date : null,
                    trim((string) $row->submitter_username) !== '' ? 'name:'.$this->normalize((string) $row->submitter_username).'|'.$date : null,
                ]);
                return collect($keys)->contains(fn (string $key): bool => $formalKeys->has($key));
            })
            ->map(function (LegacyOperationPerformance $row): array {
                $spend = (float) $row->ad_spend_usd;
                return [
                    'project' => 'danbao-general',
                    'project_label' => OperationProjectCatalog::shortName('danbao-general').'项目',
                    'date' => $row->work_date->format('Y-m-d'),
                    'agency' => '历史导入',
                    'media' => trim((string) $row->channel) ?: '其他',
                    'account_name' => trim((string) $row->store_reference),
                    'account_number' => '',
                    'timezone' => '',
                    'book_spend' => $spend,
                    'settlement_coefficient' => 0.0,
                    'handling_fee' => 0.0,
                    'actual_spend' => $spend,
                    'screenshot' => '',
                    'report_id' => -(int) $row->getKey(),
                    'operator_user_id' => (int) ($row->admin_user_id ?? 0),
                    'operator_name' => trim((string) $row->employee_name) ?: trim((string) $row->submitter_username) ?: '历史账号',
                    'entry_id' => null,
                    'assistant_domain_store_id' => null,
                ];
            })->values();
    }

    private function normalize(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/[\p{Z}\s\p{Cf}\p{Cc}]+/u', ' ', $value) ?? $value));
    }
}
