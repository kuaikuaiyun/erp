<?php

namespace App\Portal\Services;

use App\Models\AdminUser;
use App\Models\Department;
use App\Models\Portal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class PortalAccessService
{
    public function accessiblePortalsFor(AdminUser $user): EloquentCollection
    {
        if (!$this->isActiveAccount($user)) {
            return new EloquentCollection();
        }

        $query = Portal::query()
            ->whereIn('status', [Portal::STATUS_ENABLED, Portal::STATUS_MAINTENANCE])
            ->with('menus')
            ->orderBy('name');

        if (!$user->isAdministrator()) {
            $this->withOrdinaryAccess($query, $user);
        }

        return $query->get();
    }

    public function canEnter(Portal $portal, AdminUser $user): bool
    {
        if (!$this->isActiveAccount($user) || $portal->isDisabled()) {
            return false;
        }

        if ($portal->isMaintenance()) {
            return $user->isAdministrator();
        }

        if (!$portal->isEnabled()) {
            return false;
        }

        if ($user->isAdministrator()) {
            return true;
        }

        return $this->withOrdinaryAccess(Portal::query()->whereKey($portal->getKey())->enabled(), $user)->exists();
    }

    private function withOrdinaryAccess(Builder $portals, AdminUser $user): Builder
    {
        $rootDepartmentIds = $this->authorizedRootDepartmentIds($user);
        $directDepartmentIds = $user->departments()->pluck((new Department())->getTable().'.id');
        $allowMemberGrant = (int) $user->status === AdminUser::STATUS_ACTIVE
            && $portals->getModel()->supportsMemberAuthorization();

        return $portals->where(function (Builder $scope) use ($rootDepartmentIds, $directDepartmentIds, $allowMemberGrant, $user): void {
            $scope->whereHas('departmentGrants', function (Builder $grants) use ($rootDepartmentIds, $directDepartmentIds): void {
                $grants->where(function (Builder $query) use ($rootDepartmentIds, $directDepartmentIds): void {
                    $query->whereIn('department_id', $directDepartmentIds)
                        ->orWhere(function (Builder $legacy) use ($rootDepartmentIds): void {
                            $legacy->where('includes_descendants', true)->whereIn('department_id', $rootDepartmentIds);
                        });
                });
            });

            if ($allowMemberGrant) {
                $scope->orWhere(function (Builder $members) use ($user): void {
                    $members->whereDoesntHave('departmentGrants')
                        ->whereHas('memberGrants', fn (Builder $grants) => $grants->where('user_id', $user->getKey()));
                });
            }
        });
    }

    public function isActiveAccount(AdminUser $user): bool
    {
        return !isset($user->status) || (int) $user->status === AdminUser::STATUS_ACTIVE;
    }

    /**
     * Converts every direct department membership into its first-level root.
     * A portal grant is always stored against that root department.
     */
    public function authorizedRootDepartmentIds(AdminUser $user): Collection
    {
        $departments = $user->departments()
            ->get(['id', 'parent_id']);

        return $departments
            ->map(fn (Department $department): int => $department->parent_id
                ? (int) $department->parent_id
                : (int) $department->getKey())
            ->unique()
            ->values();
    }
}

