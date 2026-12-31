<?php

namespace App\Portals\Assistant;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\AssistantDomainStoreOperationHistory;
use App\Models\Department;
use App\Models\FashionLogisticsOrder;
use App\Portals\Fashion\OperationProjectCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/** Payment-time statistics for the four store analytics pages. Store queries must already be authorized. */
final class AssistantFashionOperationAnalyticsService
{
    public const UNSET = '__unset__';

    /** Historical labels apply here only. Other reports retain their own project definitions. */
    public function projectNames(string $code): array
    {
        $aliases = match ($code) {
            'fuzhuang' => ['单包服装', '深圳单包服装', 'shopline单包服装项目', '索引单包服装项目', '郑州单包项目', '郑州-单包项目'],
            'danbao-general' => ['深圳单包百货'],
            'baokuan-fashion' => ['爆款服装'],
            'baokuan-general' => ['爆款百货', '深圳爆款百货'],
            default => abort(404),
        };

        return [...OperationProjectCatalog::storeProjectNames(OperationProjectCatalog::get($code)), ...$aliases];
    }

    private function bounds(array $filters): array
    {
        return [
            CarbonImmutable::parse($filters['from_date'], $filters['timezone'])->startOfDay()->utc(),
            CarbonImmutable::parse($filters['to_date'], $filters['timezone'])->startOfDay()->addDay()->utc(),
        ];
    }

