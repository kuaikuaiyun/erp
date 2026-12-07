<?php

namespace App\Portals\AssetManager;

use App\Models\AdminUser;
use App\Models\FashionAdvertisingReport;
use App\Models\OperationReport;
use App\Portals\Fashion\OperationProjectCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class ReminderAdvertisingService
{
    private function departmentIds(object $rule): array
    {
        return array_map('intval', json_decode($rule->department_ids ?? 'null', true) ?: [$rule->department_id]);
    }

    public function membersInDepartments(array $departmentIds): Builder
    {
        $departmentColumn = config('admin.database.roles_table').'.id';
        $selectedDepartments = fn ($query) => $query->whereIn($departmentColumn, $departmentIds);

        return AdminUser::query()->with(['departments' => $selectedDepartments])
            ->where('status', AdminUser::STATUS_ACTIVE)
            ->where('employment_status', 'employed')
            ->whereHas('departments', $selectedDepartments);
    }

    public function summary(array $rules, Carbon $reminderDate): array
    {
        $reminderDate = $reminderDate->copy()->setTimezone('Asia/Shanghai');
        $reminderDay = $reminderDate->toDateString();
        $reportDay = $reminderDate->subDay()->toDateString();

        $exemptByDepartment = [];
        foreach ($rules as $rule) {
            if ($reminderDay < $rule->starts_on) {
                continue;
            }
            $exemptions = array_fill_keys(json_decode($rule->exempt_user_ids ?? '[]', true) ?? [], true);
            foreach ($this->departmentIds($rule) as $departmentId) {
                $exemptByDepartment[$departmentId] = isset($exemptByDepartment[$departmentId])
                    ? array_intersect_key($exemptByDepartment[$departmentId], $exemptions)
                    : $exemptions;
            }
        }
        $members = $this->membersInDepartments(array_keys($exemptByDepartment))
            ->where(fn ($query) => $query->whereNull('hired_at')->orWhereDate('hired_at', '<=', $reportDay))
            ->where(fn ($query) => $query->whereNull('resigned_at')->orWhereDate('resigned_at', '>', $reportDay))
            ->orderBy('id')->get(['id', 'name', 'username'])
            ->filter(function (AdminUser $member) use ($exemptByDepartment): bool {
                $departments = $member->departments
                    ->reject(fn ($department) => isset($exemptByDepartment[$department->id][$member->id]));
                $member->setRelation('departments', $departments);

                return $departments->isNotEmpty();
            });

        $submitted = [];
        foreach ($members->pluck('id')->chunk(500) as $memberIds) {
            $sources = [
                [OperationReport::query(), 'operator_user_id'],
                [FashionAdvertisingReport::query()->whereIn('project_code', array_keys(OperationProjectCatalog::all())), 'submitter_id'],
            ];
            foreach ($sources as [$query, $owner]) {
                $owners = $query->whereIn($owner, $memberIds)
                    ->where('report_date', '>=', $reportDay)
                    ->where('report_date', '<', $reminderDay)
                    ->whereIn('status', ['pending', 'approved', 'rejected'])
                    ->distinct()->pluck($owner);
                foreach ($owners as $id) {
                    $submitted[(int) $id] = true;
                }
            }
        }

        $missing = $members->reject(fn ($member) => isset($submitted[(int) $member->id]));
        $departments = [];
        foreach ($missing as $member) {
            foreach ($member->departments as $department) {
                $departments[$department->id][] = [
                    'id' => (int) $member->id,
                    'name' => $member->name ?: $member->username,
                    'department_id' => (int) $department->id,
                ];
            }
        }
        ksort($departments);

        return ['date' => $reportDay, 'count' => $missing->count(), 'departments' => $departments];
    }
}
