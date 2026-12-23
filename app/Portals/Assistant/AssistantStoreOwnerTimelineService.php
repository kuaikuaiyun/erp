<?php

namespace App\Portals\Assistant;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\AssistantDomainStoreOwnerHistory;
use App\Models\Department;
use App\Models\LogisticsOrder;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class AssistantStoreOwnerTimelineService
{
    public function __construct(private readonly AssistantStoreOrderAlertService $orderAlerts) {}

    /**
     * Create the one-time baseline from the store's current selected owner.
     * Existing orders are deliberately left untouched here; the initializer
     * command performs that explicit legacy migration.
     */
    public function ensureBaseline(AssistantDomainStore $store, ?AdminUser $actor = null, ?CarbonInterface $from = null, ?CarbonInterface $fallback = null): AssistantDomainStoreOwnerHistory
    {
        $existing = AssistantDomainStoreOwnerHistory::query()
            ->where('assistant_domain_store_id', $store->getKey())
            ->orderBy('effective_from')
            ->first();

        if ($existing) return $existing;

        return $store->getConnection()->transaction(function () use ($store, $actor, $from, $fallback) {
            // Initial orders and edits can reach an empty timeline concurrently.
            $locked = AssistantDomainStore::query()->lockForUpdate()->findOrFail($store->getKey());

            return OwnerTimelineGuard::locked($locked)->first()
                ?? $this->createBaseline($locked, $actor, $from, $fallback);
        });
    }

    private function createBaseline(AssistantDomainStore $store, ?AdminUser $actor, ?CarbonInterface $from, ?CarbonInterface $fallback): AssistantDomainStoreOwnerHistory
    {
        $owner = $this->ownerForStore($store);
        $firstOrderAt = LogisticsOrder::query()
            ->where('assistant_domain_store_id', $store->getKey())
            ->min('order_created_at');
        $effectiveFrom = $from ?: ($firstOrderAt ? Carbon::parse($firstOrderAt) : ($fallback ?? now()));

        return AssistantDomainStoreOwnerHistory::query()->create([
            'assistant_domain_store_id' => $store->getKey(),
            'owner_user_id' => $owner?->getKey(),
            'owner_name_snapshot' => $this->userName($owner),
            'operation_department_id' => $store->owner_operation_department_id,
            'operation_department_name_snapshot' => $this->operationDepartmentName($store->owner_operation_department_id),
            'event' => AssistantDomainStoreOwnerHistory::EVENT_BASELINE,
            'effective_from' => $effectiveFrom,
            'actor_id' => $actor?->getKey(),
            'actor_name_snapshot' => $this->userName($actor),
        ]);
    }

    public function assign(AssistantDomainStore $store, ?AdminUser $newOwner, ?Department $operationDepartment, CarbonInterface $effectiveAt, ?AdminUser $actor = null, bool $appendOnly = false): bool
    {
        return $store->getConnection()->transaction(function () use ($store, $newOwner, $operationDepartment, $effectiveAt, $actor, $appendOnly) {
            $locked = AssistantDomainStore::query()->lockForUpdate()->findOrFail($store->getKey());
            if ((int) $locked->owner_user_id !== (int) $store->owner_user_id
                || (int) $locked->owner_operation_department_id !== (int) $store->owner_operation_department_id) {
                throw ValidationException::withMessages(['owner_effective_at' => __('assistant.operations.stale')]);
            }

            return $this->assignLocked($store, $newOwner, $operationDepartment, $effectiveAt, $actor, $appendOnly);
        });
    }

    private function assignLocked(AssistantDomainStore $store, ?AdminUser $newOwner, ?Department $operationDepartment, CarbonInterface $effectiveAt, ?AdminUser $actor, bool $appendOnly): bool
    {
        $effectiveAt = Carbon::instance($effectiveAt)->utc()->startOfSecond();
        $histories = OwnerTimelineGuard::locked($store);
        if ($histories->isEmpty()) {
            $histories->push($this->createBaseline($store, $actor, null, $store->created_at));
        }
        OwnerTimelineGuard::check($store, $histories);
        // Daily edits can only start a new period, even if the operations table
        // has not yet been initialized or the old ownership timeline is newer.
        if ($appendOnly) {
            OwnerTimelineGuard::checkAppend($store, OwnerTimelineGuard::latest($histories), $effectiveAt);
        }
        if ($histories->contains(fn ($history) => $history->effective_from->equalTo($effectiveAt))) {
            throw ValidationException::withMessages([
                'owner_effective_at' => __('assistant.domain_stores.validation.owner_effective_at_duplicate', [
                    'store' => $store->shop_name ?: $store->getKey(),
                ]),
            ]);
        }

        $active = $histories->last(static fn (AssistantDomainStoreOwnerHistory $history): bool =>
            $history->effective_from->lessThanOrEqualTo($effectiveAt)
            && ($history->effective_to === null || $history->effective_to->greaterThan($effectiveAt))
        );

        $newOwnerId = $newOwner?->getKey();
        $newOperationDepartmentId = $operationDepartment?->getKey();
        if (
            $active !== null
            && (int) ($active->owner_user_id ?? 0) === (int) ($newOwnerId ?? 0)
            && (int) ($active->operation_department_id ?? 0) === (int) ($newOperationDepartmentId ?? 0)
        ) return false;

        $next = $histories->first(static fn (AssistantDomainStoreOwnerHistory $history): bool =>
            $history->effective_from->greaterThan($effectiveAt)
            && (!$history->effective_to || $history->effective_to->gt($history->effective_from))
        );
        $active?->update(['effective_to' => $effectiveAt]);
        AssistantDomainStoreOwnerHistory::query()->create([
            'assistant_domain_store_id' => $store->getKey(),
            'owner_user_id' => $newOwnerId,
            'owner_name_snapshot' => $this->userName($newOwner),
            'operation_department_id' => $newOperationDepartmentId,
            'operation_department_name_snapshot' => $operationDepartment?->name,
            'event' => match (true) {
                $newOwner === null => AssistantDomainStoreOwnerHistory::EVENT_CLEARED,
                $active === null => AssistantDomainStoreOwnerHistory::EVENT_ASSIGNED,
                default => AssistantDomainStoreOwnerHistory::EVENT_TRANSFERRED,
            },
            'effective_from' => $effectiveAt,
            'effective_to' => $next?->effective_from,
            'actor_id' => $actor?->getKey(),
            'actor_name_snapshot' => $this->userName($actor),
        ]);

        $this->refreshSnapshots($store, $effectiveAt, $next?->effective_from);
        $this->syncCurrentOwner($store);

        return true;
    }

    /**
     * Move one existing ownership-history boundary without changing its owner,
     * event, or audit actor. Adjacent ranges are kept contiguous and every
     * affected logistics-order snapshot is recalculated from the earliest
     * changed boundary.
     */
    public function reschedule(AssistantDomainStore $store, AssistantDomainStoreOwnerHistory $history, CarbonInterface $effectiveAt): void
    {
        if ((int) $history->assistant_domain_store_id !== (int) $store->getKey()) {
            throw new \InvalidArgumentException('该归属历史不属于当前店铺。');
        }

        $effectiveAt = Carbon::instance($effectiveAt)->utc();
        $previousEffectiveAt = Carbon::instance($history->effective_from)->utc();
        $exists = AssistantDomainStoreOwnerHistory::query()
            ->where('assistant_domain_store_id', $store->getKey())
            ->whereKey($history->getKey())
            ->lockForUpdate()
            ->exists();

        if (!$exists) {
            throw new \InvalidArgumentException('未找到该归属历史。');
        }

        // A historical effective time is intentionally free to move across
        // earlier/later records. Re-sort every range afterwards instead of
        // rejecting it because of its former neighbours.
        $history->forceFill([
            'effective_from' => $effectiveAt,
            'effective_to' => null,
        ])->save();

        $histories = AssistantDomainStoreOwnerHistory::query()
            ->where('assistant_domain_store_id', $store->getKey())
            ->orderBy('effective_from')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->values();

        foreach ($histories as $index => $item) {
            $next = $histories->get($index + 1);
            $effectiveTo = $next?->effective_from;

            if (($item->effective_to?->format('Y-m-d H:i:s.u') ?? null) !== ($effectiveTo?->format('Y-m-d H:i:s.u') ?? null)) {
                $item->forceFill(['effective_to' => $effectiveTo])->save();
            }
        }

        $this->refreshSnapshots($store, $previousEffectiveAt->lessThan($effectiveAt) ? $previousEffectiveAt : $effectiveAt);
        $this->syncCurrentOwner($store);
    }

    private function syncCurrentOwner(AssistantDomainStore $store): void
    {
        $current = $this->resolveAt($store, now());
        $store->forceFill([
            'owner_user_id' => $current['owner_user_id'],
            'owner_operation_department_id' => $current['operation_department_id'],
        ]);
        $store->unsetRelation('ownerUser');
        $store->unsetRelation('ownerOperationDepartment');
        $this->orderAlerts->clearForAssignedStore($store);
        $store->save();
    }

    /** @return array{owner_user_id:?int,owner_name:?string,operation_department_id:?int,operation_department_name:?string,effective_from:?CarbonInterface} */
    public function resolveAt(AssistantDomainStore $store, CarbonInterface|string|null $at, bool $useEndedAssignmentForStoppedStore = false): array
    {
        $hasOrderTime = $at !== null && $at !== '';
        $at = $at ? Carbon::parse($at)->utc() : now()->utc();
        $startedByOrderTime = AssistantDomainStoreOwnerHistory::query()
            ->where('assistant_domain_store_id', $store->getKey())
            ->where('effective_from', '<=', $at)
            ->orderByDesc('effective_from')
            ->orderByDesc('id');
        $history = (clone $startedByOrderTime)
            ->where(static fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>', $at))
            ->first();
        if ($history === null && $hasOrderTime && $useEndedAssignmentForStoppedStore
            && $store->shop_status === AssistantDomainStore::SHOP_STATUS_STOPPED) {
            $history = $startedByOrderTime->first();
        }

        return [
            'owner_user_id' => $history?->owner_user_id === null ? null : (int) $history->owner_user_id,
            'owner_name' => $history?->owner_name_snapshot,
            'operation_department_id' => $history?->operation_department_id === null ? null : (int) $history->operation_department_id,
            'operation_department_name' => $history?->operation_department_name_snapshot,
            'effective_from' => $history?->effective_from,
        ];
    }

    public function applySnapshotIfMissing(LogisticsOrder $order, ?AssistantDomainStore $store): void
    {
        if ($order->owner_assignment_resolved_at !== null) return;

        $isStopped = $store?->shop_status === AssistantDomainStore::SHOP_STATUS_STOPPED;
        if ($store !== null && !$isStopped) {
            $this->ensureBaseline($store);
        }

        $assignment = $store === null || ($isStopped && $order->order_created_at === null)
            ? ['owner_user_id' => null, 'owner_name' => null, 'effective_from' => null]
            : $this->resolveAt($store, $order->order_created_at, useEndedAssignmentForStoppedStore: $isStopped);
        $order->assigned_owner_user_id = $assignment['owner_user_id'];
        $order->assigned_owner_name = $assignment['owner_name'];
        $order->owner_assignment_effective_from = $assignment['effective_from'];
        $order->owner_assignment_resolved_at = now();
    }

    public function refreshSnapshots(AssistantDomainStore $store, ?CarbonInterface $from = null, ?CarbonInterface $until = null): int
    {
        // Read the same precedence as resolveAt() once instead of querying for
        // every order. A range's upper boundary remains exclusive.
        $histories = AssistantDomainStoreOwnerHistory::query()
            ->where('assistant_domain_store_id', $store->getKey())
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();
        $count = 0;
        LogisticsOrder::query()
            ->select(['id', 'order_created_at'])
            ->where('assistant_domain_store_id', $store->getKey())
            ->when($from, static fn ($query) => $query->where('order_created_at', '>=', $from))
            ->when($until, static fn ($query) => $query->where('order_created_at', '<', $until))
            ->orderBy('id')
            // 100 rows keep the parameter count below SQLite's legacy limit.
            ->chunkById(100, function ($orders) use ($store, $histories, &$count): void {
                $rows = [];
                foreach ($orders as $order) {
                    $at = $order->order_created_at ? Carbon::parse($order->order_created_at)->utc() : now()->utc();
                    $history = $histories->first(static fn (AssistantDomainStoreOwnerHistory $item): bool =>
                        $item->effective_from->lessThanOrEqualTo($at)
                        && ($item->effective_to === null || $item->effective_to->greaterThan($at))
                    );
                    $rows[] = [
                        'id' => (int) $order->getKey(),
                        'assigned_owner_user_id' => $history?->owner_user_id === null ? null : (int) $history->owner_user_id,
                        'assigned_owner_name' => $history?->owner_name_snapshot,
                        'owner_assignment_effective_from' => $history?->effective_from,
                    ];
                }
                $this->writeSnapshotBatch($store, $rows);
                $count += count($rows);
            });

        return $count;
    }

    /** @param list<array{id:int,assigned_owner_user_id:?int,assigned_owner_name:?string,owner_assignment_effective_from:?CarbonInterface}> $rows */
    private function writeSnapshotBatch(AssistantDomainStore $store, array $rows): void
    {
        if ($rows === []) return;
        $model = new LogisticsOrder;
        $connection = $model->getConnection();
        $grammar = $connection->getQueryGrammar();
        $idColumn = $grammar->wrap('id');
        $bindings = [];
        $sets = [];
        foreach (['assigned_owner_user_id', 'assigned_owner_name', 'owner_assignment_effective_from'] as $field) {
            $cases = [];
            foreach ($rows as $row) {
                $cases[] = 'WHEN ? THEN ?';
                $bindings[] = $row['id'];
                $bindings[] = $row[$field];
            }
            $column = $grammar->wrap($field);
            $sets[] = $column.' = CASE '.$idColumn.' '.implode(' ', $cases).' ELSE '.$column.' END';
        }
        $resolvedAt = now();
        foreach (['owner_assignment_resolved_at', $model->getUpdatedAtColumn()] as $field) {
            $sets[] = $grammar->wrap($field).' = ?';
            $bindings[] = $resolvedAt;
        }
        $ids = array_column($rows, 'id');
        $bindings[] = $store->getKey();
        array_push($bindings, ...$ids);
        $sql = 'UPDATE '.$grammar->wrapTable($model->getTable()).' SET '.implode(', ', $sets)
            .' WHERE '.$grammar->wrap('assistant_domain_store_id').' = ?'
            .' AND '.$idColumn.' IN ('.implode(', ', array_fill(0, count($ids), '?')).')';

        $connection->update($sql, $bindings);
    }

    private function ownerForStore(AssistantDomainStore $store): ?AdminUser
    {
        if ($store->relationLoaded('ownerUser')) return $store->ownerUser;
        return $store->owner_user_id === null ? null : AdminUser::query()->find($store->owner_user_id);
    }

    private function userName(?AdminUser $user): ?string
    {
        return $user === null ? null : (string) ($user->name ?: $user->username ?: $user->getKey());
    }

    private function operationDepartmentName(?int $departmentId): ?string
    {
        return $departmentId === null ? null : Department::query()->whereKey($departmentId)->value('name');
    }
}
