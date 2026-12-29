<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\AssistantShopifyStoreOrder;
use App\Models\Department;
use App\Models\LogisticsOrder;
use App\Models\OperationDashboardDepartmentScope;
use App\Models\OperationReport;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\AssistantStoreOwnerService;
use App\Portals\Assistant\OperationDashboardDepartmentScopeService;
use App\Portals\Assistant\OperationReportDashboardExportService;
use App\Portals\Operation\OperationReportMetricsService;
use App\Services\DepartmentAuthorizationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class OperationReportDashboardController extends Controller
{
    private const DASHBOARD_PORTAL_CODE = 'yunying-kanban';

    private const OPERATION_PORTAL_CODE = 'yunying';

    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly AssistantPortalAuthorizationService $authorization,
        private readonly AssistantStoreOwnerService $assistantStoreOwners,
        private readonly OperationReportMetricsService $metrics,
        private readonly OperationDashboardDepartmentScopeService $dashboardScopes,
        private readonly DepartmentAuthorizationService $departmentAuthorization,
        private readonly OperationReportDashboardExportService $reportExporter,
    ) {}

    public function index(Request $request): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }

        $validated = $request->validate([
            'date_range' => ['nullable', Rule::in(['today', 'yesterday', 'last_7_days', 'last_15_days', 'last_30_days', 'this_month', 'last_month', 'custom'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'timezone' => ['nullable', Rule::in(array_keys($this->timezoneOptions()))],
            'calculation_mode' => ['nullable', Rule::in(['standard', 'timezone_roi'])],
            'operation_department_ids' => ['nullable', 'array'],
            'operation_department_ids.*' => ['integer', 'distinct'],
            'operator_user_id' => ['nullable', 'integer'],
            'exclude_resigned' => ['nullable', 'boolean'],
            'scope_user_id' => ['nullable', 'integer'],
            'sort_by' => ['nullable', Rule::in(['first_subscription_orders', 'first_total_orders'])],
            'sort_direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'display_mode' => ['nullable', Rule::in(['personal', 'performance', 'team', 'department', 'timezone_roi'])],
            'personal_range' => ['nullable', Rule::in(['7', '14', 'custom'])],
            'profit_coefficient' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
            'export_mode' => ['nullable', Rule::in(['summary', 'detail'])],
            'download_token' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9_-]+$/'],
        ]);
        $isDashboard = $this->isDashboard($context);
        $isOperationPortal = $this->isOperationPortal($context);
        $isExport = $request->routeIs('assistant.operation-reports.export');

        // The Shopify subscription report performs several comparatively expensive
        // order/advertising aggregations. Return every portal's chrome immediately
        // and load the complete report in the background so menu navigation is
        // not blocked by those calculations. The background request still runs
        // this exact action, preserving all existing filters and calculations.
        if (! $request->boolean('_report_async') && ! $isExport) {
            $asyncQuery = array_merge($request->query(), ['_report_async' => 1]);
            $reportRoute = $isDashboard
                ? 'operation-dashboard.operation-reports.index'
                : ($isOperationPortal ? 'operation.reports.index' : 'assistant.operation-reports.index');

            return view('portals.assistant.operation-reports.lazy-loading', [
                'portal' => $context['portal']->loadMissing('menus'),
                'user' => $context['user'],
                'reportLoadUrl' => route($reportRoute, $asyncQuery),
            ]);
        }
        $request->query->remove('_report_async');

        $selectedDataMode = $isOperationPortal
            ? 'performance'
            : (string) ($validated['display_mode'] ?? ($isDashboard ? 'personal' : 'performance'));
        // Timezone ROI is presented as a data mode in the filter. Internally it
        // still uses the normal performance layout and only changes how the
        // reporting timezone and ROI are calculated. Keep calculation_mode as
        // a compatibility fallback for previously generated links.
        if (! $isDashboard && ($validated['display_mode'] ?? null) === 'timezone_roi') {
            $selectedDataMode = 'timezone_roi';
        }
        if (! $isDashboard && ($validated['calculation_mode'] ?? null) === 'timezone_roi') {
            $selectedDataMode = 'timezone_roi';
        }
        $calculationMode = ($selectedDataMode === 'timezone_roi'
            || ($validated['calculation_mode'] ?? null) === 'timezone_roi')
            ? 'timezone_roi'
            : 'standard';
        $isTimezoneRoiMode = $calculationMode === 'timezone_roi';
        // 账户时区 ROI 模式统一按团队顺序展示，时区计算规则保持不变。
        $displayMode = $isTimezoneRoiMode ? 'team' : $selectedDataMode;
        $isPersonalMode = $isDashboard && $displayMode === 'personal';
        $isDepartmentMode = $displayMode === 'department';
        $personalRangeMode = (string) ($validated['personal_range'] ?? '7');
        $personalRange = $personalRangeMode === '14' ? 14 : 7;
        $profitCoefficient = (float) ($validated['profit_coefficient'] ?? 1.4);
        $timezone = (string) ($validated['timezone'] ?? OperationReportMetricsService::REPORT_TIMEZONE);
        $reportNow = Carbon::now($timezone);
        $dateRange = $isPersonalMode ? 'personal' : (string) ($validated['date_range'] ?? (
            $request->filled('date_from') || $request->filled('date_to') ? 'custom' : 'yesterday'
        ));
        if ($isPersonalMode) {
            if ($request->filled('date_from') && $request->filled('date_to')) {
                $dateFrom = (string) $validated['date_from'];
                $dateTo = (string) $validated['date_to'];
            } else {
                $personalDateTo = $reportNow->copy()->subDays(2);
                $dateFrom = $personalDateTo->copy()->subDays($personalRange - 1)->format('Y-m-d');
                $dateTo = $personalDateTo->format('Y-m-d');
            }
        } else {
            [$dateFrom, $dateTo] = match ($dateRange) {
                'today' => [$reportNow->format('Y-m-d'), $reportNow->format('Y-m-d')],
                'yesterday' => [$reportNow->copy()->subDay()->format('Y-m-d'), $reportNow->copy()->subDay()->format('Y-m-d')],
                'last_7_days' => [$reportNow->copy()->subDays(6)->format('Y-m-d'), $reportNow->format('Y-m-d')],
                'last_15_days' => [$reportNow->copy()->subDays(14)->format('Y-m-d'), $reportNow->format('Y-m-d')],
                'last_30_days' => [$reportNow->copy()->subDays(29)->format('Y-m-d'), $reportNow->format('Y-m-d')],
                'last_month' => [
                    $reportNow->copy()->subMonthNoOverflow()->startOfMonth()->format('Y-m-d'),
                    $reportNow->copy()->subMonthNoOverflow()->endOfMonth()->format('Y-m-d'),
                ],
                'custom' => [
                    (string) ($validated['date_from'] ?? $reportNow->copy()->startOfMonth()->format('Y-m-d')),
                    (string) ($validated['date_to'] ?? $reportNow->copy()->endOfMonth()->format('Y-m-d')),
                ],
                default => [
                    $reportNow->copy()->startOfMonth()->format('Y-m-d'),
                    $reportNow->copy()->endOfMonth()->format('Y-m-d'),
                ],
            };
        }
        abort_if($dateFrom > $dateTo, 422, '开始日期不能晚于结束日期。');

        // This controller is the subscription-project report. Dashboard scope can
        // contain departments from every project, so intersect it with the
        // subscription operation tree before building filters, operators or data.
        // Fashion/general project reports perform the same isolation through
        // OperationProjectCatalog in FashionOperationReportController.
        $visibleDepartmentIds = $this->visibleSubscriptionDepartmentIds($context);
        $departments = Department::business()->whereIn('id', $visibleDepartmentIds)
            ->orderBy('sort')->orderBy('name')->get();
        $selectedDepartmentIds = collect($validated['operation_department_ids'] ?? [])
            ->map(fn ($id) => (int) $id)->unique()->values();
        $excludeResigned = $isOperationPortal ? true : (bool) ($validated['exclude_resigned'] ?? $isDashboard);
        abort_unless($selectedDepartmentIds->diff($visibleDepartmentIds)->isEmpty(), 403);

        $allReports = OperationReport::query()
            // The dashboard never reads the submitted metric snapshot. Avoid
            // hydrating that large JSON column (and unrelated audit columns)
            // on every page load.
            ->select([
                'id',
                'report_date',
                'operator_user_id',
                'operator_name',
                'operation_department_id',
                'operation_department_name',
                'advertising_rows',
                'actual_ad_spend',
                'status',
            ])
            ->whereIn('operation_department_id', $visibleDepartmentIds)
            ->when($selectedDepartmentIds->isNotEmpty(), fn ($query) => $query->whereIn('operation_department_id', $selectedDepartmentIds->all()))
            ->whereBetween('report_date', [$dateFrom, $dateTo])
            ->orderBy('id')
            ->get();
        $operatorDepartmentIds = $selectedDepartmentIds->isNotEmpty() ? $selectedDepartmentIds->all() : $visibleDepartmentIds;
        $operationViewerLimitedToSelf = $this->isOperationPortal($context)
            && ! $this->isBoss($context['user'])
            && $this->departmentAuthorization->managedDepartmentIds($context['user'])->intersect($visibleDepartmentIds)->isEmpty();
        $optionDepartmentIds = $isOperationPortal ? $visibleDepartmentIds : $operatorDepartmentIds;
        $operatorOptions = AdminUser::query()
            ->with('departments')
            ->where(function ($accounts) {
                $accounts->where('status', AdminUser::STATUS_ACTIVE)
                    ->orWhere('employment_status', 'resigned');
            })
            ->when($excludeResigned, fn ($query) => $query->where(function ($employment) {
                $employment->whereNull('employment_status')->orWhere('employment_status', '!=', 'resigned');
            }))
            ->whereHas('departments', fn ($query) => $query->whereIn('admin_roles.id', $optionDepartmentIds))
            ->when($operationViewerLimitedToSelf, fn ($query) => $query->whereKey($context['user']->getKey()))
            ->orderBy('name')->orderBy('username')
            ->get()
            ->unique('id')->values();
        $operators = $isOperationPortal && $selectedDepartmentIds->isNotEmpty()
            ? $operatorOptions->filter(fn (AdminUser $operator) => $operator->departments
                ->pluck('id')->intersect($selectedDepartmentIds)->isNotEmpty())->values()
            : $operatorOptions;
        $selectedOperatorId = isset($validated['operator_user_id'])
            ? (int) $validated['operator_user_id']
            : null;
        if ($selectedOperatorId !== null) {
            abort_unless($operators->contains(fn (AdminUser $operator) => (int) $operator->getKey() === $selectedOperatorId), 403);
            $operators = $operators->where('id', $selectedOperatorId)->values();
        }
        $operatorIds = $operators->pluck('id')->map(fn ($id) => (int) $id)->values();
        // The report table is store-based, so the store list must not be
        // inferred only from orders in the selected period. An owned Shopify
        // store still needs a row when it has no orders (or only advertising
        // spend) in the range.
        $ownedShopifyDomainsByOperator = AssistantDomainStore::query()
            ->whereIn('owner_user_id', $operatorIds->all())
            ->whereNotNull('domain')
            ->where('domain', '!=', '')
            ->where(function ($stores): void {
                $stores->whereRaw('LOWER(TRIM(site_builder)) = ?', ['shopify'])
                    ->orWhereHas('shopifyConnection');
            })
            ->get(['id', 'owner_user_id', 'domain'])
            ->groupBy(fn (AssistantDomainStore $store): int => (int) $store->owner_user_id)
            ->map(fn (Collection $stores): Collection => $stores
                ->pluck('domain')
                ->map(fn ($domain): string => trim((string) $domain))
                ->filter()
                ->unique(fn (string $domain): string => mb_strtolower($domain))
                ->sort()
                ->values());
        // Departments were eager-loaded with the operators above. Resolving the
        // department through the service here used to execute the operation tree
        // query plus a pivot query once for every operator.
        $subscriptionDepartmentLookup = array_fill_keys(
            collect($operatorDepartmentIds)->map(fn ($id): int => (int) $id)->all(),
            true,
        );
        $operatorDepartments = $operators->mapWithKeys(function (AdminUser $operator) use ($subscriptionDepartmentLookup): array {
            $candidateDepartments = $operator->departments
                ->filter(fn (Department $department): bool => isset($subscriptionDepartmentLookup[(int) $department->getKey()]));
            $department = $candidateDepartments
                ->first(fn (Department $department): bool => (bool) ($department->pivot?->is_primary ?? false))
                ?: $candidateDepartments->sortBy(fn (Department $department): int => (int) $department->getKey())->first();

            return [(int) $operator->getKey() => $department];
        });
        $operatorFallbackNameCounts = $operators->groupBy(function (AdminUser $operator) use ($operatorDepartments): string {
            $department = $operatorDepartments->get((int) $operator->getKey());

            return implode('|', [
                (int) ($department?->getKey() ?? 0),
                $this->normalizeOperatorName((string) ($operator->name ?: $operator->username)),
            ]);
        })->map->count();
        // 广告费始终跟随当前运营筛选范围。历史导入或账号重建后，报表里的
        // operator_user_id 可能已经不是当前账号 ID，因此不能在姓名兜底匹配前
        // 直接按当前 ID 删除这些记录。仅为同部门、同姓名且当前唯一的运营人员
        // 保留历史记录，避免同名人员之间串数据。
        $operatorIdLookup = array_fill_keys($operatorIds->all(), true);
        $fallbackOperatorKeys = $operators
            ->filter(function (AdminUser $operator) use ($operatorDepartments, $operatorFallbackNameCounts): bool {
                $department = $operatorDepartments->get((int) $operator->getKey());
                if (! $department) {
                    return false;
                }

                $key = (int) $department->getKey().'|'.$this->normalizeOperatorName(
                    (string) ($operator->name ?: $operator->username)
                );

                return (int) $operatorFallbackNameCounts->get($key, 0) === 1;
            })
            ->mapWithKeys(function (AdminUser $operator) use ($operatorDepartments): array {
                $department = $operatorDepartments->get((int) $operator->getKey());

                return [
                    (int) $department->getKey().'|'.$this->normalizeOperatorName(
                        (string) ($operator->name ?: $operator->username)
                    ) => true,
                ];
            });
        $allReports = $allReports->filter(function (OperationReport $report) use ($operatorIdLookup, $fallbackOperatorKeys): bool {
            if (isset($operatorIdLookup[(int) $report->operator_user_id])) {
                return true;
            }

            $fallbackKey = (int) $report->operation_department_id.'|'
                .$this->normalizeOperatorName((string) $report->operator_name);

            return (bool) $fallbackOperatorKeys->get($fallbackKey, false);
        })->values();
        // 同一运营、同一日期可能保留过历史重提记录。展示时优先使用已审核记录，
        // 避免旧的待审核/驳回记录覆盖已经审核通过的广告费。
        $preferredReport = static function ($reports): ?OperationReport {
            return $reports->sortByDesc(fn (OperationReport $report) => [
                $report->status === OperationReport::STATUS_APPROVED ? 1 : 0,
                (int) $report->getKey(),
            ])->first();
        };
        $reportsByOperatorDate = $allReports
            ->groupBy(fn (OperationReport $report) => (int) $report->operator_user_id.'|'.$report->report_date->format('Y-m-d'))
            ->map($preferredReport);
        // 兼容历史导入数据中运营用户 ID 发生变化的情况：仅在同部门、同日期、同姓名
        // 只有一个明确匹配结果时兜底，避免同名运营之间串数据。
        $reportsByDepartmentNameDate = $allReports
            ->groupBy(fn (OperationReport $report) => implode('|', [
                (int) $report->operation_department_id,
                $report->report_date->format('Y-m-d'),
                $this->normalizeOperatorName((string) $report->operator_name),
            ]));
        $advertisingAccountNumbers = $allReports->flatMap(fn (OperationReport $report) => collect($report->advertising_rows ?: [])
            ->pluck('account_number')->map(fn ($number) => trim((string) $number))->filter())
            ->unique()->values();
        $advertisingAccountTimezones = collect(app(\App\Portals\Assistant\AppLovinAccountTimezoneService::class)
            ->currentTimezones($operatorIds, $advertisingAccountNumbers));
        $reportForOperatorDate = function (AdminUser $operator, string $date) use (
            $reportsByOperatorDate,
            $reportsByDepartmentNameDate,
            $operatorDepartments,
            $operatorFallbackNameCounts,
            $preferredReport,
        ): ?OperationReport {
            $report = $reportsByOperatorDate->get((int) $operator->getKey().'|'.$date);
            $department = $operatorDepartments->get((int) $operator->getKey());
            if ($report || ! $department) {
                return $report;
            }

            $nameKey = (int) $department->getKey().'|'.$this->normalizeOperatorName((string) ($operator->name ?: $operator->username));
            if ((int) $operatorFallbackNameCounts->get($nameKey, 0) !== 1) {
                return null;
            }

            $fallbackReports = $reportsByDepartmentNameDate->get(implode('|', [
                (int) $department->getKey(),
                $date,
                $this->normalizeOperatorName((string) ($operator->name ?: $operator->username)),
            ]), collect());
            $fallbackOperatorIds = $fallbackReports->pluck('operator_user_id')->map(fn ($id) => (int) $id)->unique();

            return $fallbackOperatorIds->count() === 1 ? $preferredReport($fallbackReports) : null;
        };
        $timezoneDecisions = [];
        if ($isTimezoneRoiMode) {
            $validTimezones = array_fill_keys(array_keys($this->timezoneOptions()), true);
            foreach ($operators as $operator) {
                $cursor = Carbon::createFromFormat('Y-m-d', $dateFrom);
                $lastDate = Carbon::createFromFormat('Y-m-d', $dateTo);
                while ($cursor->lte($lastDate)) {
                    $date = $cursor->format('Y-m-d');
                    $report = $reportForOperatorDate($operator, $date);
                    $decision = $this->advertisingTimezoneDecision(
                        $report?->status === OperationReport::STATUS_APPROVED ? $report : null,
                        $validTimezones,
                        $advertisingAccountTimezones->all(),
                        (int) $operator->getKey(),
                    );
                    $timezoneDecisions[(int) $operator->getKey().'|'.$date] = array_merge($decision, [
                        'operator_user_id' => (int) $operator->getKey(),
                        'date' => $date,
                    ]);
                    $cursor->addDay();
                }
            }
        }
        // Version only the selected range. A new order outside a historical
        // report used to invalidate every cached range and force an unnecessary
        // full recalculation.
        $sourceStart = $isTimezoneRoiMode
            ? Carbon::createFromFormat('Y-m-d H:i:s', $dateFrom.' 00:00:00', 'UTC')->subDay()
            : Carbon::createFromFormat('Y-m-d H:i:s', $dateFrom.' 00:00:00', $timezone)->utc();
        $sourceEnd = $isTimezoneRoiMode
            ? Carbon::createFromFormat('Y-m-d H:i:s', $dateTo.' 23:59:59', 'UTC')->addDay()
            : Carbon::createFromFormat('Y-m-d H:i:s', $dateTo.' 23:59:59', $timezone)->utc();
        $orderSourceVersion = implode('-', [
            (int) AssistantShopifyStoreOrder::query()
                ->whereBetween('shopify_created_at', [$sourceStart, $sourceEnd])
                ->max('id'),
            (int) LogisticsOrder::query()
                ->whereBetween('order_created_at', [$sourceStart, $sourceEnd])
                ->max('id'),
        ]);
        $decisionVersion = $isTimezoneRoiMode ? sha1(json_encode($timezoneDecisions)) : $timezone;
        $cacheKey = 'assistant-operation-report:v9-history-range-source:'.$orderSourceVersion.':'.$this->metrics->ownerHistoryCacheVersion().':'.$calculationMode.':'.$decisionVersion.':'.$dateFrom.':'.$dateTo.':'.sha1($operatorIds->implode(','));
        $calculatedByOperator = Cache::remember($cacheKey, now()->addMinutes(5), function () use ($operatorIds, $dateFrom, $dateTo, $timezone, $isTimezoneRoiMode, $timezoneDecisions): array {
            $calculated = [];
            // Short dashboard ranges can safely process more operators per
            // batch. The previous fixed batch size of two repeated the same
            // store/history/order queries dozens of times on a cold cache.
            $rangeDays = Carbon::parse($dateFrom)->diffInDays(Carbon::parse($dateTo)) + 1;
            $operatorBatchSize = match (true) {
                $rangeDays <= 14 => 50,
                $rangeDays <= 31 => 40,
                $rangeDays <= 62 => 20,
                default => 10,
            };
            if (! $isTimezoneRoiMode) {
                foreach ($operatorIds->chunk($operatorBatchSize) as $operatorIdBatch) {
                    $calculated += $this->metrics->buildRangeForOperators(
                        $dateFrom,
                        $dateTo,
                        $operatorIdBatch->values()->all(),
                        $timezone,
                        attributeByStoreOwnerHistory: true,
                        useShopifySourceMetrics: true,
                    );
                    gc_collect_cycles();
                }

                return $calculated;
            }

            foreach ($operatorIds as $operatorId) {
                $calculated[(int) $operatorId] = ['rows' => [], 'totals' => [], 'warnings' => []];
            }
            // Missing account timezone must not make the existing order and
            // revenue figures disappear. Keep those rows on the report's
            // established default timezone, while roi_timezone_missing still
            // prevents every ROI calculation for that day.
            $decisionGroups = collect($timezoneDecisions)
                ->map(function (array $decision) use ($timezone): array {
                    $decision['calculation_timezone'] = $decision['timezone'] ?: $timezone;

                    return $decision;
                })
                ->groupBy('calculation_timezone');
            foreach ($decisionGroups as $decisionTimezone => $decisions) {
                $datesByOperator = $decisions->groupBy('operator_user_id')->map(
                    fn (Collection $items): Collection => $items->pluck('date')->unique()->values()
                );
                $timezoneOperatorIds = $datesByOperator->keys()->map(fn ($id): int => (int) $id)->values();
                foreach ($timezoneOperatorIds->chunk($operatorBatchSize) as $operatorIdBatch) {
                    $timezoneResult = $this->metrics->buildRangeForOperators(
                        $dateFrom,
                        $dateTo,
                        $operatorIdBatch->values()->all(),
                        (string) $decisionTimezone,
                        attributeByStoreOwnerHistory: true,
                        useShopifySourceMetrics: true,
                    );
                    foreach ($operatorIdBatch as $operatorId) {
                        $allowedDates = array_fill_keys($datesByOperator->get((int) $operatorId, collect())->all(), true);
                        $rows = collect($timezoneResult[(int) $operatorId]['rows'] ?? [])
                            ->filter(fn (array $row): bool => isset($allowedDates[(string) ($row['date'] ?? '')]))
                            ->values()->all();
                        $calculated[(int) $operatorId]['rows'] = array_merge($calculated[(int) $operatorId]['rows'], $rows);
                        $calculated[(int) $operatorId]['warnings'] = array_merge(
                            $calculated[(int) $operatorId]['warnings'],
                            $timezoneResult[(int) $operatorId]['warnings'] ?? [],
                        );
                    }
                    gc_collect_cycles();
                }
            }

            return $calculated;
        });

        $approvedReports = $allReports->where('status', OperationReport::STATUS_APPROVED);
        $approvedReportDatesByOperator = $approvedReports
            ->groupBy(fn (OperationReport $report): int => (int) $report->operator_user_id)
            ->map(fn ($reports) => $reports
                ->map(fn (OperationReport $report): string => $report->report_date->format('Y-m-d'))
                ->unique()
                ->values());
        $approvedReportDatesByDepartmentName = $approvedReports
            ->groupBy(fn (OperationReport $report): string => (int) $report->operation_department_id.'|'
                .$this->normalizeOperatorName((string) $report->operator_name))
            ->map(fn ($reports) => $reports
                ->map(fn (OperationReport $report): string => $report->report_date->format('Y-m-d'))
                ->unique()
                ->values());

        $rows = [];
        foreach ($operators as $operator) {
            $calculatedRows = collect($calculatedByOperator[(int) $operator->getKey()]['rows'] ?? []);
            $operationDepartment = $operatorDepartments->get((int) $operator->getKey());
            $calculatedRowsByDate = $calculatedRows->groupBy('date');

            // A report with approved advertising spend is itself a valid daily report row,
            // even when the operator did not place any orders on that date.
            $approvedReportDates = collect($approvedReportDatesByOperator->get((int) $operator->getKey(), []));
            if ($operationDepartment) {
                $operatorNameKey = (int) $operationDepartment->getKey().'|'.$this->normalizeOperatorName((string) ($operator->name ?: $operator->username));
                if ((int) $operatorFallbackNameCounts->get($operatorNameKey, 0) === 1) {
                    $approvedReportDates = $approvedReportDates->merge(
                        $approvedReportDatesByDepartmentName->get($operatorNameKey, collect())
                    );
                }
            }
            foreach ($approvedReportDates->unique() as $approvedReportDate) {
                if (! $calculatedRowsByDate->has($approvedReportDate)) {
                    $calculatedRowsByDate->put($approvedReportDate, collect([$this->emptyMetricRow(
                        $approvedReportDate,
                        (string) ($operator->name ?: $operator->username),
                    )]));
                }
            }
            if ($selectedOperatorId !== null) {
                $cursor = Carbon::createFromFormat('Y-m-d', $dateFrom);
                $lastDate = Carbon::createFromFormat('Y-m-d', $dateTo);
                while ($cursor->lte($lastDate)) {
                    $emptyDate = $cursor->format('Y-m-d');
                    if (! $calculatedRowsByDate->has($emptyDate)) {
                        $calculatedRowsByDate->put($emptyDate, collect([$this->emptyMetricRow(
                            $emptyDate,
                            (string) ($operator->name ?: $operator->username),
                        )]));
                    }
                    $cursor->addDay();
                }
            }
            $ownedShopifyDomains = collect($ownedShopifyDomainsByOperator->get((int) $operator->getKey(), collect()));
            if ($ownedShopifyDomains->isNotEmpty()) {
                // Assistant/dashboard range views only need one zero-valued
                // seed row per store because they aggregate the whole range.
                // The operation portal remains daily, so seed every date.
                $storeSeedDates = $isOperationPortal
                    ? collect(Carbon::parse($dateFrom)->daysUntil(Carbon::parse($dateTo)->addDay()))
                        ->map(fn (Carbon $date): string => $date->format('Y-m-d'))
                    : collect([$dateTo]);
                foreach ($storeSeedDates as $storeSeedDate) {
                    $dateRows = collect($calculatedRowsByDate->get($storeSeedDate, collect()));
                    $existingDomains = $dateRows->pluck('shop_domain')
                        ->map(fn ($domain): string => mb_strtolower(trim((string) $domain)))
                        ->all();
                    foreach ($ownedShopifyDomains as $domain) {
                        if (! in_array(mb_strtolower($domain), $existingDomains, true)) {
                            $dateRows->push($this->emptyMetricRow(
                                $storeSeedDate,
                                (string) ($operator->name ?: $operator->username),
                                '—',
                                $domain,
                            ));
                        }
                    }
                    $calculatedRowsByDate->put($storeSeedDate, $dateRows);
                }
            }
            $calculatedRowsByDate = $calculatedRowsByDate->sortKeys();
            foreach ($calculatedRowsByDate as $rowDate => $dateRows) {
                $report = $reportForOperatorDate($operator, (string) $rowDate);
                $approvedReport = $report?->status === OperationReport::STATUS_APPROVED ? $report : null;
                $timezoneDecision = $isTimezoneRoiMode
                    ? ($timezoneDecisions[(int) $operator->getKey().'|'.$rowDate] ?? ['timezone' => null, 'account_number' => null, 'missing' => true])
                    : ['timezone' => $timezone, 'account_number' => null, 'missing' => false];
                $timezoneMissing = $isTimezoneRoiMode
                    && $approvedReport
                    && (float) $approvedReport->actual_ad_spend > 0
                    && (bool) ($timezoneDecision['missing'] ?? true);
                $isEmptyOrderDay = (int) $dateRows->sum('total_orders') === 0
                    && $dateRows->every(fn (array $row) => ($row['shop_domain'] ?? '—') === '—');
                $advertisingMedia = collect($approvedReport?->advertising_rows ?: [])
                    ->filter(fn (array $row): bool => (float) ($row['actual_spend'] ?? 0) > 0)
                    ->map(fn (array $row) => trim((string) ($row['media_source'] ?? '')) ?: '其他')
                    ->unique(fn (string $media) => mb_strtolower($media))
                    ->values();
                if ($isEmptyOrderDay && $approvedReport) {
                    if ($advertisingMedia->isNotEmpty()) {
                        $dateRows = $advertisingMedia->map(fn (string $media) => $this->emptyMetricRow(
                            (string) $rowDate,
                            (string) ($operator->name ?: $operator->username),
                            $media,
                        ));
                    }
                } elseif ($advertisingMedia->isNotEmpty()) {
                    $existingMediaKeys = $dateRows->pluck('media_source')
                        ->map(fn ($media) => mb_strtolower(trim((string) $media) ?: '其他'))
                        ->all();
                    foreach ($advertisingMedia as $media) {
                        if (! in_array(mb_strtolower($media), $existingMediaKeys, true)) {
                            $dateRows->push($this->emptyMetricRow(
                                (string) $rowDate,
                                (string) ($operator->name ?: $operator->username),
                                $media,
                            ));
                        }
                    }
                }
                $mediaMetrics = collect($this->metrics->mediaRoiSummary(
                    $dateRows->values()->all(),
                    $approvedReport?->advertising_rows ?: [],
                ))->keyBy(fn (array $row) => mb_strtolower(trim((string) $row['media_source'])));
                $revenueByMedia = $dateRows->groupBy(fn (array $row) => mb_strtolower(trim((string) ($row['media_source'] ?? '其他'))))
                    ->map(fn ($items) => (float) $items->sum('first_total_revenue'));
                $reportFirstRevenue = (float) $dateRows->sum('first_total_revenue');
                $reportFirstCost = (float) $dateRows->sum(fn (array $row) => (float) ($row['first_purchase_cost'] ?? 0)
                    + (float) ($row['first_shipping_cost'] ?? 0)
                    + (float) ($row['first_return_fee'] ?? 0)
                );
                $reportActualAdSpend = (float) ($approvedReport?->actual_ad_spend ?? 0);
                $reportFirstProfit = $reportFirstRevenue - $reportActualAdSpend - $reportFirstCost;
                $dailyMediaNames = $dateRows->pluck('media_source')
                    ->map(fn ($media) => trim((string) $media) ?: '其他')
                    ->unique()
                    ->filter(function (string $media) use ($dateRows): bool {
                        $orderCount = (int) $dateRows
                            ->filter(fn (array $row) => mb_strtolower(trim((string) ($row['media_source'] ?? '其他'))) === mb_strtolower($media))
                            ->sum('first_total_orders');

                        return mb_strtolower($media) !== mb_strtolower(LogisticsOrder::MEDIA_SOURCE_OTHER)
                            || $orderCount > 0;
                    })
                    ->values();
                $dailySummary = [
                    'daily_first_subscription_orders' => (int) $dateRows->sum('first_subscription_orders'),
                    'daily_first_total_orders' => (int) $dateRows->sum('first_total_orders'),
                    'daily_first_total_revenue' => $reportFirstRevenue,
                    'daily_first_average_order_value' => (int) $dateRows->sum('first_total_orders') > 0
                        ? $reportFirstRevenue / (int) $dateRows->sum('first_total_orders')
                        : null,
                    'daily_first_total_cost' => $reportFirstCost,
                    'daily_first_loss_rate' => $reportFirstCost > 0 ? $reportFirstProfit / $reportFirstCost : null,
                    'daily_media_names' => $dailyMediaNames->all(),
                    'daily_media_order_counts' => $dailyMediaNames->map(function (string $media) use ($dateRows): int {
                        return (int) $dateRows
                            ->filter(fn (array $row) => mb_strtolower(trim((string) ($row['media_source'] ?? '其他'))) === mb_strtolower($media))
                            ->sum('first_total_orders');
                    })->all(),
                    'daily_media_ad_spends' => $dailyMediaNames->map(function (string $media) use ($mediaMetrics): float {
                        return (float) ($mediaMetrics->get(mb_strtolower($media))['actual_ad_spend'] ?? 0);
                    })->all(),
                    'daily_media_rois' => $dailyMediaNames->map(function (string $media) use ($mediaMetrics, $timezoneMissing): ?float {
                        if ($timezoneMissing) {
                            return null;
                        }
                        $metric = $mediaMetrics->get(mb_strtolower($media));

                        return isset($metric['first_roi']) ? (float) $metric['first_roi'] : null;
                    })->all(),
                    'daily_first_roi' => ! $timezoneMissing && $reportActualAdSpend > 0 ? $reportFirstRevenue / $reportActualAdSpend : null,
                    'daily_renewal_orders' => (int) $dateRows->sum('renewal_orders'),
                    'daily_renewal_revenue' => (float) $dateRows->sum('renewal_revenue'),
                    'roi_timezone' => $timezoneDecision['timezone'] ?? null,
                    'roi_timezone_account' => $timezoneDecision['account_number'] ?? null,
                    'roi_timezone_missing' => $timezoneMissing,
                ];

                foreach ($dateRows as $row) {
                    $mediaKey = mb_strtolower(trim((string) ($row['media_source'] ?? '其他')));
                    $mediaSpend = (float) ($mediaMetrics->get($mediaKey)['actual_ad_spend'] ?? 0);
                    $mediaRevenue = (float) ($revenueByMedia->get($mediaKey) ?? 0);
                    $isMediaPlaceholder = trim((string) ($row['shop_domain'] ?? '')) === '—';
                    $allocatedSpend = $mediaRevenue > 0
                        ? $mediaSpend * (float) ($row['first_total_revenue'] ?? 0) / $mediaRevenue
                        : ($isMediaPlaceholder ? $mediaSpend : 0.0);
                    $totalCost = (float) ($row['first_purchase_cost'] ?? 0)
                        + (float) ($row['first_shipping_cost'] ?? 0)
                        + (float) ($row['first_return_fee'] ?? 0);
                    $profit = (float) ($row['first_total_revenue'] ?? 0) - $allocatedSpend - $totalCost;
                    $rows[] = array_merge($row, $dailySummary, [
                        '_report_id' => $operator->getKey().'|'.$rowDate,
                        'operator_user_id' => (int) $operator->getKey(),
                        'date' => (string) $rowDate,
                        'operator_name' => (string) ($operator->name ?: $operator->username),
                        'is_resigned' => (string) $operator->employment_status === 'resigned',
                        'hired_at' => $operator->hired_at?->format('Y-m-d'),
                        'operation_department_name' => (string) ($operationDepartment?->name ?: $report?->operation_department_name ?: '未填写部门'),
                        'operation_department_id' => (int) ($operationDepartment?->getKey() ?? $report?->operation_department_id ?? 0),
                        'team_position' => (string) ($operator->departments->firstWhere('id', $operationDepartment?->getKey())?->pivot?->position ?: Department::POSITION_MEMBER),
                        'media_roi' => $timezoneMissing ? null : ($mediaMetrics->get($mediaKey)['first_roi'] ?? null),
                        'allocated_actual_ad_spend' => $allocatedSpend,
                        'first_total_cost' => $totalCost,
                        'first_profit' => $profit,
                        'first_loss_rate' => $totalCost > 0 ? $profit / $totalCost : null,
                        'submission_status' => $report?->status,
                        'submission_status_label' => $report?->statusLabel() ?? '未提报',
                        'report_actual_ad_spend' => $approvedReport ? (float) $approvedReport->actual_ad_spend : null,
                        'report_first_roi' => ! $timezoneMissing && $approvedReport && (float) $approvedReport->actual_ad_spend > 0
                            ? $reportFirstRevenue / (float) $approvedReport->actual_ad_spend
                            : null,
                    ]);
                }
            }
        }
        $dailySourceRows = collect($rows);
        // The operation portal is a daily performance report. A multi-day filter
        // must keep one report group per operator and date instead of folding the
        // whole selected range into a single operator total. Assistant/dashboard
        // views retain their existing range aggregation behaviour.
        $rows = $isOperationPortal
            ? $this->aggregateDailyRows($rows)
            : $this->aggregateRangeRows($rows, $dateFrom, $dateTo);
        $rows = array_map(function (array $row): array {
            $row['daily_first_roi_class'] = $this->roiClass($row['daily_first_roi'] ?? null);
            $row['daily_media_roi_classes'] = array_map(fn ($roi): string => $this->roiClass($roi), $row['daily_media_rois'] ?? []);

            return $row;
        }, $rows);
        $sortBy = $validated['sort_by'] ?? null;
        $sortDirection = (string) ($validated['sort_direction'] ?? 'desc');
        usort($rows, function (array $a, array $b) use ($sortBy, $sortDirection, $displayMode): int {
            if ($displayMode === 'team') {
                $rank = static fn (array $row): int => match ($row['team_position'] ?? Department::POSITION_MEMBER) {
                    Department::POSITION_MANAGER => 0,
                    Department::POSITION_DEPUTY => 1,
                    default => 2,
                };

                return [$a['operation_department_name'], $rank($a), $a['operator_name'], $a['shop_domain']]
                    <=> [$b['operation_department_name'], $rank($b), $b['operator_name'], $b['shop_domain']];
            }
            if ($sortBy !== null) {
                $valueKey = $sortBy === 'first_subscription_orders'
                    ? 'daily_first_subscription_orders'
                    : 'daily_first_total_orders';
                $comparison = ((int) ($a[$valueKey] ?? 0)) <=> ((int) ($b[$valueKey] ?? 0));
                if ($comparison !== 0) {
                    return $sortDirection === 'asc' ? $comparison : -$comparison;
                }
            }

            $operatorComparison = [$a['operation_department_name'], $a['operator_name']]
                <=> [$b['operation_department_name'], $b['operator_name']];
            if ($operatorComparison !== 0) {
                return $operatorComparison;
            }
            $dateComparison = strcmp((string) ($b['date'] ?? ''), (string) ($a['date'] ?? ''));
            if ($dateComparison !== 0) {
                return $dateComparison;
            }

            return (string) ($a['shop_domain'] ?? '') <=> (string) ($b['shop_domain'] ?? '');
        });

        $totals = $this->totals($rows);
        $totals['first_roi_class'] = $this->roiClass($totals['first_roi'] ?? null);
        $departmentSummaryRows = collect($rows)
            ->groupBy(fn (array $row): string => trim((string) ($row['operation_department_name'] ?? '')) ?: '未分配部门')
            ->map(function (Collection $members, string $department): array {
                $orders = (int) $members->sum('first_total_orders');
                $revenue = round((float) $members->sum('first_total_revenue'), 2);
                $renewalRevenue = round((float) $members->sum('renewal_revenue'), 2);
                $adSpend = round((float) $members->unique('_report_id')->sum('report_actual_ad_spend'), 2);
                $cost = round((float) $members->sum('first_total_cost'), 2);

                return [
                    'department' => $department,
                    'media' => $members->pluck('daily_media_names')->flatten()->filter()->unique()->count() > 1
                        ? '合并媒体' : ($members->pluck('daily_media_names')->flatten()->filter()->first() ?: '—'),
                    'order_count' => $orders,
                    'revenue' => $revenue,
                    'aov' => $orders > 0 ? $revenue / $orders : null,
                    'ad_spend' => $adSpend,
                    'service_fee' => 0.0,
                    'store_fee' => 0.0,
                    'misc_fee_rmb' => 0.0,
                    'roi' => $adSpend > 0 ? $revenue / $adSpend : null,
                    'profit' => round($revenue + $renewalRevenue - $adSpend - $cost, 2),
                ];
            })->sortByDesc('order_count')->values();
        if ($isExport) {
            abort_if($isDashboard || $isOperationPortal, 403);

            return $this->reportExporter->response(
                (string) ($validated['export_mode'] ?? 'summary'),
                $rows,
                $dateFrom,
                $dateTo,
                (string) ($validated['download_token'] ?? ''),
            );
        }
        $personalDates = $isPersonalMode
            ? collect(range(0, (int) Carbon::parse($dateFrom)->diffInDays(Carbon::parse($dateTo))))
                ->map(fn (int $offset): string => Carbon::parse($dateFrom)->addDays($offset)->format('Y-m-d'))
            : collect();
        $personalRows = $isPersonalMode
            ? collect($rows)->unique('_report_id')->map(function (array $row) use ($dailySourceRows, $personalDates, $profitCoefficient): array {
                $operatorDailyRows = $dailySourceRows->where('operator_user_id', $row['operator_user_id']);
                $days = $personalDates->map(function (string $date) use ($operatorDailyRows, $profitCoefficient): array {
                    $source = $operatorDailyRows->firstWhere('date', $date);
                    $revenue = (float) ($source['daily_first_total_revenue'] ?? 0);
                    $adSpend = (float) ($source['report_actual_ad_spend'] ?? 0);
                    $timezoneMissing = (bool) ($source['roi_timezone_missing'] ?? false);
                    $profit = round($revenue / $profitCoefficient - $adSpend, 2);

                    return [
                        'date' => $date,
                        'first_subscription_orders' => (int) ($source['daily_first_subscription_orders'] ?? 0),
                        'first_total_orders' => (int) ($source['daily_first_total_orders'] ?? 0),
                        'first_total_revenue' => $revenue,
                        'ad_spend' => $adSpend,
                        'roi' => ! $timezoneMissing && $adSpend > 0 ? $revenue / $adSpend : null,
                        'roi_class' => $this->roiClass(! $timezoneMissing && $adSpend > 0 ? $revenue / $adSpend : null),
                        'roi_timezone_missing' => $timezoneMissing,
                        'profit' => $profit,
                    ];
                })->values();
                $periodProfit = round((float) $days->sum('first_total_revenue') / $profitCoefficient - (float) $days->sum('ad_spend'), 2);

                return [
                    'operator_user_id' => $row['operator_user_id'],
                    'operation_department_name' => $row['operation_department_name'], 'operator_name' => $row['operator_name'],
                    'is_resigned' => $row['is_resigned'] ?? false, 'calculation_days' => $row['calculation_days'],
                    'first_subscription_orders' => (int) $row['daily_first_subscription_orders'], 'first_total_orders' => (int) $row['daily_first_total_orders'],
                    'first_subscription_rate' => (int) $row['daily_first_total_orders'] > 0 ? (int) $row['daily_first_subscription_orders'] / (int) $row['daily_first_total_orders'] : null,
                    'actual_ad_spend' => (float) $row['report_actual_ad_spend'], 'first_total_revenue' => (float) $row['daily_first_total_revenue'],
                    'first_average_order_value' => $row['daily_first_average_order_value'], 'first_total_cost' => (float) $row['daily_first_total_cost'],
                    'first_loss_rate' => $row['daily_first_loss_rate'], 'media_names' => $row['daily_media_names'],
                    'media_order_counts' => $row['daily_media_order_counts'], 'media_ad_spends' => $row['daily_media_ad_spends'],
                    'media_rois' => $row['daily_media_rois'], 'media_roi_classes' => $row['daily_media_roi_classes'],
                    'first_roi' => $row['daily_first_roi'], 'first_roi_class' => $row['daily_first_roi_class'],
                    'roi_timezone_missing' => (bool) ($row['roi_timezone_missing'] ?? false),
                    'profit' => $periodProfit,
                    'continuous_loss_7' => $this->hasConsecutiveLosses($days, 7),
                    'continuous_loss_14' => $this->hasConsecutiveLosses($days, 14),
                    'continuous_loss' => $this->hasConsecutiveLosses($days, 7),
                    'days' => $days,
                ];
            })->values()
            : collect();

        $canManageDashboardScope = $this->isDashboard($context) && $this->dashboardScopes->canManage($context['user']);
        $dashboardScopeUsers = collect();
        $scopeSelectedUserId = null;
        $scopeSelectedDepartmentIds = [];
        if ($canManageDashboardScope) {
            $dashboardScopeUsers = AdminUser::query()
                ->where('status', AdminUser::STATUS_ACTIVE)
                ->where('id', '!=', $context['user']->getKey())
                ->orderBy('name')->orderBy('username')->get()
                ->reject(fn (AdminUser $user) => $this->dashboardScopes->canManage($user))->values();
            $scopeSelectedUserId = isset($validated['scope_user_id'])
                ? (int) $validated['scope_user_id']
                : (int) ($dashboardScopeUsers->first()?->getKey() ?? 0);
            abort_if($scopeSelectedUserId > 0 && ! $dashboardScopeUsers->contains('id', $scopeSelectedUserId), 403);
            $scopeSelectedDepartmentIds = $scopeSelectedUserId > 0
                ? OperationDashboardDepartmentScope::query()->where('user_id', $scopeSelectedUserId)
                    ->pluck('department_id')->map(fn ($id) => (int) $id)->all()
                : [];
        }

        return view('portals.assistant.operation-reports.index', [
            'portal' => $context['portal']->loadMissing('menus'),
            'user' => $context['user'],
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'dateRange' => $dateRange,
            'timezone' => $timezone,
            'timezoneOptions' => $this->timezoneOptions(),
            'calculationMode' => $calculationMode,
            'isTimezoneRoiMode' => $isTimezoneRoiMode,
            'timezoneDecisions' => $isTimezoneRoiMode ? $timezoneDecisions : [],
            'departments' => $departments,
            'selectedDepartmentIds' => $selectedDepartmentIds->all(),
            'operatorOptions' => $operatorOptions,
            'selectedOperatorId' => $selectedOperatorId,
            'excludeResigned' => $excludeResigned,
            'sortBy' => $sortBy,
            'sortDirection' => $sortDirection,
            'displayMode' => $displayMode,
            'selectedDataMode' => $selectedDataMode,
            'isDashboard' => $isDashboard,
            'isOperationPortal' => $isOperationPortal,
            'isPersonalMode' => $isPersonalMode,
            'isDepartmentMode' => $isDepartmentMode,
            'departmentSummaryRows' => $departmentSummaryRows,
            'personalRange' => $personalRange,
            'personalRangeMode' => $personalRangeMode,
            'profitCoefficient' => $profitCoefficient,
            'personalRows' => $personalRows,
            'rows' => $rows,
            'totals' => $totals,
            'identityRowspans' => $this->identityRowspans($rows),
            'reportRowspans' => $this->reportRowspans($rows),
            'reportBands' => $this->reportBands($rows, $displayMode),
            'reportIndexUrl' => $this->isDashboard($context)
                ? route('operation-dashboard.operation-reports.index')
                : ($this->isOperationPortal($context) ? route('operation.reports.index') : route('assistant.operation-reports.index')),
            'orderDetailsUrl' => $this->isDashboard($context)
                ? route('operation-dashboard.operation-reports.order-details')
                : ($this->isOperationPortal($context) ? route('operation.reports.order-details') : route('assistant.operation-reports.order-details')),
            'canManageDashboardScope' => $canManageDashboardScope,
            'dashboardScopeUsers' => $dashboardScopeUsers,
            'scopeSelectedUserId' => $scopeSelectedUserId,
            'scopeSelectedDepartmentIds' => $scopeSelectedDepartmentIds,
            'dashboardScopeUpdateUrl' => $canManageDashboardScope
                ? route('operation-dashboard.operation-reports.department-scope.update')
                : null,
            'exportSummaryUrl' => ! $isDashboard && ! $isOperationPortal
                ? route('assistant.operation-reports.export', array_merge($request->query(), ['export_mode' => 'summary']))
                : null,
            'exportDetailUrl' => ! $isDashboard && ! $isOperationPortal
                ? route('assistant.operation-reports.export', array_merge($request->query(), ['export_mode' => 'detail']))
                : null,
            'exportProgressUrl' => ! $isDashboard && ! $isOperationPortal
                ? route('assistant.operation-reports.export-progress')
                : null,
        ]);
    }

    public function exportProgress(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'download_token' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9_-]+$/'],
        ]);

        return response()->json(
            $this->reportExporter->progress((string) $validated['download_token'])
        );
    }

    public function updateDepartmentScope(Request $request): RedirectResponse|Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->isDashboard($context) && $this->dashboardScopes->canManage($context['user']), 403);

        $validated = $request->validate([
            'user_id' => ['required', 'integer'],
            'department_ids' => ['nullable', 'array'],
            'department_ids.*' => ['integer', 'distinct'],
        ]);
        $targetUser = AdminUser::query()->where('status', AdminUser::STATUS_ACTIVE)
            ->whereKey((int) $validated['user_id'])->firstOrFail();
        abort_if($this->dashboardScopes->canManage($targetUser), 422, 'Boss 账号始终拥有全部部门权限。');

        $allDepartmentIds = $this->assistantStoreOwners->operationDepartments()
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        $departmentIds = collect($validated['department_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
        abort_unless($departmentIds->diff($allDepartmentIds)->isEmpty(), 422, '选择的部门不在可配置范围内。');

        DB::connection(config('admin.database.connection') ?: config('database.default'))
            ->transaction(function () use ($targetUser, $departmentIds, $context): void {
                OperationDashboardDepartmentScope::query()->where('user_id', $targetUser->getKey())->delete();
                $now = now();
                foreach ($departmentIds as $departmentId) {
                    OperationDashboardDepartmentScope::query()->create([
                        'user_id' => $targetUser->getKey(),
                        'department_id' => $departmentId,
                        'created_by' => $context['user']->getKey(),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            });

        return redirect()->route('operation-dashboard.operation-reports.index', ['scope_user_id' => $targetUser->getKey()])
            ->with('success', $departmentIds->isEmpty() ? '已清空部门授权，该账号将看不到看板报表数据。' : '账号可查看部门已保存。');
    }

    public function orderDetails(Request $request): Response|JsonResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }
        $validated = $request->validate([
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'timezone' => ['nullable', Rule::in(array_keys($this->timezoneOptions()))],
            'operator_user_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(['first_subscription', 'first_normal', 'first_total', 'renewal', 'total'])],
            'shop_domain' => ['nullable', 'string', 'max:255'],
            'media_source' => ['nullable', 'string', 'max:255'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50])],
        ]);
        $visibleDepartmentIds = $this->visibleSubscriptionDepartmentIds($context);
        if ($this->isOperationPortal($context)
            && ! $this->isBoss($context['user'])
            && $this->departmentAuthorization->managedDepartmentIds($context['user'])->intersect($visibleDepartmentIds)->isEmpty()) {
            abort_unless((int) $validated['operator_user_id'] === (int) $context['user']->getKey(), 403);
        }
        $canViewOperator = AdminUser::query()
            ->whereKey((int) $validated['operator_user_id'])
            ->whereHas('departments', fn ($query) => $query->whereIn('admin_roles.id', $visibleDepartmentIds))
            ->exists();
        abort_unless($canViewOperator, 403);

        return response()->json($this->metrics->orderDetailsRange(
            $validated['date_from'],
            $validated['date_to'],
            (int) $validated['operator_user_id'],
            $validated['type'],
            (int) ($validated['page'] ?? 1),
            (int) ($validated['per_page'] ?? 10),
            filled($validated['shop_domain'] ?? null) ? trim((string) $validated['shop_domain']) : null,
            filled($validated['media_source'] ?? null) ? trim((string) $validated['media_source']) : null,
            (string) ($validated['timezone'] ?? OperationReportMetricsService::REPORT_TIMEZONE),
        ));
    }

    /** @return array<string,string> */
    private function timezoneOptions(): array
    {
        $options = [];
        for ($offset = -12; $offset <= 14; $offset++) {
            $value = sprintf('%s%02d:00', $offset < 0 ? '-' : '+', abs($offset));
            $label = 'UTC'.($offset >= 0 ? '+' : '').$offset;
            if ($value === '+08:00') {
                $label .= '（北京时间）';
            }
            if ($value === OperationReportMetricsService::REPORT_TIMEZONE) {
                $label .= '（默认）';
            }
            $options[$value] = $label;
        }

        return $options;
    }

    private function context(Request $request): array|Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        if ($this->isDashboard($context) || $this->isOperationPortal($context)) {
            return $context;
        }
        $this->authorization->assertAssistantPortal($context['portal']);
        abort_unless($this->authorization->isAssistantDepartmentMember($context['user']), 403);

        return $context;
    }

    private function isDashboard(array $context): bool
    {
        return (string) $context['portal']->code === self::DASHBOARD_PORTAL_CODE;
    }

    private function isOperationPortal(array $context): bool
    {
        return (string) $context['portal']->code === self::OPERATION_PORTAL_CODE;
    }

    /** @return list<int> */
    private function visibleSubscriptionDepartmentIds(array $context): array
    {
        $subscriptionDepartmentIds = $this->assistantStoreOwners->operationDepartments()
            ->pluck('id')->map(fn ($id): int => (int) $id)->all();

        return array_values(array_intersect(
            $this->visibleDepartmentIds($context),
            $subscriptionDepartmentIds,
        ));
    }

    /** @return list<int> */
    private function visibleDepartmentIds(array $context): array
    {
        if ($this->isOperationPortal($context)) {
            $allDepartmentIds = $this->assistantStoreOwners->operationDepartments()
                ->pluck('id')->map(fn ($id): int => (int) $id);
            if ($this->isBoss($context['user'])) {
                return $allDepartmentIds->all();
            }

            $managedDepartmentIds = $this->departmentAuthorization->managedDepartmentIds($context['user'])
                ->intersect($allDepartmentIds)->values();
            if ($managedDepartmentIds->isNotEmpty()) {
                return $managedDepartmentIds->all();
            }

            $department = $this->assistantStoreOwners->operationDepartmentForUser($context['user']);

            return $department ? [(int) $department->getKey()] : [];
        }

        if (! $this->isDashboard($context)) {
            return $this->assistantStoreOwners->visibleOperationDepartmentIds($context['user']);
        }

        return $this->dashboardScopes->visibleDepartmentIds($context['user']);
    }

    private function isBoss(AdminUser $user): bool
    {
        return $user->isAdministrator() || strcasecmp((string) $user->username, 'kky_boss') === 0;
    }

    /** @param array<string, bool> $validTimezones
     * @param array<string, string> $accountTimezones
     * @return array{timezone:?string,account_number:?string,missing:bool}
     */
    private function advertisingTimezoneDecision(?OperationReport $report, array $validTimezones, array $accountTimezones = [], int $operatorUserId = 0): array
    {
        if (! $report) {
            return ['timezone' => null, 'account_number' => null, 'missing' => true];
        }

        $account = collect($report->advertising_rows ?: [])
            ->values()
            ->sort(function (array $left, array $right): int {
                $spendComparison = (float) ($right['actual_spend'] ?? 0) <=> (float) ($left['actual_spend'] ?? 0);
                if ($spendComparison !== 0) {
                    return $spendComparison;
                }

                return strcmp(trim((string) ($left['account_number'] ?? '')), trim((string) ($right['account_number'] ?? '')));
            })
            ->first();
        if (! is_array($account)) {
            return ['timezone' => null, 'account_number' => null, 'missing' => true];
        }

        $accountNumber = trim((string) ($account['account_number'] ?? ''));
        $accountKey = $operatorUserId.'|'.mb_strtolower($accountNumber);
        $timezone = trim((string) ($accountTimezones[$accountKey] ?? ($account['timezone'] ?? '')));

        return [
            'timezone' => isset($validTimezones[$timezone]) ? $timezone : null,
            'account_number' => $accountNumber ?: null,
            'missing' => ! isset($validTimezones[$timezone]),
        ];
    }

    private function totals(array $rows): array
    {
        $fields = ['first_subscription_orders', 'first_subscription_revenue', 'first_normal_orders', 'first_normal_revenue', 'first_total_orders', 'first_total_revenue', 'first_purchase_cost', 'first_shipping_cost', 'first_return_fee', 'renewal_orders', 'renewal_revenue', 'renewal_cost', 'total_orders', 'total_revenue'];
        $rowCollection = collect($rows);
        // The selected report spend is repeated on each shop row. Count it once per displayed group.
        $actualAdSpend = (float) $rowCollection->uniqueStrict('_report_id')->sum('report_actual_ad_spend');
        $totals = collect($fields)->mapWithKeys(fn ($field) => [$field => (float) $rowCollection->sum($field)])->all();
        $totals['first_total_cost'] = $totals['first_purchase_cost'] + $totals['first_shipping_cost'] + $totals['first_return_fee'];
        $totals['actual_ad_spend'] = $actualAdSpend;
        $totals['first_profit'] = $totals['first_total_revenue'] - $actualAdSpend - $totals['first_total_cost'];
        $totals['first_loss_rate'] = $totals['first_total_cost'] > 0 ? $totals['first_profit'] / $totals['first_total_cost'] : null;
        // ROI must use revenue and ad spend from the same submitted operators. Mixing revenue
        // from operators without an approved ad report would inflate the combined ROI.
        $reportedFirstRevenue = (float) $rowCollection
            ->filter(fn (array $row): bool => (float) ($row['report_actual_ad_spend'] ?? 0) > 0
                && ! (bool) ($row['roi_timezone_missing'] ?? false))
            ->sum('first_total_revenue');
        $hasMissingTimezone = $rowCollection->contains(fn (array $row): bool => (bool) ($row['roi_timezone_missing'] ?? false));
        $totals['first_roi'] = ! $hasMissingTimezone && $actualAdSpend > 0 ? $reportedFirstRevenue / $actualAdSpend : null;
        $totals['first_roi_revenue'] = $reportedFirstRevenue;
        $totals['first_average_order_value'] = $totals['first_total_orders'] > 0
            ? $totals['first_total_revenue'] / $totals['first_total_orders']
            : null;

        return $totals;
    }

    private function normalizeOperatorName(string $value): string
    {
        return mb_strtolower((string) preg_replace('/[\s　]+/u', '', trim($value)));
    }

    private function emptyMetricRow(string $date, string $operatorName, string $mediaSource = '—', string $shopDomain = '—'): array
    {
        return [
            'date' => $date,
            'operator_name' => $operatorName,
            'shop_domain' => $shopDomain,
            'media_source' => $mediaSource,
            'first_subscription_orders' => 0,
            'first_subscription_revenue' => 0.0,
            'first_normal_orders' => 0,
            'first_normal_revenue' => 0.0,
            'first_total_orders' => 0,
            'first_total_revenue' => 0.0,
            'first_purchase_cost' => 0.0,
            'first_shipping_cost' => 0.0,
            'first_return_fee' => 0.0,
            'renewal_orders' => 0,
            'renewal_revenue' => 0.0,
            'renewal_cost' => 0.0,
            'total_orders' => 0,
            'total_revenue' => 0.0,
        ];
    }

    /** @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private function aggregateRangeRows(array $rows, string $dateFrom, string $dateTo): array
    {
        $sumFields = [
            'first_subscription_orders', 'first_subscription_revenue',
            'first_normal_orders', 'first_normal_revenue',
            'first_total_orders', 'first_total_revenue',
            'first_purchase_cost', 'first_shipping_cost', 'first_return_fee',
            'renewal_orders', 'renewal_revenue', 'renewal_cost',
            'total_orders', 'total_revenue',
        ];

        return collect($rows)->groupBy('operator_user_id')->flatMap(function ($operatorRows) use ($sumFields, $dateFrom, $dateTo) {
            $first = $operatorRows->first();
            $row = collect($sumFields)->mapWithKeys(
                fn (string $field) => [$field => (float) $operatorRows->sum($field)]
            )->all();
            $reportRows = $operatorRows->unique('_report_id');
            $timezoneMissing = $reportRows->contains(fn (array $item): bool => (bool) ($item['roi_timezone_missing'] ?? false));
            $roiTimezones = $reportRows->pluck('roi_timezone')->filter()->unique()->values();
            $roiTimezoneAccounts = $reportRows->pluck('roi_timezone_account')->filter()->unique()->values();
            $hasApprovedReport = $reportRows->contains(
                fn (array $item) => ($item['report_actual_ad_spend'] ?? null) !== null
            );
            $actualAdSpend = (float) $reportRows->sum(fn (array $item) => (float) ($item['report_actual_ad_spend'] ?? 0));
            $firstCost = (float) $row['first_purchase_cost']
                + (float) $row['first_shipping_cost']
                + (float) $row['first_return_fee'];
            $firstProfit = (float) $row['first_total_revenue'] - $actualAdSpend - $firstCost;
            $mediaRows = $operatorRows->groupBy(fn (array $item) => mb_strtolower(trim((string) ($item['media_source'] ?? '其他'))));
            $mediaNames = [];
            $mediaOrderCounts = [];
            $mediaAdSpends = [];
            $mediaRois = [];
            foreach ($mediaRows as $items) {
                $mediaName = trim((string) ($items->first()['media_source'] ?? '')) ?: '其他';
                $mediaOrderCount = (int) $items->sum('first_total_orders');
                if ($mediaName === '—'
                    || (mb_strtolower($mediaName) === mb_strtolower(LogisticsOrder::MEDIA_SOURCE_OTHER)
                        && $mediaOrderCount <= 0)) {
                    continue;
                }
                $mediaRevenue = (float) $items->sum('first_total_revenue');
                $mediaSpend = (float) $items->sum('allocated_actual_ad_spend');
                $mediaNames[] = $mediaName;
                $mediaOrderCounts[] = $mediaOrderCount;
                $mediaAdSpends[] = $mediaSpend;
                $mediaRois[] = ! $timezoneMissing && $mediaSpend > 0 ? $mediaRevenue / $mediaSpend : null;
            }
            $shopDomains = $operatorRows->pluck('shop_domain')
                ->map(fn ($domain) => trim((string) $domain))
                ->filter(fn (string $domain) => $domain !== '' && $domain !== '—')
                ->unique(fn (string $domain) => mb_strtolower($domain))
                ->sort()->values()->all();

            $calculationDays = null;
            if (! empty($first['hired_at'])) {
                $calculationStart = Carbon::parse($first['hired_at'])->startOfDay();
                $calculationEnd = Carbon::parse($dateTo)->startOfDay()->min(today());
                $calculationDays = $calculationStart->lte($calculationEnd)
                    ? $calculationStart->diffInDays($calculationEnd) + 1
                    : 0;
            }

            $shared = [
                '_report_id' => (int) $first['operator_user_id'].'|'.$dateFrom.'|'.$dateTo,
                'operator_user_id' => (int) $first['operator_user_id'],
                'date' => $dateFrom === $dateTo ? $dateFrom : $dateFrom.' 至 '.$dateTo,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'operator_name' => (string) $first['operator_name'],
                'is_resigned' => (bool) ($first['is_resigned'] ?? false),
                'hired_at' => $first['hired_at'] ?? null,
                'calculation_days' => $calculationDays,
                'operation_department_name' => (string) $first['operation_department_name'],
                'operation_department_id' => (int) ($first['operation_department_id'] ?? 0),
                'team_position' => (string) ($first['team_position'] ?? Department::POSITION_MEMBER),
                'shop_domains' => $shopDomains,
                'daily_first_total_orders' => (int) $row['first_total_orders'],
                'daily_first_subscription_orders' => (int) $row['first_subscription_orders'],
                'daily_first_total_revenue' => (float) $row['first_total_revenue'],
                'daily_first_average_order_value' => (int) $row['first_total_orders'] > 0
                    ? (float) $row['first_total_revenue'] / (int) $row['first_total_orders']
                    : null,
                'daily_first_total_cost' => $firstCost,
                'daily_first_loss_rate' => $firstCost > 0 ? $firstProfit / $firstCost : null,
                'daily_media_names' => $mediaNames,
                'daily_media_order_counts' => $mediaOrderCounts,
                'daily_media_ad_spends' => $mediaAdSpends,
                'daily_media_rois' => $mediaRois,
                'daily_first_roi' => ! $timezoneMissing && $actualAdSpend > 0 ? (float) $row['first_total_revenue'] / $actualAdSpend : null,
                'daily_renewal_orders' => (int) $row['renewal_orders'],
                'daily_renewal_revenue' => (float) $row['renewal_revenue'],
                'submission_status' => $hasApprovedReport ? OperationReport::STATUS_APPROVED : null,
                'submission_status_label' => $hasApprovedReport ? '已提报' : '未提报',
                'report_actual_ad_spend' => $actualAdSpend,
                'report_first_roi' => ! $timezoneMissing && $actualAdSpend > 0 ? (float) $row['first_total_revenue'] / $actualAdSpend : null,
                'roi_timezone' => $roiTimezones->count() === 1 ? $roiTimezones->first() : null,
                'roi_timezones' => $roiTimezones->all(),
                'roi_timezone_account' => $roiTimezoneAccounts->count() === 1 ? $roiTimezoneAccounts->first() : null,
                'roi_timezone_missing' => $timezoneMissing,
            ];

            $storeRows = $operatorRows->filter(function (array $item): bool {
                $domain = trim((string) ($item['shop_domain'] ?? ''));

                return $domain !== '' && ! in_array($domain, ['—', '未知店铺'], true);
            });

            // Approved advertising spend is a valid report row even when there
            // are no orders (and therefore no shop domain) in the selected
            // range. Keep one placeholder row so the table agrees with its KPI
            // and totals instead of silently dropping the operator.
            if ($storeRows->isEmpty() && $actualAdSpend > 0) {
                return collect([array_merge($row, $shared, [
                    'shop_domain' => '—',
                    'media_source' => '汇总',
                    'media_roi' => null,
                    'allocated_actual_ad_spend' => $actualAdSpend,
                    'first_total_cost' => $firstCost,
                    'first_profit' => $firstProfit,
                    'first_loss_rate' => $firstCost > 0 ? $firstProfit / $firstCost : null,
                    'store_media_names' => $mediaNames,
                    'store_media_order_counts' => $mediaOrderCounts,
                    'store_media_rois' => $mediaRois,
                    'store_first_roi' => ! $timezoneMissing && $actualAdSpend > 0
                        ? (float) $row['first_total_revenue'] / $actualAdSpend
                        : null,
                ])]);
            }

            return $storeRows
                ->groupBy(fn (array $item) => mb_strtolower(trim((string) ($item['shop_domain'] ?? '—'))))
                ->map(function ($domainRows) use ($sumFields, $shared): array {
                    $domainFirst = $domainRows->first();
                    $domainMetrics = collect($sumFields)->mapWithKeys(
                        fn (string $field) => [$field => (float) $domainRows->sum($field)]
                    )->all();
                    $domainSpend = (float) $domainRows->sum('allocated_actual_ad_spend');
                    $domainCost = (float) $domainMetrics['first_purchase_cost']
                        + (float) $domainMetrics['first_shipping_cost']
                        + (float) $domainMetrics['first_return_fee'];
                    $domainMediaRows = $domainRows->groupBy(
                        fn (array $item) => mb_strtolower(trim((string) ($item['media_source'] ?? '其他')))
                    );
                    $domainMediaNames = [];
                    $domainMediaOrderCounts = [];
                    $domainMediaRois = [];
                    foreach ($domainMediaRows as $mediaItems) {
                        $mediaName = trim((string) ($mediaItems->first()['media_source'] ?? '')) ?: '其他';
                        $mediaOrderCount = (int) $mediaItems->sum('first_total_orders');
                        if ($mediaName === '—'
                            || (mb_strtolower($mediaName) === mb_strtolower(LogisticsOrder::MEDIA_SOURCE_OTHER)
                                && $mediaOrderCount <= 0)) {
                            continue;
                        }
                        $mediaRevenue = (float) $mediaItems->sum('first_total_revenue');
                        $mediaSpend = (float) $mediaItems->sum('allocated_actual_ad_spend');
                        $domainMediaNames[] = $mediaName;
                        $domainMediaOrderCounts[] = $mediaOrderCount;
                        $domainMediaRois[] = ! (bool) ($shared['roi_timezone_missing'] ?? false) && $mediaSpend > 0 ? $mediaRevenue / $mediaSpend : null;
                    }

                    return array_merge($domainMetrics, $shared, [
                        'shop_domain' => trim((string) ($domainFirst['shop_domain'] ?? '')) ?: '—',
                        'media_source' => '汇总',
                        'media_roi' => null,
                        'allocated_actual_ad_spend' => $domainSpend,
                        'first_total_cost' => $domainCost,
                        'first_profit' => null,
                        'first_loss_rate' => null,
                        'store_media_names' => $domainMediaNames,
                        'store_media_order_counts' => $domainMediaOrderCounts,
                        'store_media_rois' => $domainMediaRois,
                        'store_first_roi' => ! (bool) ($shared['roi_timezone_missing'] ?? false) && $domainSpend > 0
                            ? (float) $domainMetrics['first_total_revenue'] / $domainSpend
                            : null,
                    ]);
                })
                ->sortBy('shop_domain', SORT_NATURAL | SORT_FLAG_CASE)
                ->values();
        })->values()->all();
    }

    /**
     * Keep operation-portal report rows separated by calendar date while still
     * consolidating each operator's media/store metrics within that date.
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private function aggregateDailyRows(array $rows): array
    {
        return collect($rows)
            ->groupBy(fn (array $row): string => (string) ($row['date'] ?? ''))
            ->sortKeysDesc()
            ->flatMap(function (Collection $dailyRows, string $date): array {
                return $this->aggregateRangeRows($dailyRows->values()->all(), $date, $date);
            })
            ->values()
            ->all();
    }

    private function roiClass(?float $roi): string
    {
        if ($roi === null) {
            return '';
        }
        if ($roi > 1.6) {
            return 'roi-excellent';
        }
        if ($roi >= 1.3) {
            return 'roi-good';
        }
        if ($roi >= 1.1) {
            return 'roi-warning';
        }

        return 'roi-danger';
    }

    /** @param Collection<int, array<string, mixed>> $days */
    private function hasConsecutiveLosses(Collection $days, int $requiredDays): bool
    {
        $streak = 0;
        foreach ($days as $day) {
            $streak = (float) ($day['profit'] ?? 0) < 0 ? $streak + 1 : 0;
            if ($streak >= $requiredDays) {
                return true;
            }
        }

        return false;
    }

    private function identityRowspans(array $rows): array
    {
        return $this->rowspans($rows, fn (array $row) => implode("\x1F", [$row['_report_id'], $row['shop_domain']]));
    }

    private function reportRowspans(array $rows): array
    {
        return $this->rowspans($rows, fn (array $row) => (string) $row['_report_id']);
    }

    private function reportBands(array $rows, string $displayMode = 'performance'): array
    {
        $bands = [];
        $lastGroup = null;
        $band = 1;
        foreach ($rows as $index => $row) {
            $group = $displayMode === 'team'
                ? 'department:'.((int) ($row['operation_department_id'] ?? 0)).'|'.(string) ($row['operation_department_name'] ?? '')
                : (string) $row['_report_id'];
            if ($group !== $lastGroup) {
                $band = $band === 0 ? 1 : 0;
                $lastGroup = $group;
            }
            $bands[$index] = $band;
        }

        return $bands;
    }

    private function rowspans(array $rows, callable $keyFor): array
    {
        $spans = [];
        for ($index = 0, $count = count($rows); $index < $count; $index++) {
            $key = $keyFor($rows[$index]);
            if ($index > 0 && $key === $keyFor($rows[$index - 1])) {
                $spans[$index] = 0;

                continue;
            }
            $span = 1;
            while ($index + $span < $count && $key === $keyFor($rows[$index + $span])) {
                $span++;
            }
            $spans[$index] = $span;
        }

        return $spans;
    }
}
