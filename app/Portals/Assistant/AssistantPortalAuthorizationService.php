<?php

namespace App\Portals\Assistant;

use App\Models\AdminUser;
use App\Models\Department;
use App\Models\Portal;
use App\Portal\Services\PortalAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AssistantPortalAuthorizationService
{
    public const PORTAL_CODE = 'zhuli';

    public const EDITOR_DEPARTMENT_CODE = 'dept-000004';

    public function __construct(private readonly PortalAccessService $portalAccess)
    {
    }

    public function assertAssistantPortal(Portal $portal): void
    {
        abort_unless($portal->code === self::PORTAL_CODE, 404);
    }

    public static function canPreviewDomainStores(AdminUser $user): bool
    {
        return (int) $user->getKey() === 1;
    }

    public function canManage(AdminUser $user): bool
    {
        if ($user->isAdministrator()) {
            return true;
        }

        $departmentId = $this->editorDepartmentId();

        return $departmentId !== null
            && $this->portalAccess->authorizedRootDepartmentIds($user)->contains($departmentId);
    }

    public function ensureCanManage(AdminUser $user): void
    {
        abort_unless($this->canManage($user), 403);
    }

    public function isAssistantDepartmentMember(AdminUser $user): bool
    {
        if ($user->isAdministrator()) {
            return true;
        }

        $departmentId = $this->editorDepartmentId();

        return $departmentId !== null
            && $user->departments()
                ->where(function ($query) use ($departmentId): void {
                    $query->whereKey($departmentId)
                        ->orWhere('parent_id', $departmentId);
                })
                ->exists();
    }

    /**
     * System administrators and the Assistant primary department's manager or
     * deputy manager can manage every record, including records that are
     * temporarily not shared with any child department.
     */
    public function canManageAllDomainStores(AdminUser $user): bool
    {
        if ($user->isAdministrator()) {
            return true;
        }

        $departmentId = $this->editorDepartmentId();

        // A management position in a child department does not grant full access.
        return $departmentId !== null
            && $user->departments()
                ->whereKey($departmentId)
                ->wherePivotIn('position', [
                    Department::POSITION_MANAGER,
                    Department::POSITION_DEPUTY,
                ])
                ->exists();
    }

    /**
     * Every active Assistant department member may assign the real store owner.
     * This permission never expands the records visible to that member.
     */
    public function canAssignStoreOwners(AdminUser $user): bool
    {
        return $this->isAssistantDepartmentMember($user);
    }

    /**
     * A non-manager Assistant account may operate records only through exactly
     * one direct child department under the Assistant primary department.
     */
    public function assistantChildDepartmentFor(AdminUser $user): ?Department
    {
        if ($user->isAdministrator()) {
            return null;
        }

        $departmentId = $this->editorDepartmentId();

        if ($departmentId === null) {
            return null;
        }

        $departments = $user->departments()
            ->where('parent_id', $departmentId)
            ->orderBy('sort')
            ->orderBy('name')
            ->get();

        return $departments->count() === 1 ? $departments->first() : null;
    }

    /** @return Collection<int, Department> */
    public function assistantChildDepartmentsFor(AdminUser $user): Collection
    {
        if ($user->isAdministrator()) {
            return collect();
        }

        $departmentId = $this->editorDepartmentId();

        if ($departmentId === null) {
            return collect();
        }

        return $user->departments()
            ->where('parent_id', $departmentId)
            ->orderBy('sort')
            ->orderBy('name')
            ->get();
    }

    public function canManageDomainStores(AdminUser $user): bool
    {
        return $this->canManageAllDomainStores($user)
            || ($this->canManage($user) && $this->assistantChildDepartmentFor($user) !== null);
    }

    /**
     * Shopify analytics is view-only, but it is still limited to Assistant
     * members so other portal-authorized departments cannot see its data.
     */
    public function canViewShopifyAnalytics(AdminUser $user): bool
    {
        return $user->isAdministrator() || $this->isAssistantDepartmentMember($user);
    }

    public function ensureCanViewShopifyAnalytics(AdminUser $user): void
    {
        abort_unless($this->canViewShopifyAnalytics($user), 403);
    }

    /** The shared reminder endpoint also accepts Shopify analytics forms, which have no project code. */
    public function ensureCanAccessStoreAnalytics(Portal $portal, AdminUser $user, ?array $project): void
    {
        $this->assertAssistantPortal($portal);
        $this->ensureCanViewShopifyAnalytics($user);

        // portalContext filters menus by the user's grants. Direct exports and requests
        // without a query string must still match the correct project's enabled menu.
        $menuCode = $project === null
            ? 'assistant_shopify_analytics'
            : 'assistant_'.str_replace('-', '_', $project['route']).'_store_analytics';
        abort_unless($user->isAdministrator() || $portal->menus->contains(
            fn ($menu) => $menu->is_enabled && $menu->code === $menuCode
        ), 403);
    }

    /**
     * Apply the exact existing Assistant record-isolation rule before any
     * analytics filtering, aggregation, pagination, or refresh operation.
     *
     * @param Builder<\App\Models\AssistantDomainStore> $query
     * @return Builder<\App\Models\AssistantDomainStore>
     */
    public function scopeDomainStores(Builder $query, AdminUser $user): Builder
    {
        if ($this->canManageAllDomainStores($user)) {
            return $query;
        }

        $childDepartment = $this->assistantChildDepartmentFor($user);
        if ($childDepartment === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('authorizedDepartments', function (Builder $access) use ($childDepartment): void {
            $access->whereKey($childDepartment->getKey());
        });
    }

    public function ensureCanManageDomainStores(AdminUser $user): void
    {
        abort_unless($this->canManageDomainStores($user), 403);
    }

    /** @return Collection<int, Department> */
    public function assistantChildDepartments(): Collection
    {
        $departmentId = $this->editorDepartmentId();

        if ($departmentId === null) {
            return collect();
        }

        return Department::business()
            ->where('parent_id', $departmentId)
            ->orderBy('sort')
            ->orderBy('name')
            ->get();
    }

    public function canManageQuickOptions(AdminUser $user): bool
    {
        return $this->canManageAllDomainStores($user);
    }

    public function ensureCanManageQuickOptions(AdminUser $user): void
    {
        abort_unless($this->canManageQuickOptions($user), 403);
    }

    public function canSyncEmailPurchases(AdminUser $user): bool
    {
        if ($this->canManageAllDomainStores($user)) {
            return true;
        }

        $department = $this->assistantChildDepartmentFor($user);

        return in_array($department?->pivot?->position, [
            Department::POSITION_MANAGER,
            Department::POSITION_DEPUTY,
        ], true);
    }

    private function editorDepartmentId(): ?int
    {
        $departmentId = Department::business()
            ->where('slug', self::EDITOR_DEPARTMENT_CODE)
            ->whereNull('parent_id')
            ->value('id');

        return $departmentId === null ? null : (int) $departmentId;
    }
}
