<?php

namespace App\Portals\Fashion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AssistantOperationMiscFee;
use App\Models\AssistantDomainStoreOwnerHistory;
use App\Models\AssistantDomainStoreOperationHistory;
use App\Models\AssistantShopifyStoreOrder;
use App\Models\FashionAdvertisingReport;
use App\Models\FashionLogisticsOrder;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\ShopifyAnalyticsReferenceRateService;
use App\Portals\Fashion\OperationProjectCatalog;
use App\Portals\Fashion\ReportRevenueRates;
use App\Portals\Fashion\ReportStoreProjects;
use App\Services\DepartmentAuthorizationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PerformanceReportController extends Controller
{
    private array $project;

    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly DepartmentAuthorizationService $departmentAuthorization,
        private readonly ShopifyAnalyticsReferenceRateService $referenceRates,
        private readonly ReportStoreProjects $storeProjects,
    ) {}

    public function index(Request $request): Response|View
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        $this->setProject($request, $context);

        $timezoneOptions = $this->timezoneOptions();
        $siteBuilderOptions = $this->siteBuilderOptions();
        $supportsDepartmentFilter = in_array($this->project['code'], ['fuzhuang', 'danbao-general', 'baokuan-fashion', 'baokuan-general'], true);
        $validated = $request->validate([
            'department_id' => [Rule::excludeIf(! $supportsDepartmentFilter), 'nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'timezone' => ['nullable', Rule::in(array_keys($timezoneOptions))],
            'site_builder' => ['nullable', Rule::in(array_keys($siteBuilderOptions))],
            'operator_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'in:20,50,100'],
            'exchange_rate' => [Rule::excludeIf($this->project['code'] !== 'danbao-general'), 'nullable', 'numeric', 'decimal:0,6', 'between:0.000001,999999'],
        ], ['exchange_rate.*' => '请输入大于 0 且不超过 999999 的汇率，最多保留 6 位小数。']);

        $timezone = (string) ($validated['timezone'] ?? OperationProjectCatalog::DEFAULT_REPORT_TIMEZONE);
        $month = now($timezone);
        $dateFrom = $validated['date_from'] ?? $month->copy()->startOfMonth()->toDateString();
        $dateTo = $validated['date_to'] ?? $month->copy()->endOfMonth()->toDateString();
        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }
        $storageFrom = CarbonImmutable::parse($dateFrom.' 00:00:00', $timezone)->setTimezone('Asia/Shanghai')->format('Y-m-d H:i:s');
        $storageTo = CarbonImmutable::parse($dateTo.' 23:59:59', $timezone)->setTimezone('Asia/Shanghai')->format('Y-m-d H:i:s');

        $user = $context['user'];
        $connection = config('admin.database.connection') ?: config('database.default');
        $storeTable = 'assistant_domain_stores';
        $userTable = config('admin.database.users_table');
        $orderTable = (new FashionLogisticsOrder)->getTable();
        $nameIdentities = DB::connection($connection)->table($userTable)
            ->whereNotNull('name')->whereRaw("TRIM(name) <> ''")
            ->selectRaw('id as owner_id, LOWER(TRIM(name)) as identity');
        $usernameIdentities = DB::connection($connection)->table($userTable)
            ->whereNotNull('username')->whereRaw("TRIM(username) <> ''")
            ->selectRaw('id as owner_id, LOWER(TRIM(username)) as identity');
        $identityMap = DB::connection($connection)->query()
            ->fromSub($nameIdentities->unionAll($usernameIdentities), 'operator_identities')
            ->selectRaw('MIN(owner_id) as owner_id, identity')->groupBy('identity');
        // Resolve the store owner at the order timestamp. This keeps historical
        // orders with the operator who owned the store when the order was paid,
        // while preserving the current-owner fallback for stores without a
        // recorded timeline.
        $usesOperationHistory = in_array($this->project['code'], ['fuzhuang', 'danbao-general'], true);
        $resolvedOwnerSql = $usesOperationHistory
            ? 'operation_history.operation_owner_id'
            : $this->historicalOwnerSql();
        // Both platforms store their China-normalized payment time in this legacy
        // column. The selected report timezone is applied below for date grouping.
        $orderTimestampSql = 'orders.paid_at_utc';
        $projectDepartmentIds = $this->fashionDepartmentIds();
        $managedDepartmentIds = $this->departmentAuthorization->managedDepartmentIds($user)
            ->intersect($projectDepartmentIds)->values();
        $canSelectOperator = $user->isAdministrator() || $managedDepartmentIds->isNotEmpty();
        $operators = $this->reportOperators($user, $managedDepartmentIds);
        // 人员筛选排除离职账号，部门及历史业绩仍按原有可见范围统计。
        $selectableOperators = $operators->keyBy('id');
        $departmentOptions = collect();
        $operatorDepartments = [];
        $selectedDepartmentId = (int) ($validated['department_id'] ?? 0);
        if ($supportsDepartmentFilter && $canSelectOperator) {
            // 尚未绑定店铺的项目也能按项目部门选择人员。
            if ($user->isAdministrator() && $operators->isEmpty()) {
                $operators = $this->departmentOperators($managedDepartmentIds);
            }
            if ($user->isAdministrator()) {
                // 已提报人员即使后来解除店铺绑定，仍可按人查询历史广告费。
                $submitters = AdminUser::query()
                    ->whereIn('id', $this->approvedAdvertisingQuery($dateFrom, $dateTo)->select('submitter_id'))
                    ->whereNotIn('id', $operators->modelKeys())
                    ->get(['id', 'name', 'username', 'employment_status']);
                $operators = $operators->merge($submitters)->sortBy('name')->values();
            }
            $selectableOperators = $operators->reject(fn (AdminUser $operator) => $operator->employment_status === 'resigned')->keyBy('id');
            $operators->load(['departments' => fn ($query) => $query->whereIn('admin_roles.id', $projectDepartmentIds)
                ->select('admin_roles.id', 'admin_roles.name')]);
            foreach ($operators as $operator) {
                $department = $this->reportDepartment($operator);
                if (! $department || ! $managedDepartmentIds->contains($department->id)) {
                    continue;
                }
                if ($selectableOperators->has($operator->id)) {
                    $departmentOptions->put($department->id, $department->name);
                }
                $operatorDepartments[$operator->id] = (int) $department->id;
            }
        }
        if ($selectedDepartmentId) {
            abort_unless($departmentOptions->has($selectedDepartmentId), 403, '无权查看该部门的业绩数据。');
        }
        $selectedOperatorId = ! empty($validated['operator_id']) ? (int) $validated['operator_id'] : null;
        if ($selectedOperatorId !== null) {
            abort_unless($canSelectOperator && $selectableOperators->has($selectedOperatorId), 403, '无权查看该运营人员的业绩数据。');
        }

        if ($selectedDepartmentId && $selectedOperatorId) {
            abort_unless(($operatorDepartments[$selectedOperatorId] ?? null) === $selectedDepartmentId, 403, '该运营人员不属于所选部门。');
        }

        if ($this->project['code'] === 'kunpeng-shopify') {
            return $this->shopifyIndex(
                $context,
                $validated,
                $timezoneOptions,
                $timezone,
                $dateFrom,
                $dateTo,
                $user,
                $connection,
                $identityMap,
                $resolvedOwnerSql,
                $operators,
                $canSelectOperator,
                $selectedOperatorId,
                $siteBuilderOptions,
            );
        }

        $base = DB::connection($connection)->table($orderTable.' as orders')
            ->join($storeTable.' as stores', 'stores.id', '=', 'orders.assistant_domain_store_id');
        if ($usesOperationHistory) {
            $this->joinOperationHistory($base, $connection, 'orders.paid_at_utc');
        } else {
            $this->joinOwnerHistory($base, $connection, 'orders.paid_at_utc', legacyChinaWallTime: true);
        }
        $base
            ->leftJoinSub($identityMap, 'owner_identity', fn ($join) => $join->on('owner_identity.identity', '=', DB::raw('LOWER(TRIM(stores.user_name))')))
            ->leftJoin($userTable.' as owners', 'owners.id', '=', DB::raw($resolvedOwnerSql))
            ->whereNotNull('orders.paid_at_utc')
            ->whereBetween(DB::raw($orderTimestampSql), [$storageFrom, $storageTo]);

        if ($usesOperationHistory) {
            $base->whereNotNull('operation_history.operation_history_id')
                ->whereIn(DB::raw('TRIM(operation_history.operation_project)'), OperationProjectCatalog::storeProjectNames($this->project));
        } else {
            $this->storeProjects->stores($base, $this->project, 'stores.', $storageFrom, $storageTo);
            $this->storeProjects->payments($base, $this->project, $storageFrom, $storageTo, 'orders.');
        }
        $base->whereRaw("LOWER(TRIM(orders.source_platform)) = CASE WHEN LOWER(TRIM(stores.site_builder)) = 'xshopy' THEN 'xshoppy' ELSE LOWER(TRIM(stores.site_builder)) END");
        $base->where(function ($paid): void {
            $paid->whereNotIn(DB::raw('LOWER(TRIM(orders.source_platform))'), ['nbc', 'shopyy'])
                ->orWhere('orders.payment_status', '230');
        });

        $selectedSiteBuilder = (string) ($validated['site_builder'] ?? '');
        if ($selectedSiteBuilder !== '') {
            $this->applyPerformancePlatformFilter($base, $selectedSiteBuilder);
        }

        if ($selectedDepartmentId) {
            $ids = $selectedOperatorId ? [$selectedOperatorId] : array_keys($operatorDepartments, $selectedDepartmentId, true);
            $base->whereIn(DB::raw($resolvedOwnerSql), $ids);
        } elseif (! $user->isAdministrator() || $selectedOperatorId !== null) {
            $scopeOperators = $selectedOperatorId !== null
                ? $operators->filter(fn (AdminUser $operator): bool => (int) $operator->getKey() === $selectedOperatorId)
                : $operators;
            $ownerIds = $scopeOperators->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
            $base->where(function ($binding) use ($ownerIds, $resolvedOwnerSql): void {
                if ($ownerIds !== []) {
                    $binding->whereIn(DB::raw($resolvedOwnerSql), $ownerIds);
                } else {
                    $binding->whereRaw('1 = 0');
                }
            });
        }

        $revenueSql = FashionLogisticsOrder::reportRevenueSql($this->project['code'], aliased: true);
        $summary = (clone $base)->selectRaw(
            "COUNT(*) as order_count, COALESCE(SUM({$revenueSql}), 0) as revenue, COUNT(DISTINCT stores.id) as store_count"
        )->first();

        // The offset is restricted by timezoneOptions(), so it is safe to embed. Using two
        // parameter placeholders makes MySQL ONLY_FULL_GROUP_BY treat SELECT/GROUP BY as
        // different expressions even when both bound values are identical.
        $reportDateSql = "DATE(CONVERT_TZ({$orderTimestampSql}, '+08:00', '{$timezone}'))";
        $rows = (clone $base)
            ->selectRaw($reportDateSql.' as report_date')
            ->addSelect([
                'stores.id as store_id',
                'stores.shop_name',
                'stores.domain',
                'stores.site_builder',
                'owners.name as owner_name',
                'owners.username as owner_username',
            ])
            ->selectRaw($resolvedOwnerSql.' as owner_user_id')
            ->selectRaw("COUNT(*) as order_count, COALESCE(SUM({$revenueSql}), 0) as revenue")
            ->groupByRaw($reportDateSql.', stores.id, stores.shop_name, stores.domain, stores.site_builder, '.$resolvedOwnerSql.', owners.name, owners.username');

        $operatorDailyRevenue = (clone $base)
            ->selectRaw($reportDateSql.' as report_date, '.$resolvedOwnerSql." as owner_user_id, COUNT(*) as order_count, COALESCE(SUM({$revenueSql}),0) revenue")
            ->whereRaw($resolvedOwnerSql.' IS NOT NULL')
            ->groupByRaw($reportDateSql.', '.$resolvedOwnerSql)
            ->get()->keyBy(fn ($item) => (int) $item->owner_user_id.'|'.$item->report_date);
        $adOperatorIds = match (true) {
            $selectedOperatorId !== null => [$selectedOperatorId],
            $selectedDepartmentId > 0 => array_keys($operatorDepartments, $selectedDepartmentId, true),
            default => $operators->pluck('id')->all(),
        };
        $approvedReports = $this->approvedAdvertisingQuery($dateFrom, $dateTo)
            ->whereIn('submitter_id', $adOperatorIds)
            ->select(['id', 'submitter_id', 'report_date'])
            ->with(['adSpendEntries' => function ($entries) use ($selectedSiteBuilder, $connection, $storeTable) {
                $entries->select(['id', 'fashion_advertising_report_id', 'media', 'store_domain',
                    'book_spend_usd', 'actual_spend_usd', 'misc_fee_rmb']);
                if ($selectedSiteBuilder !== '') {
                    $stores = DB::connection($connection)->table($storeTable.' as stores')->select('stores.id');
                    $this->filterStorePlatform($stores, $selectedSiteBuilder);
                    $entries->whereIn('assistant_domain_store_id', $stores);
                }
            }])->get()->filter(fn ($report) => $report->adSpendEntries->isNotEmpty());
        $reportsByOperatorDate = $approvedReports->groupBy(fn ($report) => (int) $report->submitter_id.'|'.$report->report_date->format('Y-m-d'));

        // 按运营和日期补齐无订单的提报，再统一分页，避免跨页重复补行。
        $missingDays = $reportsByOperatorDate->diffKeys($operatorDailyRevenue);
        if ($missingDays->isNotEmpty()) {
            $adRows = DB::connection($connection)->table((new FashionAdvertisingReport)->getTable().' as ads')
                ->leftJoin($userTable.' as owners', 'owners.id', '=', 'ads.submitter_id')
                ->whereIntegerInRaw('ads.id', $missingDays->map(fn ($reports) => $reports->first()->id)->values()->all())
                ->selectRaw('ads.report_date as report_date, NULL as store_id, NULL as shop_name, NULL as domain, NULL as site_builder')
                ->addSelect(['owners.name as owner_name', 'owners.username as owner_username', 'ads.submitter_id as owner_user_id'])
                ->selectRaw('0 as order_count, 0 as revenue');
            $rows = DB::connection($connection)->query()->fromSub($rows->unionAll($adRows), 'performance_rows');
        }
        $rows = $rows->orderByDesc('report_date')->orderBy('owner_name')->orderBy('owner_user_id')
            ->orderBy('shop_name')->orderBy('store_id')
            ->paginate((int) ($validated['per_page'] ?? 20))->withQueryString();

        $scopeOperatorIds = $operatorDailyRevenue->pluck('owner_user_id')->merge($approvedReports->pluck('submitter_id'))
            ->map(fn ($id) => (int) $id)->unique()->values();
        $operatorProfiles = AdminUser::query()->with([
            'departments' => fn ($departments) => $departments->whereIn('admin_roles.id', $projectDepartmentIds),
        ])->whereIn('id', $scopeOperatorIds)->get()->keyBy('id');
        $performanceFormula = app(ReportRevenueRates::class)->formula($this->project['code']);
        $customRate = $this->project['code'] === 'danbao-general' && isset($validated['exchange_rate'])
            ? (float) $validated['exchange_rate'] : null;
        if ($customRate !== null) {
            $performanceFormula['misc_exchange_rate'] = $customRate;
        }
        $miscFeesByOperatorDate = $this->miscFeesByOperatorDate($scopeOperatorIds, $dateFrom, $dateTo);
        $departmentsByOperator = $operatorProfiles->map(fn ($profile) => $this->reportDepartment($profile));
        $rows->setCollection($rows->getCollection()->map(function ($row) use ($departmentsByOperator, $operatorProfiles, $operatorDailyRevenue, $reportsByOperatorDate, $performanceFormula, $miscFeesByOperatorDate): object {
            $operatorId = (int) $row->owner_user_id;
            $profile = $operatorProfiles->get($operatorId);
            $department = $departmentsByOperator->get($operatorId);
            if ($performanceFormula) {
                $performanceFormula = OperationProjectCatalog::departmentFormula($performanceFormula, (string) $department?->name, $department?->id);
            }
            $dailyTotals = $operatorDailyRevenue->get($operatorId.'|'.$row->report_date);
            $dailyRevenue = (float) ($dailyTotals->revenue ?? 0);
            $row->operator_daily_order_count = (int) ($dailyTotals->order_count ?? $row->order_count);
            $dailyReports = $reportsByOperatorDate->get($operatorId.'|'.$row->report_date, collect());
            if ($row->store_id === null) {
                $row->domain = $dailyReports->flatMap->adSpendEntries->pluck('store_domain')->filter()->unique()->implode('、');
            }
            $miscFee = $miscFeesByOperatorDate->get($operatorId.'|'.$row->report_date);
            $media = $dailyReports->flatMap->adSpendEntries->groupBy(fn ($entry) => trim((string) $entry->media) ?: '未设置媒体')
                ->map(function ($entries, string $name) use ($performanceFormula): array {
                    $spend = round((float) $entries->sum($performanceFormula ? 'book_spend_usd' : 'actual_spend_usd'), 2);

                    return ['name' => $name, 'spend' => $spend];
                })->sortKeys()->values();
            $financials = $this->performanceFinancials($dailyRevenue, $dailyReports->flatMap->adSpendEntries, $performanceFormula, $miscFee);
            // 同一运营当天可能有店铺分布在其他分页，提示沿用计算业绩时的完整营业额。
            $row->operator_daily_revenue = $dailyRevenue;
            $row->department_name = (string) ($department?->name ?: '未分配部门');
            $row->hired_at = $profile?->hired_at?->format('Y-m-d');
            $row->hire_days = $profile?->hired_at ? max(1, (int) $profile->hired_at->diffInDays(CarbonImmutable::parse($row->report_date)) + 1) : null;
            $row->media_metrics = $media;
            $row->misc_fee_detail = $this->miscFeeDetail($miscFee, $dailyReports->flatMap->adSpendEntries);
            if (isset($performanceFormula['misc_exchange_rate'])) {
                $row->misc_fee_detail['exchange_rate'] = $performanceFormula['misc_exchange_rate'];
                $row->misc_fee_detail['amount_usd'] = $financials['misc_fee_usd'];
            }
            foreach ($financials as $key => $value) $row->{$key} = $value;

            return $row;
        }));

        $orderCount = (int) ($summary->order_count ?? 0);
        $revenue = (float) ($summary->revenue ?? 0);
        // 按完整筛选范围扣除免手续费部门的销售额，不能只统计当前分页。
        $exemptRevenue = $marginAdjustment = 0.0;
        if (isset($performanceFormula['exempt_region']) || isset($performanceFormula['department_profit_rois'])) {
            foreach ($operatorDailyRevenue as $day) {
                $department = $departmentsByOperator->get((int) $day->owner_user_id);
                $formula = OperationProjectCatalog::departmentFormula($performanceFormula, (string) $department?->name, $department?->id);
                if ($formula['store_fee_rate'] === 0.0) {
                    $exemptRevenue += (float) $day->revenue;
                }
                $marginAdjustment += $day->revenue / $formula['profit_roi'] - $day->revenue / $performanceFormula['profit_roi'];
            }
        }
        $summaryFinancials = $this->performanceFinancials(
            $revenue,
            $approvedReports->flatMap->adSpendEntries,
            $performanceFormula,
            $this->summaryMiscFees($miscFeesByOperatorDate, $reportsByOperatorDate),
            $exemptRevenue,
            $marginAdjustment,
        );

        return view('portals.fashion.performance-report.index', [
            'dailyTrend' => $selectedOperatorId === null ? null : $this->dailyTrend($operatorDailyRevenue, $approvedReports),
            ...$context,
            'rows' => $rows,
            'departmentOptions' => $departmentOptions->sort()->all(),
            'operatorDepartments' => array_intersect_key($operatorDepartments, $selectableOperators->all()),
            'operators' => $selectableOperators->values(),
            'canSelectOperator' => $canSelectOperator,
            'timezoneOptions' => $timezoneOptions,
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'timezone' => $timezone,
                'site_builder' => $validated['site_builder'] ?? '',
                'department_id' => $selectedDepartmentId ?: '',
                'operator_id' => $selectedOperatorId ?? '',
                'exchange_rate' => $customRate !== null ? $validated['exchange_rate'] : '',
                'per_page' => (int) ($validated['per_page'] ?? 20),
            ],
            'summary' => [
                'order_count' => $orderCount,
                'revenue' => $revenue,
                'average_order_value' => $orderCount > 0 ? $revenue / $orderCount : 0,
                'store_count' => (int) ($summary->store_count ?? 0),
                'ad_spend' => $summaryFinancials['book_ad_spend'],
                'roi' => $summaryFinancials['total_roi'],
                ...$summaryFinancials,
            ],
            'operationProject' => $this->project,
            'siteBuilderOptions' => $siteBuilderOptions,
            'isShopifyPerformance' => false,
            'performanceFormula' => $performanceFormula,
        ]);
    }

    /** Reuse the full report aggregates, independent of the current store page. */
    private function dailyTrend($dailyRevenue, $approvedReports): array
    {
        $sales = $dailyRevenue->groupBy('report_date');
        $reports = $approvedReports->groupBy(fn ($report) => $report->report_date->format('Y-m-d'));

        return $sales->keys()->merge($reports->keys())->unique()->mapWithKeys(function ($date) use ($sales, $reports) {
            $orders = $sales->get($date, collect());
            $spend = round((float) $reports->get($date, collect())->flatMap->adSpendEntries->sum('actual_spend_usd'), 2);

            return [$date => [
                'orders' => (int) $orders->sum('order_count'),
                'roi' => $spend > 0 ? round($orders->sum('revenue') / $spend, 2) : null,
            ]];
        })->all();
    }

    private function shopifyIndex(
        array $context,
        array $validated,
        array $timezoneOptions,
        string $timezone,
        string $dateFrom,
        string $dateTo,
        AdminUser $user,
        string $connection,
        $identityMap,
        string $resolvedOwnerSql,
        $operators,
        bool $canSelectOperator,
        ?int $selectedOperatorId,
        array $siteBuilderOptions,
    ): View {
        $resolvedOwnerSql = $this->historicalOwnerSql();
        $storeTable = 'assistant_domain_stores';
        $userTable = config('admin.database.users_table');
        $orderTable = (new AssistantShopifyStoreOrder)->getTable();
        $utcFrom = CarbonImmutable::parse($dateFrom.' 00:00:00', $timezone)->utc()->format('Y-m-d H:i:s');
        $utcToExclusive = CarbonImmutable::parse($dateTo.' 00:00:00', $timezone)->addDay()->utc()->format('Y-m-d H:i:s');
        $revenueSql = $this->shopifyRevenueSql('orders.original_currency_code', 'orders.original_total_price');

        $base = DB::connection($connection)->table($orderTable.' as orders')
            ->join($storeTable.' as stores', 'stores.id', '=', 'orders.assistant_domain_store_id');
        $this->joinOwnerHistory($base, $connection, 'orders.shopify_created_at');
        $base
            ->leftJoinSub($identityMap, 'owner_identity', fn ($join) => $join->on('owner_identity.identity', '=', DB::raw('LOWER(TRIM(stores.user_name))')))
            ->leftJoin($userTable.' as owners', 'owners.id', '=', DB::raw($resolvedOwnerSql))
            ->whereIn(DB::raw('TRIM(stores.project)'), OperationProjectCatalog::storeProjectNames($this->project))
            ->whereRaw("LOWER(TRIM(stores.site_builder)) = 'shopify'")
            ->where('orders.is_test', false)
            ->whereIn(DB::raw('UPPER(orders.financial_status)'), AssistantShopifyStoreOrder::successfulFinancialStatuses())
            ->whereNotNull('orders.shopify_created_at')
            ->where('orders.shopify_created_at', '>=', $utcFrom)
            ->where('orders.shopify_created_at', '<', $utcToExclusive);

        if (($validated['site_builder'] ?? '') !== '' && ($validated['site_builder'] ?? '') !== 'shopify') {
            $base->whereRaw('1 = 0');
        }

        if (! $user->isAdministrator() || $selectedOperatorId !== null) {
            $scopeOperators = $selectedOperatorId !== null
                ? $operators->filter(fn (AdminUser $operator): bool => (int) $operator->getKey() === $selectedOperatorId)
                : $operators;
            $ownerIds = $scopeOperators->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
            $base->where(function ($binding) use ($ownerIds, $resolvedOwnerSql): void {
                if ($ownerIds !== []) {
                    $binding->whereIn(DB::raw($resolvedOwnerSql), $ownerIds);
                } else {
                    $binding->whereRaw('1 = 0');
                }
            });
        }

        $summary = (clone $base)->selectRaw(
            "COUNT(*) as order_count, COALESCE(SUM({$revenueSql}), 0) as revenue, COUNT(DISTINCT stores.id) as store_count"
        )->first();
        $reportDateSql = "DATE(CONVERT_TZ(orders.shopify_created_at, '+00:00', '{$timezone}'))";
        $rows = (clone $base)
            ->selectRaw($reportDateSql.' as report_date')
            ->addSelect([
                'stores.id as store_id',
                'stores.shop_name',
                'stores.domain',
                'stores.site_builder',
                'owners.name as owner_name',
                'owners.username as owner_username',
            ])
            ->selectRaw($resolvedOwnerSql.' as owner_user_id')
            ->selectRaw("COUNT(*) as order_count, COALESCE(SUM({$revenueSql}), 0) as revenue")
            ->groupByRaw($reportDateSql.', stores.id, stores.shop_name, stores.domain, stores.site_builder, '.$resolvedOwnerSql.', owners.name, owners.username')
            ->orderByDesc('report_date')
            ->orderBy('owner_name')
            ->orderBy('stores.shop_name')
            ->paginate((int) ($validated['per_page'] ?? 20))
            ->withQueryString();

        $operatorDailyRevenue = (clone $base)
            ->selectRaw($reportDateSql.' as report_date, '.$resolvedOwnerSql." as owner_user_id, COALESCE(SUM({$revenueSql}), 0) revenue")
            ->whereRaw($resolvedOwnerSql.' IS NOT NULL')
            ->groupByRaw($reportDateSql.', '.$resolvedOwnerSql)
            ->get()->keyBy(fn ($item) => (int) $item->owner_user_id.'|'.$item->report_date);
        $scopeOperatorIds = $operatorDailyRevenue->pluck('owner_user_id')->map(fn ($id) => (int) $id)->unique()->values();
        $projectDepartmentIds = $this->fashionDepartmentIds();
        $operatorProfiles = AdminUser::query()->with([
            'departments' => fn ($departments) => $departments->whereIn('admin_roles.id', $projectDepartmentIds),
        ])->whereIn('id', $scopeOperatorIds)->get()->keyBy('id');
        $approvedReports = FashionAdvertisingReport::query()
            ->where('project_code', $this->project['code'])
            ->where('status', FashionAdvertisingReport::STATUS_APPROVED)
            ->whereBetween('report_date', [$dateFrom, $dateTo])
            ->whereIn('submitter_id', $scopeOperatorIds)
            ->with('adSpendEntries')->get();
        $performanceFormula = OperationProjectCatalog::performanceFormula($this->project['code']);
        $reportsByOperatorDate = $approvedReports->groupBy(fn (FashionAdvertisingReport $report) => (int) $report->submitter_id.'|'.$report->report_date->format('Y-m-d'));
        $miscFeesByOperatorDate = $this->miscFeesByOperatorDate($scopeOperatorIds, $dateFrom, $dateTo);
        $rows->setCollection($rows->getCollection()->map(function ($row) use ($operatorProfiles, $operatorDailyRevenue, $reportsByOperatorDate, $performanceFormula, $miscFeesByOperatorDate): object {
            $operatorId = (int) $row->owner_user_id;
            $profile = $operatorProfiles->get($operatorId);
            $department = $profile?->departments?->first(fn ($item) => (bool) ($item->pivot->is_primary ?? false)) ?: $profile?->departments?->first();
            $dailyRevenue = (float) ($operatorDailyRevenue->get($operatorId.'|'.$row->report_date)->revenue ?? 0);
            $dailyReports = $reportsByOperatorDate->get($operatorId.'|'.$row->report_date, collect());
            $miscFee = $miscFeesByOperatorDate->get($operatorId.'|'.$row->report_date);
            $media = $dailyReports->flatMap->adSpendEntries
                ->groupBy(fn ($entry) => trim((string) $entry->media) ?: '未设置媒体')
                ->map(function ($entries, string $name) use ($performanceFormula): array {
                    return ['name' => $name, 'spend' => round((float) $entries->sum($performanceFormula ? 'book_spend_usd' : 'actual_spend_usd'), 2)];
                })->sortKeys()->values();
            $financials = $this->performanceFinancials($dailyRevenue, $dailyReports->flatMap->adSpendEntries, $performanceFormula, $miscFee);
            $row->department_name = (string) ($department?->name ?: '未分配部门');
            $row->hired_at = $profile?->hired_at?->format('Y-m-d');
            $row->hire_days = $profile?->hired_at ? max(1, (int) $profile->hired_at->diffInDays(CarbonImmutable::parse($row->report_date)) + 1) : null;
            $row->media_metrics = $media;
            $row->misc_fee_detail = $this->miscFeeDetail($miscFee, $dailyReports->flatMap->adSpendEntries);
            foreach ($financials as $key => $value) $row->{$key} = $value;

            return $row;
        }));

        $orderCount = (int) ($summary->order_count ?? 0);
        $revenue = (float) ($summary->revenue ?? 0);
        $summaryFinancials = $this->performanceFinancials(
            $revenue,
            $approvedReports->flatMap->adSpendEntries,
            $performanceFormula,
            $this->summaryMiscFees($miscFeesByOperatorDate, $reportsByOperatorDate),
        );

        return view('portals.fashion.performance-report.index', [
            ...$context,
            'rows' => $rows,
            'operators' => $operators,
            'canSelectOperator' => $canSelectOperator,
            'timezoneOptions' => $timezoneOptions,
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'timezone' => $timezone,
                'site_builder' => $validated['site_builder'] ?? '',
                'operator_id' => $selectedOperatorId ?? '',
                'per_page' => (int) ($validated['per_page'] ?? 20),
            ],
            'summary' => [
                'order_count' => $orderCount,
                'revenue' => $revenue,
                'average_order_value' => $orderCount > 0 ? $revenue / $orderCount : 0,
                'store_count' => (int) ($summary->store_count ?? 0),
                'ad_spend' => $summaryFinancials['book_ad_spend'],
                'roi' => $summaryFinancials['total_roi'],
                ...$summaryFinancials,
            ],
            'operationProject' => $this->project,
            'siteBuilderOptions' => $siteBuilderOptions,
            'isShopifyPerformance' => true,
            'performanceFormula' => $performanceFormula,
        ]);
    }

    /**
     * Build the owner expression shared by the project performance queries.
     * paid_at_utc is a legacy Shanghai wall-clock column, while Shopify order
     * timestamps are stored as UTC instants.
     */
    private function historicalOwnerSql(): string
    {
        return 'CASE WHEN owner_history.id IS NOT NULL THEN owner_history.owner_user_id
            WHEN first_owner_history.id IS NOT NULL THEN first_owner_history.owner_user_id
            ELSE COALESCE(stores.owner_user_id, owner_identity.owner_id) END';
    }

    private function joinOwnerHistory($query, string $connection, string $timestampSql, bool $legacyChinaWallTime = false): void
    {
        $historyTable = (new AssistantDomainStoreOwnerHistory)->getTable();
        $instantSql = $legacyChinaWallTime
            ? "DATE_SUB({$timestampSql}, INTERVAL 8 HOUR)"
            : $timestampSql;
        $query->leftJoin($historyTable.' as owner_history', function ($join) use ($instantSql, $historyTable): void {
            $join->on('owner_history.assistant_domain_store_id', '=', 'stores.id')
                ->whereRaw('owner_history.effective_from <= '.$instantSql)
                ->where(function ($range) use ($instantSql): void {
                    $range->whereNull('owner_history.effective_to')
                        ->orWhereRaw('owner_history.effective_to > '.$instantSql);
                })
                // A repaired timeline can contain overlapping legacy rows.
                // Keep the same latest-row rule used by OwnerAttribution so a
                // store/order is never duplicated by the join.
                ->whereRaw("NOT EXISTS (
                    SELECT 1 FROM {$historyTable} later_owner_history
                    WHERE later_owner_history.assistant_domain_store_id = owner_history.assistant_domain_store_id
                      AND later_owner_history.effective_from <= {$instantSql}
                      AND (later_owner_history.effective_to IS NULL OR later_owner_history.effective_to > {$instantSql})
                      AND (later_owner_history.effective_from > owner_history.effective_from
                        OR (later_owner_history.effective_from = owner_history.effective_from
                            AND later_owner_history.id > owner_history.id))
                )");
        });
        $first = DB::connection($connection)->table($historyTable.' as first_owner_history_ids')
            ->select('first_owner_history_ids.assistant_domain_store_id')
            ->selectRaw('MIN(first_owner_history_ids.id) as first_id')
            ->groupBy('first_owner_history_ids.assistant_domain_store_id');
        $query->leftJoinSub($first, 'first_owner_history_ids', 'first_owner_history_ids.assistant_domain_store_id', '=', 'stores.id')
            ->leftJoin($historyTable.' as first_owner_history', 'first_owner_history.id', '=', 'first_owner_history_ids.first_id');
    }

    private function joinOperationHistory($query, string $connection, string $timestampSql, string $orderAlias = 'orders'): void
    {
        $historyTable = (new AssistantDomainStoreOperationHistory)->getTable();
        $instantSql = "DATE_SUB({$timestampSql}, INTERVAL 8 HOUR)";
        $matchingPeriod = DB::connection($connection)->getDriverName() === 'sqlite'
            ? "datetime({$timestampSql}, '-8 hours')"
            : $instantSql;
        $period = DB::connection($connection)->table($historyTable.' as periods')
            ->selectRaw('MAX(periods.id)')
            ->whereColumn('periods.assistant_domain_store_id', $orderAlias.'.assistant_domain_store_id')
            ->whereRaw('periods.effective_from <= '.$matchingPeriod)
            ->where(fn ($end) => $end->whereNull('periods.effective_to')
                ->orWhereRaw('periods.effective_to > '.$matchingPeriod))
            ->havingRaw('COUNT(*) = 1');
        $history = DB::connection($connection)->table($historyTable)->select([
            'id as operation_history_id',
            'owner_user_id as operation_owner_id',
            'operation_department_name_snapshot as operation_department',
            'project as operation_project',
        ]);

        $query->leftJoinSub($history, 'operation_history', fn ($join) => $join
            ->where('operation_history.operation_history_id', '=', $period));
    }

    /** @return array{book_ad_spend:float,service_fee:float,actual_ad_spend:float,store_fee:float,misc_fee_rmb:float,misc_fee_usd:float,total_roi:?float,profit_rmb:?float} */
    private function performanceFinancials(float $revenue, $entries, ?array $formula, mixed $miscFees = null, float $exemptRevenue = 0.0, float $marginAdjustment = 0.0): array
    {
        $actualAdSpend = round((float) $entries->sum('actual_spend_usd'), 2);
        $fees = $miscFees instanceof AssistantOperationMiscFee
            ? collect([$miscFees])
            : collect($miscFees)->filter();
        $hasAssistantFees = $fees->isNotEmpty();
        $miscFeeRmb = round($hasAssistantFees ? (float) $fees->sum('amount_rmb') : (float) $entries->sum('misc_fee_rmb'), 2);
        $rate = (float) ($formula['misc_exchange_rate'] ?? OperationProjectCatalog::usdToRmbRate($this->project['code']) ?? 0);
        if ($hasAssistantFees && isset($formula['misc_exchange_rate'])) {
            // Round each operator-day before summing, as in the detail rows.
            $miscFeeUsd = round($fees->sum(fn ($fee) => round((float) $fee['amount_rmb'] / $rate, 2)), 2);
        } else {
            $miscFeeUsd = round($hasAssistantFees ? (float) $fees->sum('amount_usd') : ($rate > 0 ? $miscFeeRmb / $rate : 0), 2);
        }
        $totalCostUsd = round($actualAdSpend + $miscFeeUsd, 2);
        if ($formula === null) {
            return [
                'book_ad_spend' => $actualAdSpend,
                'service_fee' => 0.0,
                'actual_ad_spend' => $actualAdSpend,
                'store_fee' => 0.0,
                'misc_fee_rmb' => $miscFeeRmb,
                'misc_fee_usd' => $miscFeeUsd,
                'total_roi' => $totalCostUsd > 0 ? $revenue / $totalCostUsd : null,
                'profit_rmb' => null,
            ];
        }

        $bookAdSpend = round((float) $entries->sum('book_spend_usd'), 2);
        $serviceFee = round($actualAdSpend - $bookAdSpend, 2);

        return [
            'book_ad_spend' => $bookAdSpend,
            'service_fee' => $serviceFee,
            'actual_ad_spend' => $actualAdSpend,
            ...OperationProjectCatalog::generalReportFees(
                $formula, $revenue, $actualAdSpend, $miscFeeRmb, $exemptRevenue, $marginAdjustment
            ),
            'misc_fee_rmb' => $miscFeeRmb,
            'misc_fee_usd' => $miscFeeUsd,
            'total_roi' => $actualAdSpend > 0 ? $revenue / $actualAdSpend : null,
        ];
    }

    private function miscFeesByOperatorDate($operatorIds, string $dateFrom, string $dateTo)
    {
        return AssistantOperationMiscFee::query()
            ->where('project_code', $this->project['code'])
            ->whereIn('operator_user_id', collect($operatorIds)->all())
            ->whereBetween('fee_date', [$dateFrom, $dateTo])
            ->orderBy('fee_date')
            ->get()
            ->keyBy(fn (AssistantOperationMiscFee $fee): string => $fee->operator_user_id.'|'.$fee->fee_date->format('Y-m-d'));
    }

    private function miscFeeDetail(?AssistantOperationMiscFee $fee, $legacyEntries): array
    {
        if ($fee) {
            return [
                'date' => $fee->fee_date->format('Y-m-d'),
                'amount_rmb' => (float) $fee->amount_rmb,
                'amount_usd' => (float) $fee->amount_usd,
                'remark' => trim((string) $fee->remark),
                'source' => 'assistant',
                'exchange_rate' => (float) $fee->exchange_rate,
            ];
        }

        $amountRmb = round((float) $legacyEntries->sum('misc_fee_rmb'), 2);
        $rate = (float) (OperationProjectCatalog::usdToRmbRate($this->project['code']) ?? 0);

        return [
            'date' => null,
            'amount_rmb' => $amountRmb,
            'amount_usd' => $rate > 0 ? round($amountRmb / $rate, 2) : 0.0,
            'remark' => $amountRmb > 0 ? '历史广告费提报杂费' : '',
            'source' => 'legacy',
            'exchange_rate' => $rate,
        ];
    }

    private function summaryMiscFees($assistantFees, $reportsByOperatorDate)
    {
        $rate = (float) (OperationProjectCatalog::usdToRmbRate($this->project['code']) ?? 0);
        $fees = $assistantFees->values()->map(fn (AssistantOperationMiscFee $fee): array => [
            'amount_rmb' => (float) $fee->amount_rmb,
            'amount_usd' => (float) $fee->amount_usd,
        ]);

        foreach ($reportsByOperatorDate as $key => $reports) {
            if ($assistantFees->has($key)) {
                continue;
            }
            $amountRmb = round((float) $reports->flatMap->adSpendEntries->sum('misc_fee_rmb'), 2);
            if ($amountRmb > 0) {
                $fees->push([
                    'amount_rmb' => $amountRmb,
                    'amount_usd' => $rate > 0 ? round($amountRmb / $rate, 2) : 0.0,
                ]);
            }
        }

        return $fees;
    }

    private function shopifyRevenueSql(string $currencyExpression, string $amountExpression): string
    {
        $clauses = [];
        $rates = $this->referenceRates->rates();
        $rates['USD'] ??= 1.0;
        foreach ($rates as $currency => $rate) {
            $clauses[] = "WHEN '{$currency}' THEN ({$amountExpression}) * ".number_format($rate, 8, '.', '');
        }

        return 'CASE UPPER(COALESCE('.$currencyExpression.", '')) ".implode(' ', $clauses).' ELSE 0 END';
    }

    public function orders(Request $request): Response|JsonResponse
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        $this->setProject($request, $context);
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'store_id' => ['required', 'integer'],
            'page' => ['nullable', 'integer', 'min:1'],
            'timezone' => ['nullable', Rule::in(array_keys($this->timezoneOptions()))],
        ]);
        $timezone = (string) ($validated['timezone'] ?? OperationProjectCatalog::DEFAULT_REPORT_TIMEZONE);
        if ($this->project['code'] === 'kunpeng-shopify') {
            return $this->shopifyOrders($context, $validated, $timezone);
        }
        $storageFrom = CarbonImmutable::parse($validated['date'].' 00:00:00', $timezone)->setTimezone('Asia/Shanghai')->format('Y-m-d H:i:s');
        $storageTo = CarbonImmutable::parse($validated['date'].' 23:59:59', $timezone)->setTimezone('Asia/Shanghai')->format('Y-m-d H:i:s');
        $user = $context['user'];
        $visibleOperators = $this->reportOperators(
            $user,
            $this->departmentAuthorization->managedDepartmentIds($user)
                ->intersect($this->fashionDepartmentIds())->values()
        );
        $visibleOperatorIds = $visibleOperators->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
        $visibleOperatorNames = $visibleOperators->flatMap(fn (AdminUser $operator) => [$operator->name, $operator->username])
            ->filter()->map(fn ($name): string => trim((string) $name))->unique()->values()->all();
        $usesOperationHistory = in_array($this->project['code'], ['fuzhuang', 'danbao-general'], true);
        $store = DB::connection(config('admin.database.connection') ?: config('database.default'))
            ->table('assistant_domain_stores')
            ->where('id', (int) $validated['store_id'])
            ->when(! $usesOperationHistory, fn ($query) => $this->storeProjects->stores($query, $this->project, from: $storageFrom, to: $storageTo))
            ->when(! $user->isAdministrator(), function ($query) use ($visibleOperatorIds, $visibleOperatorNames): void {
                $query->where(function ($binding) use ($visibleOperatorIds, $visibleOperatorNames): void {
                    if ($visibleOperatorIds !== []) {
                        $binding->whereIn('owner_user_id', $visibleOperatorIds);
                    } else {
                        $binding->whereRaw('1 = 0');
                    }
                    if ($visibleOperatorNames !== []) {
                        $binding->orWhereIn('user_name', $visibleOperatorNames);
                    }
                });
            })->first();
        abort_unless($store, 403, '无权查看该店铺订单。');
        $sourcePlatform = mb_strtolower(trim((string) $store->site_builder));
        $sourcePlatform = $sourcePlatform === 'xshopy' ? 'xshoppy' : $sourcePlatform;

        // Both platforms use China-normalized payment time in this legacy column.
        $orderTimestampSql = 'paid_at_utc';
        $ordersQuery = FashionLogisticsOrder::query()
            ->from('fashion_logistics_orders as orders')
            ->where('assistant_domain_store_id', (int) $validated['store_id'])
            ->where('source_platform', $sourcePlatform)
            ->whereNotNull('paid_at_utc')
            ->whereBetween(DB::raw($orderTimestampSql), [$storageFrom, $storageTo])
            ->when(in_array($sourcePlatform, ['nbc', 'shopyy'], true), fn ($query) => $query->where('payment_status', '230'));
        if ($usesOperationHistory) {
            $this->joinOperationHistory($ordersQuery, config('admin.database.connection') ?: config('database.default'), 'orders.paid_at_utc', 'orders');
            $ordersQuery->whereNotNull('operation_history.operation_history_id')
                ->whereIn(DB::raw('TRIM(operation_history.operation_project)'), OperationProjectCatalog::storeProjectNames($this->project));
        } else {
            $this->storeProjects->payments($ordersQuery, $this->project, $storageFrom, $storageTo);
        }
        $revenueSql = FashionLogisticsOrder::reportRevenueSql($this->project['code']);
        $amount = (float) (clone $ordersQuery)->sum(DB::raw($revenueSql));
        $orders = $ordersQuery
            ->select('*')->selectRaw($revenueSql.' as report_total')
            ->with(['items:id,fashion_logistics_order_id,product_name,sku,quantity,total'])
            ->orderByRaw($orderTimestampSql.' desc')->orderByDesc('id')->paginate(20);

        return response()->json([
            'date' => $validated['date'],
            'store' => (string) ($store->shop_name ?: $store->domain),
            'count' => $orders->total(),
            'amount' => round($amount, 2),
            'pagination' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
                'from' => $orders->firstItem(),
                'to' => $orders->lastItem(),
            ],
            'orders' => $orders->getCollection()->map(fn (FashionLogisticsOrder $order): array => [
                'id' => (int) $order->getKey(),
                'order_number' => (string) ($order->order_number ?: $order->external_order_id),
                'status' => (string) ($order->status ?: '—'),
                'currency' => (string) ($order->currency ?: 'USD'),
                'total_amount' => $order->report_total === null ? null : (float) $order->report_total,
                'customer_name' => (string) ($order->customer_name ?: '—'),
                'customer_email' => (string) ($order->customer_email ?: '—'),
                'payment_method' => (string) ($order->payment_method_title ?: $order->payment_method ?: '—'),
                'order_created_at' => $this->formatChinaOrderTime($order, $timezone),
                'paid_at' => $order->getRawOriginal('paid_at'),
                'items' => $order->items->map(fn ($item): array => [
                    'product_name' => (string) ($item->product_name ?: '—'),
                    'sku' => (string) ($item->sku ?: '—'),
                    'quantity' => (float) $item->quantity,
                    'total' => (float) $item->total,
                ])->values()->all(),
            ])->values()->all(),
        ]);
    }

    private function shopifyOrders(array $context, array $validated, string $timezone): JsonResponse
    {
        $utcFrom = CarbonImmutable::parse($validated['date'].' 00:00:00', $timezone)->utc()->format('Y-m-d H:i:s');
        $utcToExclusive = CarbonImmutable::parse($validated['date'].' 00:00:00', $timezone)->addDay()->utc()->format('Y-m-d H:i:s');
        $user = $context['user'];
        $visibleOperators = $this->reportOperators(
            $user,
            $this->departmentAuthorization->managedDepartmentIds($user)
                ->intersect($this->fashionDepartmentIds())->values()
        );
        $visibleOperatorIds = $visibleOperators->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
        $visibleOperatorNames = $visibleOperators->flatMap(fn (AdminUser $operator) => [$operator->name, $operator->username])
            ->filter()->map(fn ($name): string => trim((string) $name))->unique()->values()->all();
        $store = DB::connection(config('admin.database.connection') ?: config('database.default'))
            ->table('assistant_domain_stores')
            ->where('id', (int) $validated['store_id'])
            ->whereRaw("LOWER(TRIM(site_builder)) = 'shopify'")
            ->whereIn(DB::raw('TRIM(project)'), OperationProjectCatalog::storeProjectNames($this->project))
            ->when(! $user->isAdministrator(), function ($query) use ($visibleOperatorIds, $visibleOperatorNames): void {
                $query->where(function ($binding) use ($visibleOperatorIds, $visibleOperatorNames): void {
                    if ($visibleOperatorIds !== []) {
                        $binding->whereIn('owner_user_id', $visibleOperatorIds);
                    } else {
                        $binding->whereRaw('1 = 0');
                    }
                    if ($visibleOperatorNames !== []) {
                        $binding->orWhereIn('user_name', $visibleOperatorNames);
                    }
                });
            })->first();
        abort_unless($store, 403, '无权查看该店铺订单。');

        $revenueSql = $this->shopifyRevenueSql('original_currency_code', 'original_total_price');
        $ordersQuery = AssistantShopifyStoreOrder::query()
            ->where('assistant_domain_store_id', (int) $validated['store_id'])
            ->where('is_test', false)
            ->whereIn(DB::raw('UPPER(financial_status)'), AssistantShopifyStoreOrder::successfulFinancialStatuses())
            ->whereNotNull('shopify_created_at')
            ->where('shopify_created_at', '>=', $utcFrom)
            ->where('shopify_created_at', '<', $utcToExclusive);
        $amount = (float) ((clone $ordersQuery)->selectRaw("COALESCE(SUM({$revenueSql}), 0) as amount")->value('amount') ?? 0);
        $orders = $ordersQuery
            ->select('*')->selectRaw($revenueSql.' as report_total')
            ->orderByDesc('shopify_created_at')->orderByDesc('id')->paginate(20);

        return response()->json([
            'date' => $validated['date'],
            'store' => (string) ($store->shop_name ?: $store->domain),
            'count' => $orders->total(),
            'amount' => round($amount, 2),
            'pagination' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
                'from' => $orders->firstItem(),
                'to' => $orders->lastItem(),
            ],
            'orders' => $orders->getCollection()->map(function (AssistantShopifyStoreOrder $order) use ($timezone): array {
                $createdAt = $this->formatUtcOrderTime($order->getRawOriginal('shopify_created_at'), $timezone);
                $processedAt = $this->formatUtcOrderTime(
                    $order->getRawOriginal('shopify_processed_at') ?: $order->getRawOriginal('shopify_created_at'),
                    $timezone,
                );

                return [
                    'id' => (int) $order->getKey(),
                    'order_number' => (string) ($order->shopify_order_number ?: $order->shopify_order_id),
                    'status' => (string) ($order->financial_status ?: '—'),
                    'currency' => 'USD',
                    'total_amount' => (float) $order->report_total,
                    'customer_name' => '—',
                    'customer_email' => '—',
                    'payment_method' => 'Shopify',
                    'order_created_at' => $createdAt,
                    'paid_at' => $processedAt,
                    'items' => [],
                ];
            })->values()->all(),
        ]);
    }

    private function formatUtcOrderTime(mixed $value, string $timezone): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, 'UTC')->setTimezone($timezone)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    private function formatChinaOrderTime(FashionLogisticsOrder $order, string $timezone): ?string
    {
        $value = $order->getRawOriginal('order_created_at');
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, 'Asia/Shanghai')->setTimezone($timezone)->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    private function reportDepartment(AdminUser $operator)
    {
        return $operator->departments->first(fn ($item) => (bool) ($item->pivot->is_primary ?? false))
            ?: $operator->departments->first();
    }

    private function reportOperators(AdminUser $user, $managedDepartmentIds)
    {
        if ($user->isAdministrator()) {
            return $this->projectStoreOperators();
        }

        if ($managedDepartmentIds->isEmpty()) {
            return collect([$user]);
        }

        return $this->departmentOperators($managedDepartmentIds);
    }

    private function departmentOperators($managedDepartmentIds)
    {
        return AdminUser::query()
            ->where('status', AdminUser::STATUS_ACTIVE)
            ->whereHas('departments', fn ($query) => $query->whereIn(
                config('admin.database.roles_table').'.id',
                $managedDepartmentIds->all()
            ))
            ->orderBy('name')->orderBy('username')
            ->get(['id', 'name', 'username', 'employment_status'])
            ->unique('id')->values();
    }

    private function projectStoreOperators()
    {
        $stores = DB::connection(config('admin.database.connection') ?: config('database.default'))
            ->table('assistant_domain_stores')
            ->tap(fn ($query) => $this->storeProjects->stores($query, $this->project))
            ->get(['id', 'owner_user_id', 'user_name']);
        $historyIds = AssistantDomainStoreOwnerHistory::query()
            ->whereIn('assistant_domain_store_id', $stores->pluck('id')->all())
            ->whereNotNull('owner_user_id')
            ->pluck('owner_user_id');
        $ids = $stores->pluck('owner_user_id')->merge($historyIds)->filter()->map(fn ($id): int => (int) $id)->unique()->values();
        $names = $stores->pluck('user_name')->filter()->map(fn ($name): string => trim((string) $name))->unique()->values();

        return AdminUser::query()->where(function ($query) use ($ids, $names): void {
            if ($ids->isNotEmpty()) {
                $query->whereIn('id', $ids);
            }
            if ($names->isNotEmpty()) {
                $query->{$ids->isNotEmpty() ? 'orWhereIn' : 'whereIn'}('name', $names)
                    ->orWhereIn('username', $names);
            }
            if ($ids->isEmpty() && $names->isEmpty()) {
                $query->whereRaw('1 = 0');
            }
        })->orderBy('name')->orderBy('username')->get(['id', 'name', 'username', 'employment_status']);
    }

    /** @return array<string,string> */
    private function siteBuilderOptions(): array
    {
        return DB::connection(config('admin.database.connection') ?: config('database.default'))
            ->table('assistant_domain_stores')
            ->tap(fn ($query) => $this->storeProjects->stores($query, $this->project))
            ->whereNotNull('site_builder')
            ->pluck('site_builder')
            ->map(function ($platform): string {
                $platform = mb_strtolower(trim((string) $platform));

                return $platform === 'xshopy' ? 'xshoppy' : $platform;
            })
            ->filter()
            ->unique()
            ->sort()
            ->mapWithKeys(fn (string $platform): array => [$platform => $this->siteBuilderLabel($platform)])
            ->all();
    }

    private function siteBuilderLabel(string $platform): string
    {
        return match ($platform) {
            'xshoppy' => 'XShoppy',
            'shopline' => 'Shopline',
            'shopify' => 'Shopify',
            'shopyy' => 'ShopYY',
            'nbc' => 'NBC',
            default => strtoupper($platform),
        };
    }

    private function approvedAdvertisingQuery(string $from, string $to)
    {
        return FashionAdvertisingReport::query()
            ->where('project_code', $this->project['code'])
            ->where('status', FashionAdvertisingReport::STATUS_APPROVED)
            ->whereBetween('report_date', [$from, $to]);
    }

    private function filterStorePlatform($query, string $platform): string
    {
        $platform = mb_strtolower(trim($platform));
        $platform = $platform === 'xshopy' ? 'xshoppy' : $platform;
        if ($platform === 'xshoppy') {
            $query->whereRaw("LOWER(TRIM(stores.site_builder)) IN ('xshoppy','xshopy')");
        } else {
            $query->whereRaw('LOWER(TRIM(stores.site_builder)) = ?', [$platform]);
        }
        return $platform;
    }

    private function applyPerformancePlatformFilter($query, string $platform): void
    {
        $platform = $this->filterStorePlatform($query, $platform);
        $query->whereRaw('LOWER(TRIM(orders.source_platform)) = ?', [$platform]);
        if (in_array($platform, ['nbc', 'shopyy'], true)) {
            $query->where('orders.payment_status', '230');
        }
    }

    private function fashionDepartmentIds()
    {
        return OperationProjectCatalog::departmentIds($this->project['code']);
    }

    private function setProject(Request $request, array &$context): void
    {
        $code = (string) ($request->route('operation_project') ?: 'fuzhuang');
        $this->project = OperationProjectCatalog::get($code);
        abort_unless($context['portal']->code === $code, 404);
        $context['operationProject'] = $this->project;
    }

    /** @return array<string,string> */
    private function timezoneOptions(): array
    {
        $options = [];
        for ($offset = -12; $offset <= 14; $offset++) {
            $value = sprintf('%s%02d:00', $offset < 0 ? '-' : '+', abs($offset));
            $label = 'UTC'.($offset >= 0 ? '+' : '').$offset;
            if ($value === OperationProjectCatalog::DEFAULT_REPORT_TIMEZONE) {
                $label .= '（默认）';
            }
            if ($value === '+08:00') {
                $label .= '（北京时间）';
            }
            $options[$value] = $label;
        }

        return $options;
    }
}
