<?php

namespace App\Portals\Assistant;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AssistantStoreTeamService
{
    private const TABLE = 'assistant_store_team_department_mappings';

    public function __construct(private readonly AssistantDomainStoreHistoryService $history) {}

    /** @return Collection<int, string> */
    public function mappings(): Collection
    {
        return $this->connection()->table(self::TABLE)->orderBy('operation_department_id')
            ->pluck('team', 'operation_department_id');
    }

    public function populate(AssistantDomainStore $store): void
    {
        $departmentId = $store->owner_operation_department_id;
        $team = $departmentId === null ? null : $this->connection()->table(self::TABLE)
            ->where('operation_department_id', $departmentId)->sharedLock()->value('team');

        if ($team !== null) {
            $store->team = [$team];
        } elseif (!$store->exists) {
            $store->team = [];
        }
    }

    public function sync(AssistantDomainStore $store, AdminUser $actor): void
    {
        $before = AssistantDomainStore::normalizeMultiValue($store->getRawOriginal('team'));
        $this->populate($store);
        if ($store->isDirty('team')) {
            $store->save();
            $this->history->recordUpdated($store, ['team' => $before], ['team' => $store->team], $actor);
        }
    }

    /** @param list<int> $departmentIds */
    public function proposedMappings(Collection $mappings, string $team, array $departmentIds): Collection
    {
        $proposed = $mappings->reject(fn (string $name): bool => $name === $team);
        foreach ($departmentIds as $id) {
            if ($proposed->has($id)) {
                throw ValidationException::withMessages([
                    'department_ids' => __('assistant.domain_stores.team_mapping.conflict', ['team' => $proposed[$id]]),
                ]);
            }
            $proposed->put($id, $team);
        }

        return $proposed->sortKeys();
    }

    /** @param list<int> $departmentIds */
    public function preview(Collection $proposed, string $team, array $departmentIds): array
    {
        $changes = [];
        $count = 0;
        foreach (AssistantDomainStore::query()->whereIn('owner_operation_department_id', $departmentIds)
            ->select(['id', 'shop_name', 'domain', 'team'])->lazyById() as $store) {
            $before = AssistantDomainStore::normalizeMultiValue($store->getRawOriginal('team'));
            if ($before !== [$team]) {
                $count++;
                if (count($changes) < 50) {
                    $changes[] = ['store' => $store, 'before' => implode('、', $before)];
                }
            }
        }

        $unmapped = AssistantDomainStore::query()->whereNotNull('owner_operation_department_id')
            ->whereNotIn('owner_operation_department_id', $proposed->keys()->all())
            ->selectRaw('owner_operation_department_id, COUNT(*) as store_count')
            ->groupBy('owner_operation_department_id')
            ->pluck('store_count', 'owner_operation_department_id');

        return ['changes' => $changes, 'count' => $count, 'unmapped' => $unmapped];
    }

    /** @param list<int> $departmentIds */
    public function replaceTeam(string $team, array $departmentIds, string $revision, AdminUser $actor): int
    {
        return $this->connection()->transaction(function () use ($team, $departmentIds, $revision, $actor): int {
            $table = $this->connection()->table(self::TABLE);
            $mappings = (clone $table)->orderBy('operation_department_id')->lockForUpdate()
                ->pluck('team', 'operation_department_id');
            if ($revision !== $this->revision($mappings, $team, $departmentIds)) {
                throw ValidationException::withMessages([
                    'department_ids' => __('assistant.domain_stores.team_mapping.preview_again'),
                ]);
            }
            $this->proposedMappings($mappings, $team, $departmentIds);
            $removed = $mappings->filter(fn (string $name): bool => $name === $team)->keys()->diff($departmentIds);
            (clone $table)->whereIn('operation_department_id', $removed)->delete();
            $table->insert(array_map(
                fn (int $id): array => ['operation_department_id' => $id, 'team' => $team],
                array_values(array_diff($departmentIds, $mappings->keys()->all())),
            ));

            $updated = 0;
            foreach (AssistantDomainStore::query()->whereIn('owner_operation_department_id', $departmentIds)
                ->lockForUpdate()->lazyById() as $store) {
                $before = AssistantDomainStore::normalizeMultiValue($store->getRawOriginal('team'));
                if ($before === [$team]) {
                    continue;
                }
                $store->team = [$team];
                $store->save();
                $this->history->recordUpdated($store, ['team' => $before], ['team' => [$team]], $actor);
                $updated++;
            }

            return $updated;
        }, 3);
    }

    /** @param list<int> $departmentIds */
    public function revision(Collection $mappings, string $team, array $departmentIds): string
    {
        return hash('sha256', json_encode([$mappings->sortKeys()->all(), $team, $departmentIds], JSON_THROW_ON_ERROR));
    }

    private function connection(): Connection
    {
        return DB::connection(config('admin.database.connection') ?: config('database.default'));
    }
}
