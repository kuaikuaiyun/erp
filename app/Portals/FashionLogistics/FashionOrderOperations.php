<?php

namespace App\Portals\FashionLogistics;

use App\Models\AssistantDomainStore;
use App\Models\AssistantDomainStoreOperationHistory;
use App\Models\FashionLogisticsOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;

final class FashionOrderOperations
{
    private ?bool $available = null;

    public function join(Builder $orders): Builder
    {
        if (! $this->available()) {
            return $orders;
        }

        $db = $orders->getModel()->getConnection();
        $table = (new AssistantDomainStoreOperationHistory)->getTable();
        $timestamp = 'fashion_logistics_orders.order_created_at_utc';
        $period = $db->table($table.' as periods')
            ->selectRaw('MAX(periods.id)')
            ->whereColumn('periods.assistant_domain_store_id', 'fashion_logistics_orders.assistant_domain_store_id')
            ->whereColumn('periods.effective_from', '<=', $timestamp)
            ->where(fn ($end) => $end->whereNull('periods.effective_to')->orWhereColumn('periods.effective_to', '>', $timestamp))
            ->havingRaw('COUNT(*) = 1');
        $history = $db->table($table)->select([
            'id as operation_history_id',
            'owner_user_id as operation_owner_id',
            'owner_name_snapshot as operation_owner_name',
            'operation_department_name_snapshot as operation_department',
            'team as operation_team',
            'region as operation_region',
            'domain as operation_domain',
            'project as operation_project',
        ]);

        return $orders->leftJoinSub($history, 'order_operation', fn (JoinClause $join) => $join
            ->where('order_operation.operation_history_id', '=', $period));
    }

    public function selectValues(Builder $orders): Builder
    {
        return $this->available() ? $orders->addSelect('order_operation.*') : $orders;
    }

    public function filter(Builder $orders, array $filters, bool $canSelectOperator): void
    {
        $owner = $canSelectOperator ? ($filters['operator_id'] ?? null) : null;
        $region = $filters['region'] ?? '';
        if (! $this->available()) {
            if ($owner !== null || ($region !== '' && $region !== FashionOrderListFilters::UNSET_REGION)) {
                $orders->whereRaw('1 = 0');
            }

            return;
        }

        if ($owner !== null) {
            $orders->where('order_operation.operation_owner_id', (int) $owner);
        }
        if ($region === FashionOrderListFilters::UNSET_REGION) {
            $orders->where(fn ($query) => $query->whereNull('order_operation.operation_region')->orWhere('order_operation.operation_region', ''));
        } elseif ($region !== '') {
            $orders->where('order_operation.operation_region', $region);
        }
    }

    public function operators(Builder $orders): Collection
    {
        if (! $this->available()) {
            return collect();
        }

        return (clone $orders)->toBase()->select('order_operation.operation_owner_id as id')
            ->selectRaw('MAX(order_operation.operation_owner_name) as name')
            ->whereNotNull('order_operation.operation_owner_id')
            ->groupBy('order_operation.operation_owner_id')
            ->orderBy('name')->orderBy('id')->get();
    }

    public function forOrder(FashionLogisticsOrder $order): array
    {
        $snapshot = $this->available()
            ? $this->selectValues($this->join($order->newQuery()->whereKey($order->getKey())))->first()
            : null;

        return self::values($snapshot ?? $order);
    }

    public static function values(FashionLogisticsOrder $order): array
    {
        $matched = $order->operation_history_id !== null;

        return [
            'owner' => $matched ? $order->operation_owner_name : __('fashion_logistics_order_list.operation_history_unmatched'),
            'operation_department' => $order->operation_department,
            'team' => implode(' / ', AssistantDomainStore::normalizeMultiValue($order->operation_team)),
            'region' => AssistantDomainStore::regionLabels()[$order->operation_region] ?? null,
            'shop_domain' => $order->operation_domain,
            'project' => $order->operation_project,
        ];
    }

    private function available(): bool
    {
        $history = new AssistantDomainStoreOperationHistory;

        return $this->available ??= $history->getConnection()->getSchemaBuilder()->hasTable($history->getTable());
    }
}
