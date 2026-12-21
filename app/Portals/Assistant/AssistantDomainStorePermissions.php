<?php

namespace App\Portals\Assistant;

use App\Models\AdminUser;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AssistantDomainStorePermissions
{
    public const ACTIONS = ['create', 'import', 'export', 'edit', 'maintain_operations', 'delete'];

    public function __construct(private readonly AssistantPortalAuthorizationService $authorization) {}

    /** @return array<string, bool> */
    public function forUser(AdminUser $user): array
    {
        if ($this->authorization->canManageAllDomainStores($user)) {
            return array_fill_keys(self::ACTIONS, true);
        }

        $department = $this->authorization->assistantChildDepartmentFor($user);
        if ($department === null) {
            return array_fill_keys(self::ACTIONS, false);
        }

        return self::values($this->query()->where('department_id', $department->getKey())->first());
    }

    public function ensureAllowed(AdminUser $user, string $action): void
    {
        abort_unless($this->forUser($user)[$action] ?? false, 403, __('assistant.domain_stores.operation_permissions.denied'));
    }

    /** @return array<int, array<string, bool>> */
    public function forConfiguration(AdminUser $user): array
    {
        abort_unless($this->authorization->canManageAllDomainStores($user), 403);

        return $this->query()->get()->mapWithKeys(fn (object $row): array => [
            (int) $row->department_id => self::values($row),
        ])->all();
    }

    /** @param array<string, mixed> $permissions */
    public function save(AdminUser $user, int $departmentId, array $permissions): void
    {
        abort_unless($this->authorization->canManageAllDomainStores($user), 403);
        abort_unless($this->authorization->assistantChildDepartments()->contains('id', $departmentId), 404);

        $this->query()->upsert([[
            'department_id' => $departmentId,
            ...self::values((object) $permissions),
            'updated_by' => $user->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ]], ['department_id'], [...self::ACTIONS, 'updated_by', 'updated_at']);
    }

    /** @return array<string, bool> */
    public static function values(?object $row = null): array
    {
        $values = [];
        foreach (self::ACTIONS as $action) {
            $values[$action] = (bool) ($row?->{$action} ?? ($action !== 'maintain_operations'));
        }

        return $values;
    }

    private function query(): Builder
    {
        return DB::connection(config('admin.database.connection') ?: config('database.default'))
            ->table('assistant_store_department_permissions');
    }
}
