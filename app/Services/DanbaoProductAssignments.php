<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\AikaipinProduct;
use App\Models\Department;
use App\Portal\Services\PortalDomainService;
use App\Portals\Aikaipin\AikaipinPortalAuthorizationService;
use App\Portals\Fashion\OperationProjectCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class DanbaoProductAssignments
{
    public static function applies(AikaipinProduct $product): bool
    {
        return in_array($product->source_platform, ['shopline', 'xshoppy'], true);
    }

    public static function libraryUrl(AikaipinProduct $product): string
    {
        $path = route('danbao-general.ai-product-reference.index', ['keyword' => $product->product_code], false);

        return app(PortalDomainService::class)->portalUrl('danbao-general', $path) ?? $path;
    }

    public static function managedIds(AdminUser $actor, ?Collection $ids = null): Collection
    {
        $ids ??= OperationProjectCatalog::departmentIds('danbao-general');
        if ($actor->isAdministrator()) {
            return $ids;
        }

        return $actor->departments()->whereIn('admin_roles.id', $ids)
            ->wherePivot('position', Department::POSITION_MANAGER)->pluck('admin_roles.id');
    }

    public static function assignableIds(AdminUser $actor): Collection
    {
        $ids = OperationProjectCatalog::departmentIds('danbao-general');
        $managed = self::managedIds($actor, $ids);
        if ($actor->isAdministrator()) return $managed;

        $leaders = $actor->getConnection()->table('danbao_product_leaders')
            ->where('user_id', $actor->getKey())->select('department_id');
        $led = $actor->departments()->whereIn('admin_roles.id', $ids)
            ->whereIn('admin_roles.id', $leaders)
            ->wherePivotIn('position', [Department::POSITION_MEMBER, Department::POSITION_DEPUTY])
            ->pluck('admin_roles.id');

        return $managed->merge($led)->unique()->values();
    }

    public static function visibleProducts(AdminUser $viewer): Builder
    {
        $products = AikaipinProduct::query()->where('is_published', true)
            ->whereIn('source_platform', ['shopline', 'xshoppy']);
        $ids = OperationProjectCatalog::departmentIds('danbao-general');
        if (self::managedIds($viewer, $ids)->isNotEmpty()
            || app(AikaipinPortalAuthorizationService::class)->canManageProductLibrary($viewer)) {
            return $products;
        }

        $departments = $viewer->departments()
            ->whereIn('admin_roles.id', $ids)
            ->wherePivotIn('position', [Department::POSITION_MEMBER, Department::POSITION_DEPUTY])
            ->pluck('admin_roles.id');

        if ($departments->isNotEmpty() && $viewer->getConnection()->table('danbao_product_leaders')
            ->where('user_id', $viewer->getKey())->whereIn('department_id', $departments)->exists()) {
            return $products;
        }

        return $products->whereIn('id', function ($query) use ($viewer, $departments) {
            $query->select('product_id')->from('danbao_product_assignments')
                ->where('user_id', $viewer->getKey())->whereIn('department_id', $departments);
        });
    }

    public static function assignedIds(AikaipinProduct $product, int $departmentId): \Illuminate\Database\Query\Builder
    {
        return $product->getConnection()->table('danbao_product_assignments')
            ->where('product_id', $product->getKey())->where('department_id', $departmentId)
            ->select('user_id');
    }

    private static function teamMembers(Collection $ids): Collection
    {
        $pivot = config('admin.database.role_users_table', 'admin_role_users');
        $scope = fn ($q) => $q->whereIn('admin_roles.id', $ids)
            ->whereIn($pivot.'.position', [Department::POSITION_MEMBER, Department::POSITION_DEPUTY]);
        return AdminUser::query()->select(['id', 'name', 'username'])->where('status', AdminUser::STATUS_ACTIVE)
            ->where(fn ($q) => $q->whereNull('employment_status')->orWhere('employment_status', '!=', 'resigned'))
            ->whereHas('departments', $scope)->with(['departments' => $scope])
            ->orderBy('name')->orderBy('username')->get();
    }

    public static function leaderCandidates(AdminUser $actor, int $departmentId): Collection
    {
        abort_unless(self::managedIds($actor)->contains($departmentId), 403);
        $leaders = $actor->getConnection()->table('danbao_product_leaders')
            ->where('department_id', $departmentId)->pluck('user_id')->flip();

        return self::teamMembers(collect([$departmentId]))->map(fn ($user) => [
            'id' => $user->id, 'name' => $user->name, 'username' => $user->username,
            'leader' => $leaders->has($user->id),
        ])->sortByDesc('leader')->values();
    }

    public static function setLeader(AdminUser $actor, int $departmentId, int $userId, bool $enabled): void
    {
        $candidate = self::leaderCandidates($actor, $departmentId)->firstWhere('id', $userId);
        abort_unless($candidate, 403);
        $table = $actor->getConnection()->table('danbao_product_leaders');
        $key = ['department_id' => $departmentId, 'user_id' => $userId];
        if ($enabled) {
            $table->updateOrInsert($key, ['assigned_by' => $actor->id, 'created_at' => now()]);
        } else {
            $table->where($key)->delete();
        }
    }

    public static function members(AikaipinProduct $product, AdminUser $actor, bool $forPush = false): Collection
    {
        $ids = $forPush ? self::managedIds($actor) : self::assignableIds($actor);

        return self::membersIn($product, $actor, $ids);
    }

    private static function membersIn(AikaipinProduct $product, AdminUser $actor, Collection $ids): Collection
    {
        abort_unless(self::applies($product) && $product->is_published, 404);
        abort_unless($actor->isAdministrator() || $ids->isNotEmpty(), 403);
        $assigned = $product->getConnection()->table('danbao_product_assignments')
            ->where('product_id', $product->getKey())->whereIn('department_id', $ids)
            ->get(['user_id', 'department_id'])->groupBy('user_id');

        return self::teamMembers($ids)
            ->reject(fn ($member) => $member->is($actor))
            ->map(function ($member) use ($assigned) {
                $grants = $assigned->get($member->id, collect())->pluck('department_id');
                $department = $member->departments->first(fn ($dept) => $grants->contains($dept->id));
                $isAssigned = $department !== null;
                $department ??= $member->departments->first();

                return [
                    'id' => (int) $member->id, 'name' => $member->name ?: $member->username,
                    'username' => $member->username, 'department_id' => (int) $department->id,
                    'department_name' => $department->name, 'assigned' => $isAssigned,
                ];
            })->values();
    }

    public static function save(AikaipinProduct $product, AdminUser $actor, array $memberIds): void
    {
        $product->getConnection()->transaction(function () use ($product, $actor, $memberIds) {
            $locked = AikaipinProduct::query()->lockForUpdate()->findOrFail($product->getKey());
            $ids = self::assignableIds($actor);
            $members = self::membersIn($locked, $actor, $ids)->keyBy('id');
            if (array_diff($memberIds, $members->keys()->all())) {
                throw ValidationException::withMessages(['member_ids' => '请选择当前管理组内的有效成员。']);
            }

            $table = $product->getConnection()->table('danbao_product_assignments');
            (clone $table)->where('product_id', $product->id)
                ->whereIn('department_id', $ids)
                ->where('user_id', '!=', $actor->getKey())
                ->whereNotIn('user_id', $memberIds)->delete();
            foreach ($members->only($memberIds) as $member) {
                if (!$member['assigned']) {
                    $table->insert([
                        'product_id' => $product->id, 'department_id' => $member['department_id'],
                        'user_id' => $member['id'], 'assigned_by' => $actor->id, 'created_at' => now(),
                    ]);
                }
            }
        });
    }
}
