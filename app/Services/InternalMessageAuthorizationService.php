<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\Department;

class InternalMessageAuthorizationService
{
    private const ENTRY_REVIEW_ROOT_SLUG = 'dept-000015';

    public function canSend(AdminUser $user): bool
    {
        if ($user->isAdministrator()) {
            return true;
        }

        $departments = Department::business()->get(['id', 'parent_id', 'slug']);
        $root = $departments->firstWhere('slug', self::ENTRY_REVIEW_ROOT_SLUG);
        if (! $root) {
            return false;
        }

        $departmentIds = [(int) $root->getKey()];
        do {
            $previousCount = count($departmentIds);
            $departmentIds = $departments
                ->filter(fn (Department $department): bool => in_array((int) $department->parent_id, $departmentIds, true))
                ->pluck('id')->map(fn ($id): int => (int) $id)
                ->merge($departmentIds)->unique()->values()->all();
        } while (count($departmentIds) > $previousCount);

        return $user->departments()->whereIn('id', $departmentIds)->exists();
    }
}
