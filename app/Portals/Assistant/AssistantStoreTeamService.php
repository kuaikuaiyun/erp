<?php

namespace App\Portals\Assistant;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\AssistantDomainStoreOperationHistory as Operation;
use App\Models\Department;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AssistantStoreTeamService
{
    private const TABLE = 'assistant_store_team_company_mappings';
    private const REGIONS = 'assistant_store_team_regions';
    // Stored team identifier, independent of the UI language.
    private const RESERVE_TEAM = '刷单备用团队';

    public function __construct(private readonly AssistantDomainStoreHistoryService $history) {}

    /** @return Collection<int, string> */
    public function mappings(): Collection
    {
        return $this->connection()->table(self::TABLE)->orderBy('company_id')->pluck('team', 'company_id');
    }

    /** @return Collection<string, string> */
    public function regions(): Collection
    {
        return $this->connection()->table(self::REGIONS)->pluck('region', 'team');
    }

    /** A manual region can determine a team only when its reverse mapping is unique. */
    public function teamsByRegion(Collection $regions): Collection
    {
        return $regions->groupBy(fn ($region) => $region, preserveKeys: true)
            ->filter(fn ($teams) => $teams->count() === 1)
            ->map(fn ($teams) => (string) $teams->keys()->first());
    }

    /** Keep the stored rows intact for the history table and the before/after comparison. */
    public function operationDefaults(Collection $rows, Collection $regions, Collection $departmentTeams): Collection
    {
        // A historical owner may no longer be in the department's candidate list.
        $missing = $rows->filter(fn (Operation $row) => $this->needsOwnerTeam($row))
            ->pluck('owner_user_id')->filter()->unique();
        $companies = $missing->isEmpty() ? collect() : AdminUser::query()->whereKey($missing)->pluck('company_id', 'id');
        $teams = $companies->filter()->isEmpty() ? collect() : $this->mappings();
        $departments = Department::query()->whereKey($rows->pluck('operation_department_id')->unique())
            ->pluck('name', 'id');

        return $rows->mapWithKeys(function (Operation $row) use ($departments, $companies, $teams, $departmentTeams, $regions) {
            $manual = AssistantDomainStore::isManualRegionDepartment($departments->get($row->operation_department_id));
            $ownerTeam = null;
            if ($companies->has($row->owner_user_id)) {
                $company = $companies->get($row->owner_user_id);
                $ownerTeam = $company === null ? $departmentTeams->get($row->operation_department_id) : $teams->get($company);
            }
            return [$row->id => ['manual' => $manual] + $this->existingLocation($row, $manual, $ownerTeam, $regions)];
        });
    }

    private function needsOwnerTeam(Operation $row): bool
    {
        $team = AssistantDomainStore::normalizeMultiValue($row->team);
        return !$team || (!$row->region && $team === [self::RESERVE_TEAM]);
    }

    private function existingLocation(Operation $row, bool $manual, ?string $ownerTeam, Collection $regions): array
    {
        $team = AssistantDomainStore::normalizeMultiValue($row->team);
        $region = $row->region ?: null;
        if ($manual) {
            if (!$team && $region && ($match = $this->teamsByRegion($regions)->get($region))) {
                $team = [$match];
            }
        } else {
            // Replace a leftover reserve team only with a complete match. Preserve historical pairs.
            $matchedRegion = $regions->get($ownerTeam);
            if (!$region && $team === [self::RESERVE_TEAM]) {
                if ($ownerTeam && $matchedRegion) {
                    $team = [$ownerTeam];
                    $region = $matchedRegion;
                }
            } elseif (!$team && $ownerTeam && (!$region || $matchedRegion === $region)) {
                $team = [$ownerTeam];
                $region = $matchedRegion;
            } elseif (!$region && count($team) === 1) {
                $region = $regions->get($team[0]);
            }
        }
        return compact('team', 'region');
    }

    public function populateOperation(AssistantDomainStore $target, ?Operation $unchangedOwner, ?string $manualRegion): void
    {
        $manual = $target->allowsManualRegion();
        if ($manual && (!$unchangedOwner || $manualRegion !== $unchangedOwner->region)) {
            $target->region = $manualRegion;
            if (!$manualRegion) return;
            $teams = $this->connection()->table(self::REGIONS)->where('region', $manualRegion)
                ->sharedLock()->pluck('team');
            if ($teams->count() !== 1) {
                throw ValidationException::withMessages(['region' => __('assistant.operations.region_team_ambiguous')]);
            }
            $target->team = [$teams->first()];
            return;
        }

        $stored = AssistantDomainStore::normalizeMultiValue($unchangedOwner?->team);
        if ($stored && $unchangedOwner?->region) {
            $target->team = $stored;
            $target->region = $unchangedOwner->region;
            return;
        }
        $ownerTeam = null;
        if (!$manual && (!$unchangedOwner || $this->needsOwnerTeam($unchangedOwner))) {
            $owner = $target->ownerUser()->sharedLock()->first();
            if ($owner) {
                $department = $target->owner_operation_department_id;
                $ownerTeam = $owner->company_id === null
                    ? $this->operationDepartmentTeams($department)->get($department)
                    : $this->teamForCompany($owner->company_id);
            }
        }
        $query = $this->connection()->table(self::REGIONS);
        if ($manual) {
            $query->where('region', $manualRegion);
        } else {
            $query->whereIn('team', array_filter([...$stored, $ownerTeam]));
        }
        $regions = $query->sharedLock()->pluck('region', 'team');
        if (!$unchangedOwner) {
            // A new assignment must never inherit the previous owner's team.
            $target->team = $ownerTeam ? [$ownerTeam] : [];
            $target->region = $regions->get($ownerTeam);
            return;
        }
        $target->forceFill($this->existingLocation($unchangedOwner, $manual, $ownerTeam, $regions));
    }

    private function departmentMappingQuery(): ?QueryBuilder
    {
        $table = 'assistant_store_team_department_mappings';
        return $this->connection()->getSchemaBuilder()->hasTable($table) ? $this->connection()->table($table) : null;
    }

    /** @return Collection<int, string> */
    public function legacyDepartmentMappings(): Collection
    {
        return $this->departmentMappingQuery()?->orderBy('operation_department_id')
            ->pluck('team', 'operation_department_id') ?? collect();
    }

    /** @return Collection<int, string> */
    public function operationDepartmentTeams(?int $lockedDepartmentId = null): Collection
    {
        $query = $this->departmentMappingQuery();
        if (!$query) return collect();
        if ($lockedDepartmentId !== null) {
            $query->where('operation_department_id', $lockedDepartmentId)->sharedLock();
        }
        return $query->get(['operation_department_id', 'team'])
            ->groupBy('operation_department_id')
            ->filter(fn ($rows) => $rows->pluck('team')->uniqueStrict()->count() === 1)
            ->map(fn ($rows) => $rows->first()->team);
    }

    public function populate(AssistantDomainStore $store, ?string $manualRegion = null): void
    {
        $companyId = $store->owner_user_id === null ? null
            : $store->ownerUser()->sharedLock()->first()?->company_id;
        $team = $companyId === null ? null : $this->teamForCompany($companyId);

        if ($team !== null) {
            $store->team = [$team];
        } elseif (!$store->exists) {
            $store->team = [];
        }

        $teams = AssistantDomainStore::normalizeMultiValue($store->getAttributes()['team'] ?? null);
        $team = count($teams) === 1 ? $teams[0] : null;
        $default = $team !== null && !$store->allowsManualRegion()
            ? $this->connection()->table(self::REGIONS)->where('team', $team)->sharedLock()->value('region') : null;
        $region = $this->regionForStore($store, $default, $manualRegion);
        if ($store->region !== $region) {
            $store->region = $region;
        }
    }

    public function sync(AssistantDomainStore $store, AdminUser $actor, ?string $manualRegion = null): void
    {
        $before = $this->teamSnapshot($store);
        $this->populate($store, $manualRegion);
        if ($store->isDirty(['team', 'region'])) {
            $store->save();
            $this->history->recordUpdated($store, $before, $this->teamSnapshot($store), $actor);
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
        $region = $this->connection()->table(self::REGIONS)->where('team', $team)->sharedLock()->value('region');
        foreach ($stores->with('ownerOperationDepartment:id,name')->lockForUpdate()->lazyById() as $store) {
            $this->saveTeamAndRegion($store, $team, $region, $actor);
        }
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
    public function preview(Collection $proposed, string $team, array $companyIds, ?string $region = null): array
    {
        $changes = [];
        $count = 0;
        foreach ($this->teamSettingsStores($team, $companyIds) as $store) {
            $before = $this->teamSnapshot($store);
            $newRegion = $this->regionForStore($store, $region);
            if ($before['team'] !== [$team] || $before['region'] !== $newRegion) {
                $count++;
                if (count($changes) < 50) {
                    $changes[] = [
                        'store' => $store,
                        'before' => implode('、', $before['team']),
                        'before_region' => $before['region'],
                        'new_region' => $newRegion,
                    ];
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
    public function replaceTeam(string $team, array $companyIds, string $revision, AdminUser $actor, ?string $region = null): int
    {
        return $this->connection()->transaction(function () use ($team, $companyIds, $revision, $actor, $region): int {
            $table = $this->connection()->table(self::TABLE);
            $mappings = (clone $table)->orderBy('company_id')->lockForUpdate()->pluck('team', 'company_id');
            $regions = $this->connection()->table(self::REGIONS);
            $previousRegion = (clone $regions)->where('team', $team)->lockForUpdate()->value('region');
            if ($revision !== $this->revision($mappings, $team, $companyIds, $region, $previousRegion)) {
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

            if ($region === null) {
                (clone $regions)->where('team', $team)->delete();
            } else {
                $regions->upsert(['team' => $team, 'region' => $region], ['team'], ['region']);
            }

            $updated = 0;
            foreach ($this->teamSettingsStores($team, $companyIds) as $candidate) {
                $store = AssistantDomainStore::query()->whereKey($candidate->id)->lockForUpdate()->first();
                if ($store !== null && $this->saveTeamAndRegion($store, $team, $region, $actor)) {
                    // Only a V1 team mapping submission records a segment. Account transfers share the save helper.
                    app(StoreOperations::class)->record($store, now(), $actor, 'team');
                    $updated++;
                }
            }

            return $updated;
        }, 3);
    }

    private function storesForCompanies(array $companyIds): Builder
    {
        return AssistantDomainStore::query()->whereHas('ownerUser',
            fn (Builder $owners) => $owners->whereIn('company_id', $companyIds));
    }

    private function teamSettingsStores(string $team, array $companyIds): iterable
    {
        $companyStores = $this->storesForCompanies($companyIds)->pluck('id')->flip();

        return AssistantDomainStore::query()
            ->select(['id', 'shop_name', 'domain', 'team', 'region', 'owner_user_id', 'owner_operation_department_id'])
            ->with('ownerOperationDepartment:id,name')->lazyById()
            ->filter(fn (AssistantDomainStore $store) => $companyStores->has($store->id)
                || AssistantDomainStore::normalizeMultiValue($store->getRawOriginal('team')) === [$team]);
    }

    private function saveTeamAndRegion(AssistantDomainStore $store, string $team, ?string $region, AdminUser $actor): bool
    {
        $before = $this->teamSnapshot($store);
        $region = $this->regionForStore($store, $region);
        if ($before === ['team' => [$team], 'region' => $region]) {
            return false;
        }
        if ($before['team'] !== [$team]) {
            $store->team = [$team];
        }
        if ($before['region'] !== $region) {
            $store->region = $region;
        }
        $store->save();
        $this->history->recordUpdated($store, $before, ['team' => [$team], 'region' => $region], $actor);

        return true;
    }

    private function teamSnapshot(AssistantDomainStore $store): array
    {
        return [
            'team' => AssistantDomainStore::normalizeMultiValue($store->getRawOriginal('team')),
            'region' => $store->getRawOriginal('region'),
        ];
    }

    private function regionForStore(AssistantDomainStore $store, ?string $default, ?string $manualRegion = null): ?string
    {
        if (!$store->allowsManualRegion()) {
            return $default;
        }
        if ($manualRegion !== null) {
            return $manualRegion === '' ? null : $manualRegion;
        }

        return $store->region;
    }

    /** @param list<int> $companyIds */
    public function revision(Collection $mappings, string $team, array $companyIds, ?string $region = null, ?string $previousRegion = null): string
    {
        return hash('sha256', json_encode([$mappings->sortKeys()->all(), $team, $companyIds, $region, $previousRegion], JSON_THROW_ON_ERROR));
    }

    private function connection(): Connection
    {
        return DB::connection(config('admin.database.connection') ?: config('database.default'));
    }
}
