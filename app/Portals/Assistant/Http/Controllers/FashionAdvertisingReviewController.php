<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Services\AdvertisingStoreProject;
use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\Department;
use App\Models\FashionAdvertisingReport;
use App\Models\FashionLogisticsOrder;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AdvertisingAccountDefaultsService;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\AssistantStoreOwnerService;
use App\Portals\Fashion\FashionAdvertisingReportBulkImportService;
use App\Portals\Fashion\OperationProjectCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class FashionAdvertisingReviewController extends Controller
{
    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly AssistantPortalAuthorizationService $authorization,
        private readonly AssistantStoreOwnerService $storeOwners,
        private readonly FashionAdvertisingReportBulkImportService $bulkImporter,
    ) {}

    public function importTemplate(Request $request): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;

        $project = $this->reviewProject($request);

        return $this->bulkImporter->templateResponse($this->importableOperators($context['user'], $project));
    }

    public function import(Request $request): RedirectResponse|JsonResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) abort($context->getStatusCode());
        $request->validate([
            'project_code' => ['required', Rule::in(array_keys(OperationProjectCatalog::all()))],
            'import_file' => ['required', 'file', 'max:102400'],
        ], [
            'import_file.required' => '请选择需要导入的 Excel 文件。',
            'import_file.uploaded' => '文件上传失败，文件可能超过服务器允许的大小。',
            'import_file.file' => '上传的内容不是有效文件。',
            'import_file.max' => '导入文件不能超过 100MB。',
        ]);
        $project = $this->reviewProject($request);
        try {
            $result = $this->bulkImporter->import(
                $request->file('import_file'),
                $this->importableOperators($context['user'], $project),
                $context['user'],
                $project,
            );
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['import_file' => $exception->getMessage()]);
        }
        $message = '成功导入 '.$result['imported_count'].' 条广告数据，生成 '.$result['report_count'].' 份审核通过记录';
        if ($result['overwritten_count'] > 0) $message .= '，覆盖 '.$result['overwritten_count'].' 份原记录';
        $message .= '。';
        if ($request->expectsJson()) {
            return response()->json($result + ['ok' => true, 'message' => $message, 'redirect_url' => route('assistant.fashion-advertising-reviews.index', ['project_code' => $project['code']])]);
        }

        return redirect()->route('assistant.fashion-advertising-reviews.index', ['project_code' => $project['code']])->with('success', $message);
    }

    public function export(Request $request): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $selection = $request->validate([
            'report_ids' => ['sometimes', 'required', 'array', 'max:100'],
            'report_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);
        $visibleDepartmentIds = $this->visibleDepartmentIds($context['user']);
        $project = $this->reviewProject($request);

        $status = in_array($request->input('status'), ['pending', 'approved', 'rejected', 'deleted'], true) ? (string) $request->input('status') : '';
        $from = $this->date($request->input('from'));
        $to = $this->date($request->input('to'));
        $projectDepartmentIds = $this->projectDepartmentIds($project['code'], $visibleDepartmentIds);
        $departmentIds = $this->selectedDepartmentIds($request, $projectDepartmentIds);
        $submitterId = max(0, (int) $request->input('submitter_id'));
        $media = trim((string) $request->input('media'));
        $accountNumber = trim((string) $request->input('account_number'));

        $reports = FashionAdvertisingReport::withTrashed()->with(['adSpendEntries', 'submitter.departments'])
            ->when(isset($selection['report_ids']), fn ($query) => $query->whereKey($selection['report_ids']))
            ->where('project_code', $project['code'])
            ->when($visibleDepartmentIds !== null, fn ($query) => $visibleDepartmentIds === []
                ? $query->whereRaw('1 = 0')
                : $query->whereHas('submitter.departments', fn ($departments) => $departments->whereIn('admin_roles.id', $visibleDepartmentIds)))
            ->when($status === 'deleted', fn ($query) => $query->onlyTrashed())
            ->when(in_array($status, ['pending', 'approved', 'rejected'], true), fn ($query) => $query->whereNull('deleted_at')->where('status', $status))
            ->when($from, fn ($query) => $query->whereDate('report_date', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('report_date', '<=', $to))
            ->when($departmentIds !== null, fn ($query) => $query->whereHas('submitter.departments', fn ($departments) => $departments->whereKey($departmentIds)))
            ->when($submitterId > 0, fn ($query) => $query->where('submitter_id', $submitterId))
            ->when($media !== '', fn ($query) => $query->whereHas('adSpendEntries', fn ($entryQuery) => $entryQuery->where('media', 'like', '%'.$media.'%')))
            ->when($accountNumber !== '', fn ($query) => $query->whereHas('adSpendEntries', fn ($entryQuery) => $entryQuery->where('account_number', 'like', '%'.$accountNumber.'%')))
            ->orderByDesc('report_date')->orderByDesc('id')->get();

        return $this->bulkImporter->exportResponse($reports);
    }

    public function index(Request $request): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }
        $visibleDepartmentIds = $this->visibleDepartmentIds($context['user']);
        $project = $this->reviewProject($request);

        $projectDepartmentIds = $this->projectDepartmentIds($project['code'], $visibleDepartmentIds);
        $departmentIds = $this->selectedDepartmentIds($request, $projectDepartmentIds);
        $filters = [
            'status' => in_array($request->input('status'), ['pending', 'approved', 'rejected', 'deleted'], true) ? (string) $request->input('status') : '',
            'from' => $this->date($request->input('from')),
            'to' => $this->date($request->input('to')),
            'department_ids' => $departmentIds ?? [],
            'submitter_id' => max(0, (int) $request->input('submitter_id')),
            'media' => trim((string) $request->input('media')),
            'account_number' => trim((string) $request->input('account_number')),
            'per_page' => in_array((int) $request->input('per_page'), [20, 50, 100], true) ? (int) $request->input('per_page') : 20,
        ];

        $reportSubmitterIds = FashionAdvertisingReport::withTrashed()
            ->where('project_code', $project['code'])
            ->when($visibleDepartmentIds !== null, fn ($query) => $visibleDepartmentIds === []
                ? $query->whereRaw('1 = 0')
                : $query->whereHas('submitter.departments', fn ($departments) => $departments->whereIn('admin_roles.id', $visibleDepartmentIds)))
            ->whereNotNull('submitter_id')
            ->distinct()
            ->pluck('submitter_id');
        $submitters = AdminUser::query()
            ->whereIn('id', $reportSubmitterIds)
            ->orderBy('name')
            ->get(['id', 'name', 'username']);
        $departments = Department::business()
            ->whereKey($projectDepartmentIds)
            ->whereHas('departmentMembers', fn ($query) => $query->whereIn('admin_users.id', $reportSubmitterIds))
            ->orderBy('sort')
            ->orderBy('name')
            ->get(['id', 'name']);

        $reports = FashionAdvertisingReport::withTrashed()->with(['adSpendEntries', 'submitter.departments'])
            ->where('project_code', $project['code'])
            ->when($visibleDepartmentIds !== null, fn ($query) => $visibleDepartmentIds === []
                ? $query->whereRaw('1 = 0')
                : $query->whereHas('submitter.departments', fn ($departments) => $departments->whereIn('admin_roles.id', $visibleDepartmentIds)))
            ->when($filters['status'] === 'deleted', fn ($query) => $query->onlyTrashed())
            ->when(in_array($filters['status'], ['pending', 'approved', 'rejected'], true), fn ($query) => $query->whereNull('deleted_at')->where('status', $filters['status']))
            ->when($filters['from'], fn ($query) => $query->whereDate('report_date', '>=', $filters['from']))
            ->when($filters['to'], fn ($query) => $query->whereDate('report_date', '<=', $filters['to']))
            ->when($departmentIds !== null, fn ($query) => $query->whereHas('submitter.departments', fn ($departments) => $departments->whereKey($departmentIds)))
            ->when($filters['submitter_id'] > 0, fn ($query) => $query->where('submitter_id', $filters['submitter_id']))
            ->when($filters['media'] !== '', fn ($query) => $query->whereHas('adSpendEntries', fn ($entryQuery) => $entryQuery
                ->where('media', 'like', '%'.$filters['media'].'%')))
            ->when($filters['account_number'] !== '', fn ($query) => $query->whereHas('adSpendEntries', fn ($entryQuery) => $entryQuery
                ->where('account_number', 'like', '%'.$filters['account_number'].'%')))
            ->orderByDesc('report_date')->orderByDesc('id')->paginate($filters['per_page'])->withQueryString();

        $reports->setCollection($reports->getCollection()->map(function (FashionAdvertisingReport $report) use ($project, $projectDepartmentIds): FashionAdvertisingReport {
            $report->setAttribute('review_team_names', $report->submitter?->departments
                ?->whereIn('id', $projectDepartmentIds)
                ->pluck('name')->filter()->unique()->implode('、') ?: '—');
            $this->loadPerformanceMetrics($report, $project);

            return $report;
        }));

        $context['portal']->loadMissing('menus');

        return view('portals.assistant.fashion-advertising-reviews.index', [
            ...$context,
            'reviewStores' => AdvertisingStoreProject::reviewDetails($reports),
            'reports' => $reports,
            'filters' => $filters,
            'departments' => $departments,
            'invalidDepartmentFilter' => $departmentIds === [],
            'submitters' => $submitters,
            'reviewProject' => $project,
            'pendingCount' => FashionAdvertisingReport::query()
                ->where('project_code', $project['code'])
                ->when($visibleDepartmentIds !== null, fn ($query) => $visibleDepartmentIds === []
                    ? $query->whereRaw('1 = 0')
                    : $query->whereHas('submitter.departments', fn ($departments) => $departments->whereIn('admin_roles.id', $visibleDepartmentIds)))
                ->where('status', FashionAdvertisingReport::STATUS_PENDING)->count(),
        ]);
    }

    public function review(Request $request, FashionAdvertisingReport $report): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            abort(403);
        }
        $this->assertReportVisible($report, $context['user']);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'review_reason' => ['nullable', 'string', 'max:1000', Rule::requiredIf($request->input('decision') === 'rejected')],
        ], ['review_reason.required' => '审核不通过时请填写原因。']);

        $report->forceFill([
            'status' => $data['decision'],
            'reviewed_by' => $context['user']->getKey(),
            'reviewer_name' => $context['user']->name,
            'reviewed_at' => now(),
            'review_reason' => $data['decision'] === 'rejected' ? trim((string) $data['review_reason']) : null,
        ])->save();

        return redirect()->route('assistant.fashion-advertising-reviews.index', ['project_code' => $report->project_code])
            ->with('success', $data['decision'] === 'approved' ? '报表已审核通过。' : '报表已审核不通过。');
    }

    public function show(Request $request, FashionAdvertisingReport $report): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }
        $this->assertReportVisible($report, $context['user']);
        $report->load(['adSpendEntries', 'submitter.departments']);
        $this->loadPerformanceMetrics($report, OperationProjectCatalog::get((string) $report->project_code));
        $context['portal']->loadMissing('menus');

        return view('portals.assistant.fashion-advertising-reviews.show', [
            ...$context,
            'report' => $report,
            'reviewStores' => AdvertisingStoreProject::reviewDetails([$report]),
        ]);
    }

    private function accountDefaults(FashionAdvertisingReport $report): array
    {
        $department = $report->submitter ? $this->storeOwners->boundBusinessDepartmentForUser($report->submitter) : null;
        $ids = $department ? $this->storeOwners->assistantDepartmentIdsForOperationDepartment((int) $department->id) : [];

        return app(AdvertisingAccountDefaultsService::class)->forDepartments($ids);
    }

    public function edit(Request $request, FashionAdvertisingReport $report): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $this->assertReportVisible($report, $context['user']);
        abort_unless($report->status === FashionAdvertisingReport::STATUS_APPROVED, 422, '只有审核通过的报表可以重新编辑广告信息。');
        $report->load(['adSpendEntries', 'submitter.departments']);

        return view('portals.assistant.fashion-advertising-reviews.edit', [
            ...$context,
            'report' => $report,
            'operatorStores' => AdvertisingStoreProject::options((int) $report->submitter_id, $report->project_code),
            'advertisingAccountDefaults' => $this->accountDefaults($report),
            'timezoneOptions' => $this->advertisingTimezoneOptions(),
        ]);
    }

    public function update(Request $request, FashionAdvertisingReport $report): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) abort(403);
        $this->assertReportVisible($report, $context['user']);
        abort_unless($report->status === FashionAdvertisingReport::STATUS_APPROVED, 422, '只有审核通过的报表可以重新编辑广告信息。');
        $report->load('adSpendEntries');
        $entryIds = $report->adSpendEntries->modelKeys();
        $accounts = $this->accountDefaults($report);
        app(AdvertisingAccountDefaultsService::class)->applyToRequest($request, 'entries', $accounts);
        $data = $request->validate([
            'entries' => ['required', 'array', 'min:1', 'max:50'],
            'entries.*.id' => ['required', 'integer', Rule::in($entryIds)],
            'entries.*.agency' => ['required', 'string', 'max:100'],
            'entries.*.media' => ['required', 'string', 'max:100'],
            'entries.*.account_name' => ['required', 'string', 'max:191'],
            'entries.*.account_number' => ['required', 'string', 'max:191', app(AdvertisingAccountDefaultsService::class)->numberRule($accounts)],
            'entries.*.assistant_domain_store_id' => ['nullable', 'integer'],
            'entries.*.timezone' => ['required', Rule::in(array_keys($this->advertisingTimezoneOptions()))],
            'entries.*.book_spend_usd' => ['required', 'numeric', 'min:0'],
            'entries.*.settlement_coefficient' => ['required', 'numeric', 'min:0'],
            'entries.*.screenshot' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'deleted_entry_ids' => ['nullable', 'array'],
            'deleted_entry_ids.*' => ['integer', 'distinct', Rule::in($entryIds)],
        ]);

        $submittedEntryIds = collect($data['entries'])->pluck('id')->map(static fn ($id): int => (int) $id);
        $deletedEntryIds = collect($data['deleted_entry_ids'] ?? [])->map(static fn ($id): int => (int) $id);
        if ($submittedEntryIds->intersect($deletedEntryIds)->isNotEmpty()
            || $submittedEntryIds->merge($deletedEntryIds)->unique()->sort()->values()->all() !== collect($entryIds)->sort()->values()->all()) {
            throw ValidationException::withMessages(['entries' => '广告记录发生变化，请刷新页面后重新操作。']);
        }
        if ($submittedEntryIds->isEmpty()) {
            throw ValidationException::withMessages(['entries' => '至少需要保留一条广告记录。']);
        }

        $data['entries'] = AdvertisingStoreProject::validateRows(
            $data['entries'], (int) $report->submitter_id, $report->project_code, 'entries', $report->adSpendEntries->keyBy('id')
        );
        $deletedScreenshotPaths = [];
        DB::connection($report->getConnectionName())->transaction(function () use ($request, $report, $data, $context, $deletedEntryIds, &$deletedScreenshotPaths, $accounts): void {
            foreach ($data['entries'] as $index => $row) {
                $entry = $report->adSpendEntries->firstWhere('id', (int) $row['id']);
                abort_unless($entry, 422);
                $bookSpend = round((float) $row['book_spend_usd'], 2);
                $coefficient = round((float) $row['settlement_coefficient'], 4);
                $values = [
                    'agency' => trim((string) $row['agency']),
                    'media' => trim((string) $row['media']),
                    'account_name' => trim((string) $row['account_name']),
                    'account_number' => trim((string) $row['account_number']),
                    'assistant_domain_store_id' => $row['assistant_domain_store_id'],
                    'store_domain' => $row['store_domain'],
                    'timezone' => (string) $row['timezone'],
                    'book_spend_usd' => $bookSpend,
                    'settlement_coefficient' => $coefficient,
                    'actual_spend_usd' => round($bookSpend * (1 + $coefficient), 2),
                ];
                if ($file = $request->file('entries.'.$index.'.screenshot')) {
                    $values['screenshot_path'] = $file->storeAs('fashion-advertising/'.now()->format('Ym'), Str::uuid().'.'.$file->extension(), 'local');
                }
                $entry->update($values);
                app(AdvertisingAccountDefaultsService::class)->fillMissingTimezone($accounts[$values['account_number']] ?? null, $values['timezone']);
            }
            foreach ($report->adSpendEntries->whereIn('id', $deletedEntryIds) as $entry) {
                if ($entry->screenshot_path) {
                    $deletedScreenshotPaths[] = $entry->screenshot_path;
                }
                $entry->delete();
            }
            $spend = round((float) $report->adSpendEntries()->sum('actual_spend_usd'), 2);
            $report->update([
                'total_ad_spend_usd' => $spend,
                'roi' => $spend > 0 ? round((float) $report->total_revenue_usd / $spend, 4) : 0,
                'status' => FashionAdvertisingReport::STATUS_APPROVED,
                'reviewed_by' => $context['user']->getKey(),
                'reviewer_name' => $context['user']->name ?: $context['user']->username,
                'reviewed_at' => now(),
                'review_reason' => null,
            ]);
        });
        foreach ($deletedScreenshotPaths as $path) {
            Storage::disk('local')->delete($path);
        }

        return redirect()->route('assistant.fashion-advertising-reviews.show', $report)
            ->with('success', '广告信息已修改，报表保持审核通过状态。');
    }

    public function bulkReview(Request $request): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            abort(403);
        }
        $data = $request->validate([
            'report_ids' => ['required', 'array', 'min:1'],
            'report_ids.*' => ['integer'],
            'project_code' => ['required', Rule::in(array_keys(OperationProjectCatalog::all()))],
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'review_reason' => ['nullable', 'string', 'max:1000', Rule::requiredIf($request->input('decision') === 'rejected')],
        ], ['report_ids.required' => '请至少选择一条待审核报表。', 'review_reason.required' => '批量审核不通过时请填写原因。']);

        $visibleDepartmentIds = $this->visibleDepartmentIds($context['user']);
        $reports = FashionAdvertisingReport::query()->whereIn('id', $data['report_ids'])
            ->where('project_code', $data['project_code'])
            ->when($visibleDepartmentIds !== null, fn ($query) => $visibleDepartmentIds === []
                ? $query->whereRaw('1 = 0')
                : $query->whereHas('submitter.departments', fn ($departments) => $departments->whereIn('admin_roles.id', $visibleDepartmentIds)))
            ->where('status', FashionAdvertisingReport::STATUS_PENDING)->get();
        abort_if($reports->isEmpty(), 422, '所选记录中没有可审核的待审核报表。');
        foreach ($reports as $report) {
            $report->forceFill([
                'status' => $data['decision'],
                'reviewed_by' => $context['user']->getKey(),
                'reviewer_name' => $context['user']->name ?: $context['user']->username,
                'reviewed_at' => now(),
                'review_reason' => $data['decision'] === 'rejected' ? trim((string) $data['review_reason']) : null,
            ])->save();
        }

        return back()->with('success', '已批量处理 '.$reports->count().' 份服装广告费报表。');
    }

    public function destroy(Request $request, FashionAdvertisingReport $report): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            abort(403);
        }
        $this->assertReportVisible($report, $context['user']);

        $report->forceFill([
            'deleted_by' => $context['user']->getKey(),
            'deleter_name' => $context['user']->name ?: $context['user']->username,
        ])->save();
        $report->delete();

        return back()->with('success', '广告费提报已删除，服装运营人员可以重新填写；原记录仍可通过“已删除”状态查看。');
    }

    public function screenshot(Request $request, string $type, int $entry): BinaryFileResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            abort(403);
        }
        $relation = $type === 'performance' ? 'performanceEntries' : ($type === 'advertising' ? 'adSpendEntries' : null);
        abort_unless($relation, 404);
        $report = FashionAdvertisingReport::withTrashed()->whereHas($relation, fn ($query) => $query->whereKey($entry))->firstOrFail();
        $this->assertReportVisible($report, $context['user']);
        $item = $report->{$relation}()->whereKey($entry)->firstOrFail();
        abort_unless($item->screenshot_path && Storage::disk('local')->exists($item->screenshot_path), 404);

        return response()->file(Storage::disk('local')->path($item->screenshot_path), [
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    private function context(Request $request): array|Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        $this->authorization->assertAssistantPortal($context['portal']);

        return $context;
    }

    private function date(mixed $value): string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
    }

    /** @return array<string,string> */
    private function advertisingTimezoneOptions(): array
    {
        $options = [];
        for ($offset = -12; $offset <= 14; $offset++) {
            $value = sprintf('%s%02d:00', $offset < 0 ? '-' : '+', abs($offset));
            $options[$value] = 'UTC'.($offset >= 0 ? '+' : '').$offset;
            if ($offset === 5) $options['+05:30'] = 'UTC+5:30';
        }

        return $options;
    }

    /** @return array{code:string,name:string,route:string,path:string,departments:list<string>,store_projects:list<string>} */
    private function reviewProject(Request $request): array
    {
        $code = trim((string) $request->input('project_code', 'fuzhuang'));

        return OperationProjectCatalog::get(array_key_exists($code, OperationProjectCatalog::all()) ? $code : 'fuzhuang');
    }

    /** @param array{code:string,name:string,route:string,path:string,departments:list<string>,store_projects:list<string>} $project */
    private function importableOperators(AdminUser $user, array $project)
    {
        $ownerIds = AssistantDomainStore::query()->whereNotNull('owner_user_id')
            ->whereRaw("LOWER(TRIM(site_builder)) IN ('xshoppy','xshopy','shopline')")
            ->whereIn(DB::raw('TRIM(project)'), OperationProjectCatalog::storeProjectNames($project))
            ->distinct()->pluck('owner_user_id');
        $query = AdminUser::query()->whereIn('id', $ownerIds);
        if (! $user->isAdministrator()) {
            $departmentIds = $this->storeOwners->visibleOperationDepartmentIds($user);
            if ($departmentIds === []) return collect();
            $query->whereHas('departments', fn ($departmentQuery) => $departmentQuery->whereIn('admin_roles.id', $departmentIds));
        }

        return $query->orderBy('name')->get(['id', 'name', 'username']);
    }

    /** @return list<int>|null null means unrestricted administrator access. */
    private function visibleDepartmentIds(AdminUser $user): ?array
    {
        return $user->isAdministrator() ? null : $this->storeOwners->visibleOperationDepartmentIds($user);
    }

    /** @return list<int> */
    private function projectDepartmentIds(string $code, ?array $visibleIds): array
    {
        $ids = OperationProjectCatalog::departmentIds($code);

        return ($visibleIds === null ? $ids : $ids->intersect($visibleIds))->values()->all();
    }

    /** null 表示未筛选，空数组表示已选部门均无效，不能回退为全部。 */
    private function selectedDepartmentIds(Request $request, array $allowedIds): ?array
    {
        $requested = collect($request->input('department_ids', []))
            ->push($request->input('department_id'))
            ->reject(fn ($id) => $id === null || $id === '');

        if ($requested->isEmpty()) {
            return null;
        }

        return $requested->filter(fn ($id) => is_scalar($id) && ctype_digit((string) $id))
            ->map(fn ($id) => (int) $id)->intersect($allowedIds)->unique()->values()->all();
    }

    private function assertReportVisible(FashionAdvertisingReport $report, AdminUser $user): void
    {
        $departmentIds = $this->visibleDepartmentIds($user);
        if ($departmentIds === null) return;

        abort_unless($departmentIds !== [] && $report->submitter()
            ->whereHas('departments', fn ($departments) => $departments->whereIn('admin_roles.id', $departmentIds))
            ->exists(), 403);
    }

    /** @param array{code:string,name:string,route:string,path:string,departments:list<string>,store_projects:list<string>} $project */
    private function loadPerformanceMetrics(FashionAdvertisingReport $report, array $project): void
    {
        $report->loadMissing('adSpendEntries');
        $timezoneEntry = $report->adSpendEntries
            ->filter(fn ($entry): bool => preg_match('/^[+-](?:0\d|1[0-4]):[0-5]\d$/', trim((string) $entry->timezone)) === 1)
            ->sortByDesc(fn ($entry): float => (float) $entry->actual_spend_usd)
            ->first();
        $performanceTimezone = trim((string) ($timezoneEntry?->timezone ?: '-08:00'));
        $submitterNames = collect([$report->submitter?->name, $report->submitter?->username])
            ->filter()->map(fn ($name) => mb_strtolower(trim((string) $name)))->unique()->values();
        $cacheKey = 'assistant:fashion-review-metrics:'.sha1(implode('|', [
            (string) $report->submitter_id,
            (string) $project['code'],
            $report->report_date->format('Y-m-d'),
            $submitterNames->implode(','),
            $performanceTimezone,
        ]));
        $platformRows = Cache::remember($cacheKey, now()->addMinute(), function () use ($report, $project, $submitterNames, $performanceTimezone) {
            $storeIds = AssistantDomainStore::query()
                ->where(function ($owner) use ($report, $submitterNames): void {
                    $owner->where('owner_user_id', $report->submitter_id);
                    if ($submitterNames->isNotEmpty()) {
                        $owner->orWhereIn(DB::raw('LOWER(TRIM(user_name))'), $submitterNames->all());
                    }
                })->whereRaw("LOWER(TRIM(site_builder)) IN ('xshoppy','xshopy','shopline')")
                ->whereIn(DB::raw('TRIM(project)'), OperationProjectCatalog::storeProjectNames($project))
                ->pluck('id');
            $from = CarbonImmutable::parse($report->report_date->format('Y-m-d').' 00:00:00', $performanceTimezone)
                ->setTimezone('Asia/Shanghai')->format('Y-m-d H:i:s');
            $to = CarbonImmutable::parse($report->report_date->format('Y-m-d').' 23:59:59', $performanceTimezone)
                ->setTimezone('Asia/Shanghai')->format('Y-m-d H:i:s');

            return FashionLogisticsOrder::query()->whereIn('assistant_domain_store_id', $storeIds)
                ->whereIn('source_platform', ['xshoppy', 'shopline'])->whereNotNull('paid_at_utc')->whereBetween('paid_at_utc', [$from, $to])
                ->selectRaw('source_platform, COUNT(*) order_count, COALESCE(SUM(total_amount),0) revenue')->groupBy('source_platform')->get()
                ->map(fn ($metric): array => ['platform' => mb_strtolower((string) $metric->source_platform) === 'shopline' ? 'Shopline' : 'XShoppy', 'orders' => (int) $metric->order_count, 'revenue' => round((float) $metric->revenue, 2)])->values();
        });
        $orders = (int) $platformRows->sum('orders');
        $revenue = round((float) $platformRows->sum('revenue'), 2);
        $spend = (float) $report->total_ad_spend_usd;
        $report->setAttribute('fashion_order_count', $orders);
        $report->setAttribute('fashion_revenue', $revenue);
        $report->setAttribute('fashion_roi', $spend > 0 ? $revenue / $spend : null);
        $report->setAttribute('fashion_platform_rows', $platformRows);
        $report->setAttribute('fashion_performance_timezone', $performanceTimezone);
        $report->setAttribute('fashion_performance_timezone_account', $timezoneEntry?->account_number);
        $report->setAttribute('fashion_performance_timezone_fallback', $timezoneEntry === null);
    }
}
