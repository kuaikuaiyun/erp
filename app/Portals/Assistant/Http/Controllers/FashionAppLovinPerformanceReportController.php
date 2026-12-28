<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AppLovinAccountStoreBinding;
use App\Models\AppLovinSpendScreenshot;
use App\Models\AssistantDomainStore;
use App\Models\Department;
use App\Models\FashionAdvertisingReport;
use App\Models\FashionLogisticsOrder;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AppLovinHistoricalSpendService;
use App\Portals\Assistant\AppLovinAccountTimezoneService;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\AssistantStoreOwnerAttributionService;
use App\Portals\Assistant\AssistantStoreOwnerService;
use App\Portals\Assistant\OperationDashboardDepartmentScopeService;
use App\Portals\Fashion\OperationProjectCatalog;
use App\Services\DepartmentAuthorizationService;
use App\Support\AppLovinGiftConsumption;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class FashionAppLovinPerformanceReportController extends Controller
{
    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly AssistantPortalAuthorizationService $authorization,
        private readonly AssistantStoreOwnerService $storeOwners,
        private readonly AssistantStoreOwnerAttributionService $ownerAttribution,
        private readonly DepartmentAuthorizationService $departmentAuthorization,
        private readonly OperationDashboardDepartmentScopeService $dashboardScopes,
        private readonly AppLovinHistoricalSpendService $historicalSpend,
        private readonly AppLovinAccountTimezoneService $accountTimezones,
    ) {}

    public function index(Request $request): Response|View
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        $projectCode = (string) ($request->route('operation_project') ?: 'fuzhuang');
        $project = OperationProjectCatalog::get($projectCode);
        $isDashboard = $request->routeIs('operation-dashboard.*applovin-performance-reports.*');
        $isAssistantPortal = $request->routeIs('assistant.*applovin-performance-reports.*');
        $isProjectPortal = ! $isDashboard && ! $isAssistantPortal;
        if ($isDashboard) {
            abort_unless($context['portal']->code === 'yunying-kanban', 404);
        } elseif ($isProjectPortal) {
            abort_unless($context['portal']->code === $projectCode, 404);
        } else {
            $this->authorization->assertAssistantPortal($context['portal']);
            abort_unless($this->authorization->isAssistantDepartmentMember($context['user']), 403);
        }

        $performanceRoute = match (true) {
            $isDashboard && $projectCode === 'danbao-general' => 'operation-dashboard.danbao-general-applovin-performance-reports.index',
            $isDashboard => 'operation-dashboard.fashion-applovin-performance-reports.index',
            $isProjectPortal => OperationProjectCatalog::route($project, 'applovin-performance-reports.index'),
            $projectCode === 'danbao-general' => 'assistant.danbao-general-applovin-performance-reports.index',
            default => 'assistant.fashion-applovin-performance-reports.index',
        };
        $reportProjectName = OperationProjectCatalog::shortName($projectCode);
        $reportTitle = match ($projectCode) {
            'fuzhuang' => '服装 AppLovin 业绩报表',
            'danbao-general' => '百货 AppLovin 业绩报表',
            default => $reportProjectName.' AppLovin 业绩报表',
        };
        $reportDescription = match ($projectCode) {
            'fuzhuang' => '统计单包服装 AppLovin 店铺业绩',
            'danbao-general' => '统计百货 AppLovin 对应的店铺业绩',
            default => '统计'.$reportProjectName.'系统 AppLovin 提报对应的 XShoppy、Shopline 店铺业绩',
        };

        if (! $request->boolean('_report_async')) {
            return view('portals.assistant.fashion-applovin-performance-reports.lazy-loading', [
                'portal' => $context['portal']->loadMissing('menus'),
                'user' => $context['user'],
                'reportTitle' => $reportTitle,
                'reportDescription' => $reportDescription,
                'reportLoadUrl' => route($performanceRoute, array_merge(
                    $request->query->all(),
                    ['_report_async' => 1],
                )),
            ]);
        }

        $request->query->remove('_report_async');

        $canSeeAll = $context['user']->isAdministrator() || strcasecmp((string) $context['user']->username, 'kky_boss') === 0;
        $projectDepartmentIds = OperationProjectCatalog::departmentIds($projectCode)
            ->map(fn ($id) => (int) $id)->values()->all();
        $managedDepartmentIds = $this->departmentAuthorization->managedDepartmentIds($context['user'])
            ->map(fn ($id) => (int) $id)->values()->all();
        $managedProjectDepartmentIds = array_values(array_intersect($managedDepartmentIds, $projectDepartmentIds));
        $operatorOnly = $isProjectPortal && ! $canSeeAll && $managedProjectDepartmentIds === [];
        $visibleDepartmentIds = $isDashboard
            ? $this->dashboardScopes->visibleDepartmentIds($context['user'])
            : ($isProjectPortal
            ? ($canSeeAll ? $projectDepartmentIds : $managedProjectDepartmentIds)
            : $this->visibleDepartmentIds($context['user']));
        if ($visibleDepartmentIds !== null) {
            $visibleDepartmentIds = array_values(array_intersect($visibleDepartmentIds, $projectDepartmentIds));
        }
        $submitterIds = FashionAdvertisingReport::query()->whereHas('adSpendEntries', fn ($query) => $query->whereRaw("LOWER(TRIM(media)) = 'applovin'"))
            ->where('project_code', $projectCode)
            ->where('status', FashionAdvertisingReport::STATUS_APPROVED)
            ->when($operatorOnly, fn ($query) => $query->where('submitter_id', $context['user']->getKey()))
            ->when(! $operatorOnly && $visibleDepartmentIds !== null, fn ($query) => $visibleDepartmentIds === []
                ? $query->whereRaw('1 = 0')
                : $query->whereHas('submitter.departments', fn ($departments) => $departments->whereIn('admin_roles.id', $visibleDepartmentIds)))
            ->pluck('submitter_id')->filter()->unique()->values();
        $departments = Department::business()->whereHas('departmentMembers', fn ($query) => $query->whereIn('admin_users.id', $submitterIds))
            ->whereIn('id', $projectDepartmentIds)
            ->when(! $operatorOnly && $visibleDepartmentIds !== null, fn ($query) => $query->whereIn('id', $visibleDepartmentIds))
            ->orderBy('sort')->orderBy('name')->get(['id', 'parent_id', 'name']);
        $departmentIds = $departments->pluck('id')->map(fn ($id) => (int) $id)->all();
        $timezoneOptions = $this->timezoneOptions();
        $filters = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'date_range' => ['nullable', Rule::in(['custom', 'yesterday', 'last_3', 'last_7', 'last_15', 'last_30', 'last_60', 'last_90', 'last_6_months', 'last_year'])],
            'timezone' => ['nullable', Rule::in(array_keys($timezoneOptions))],
            'department_ids' => ['nullable', 'array'],
            'department_ids.*' => ['integer', 'distinct', Rule::in($departmentIds)],
            'exclude_resigned' => ['nullable', 'boolean'],
            'operator' => ['nullable', 'string', 'max:100'],
            'display_mode' => ['nullable', Rule::in(['performance', 'team', 'account_timezone'])],
            'store_domain' => ['nullable', 'string', 'max:191'],
            'gift_status' => ['nullable', Rule::in(['yes', 'no'])],
            'consumption_range' => ['nullable', Rule::in(['lt_5000', '5000_10000', 'gt_10000', 'custom'])],
            'consumption_custom' => ['nullable', 'numeric', 'min:0', 'required_if:consumption_range,custom'],
            'consumption_custom_max' => ['nullable', 'numeric', 'min:0', 'required_if:consumption_range,custom', 'gte:consumption_custom'],
            'sort_by' => ['nullable', Rule::in([
                'orders', 'revenue', 'ad_spend', 'roi', 'pre_takeover_consumption',
                'global_total_consumption', 'total_consumption', 'deducted_consumption',
                'historical_revenue', 'estimated_total_roi',
            ])],
            'sort_direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', Rule::in([20, 50, 100])],
        ]);
        $timezone = (string) ($filters['timezone'] ?? '-08:00');
        $selectedDataMode = (string) ($filters['display_mode'] ?? 'performance');
        $isAccountTimezoneMode = $selectedDataMode === 'account_timezone';
        $today = now($timezone)->startOfDay();
        $closedPeriodEnd = $today->copy()->subDays(2);
        $dateRange = (string) ($filters['date_range'] ?? ($request->hasAny(['date_from', 'date_to']) ? 'custom' : 'last_7'));
        [$presetFrom, $presetTo] = match ($dateRange) {
            'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
            'last_3' => [$today->copy()->subDays(2), $today->copy()],
            'last_7' => [$closedPeriodEnd->copy()->subDays(6), $closedPeriodEnd->copy()],
            'last_15' => [$today->copy()->subDays(14), $today->copy()],
            'last_30' => [$today->copy()->subDays(29), $today->copy()],
            'last_60' => [$today->copy()->subDays(59), $today->copy()],
            'last_90' => [$today->copy()->subDays(89), $today->copy()],
            'last_6_months' => [$today->copy()->subMonths(6)->addDay(), $today->copy()],
            'last_year' => [$today->copy()->subYear()->addDay(), $today->copy()],
            default => [$today->copy()->subDays(6), $today->copy()],
        };
        $dateFrom = $dateRange === 'custom' ? (string) ($filters['date_from'] ?? $presetFrom->toDateString()) : $presetFrom->toDateString();
        $dateTo = $dateRange === 'custom' ? (string) ($filters['date_to'] ?? $presetTo->toDateString()) : $presetTo->toDateString();
        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $selectedDepartmentIds = collect($filters['department_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values()->all();
        $excludeResigned = $isDashboard && (bool) ($filters['exclude_resigned'] ?? true);
        $reportQuery = FashionAdvertisingReport::query()
            ->when($excludeResigned, fn ($query) => $query->whereDoesntHave('submitter', fn ($user) => $user->where('employment_status', 'resigned')))
            ->where('project_code', $projectCode)
            ->where('status', FashionAdvertisingReport::STATUS_APPROVED)
            ->whereHas('adSpendEntries', fn ($query) => $query->whereRaw("LOWER(TRIM(media)) = 'applovin'"))
            ->with([
                'adSpendEntries' => fn ($query) => $query->whereRaw("LOWER(TRIM(media)) = 'applovin'"),
                'performanceEntries',
                'submitter.departments' => fn ($query) => $query->whereIn('admin_roles.id', $projectDepartmentIds),
            ])
            ->when($operatorOnly, fn ($query) => $query->where('submitter_id', $context['user']->getKey()))
            ->when(! $operatorOnly && $visibleDepartmentIds !== null, fn ($query) => $visibleDepartmentIds === []
                ? $query->whereRaw('1 = 0')
                : $query->whereHas('submitter.departments', fn ($departments) => $departments->whereIn('admin_roles.id', $visibleDepartmentIds)))
            ->when($selectedDepartmentIds !== [], fn ($query) => $query->whereHas('submitter.departments', fn ($department) => $department->whereKey($selectedDepartmentIds)))
            ->when($filters['operator'] ?? null, fn ($query, $name) => $query->where('submitter_name', 'like', '%'.$name.'%'));
        $accountSpendReports = (clone $reportQuery)->orderBy('report_date')->orderBy('id')->get();
        $reports = (clone $reportQuery)->whereBetween('report_date', [$dateFrom, $dateTo])->orderBy('report_date')->get();
        $reportOperatorIds = $reports->pluck('submitter_id')->map(fn ($id): int => (int) $id)->filter()->unique()->values();
        $reportAccountNumbers = $reports->flatMap->adSpendEntries->pluck('account_number');
        $currentAccountTimezones = $this->accountTimezones->currentTimezones($reportOperatorIds, $reportAccountNumbers);
        $validTimezones = array_fill_keys(array_keys($timezoneOptions), true);

        $accountBindings = AppLovinAccountStoreBinding::query()->pluck('assistant_domain_store_id', 'account_key');
        $accountIdentity = static function (int $operatorId, string $agency, string $accountNumber): string {
            $normalizedAgency = mb_strtolower(trim($agency));
            $normalizedNumber = preg_replace('/[\s\p{Cf}]+/u', '', mb_strtolower($accountNumber)) ?? '';

            return implode('|', [$operatorId, $normalizedAgency, $normalizedNumber]);
        };
        $bindingByIdentity = collect();
        $accountSpendReports->each(function (FashionAdvertisingReport $report) use ($accountBindings, $accountIdentity, $bindingByIdentity): void {
            $report->adSpendEntries->each(function ($entry) use ($report, $accountBindings, $accountIdentity, $bindingByIdentity): void {
                $exactKey = AppLovinSpendScreenshot::accountKey((int) $report->submitter_id, (string) $entry->agency, (string) $entry->media, (string) $entry->account_name, (string) $entry->account_number);
                $storeId = (int) ($entry->assistant_domain_store_id ?: ($accountBindings->get($exactKey) ?? 0));
                if ($storeId > 0) {
                    $bindingByIdentity->put($accountIdentity((int) $report->submitter_id, (string) $entry->agency, (string) $entry->account_number), $storeId);
                }
            });
        });
        $storeIds = $reports->flatMap->adSpendEntries->pluck('assistant_domain_store_id')->merge($accountBindings->values())->merge($bindingByIdentity->values())
            ->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $stores = AssistantDomainStore::query()->whereIn('id', $storeIds)->get(['id', 'domain', 'site_builder'])->keyBy('id');
        $ownerTimelines = $this->ownerAttribution->timelines($storeIds);
        $performanceMetricsCache = [];
        $performanceMetrics = function (int $storeId, string $platform, CarbonImmutable $from, CarbonImmutable $to, int $operatorId) use ($ownerTimelines, &$performanceMetricsCache): array {
            $cacheKey = implode('|', [$storeId, $platform, $from->timestamp, $to->timestamp, $operatorId]);
            if (isset($performanceMetricsCache[$cacheKey])) {
                return $performanceMetricsCache[$cacheKey];
            }

            $orders = FashionLogisticsOrder::query()
                ->where('assistant_domain_store_id', $storeId)
                ->where('source_platform', $platform)
                ->whereBetween('order_created_at', [$from, $to])
                ->get(['id', 'order_created_at', 'total_amount']);
            $hasOwnershipHistory = $ownerTimelines->get($storeId, collect())->isNotEmpty();
            if ($hasOwnershipHistory) {
                $orders = $orders->filter(function (FashionLogisticsOrder $order) use ($ownerTimelines, $storeId, $operatorId): bool {
                    $orderedAt = $order->getRawOriginal('order_created_at') ?: $order->order_created_at;
                    $assignment = $this->ownerAttribution->resolve($ownerTimelines, $storeId, $orderedAt);

                    return $assignment['owner_user_id'] === $operatorId;
                })->values();
            }

            return $performanceMetricsCache[$cacheKey] = [
                'order_count' => $orders->count(),
                'revenue' => (float) $orders->sum('total_amount'),
            ];
        };
        $accountSpendRecords = $accountSpendReports->flatMap(fn (FashionAdvertisingReport $report) => $report->adSpendEntries->map(function ($entry) use ($report): array {
            $accountKey = AppLovinSpendScreenshot::accountKey(
                (int) $report->submitter_id,
                (string) $entry->agency,
                (string) $entry->media,
                (string) $entry->account_name,
                (string) $entry->account_number,
            );

            return [
                'account_identity' => AppLovinGiftConsumption::accountIdentity(
                    (int) $report->submitter_id,
                    (string) $entry->account_number,
                    $accountKey,
                ),
                'spend' => (float) $entry->actual_spend_usd,
            ];
        }));
        $accountSpendTotals = $accountSpendRecords->groupBy('account_identity')->map(fn ($items) => (float) $items->sum('spend'));
        $globalSpendTotals = $this->historicalSpend->totalsByAccountNumber();
        $globalSpendLedger = $this->historicalSpend->ledgerByAccountNumber();
        $giftAccountNumbers = AppLovinSpendScreenshot::query()->whereNotNull('account_number')->pluck('account_number')
            ->map(fn ($number): string => AppLovinHistoricalSpendService::normalizeAccountNumber((string) $number))
            ->filter()->unique()->values();
        $historicalRevenueByAccount = $accountSpendReports->reduce(function (array $totals, FashionAdvertisingReport $report) use ($stores, $accountBindings, $accountIdentity, $bindingByIdentity, $timezone, $performanceMetrics, $currentAccountTimezones, $validTimezones, $isAccountTimezoneMode): array {
            $groups = $report->adSpendEntries->map(function ($entry) use ($report, $stores, $accountBindings, $accountIdentity, $bindingByIdentity): array {
                $accountKey = AppLovinSpendScreenshot::accountKey((int) $report->submitter_id, (string) $entry->agency, (string) $entry->media, (string) $entry->account_name, (string) $entry->account_number);
                $identity = $accountIdentity((int) $report->submitter_id, (string) $entry->agency, (string) $entry->account_number);
                // The same AppLovin account is occasionally entered with different agency casing
                // or an older store binding. Use the latest normalized identity binding first so
                // historical rows stay together instead of being split into duplicate report rows.
                $storeId = (int) ($bindingByIdentity->get($identity, 0) ?: $entry->assistant_domain_store_id ?: ($accountBindings->get($accountKey) ?? 0));

                return [
                    'store_id' => $storeId,
                    'domain' => trim((string) ($stores->get($storeId)?->domain ?: $entry->store_domain ?: '')),
                    'account_identity' => AppLovinGiftConsumption::accountIdentity(
                        (int) $report->submitter_id,
                        (string) $entry->account_number,
                        $accountKey,
                    ),
                    'account_number' => (string) $entry->account_number,
                    'timezone' => (string) $entry->timezone,
                    'spend' => (float) $entry->actual_spend_usd,
                ];
            })->filter(fn (array $entry): bool => $entry['store_id'] > 0)->groupBy('store_id');

            foreach ($groups as $entriesForStore) {
                $storeId = (int) $entriesForStore->first()['store_id'];
                $store = $stores->get($storeId);
                $decision = $isAccountTimezoneMode
                    ? $this->accountTimezones->resolve((int) $report->submitter_id, $entriesForStore, $currentAccountTimezones, $validTimezones, 'spend')
                    : ['timezone' => $timezone];
                $metricTimezone = $decision['timezone'] ?: $timezone;
                $from = CarbonImmutable::parse($report->report_date->format('Y-m-d').' 00:00:00', $metricTimezone)->utc();
                $to = CarbonImmutable::parse($report->report_date->format('Y-m-d').' 23:59:59', $metricTimezone)->utc();
                $platform = $store && mb_strtolower(trim((string) $store->site_builder)) === 'shopline' ? 'shopline' : 'xshoppy';
                $revenue = (float) $performanceMetrics($storeId, $platform, $from, $to, (int) $report->submitter_id)['revenue'];
                $accounts = $entriesForStore->groupBy('account_identity')->map(fn ($rows): float => (float) $rows->sum('spend'));
                $totalSpend = (float) $accounts->sum();
                foreach ($accounts as $accountIdentityKey => $spend) {
                    $share = $totalSpend > 0
                        ? (float) $spend / $totalSpend
                        : 1 / max(1, $accounts->count());
                    $totals[$accountIdentityKey] = ($totals[$accountIdentityKey] ?? 0.0) + ($revenue * $share);
                }
            }

            return $totals;
        }, []);
        $dailyRows = $reports->flatMap(function (FashionAdvertisingReport $report) use ($stores, $accountBindings, $accountSpendTotals, $accountIdentity, $bindingByIdentity, $timezone, $departments, $performanceMetrics, $currentAccountTimezones, $validTimezones, $isAccountTimezoneMode): array {
            $reportDepartment = $report->submitter?->departments?->first(fn ($department) => $departments->contains('id', $department->id));

            return $report->adSpendEntries->map(function ($entry) use ($report, $accountBindings, $accountIdentity, $bindingByIdentity) {
                $accountKey = AppLovinSpendScreenshot::accountKey((int) $report->submitter_id, (string) $entry->agency, (string) $entry->media, (string) $entry->account_name, (string) $entry->account_number);
                $identity = $accountIdentity((int) $report->submitter_id, (string) $entry->agency, (string) $entry->account_number);
                $storeId = (int) ($bindingByIdentity->get($identity, 0) ?: $entry->assistant_domain_store_id ?: ($accountBindings->get($accountKey) ?? 0));
                $entry->setAttribute('resolved_account_key', $accountKey);
                $entry->setAttribute('resolved_account_identity', AppLovinGiftConsumption::accountIdentity(
                    (int) $report->submitter_id,
                    (string) $entry->account_number,
                    $accountKey,
                ));
                $entry->setAttribute('resolved_store_id', $storeId);
                $entry->setAttribute('resolved_group_key', $storeId > 0 ? 'store:'.$storeId : 'identity:'.$identity);

                return $entry;
            })->groupBy('resolved_group_key')->map(function ($entries) use ($report, $stores, $accountSpendTotals, $timezone, $reportDepartment, $performanceMetrics, $currentAccountTimezones, $validTimezones, $isAccountTimezoneMode): array {
                $storeId = (int) $entries->first()->resolved_store_id;
                $store = $stores->get((int) $storeId);
                $decision = $isAccountTimezoneMode
                    ? $this->accountTimezones->resolve((int) $report->submitter_id, $entries, $currentAccountTimezones, $validTimezones, 'actual_spend_usd')
                    : ['timezone' => $timezone, 'account_number' => null, 'missing' => false];
                $metricTimezone = $decision['timezone'] ?: $timezone;
                $from = CarbonImmutable::parse($report->report_date->format('Y-m-d').' 00:00:00', $metricTimezone)->utc();
                $to = CarbonImmutable::parse($report->report_date->format('Y-m-d').' 23:59:59', $metricTimezone)->utc();
                $platform = $store && mb_strtolower(trim((string) $store->site_builder)) === 'shopline' ? 'shopline' : 'xshoppy';
                $metrics = $storeId > 0
                    ? $performanceMetrics($storeId, $platform, $from, $to, (int) $report->submitter_id)
                    : ['order_count' => 0, 'revenue' => 0.0];
                $orders = (int) $metrics['order_count'];
                $revenue = round((float) $metrics['revenue'], 2);
                $spend = round((float) $entries->sum('actual_spend_usd'), 2);

                return [
                    'date' => $report->report_date->format('Y-m-d'),
                    'department_id' => (int) ($reportDepartment?->id ?? 0),
                    'department' => (string) ($reportDepartment?->name ?: '—'),
                    'team_position' => (string) ($reportDepartment?->pivot?->position ?: Department::POSITION_MEMBER),
                    'operator_id' => (int) $report->submitter_id,
                    'operator' => (string) $report->submitter_name,
                    'store_id' => (int) $storeId,
                    'store_domain' => (string) ($store?->domain ?: $entries->pluck('store_domain')->filter()->first() ?: '未绑定店铺'),
                    'site_builder' => $storeId > 0 ? ($platform === 'shopline' ? 'Shopline' : 'XShoppy') : '未绑定',
                    'account_numbers' => $entries->pluck('account_number')->map(fn ($number) => trim((string) $number))->filter()->unique()->values()->all(),
                    'account_keys' => $entries->pluck('resolved_account_identity')->filter()->unique()->values()->all(),
                    'orders' => $orders,
                    'revenue' => $revenue,
                    'ad_spend' => $spend,
                    'roi' => ! $decision['missing'] && $spend > 0 ? $revenue / $spend : null,
                    'account_timezone' => $decision['timezone'],
                    'account_timezone_number' => $decision['account_number'],
                    'account_timezone_missing' => (bool) $decision['missing'],
                    'total_consumption' => round((float) $entries->pluck('resolved_account_identity')->filter()->unique()->sum(fn ($key) => (float) ($accountSpendTotals->get($key) ?? 0)), 2),
                ];
            })->filter()->values()->all();
        })->values();

        $rows = $dailyRows->groupBy(fn (array $row) => $row['operator_id'].'|'.$row['store_id'])
            ->map(function ($group) use ($globalSpendTotals, $globalSpendLedger, $giftAccountNumbers, $historicalRevenueByAccount, $projectCode): array {
                $first = $group->first();
                $orders = (int) $group->sum('orders');
                $revenue = round((float) $group->sum('revenue'), 2);
                $spend = round((float) $group->sum('ad_spend'), 2);
                $accountKeys = $group->pluck('account_keys')->flatten()->filter()->unique()->values();
                $accountNumberValues = $group->pluck('account_numbers')->flatten()->filter()->unique()->values();
                $giftEligibleNumbers = $accountNumberValues->filter(fn ($number): bool => (float) $globalSpendTotals->get(AppLovinHistoricalSpendService::normalizeAccountNumber((string) $number), 0) >= 5000
                );
                $giftStatus = $giftEligibleNumbers->isEmpty()
                    ? 'not_eligible'
                    : ($giftEligibleNumbers->contains(fn ($number): bool => $giftAccountNumbers->contains(AppLovinHistoricalSpendService::normalizeAccountNumber((string) $number)))
                        ? 'available' : 'pending_upload');
                $segmentMetrics = $this->historicalSpend->segmentMetricsForAccounts(
                    $globalSpendLedger,
                    $accountNumberValues,
                    (int) $first['operator_id'],
                    $projectCode,
                    (string) $group->max('date'),
                    $giftAccountNumbers,
                );
                $deductedConsumption = (float) $segmentMetrics['deducted_consumption'];
                $historicalRevenue = round(max(
                    (float) $accountKeys->sum(fn ($key) => (float) ($historicalRevenueByAccount[$key] ?? 0)),
                    $revenue,
                ), 2);
                $timezoneMissing = $group->contains('account_timezone_missing', true);

                return [...$first, 'date_label' => $group->min('date') === $group->max('date') ? $group->min('date') : $group->min('date').' 至 '.$group->max('date'),
                    'orders' => $orders, 'revenue' => $revenue, 'ad_spend' => $spend, 'roi' => ! $timezoneMissing && $spend > 0 ? $revenue / $spend : null,
                    'account_timezone_missing' => $timezoneMissing,
                    'account_timezones' => $group->pluck('account_timezone')->filter()->unique()->values()->all(),
                    'account_timezone_numbers' => $group->pluck('account_timezone_number')->filter()->unique()->values()->all(),
                    'account_numbers' => $group->pluck('account_numbers')->flatten()->filter()->unique()->implode('、'),
                    'account_number_values' => $accountNumberValues->all(),
                    'account_keys' => $accountKeys->all(),
                    'total_consumption' => (float) $segmentMetrics['segment_consumption'],
                    'pre_takeover_consumption' => (float) $segmentMetrics['before_consumption'],
                    'global_total_consumption' => $this->historicalSpend->sumForAccountNumbers($globalSpendTotals, $accountNumberValues),
                    'allocated_gift' => (float) $segmentMetrics['allocated_gift'],
                    'deducted_consumption' => $deductedConsumption,
                    'all_gift_deducted' => (bool) $segmentMetrics['all_gift_deducted'],
                    'gift_calculations' => $segmentMetrics['calculations'],
                    'segment_keys' => $segmentMetrics['segment_keys'],
                    'historical_revenue' => $historicalRevenue,
                    'estimated_total_roi' => ! $timezoneMissing && $deductedConsumption > 0 ? $historicalRevenue / $deductedConsumption : null,
                    'gift_status' => $giftStatus,
                    'details' => $group->sortByDesc('date')->map(function (array $detail): array {
                        $detail['account_numbers'] = implode('、', $detail['account_numbers']);

                        return $detail;
                    })->values()->all()];
            })->values();
        if (($filters['gift_status'] ?? '') === 'yes') {
            $rows = $rows->where('gift_status', 'available')->values();
        } elseif (($filters['gift_status'] ?? '') === 'no') {
            $rows = $rows->where('gift_status', '!=', 'available')->values();
        }
        $domainOptions = $rows->pluck('store_domain')->filter()->unique(fn ($domain) => mb_strtolower((string) $domain))->sort()->values();
        if (($filters['store_domain'] ?? '') !== '') {
            $selectedDomain = mb_strtolower(trim((string) $filters['store_domain']));
            $rows = $rows->filter(fn (array $row): bool => mb_strtolower(trim((string) $row['store_domain'])) === $selectedDomain)->values();
        }
        if (($filters['consumption_range'] ?? '') === 'lt_5000') {
            $rows = $rows->filter(fn (array $row): bool => (float) $row['total_consumption'] < 5000)->values();
        } elseif (($filters['consumption_range'] ?? '') === '5000_10000') {
            $rows = $rows->filter(fn (array $row): bool => (float) $row['total_consumption'] >= 5000 && (float) $row['total_consumption'] <= 10000)->values();
        } elseif (($filters['consumption_range'] ?? '') === 'gt_10000') {
            $rows = $rows->filter(fn (array $row): bool => (float) $row['total_consumption'] > 10000)->values();
        } elseif (($filters['consumption_range'] ?? '') === 'custom') {
            $minimumConsumption = (float) ($filters['consumption_custom'] ?? 0);
            $maximumConsumption = (float) ($filters['consumption_custom_max'] ?? 0);
            $rows = $rows->filter(fn (array $row): bool => (float) $row['total_consumption'] >= $minimumConsumption
                && (float) $row['total_consumption'] <= $maximumConsumption)->values();
        }
        // 账号时区模式统一按团队顺序展示，账号时区计算仍按每日最高实际花费账号处理。
        $displayMode = $selectedDataMode === 'account_timezone' ? 'team' : $selectedDataMode;
        $sortBy = (string) ($filters['sort_by'] ?? 'ad_spend');
        $sortDirection = (string) ($filters['sort_direction'] ?? 'desc');
        $rows = $rows->sort(function (array $left, array $right) use ($sortBy, $sortDirection): int {
            $leftValue = $left[$sortBy] ?? null;
            $rightValue = $right[$sortBy] ?? null;
            if ($leftValue === null || $rightValue === null) {
                $comparison = $leftValue === $rightValue ? 0 : ($leftValue === null ? 1 : -1);
            } else {
                $comparison = (float) $leftValue <=> (float) $rightValue;
            }
            if ($sortDirection === 'desc' && $leftValue !== null && $rightValue !== null) {
                $comparison *= -1;
            }

            return $comparison !== 0
                ? $comparison
                : [$left['department'], $left['operator'], $left['store_domain']]
                    <=> [$right['department'], $right['operator'], $right['store_domain']];
        })->values();
        $totalAccountKeys = $rows->pluck('account_keys')->flatten()->filter()->unique()->values();
        $totals = ['stores' => $rows->pluck('store_id')->filter(fn ($id) => (int) $id > 0)->unique()->count(), 'orders' => (int) $rows->sum('orders'),
            'revenue' => round((float) $rows->sum('revenue'), 2), 'ad_spend' => round((float) $rows->sum('ad_spend'), 2),
            'total_consumption' => round((float) $rows->sum('total_consumption'), 2)];
        $totals['global_total_consumption'] = $this->historicalSpend->sumForAccountNumbers(
            $globalSpendTotals,
            $rows->pluck('account_number_values')->flatten()->filter()->unique(),
        );
        $totals['account_timezone_missing'] = $isAccountTimezoneMode && $rows->contains('account_timezone_missing', true);
        $totals['roi'] = ! $totals['account_timezone_missing'] && $totals['ad_spend'] > 0 ? $totals['revenue'] / $totals['ad_spend'] : null;
        $totals['pre_takeover_consumption'] = round((float) $rows->sum('pre_takeover_consumption'), 2);
        $totals['deducted_consumption'] = round((float) $rows->sum('deducted_consumption'), 2);
        $totals['historical_revenue'] = round(max(
            (float) $totalAccountKeys->sum(fn ($key) => (float) ($historicalRevenueByAccount[$key] ?? 0)),
            (float) $totals['revenue'],
        ), 2);
        $totals['estimated_total_roi'] = ! $totals['account_timezone_missing'] && $totals['deducted_consumption'] > 0
            ? $totals['historical_revenue'] / $totals['deducted_consumption']
            : null;
        $exportRows = $rows->map(fn (array $row): array => [
            'date_label' => $row['date_label'],
            'department' => $row['department'],
            'operator' => $row['operator'],
            'store_domain' => $row['store_domain'],
            'orders' => $row['orders'],
            'revenue' => $row['revenue'],
            'ad_spend' => $row['ad_spend'],
            'roi' => $row['roi'],
            'gift_status' => $row['gift_status'],
            'account_numbers' => $row['account_numbers'],
            'pre_takeover_consumption' => $row['pre_takeover_consumption'],
            'total_consumption' => $row['total_consumption'],
            'global_total_consumption' => $row['global_total_consumption'],
            'deducted_consumption' => $row['deducted_consumption'],
            'all_gift_deducted' => $row['all_gift_deducted'],
            'historical_revenue' => $row['historical_revenue'],
            'estimated_total_roi' => $row['estimated_total_roi'],
        ])->values();
        $page = max(1, (int) $request->query('page', 1));
        $perPage = (int) ($filters['per_page'] ?? 20);
        $rows = new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return view('portals.assistant.fashion-applovin-performance-reports.index', [
            'isDashboard' => $isDashboard, 'excludeResigned' => $excludeResigned,
            'portal' => $context['portal']->loadMissing('menus'), 'user' => $context['user'], 'rows' => $rows, 'exportRows' => $exportRows, 'totals' => $totals,
            'dateFrom' => $dateFrom, 'dateTo' => $dateTo, 'operator' => $filters['operator'] ?? '',
            'displayMode' => $displayMode,
            'selectedDataMode' => $selectedDataMode,
            'isAccountTimezoneMode' => $isAccountTimezoneMode,
            'sortBy' => $sortBy,
            'sortDirection' => $sortDirection,
            'timezone' => $timezone, 'timezoneOptions' => $timezoneOptions,
            'dateRange' => $dateRange, 'selectedStoreDomain' => $filters['store_domain'] ?? '', 'domainOptions' => $domainOptions,
            'selectedGiftStatus' => $filters['gift_status'] ?? '', 'selectedConsumptionRange' => $filters['consumption_range'] ?? '',
            'consumptionCustom' => $filters['consumption_custom'] ?? '', 'consumptionCustomMax' => $filters['consumption_custom_max'] ?? '',
            'selectedDepartmentIds' => $selectedDepartmentIds, 'departmentOptions' => $departments,
            'performanceResetRoute' => $performanceRoute,
            'reportTitle' => $reportTitle,
            'reportProjectName' => $reportProjectName,
            'reportDescription' => $reportDescription,
        ]);
    }

    /** @return list<int>|null null means unrestricted administrator or BOSS access. */
    private function visibleDepartmentIds(AdminUser $user): ?array
    {
        if ($user->isAdministrator() || strcasecmp((string) $user->username, 'kky_boss') === 0) {
            return null;
        }

        return $this->storeOwners->visibleOperationDepartmentIds($user);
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
            if ($value === '-08:00') {
                $label .= '（默认）';
            }
            $options[$value] = $label;
        }

        return $options;
    }
}
