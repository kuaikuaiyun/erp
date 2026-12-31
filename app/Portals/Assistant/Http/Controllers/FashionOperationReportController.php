<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AssistantOperationMiscFee;
use App\Models\AssistantDomainStore;
use App\Models\Department;
use App\Models\FashionAdvertisingReport;
use App\Models\FashionLogisticsOrder;
use App\Models\LegacyOperationPerformance;
use App\Models\OperationReport;
use App\Models\Portal;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portal\Services\PortalMenuAuthorizationService;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\AssistantStoreOwnerAttributionService;
use App\Portals\Assistant\AssistantStoreOwnerService;
use App\Portals\Assistant\DepartmentPerformanceSummary;
use App\Portals\Assistant\OperationDashboardDepartmentScopeService;
use App\Portals\Fashion\OperationProjectCatalog;
use App\Portals\Fashion\ReportRevenueRates;
use App\Portals\Fashion\ReportStoreProjects;
use App\Portals\Operation\OperationReportMetricsService;
use App\Services\SystemSettingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class FashionOperationReportController extends Controller
{
    private const FASHION_ROOT_DEPARTMENT_SLUG = 'dept-000037';

    private const FASHION_ROOT_DEPARTMENT_NAMES = [
        '服装运营部门',
        '单包服装运营部门',
        '单包服装运营系统',
    ];

    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly AssistantPortalAuthorizationService $authorization,
        private readonly AssistantStoreOwnerAttributionService $ownerAttribution,
        private readonly AssistantStoreOwnerService $storeOwners,
        private readonly ReportStoreProjects $storeProjects,
        private readonly OperationDashboardDepartmentScopeService $dashboardScopes,
        private readonly PortalMenuAuthorizationService $portalMenus,
        private readonly \App\Portals\Assistant\LegacyPerformanceExcelImporter $legacyImporter,
        private readonly \App\Portals\Assistant\LegacyPerformanceExcelTemplate $legacyTemplate,
        private readonly OperationReportMetricsService $operationReportMetrics,
    ) {}

    public function importLegacyPerformance(Request $request): RedirectResponse
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            abort(403);
        }
        $this->authorization->assertAssistantPortal($context['portal']);
        abort_unless($context['user']->isAdministrator(), 403, '只有管理员可以导入历史业绩。');
        $validated = $request->validate([
            'project_code' => ['required', Rule::in(['danbao-general'])],
            'performance_excel' => ['required', 'file', 'mimes:xlsx,xls', 'max:51200'],
        ]);

        try {
            $result = $this->legacyImporter->import($validated['performance_excel'], (int) $context['user']->getKey());
        } catch (\RuntimeException $exception) {
            return back()->withErrors(['performance_excel' => $exception->getMessage()]);
        }

        return redirect()->route('assistant.fashion-operation-reports.index', ['project_code' => 'danbao-general'])
            ->with('success', __('assistant.fashion_operation_report.legacy_import.completed', $result));
    }

    public function legacyPerformanceTemplate(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) abort(403);
        $this->authorization->assertAssistantPortal($context['portal']);
        abort_unless($context['user']->isAdministrator(), 403);
        return $this->legacyTemplate->download();
    }

    public function storeMiscFee(Request $request): RedirectResponse
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) abort(403);
        $this->authorization->assertAssistantPortal($context['portal']);

        $data = $request->validate([
            'project_code' => ['required', Rule::in(array_keys(OperationProjectCatalog::all()))],
            'operator_user_id' => ['required', 'integer'],
            'fee_date' => ['required', 'date_format:Y-m-d'],
            'amount_rmb' => ['required', 'numeric', 'gt:0', 'max:999999999999.99'],
            'remark' => ['nullable', 'string', 'max:1000'],
        ]);
        $projectCode = (string) $data['project_code'];
        abort_unless(OperationProjectCatalog::supportsMiscFeeRmb($projectCode), 422, '该项目不需要填写杂费。');
        $operator = $this->miscFeeOperator($context['user'], $projectCode, (int) $data['operator_user_id']);
        $rate = (float) (OperationProjectCatalog::usdToRmbRate($projectCode) ?? 0);
        abort_unless($rate > 0, 422, '该项目尚未配置人民币兑美元汇率。');
        $amountRmb = round((float) $data['amount_rmb'], 2);

        $fee = AssistantOperationMiscFee::query()->firstOrNew([
            'project_code' => $projectCode,
            'operator_user_id' => $operator->getKey(),
            'fee_date' => $data['fee_date'],
        ]);
        if (! $fee->exists) $fee->created_by = $context['user']->getKey();
        $fee->fill(['amount_rmb' => $amountRmb, 'exchange_rate' => $rate, 'amount_usd' => round($amountRmb / $rate, 2),
            'remark' => trim((string) ($data['remark'] ?? '')) ?: null, 'updated_by' => $context['user']->getKey()])->save();

        return back()->with('success', '杂费已保存，并按汇率 '.number_format($rate, 4).' 折算为美元。');
    }

    public function destroyMiscFee(Request $request, AssistantOperationMiscFee $miscFee): RedirectResponse
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) abort(403);
        $this->authorization->assertAssistantPortal($context['portal']);
        $this->miscFeeOperator($context['user'], (string) $miscFee->project_code, (int) $miscFee->operator_user_id);
        $miscFee->delete();

        return back()->with('success', '杂费记录已删除，报表毛利已重新计算。');
    }

    public function updateSummaryExchangeRate(Request $request, SystemSettingService $settings): Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        $this->authorization->assertAssistantPortal($context['portal']);
        $codes = DepartmentPerformanceSummary::projects($context['portal']->code, $context['portal']->menus, $context['user']->isAdministrator());
        abort_if($codes === [], 403);
        $validated = $request->validate([
            'summary_exchange_rate' => ['required', 'numeric', 'decimal:0,4', 'min:0.0001', 'max:9999.9999'],
        ], ['summary_exchange_rate.*' => '请输入 0.0001 至 9999.9999 的汇率，最多保留四位小数。']);
        $settings->saveSummaryExchangeRate((string) $validated['summary_exchange_rate'], $context['user'], $request->ip(), $request->userAgent());

        return back()->with('summary_rate_saved', '汇率已保存，助理系统和业绩看板的全项目汇总已共用新汇率。');
    }

    public function index(Request $request): Response|View
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        $departmentMode = $request->routeIs('*.department-summary');
        $isDashboard = $request->routeIs('operation-dashboard.*');
        if ($isDashboard) {
            abort_unless($context['portal']->code === 'yunying-kanban', 404);
        } else {
            $this->authorization->assertAssistantPortal($context['portal']);
        }
        $requestedProjectCode = $request->query('project_code');
        $projectCode = is_string($requestedProjectCode) ? $requestedProjectCode : ($departmentMode ? '' : 'fuzhuang');
        abort_unless(is_string($projectCode) && (($departmentMode && $projectCode === '') || array_key_exists($projectCode, OperationProjectCatalog::all())), 404);
        $visibleDepartmentIds = $isDashboard
            ? $this->dashboardScopes->visibleDepartmentIds($context['user'])
            : ($context['user']->isAdministrator() ? null : $this->storeOwners->visibleOperationDepartmentIds($context['user']));

        $timezones = $this->timezoneOptions();
        $validated = $request->validate([
            'date_range' => ['nullable', Rule::in(['today', 'yesterday', 'last_7_days', 'last_15_days', 'last_30_days', 'this_month', 'last_month', 'custom'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'timezone' => ['nullable', Rule::in(array_keys($timezones))],
            'currency' => ['nullable', Rule::in(['usd', 'rmb'])],
            'department_ids' => ['nullable', 'array'],
            'department_ids.*' => ['integer', 'distinct'],
            'project_codes' => ['nullable', 'array'],
            'project_codes.*' => ['string', 'distinct'],
            'operator' => ['nullable', 'string', 'max:100'],
            'operator_names' => ['nullable', 'array'],
            'operator_names.*' => ['string', 'max:100'],
            'exclude_resigned' => ['nullable', 'boolean'],
            'sort_by' => ['nullable', Rule::in(['order_count', 'revenue'])],
            'sort_order' => ['nullable', Rule::in(['asc', 'desc'])],
            'display_mode' => ['nullable', Rule::in(['personal', 'performance', 'team', 'department', 'timezone_roi'])],
            'personal_range' => ['nullable', Rule::in(['7', '14', 'custom'])],
            'profit_coefficient' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
        ]);
        if ($departmentMode) {
            $codes = DepartmentPerformanceSummary::projects($context['portal']->code, $context['portal']->menus, $context['user']->isAdministrator());
            abort_if(!$codes, 403);
            $projectOptions = collect($codes)->mapWithKeys(fn ($code) => [$code => OperationProjectCatalog::shortName($code)])
                ->put('shopify', 'Shopify订阅项目');
            $selectedProjectCodes = collect($validated['project_codes'] ?? [])->filter()->values();
            if ($selectedProjectCodes->isEmpty() && $projectCode !== '') $selectedProjectCodes = collect([$projectCode]);
            if ($selectedProjectCodes->isNotEmpty()) {
                $selectedProjectCodes->each(fn ($code) => abort_unless($projectOptions->has($code), 403));
                $codes = $selectedProjectCodes->reject(fn ($code): bool => $code === 'shopify')->values()->all();
                $projectCode = $selectedProjectCodes->count() === 1 ? (string) $selectedProjectCodes->first() : '';
            }
            // Preserve links created before the summary supported multiple departments.
            if (!isset($validated['department_ids']) && $request->filled('department_id')) {
                $scope = $request->validate(['department_id' => ['integer', 'min:1']]);
                $validated['department_ids'] = [(int) $scope['department_id']];
            }
            // The full-project summary defaults to department grouping while
            // retaining account-timezone ROI mode as an explicit option.
            $validated['display_mode'] = (string) ($validated['display_mode'] ?? 'department');
            $validated['date_range'] = $request->filled('date_from') || $request->filled('date_to') ? 'custom' : 'yesterday';
        }
        if (! $request->boolean('_report_async')) {
            if ($departmentMode && ! $isDashboard) {
                $request->session()->keep(['summary_rate_saved', 'errors', '_old_input']);
            }
            if (! $departmentMode && ! $isDashboard && $projectCode === 'danbao-general' && $context['user']->isAdministrator()) {
                // The loading page and the report are rendered by separate requests.
                $request->session()->keep(['success', 'errors']);
            }

            $reportRoute = $isDashboard
                ? 'operation-dashboard.fashion-operation-reports.index'
                : 'assistant.fashion-operation-reports.index';

            return view('portals.assistant.fashion-operation-reports.lazy-loading', [
                'portal' => $context['portal']->loadMissing('menus'),
                'user' => $context['user'],
                'reportLoadUrl' => route($departmentMode ? $request->route()->getName() : $reportRoute, array_merge($request->query(), ['_report_async' => 1])),
                'reportProjectLabel' => $departmentMode ? '全项目汇总' : OperationProjectCatalog::shortName($projectCode),
            ]);
        }
        $request->query->remove('_report_async');
        if (!$departmentMode) {
            return view('portals.assistant.fashion-operation-reports.index', [
                ...$context, ...$this->projectData($request, $validated, $projectCode, $visibleDepartmentIds, $isDashboard),
            ]);
        }

        $projects = collect();
        $operatorFilterOptions = collect();
        $data = null;
        $departmentRows = Department::business()->get(['id', 'name', 'slug', 'parent_id', 'sort']);
        $departmentsByProject = $projectOptions->except('shopify')->keys()->mapWithKeys(function ($code) use ($departmentRows, $visibleDepartmentIds) {
            $ids = OperationProjectCatalog::departmentIds($code, $departmentRows);
            return [$code => $this->departmentOptions($departmentRows, $ids, $visibleDepartmentIds)
                ->map(fn ($dept) => ['id' => (int) $dept->id, 'name' => $dept->name])];
        });
        $departments = $departmentsByProject->flatten(1)->unique('id')->values();
        $departmentsByProject->put('shopify', $departments->map(fn ($dept): array => [
            'id' => (int) $dept['id'], 'name' => (string) $dept['name'],
        ])->values());
        $departmentTable = config('admin.database.roles_table');
        $operatorFilterOptions = AdminUser::query()
            ->with(['departments' => fn ($query) => $query->select(["{$departmentTable}.id", "{$departmentTable}.name"])])
            ->whereHas('departments', fn ($query) => $query->whereIn("{$departmentTable}.id", $departments->pluck('id')->all()))
            ->get(['id', 'name', 'username'])
            ->flatMap(function (AdminUser $operator) use ($departments): Collection {
                return $operator->departments
                    ->whereIn('id', $departments->pluck('id')->all())
                    ->map(fn ($department): array => [
                        'id' => (int) $operator->getKey(),
                        'name' => (string) ($operator->name ?: $operator->username),
                        'department_id' => (int) $department->getKey(),
                    ]);
            })
            ->filter(fn (array $item): bool => $item['name'] !== '')
            ->unique(fn (array $item): string => $item['id'].'|'.$item['department_id'])
            ->sortBy('name')->values();
        foreach ($codes as $code) {
            $cacheKey = 'assistant:full-summary:'.sha1(json_encode([
                'portal' => $context['portal']->code, 'user' => $context['user']->getKey(), 'project' => $code,
                'filters' => $validated, 'visible_departments' => $visibleDepartmentIds,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $data = Cache::remember($cacheKey, now()->addSeconds(45), fn () =>
                $this->projectData($request, $validated, $code, $visibleDepartmentIds, $isDashboard, $departmentRows)
            );
            if ($data['rows']->isNotEmpty()) {
                $projects->put($code, $data['rows']);
            }
            $operatorFilterOptions = $operatorFilterOptions->merge($data['operatorOptionsDetailed'] ?? [])->unique(fn ($item) => (string) ($item['id'] ?? '').'|'.($item['department_id'] ?? '').'|'.($item['name'] ?? ''))->sortBy('name')->values();
        }
        $operatorFilterOptions = $operatorFilterOptions->groupBy('name')->map(function (Collection $items): array {
            $first = $items->first();
            $first['department_ids'] = $items->pluck('department_id')->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all();
            return $first;
        })->sortBy('name')->values();
        // Shopify subscription reports use OperationReport snapshots instead
        // of the store-order tables used by the other projects. Convert the
        // selected daily snapshots into the same summary row shape so they can
        // be displayed in the shared full-project summary.
        $includeShopify = $selectedProjectCodes->isEmpty() || $selectedProjectCodes->contains('shopify');
        $referenceFilters = $data['filters'] ?? $this->projectData($request, $validated, (string) ($codes[0] ?? DepartmentPerformanceSummary::projects($context['portal']->code, $context['portal']->menus, $context['user']->isAdministrator())[0]), $visibleDepartmentIds, $isDashboard, $departmentRows)['filters'];
        // Shopify departments are sourced from the submitted subscription
        // reports. They are not necessarily part of the legacy project
        // department catalogue, so add them to the shared filter options.
        $shopifyDepartmentOptions = OperationReport::query()
            ->whereBetween('report_date', [$referenceFilters['date_from'], $referenceFilters['date_to']])
            ->whereNotNull('operation_department_id')
            ->when($visibleDepartmentIds !== null, fn ($query) => $query->whereIn('operation_department_id', $visibleDepartmentIds))
            ->get(['operation_department_id', 'operation_department_name'])
            ->map(fn (OperationReport $report): array => [
                'id' => (int) $report->operation_department_id,
                'name' => (string) ($report->operation_department_name ?: '未分配部门'),
            ])
            ->filter(fn (array $department): bool => $department['id'] > 0)
            ->unique('id')->sortBy('name')->values();
        if ($shopifyDepartmentOptions->isNotEmpty()) {
            $departments = $departments->merge($shopifyDepartmentOptions)->unique('id')->values();
            $departmentsByProject->put('shopify', $shopifyDepartmentOptions);
        }
        $shopifyRows = $includeShopify ? $this->shopifySummaryRows($referenceFilters['date_from'], $referenceFilters['date_to'], $referenceFilters['timezone'], $visibleDepartmentIds, $validated['department_ids'] ?? [], $validated['operator_names'] ?? []) : collect();
        // Use the rows that will actually be rendered as the final source of
        // Shopify department options. This also covers older report records
        // where the department catalogue was renamed after submission.
        if ($shopifyRows->isNotEmpty()) {
            $renderedShopifyDepartments = $shopifyRows->map(fn (array $row): array => [
                'id' => (int) ($row['department_id'] ?? 0),
                'name' => (string) ($row['department'] ?? '未分配部门'),
            ])->filter(fn (array $department): bool => $department['id'] > 0)
                ->unique('id')->sortBy('name')->values();
            if ($renderedShopifyDepartments->isNotEmpty()) {
                $departments = $departments->merge($renderedShopifyDepartments)->unique('id')->values();
                $departmentsByProject->put('shopify', $renderedShopifyDepartments);
            }
        }
        if ($includeShopify && $shopifyRows->isNotEmpty()) {
            $projects->prepend($shopifyRows, 'shopify');
        }
        $managers = DepartmentPerformanceSummary::managers($projects->flatMap(fn ($rows) => $rows->pluck('department_id')));
        $rate = app(SystemSettingService::class)->summaryExchangeRate();
        $rates = app(ReportRevenueRates::class);
        $accountTimezoneMode = ($validated['display_mode'] ?? 'department') === 'timezone_roi';
        $sections = $projects->map(fn ($rows, $code) => DepartmentPerformanceSummary::project(
            $code, $rows, $managers, $rate, $rates->formula($code), $accountTimezoneMode
        ));

        return view('portals.assistant.fashion-operation-reports.department-summary', [
            ...$context, 'sections' => $sections, 'departments' => $departmentsByProject->get($projectCode, $departments),
            'departmentsByProject' => $departmentsByProject,
            'projectOptions' => $projectOptions, 'selectedProject' => $projectCode,
            'selectedProjects' => $selectedProjectCodes->all() ?? [], 'operatorFilterOptions' => $operatorFilterOptions,
            'filters' => [...$referenceFilters, 'exchange_rate' => $rate], 'timezoneOptions' => $timezones,
            'reportRoute' => $request->route()->getName(), 'accountTimezoneMode' => $accountTimezoneMode,
        ]);
    }

    /** Return the assistant portal's full-project department summary as JSON. */
    public function apiDepartmentSummary(Request $request): JsonResponse
    {
        /** @var AdminUser $user */
        $user = $request->user();
        abort_unless($user instanceof AdminUser, 401);

        $portal = Portal::query()->where('code', AssistantPortalAuthorizationService::PORTAL_CODE)
            ->with('menus')->firstOrFail();
        $portal->setRelation('menus', $this->portalMenus->visibleMenus($portal, $user));
        $this->authorization->assertAssistantPortal($portal);

        $codes = DepartmentPerformanceSummary::projects($portal->code, $portal->menus, $user->isAdministrator());
        abort_if($codes === [], 403, '当前账号没有可访问的运营报表项目。');
        $timezones = $this->timezoneOptions();
        $validated = $request->validate([
            'date_range' => ['nullable', Rule::in(['today', 'yesterday', 'last_7_days', 'last_15_days', 'last_30_days', 'this_month', 'last_month', 'custom'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'timezone' => ['nullable', Rule::in(array_keys($timezones))],
            'project_code' => ['nullable', 'string'],
            'department_ids' => ['nullable', 'array'],
            'department_ids.*' => ['integer', 'distinct'],
            'exclude_resigned' => ['nullable', 'boolean'],
        ]);

        $projectCode = trim((string) ($validated['project_code'] ?? ''));
        if ($projectCode !== '') {
            abort_unless(in_array($projectCode, $codes, true), 403, '当前账号没有该项目的访问权限。');
            $codes = [$projectCode];
        }
        $validated['display_mode'] = 'department';
        $validated['date_range'] = $request->filled('date_from') || $request->filled('date_to')
            ? 'custom' : ($validated['date_range'] ?? 'yesterday');
        $visibleDepartmentIds = $user->isAdministrator()
            ? null : $this->storeOwners->visibleOperationDepartmentIds($user);
        $departmentRows = Department::business()->get(['id', 'name', 'slug', 'parent_id', 'sort']);
        $projects = collect();
        $lastData = null;
        foreach ($codes as $code) {
            $lastData = $this->projectData($request, $validated, $code, $visibleDepartmentIds, false, $departmentRows);
            if ($lastData['rows']->isNotEmpty()) {
                $projects->put($code, $lastData['rows']);
            }
        }

        $managers = DepartmentPerformanceSummary::managers($projects->flatMap(fn ($rows) => $rows->pluck('department_id')));
        $rate = app(SystemSettingService::class)->summaryExchangeRate();
        $rates = app(ReportRevenueRates::class);
        $sections = $projects->map(function ($rows, $code) use ($managers, $rate, $rates) {
            $section = DepartmentPerformanceSummary::project($code, $rows, $managers, $rate, $rates->formula($code));
            return [
                'project_code' => $code,
                'project_name' => $section['name'],
                'rows' => $section['rows']->values()->all(),
                'total' => $section['total'],
            ];
        })->values()->all();

        return response()->json([
            'filters' => [
                'date_range' => $validated['date_range'],
                'date_from' => $lastData['filters']['date_from'] ?? null,
                'date_to' => $lastData['filters']['date_to'] ?? null,
                'timezone' => $lastData['filters']['timezone'] ?? OperationProjectCatalog::DEFAULT_REPORT_TIMEZONE,
                'project_code' => $projectCode !== '' ? $projectCode : null,
                'department_ids' => array_values(array_map('intval', $validated['department_ids'] ?? [])),
                'exclude_resigned' => (bool) ($validated['exclude_resigned'] ?? false),
            ],
            'exchange_rate' => $rate,
            'sections' => $sections,
        ]);
    }

    /** Return project options available to the authenticated DingTalk account. */
    public function apiDepartmentSummaryProjects(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof AdminUser, 401);
        $portal = $this->apiAssistantPortal($user);
        $codes = DepartmentPerformanceSummary::projects($portal->code, $portal->menus, $user->isAdministrator());

        return response()->json([
            'data' => collect($codes)->map(fn (string $code) => [
                'code' => $code,
                'name' => OperationProjectCatalog::shortName($code),
            ])->values()->all(),
        ]);
    }

    /** Return operation departments available to the authenticated account. */
    public function apiDepartmentSummaryDepartments(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof AdminUser, 401);
        $portal = $this->apiAssistantPortal($user);
        $codes = DepartmentPerformanceSummary::projects($portal->code, $portal->menus, $user->isAdministrator());
        abort_if($codes === [], 403, '当前账号没有可访问的运营报表项目。');
        $validated = $request->validate(['project_code' => ['nullable', 'string']]);
        $projectCode = trim((string) ($validated['project_code'] ?? ''));
        if ($projectCode !== '') {
            abort_unless(in_array($projectCode, $codes, true), 403, '当前账号没有该项目的访问权限。');
            $codes = [$projectCode];
        }

        $visibleDepartmentIds = $user->isAdministrator()
            ? null : $this->storeOwners->visibleOperationDepartmentIds($user);
        $departmentRows = Department::business()->get(['id', 'name', 'slug', 'parent_id', 'sort']);
        $data = collect($codes)->flatMap(function (string $code) use ($departmentRows, $visibleDepartmentIds) {
            return $this->departmentOptions(
                $departmentRows,
                OperationProjectCatalog::departmentIds($code, $departmentRows),
                $visibleDepartmentIds,
            )->map(fn (Department $department) => [
                'id' => (int) $department->id,
                'name' => $department->name,
                'project_code' => $code,
                'project_name' => OperationProjectCatalog::shortName($code),
            ]);
        })->values();

        return response()->json(['data' => $data->all()]);
    }

    private function apiAssistantPortal(AdminUser $user): Portal
    {
        $portal = Portal::query()->where('code', AssistantPortalAuthorizationService::PORTAL_CODE)
            ->with('menus')->firstOrFail();
        $portal->setRelation('menus', $this->portalMenus->visibleMenus($portal, $user));
        $this->authorization->assertAssistantPortal($portal);

        return $portal;
    }

    private function departmentOptions(Collection $departments, Collection $projectIds, ?array $visibleIds): Collection
    {
        return $departments->whereIn('id', $projectIds)
            ->when($visibleIds !== null, fn ($rows) => $rows->whereIn('id', $visibleIds))
            ->sortBy(fn (Department $department): string => str_pad((string) ((int) $department->sort), 8, '0', STR_PAD_LEFT)
                .mb_strtolower((string) $department->name))
            ->values();
    }

    private function shopifySummaryRows(string $dateFrom, string $dateTo, string $timezone, ?array $visibleDepartmentIds, array $selectedDepartmentIds, array $selectedOperatorNames = []): Collection
    {
        $subscriptionDepartmentIds = $this->storeOwners->operationDepartments()
            ->pluck('id')->map(fn ($id): int => (int) $id)->values();
        $reports = OperationReport::query()
            ->select(['id', 'report_date', 'operator_user_id', 'operation_department_id', 'operation_department_name', 'advertising_rows', 'actual_ad_spend', 'status'])
            ->whereBetween('report_date', [$dateFrom, $dateTo])
            ->whereIn('operation_department_id', $subscriptionDepartmentIds->all())
            ->when($visibleDepartmentIds !== null, fn ($query) => $query->whereIn('operation_department_id', $visibleDepartmentIds))
            ->when($selectedDepartmentIds !== [], fn ($query) => $query->whereIn('operation_department_id', array_map('intval', $selectedDepartmentIds)))
            ->when($selectedOperatorNames !== [], function ($query) use ($selectedOperatorNames): void {
                $operatorIds = AdminUser::query()->whereIn('name', $selectedOperatorNames)->pluck('id');
                $query->whereIn('operator_user_id', $operatorIds);
            })
            ->orderBy('report_date')->orderBy('id')->get();
        $daily = $reports->groupBy(fn (OperationReport $report): string => (int) $report->operator_user_id.'|'.$report->report_date->format('Y-m-d'))
            ->map(fn (Collection $items): OperationReport => $items->sortByDesc(fn (OperationReport $report): array => [
                $report->status === OperationReport::STATUS_APPROVED ? 1 : 0, (int) $report->getKey(),
            ])->first());

        // Include every operator in the visible subscription departments even
        // when they did not submit a daily report. The subscription report
        // calculates historical-owner orders for this same operator scope, so
        // limiting this list to currently bound stores makes the project total
        // lower than the operation report after a store-owner change.
        $reportedOperatorIds = $daily->pluck('operator_user_id')->map(fn ($id): int => (int) $id)->filter()->unique();
        $departmentOperatorQuery = AdminUser::query()
            ->with('departments')
            ->where(function ($accounts): void {
                $accounts->where('status', AdminUser::STATUS_ACTIVE)
                    ->orWhere('employment_status', 'resigned');
            })
            ->whereHas('departments', function ($departments) use ($visibleDepartmentIds, $selectedDepartmentIds, $subscriptionDepartmentIds): void {
                $departments->whereIn('admin_roles.id', $subscriptionDepartmentIds->all())
                    ->when($visibleDepartmentIds !== null, fn ($query) => $query->whereIn('admin_roles.id', $visibleDepartmentIds))
                    ->when($selectedDepartmentIds !== [], fn ($query) => $query->whereIn('admin_roles.id', array_map('intval', $selectedDepartmentIds)));
            });
        if ($selectedOperatorNames !== []) {
            $departmentOperatorQuery->whereIn('name', $selectedOperatorNames);
        }
        $departmentOperators = $departmentOperatorQuery->get();
        $assignedOperatorIds = $departmentOperators->pluck('id')->map(fn ($id): int => (int) $id)->unique();
        $missingOperators = AdminUser::query()->with('departments')
            ->whereIn('id', $assignedOperatorIds->diff($reportedOperatorIds)->values())
            ->get();
        foreach ($missingOperators as $operator) {
            $department = $operator->departments->first(fn ($item): bool =>
                $subscriptionDepartmentIds->contains((int) $item->getKey())
                && ($visibleDepartmentIds === null || in_array((int) $item->getKey(), $visibleDepartmentIds, true))
                && ($selectedDepartmentIds === [] || in_array((int) $item->getKey(), array_map('intval', $selectedDepartmentIds), true))
            );
            if (! $department) {
                continue;
            }
            $synthetic = new OperationReport();
            $synthetic->setRawAttributes([
                'report_date' => $dateFrom,
                'operator_user_id' => (int) $operator->getKey(),
                'operation_department_id' => (int) $department->getKey(),
                'operation_department_name' => (string) $department->name,
                'advertising_rows' => json_encode([], JSON_UNESCAPED_UNICODE),
                'actual_ad_spend' => 0,
                'status' => OperationReport::STATUS_APPROVED,
                'id' => 0,
            ], true);
            $daily->push($synthetic);
        }

        // A person can have reports saved under more than one department in
        // the selected period. Assign all of that person's rows to the latest
        // report department so the person's live metrics are counted once.
        $operatorDepartmentKeys = $daily->groupBy(fn (OperationReport $report): int => (int) $report->operator_user_id)
            ->map(fn (Collection $items): string => (string) $items->sortByDesc(fn (OperationReport $report): array => [
                $report->report_date?->format('Y-m-d') ?? '', (int) $report->getKey(),
            ])->first()->operation_department_id.'|'.(string) $items->sortByDesc(fn (OperationReport $report): array => [
                $report->report_date?->format('Y-m-d') ?? '', (int) $report->getKey(),
            ])->first()->operation_department_name);
        $daily = $daily->groupBy(function (OperationReport $report) use ($operatorDepartmentKeys): string {
            return $operatorDepartmentKeys->get((int) $report->operator_user_id)
                ?: ((int) $report->operation_department_id.'|'.(string) $report->operation_department_name);
        })->flatten(1);

        $operatorIds = $daily->pluck('operator_user_id')->map(fn ($id): int => (int) $id)->filter()->unique()->values()->all();
        // Keep the full-project summary on the same order source and owner
        // attribution as the Shopify subscription report. Both screens must
        // include historical store ownership and Shopify-source metrics.
        $liveMetrics = $this->operationReportMetrics->buildRangeForOperators(
            $dateFrom,
            $dateTo,
            $operatorIds,
            $timezone,
            attributeByStoreOwnerHistory: true,
            useShopifySourceMetrics: true,
        );

        return $daily->groupBy(fn (OperationReport $report): string => (int) $report->operation_department_id.'|'.(string) $report->operation_department_name)
            ->map(function (Collection $items) use ($liveMetrics): array {
                $rows = $items->pluck('operator_user_id')->map(fn ($id): int => (int) $id)->unique()->flatMap(
                    fn (int $operatorId): Collection => collect($liveMetrics[$operatorId]['rows'] ?? [])
                );
                $advertisingRows = $items->flatMap(fn (OperationReport $report): array => is_array($report->advertising_rows) ? $report->advertising_rows : []);
                $media = $advertisingRows->map(fn (array $row): string => trim((string) ($row['media_source'] ?? '')) ?: '其他')
                    ->unique()->map(fn (string $name): array => ['name' => $name, 'spend' => 0.0, 'roi' => null])->values();
                $totalOrders = (int) $rows->sum('total_orders');
                $totalRevenue = (float) $rows->sum('total_revenue');
                $firstOrders = (int) $rows->sum('first_total_orders');
                $renewalOrders = (int) $rows->sum('renewal_orders');
                $firstRevenue = (float) $rows->sum('first_total_revenue');
                $firstSubscriptionOrders = (int) $rows->sum('first_subscription_orders');
                $renewalRevenue = (float) $rows->sum('renewal_revenue');
                $firstCost = (float) $rows->sum('first_purchase_cost')
                    + (float) $rows->sum('first_shipping_cost')
                    + (float) $rows->sum('first_return_fee');
                $actualAdSpend = (float) $items->sum('actual_ad_spend');
                if ($totalOrders === 0) {
                    $totalOrders = (int) $rows->sum('first_total_orders') + (int) $rows->sum('renewal_orders');
                }
                if (abs($totalRevenue) < 0.00001) {
                    $totalRevenue = $firstRevenue + $renewalRevenue;
                }
                return [
                    'department' => (string) ($items->first()->operation_department_name ?: '未分配部门'),
                    'department_id' => (int) $items->first()->operation_department_id,
                    'order_count' => $totalOrders,
                    'first_order_count' => $firstOrders,
                    'renewal_order_count' => $renewalOrders,
                    'revenue' => round($totalRevenue, 2),
                    'first_revenue' => round($firstRevenue, 2),
                    'first_subscription_orders' => $firstSubscriptionOrders,
                    'first_total_orders' => $firstOrders,
                    'first_subscription_rate' => $firstOrders > 0 ? $firstSubscriptionOrders / $firstOrders : null,
                    'first_total_revenue' => round($firstRevenue, 2),
                    'first_average_order_value' => $firstOrders > 0 ? $firstRevenue / $firstOrders : null,
                    'first_total_cost' => round($firstCost, 2),
                    'first_loss_rate' => $firstCost > 0 ? ($firstRevenue - $actualAdSpend - $firstCost) / $firstCost : null,
                    'actual_ad_spend' => round($actualAdSpend, 2),
                    'first_ad_spend' => round($actualAdSpend, 2),
                    'ad_spend' => round($actualAdSpend, 2),
                    'renewal_orders' => $renewalOrders,
                    'renewal_revenue' => round($renewalRevenue, 2),
                    'first_roi' => $actualAdSpend > 0 ? $firstRevenue / $actualAdSpend : null,
                    'service_fee' => 0.0, 'misc_fee_rmb' => 0.0, 'misc_fee_usd' => 0.0,
                    'other_cost_usd' => round((float) $rows->sum('first_purchase_cost') + (float) $rows->sum('first_shipping_cost') + (float) $rows->sum('first_return_fee') + (float) $rows->sum('renewal_cost'), 2),
                    'product_cost_usd' => round((float) $rows->sum('first_purchase_cost') + (float) $rows->sum('first_shipping_cost') + (float) $rows->sum('first_return_fee') + (float) $rows->sum('renewal_cost'), 2),
                    'media' => $media, 'store_fee' => 0.0,
                ];
            })->values();
    }

    private function projectData(Request $request, array $validated, string $projectCode, ?array $visibleDepartmentIds, bool $isDashboard, ?Collection $departmentRows = null): array
    {
        $routeDepartmentMode = $departmentRows !== null;
        $project = OperationProjectCatalog::get($projectCode);
        $timezones = $this->timezoneOptions();
        $timezone = (string) ($validated['timezone'] ?? OperationProjectCatalog::DEFAULT_REPORT_TIMEZONE);
        $excludeResigned = (bool) ($validated['exclude_resigned'] ?? $isDashboard);
        // The performance dashboard opens in performance mode unless the
        // caller explicitly requested another mode.
        $selectedDataMode = (string) ($validated['display_mode'] ?? 'performance');
        $isTimezoneRoiMode = ! $isDashboard && $selectedDataMode === 'timezone_roi';
        $isDepartmentMode = $selectedDataMode === 'department';
        // 账户时区 ROI 需要按团队查看，保持同一团队的人员相邻并使用团队分组样式。
        // ROI 的时区计算仍按每天广告实际花费最高的账号处理。
        $displayMode = $isTimezoneRoiMode ? 'team' : $selectedDataMode;
        $isPersonalMode = $isDashboard && $displayMode === 'personal';
        $personalRangeMode = (string) ($validated['personal_range'] ?? '7');
        $personalRange = $personalRangeMode === '14' ? 14 : 7;
        $profitCoefficient = (float) ($validated['profit_coefficient'] ?? 1.65);
        $reportNow = now($timezone);
        $personalCalendarNow = now('Asia/Shanghai');
        $dateRange = (string) ($validated['date_range'] ?? (
            $request->filled('date_from') || $request->filled('date_to') ? 'custom' : 'yesterday'
        ));
        [$dateFrom, $dateTo] = match ($dateRange) {
            'today' => [$reportNow->toDateString(), $reportNow->toDateString()],
            'yesterday' => [$reportNow->copy()->subDay()->toDateString(), $reportNow->copy()->subDay()->toDateString()],
            'last_7_days' => [$reportNow->copy()->subDays(6)->toDateString(), $reportNow->toDateString()],
            'last_15_days' => [$reportNow->copy()->subDays(14)->toDateString(), $reportNow->toDateString()],
            'last_30_days' => [$reportNow->copy()->subDays(29)->toDateString(), $reportNow->toDateString()],
            'last_month' => [
                $reportNow->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
                $reportNow->copy()->subMonthNoOverflow()->endOfMonth()->toDateString(),
            ],
            'custom' => [
                (string) ($validated['date_from'] ?? $reportNow->copy()->startOfMonth()->toDateString()),
                (string) ($validated['date_to'] ?? $reportNow->copy()->endOfMonth()->toDateString()),
            ],
            default => [
                $reportNow->copy()->startOfMonth()->toDateString(),
                $reportNow->copy()->endOfMonth()->toDateString(),
            ],
        };
        if ($dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }
        if ($isPersonalMode) {
            if ($request->filled('date_from') && $request->filled('date_to')) {
                $dateFrom = (string) $validated['date_from'];
                $dateTo = (string) $validated['date_to'];
            } else {
                // Personal-report defaults follow the China business date, so
                // "today 21st" always closes on the 19th regardless of the
                // selected reporting timezone (for example UTC-8).
                $personalDateTo = $personalCalendarNow->copy()->subDays(2);
                $dateFrom = $personalDateTo->copy()->subDays($personalRange - 1)->toDateString();
                $dateTo = $personalDateTo->toDateString();
            }
        }
        // Keep the assistant report on the exact same time basis as the fashion
        // performance report. The legacy paid_at_utc column stores a
        // China-normalized payment time for orders from every supported builder.
        $storageFrom = CarbonImmutable::parse($dateFrom.' 00:00:00', $timezone)
            ->setTimezone('Asia/Shanghai')->format('Y-m-d H:i:s');
        $storageTo = CarbonImmutable::parse($dateTo.' 23:59:59', $timezone)
            ->setTimezone('Asia/Shanghai')->format('Y-m-d H:i:s');

        $stores = AssistantDomainStore::query()
            ->tap(fn ($query) => $this->storeProjects->stores($query, $project,
                from: $isTimezoneRoiMode ? null : $storageFrom,
                to: $isTimezoneRoiMode ? null : $storageTo))
            ->with('ownerUser.departments')
            ->orderBy('shop_name')->get();
        $nameUsers = AdminUser::query()->with('departments')->whereIn('name', $stores->pluck('user_name')->filter()->unique())
            ->orWhereIn('username', $stores->pluck('user_name')->filter()->unique())->get()
            ->keyBy(fn (AdminUser $user) => mb_strtolower((string) ($user->name ?: $user->username)));

        // A store may have belonged to several operators during the selected
        // range. Keep every historical owner in the candidate set, then use the
        // order timestamp to decide which owner receives each day's metrics.
        $ownerTimelines = $this->ownerAttribution->timelines($stores->pluck('id'));
        $storesByOperator = collect();
        foreach ($stores as $store) {
            $currentOwnerId = (int) ($store->owner_user_id
                ?: ($nameUsers->get(mb_strtolower(trim((string) $store->user_name)))?->getKey() ?? 0));
            $ownerIds = collect([$currentOwnerId])
                ->merge($ownerTimelines->get((int) $store->getKey(), collect())->pluck('owner_user_id'))
                ->map(fn ($id): int => (int) $id)->filter()->unique();
            foreach ($ownerIds as $ownerId) {
                $storesByOperator->put(
                    $ownerId,
                    $storesByOperator->get($ownerId, collect())->push($store),
                );
            }
        }
        $legacyRows = LegacyOperationPerformance::query()
            ->where('project_code', $projectCode)
            ->whereBetween('work_date', [$dateFrom, $dateTo])
            ->get(['admin_user_id', 'submitter_username', 'employee_name', 'department_name', 'work_date', 'sales_usd', 'orders', 'store_reference', 'team_name']);
        $legacyMetrics = $legacyRows->whereNotNull('admin_user_id')
            ->groupBy(fn (LegacyOperationPerformance $row): int => (int) $row->admin_user_id);
        $departmentRows ??= Department::business()->get(['id', 'name', 'slug', 'parent_id', 'sort']);
        $projectDepartmentIds = OperationProjectCatalog::departmentIds($projectCode, $departmentRows);
        $operatorIds = $storesByOperator->keys()->merge($legacyMetrics->keys())->map(fn ($id) => (int) $id)->unique()->values();
        // Keep historical owners when their saved operation department belongs
        // to this project, even if their current department assignment changed.
        $historicalProjectOperatorIds = $ownerTimelines->flatten(1)
            ->filter(fn ($history): bool => $projectDepartmentIds->contains((int) $history->operation_department_id))
            ->pluck('owner_user_id')->filter()->map(fn ($id): int => (int) $id)->unique()->values();
        $operators = AdminUser::query()->with('departments')->whereIn('id', $operatorIds)
            ->where(function ($query) use ($historicalProjectOperatorIds, $projectDepartmentIds): void {
                $query->whereHas('departments', fn ($departments) => $departments->whereIn('admin_roles.id', $projectDepartmentIds))
                    ->orWhereIn('id', $historicalProjectOperatorIds);
            })
            ->when($excludeResigned, fn ($query) => $query->where(function ($employment) {
                $employment->whereNull('employment_status')->orWhere('employment_status', '!=', 'resigned');
            }))
            ->when($visibleDepartmentIds !== null, fn ($query) => $visibleDepartmentIds === []
                ? $query->whereRaw('1 = 0')
                : $query->whereHas('departments', fn ($departments) => $departments->whereIn('admin_roles.id', $visibleDepartmentIds)))
            ->get()->keyBy('id');
        $operatorIds = $operators->keys()->map(fn ($id): int => (int) $id)->values();
        // groupBy 后每个值都是一个店铺集合，不是 Eloquent 模型；按分组键过滤，
        // 避免 Eloquent Collection::only() 把子集合当模型调用 getKey()。
        $storesByOperator = $storesByOperator
            ->filter(fn ($operatorStores, $operatorId): bool => $operatorIds->contains((int) $operatorId));
        foreach ($operatorIds as $operatorId) {
            if (! $storesByOperator->has($operatorId)) {
                $storesByOperator->put($operatorId, collect());
            }
        }
        $stores = $stores->filter(fn (AssistantDomainStore $store): bool => $storesByOperator
            ->contains(fn (Collection $operatorStores): bool => $operatorStores->contains('id', $store->getKey())))->values();
        $departmentRows ??= Department::business()->get(['id', 'name', 'slug', 'parent_id', 'sort']);
        $projectRootDepartmentIds = $departmentRows->whereIn('name', $project['departments'])->pluck('id')
            ->map(fn ($id): int => (int) $id)->values();
        $fashionDepartmentIds = OperationProjectCatalog::departmentIds($projectCode, $departmentRows);
        $fashionRootDepartmentId = (int) ($projectRootDepartmentIds->first() ?? 0);
        /*
        // 部门名称允许业务侧随时调整；报表归属应使用稳定 slug，避免改名后整张报表为空。
        // 名称匹配仅用于兼容尚未统一 slug 的旧环境。
        $fashionDepartment = $departmentRows->firstWhere('slug', self::FASHION_ROOT_DEPARTMENT_SLUG)
            ?: $departmentRows->first(fn (Department $department): bool => in_array(
                trim((string) $department->name),
                self::FASHION_ROOT_DEPARTMENT_NAMES,
                true
            ));
        $fashionDepartmentIds = collect($fashionDepartment ? [(int) $fashionDepartment->id] : []);
        do {
            $childIds = $departmentRows->whereIn('parent_id', $fashionDepartmentIds)
                ->pluck('id')->map(fn ($id): int => (int) $id)->diff($fashionDepartmentIds)->values();
            $before = $fashionDepartmentIds->count();
            $fashionDepartmentIds = $fashionDepartmentIds->merge($childIds)->unique()->values();
        } while ($fashionDepartmentIds->count() > $before);
        */
        $storeIdsByPlatform = $stores->groupBy(function (AssistantDomainStore $store): string {
            $platform = mb_strtolower(trim((string) $store->site_builder));

            return $platform === 'xshopy' ? 'xshoppy' : $platform;
        })->filter(fn ($platformStores, string $platform): bool => $platform !== '');
        $reports = FashionAdvertisingReport::query()
            ->where('project_code', $projectCode)
            ->whereBetween('report_date', [$dateFrom, $dateTo])
            ->whereIn('submitter_id', $operatorIds)
            ->with('adSpendEntries')->get()->groupBy('submitter_id');
        $reportsByOperatorDate = $reports->flatMap(function ($operatorReports, $operatorId) {
            return $operatorReports->mapWithKeys(fn (FashionAdvertisingReport $report) => [
                (int) $operatorId.'|'.$report->report_date->format('Y-m-d') => $report,
            ]);
        });
        if ($isTimezoneRoiMode) {
            $accountNumbers = $reports->flatten()->flatMap->adSpendEntries
                ->pluck('account_number')->map(fn ($number): string => trim((string) $number))->filter()->unique()->values();
            $accountTimezones = collect(app(\App\Portals\Assistant\AppLovinAccountTimezoneService::class)
                ->currentTimezones($operatorIds, $accountNumbers));
        }
        $validTimezones = array_fill_keys(array_keys($timezones), true);
        $timezoneDecisions = [];
        $cursor = CarbonImmutable::parse($dateFrom, $timezone);
        $lastDate = CarbonImmutable::parse($dateTo, $timezone);
        foreach ($operatorIds as $operatorId) {
            for ($date = $cursor; $date->lte($lastDate); $date = $date->addDay()) {
                $dateString = $date->toDateString();
                $report = $reportsByOperatorDate->get($operatorId.'|'.$dateString);
                $includedReport = $report && in_array($report->status, [FashionAdvertisingReport::STATUS_APPROVED, FashionAdvertisingReport::STATUS_REJECTED], true)
                    ? $report
                    : null;
                $decision = $isTimezoneRoiMode
                    ? $this->advertisingTimezoneDecision($includedReport, $validTimezones, $accountTimezones->all(), (int) $operatorId)
                    : ['timezone' => $timezone, 'account_number' => null, 'missing' => false];
                $decision['calculation_timezone'] = $decision['timezone'] ?: $timezone;
                $timezoneDecisions[$operatorId.'|'.$dateString] = $decision;
            }
        }
        $ordersQuery = FashionLogisticsOrder::query()
            ->whereIn('assistant_domain_store_id', $stores->pluck('id'))
            ->where(function ($platformQuery) use ($storeIdsByPlatform): void {
                foreach ($storeIdsByPlatform as $platform => $platformStores) {
                    $platformQuery->orWhere(function ($matchingPlatform) use ($platform, $platformStores): void {
                        $matchingPlatform->whereRaw('LOWER(TRIM(source_platform)) = ?', [$platform])
                            ->whereIn('assistant_domain_store_id', $platformStores->pluck('id'))
                            ->when(in_array($platform, ['nbc', 'shopyy'], true), fn ($paid) => $paid->where('payment_status', '230'));
                    });
                }
            })
            ->whereNotNull('paid_at_utc');
        $revenueSql = FashionLogisticsOrder::reportRevenueSql($projectCode);
        $metricsByTimezone = collect($timezoneDecisions)->pluck('calculation_timezone')->unique()->mapWithKeys(function (string $metricTimezone) use ($ordersQuery, $dateFrom, $dateTo, $revenueSql, $project): array {
            $metricFrom = CarbonImmutable::parse($dateFrom.' 00:00:00', $metricTimezone)->setTimezone('Asia/Shanghai')->format('Y-m-d H:i:s');
            $metricTo = CarbonImmutable::parse($dateTo.' 23:59:59', $metricTimezone)->setTimezone('Asia/Shanghai')->format('Y-m-d H:i:s');
            $timezoneMinutes = $this->timezoneOffsetMinutes($metricTimezone);
            $dateExpression = sprintf('DATE(DATE_ADD(paid_at_utc, INTERVAL %d MINUTE))', $timezoneMinutes - 480);
            $metrics = (clone $ordersQuery)->whereBetween('paid_at_utc', [$metricFrom, $metricTo])
                ->tap(fn ($query) => $this->storeProjects->payments($query, $project, $metricFrom, $metricTo))
                ->selectRaw("assistant_domain_store_id, {$dateExpression} report_date, MIN(paid_at_utc) first_paid_at, COUNT(*) order_count, COALESCE(SUM({$revenueSql}),0) revenue")
                ->groupBy('assistant_domain_store_id')->groupByRaw($dateExpression)->get()
                ->keyBy(fn (FashionLogisticsOrder $order): string => (int) $order->assistant_domain_store_id.'|'.$order->report_date);

            return [$metricTimezone => $metrics];
        });
        $personalOrderMetrics = collect();
        foreach ($storesByOperator as $operatorId => $operatorStores) {
            for ($date = $cursor; $date->lte($lastDate); $date = $date->addDay()) {
                $dateString = $date->toDateString();
                $metricTimezone = (string) ($timezoneDecisions[$operatorId.'|'.$dateString]['calculation_timezone'] ?? $timezone);
                $timezoneMetrics = $metricsByTimezone->get($metricTimezone, collect());
                foreach ($operatorStores as $store) {
                    $metric = $timezoneMetrics->get((int) $store->getKey().'|'.$dateString);
                    if ($metric) {
                        if ($ownerTimelines->has((int) $store->getKey())) {
                            $metric->history_owner_user_id = $this->ownerAttribution->resolve(
                                $ownerTimelines,
                                (int) $store->getKey(),
                                CarbonImmutable::parse((string) $metric->first_paid_at, 'Asia/Shanghai'),
                            )['owner_user_id'];
                        } else {
                            $metric->history_owner_user_id = (int) $operatorId;
                        }
                        $personalOrderMetrics->put((int) $store->getKey().'|'.$dateString, $metric);
                    }
                }
            }
        }
        $dailyMetricsByStore = $personalOrderMetrics->groupBy(fn (FashionLogisticsOrder $order): int => (int) $order->assistant_domain_store_id);
        $miscFees = OperationProjectCatalog::supportsMiscFeeRmb($projectCode)
            ? AssistantOperationMiscFee::query()->where('project_code', $projectCode)
                ->whereBetween('fee_date', [$dateFrom, $dateTo])->whereIn('operator_user_id', $operatorIds)
                ->orderByDesc('fee_date')->get()
            : collect();
        $miscFeesByOperator = $miscFees->groupBy('operator_user_id');
        $miscFeesByOperatorDate = $miscFees->keyBy(fn (AssistantOperationMiscFee $fee): string => (int) $fee->operator_user_id.'|'.$fee->fee_date->format('Y-m-d'));
        $miscExchangeRate = (float) (OperationProjectCatalog::usdToRmbRate($projectCode) ?? 0);
        $personalDates = $isPersonalMode
            ? collect(range(0, (int) CarbonImmutable::parse($dateFrom, $timezone)->diffInDays(CarbonImmutable::parse($dateTo, $timezone))))
                ->map(fn (int $offset): string => CarbonImmutable::parse($dateFrom, $timezone)->addDays($offset)->toDateString())
            : collect();

        $selectedDepartmentIds = !empty($validated['department_ids'])
            ? collect($validated['department_ids'] ?? [])->map(fn ($id) => (int) $id)->intersect($fashionDepartmentIds)->unique()->values()->all()
            : [];
        // The route-level full-project summary passes department rows into this
        // method. The inline "部门汇总" display mode must keep the normal
        // project context and only change the rendered table.
        $departmentMode = $routeDepartmentMode;
        $generalFormula = $departmentMode ? null : app(ReportRevenueRates::class)->formula($projectCode);
        $allRows = $storesByOperator->map(function ($operatorStores, int $operatorId) use ($ownerTimelines, $departmentRows, $departmentMode, $generalFormula, $operators, $dailyMetricsByStore, $legacyMetrics, $reports, $dateTo, $fashionDepartmentIds, $fashionRootDepartmentId, $isPersonalMode, $personalDates, $personalOrderMetrics, $reportsByOperatorDate, $profitCoefficient, $miscFeesByOperator, $miscFeesByOperatorDate, $miscExchangeRate, $timezoneDecisions, $isTimezoneRoiMode): ?array {
            $operator = $operators->get($operatorId);
            if (! $operator) {
                return null;
            }
            $historicalDepartmentId = $ownerTimelines->flatten(1)
                ->filter(fn ($history): bool => (int) $history->owner_user_id === $operatorId
                    && $history->operation_department_id !== null
                    && $fashionDepartmentIds->contains((int) $history->operation_department_id))
                ->sortByDesc('effective_from')->first()?->operation_department_id;
            $currentProjectDepartment = $operator->departments->first(fn ($item) => (int) $item->id !== $fashionRootDepartmentId && $fashionDepartmentIds->contains((int) $item->id))
                ?: $operator->departments->first(fn ($item) => $fashionDepartmentIds->contains((int) $item->id));
            $department = $currentProjectDepartment
                ?: $departmentRows->firstWhere('id', (int) $historicalDepartmentId)
                ?: $operator->departments->first(fn ($item) => $fashionDepartmentIds->contains((int) $item->id))
                ?: $operator->departments->first(fn ($item) => (bool) ($item->pivot->is_primary ?? false))
                ?: $operator->departments->first();
            $operatorLegacy = $legacyMetrics->get($operatorId, collect());
            $legacyDates = $operatorLegacy->map(fn (LegacyOperationPerformance $row): string => $row->work_date->format('Y-m-d'))->unique();
            $storeRows = $operatorStores->map(function (AssistantDomainStore $store) use ($dailyMetricsByStore, $legacyDates, $ownerTimelines, $operatorId): array {
                $metrics = $dailyMetricsByStore->get((int) $store->getKey(), collect())
                    ->reject(fn (FashionLogisticsOrder $metric): bool => $legacyDates->contains((string) $metric->report_date));
                if ($ownerTimelines->has((int) $store->getKey())) {
                    $metrics = $metrics->filter(fn (FashionLogisticsOrder $metric): bool =>
                        (int) ($metric->history_owner_user_id ?? 0) === $operatorId);
                }

                $builder = mb_strtolower(trim((string) $store->site_builder));

                return ['name' => (string) ($store->shop_name ?: $store->domain), 'domain' => (string) $store->domain,
                    'site_builder' => match ($builder) {
                        'xshoppy', 'xshopy' => 'XShoppy',
                        'shopline' => 'Shopline',
                        'nbc' => 'NBC',
                        'shopyy' => 'ShopYY',
                        default => (string) ($store->site_builder ?: '未填写'),
                    },
                    'orders' => (int) $metrics->sum('order_count'), 'revenue' => (float) $metrics->sum('revenue')];
            })->values();
            if ($operatorLegacy->isNotEmpty()) {
                $storeRows->push([
                    'name' => '旧系统历史业绩',
                    'domain' => $operatorLegacy->pluck('store_reference')->filter()->unique()->implode('；'),
                    'site_builder' => '历史导入',
                    'orders' => (int) $operatorLegacy->sum('orders'),
                    'revenue' => round((float) $operatorLegacy->sum('sales_usd'), 2),
                ]);
            }
            $orderCount = (int) $storeRows->sum('orders');
            $revenue = round((float) $storeRows->sum('revenue'), 2);
            $operatorReports = $reports->get($operatorId, collect());
            $includedReports = $operatorReports->whereIn('status', [FashionAdvertisingReport::STATUS_APPROVED, FashionAdvertisingReport::STATUS_REJECTED]);
            $spendEntries = $includedReports->flatMap->adSpendEntries;
            $media = $spendEntries->groupBy(fn ($entry) => trim((string) $entry->media) ?: '未设置媒体')
                ->map(function ($entries, string $name) use ($revenue): array {
                    $spend = round((float) $entries->sum('actual_spend_usd'), 2);

                    return ['name' => $name, 'spend' => $spend, 'roi' => $spend > 0 ? $revenue / $spend : null];
                })->sortKeys()->values();
            $totalSpend = round((float) $media->sum('spend'), 2);
            $operatorMiscFees = $miscFeesByOperator->get($operatorId, collect());
            $miscFeeRmb = round((float) $operatorMiscFees->sum('amount_rmb'), 2);
            $miscFeeUsd = round((float) $operatorMiscFees->sum('amount_usd'), 2);
            $legacyMiscFeeRmb = round((float) $includedReports->reject(function (FashionAdvertisingReport $report) use ($miscFeesByOperatorDate, $operatorId): bool {
                return $miscFeesByOperatorDate->has($operatorId.'|'.$report->report_date->format('Y-m-d'));
            })->flatMap->adSpendEntries->sum('misc_fee_rmb'), 2);
            $miscFeeRmb += $legacyMiscFeeRmb;
            $miscFeeUsd += $miscExchangeRate > 0 ? round($legacyMiscFeeRmb / $miscExchangeRate, 2) : 0.0;
            $totalCostUsd = round($totalSpend + $miscFeeUsd, 2);
            $operatorTimezoneDecisions = collect($timezoneDecisions)->filter(
                fn (array $decision, string $key): bool => str_starts_with($key, $operatorId.'|')
            );
            $timezoneMissing = $isTimezoneRoiMode && $operatorTimezoneDecisions->contains('missing', true);
            $roiTimezones = $operatorTimezoneDecisions->pluck('timezone')->filter()->unique()->values();
            $roiTimezoneAccounts = $operatorTimezoneDecisions->pluck('account_number')->filter()->unique()->values();
            $submissionStatus = $operatorReports->isEmpty()
                ? 'not_submitted'
                : ($operatorReports->contains('status', FashionAdvertisingReport::STATUS_PENDING) ? 'pending' : 'submitted');
            $hireDays = $operator->hired_at ? max(1, $operator->hired_at->diffInDays(CarbonImmutable::parse($dateTo)) + 1) : null;
            $position = (string) ($currentProjectDepartment?->pivot?->position
                ?: $operator->departments->first(fn ($item) => in_array((string) ($item->pivot->position ?? ''), [Department::POSITION_MANAGER, Department::POSITION_DEPUTY], true))?->pivot?->position
                ?: Department::POSITION_MEMBER);
            $personalDays = $isPersonalMode ? $personalDates->map(function (string $date) use ($operatorStores, $operatorId, $personalOrderMetrics, $operatorLegacy, $reportsByOperatorDate, $profitCoefficient, $department, $miscFeesByOperatorDate, $miscExchangeRate, $timezoneDecisions, $isTimezoneRoiMode, $ownerTimelines): array {
                $dayMetrics = $operatorStores->map(function (AssistantDomainStore $store) use ($personalOrderMetrics, $date, $ownerTimelines, $operatorId) {
                    $metric = $personalOrderMetrics->get((int) $store->getKey().'|'.$date);
                    if ($metric && $ownerTimelines->has((int) $store->getKey())
                        && (int) ($metric->history_owner_user_id ?? 0) !== $operatorId) {
                        return null;
                    }
                    return $metric;
                })->filter();
                $legacyDay = $operatorLegacy->filter(fn (LegacyOperationPerformance $row): bool => $row->work_date->format('Y-m-d') === $date);
                $dayRevenue = round((float) $dayMetrics->sum('revenue') + (float) $legacyDay->sum('sales_usd'), 2);
                $dayOrders = (int) $dayMetrics->sum('order_count') + (int) $legacyDay->sum('orders');
                $dayReport = $reportsByOperatorDate->get($operatorId.'|'.$date);
                $dayEntries = $dayReport && in_array($dayReport->status, [FashionAdvertisingReport::STATUS_APPROVED, FashionAdvertisingReport::STATUS_REJECTED], true)
                    ? $dayReport->adSpendEntries : collect();
                $daySpend = round((float) $dayEntries->sum('actual_spend_usd'), 2);
                $miscFee = $miscFeesByOperatorDate->get($operatorId.'|'.$date);
                $dayMiscRmb = $miscFee ? (float) $miscFee->amount_rmb : (float) ($dayReport?->adSpendEntries?->sum('misc_fee_rmb') ?? 0);
                $dayMiscUsd = $miscFee ? (float) $miscFee->amount_usd : ($miscExchangeRate > 0 ? $dayMiscRmb / $miscExchangeRate : 0.0);
                $dayCost = round($daySpend + $dayMiscUsd, 2);
                $profit = round($dayRevenue / $profitCoefficient - $dayCost, 2);
                $dayTimezoneDecision = $timezoneDecisions[$operatorId.'|'.$date] ?? [];
                $dayTimezoneMissing = $isTimezoneRoiMode && (bool) ($dayTimezoneDecision['missing'] ?? false);

                return ['date' => $date, 'order_count' => $dayOrders, 'revenue' => $dayRevenue, 'ad_spend' => $daySpend,
                    'service_fee' => round((float) $dayEntries->sum('fee_usd'), 2),
                    'misc_fee_rmb' => round($dayMiscRmb, 2), 'misc_fee_usd' => round($dayMiscUsd, 2), 'total_cost_usd' => $dayCost,
                    'roi' => ! $dayTimezoneMissing && $daySpend > 0 ? $dayRevenue / $daySpend : null,
                    'roi_class' => $this->roiClass(! $dayTimezoneMissing && $daySpend > 0 ? $dayRevenue / $daySpend : null),
                    'roi_timezone_missing' => $dayTimezoneMissing,
                    'roi_timezone' => $dayTimezoneDecision['timezone'] ?? null,
                    'roi_timezone_account' => $dayTimezoneDecision['account_number'] ?? null,
                    'profit' => $profit,
                    'profit_status' => $profit > 0 ? 'profit' : ($profit < 0 ? 'loss' : 'even')];
            })->values() : collect();

            return ['department' => (string) ($department?->name ?: '未分配部门'), 'department_id' => (int) ($department?->id ?? 0), 'operator_id' => $operatorId, 'operator' => (string) ($operator->name ?: $operator->username),
                'is_resigned' => (string) $operator->employment_status === 'resigned',
                'team_position' => $position, 'team_rank' => match ($position) { Department::POSITION_MANAGER => 0, Department::POSITION_DEPUTY => 1, default => 2 },
                'hired_at' => $operator->hired_at?->format('Y-m-d'), 'hire_days' => $hireDays, 'stores' => $storeRows,
                'order_count' => $orderCount, 'revenue' => $revenue, 'aov' => $orderCount > 0 ? $revenue / $orderCount : null,
                'service_fee' => ($departmentMode || $generalFormula) ? round((float) $spendEntries->sum('fee_usd'), 2) : 0.0,
                'media' => $media, 'ad_spend' => $totalSpend, 'misc_fee_rmb' => $miscFeeRmb, 'misc_fee_usd' => $miscFeeUsd,
                'misc_fees' => $operatorMiscFees->values(), 'total_cost_usd' => $totalCostUsd,
                'roi' => ! $timezoneMissing && $totalSpend > 0 ? $revenue / $totalSpend : null,
                'roi_class' => $this->roiClass(! $timezoneMissing && $totalSpend > 0 ? $revenue / $totalSpend : null),
                'roi_timezone_missing' => $timezoneMissing,
                'roi_timezone' => $roiTimezones->count() === 1 ? $roiTimezones->first() : null,
                'roi_timezones' => $roiTimezones->all(),
                'roi_timezone_account' => $roiTimezoneAccounts->count() === 1 ? $roiTimezoneAccounts->first() : null,
                'personal_days' => $personalDays,
                'submission_status' => $submissionStatus,
                'submission_label' => match ($submissionStatus) {
                    'pending' => '已提报·待审核',
                    'submitted' => '已提报',
                    default => '未提报',
                }];
        })->filter()->values();

        $unmatchedLegacyRows = $legacyRows->whereNull('admin_user_id')->groupBy('submitter_username')->map(function ($history) use ($isPersonalMode, $personalDates, $profitCoefficient, $departmentRows): array {
            $first = $history->first();
            $historicalDepartment = $departmentRows->first(fn (Department $department): bool => trim((string) $department->name) === trim((string) $first?->department_name));
            $orders = (int) $history->sum('orders');
            $revenue = round((float) $history->sum('sales_usd'), 2);
            $personalDays = $isPersonalMode ? $personalDates->map(function (string $date) use ($history, $profitCoefficient): array {
                $day = $history->filter(fn (LegacyOperationPerformance $row): bool => $row->work_date->format('Y-m-d') === $date);
                $dayRevenue = round((float) $day->sum('sales_usd'), 2);
                $dayOrders = (int) $day->sum('orders');
                $profit = round($dayRevenue / $profitCoefficient, 2);
                return ['date' => $date, 'order_count' => $dayOrders, 'revenue' => $dayRevenue, 'ad_spend' => 0.0,
                    'service_fee' => 0.0,
                    'misc_fee_rmb' => 0.0, 'misc_fee_usd' => 0.0, 'total_cost_usd' => 0.0,
                    'roi' => null, 'roi_class' => '', 'profit' => $profit, 'profit_status' => $profit > 0 ? 'profit' : 'even'];
            })->values() : collect();

            return [
                'department' => (string) ($first?->department_name ?: '历史部门'), 'department_id' => (int) ($historicalDepartment?->id ?? 0),
                'operator' => (string) ($first?->employee_name ?: $first?->submitter_username ?: '历史账号'),
                'is_resigned' => false, 'team_position' => Department::POSITION_MEMBER, 'team_rank' => 2,
                'hired_at' => null, 'hire_days' => null,
                'stores' => collect([['name' => '旧系统历史业绩',
                    'domain' => $history->pluck('store_reference')->filter()->unique()->implode('；'),
                    'site_builder' => '历史导入', 'orders' => $orders, 'revenue' => $revenue]]),
                'order_count' => $orders, 'revenue' => $revenue, 'aov' => $orders > 0 ? $revenue / $orders : null,
                'media' => collect(), 'ad_spend' => 0.0, 'service_fee' => 0.0, 'misc_fee_rmb' => 0.0, 'misc_fee_usd' => 0.0, 'misc_fees' => collect(), 'total_cost_usd' => 0.0, 'roi' => null, 'roi_class' => '',
                'personal_days' => $personalDays, 'submission_status' => 'not_submitted', 'submission_label' => '历史导入',
            ];
        })->when($visibleDepartmentIds !== null, fn ($rows) => $rows->filter(fn (array $row): bool => (int) $row['department_id'] > 0
            && collect($visibleDepartmentIds)->contains((int) $row['department_id'])))->values();
        $allRows = $allRows->concat($unmatchedLegacyRows)->values();

        if (($isDashboard || $departmentMode) && $visibleDepartmentIds !== null) {
            $allRows = $allRows->whereIn('department_id', $visibleDepartmentIds);
        }
        if ($departmentMode && !empty($validated['department_ids'])) {
            $selectedDepartmentIds = array_map('intval', $validated['department_ids']);
        }
        $operatorOptions = $allRows->pluck('operator')->filter()->unique()->sort()->values();
        $operatorOptionsDetailed = $allRows->map(fn (array $row): array => [
            'id' => (int) ($row['operator_id'] ?? 0),
            'name' => (string) ($row['operator'] ?? ''),
            'department_id' => (int) ($row['department_id'] ?? 0),
        ])->filter(fn (array $item): bool => $item['name'] !== '')
            ->unique(fn (array $item): string => $item['id'].'|'.$item['name'])
            ->sortBy('name')->values();

        $departmentOptions = $departmentMode ? collect() : $this->departmentOptions($departmentRows, $fashionDepartmentIds, $visibleDepartmentIds);

        $rows = $allRows->filter(function (array $row) use ($validated, $selectedDepartmentIds, $fashionDepartmentIds, $fashionRootDepartmentId): bool {
            $operator = trim((string) ($validated['operator'] ?? ''));
            $operatorNames = collect($validated['operator_names'] ?? [])->map(fn ($name): string => mb_strtolower(trim((string) $name)))->filter()->values();
            $matchesDepartment = $selectedDepartmentIds === []
                || (in_array($fashionRootDepartmentId, $selectedDepartmentIds, true) && $fashionDepartmentIds->contains((int) $row['department_id']))
                || in_array((int) $row['department_id'], $selectedDepartmentIds, true);

            return $matchesDepartment
                && ($operator === '' || str_contains(mb_strtolower($row['operator']), mb_strtolower($operator)))
                && ($operatorNames->isEmpty() || $operatorNames->contains(mb_strtolower((string) $row['operator'])));
        });
        $sortBy = (string) ($validated['sort_by'] ?? 'order_count');
        $sortOrder = (string) ($validated['sort_order'] ?? 'desc');
        // The list is sorted by the selected metric first. Previously this
        // comparator only used department/team position, so clicking the
        // order or revenue header changed the URL but never changed the rows.
        // Team mode keeps its grouped layout, while the normal performance
        // list uses the requested metric as its primary ordering.
        $rows = $rows->sort(function (array $left, array $right) use ($sortBy, $sortOrder, $displayMode): int {
            $teamCompare = [$left['department'], $left['team_rank'], $left['operator']]
                <=> [$right['department'], $right['team_rank'], $right['operator']];

            if ($displayMode === 'team' && $teamCompare !== 0) {
                return $teamCompare;
            }

            $leftValue = $sortBy === 'revenue'
                ? (float) $left['revenue']
                : (int) $left['order_count'];
            $rightValue = $sortBy === 'revenue'
                ? (float) $right['revenue']
                : (int) $right['order_count'];
            $metricCompare = $leftValue <=> $rightValue;

            if ($metricCompare !== 0) {
                return $sortOrder === 'asc' ? $metricCompare : -$metricCompare;
            }

            return $teamCompare;
        })->values();

        if ($generalFormula) {
            $rows = $rows->map(fn (array $row) => $row + OperationProjectCatalog::generalReportFees(
                OperationProjectCatalog::departmentFormula($generalFormula, $row['department'], $row['department_id']),
                $row['revenue'], $row['ad_spend'], $row['misc_fee_rmb']
            ));
        }

        $departmentSummaryRows = $rows->groupBy(fn (array $row): string => (string) ($row['department'] ?: '未分配部门'))
            ->map(function (Collection $members, string $department): array {
                $orders = (int) $members->sum('order_count');
                $revenue = round((float) $members->sum('revenue'), 2);
                $adSpend = round((float) $members->sum('ad_spend'), 2);
                $serviceFee = round((float) $members->sum('service_fee'), 2);
                $actualSpend = round($adSpend + $serviceFee, 2);

                return [
                    'department' => $department,
                    'media' => $members->flatMap(fn (array $row) => $row['media'] ?? [])->pluck('name')->unique()->count() > 1
                        ? '合并媒体' : ($members->flatMap(fn (array $row) => $row['media'] ?? [])->pluck('name')->first() ?: '—'),
                    'order_count' => $orders,
                    'revenue' => $revenue,
                    'aov' => $orders > 0 ? $revenue / $orders : null,
                    'ad_spend' => $adSpend,
                    'service_fee' => $serviceFee,
                    'store_fee' => round((float) $members->sum('store_fee'), 2),
                    'misc_fee_rmb' => round((float) $members->sum('misc_fee_rmb'), 2),
                    'roi' => $actualSpend > 0 ? $revenue / $actualSpend : null,
                    'profit_rmb' => round((float) $members->sum('profit_rmb'), 2),
                ];
            })->sortByDesc('order_count')->values();

        if ($departmentMode) {
            return [
                'rows' => $rows, 'departmentOptions' => $departmentOptions,
                'filters' => [...$validated, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'timezone' => $timezone,
                    'department_ids' => $selectedDepartmentIds, 'exclude_resigned' => $excludeResigned],
            ];
        }

        $personalRows = $isPersonalMode
            ? $rows->flatMap(function (array $row) {
                return collect($row['personal_days'] ?? [])->map(function (array $day) use ($row): array {
                    return [...$day, 'department' => $row['department'], 'operator' => $row['operator']];
                });
            })->sortByDesc(fn (array $row): string => $row['date'].'|'.$row['operator'])->values()
            : collect();
        $personalSummaryRows = $isPersonalMode
            ? $rows->map(function (array $row) use ($profitCoefficient, $generalFormula): array {
                $formula = OperationProjectCatalog::departmentFormula($generalFormula, $row['department'], $row['department_id']);
                $days = collect($row['personal_days'] ?? [])->map(fn (array $day) => $day + OperationProjectCatalog::generalReportFees(
                    $formula, $day['revenue'], $day['ad_spend'], $day['misc_fee_rmb']
                ));
                $revenue = round((float) $days->sum('revenue'), 2);
                $adSpend = round((float) $days->sum('ad_spend'), 2);
                $miscFeeRmb = round((float) $days->sum('misc_fee_rmb'), 2);
                $miscFeeUsd = round((float) $days->sum('misc_fee_usd'), 2);
                $totalCost = round((float) $days->sum('total_cost_usd'), 2);
                $profit = round($revenue / $profitCoefficient - $totalCost, 2);

                return [
                    'department' => $row['department'],
                    'operator' => $row['operator'],
                    'order_count' => (int) $days->sum('order_count'),
                    'service_fee' => round($days->sum('service_fee'), 2),
                    ...OperationProjectCatalog::generalReportFees($formula, $revenue, $adSpend, $miscFeeRmb),
                    'revenue' => $revenue,
                    'ad_spend' => $adSpend,
                    'misc_fee_rmb' => $miscFeeRmb, 'misc_fee_usd' => $miscFeeUsd, 'total_cost_usd' => $totalCost,
                    'roi' => $adSpend > 0 ? $revenue / $adSpend : null,
                    'roi_class' => $this->roiClass($adSpend > 0 ? $revenue / $adSpend : null),
                    'profit' => $profit,
                    'continuous_loss_7' => $this->hasConsecutiveLosses($days, 7),
                    'continuous_loss_14' => $this->hasConsecutiveLosses($days, 14),
                    'continuous_loss' => $this->hasConsecutiveLosses($days, 7),
                    'days' => $days->values(),
                ];
            })->sortByDesc('profit')->values()
            : collect();

        $teamBands = [];
        if ($displayMode === 'team') {
            $departmentBands = [];
            foreach ($rows as $index => $row) {
                $departmentKey = (string) ($row['department_id'] ?? 0).'|'.(string) ($row['department'] ?? '');
                if (! array_key_exists($departmentKey, $departmentBands)) {
                    $departmentBands[$departmentKey] = count($departmentBands) % 2;
                }
                $teamBands[$index] = $departmentBands[$departmentKey];
            }
        }

        $summaryRevenue = (float) $rows->sum('revenue');
        $summarySpend = (float) $rows->sum('ad_spend');
        $summaryMiscRmb = (float) $rows->sum('misc_fee_rmb');
        $summaryMiscUsd = (float) $rows->sum('misc_fee_usd');
        $summaryCost = (float) $rows->sum('total_cost_usd');
        $summaryTimezoneMissing = $isTimezoneRoiMode && $rows->contains('roi_timezone_missing', true);
        $summaryRoi = ! $summaryTimezoneMissing && $summarySpend > 0 ? $summaryRevenue / $summarySpend : null;
        return [
            'rows' => $rows, 'personalRows' => $personalRows, 'personalSummaryRows' => $personalSummaryRows, 'isPersonalMode' => $isPersonalMode,
            'isDepartmentMode' => $isDepartmentMode, 'departmentSummaryRows' => $departmentSummaryRows,
            'personalSummary' => ['profit' => (float) $personalSummaryRows->sum('profit'),
                'service_fee' => $personalSummaryRows->sum('service_fee'),
                'store_fee' => $personalSummaryRows->sum('store_fee'),
                'profit_rmb' => $personalSummaryRows->sum('profit_rmb'),
                'continuous_loss_people' => $personalSummaryRows->where('continuous_loss', true)->count(),
                'continuous_loss_7_people' => $personalSummaryRows->where('continuous_loss_7', true)->count(),
                'continuous_loss_14_people' => $personalSummaryRows->where('continuous_loss_14', true)->count()],
            'isDashboard' => $isDashboard, 'teamBands' => $teamBands, 'timezoneOptions' => $timezones,
            'fashionReportIndexRoute' => $isDashboard
                ? 'operation-dashboard.fashion-operation-reports.index'
                : 'assistant.fashion-operation-reports.index',
            'reportProject' => $project,
            'reportProjectLabel' => OperationProjectCatalog::shortName($projectCode),
            'generalFormula' => $generalFormula,
            'departmentOptions' => $departmentOptions,
            'operatorOptions' => $operatorOptions,
            'operatorOptionsDetailed' => $operatorOptionsDetailed,
            'filters' => [...$validated, 'date_range' => $dateRange, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'timezone' => $timezone,
                'exclude_resigned' => $excludeResigned, 'personal_range' => $personalRangeMode, 'profit_coefficient' => $profitCoefficient,
                'department_ids' => $selectedDepartmentIds, 'sort_by' => $sortBy, 'sort_order' => $sortOrder, 'display_mode' => $selectedDataMode],
            'isTimezoneRoiMode' => $isTimezoneRoiMode,
            'timezoneDecisions' => $isTimezoneRoiMode ? $timezoneDecisions : [],
            'summary' => ['people' => $rows->count(), 'stores' => $rows->sum(fn ($row) => count($row['stores'])),
                'service_fee' => $rows->sum('service_fee'), 'store_fee' => $rows->sum('store_fee'), 'profit_rmb' => $rows->sum('profit_rmb'),
                'orders' => $rows->sum('order_count'), 'revenue' => $summaryRevenue, 'ad_spend' => $summarySpend,
                'misc_fee_rmb' => $summaryMiscRmb, 'misc_fee_usd' => $summaryMiscUsd, 'total_cost_usd' => $summaryCost,
                'aov' => $rows->sum('order_count') > 0 ? $summaryRevenue / $rows->sum('order_count') : null,
                'roi' => $summaryRoi, 'roi_class' => $this->roiClass($summaryRoi)],
        ];
    }

    private function miscFeeOperator(AdminUser $user, string $projectCode, int $operatorId): AdminUser
    {
        abort_unless(OperationProjectCatalog::supportsMiscFeeRmb($projectCode), 422);
        $operator = AdminUser::query()->with('departments')->whereKey($operatorId)
            ->whereHas('departments', fn ($query) => $query->whereIn('admin_roles.id', OperationProjectCatalog::departmentIds($projectCode)))
            ->firstOrFail();
        if (! $user->isAdministrator()) {
            $visibleIds = collect($this->storeOwners->visibleOperationDepartmentIds($user))->map(fn ($id): int => (int) $id);
            abort_unless($operator->departments->pluck('id')->map(fn ($id): int => (int) $id)->intersect($visibleIds)->isNotEmpty(), 403);
        }

        return $operator;
    }

    private function roiClass(?float $roi): string
    {
        if ($roi === null) return '';
        if ($roi > 1.8) return 'roi-excellent';
        if ($roi >= 1.6) return 'roi-good';
        if ($roi >= 1.4) return 'roi-warning';
        if ($roi >= 1.2) return 'roi-poor';
        return 'roi-danger';
    }

    /** @param array<string, bool> $validTimezones
     *  @param array<string, string> $accountTimezones
     *  @return array{timezone:?string,account_number:?string,missing:bool}
     */
    private function advertisingTimezoneDecision(?FashionAdvertisingReport $report, array $validTimezones, array $accountTimezones, int $operatorUserId): array
    {
        if (! $report) {
            return ['timezone' => null, 'account_number' => null, 'missing' => false];
        }
        $entry = $report->adSpendEntries
            ->filter(fn ($item): bool => (float) $item->actual_spend_usd > 0)
            ->sort(function ($left, $right): int {
                $spend = (float) $right->actual_spend_usd <=> (float) $left->actual_spend_usd;

                return $spend !== 0 ? $spend : strcmp(trim((string) $left->account_number), trim((string) $right->account_number));
            })->first();
        if (! $entry) {
            return ['timezone' => null, 'account_number' => null, 'missing' => false];
        }
        $accountNumber = trim((string) $entry->account_number);
        $accountKey = $operatorUserId.'|'.mb_strtolower($accountNumber);
        $accountTimezone = trim((string) ($accountTimezones[$accountKey] ?? $entry->timezone ?? ''));
        $timezone = isset($validTimezones[$accountTimezone]) ? $accountTimezone : null;

        return ['timezone' => $timezone, 'account_number' => $accountNumber ?: null, 'missing' => $timezone === null];
    }

    private function timezoneOptions(): array
    {
        $options = [];
        for ($offset = -12; $offset <= 14; $offset++) {
            $value = sprintf('%s%02d:00', $offset < 0 ? '-' : '+', abs($offset));
            $options[$value] = 'UTC'.($offset >= 0 ? '+' : '').$offset.($value === OperationProjectCatalog::DEFAULT_REPORT_TIMEZONE ? '（默认）' : ($offset === 8 ? '（北京时间）' : ''));
        }

        return $options;
    }

    private function timezoneOffsetMinutes(string $timezone): int
    {
        $sign = str_starts_with($timezone, '-') ? -1 : 1;
        [$hours, $minutes] = array_map('intval', explode(':', ltrim($timezone, '+-')));

        return $sign * ($hours * 60 + $minutes);
    }

    /** @param \Illuminate\Support\Collection<int, array<string, mixed>> $days */
    private function hasConsecutiveLosses(\Illuminate\Support\Collection $days, int $requiredDays): bool
    {
        $streak = 0;
        foreach ($days as $day) {
            $streak = ($day['profit_status'] ?? null) === 'loss' ? $streak + 1 : 0;
            if ($streak >= $requiredDays) return true;
        }

        return false;
    }
}
