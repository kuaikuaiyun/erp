<?php

namespace App\Portals\Assistant;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\AssistantDomainStoreOwnerHistory;
use App\Models\FashionLogisticsOrder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class AssistantFashionStoreAnalyticsService
{
    public function __construct(private readonly AssistantFashionOperationAnalyticsService $operations) {}

    /** @return Builder<FashionLogisticsOrder> */
    public function paidOrders(): Builder
    {
        return FashionLogisticsOrder::query()
            ->whereNotNull('paid_at_utc')
            ->where(function (Builder $paid): void {
                $paid->whereNotIn(DB::raw('LOWER(TRIM(source_platform))'), ['nbc', 'shopyy'])
                    ->orWhere('payment_status', '230');
            });
    }

    /**
     * @param Builder<AssistantDomainStore> $stores Authorized, filtered stores before assignment filtering.
     * @param list<array{date:string,to:string}>|null $dates
     * @return Builder<AssistantDomainStore>
     */
    public function rows(Builder $stores, array $filters, ?array $dates = null): Builder
    {
        if ($filters['operations'] ?? false) {
            return $this->operations->rows($this->paidOrders(), $stores, $filters, $dates);
        }

        $from = CarbonImmutable::parse($filters['from_date'], $filters['timezone'])->startOfDay()->utc();
        $until = CarbonImmutable::parse($filters['to_date'], $filters['timezone'])->startOfDay()->addDay()->utc();

        // Match resolveAt's [from, to) and tie-breaker. A range join alone can duplicate payments.
        $match = AssistantDomainStoreOwnerHistory::query()
            ->select('id')
            ->whereColumn('assistant_domain_store_id', 'fashion_logistics_orders.assistant_domain_store_id')
            ->whereColumn('effective_from', '<=', 'fashion_logistics_orders.paid_at_utc')
            ->where(fn (Builder $q) => $q->whereNull('effective_to')
                ->orWhereColumn('effective_to', '>', 'fashion_logistics_orders.paid_at_utc'))
            ->orderByDesc('effective_from')->orderByDesc('id')->limit(1);

        // A temporary, higher-priority assignment can interrupt an older open history.
        // Payments after it ends belong to a new segment of that older history.
        $interruption = AssistantDomainStoreOwnerHistory::query()
            ->select('id')
            ->whereColumn('assistant_domain_store_id', 'paid_history.assistant_domain_store_id')
            ->whereNotNull('paid_history.owner_user_id')
            ->whereColumn('effective_to', '>', 'effective_from')
            ->whereColumn('effective_to', '<=', 'fashion_logistics_orders.paid_at_utc')
            ->where(fn (Builder $q) => $q->whereColumn('effective_from', '>', 'paid_history.effective_from')
                ->orWhere(fn (Builder $tie) => $tie->whereColumn('effective_from', 'paid_history.effective_from')
                    ->whereColumn('id', '>', 'paid_history.id')))
            ->orderByDesc('effective_to')->limit(1);

        $metrics = $this->paidOrders()
            ->whereIn('fashion_logistics_orders.assistant_domain_store_id', (clone $stores)->reorder()->select('assistant_domain_stores.id'))
            ->where('paid_at_utc', '>=', $from)->where('paid_at_utc', '<', $until)
            ->leftJoin('assistant_domain_store_owner_histories as paid_history',
                fn (JoinClause $join) => $join->where('paid_history.id', '=', $match))
            ->leftJoin('assistant_domain_store_owner_histories as interruption',
                fn (JoinClause $join) => $join->where('interruption.id', '=', $interruption))
            ->select('fashion_logistics_orders.assistant_domain_store_id', 'paid_history.owner_user_id')
            ->selectRaw('CASE WHEN paid_history.owner_user_id IS NOT NULL THEN paid_history.id END AS snapshot_id')
            ->addSelect('interruption.effective_to as resumed_at')
            ->selectRaw('COUNT(*) AS orders_count, COALESCE(SUM(total_amount), 0) AS total_sales')
            ->selectRaw('COALESCE(AVG(total_amount), 0) AS average_order_value, MAX(paid_at_utc) AS last_paid_at, MAX(source_synced_at) AS last_synced_at')
            ->groupBy('fashion_logistics_orders.assistant_domain_store_id', 'paid_history.owner_user_id', 'snapshot_id', 'interruption.effective_to');

        if ($dates !== null) {
            self::groupByPaymentDay($metrics->getQuery(), 'paid_at_utc', $dates);
        }

        // An overlapping, later start takes priority even if the old history has no end.
        $nextStart = AssistantDomainStoreOwnerHistory::query()
            ->selectRaw('MIN(effective_from)')
            ->whereColumn('assistant_domain_store_id', 'snapshot.assistant_domain_store_id')
            ->whereColumn('effective_from', '>', 'fashion_metrics.last_paid_at')
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhereColumn('effective_to', '>', 'effective_from'));

        // Only stores without any payments retain their current owner. Gaps and clears stay unassigned.
        $owner = DB::raw('CASE WHEN fashion_metrics.orders_count IS NULL THEN assistant_domain_stores.owner_user_id ELSE fashion_metrics.owner_user_id END');
        $rows = (clone $stores)
            ->leftJoinSub($metrics, 'fashion_metrics', 'assistant_domain_stores.id', '=', 'fashion_metrics.assistant_domain_store_id')
            ->leftJoin('assistant_domain_store_owner_histories as snapshot', 'snapshot.id', '=', 'fashion_metrics.snapshot_id')
            ->leftJoin((new AdminUser())->getTable().' as report_owner', 'report_owner.id', '=', $owner)
            ->select([
                'assistant_domain_stores.id', 'assistant_domain_stores.shop_name', 'assistant_domain_stores.domain',
                'assistant_domain_stores.site_builder', 'assistant_domain_stores.team', 'assistant_domain_stores.email_purchased',
                'assistant_domain_stores.email_purchase_reminder_exempt', 'assistant_domain_stores.email_purchase_reminder_exempt_reason',
            ])
            ->addSelect([
                'fashion_metrics.orders_count as analytics_orders_count',
                'fashion_metrics.total_sales as analytics_total_sales',
                'fashion_metrics.average_order_value as analytics_average_order_value',
                'fashion_metrics.last_paid_at as analytics_last_paid_at',
                'fashion_metrics.last_synced_at as analytics_last_synced_at',
                'snapshot.effective_from as ownership_from',
                'snapshot.effective_to as ownership_until',
                'fashion_metrics.resumed_at as ownership_resumed_at',
            ])
            ->selectSub($nextStart, 'ownership_next_start')
            ->selectRaw("COALESCE(NULLIF(snapshot.owner_name_snapshot,''), NULLIF(report_owner.name,''), report_owner.username) AS owner_name")
            ->when(($filters['owner_assignment'] ?? '') === 'assigned', fn (Builder $q) => $q->whereNotNull($owner))
            ->when(($filters['owner_assignment'] ?? '') === 'unassigned', fn (Builder $q) => $q->whereNull($owner));

        if ($dates !== null) {
            $rows->addSelect('fashion_metrics.report_date');
        }

        return $rows;
    }

    /** Each cutoff is the next local midnight in UTC. */
    public static function groupByPaymentDay(Query $metrics, string $column, array $dates): void
    {
        $cases = str_repeat("WHEN {$column} < ? THEN ? ", count($dates));
        $bindings = [];
        foreach ($dates as $day) {
            $bindings[] = $day['to'];
            $bindings[] = $day['date'];
        }
        $metrics->selectRaw("CASE {$cases}END AS report_date", $bindings)->groupBy('report_date');
    }

    /** @return array{from:string, to:string, original_from:string, original_to:?string}|null */
    public function ownershipPeriod(AssistantDomainStore $row, array $filters, ?string $date = null): ?array
    {
        if (!$row->ownership_from) {
            return null;
        }

        $zone = $filters['timezone'];
        $originalFrom = CarbonImmutable::parse($row->ownership_from, 'UTC')->setTimezone($zone);
        $originalUntil = $row->ownership_until
            ? CarbonImmutable::parse($row->ownership_until, 'UTC')->setTimezone($zone)
            : null;
        $from = CarbonImmutable::parse($date ?? $filters['from_date'], $zone)->startOfDay()->max($originalFrom);
        $until = CarbonImmutable::parse($date ?? $filters['to_date'], $zone)->startOfDay()->addDay();
        if ($row->ownership_resumed_at) {
            $from = $from->max(CarbonImmutable::parse($row->ownership_resumed_at, 'UTC'));
        }
        if ($originalUntil) {
            $until = $until->min($originalUntil);
        }
        if ($row->ownership_next_start) {
            $until = $until->min(CarbonImmutable::parse($row->ownership_next_start, 'UTC'));
        }

        // Keep the SQL boundary exclusive. Only the displayed final second is inclusive.
        return [
            'from' => $from->setTimezone($zone)->toDateTimeString(),
            'to' => $until->subSecond()->setTimezone($zone)->toDateTimeString(),
            'original_from' => $originalFrom->toDateTimeString(),
            'original_to' => $originalUntil?->subSecond()->toDateTimeString(),
        ];
    }
}
