<?php

namespace App\Portals\Assistant;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\AssistantDomainStoreChangeLog;
use Illuminate\Database\Eloquent\Builder;

class AssistantDomainStoreHistoryService
{
    private const SEARCH_HISTORY_FIELDS = ['domain', 'team', 'project'];

    public const LIST_HISTORY_FIELDS = [...self::SEARCH_HISTORY_FIELDS, 'credit_card', 'wallet', 'paypal', 'other_payment'];

    public function fieldChanges(array $storeIds, array $fields): Builder
    {
        return AssistantDomainStoreChangeLog::query()
            ->whereIn('domain_store_id', $storeIds)
            ->where('event', 'updated')
            ->where(function (Builder $query) use ($fields): void {
                foreach ($fields as $field) {
                    $query->orWhereJsonContainsKey('changes->'.$field);
                }
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function latestFieldChanges(array $storeIds): array
    {
        if ($storeIds === []) {
            return [];
        }

        $latest = [];
        $logs = $this->fieldChanges($storeIds, self::LIST_HISTORY_FIELDS)->select(['domain_store_id', 'changes'])->cursor();
        foreach ($logs as $log) {
            $changes = $log->changes;
            foreach (self::LIST_HISTORY_FIELDS as $field) {
                if (isset($changes[$field])) {
                    $latest[$log->domain_store_id][$field] ??= $changes[$field];
                }
            }
        }

        return $latest;
    }

    public function matchHistoricalValue(Builder $logs, string $keyword): void
    {
        $logs->where('event', 'updated');
        $paths = [];
        foreach (self::SEARCH_HISTORY_FIELDS as $field) {
            $paths[] = '$.'.$field.'.before';
            $paths[] = '$.'.$field.'.after';
        }
        $placeholders = implode(', ', array_fill(0, count($paths), '?'));

        switch ($logs->getConnection()->getDriverName()) {
            case 'mysql':
            case 'mariadb':
                $logs->whereRaw("JSON_SEARCH(changes, 'one', ?, NULL, {$placeholders}) IS NOT NULL", [$keyword, ...$paths]);
                break;
            case 'sqlite':
                $logs->whereRaw(
                    "EXISTS (SELECT 1 FROM json_tree(changes) WHERE type = 'text' "
                    ."AND (fullkey IN ({$placeholders}) OR path IN ({$placeholders})) AND value LIKE ? ESCAPE char(92))",
                    [...$paths, ...$paths, $keyword],
                );
                break;
            default:
                $logs->where(function (Builder $matches) use ($keyword): void {
                    foreach (self::SEARCH_HISTORY_FIELDS as $field) {
                        $matches->orWhere('changes->'.$field.'->before', 'like', $keyword)
                            ->orWhere('changes->'.$field.'->after', 'like', $keyword);
                    }
                });
                break;
        }
    }

    public function recordCreated(AssistantDomainStore $store, AdminUser $actor): void
    {
        $this->recordNew($store, $actor, 'created');
    }

    public function recordImported(AssistantDomainStore $store, AdminUser $actor): void
    {
        $this->recordNew($store, $actor, 'imported');
    }

    private function recordNew(AssistantDomainStore $store, AdminUser $actor, string $event): void
    {
        $changes = [];

        foreach ($store->historySnapshot() as $field => $value) {
            if ($value !== null && $value !== '') {
                $changes[$field] = ['before' => null, 'after' => $value];
            }
        }

        $this->record($store, $event, $changes, $actor);
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    public function recordUpdated(AssistantDomainStore $store, array $before, array $after, AdminUser $actor): void
    {
        $changes = [];

        foreach ($after as $field => $value) {
            $previous = $before[$field] ?? null;

            if ($previous !== $value) {
                $changes[$field] = ['before' => $previous, 'after' => $value];
            }
        }

        if ($changes !== []) {
            $this->record($store, 'updated', $changes, $actor);
        }
    }

    /** @param array<string, array{before: mixed, after: mixed}> $changes */
    private function record(AssistantDomainStore $store, string $event, array $changes, AdminUser $actor): void
    {
        AssistantDomainStoreChangeLog::query()->create([
            'domain_store_id' => $store->getKey(),
            'event' => $event,
            'changes' => $changes,
            'actor_id' => $actor->getKey(),
            'actor_name_snapshot' => $actor->name,
        ]);
    }
}


