<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\AssistantDomainStore;
use App\Models\OperationReport;
use App\Models\FashionAdvertisingReport;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\AssistantStoreOwnerService;
use App\Portals\Assistant\LegacyAdvertisingSpendRowsService;
use App\Portals\Fashion\OperationProjectCatalog;
use App\Portals\Logistics\StreamedXlsxWriter;
use App\Portals\Operation\OperationReportMetricsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class AdvertisingSpendSummaryController extends Controller
{
    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly AssistantPortalAuthorizationService $authorization,
        private readonly AssistantStoreOwnerService $assistantStoreOwners,
        private readonly StreamedXlsxWriter $xlsxWriter,
        private readonly LegacyAdvertisingSpendRowsService $legacySpendRows,
    ) {
    }

    public function index(Request $request): Response|View
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) return $context;
        $this->authorization->assertAssistantPortal($context['portal']);
        abort_unless($this->authorization->isAssistantDepartmentMember($context['user']), 403);

        $visibleDepartmentIds = $this->assistantStoreOwners->visibleAdvertisingDepartmentIds($context['user']);
        // 兼容之前收藏的单地区查询链接。
        if (is_string($request->input('region'))) {
            $request->merge(['region' => $request->filled('region') ? [$request->input('region')] : []]);
        }
        $validated = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'department_ids' => ['nullable', 'array'],
            'department_ids.*' => ['integer', 'distinct', Rule::in($visibleDepartmentIds)],
            'agency' => ['nullable', 'string', 'max:100'],
            'media' => ['nullable', 'string', 'max:100'],
            'operator' => ['nullable', 'string', 'max:100'],
            'account_name' => ['nullable', 'string', 'max:150'],
            'account_number' => ['nullable', 'string', 'max:191'],
            'exact_account' => ['nullable', 'boolean'],
            'project' => ['nullable', Rule::in(['shopify', ...array_keys(OperationProjectCatalog::all())])],
            'region' => ['nullable', 'array', 'max:'.count(AssistantDomainStore::REGION_CODES)],
            'region.*' => ['required', 'string', 'distinct', Rule::in(AssistantDomainStore::REGION_CODES)],
            'per_page' => ['nullable', 'integer', 'in:20,50,100'],
        ]);
        $now = Carbon::now(OperationReportMetricsService::REPORT_TIMEZONE);
        $dateFrom = (string) ($validated['date_from'] ?? $now->copy()->subDays(6)->format('Y-m-d'));
        $dateTo = (string) ($validated['date_to'] ?? $now->format('Y-m-d'));
        abort_if($dateFrom > $dateTo, 422, '开始日期不能晚于结束日期。');

        $selectedDepartmentIds = collect($validated['department_ids'] ?? [])
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();
        $queryDepartmentIds = $selectedDepartmentIds->isNotEmpty()
            ? $selectedDepartmentIds->all()
            : $visibleDepartmentIds;
        $departmentOptions = Department::business()
            ->whereIn('id', $visibleDepartmentIds)
            ->orderBy('sort')
            ->orderBy('name')
            ->get(['id', 'name', 'parent_id']);
        $selectedProject = (string) ($validated['project'] ?? '');
        $reports = OperationReport::query()
            ->where('status', OperationReport::STATUS_APPROVED)
            ->whereIn('operation_department_id', $queryDepartmentIds)
            ->whereBetween('report_date', [$dateFrom, $dateTo])
            ->orderBy('report_date')
            ->orderBy('id')
            ->get(['id', 'report_date', 'operator_user_id', 'operator_name', 'advertising_rows']);

        $shopifyRows = $reports->flatMap(function (OperationReport $report): array {
            return collect($report->advertising_rows ?: [])->map(function (array $advertising) use ($report): array {
                $bookSpend = (float) ($advertising['book_spend'] ?? 0);
                $coefficient = (float) ($advertising['settlement_coefficient'] ?? 0);
                $handlingFee = (float) ($advertising['handling_fee'] ?? ($bookSpend * $coefficient));

                return [
                    'project' => 'shopify',
                    'project_label' => 'Shopify订阅项目',
                    'date' => $report->report_date->format('Y-m-d'),
                    'agency' => trim((string) ($advertising['agency'] ?? '')) ?: '未填写代理',
                    'media' => trim((string) ($advertising['media_source'] ?? '')) ?: '其他',
                    'account_name' => trim((string) ($advertising['account_name'] ?? '')),
                    'account_number' => trim((string) ($advertising['account_number'] ?? '')),
                    'timezone' => trim((string) ($advertising['timezone'] ?? '')),
                    'book_spend' => $bookSpend,
                    'settlement_coefficient' => $coefficient,
                    'handling_fee' => $handlingFee,
                    'actual_spend' => (float) ($advertising['actual_spend'] ?? ($bookSpend + $handlingFee)),
                    'screenshot' => trim((string) ($advertising['screenshot'] ?? '')),
                    'report_id' => (int) $report->getKey(),
                    'operator_user_id' => (int) $report->operator_user_id,
                    'operator_name' => trim((string) $report->operator_name) ?: '未填写运营',
                    'entry_id' => null,
                    'assistant_domain_store_id' => (int) ($advertising['assistant_domain_store_id'] ?? 0),
                ];
            })->all();
        })->values();
        $fashionReports = FashionAdvertisingReport::query()
            ->where('status', FashionAdvertisingReport::STATUS_APPROVED)
            ->whereIn('project_code', array_keys(OperationProjectCatalog::all()))
            ->whereBetween('report_date', [$dateFrom, $dateTo])
            ->whereHas('submitter.departments', fn ($query) => $query->whereIn('admin_roles.id', $queryDepartmentIds))
            ->with('adSpendEntries')->get();
        $fashionRows = $fashionReports->flatMap(function (FashionAdvertisingReport $report): array {
            return $report->adSpendEntries->map(function ($entry) use ($report): array {
                $bookSpend = (float) $entry->book_spend_usd;
                $actualSpend = (float) $entry->actual_spend_usd;
                $projectCode = (string) $report->project_code;
                return [
                    'project' => $projectCode,
                    'project_label' => OperationProjectCatalog::shortName($projectCode).'项目',
                    'date' => $report->report_date->format('Y-m-d'),
                    'agency' => trim((string) $entry->agency) ?: '未填写代理',
                    'media' => trim((string) $entry->media) ?: '其他',
                    'account_name' => trim((string) $entry->account_name),
                    'account_number' => trim((string) $entry->account_number),
                    'timezone' => trim((string) $entry->timezone),
                    'book_spend' => $bookSpend,
                    'settlement_coefficient' => (float) $entry->settlement_coefficient,
                    'handling_fee' => max(0, $actualSpend - $bookSpend),
                    'actual_spend' => $actualSpend,
                    'screenshot' => trim((string) $entry->screenshot_path),
                    'report_id' => (int) $report->getKey(),
                    'operator_user_id' => (int) $report->submitter_id,
                    'operator_name' => trim((string) $report->submitter_name) ?: '未填写运营',
                    'entry_id' => (int) $entry->getKey(),
                    'assistant_domain_store_id' => (int) ($entry->assistant_domain_store_id ?? 0),
                ];
            })->all();
        })->values();
        $legacyRows = $this->legacySpendRows->rows($dateFrom, $dateTo, $queryDepartmentIds, $fashionReports);
        $projectOptions = collect()
            ->when($reports->isNotEmpty(), fn ($options) => $options->put('shopify', 'Shopify订阅项目'))
            ->merge($fashionReports->pluck('project_code')->unique()->mapWithKeys(
                fn (string $code): array => [$code => OperationProjectCatalog::shortName($code).'项目']
            ))
            ->sortBy(fn (string $label, string $code): int => (int) array_search($code, ['shopify', 'fuzhuang', 'danbao-general', 'baokuan-fashion', 'baokuan-general'], true))
            ->all();
        if ($legacyRows->isNotEmpty()) {
            $projectOptions['danbao-general'] = OperationProjectCatalog::shortName('danbao-general').'项目';
        }
        $submittedRows = collect()->concat($shopifyRows)->concat($fashionRows)->concat($legacyRows)->values();
        $storeRegions = AssistantDomainStore::query()
            ->whereIn('id', $submittedRows->pluck('assistant_domain_store_id')->filter()->unique())
            ->pluck('region', 'id');
        $submittedRows = $submittedRows->map(static fn (array $row): array => [
            ...$row,
            'region' => (string) ($storeRegions->get((int) ($row['assistant_domain_store_id'] ?? 0)) ?? ''),
        ]);
        $allRows = $submittedRows
            ->when($selectedProject !== '', fn ($rows) => $rows->where('project', $selectedProject))
            ->sortBy([
                ['date', 'desc'],
                ['operator_name', 'asc'],
                ['agency', 'asc'],
                ['media', 'asc'],
                ['account_name', 'asc'],
                ['account_number', 'asc'],
            ])->values();

        $agencyOptions = $allRows->pluck('agency')->filter()->unique()->sort()->values();
        $mediaOptions = $allRows->pluck('media')->filter()->unique()->sort()->values();
        $filters = [
            'agency' => trim((string) ($validated['agency'] ?? '')),
            'media' => trim((string) ($validated['media'] ?? '')),
            'operator' => trim((string) ($validated['operator'] ?? '')),
            'account_name' => trim((string) ($validated['account_name'] ?? '')),
            'account_number' => trim((string) ($validated['account_number'] ?? '')),
            'exact_account' => $request->boolean('exact_account'),
            'project' => $selectedProject,
            'region' => $validated['region'] ?? [],
        ];
        $number = $filters['account_number'];
        $googleId = preg_match('/^(?:[0-9]{10}|[0-9]{3}-[0-9]{3}-[0-9]{4})$/D', $number)
            ? str_replace('-', '', $number) : null;
        $filteredRows = $allRows->filter(function (array $row) use ($filters, $number, $googleId): bool {
            if ($filters['agency'] !== '' && mb_strtolower($row['agency']) !== mb_strtolower($filters['agency'])) return false;
            if ($filters['media'] !== '' && mb_strtolower($row['media']) !== mb_strtolower($filters['media'])) return false;
            if ($filters['operator'] !== '' && mb_stripos($row['operator_name'], $filters['operator']) === false) return false;
            if ($filters['account_name'] !== '' && mb_stripos($row['account_name'], $filters['account_name']) === false) return false;
            if ($number !== '') {
                $stored = $row['account_number'];
                if ($filters['exact_account']) {
                    if ($stored !== $number) return false;
                } elseif (mb_stripos($stored, $number) === false) {
                    // A Google customer ID can appear as either 1234567890 or 123-456-7890.
                    if ($googleId === null || mb_stripos($row['media'], 'google') === false
                        || str_replace('-', '', $stored) !== $googleId) return false;
                }
            }
            if ($filters['region'] && !in_array($row['region'], $filters['region'], true)) return false;

            return true;
        })->values();
        if ($request->boolean('export')) {
            return $this->exportResponse($filteredRows, $dateFrom, $dateTo);
        }
        $page = max(1, (int) $request->query('page', 1));
        $perPage = (int) ($validated['per_page'] ?? 20);
        $rows = new LengthAwarePaginator(
            $filteredRows->forPage($page, $perPage)->values(),
            $filteredRows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('portals.assistant.advertising-spend-summary.index', [
            'portal' => $context['portal']->loadMissing('menus'),
            'user' => $context['user'],
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'rows' => $rows,
            'agencyOptions' => $agencyOptions,
            'mediaOptions' => $mediaOptions,
            'projectOptions' => $projectOptions,
            'regionOptions' => AssistantDomainStore::regionLabels(),
            'departmentOptions' => $departmentOptions,
            'selectedDepartmentIds' => $selectedDepartmentIds->all(),
            'filters' => $filters,
            'totals' => [
                'book_spend' => (float) $filteredRows->sum('book_spend'),
                'handling_fee' => (float) $filteredRows->sum('handling_fee'),
                'actual_spend' => (float) $filteredRows->sum('actual_spend'),
                'report_count' => $filteredRows->map(fn (array $row): string => $row['project'].'|'.$row['report_id'])->unique()->count(),
            ],
        ]);
    }

    private function exportResponse($rows, string $dateFrom, string $dateTo): Response
    {
        $columns = collect([
            ['项目类型', 20], ['日期', 14], ['地区', 16], ['运营名称', 18], ['广告代理', 20], ['广告社媒', 16],
            ['账户名称', 24], ['账户编号', 24], ['时区', 14], ['账面广告费($)', 18], ['结算系数', 14],
            ['手续费($)', 16], ['实际广告费($)', 18],
        ])->map(static fn (array $column): array => ['label' => $column[0], 'width' => $column[1]])->all();

        return $this->xlsxWriter->response(
            "advertising-spend-summary_{$dateFrom}_{$dateTo}.xlsx",
            '广告费汇总',
            $columns,
            static function () use ($rows): iterable {
                $regionLabels = AssistantDomainStore::regionLabels();
                foreach ($rows as $row) {
                    yield [
                        'kind' => 'report',
                        'height' => 22,
                        'cells' => [
                            ['value' => $row['project_label'], 'type' => 'string'],
                            ['value' => $row['date'], 'type' => 'string', 'align' => 'center'],
                            ['value' => $regionLabels[$row['region']] ?? '—', 'type' => 'string'],
                            ['value' => $row['operator_name'], 'type' => 'string'],
                            ['value' => $row['agency'], 'type' => 'string'],
                            ['value' => $row['media'], 'type' => 'string'],
                            ['value' => $row['account_name'], 'type' => 'string'],
                            ['value' => $row['account_number'], 'type' => 'string'],
                            ['value' => $row['timezone'] !== '' ? 'UTC'.$row['timezone'] : '—', 'type' => 'string', 'align' => 'center'],
                            ['value' => (float) $row['book_spend'], 'type' => 'money', 'align' => 'right'],
                            ['value' => (float) $row['settlement_coefficient'], 'type' => 'decimal', 'align' => 'right'],
                            ['value' => (float) $row['handling_fee'], 'type' => 'money', 'align' => 'right'],
                            ['value' => (float) $row['actual_spend'], 'type' => 'money', 'align' => 'right'],
                        ],
                    ];
                }
            },
            showGridlines: false,
            fontName: 'Microsoft YaHei',
        );
    }
}
