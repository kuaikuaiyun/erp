<?php

namespace App\Portals\Assistant;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore as Store;
use App\Models\AssistantDomainStoreOperationHistory as Operation;
use App\Models\AssistantDomainStoreOwnerHistory as OwnerHistory;
use App\Models\LogisticsOrder;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class StoreOperations
{
    public function installed(): bool
    {
        $model = new Operation;
        return $model->getConnection()->getSchemaBuilder()->hasTable($model->getTable());
    }

    public function rows(Store $store)
    {
        return Operation::query()->where('assistant_domain_store_id', $store->getKey())->orderBy('effective_from');
    }

    // Compare the store before and after a V1 save. A manually corrected history can differ from the store.
    public function fields(Store $store): array
    {
        return [
            'shop_name' => $store->shop_name,
            'domain' => $store->domain,
            'owner_user_id' => $store->owner_user_id ? (int) $store->owner_user_id : null,
            'operation_department_id' => $store->owner_operation_department_id ? (int) $store->owner_operation_department_id : null,
            'team' => Store::normalizeMultiValue($store->getAttributes()['team'] ?? null),
            'region' => $store->region ?: null,
            'project' => $store->project,
        ];
    }

    public function snapshot(Store $store): array
    {
        $owner = $store->owner_user_id ? $store->ownerUser : null;
        return $this->fields($store) + [
            'owner_name_snapshot' => $owner?->name ?: $owner?->username,
            'operation_department_name_snapshot' => $store->owner_operation_department_id ? $store->ownerOperationDepartment?->name : null,
        ];
    }

    private function actor(?AdminUser $actor): array
    {
        return ['actor_id' => $actor?->getKey(), 'actor_name_snapshot' => $actor?->name ?: $actor?->username];
    }

    // Writers always hold the parent store lock, including for an empty timeline.
    public function baseline(Store $store, CarbonInterface $at, ?AdminUser $actor = null, string $event = 'initial'): bool
    {
        if (!$this->installed() || $this->rows($store)->lockForUpdate()->first()) return false;
        $this->rows($store)->create($this->snapshot($store) + $this->actor($actor) + [
            'assistant_domain_store_id' => $store->id, 'effective_from' => $at, 'event' => $event,
        ]);
        return true;
    }

    public function record(Store $store, ?CarbonInterface $at, AdminUser $actor, string $event): void
    {
        if (!$this->installed()) return;
        $latest = $this->rows($store)->reorder('effective_from', 'desc')->lockForUpdate()->first();
        if (!$latest) {
            $this->baseline($store, $at ?? now(), $actor, $event);
            return;
        }
        $fields = $this->fields($store);
        if ($latest->only(array_keys($fields)) === $fields) return;
        if (!$at) $this->fail('required');
        if ($at->copy()->startOfSecond()->lte($latest->effective_from)) $this->fail('later');
        $this->close($latest, $at);
        Operation::create($this->snapshot($store) + $this->actor($actor) + [
            'assistant_domain_store_id' => $store->id, 'effective_from' => $at, 'event' => $event,
        ]);
    }

    private function close(Operation $row, CarbonInterface $at): void
    {
        // Closing a previous segment is not a correction by its original author.
        Operation::withoutTimestamps(fn () => $row->update(['effective_to' => $at]));
    }

    public function fail(string $message): never
    {
        throw ValidationException::withMessages(['owner_effective_at' => __('assistant.operations.'.$message)]);
    }

    public function version(Collection $rows): string
    {
        return hash('sha256', $rows->map(fn ($row) => $row->only(['id','revision','effective_from','effective_to']))->toJson());
    }

    public function neighbors(Collection $rows, ?int $id, CarbonInterface $at): array
    {
        if ($at->isFuture()) $this->fail('future');
        $row = $id ? $rows->firstWhere('id', $id) : null;
        if ($id && !$row) $this->fail('stale');
        $pivot = $row?->effective_from ?? $at;
        $previous = $rows->last(fn ($item) => $item->effective_from->lt($pivot));
        $next = $rows->first(fn ($item) => $item->effective_from->gt($pivot));
        if (($previous && $previous->effective_from->gte($at)) || ($next && $next->effective_from->lte($at))
            || $rows->contains(fn ($item) => $item !== $row && $item->effective_from->eq($at))) {
            $this->fail('overlap');
        }
        return [$previous, $row, $next];
    }

    // Only an open segment can change live ownership. A domain or project boundary
    // alone does not identify a handover in the original V1 timeline.
    public function ownerPlan(Store $store, ?Operation $row, CarbonInterface $at, array $data): ?array
    {
        $changed = (int) $store->owner_user_id !== $data['owner_user_id']
            || (int) $store->owner_operation_department_id !== $data['operation_department_id'];
        if (!$changed && (!$row || $row->effective_from->eq($at))) return null;

        $history = $store->ownerHistories()->orderByDesc('effective_from')->orderByDesc('id')->lockForUpdate()->get();
        $last = $history->first();
        $linked = $last && $row && $last->effective_from->eq($row->effective_from)
            && (int) $last->owner_user_id === $row->owner_user_id
            && (int) $last->operation_department_id === $row->operation_department_id;
        if (!$changed && !$linked) return null;
        if ($last && ($last->effective_to || $last->effective_from->isFuture()
            || (int) $last->owner_user_id !== (int) $store->owner_user_id
            || (int) $last->operation_department_id !== (int) $store->owner_operation_department_id)) {
            $this->fail('conflict');
        }

        if ($linked) {
            // V1 reschedule re-chains the original timeline. Reject pre-existing gaps or
            // overlaps here so this correction cannot repair unrelated legacy periods.
            foreach ($history as $index => $item) {
                if ($index && (!$item->effective_to?->eq($history[$index - 1]->effective_from)
                    || $item->effective_from->gte($item->effective_to) || $item->effective_from->gte($at))) {
                    $this->fail('conflict');
                }
            }
        } elseif ($last && $last->effective_from->gte($at)) {
            $this->fail('conflict');
        }
        $from = $linked && $last->effective_from->lt($at) ? $last->effective_from : $at;
        return [
            'action' => $linked ? ($changed ? 'correct' : 'move') : 'assign',
            'history_id' => $last?->id,
            'previous' => $last?->effective_from->timezone('Asia/Shanghai')->toDateTimeString(),
            'from' => $from->copy()->timezone('Asia/Shanghai')->toDateTimeString(),
            'count' => LogisticsOrder::query()->where('assistant_domain_store_id', $store->id)
                ->where('order_created_at', '>=', $from)->count(),
        ];
    }

    public function applyOwnerPlan(AssistantStoreOwnerTimelineService $timeline, Store $store, Store $target,
        CarbonInterface $at, AdminUser $actor, array $plan): void
    {
        if ($plan['action'] === 'assign') {
            if (!$timeline->assign($store, $target->ownerUser, $target->ownerOperationDepartment, $at, $actor)) {
                $this->fail('conflict');
            }
        } else {
            $history = $store->ownerHistories()->lockForUpdate()->findOrFail($plan['history_id']);
            if ($plan['action'] === 'correct') {
                $history->fill($this->actor($actor) + [
                    'owner_user_id' => $target->owner_user_id,
                    'owner_name_snapshot' => $target->ownerUser->name ?: $target->ownerUser->username,
                    'operation_department_id' => $target->owner_operation_department_id,
                    'operation_department_name_snapshot' => $target->ownerOperationDepartment->name,
                    'event' => OwnerHistory::EVENT_TRANSFERRED,
                ]);
            }
            // V1 saves this locked record, refreshes order snapshots and updates the current owner.
            $timeline->reschedule($store, $history, $at);
        }
        if ((int) $store->owner_user_id !== $target->owner_user_id
            || (int) $store->owner_operation_department_id !== $target->owner_operation_department_id) {
            $this->fail('conflict');
        }
    }

    public function revise(Store $store, array $neighbors, CarbonInterface $at, array $data, AdminUser $actor,
        string $reason): Operation
    {
        [$previous, $row, $next] = $neighbors;
        $row ??= new Operation(['assistant_domain_store_id' => $store->id]);
        $audit = $row->revisions ?? [];
        if ($row->exists) {
            $audit[] = $row->getRawOriginal();
            unset($audit[array_key_last($audit)]['revisions']);
        }
        $row->fill($data + $this->actor($actor) + [
            'event' => $row->exists ? 'corrected' : 'manual', 'reason' => $reason,
            'effective_from' => $at, 'effective_to' => $next?->effective_from,
            'revision' => count($audit) + 1, 'revisions' => $audit,
        ]);
        if ($previous) $this->close($previous, $at);
        $row->save();
        return $row;
    }
}
