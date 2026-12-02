<?php

namespace App\Portals\AssetManager;

use App\Models\AdminUser;
use App\Models\FashionAdvertisingReport;
use App\Models\OperationReport;
use App\Portals\Fashion\OperationProjectCatalog;
use Illuminate\Support\Carbon;

class ReminderAdvertisingService
{
    private function departmentIds(object $rule): array
    {
        return array_map('intval', json_decode($rule->department_ids ?? 'null', true) ?: [$rule->department_id]);
    }

    public function summary(array $rules, Carbon $reminderDate): array
    {
        $reminderDate = $reminderDate->copy()->setTimezone('Asia/Shanghai');
        $reminderDay = $reminderDate->toDateString();
        $reportDay = $reminderDate->subDay()->toDateString();

        $departmentIds = [];
        foreach ($rules as $rule) {
            if ($reminderDay >= $rule->starts_on) {
                array_push($departmentIds, ...$this->departmentIds($rule));
            }
        }
        $departmentIds = array_values(array_unique($departmentIds));
        $departmentColumn = config('admin.database.roles_table').'.id';
        $selectedDepartments = fn ($query) => $query->whereIn($departmentColumn, $departmentIds);
        $members = AdminUser::query()->with(['departments' => $selectedDepartments])
            ->where('status', AdminUser::STATUS_ACTIVE)
            ->where('employment_status', 'employed')
            ->whereHas('departments', $selectedDepartments)
            ->where(fn ($query) => $query->whereNull('hired_at')->orWhereDate('hired_at', '<=', $reportDay))
            ->where(fn ($query) => $query->whereNull('resigned_at')->orWhereDate('resigned_at', '>', $reportDay))
            ->orderBy('id')->get(['id', 'name', 'username']);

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
