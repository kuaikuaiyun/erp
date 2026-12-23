<?php

namespace App\Portals\Logistics;

use App\Models\AssistantDomainStore;
use App\Models\AssistantDomainStoreOperationHistory;
use App\Models\LogisticsOrder;
use App\Portals\Assistant\AssistantStoreDomainTimelineService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;

class LogisticsOrderOperations
{
    private ?bool $available = null;

    public function join(Builder $orders): Builder
    {
        if (!$this->available()) {
            return $orders;
        }

        $db = $orders->getModel()->getConnection();
        $table = (new AssistantDomainStoreOperationHistory())->getTable();
        $matchingPeriod = $db->table($table.' as periods')
            ->selectRaw('MAX(periods.id)')
            ->whereColumn('periods.assistant_domain_store_id', 'logistics_orders.assistant_domain_store_id')
            ->whereColumn('periods.effective_from', '<=', 'logistics_orders.order_created_at')
            ->where(fn ($end) => $end->whereNull('periods.effective_to')
                ->orWhereColumn('periods.effective_to', '>', 'logistics_orders.order_created_at'))
            ->havingRaw('COUNT(*) = 1');
        $history = $db->table($table)->select([
            'id as operation_history_id',
            'owner_user_id as operation_owner_id',
            'owner_name_snapshot as operation_owner_name',
            'operation_department_name_snapshot as operation_department',
            'region as operation_region',
            'project as operation_project',
            'domain as operation_domain',
        ])->selectRaw('CAST(team AS CHAR) as operation_team');
        $storesWithHistory = $db->table($table)->distinct()->select('assistant_domain_store_id as operation_store_id');

        return $orders
            ->leftJoinSub($history, 'order_operation', fn (JoinClause $join) => $join
                ->where('order_operation.operation_history_id', '=', $matchingPeriod))
            ->leftJoinSub($storesWithHistory, 'operation_store', 'operation_store.operation_store_id', '=', 'logistics_orders.assistant_domain_store_id');
    }

    public function selectValues(Builder $orders): Builder
    {
        if (!$this->available()) {
            return $orders;
        }

        return $orders
            ->selectRaw($this->valueExpression('operation_owner_name', 'assigned_owner_name').' as operating_owner')
            ->selectRaw($this->valueExpression('operation_team', 'group_names').' as operating_team')
            ->addSelect([
                'order_operation.operation_department as operating_department',
                'order_operation.operation_region as operating_region',
                'order_operation.operation_project as operating_project',
                'order_operation.operation_domain as operating_domain',
                'operation_store.operation_store_id as operating_history_store_id',
            ]);
    }

    public function domainsForOrders(Collection $orders): array
    {
        [$withHistory, $withoutHistory] = $orders->partition(
            static fn (LogisticsOrder $order): bool => isset($order->getAttributes()['operating_history_store_id'])
        );

        $domains = app(AssistantStoreDomainTimelineService::class)->domainsForOrders($withoutHistory);
        foreach ($withHistory as $order) {
            $domain = trim((string) $order->getAttribute('operating_domain'));
            $domains[$order->getKey()] = $domain !== '' ? $domain : null;
        }

        return $domains;
    }

    /** @return array{owner:?string,team:?string,department:?string,region:?string,project:?string} */
    public function values(LogisticsOrder $order): array
    {
        $attributes = $order->getAttributes();
        $resolved = array_key_exists('operating_owner', $attributes);

        return [
            'owner' => $resolved ? $attributes['operating_owner'] : $order->assigned_owner_name,
            'team' => $resolved ? AssistantDomainStore::displayMultiValue($attributes['operating_team']) : $order->group_names,
            'department' => $attributes['operating_department'] ?? null,
            'region' => filled($attributes['operating_region'] ?? null)
                ? AssistantDomainStore::displayHistoryValue('region', $attributes['operating_region'])
                : null,
            'project' => $attributes['operating_project'] ?? null,
        ];
    }

    public function forOrder(LogisticsOrder $order): array
    {
        if (!$this->available()) {
            return $this->values($order);
        }

        $query = $this->join($order->newQuery()->whereKey($order->getKey())
            ->select(['logistics_orders.id', 'logistics_orders.assigned_owner_name', 'logistics_orders.group_names']));

        return $this->values($this->selectValues($query)->first() ?? $order);
    }

    public function filterOwner(Builder $orders, string $owner): void
    {
        $column = $orders->getQuery()->raw($this->valueExpression('operation_owner_id', 'assigned_owner_user_id'));
        if ($owner === 'unassigned') {
            $orders->whereNull($column);
        } elseif (ctype_digit($owner)) {
            $orders->where($column, (int) $owner);
        }
    }

    public function filterTeam(Builder $orders, string $team): void
    {
        $legacyMatch = '%'.$team.'%';
        if (!$this->available()) {
            $orders->where('group_names', 'like', $legacyMatch);

            return;
        }

        $matchedTeams = AssistantDomainStoreOperationHistory::query()->toBase()
            ->selectRaw('CAST(team AS CHAR) as team_text')->distinct()->pluck('team_text')
            ->filter(static fn ($value): bool => mb_stripos(AssistantDomainStore::displayMultiValue($value), $team) !== false);
        $orders->where(fn ($filter) => $filter->whereIn('order_operation.operation_team', $matchedTeams)
            ->orWhere(fn ($legacy) => $legacy->whereNull('operation_store.operation_store_id')
                ->where('logistics_orders.group_names', 'like', $legacyMatch)));
    }

    public function ownerOptions(Builder $orders): array
    {
        $id = $this->valueExpression('operation_owner_id', 'assigned_owner_user_id');
        $name = $this->valueExpression('operation_owner_name', 'assigned_owner_name');

        return $orders->whereNotNull($orders->getQuery()->raw($id))
            ->selectRaw($id.' as owner_id, MAX('.$name.') as owner_name')->groupBy('owner_id')->orderBy('owner_name')
            ->get()->map(static fn ($owner): array => [
                'id' => (int) $owner->owner_id,
                'name' => trim((string) $owner->owner_name) ?: ('成员 #'.$owner->owner_id),
            ])->all();
    }

    public function teamOptions(Builder $orders): array
    {
        return $orders->selectRaw($this->valueExpression('operation_team', 'group_names').' as team_value')
            ->distinct()->get()->pluck('team_value')
            ->map(AssistantDomainStore::displayMultiValue(...))
            ->filter(static fn (string $team): bool => $team !== '')
            ->unique()->sort(SORT_NATURAL)->take(200)->values()->all();
    }

    private function available(): bool
    {
        if ($this->available !== null) {
            return $this->available;
        }
        $history = new AssistantDomainStoreOperationHistory();

        return $this->available = $history->getConnection()->getSchemaBuilder()->hasTable($history->getTable());
    }

    private function valueExpression(string $historyField, string $fallback): string
    {
        $legacyField = 'logistics_orders.'.$fallback;

        return $this->available()
            ? 'CASE WHEN operation_store.operation_store_id IS NULL THEN '.$legacyField.' ELSE order_operation.'.$historyField.' END'
            : $legacyField;
    }
}