    private function periods(array $filters): Builder
    {
        [$from, $until] = $this->bounds($filters);

        return AssistantDomainStoreOperationHistory::query()
            ->whereIn(DB::raw('TRIM(project)'), $filters['projects'])
            ->where('effective_from', '<', $until)
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $from));
    }

    public function candidates(Builder $authorized, array $filters): Builder
    {
        // Keep transferred-out stores in scope for historical payments, including CSV batches.
        return $authorized->where(fn (Builder $q) => $q
            ->whereIn(DB::raw('TRIM(assistant_domain_stores.project)'), $filters['projects'])
            ->orWhereIn('assistant_domain_stores.id', $this->periods($filters)->select('assistant_domain_store_id')))
            ->when(($filters['platform'] ?? '') !== '', fn (Builder $q) =>
                $q->whereRaw('LOWER(TRIM(assistant_domain_stores.site_builder)) = ?', [$filters['platform']]));
    }

    public function teams(Builder $stores, array $filters): array
    {
        $teams = [];
        $history = $this->periods($filters)
            ->whereIn('assistant_domain_store_id', (clone $stores)->select('assistant_domain_stores.id'));
        $current = (clone $stores)->whereIn(DB::raw('TRIM(assistant_domain_stores.project)'), $filters['projects']);
        foreach ([$history, $current] as $query) {
            foreach ($query->toBase()->pluck('team') as $value) {
                foreach (AssistantDomainStore::normalizeMultiValue($value) as $team) {
                    $teams[$team] = $team;
                }
            }
        }
        natcasesort($teams);

        return array_values($teams);
    }

    private function matchedPayments(Builder $paid, Builder $stores, array $filters, bool $allDates = false): Query
    {
        $db = $paid->getModel()->getConnection();
        // Despite its legacy name, paid_at_utc stores Shanghai wall time. Keep the indexed
        // range in storage time and convert the instant once for history and display.
        $instant = $db->getDriverName() === 'sqlite'
            ? "datetime(paid_at_utc, '-8 hours')"
            : 'DATE_SUB(paid_at_utc, INTERVAL 8 HOUR)';
        if (!$allDates) {
            [$from, $until] = $this->bounds($filters);
            $paid->where('paid_at_utc', '>=', $from->setTimezone('Asia/Shanghai')->toDateTimeString())
                ->where('paid_at_utc', '<', $until->setTimezone('Asia/Shanghai')->toDateTimeString());
        }

        $revenue = FashionLogisticsOrder::reportRevenueSql($filters['project_code']);
        $paid->whereIn('assistant_domain_store_id', (clone $stores)->reorder()->select('assistant_domain_stores.id'))
            ->select(['assistant_domain_store_id', 'source_synced_at'])
            ->selectRaw("{$instant} as paid_instant, {$revenue} as revenue");

        // Check uniqueness across ALL projects before considering the project filter.
        $table = (new AssistantDomainStoreOperationHistory())->getTable();
        $match = $db->table($table.' as periods')->selectRaw('MAX(periods.id)')
            ->whereColumn('periods.assistant_domain_store_id', 'payments.assistant_domain_store_id')
            ->whereColumn('periods.effective_from', '<=', 'payments.paid_instant')
            ->where(fn (Query $q) => $q->whereNull('periods.effective_to')
                ->orWhereColumn('periods.effective_to', '>', 'payments.paid_instant'))
            ->havingRaw('COUNT(*) = 1');

        return $db->query()->fromSub($paid, 'payments')
            ->leftJoin($table.' as matched', fn (JoinClause $join) => $join->where('matched.id', '=', $match));
    }

    /**
     * Restrict an order query to the single, unambiguous operation snapshot
     * that was active when the order was paid. This is the same project
     * attribution used by store analytics and keeps the operation report from
     * falling back to the store's current project or change-log approximation.
     */
    public function scopeProjectPayments(Builder $paid, array $filters): Builder
    {
        $db = $paid->getModel()->getConnection();
        $ordersTable = $paid->getModel()->getTable();
        $historyTable = (new AssistantDomainStoreOperationHistory())->getTable();
        $instant = $db->getDriverName() === 'sqlite'
            ? "datetime({$ordersTable}.paid_at_utc, '-8 hours')"
            : "DATE_SUB({$ordersTable}.paid_at_utc, INTERVAL 8 HOUR)";
        $match = $db->table($historyTable.' as periods')
            ->selectRaw('MAX(periods.id)')
            ->whereColumn('periods.assistant_domain_store_id', $ordersTable.'.assistant_domain_store_id')
            ->whereRaw('periods.effective_from <= '.$instant)
            ->where(fn (Query $q) => $q->whereNull('periods.effective_to')
                ->orWhereRaw('periods.effective_to > '.$instant))
            ->havingRaw('COUNT(*) = 1');

        return $paid->whereExists(function (Query $snapshot) use ($historyTable, $match, $filters): void {
            $snapshot->from($historyTable.' as matched')
                ->whereRaw('matched.id = ('.$match->toSql().')')
                ->whereIn(DB::raw('TRIM(matched.project)'), $filters['projects']);
            $snapshot->addBinding($match->getBindings(), 'where');
        });
    }

    /** Reminder eligibility stays with the current store, independent of the report date range. */
    public function reminderMetrics(Builder $paid, Builder $current, array $filters): Query
    {
        return $this->matchedPayments($paid, $current, $filters, allDates: true)
            ->whereIn(DB::raw('TRIM(matched.project)'), $filters['projects'])
            ->select('payments.assistant_domain_store_id')
            ->selectRaw('COUNT(*) orders_count, COALESCE(SUM(payments.revenue), 0) total_sales')
            ->groupBy('payments.assistant_domain_store_id');
    }

    /** Missing, overlapping and blank-project histories are excluded from sales, never assigned to today's owner. */
    public function unmatchedCount(Builder $paid, Builder $stores, array $filters): int
    {
        return $this->matchedPayments($paid, $stores, $filters)
            ->where(fn (Query $q) => $q->whereNull('matched.project')->orWhereRaw("TRIM(matched.project) = ''"))
            ->count();
    }

    public function rows(Builder $paid, Builder $stores, array $filters, ?array $dates): Builder
    {
        $metrics = $this->matchedPayments($paid, $stores, $filters)
            ->select('payments.assistant_domain_store_id', 'matched.id as snapshot_id')
            ->selectRaw('COUNT(*) as orders_count, COALESCE(SUM(payments.revenue), 0) as total_sales,
                AVG(COALESCE(payments.revenue, 0)) as average_order_value, MAX(payments.paid_instant) as last_paid_at,
                MAX(payments.source_synced_at) as last_synced_at')
            ->groupBy('payments.assistant_domain_store_id', 'matched.id');
        if ($dates !== null) {
            AssistantFashionStoreAnalyticsService::groupByPaymentDay($metrics, 'payments.paid_instant', $dates);
        }

        // A null store ID means no payments. A null snapshot ID can instead mean an
        // unmatched payment, which must not turn into a zero-sales current store.
        $empty = 'fashion_metrics.assistant_domain_store_id IS NULL';
        $field = static fn (string $name): string =>
            "CASE WHEN {$empty} THEN assistant_domain_stores.{$name} ELSE snapshot.{$name} END";
        $owner = $field('owner_user_id');
        $rows = (clone $stores)
            ->leftJoinSub($metrics, 'fashion_metrics', 'assistant_domain_stores.id', '=', 'fashion_metrics.assistant_domain_store_id')
            ->leftJoin((new AssistantDomainStoreOperationHistory())->getTable().' as snapshot', 'snapshot.id', '=', 'fashion_metrics.snapshot_id')
            ->leftJoin((new AdminUser())->getTable().' as report_owner', 'report_owner.id', '=', DB::raw($owner))
            ->leftJoin((new Department())->getTable().' as current_department', 'current_department.id', '=', 'assistant_domain_stores.owner_operation_department_id')
            ->where(function (Builder $q) use ($filters) {
                $q->where(function (Builder $history) use ($filters) {
                    $history->whereNotNull('fashion_metrics.assistant_domain_store_id');
                    $this->filterFields($history, 'snapshot', $filters);
                })->orWhere(function (Builder $current) use ($filters) {
                    $current->whereNull('fashion_metrics.assistant_domain_store_id');
                    $this->filterFields($current, 'assistant_domain_stores', $filters);
                });
            })
            ->select([
                'assistant_domain_stores.id', 'assistant_domain_stores.site_builder', 'assistant_domain_stores.email_purchased',
                'assistant_domain_stores.shop_name as current_shop_name', 'assistant_domain_stores.domain as current_domain',
                'assistant_domain_stores.project as current_project',
                'assistant_domain_stores.email_purchase_reminder_exempt', 'assistant_domain_stores.email_purchase_reminder_exempt_reason',
                'fashion_metrics.orders_count as analytics_orders_count', 'fashion_metrics.total_sales as analytics_total_sales',
                'fashion_metrics.average_order_value as analytics_average_order_value',
                'fashion_metrics.last_paid_at as analytics_last_paid_at', 'fashion_metrics.last_synced_at as analytics_last_synced_at',
                'snapshot.effective_from as ownership_from', 'snapshot.effective_to as ownership_until',
            ])
            ->selectRaw("CASE WHEN {$empty} THEN current_department.name ELSE snapshot.operation_department_name_snapshot END AS operation_department_name")
            ->selectRaw("COALESCE(NULLIF(snapshot.owner_name_snapshot,''), NULLIF(report_owner.name,''), report_owner.username) as owner_name")
            ->when($filters['owner_assignment'] === 'assigned', fn (Builder $q) => $q->whereNotNull(DB::raw($owner)))
            ->when($filters['owner_assignment'] === 'unassigned', fn (Builder $q) => $q->whereNull(DB::raw($owner)));

        foreach (['shop_name', 'domain', 'project', 'team', 'region'] as $name) {
            $rows->selectRaw($field($name).' as '.$name);
        }
        if ($dates !== null) {
            $rows->addSelect('fashion_metrics.report_date');
        }

        return $rows;
    }

    /** Compare columns on their own tables. MySQL can assign different collations to current and historical fields. */
    private function filterFields(Builder $rows, string $source, array $filters): void
    {
        $rows->whereIn(DB::raw("TRIM({$source}.project)"), $filters['projects']);
        foreach (['shop_name', 'domain'] as $name) {
            if ($filters[$name] !== '') {
                $rows->where($source.'.'.$name, 'like', '%'.$filters[$name].'%');
            }
        }
        if ($filters['region'] === self::UNSET) {
            $rows->whereRaw("COALESCE(TRIM({$source}.region), '') = ''");
        } elseif ($filters['region'] !== '') {
            $rows->where($source.'.region', $filters['region']);
        }
        if ($filters['team']) {
            $rows->where(function (Builder $teams) use ($source, $filters) {
                foreach ($filters['team'] as $team) {
                    if ($team === self::UNSET) {
                        $teams->orWhereNull($source.'.team')->orWhereJsonLength($source.'.team', '=', 0);
                    } else {
                        $teams->orWhereJsonContains($source.'.team', $team);
                    }
                }
            });
        }
    }
}
