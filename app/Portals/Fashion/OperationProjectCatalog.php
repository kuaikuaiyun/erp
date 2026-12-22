<?php

namespace App\Portals\Fashion;

use App\Models\Department;
use Illuminate\Support\Collection;

final class OperationProjectCatalog
{
    public const DEFAULT_REPORT_TIMEZONE = '-08:00';

    /** @return array<string, array{name:string,route:string,path:string,departments:list<string>,store_projects:list<string>}> */
    public static function all(): array
    {
        return [
            'fuzhuang' => [
                'name' => '单包服装运营系统',
                'route' => 'fashion',
                'path' => 'fashion',
                'departments' => ['服装运营部门', '单包服装运营部门', '单包服装运营系统'],
                'store_projects' => ['单包服装项目'],
            ],
            'baokuan-fashion' => [
                'name' => '爆款服装运营系统',
                'route' => 'baokuan-fashion',
                'path' => 'baokuan-fashion',
                'departments' => ['爆款服装项目', '爆款服装运营部门', '爆款服装运营系统'],
                'store_projects' => ['爆款服装项目', '爆款服装运营系统'],
            ],
            'baokuan-general' => [
                'name' => '爆款百货运营系统',
                'route' => 'baokuan-general',
                'path' => 'baokuan-general',
                'departments' => ['爆款百货项目', '爆款百货运营部门', '爆款百货运营系统'],
                'store_projects' => ['爆款百货项目', '爆款百货运营系统'],
            ],
            'danbao-general' => [
                'name' => '单包百货运营系统',
                'route' => 'danbao-general',
                'path' => 'danbao-general',
                'departments' => ['单包百货项目', '单包百货', '单包百货运营部门', '单包百货运营系统'],
                'store_projects' => ['单包百货项目', '单包百货', '单包百货运营系统'],
            ],
        ];
    }

    /** @return array{code:string,name:string,route:string,path:string,departments:list<string>,store_projects:list<string>} */
    public static function get(string $code): array
    {
        $project = self::all()[$code] ?? null;
        abort_unless($project, 404);

        return ['code' => $code, ...$project];
    }

    public static function departmentIds(string $code, ?Collection $departments = null): Collection
    {
        $project = self::get($code);
        $roots = ($departments ?? Department::business())->whereIn('name', $project['departments'])
            ->pluck('id')->map(fn ($id): int => (int) $id);
        if ($roots->isEmpty()) {
            return collect();
        }

        $departments ??= Department::business()->get(['id', 'parent_id']);
        $ids = $roots->unique()->values();
        do {
            $children = $departments->whereIn('parent_id', $ids)->pluck('id')->map(fn ($id): int => (int) $id)->diff($ids)->values();
            $before = $ids->count();
            $ids = $ids->merge($children)->unique()->values();
        } while ($ids->count() > $before);

        return $ids;
    }

    public static function route(array $project, string $page): string
    {
        return $project['route'].'.'.$page;
    }

    /** @return array{store_fee:float, profit_rmb:float} */
    public static function generalReportFees(array $formula, float $revenue, float $actualSpend, float $miscRmb, float $exemptRevenue = 0.0, float $marginAdjustment = 0.0): array
    {
        // 实际广告费已包含服务费。店铺手续费保留原始精度参与毛利计算。
        $storeFee = ($revenue - $exemptRevenue) * $formula['store_fee_rate'];
        $profit = ($revenue * $formula['gross_margin_rate'] + $marginAdjustment - $actualSpend - $storeFee)
            * $formula['usd_to_rmb_rate'] - $miscRmb;

        return [
            'store_fee' => round($storeFee, 2),
            'profit_rmb' => round($profit, 2),
        ];
    }

    public static function supportsMiscFeeRmb(string $code): bool
    {
        return array_key_exists($code, self::all());
    }

    public static function usdToRmbRate(string $code): ?float
    {
        return self::supportsMiscFeeRmb($code) ? 6.5 : null;
    }

    /** @return array{gross_margin_rate:float,store_fee_rate:float,usd_to_rmb_rate:float,exempt_region?:string,department_margin_rates?:array<string,float>}|null */
    public static function performanceFormula(string $code): ?array
    {
        return match ($code) {
            'fuzhuang' => ['gross_margin_rate' => 0.625, 'store_fee_rate' => 0.01, 'usd_to_rmb_rate' => 6.5, 'exempt_region' => '郑州'],
            'danbao-general' => ['gross_margin_rate' => 0.625, 'store_fee_rate' => 0.01, 'usd_to_rmb_rate' => 6.5],
            'baokuan-fashion' => ['gross_margin_rate' => 0.50, 'store_fee_rate' => 0.01, 'usd_to_rmb_rate' => 6.5],
            'baokuan-general' => ['gross_margin_rate' => 0.45, 'store_fee_rate' => 0.01, 'usd_to_rmb_rate' => 6.5, 'department_margin_rates' => ['孵化二部' => 0.65]],
            default => null,
        };
    }

    public static function departmentFormula(array $formula, string $department): array
    {
        foreach ($formula['department_margin_rates'] ?? [] as $name => $margin) {
            if (str_contains($department, $name)) {
                $formula['gross_margin_rate'] = $margin;
                break;
            }
        }
        if (isset($formula['exempt_region']) && str_contains($department, $formula['exempt_region'])) {
            $formula['store_fee_rate'] = 0.0;
        }

        return $formula;
    }

    /** @return list<string> */
    public static function storeProjectNames(array $project): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($name): string => trim((string) $name),
            $project['store_projects'] ?? [$project['name']]
        ))));
    }

    public static function shortName(string $code): string
    {
        return match ($code) {
            'fuzhuang' => '单包服装',
            'danbao-general' => '单包百货',
            'baokuan-fashion' => '爆款服装',
            'baokuan-general' => '爆款百货',
            default => self::get($code)['name'],
        };
    }
}
