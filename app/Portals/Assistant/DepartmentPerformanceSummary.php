<?php

namespace App\Portals\Assistant;

use App\Models\Department;
use App\Portals\Fashion\OperationProjectCatalog;
use Illuminate\Support\Collection;

final class DepartmentPerformanceSummary
{
    public static function projects(string $portal, Collection $menus, bool $admin): array
    {
        $prefix = match ($portal) {
            'zhuli' => '/assistant',
            'yunying-kanban' => '/operation-dashboard',
            default => null,
        };
        if (!$prefix) {
            return [];
        }
        $codes = array_keys(OperationProjectCatalog::all());
        if ($admin) {
            return $codes;
        }
        $allowed = [];
        foreach ($menus as $menu) {
            if (!$menu->is_enabled || parse_url((string) $menu->path, PHP_URL_PATH) !== $prefix.'/fashion-operation-reports') {
                continue;
            }
            parse_str((string) parse_url($menu->path, PHP_URL_QUERY), $query);
            $allowed[] = $query['project_code'] ?? 'fuzhuang';
        }

        return array_intersect($codes, $allowed);
    }

    public static function managers(Collection $ids): Collection
    {
        return Department::business()->whereIn('id', $ids->filter()->unique())
            ->with(['departmentMembers' => fn ($members) => $members
                ->wherePivot('position', Department::POSITION_MANAGER)
                ->where(fn ($q) => $q->whereNull('employment_status')->orWhere('employment_status', '!=', 'resigned'))
                ->select(['admin_users.id', 'admin_users.name', 'admin_users.username'])])
            ->get(['id'])->mapWithKeys(fn ($dept) => [$dept->id => $dept->departmentMembers
                ->map(fn ($user) => $user->name ?: $user->username)->implode('、')]);
    }

    public static function project(string $code, Collection $rows, Collection $managers, float $rate, ?array $formula = null, bool $accountTimezoneMode = false): array
    {
        $formula ??= $code === 'shopify'
            ? ['profit_roi' => 1.0, 'store_fee_rate' => 0.0]
            : OperationProjectCatalog::performanceFormula($code);
        $formula['usd_to_rmb_rate'] = $rate;
        $rows = $rows->map(function (array $row) use ($formula, $accountTimezoneMode) {
            $formula = OperationProjectCatalog::departmentFormula($formula, $row['department'], $row['department_id']);
            // 实际广告费含服务费，计算毛利时只扣一次。
            $actual = $row['ad_spend'];
            $fees = $accountTimezoneMode
                ? self::usdFees($formula, $row['revenue'], $actual, (float) ($row['misc_fee_usd'] ?? 0), (float) ($row['other_cost_usd'] ?? 0))
                : OperationProjectCatalog::generalReportFees($formula, $row['revenue'], $actual, $row['misc_fee_rmb'], 0.0, -((float) ($row['other_cost_usd'] ?? 0)));
            $row['ad_spend'] = round($actual - $row['service_fee'], 2);

            return array_replace($row, $fees);
        });
        $groups = $rows->groupBy(fn ($row) => $row['department_id'] ?: 'legacy:'.$row['department'])
            ->map(function (Collection $members) use ($managers, $accountTimezoneMode) {
                $first = $members->first();
                $media = $members->flatMap(fn ($row) => $row['media'])->pluck('name')->unique();
                return [
                    'department' => $first['department'],
                    'manager' => $managers->get($first['department_id']) ?: '—',
                    'media' => $media->count() > 1 ? '合并媒体' : ($media->first() ?: '—'),
                ] + self::metrics($members, $accountTimezoneMode);
            })->sortByDesc('order_count')->values();

        return [
            'name' => $code === 'shopify' ? 'Shopify订阅项目' : OperationProjectCatalog::shortName($code),
            'formula' => $formula,
            'rows' => $groups,
            'total' => self::metrics($rows, $accountTimezoneMode),
        ];
    }

    /** @return array{store_fee:float,profit_usd:float} */
    private static function usdFees(array $formula, float $revenue, float $actualSpend, float $miscUsd, float $otherCostUsd = 0.0): array
    {
        $storeFee = $revenue * (float) ($formula['store_fee_rate'] ?? 0);
        $profit = $revenue / max((float) ($formula['profit_roi'] ?? 1), 0.0001)
            - $actualSpend - $storeFee - $miscUsd - $otherCostUsd;

        return ['store_fee' => round($storeFee, 2), 'profit_usd' => round($profit, 2)];
    }

    private static function metrics(Collection $rows, bool $accountTimezoneMode = false): array
    {
        $orders = (int) $rows->sum('order_count');
        $sales = round($rows->sum('revenue'), 2);
        $actualSpend = round($rows->sum('ad_spend') + $rows->sum('service_fee'), 2);
        $firstOrders = (int) $rows->sum('first_total_orders');
        $firstRevenue = round((float) $rows->sum('first_total_revenue'), 2);
        $firstCost = round((float) $rows->sum('first_total_cost'), 2);
        $firstAdSpend = round((float) $rows->sum('first_ad_spend'), 2);

        return [
            'order_count' => $orders,
            'first_order_count' => (int) $rows->sum('first_order_count'),
            'renewal_order_count' => (int) $rows->sum('renewal_order_count'),
            'first_subscription_orders' => (int) $rows->sum('first_subscription_orders'),
            'first_total_orders' => $firstOrders,
            'first_subscription_rate' => $firstOrders > 0 ? (float) $rows->sum('first_subscription_orders') / $firstOrders : null,
            'first_total_revenue' => $firstRevenue,
            'first_average_order_value' => $firstOrders > 0 ? $firstRevenue / $firstOrders : null,
            'first_total_cost' => $firstCost,
            'first_loss_rate' => $firstCost > 0 ? ($firstRevenue - $firstAdSpend - $firstCost) / $firstCost : null,
            'actual_ad_spend' => round((float) $rows->sum('actual_ad_spend'), 2),
            'renewal_orders' => (int) $rows->sum('renewal_orders'),
            'renewal_revenue' => round((float) $rows->sum('renewal_revenue'), 2),
            'revenue' => $sales,
            'aov' => $orders > 0 ? $sales / $orders : null,
            'ad_spend' => round($rows->sum('ad_spend'), 2),
            'service_fee' => round($rows->sum('service_fee'), 2),
            'store_fee' => round($rows->sum('store_fee'), 2),
            'misc_fee_rmb' => round($rows->sum('misc_fee_rmb'), 2),
            'product_cost_usd' => round($rows->sum('product_cost_usd'), 2),
            'roi' => $actualSpend > 0 ? $sales / $actualSpend : null,
            'first_roi' => $rows->sum('first_ad_spend') > 0 ? round((float) $rows->sum('first_revenue') / (float) $rows->sum('first_ad_spend'), 4) : null,
            $accountTimezoneMode ? 'profit_usd' : 'profit_rmb' => round($rows->sum($accountTimezoneMode ? 'profit_usd' : 'profit_rmb'), 2),
        ];
    }
}
