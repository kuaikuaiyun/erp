<?php

namespace App\Portals\Assistant;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AssistantStoreTeamService
{
    private const TABLE = 'assistant_store_team_company_mappings';

    public function __construct(private readonly AssistantDomainStoreHistoryService $history) {}

    /** @return Collection<int, string> */
    public function mappings(): Collection
    {
        return $this->connection()->table(self::TABLE)->orderBy('company_id')->pluck('team', 'company_id');
    }

    /** @return Collection<int, string> */
    public function legacyDepartmentMappings(): Collection
    {
        $schema = $this->connection()->getSchemaBuilder();
        if (!$schema->hasTable('assistant_store_team_department_mappings')) {
            return collect();
        }

        return $this->connection()->table('assistant_store_team_department_mappings')
            ->orderBy('operation_department_id')->pluck('team', 'operation_department_id');
    }

    public function populate(AssistantDomainStore $store): void
    {
        $companyId = $store->owner_user_id === null ? null
            : $store->ownerUser()->sharedLock()->first()?->company_id;
        $team = $companyId === null ? null : $this->teamForCompany($companyId);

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

    /** @param list<int> $accountIds */
    public function syncForAccounts(array $accountIds, ?int $companyId, AdminUser $actor): void
    {
        if ($accountIds === [] || $companyId === null
            || !$this->connection()->getSchemaBuilder()->hasTable(self::TABLE)) {
            return;
        }

        $team = $this->teamForCompany($companyId);
        if ($team === null) {
            return;
        }

        $stores = AssistantDomainStore::query()->whereIntegerInRaw('owner_user_id', $accountIds);
        $this->syncStores($stores, $team, $actor);
    }

    private function teamForCompany(int $companyId): ?string
    {
        return $this->connection()->table(self::TABLE)->where('company_id', $companyId)
            ->sharedLock()->value('team');
    }

    /** @param list<int> $companyIds */
    public function proposedMappings(Collection $mappings, string $team, array $companyIds): Collection
    {
        $proposed = $mappings->reject(fn (string $name): bool => $name === $team);
        foreach ($companyIds as $id) {
            if ($proposed->has($id)) {
                throw ValidationException::withMessages([
                    'company_ids' => __('assistant.domain_stores.team_mapping.conflict', ['team' => $proposed[$id]]),
                ]);
            }
            $proposed->put($id, $team);
        }

        return $proposed->sortKeys();
    }

    /** @param list<int> $companyIds */
    public function preview(Collection $proposed, string $team, array $companyIds): array
    {
        $changes = [];
        $count = 0;
        foreach ($this->storesForCompanies($companyIds)
            ->select(['id', 'shop_name', 'domain', 'team'])->lazyById() as $store) {
            $before = AssistantDomainStore::normalizeMultiValue($store->getRawOriginal('team'));
            if ($before !== [$team]) {
                $count++;
                if (count($changes) < 50) {
                    $changes[] = ['store' => $store, 'before' => implode('、', $before)];
                }
            }
        }

        $unmapped = AssistantDomainStore::query()
            ->join((new AdminUser)->getTable().' as owners', 'owners.id', '=', 'assistant_domain_stores.owner_user_id')
            ->whereNotNull('owners.company_id')
            ->whereNotIn('owners.company_id', $proposed->keys()->all())
            ->selectRaw('owners.company_id, COUNT(*) as store_count')->groupBy('owners.company_id')
            ->pluck('store_count', 'owners.company_id');

        return ['changes' => $changes, 'count' => $count, 'unmapped' => $unmapped];
    }

    /** @param list<int> $companyIds */
    public function replaceTeam(string $team, array $companyIds, string $revision, AdminUser $actor): int
    {
        return $this->connection()->transaction(function () use ($team, $companyIds, $revision, $actor): int {
            $table = $this->connection()->table(self::TABLE);
            $mappings = (clone $table)->orderBy('company_id')->lockForUpdate()->pluck('team', 'company_id');
            if ($revision !== $this->revision($mappings, $team, $companyIds)) {
                throw ValidationException::withMessages([
                    'company_ids' => __('assistant.domain_stores.team_mapping.preview_again'),
                ]);
            }
            $this->proposedMappings($mappings, $team, $companyIds);
            $removed = $mappings->filter(fn (string $name): bool => $name === $team)->keys()->diff($companyIds);
            (clone $table)->whereIn('company_id', $removed)->delete();
            $table->insert(array_map(
                fn (int $id): array => ['company_id' => $id, 'team' => $team],
                array_values(array_diff($companyIds, $mappings->keys()->all())),
            ));

            return $this->syncStores($this->storesForCompanies($companyIds), $team, $actor);
        }, 3);
    }

    private function storesForCompanies(array $companyIds): Builder
    {
        return AssistantDomainStore::query()->whereHas('ownerUser',
            fn (Builder $owners) => $owners->whereIn('company_id', $companyIds));
    }

    private function syncStores(Builder $stores, string $team, AdminUser $actor): int
    {
        $updated = 0;
        foreach ($stores->lockForUpdate()->lazyById() as $store) {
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
    }

    /** @param list<int> $companyIds */
    public function revision(Collection $mappings, string $team, array $companyIds): string
    {
        return hash('sha256', json_encode([$mappings->sortKeys()->all(), $team, $companyIds], JSON_THROW_ON_ERROR));
    }

    private function connection(): Connection
    {
        return DB::connection(config('admin.database.connection') ?: config('database.default'));
    }
}
