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

    public static function project(string $code, Collection $rows, Collection $managers, float $rate): array
    {
        $formula = OperationProjectCatalog::performanceFormula($code);
        $formula['usd_to_rmb_rate'] = $rate;
        $rows = $rows->map(function (array $row) use ($formula, $rate) {
            $formula = OperationProjectCatalog::departmentFormula($formula, $row['department']);
            // 实际广告费含服务费，计算毛利时只扣一次。
            $actual = $row['ad_spend'];
            $fees = OperationProjectCatalog::generalReportFees($formula, $row['revenue'], $actual, $row['misc_fee_rmb']);
            $row['ad_spend'] = round($actual - $row['service_fee'], 2);
            $row['total_cost_usd'] = round($actual + $row['misc_fee_rmb'] / $rate, 2);

            return array_replace($row, $fees);
        });
        $groups = $rows->groupBy(fn ($row) => $row['department_id'] ?: 'legacy:'.$row['department'])
            ->map(function (Collection $members) use ($managers) {
                $first = $members->first();
                $media = $members->flatMap(fn ($row) => $row['media'])->pluck('name')->unique();
                return [
                    'department' => $first['department'],
                    'manager' => $managers->get($first['department_id']) ?: '—',
                    'media' => $media->count() > 1 ? '合并媒体' : ($media->first() ?: '—'),
                ] + self::metrics($members);
            })->sortByDesc('order_count')->values();

        return [
            'name' => OperationProjectCatalog::shortName($code),
            'formula' => $formula,
            'rows' => $groups,
            'total' => self::metrics($rows),
        ];
    }

    private static function metrics(Collection $rows): array
    {
        $orders = (int) $rows->sum('order_count');
        $sales = round($rows->sum('revenue'), 2);
        $cost = round($rows->sum('total_cost_usd'), 2);
        $eligible = $rows->where('total_cost_usd', '>', 0)->sum('revenue');

        return [
            'order_count' => $orders,
            'revenue' => $sales,
            'aov' => $orders > 0 ? $sales / $orders : null,
            'ad_spend' => round($rows->sum('ad_spend'), 2),
            'service_fee' => round($rows->sum('service_fee'), 2),
            'store_fee' => round($rows->sum('store_fee'), 2),
            'misc_fee_rmb' => round($rows->sum('misc_fee_rmb'), 2),
            'roi' => $cost > 0 ? $eligible / $cost : null,
            'profit_rmb' => round($rows->sum('profit_rmb'), 2),
        ];
    }
}
