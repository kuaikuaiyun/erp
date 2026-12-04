<?php

namespace App\Portals\Operation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AppLovinAccountRiskNote;
use App\Models\AppLovinSpendScreenshot;
use App\Models\OperationReport;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\ProductRequests\ProductRequestAccessService;
use App\Services\DepartmentAuthorizationService;
use App\Services\AppLovinSharedAccountSpendService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AppLovinSpendController extends Controller
{
    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly ProductRequestAccessService $access,
        private readonly DepartmentAuthorizationService $departmentAuthorization,
        private readonly AppLovinSharedAccountSpendService $sharedAccountSpend,
    ) {}

    public function index(Request $request): Response|View
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) return $context;
        $this->access->assertPortal($context['portal'], ProductRequestAccessService::OPERATION_PORTAL_CODE);
        $user = $context['user'];
        if ($request->has('attachment_status')) {
            $request->merge(['attachment_status' => (array) $request->input('attachment_status')]);
        }
        $filters = $request->validate([
            'over_threshold' => ['nullable', 'in:1'],
            'min_spend' => ['nullable', 'numeric', 'min:0'],
            'max_spend' => ['nullable', 'numeric', 'min:0'],
            'risk_status' => ['nullable', 'in:filled,empty'],
            'agency' => ['nullable', 'string', 'max:191'],
            'account_name' => ['nullable', 'string', 'max:150'],
            'account_number' => ['nullable', 'string', 'max:150'],
            'department_id' => ['nullable', 'integer'],
            'operator_id' => ['nullable', 'integer'],
            'attachment_status' => ['nullable', 'array'],
            'attachment_status.*' => ['string', 'distinct', 'in:1,0,unset'],
            'per_page' => ['nullable', 'integer', 'in:20,50,100'],
        ]);
        $reports = $this->reportsFor($user)->orderBy('report_date')->get();

        $accounts = $this->withScreenshots($this->sharedAccountSpend->attachTotals($this->summarize($reports)));
        $agencyOptions = $accounts->pluck('agency')->map(fn ($agency): string => trim((string) $agency))
            ->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
        $agency = trim((string) ($filters['agency'] ?? ''));
        $departmentId = (int) ($filters['department_id'] ?? 0);
        $operatorId = (int) ($filters['operator_id'] ?? 0);
        $departments = $accounts->filter(fn (array $account) => ! empty($account['operation_department_id']))
            ->mapWithKeys(fn (array $account) => [(int) $account['operation_department_id'] => (string) ($account['department'] ?: '未命名部门')])
            ->sort();
        $operators = $accounts->filter(fn (array $account) => ! $departmentId || (int) $account['operation_department_id'] === $departmentId)
            ->mapWithKeys(fn (array $account) => [(int) $account['operator_user_id'] => (string) $account['operator_name']])
            ->sort();
        if ($departmentId) $accounts = $accounts->where('operation_department_id', $departmentId)->values();
        if ($operatorId) $accounts = $accounts->where('operator_user_id', $operatorId)->values();
        if ($agency !== '') $accounts = $accounts->filter(fn (array $account): bool => trim((string) $account['agency']) === $agency)->values();
        if (($filters['over_threshold'] ?? '') === '1') $accounts = $accounts->where('total', '>=', 5000)->values();
        $minSpend = array_key_exists('min_spend', $filters) && $filters['min_spend'] !== null
            ? (float) $filters['min_spend'] : null;
        $maxSpend = array_key_exists('max_spend', $filters) && $filters['max_spend'] !== null
            ? (float) $filters['max_spend'] : null;
        if ($minSpend !== null && $maxSpend !== null && $minSpend > $maxSpend) {
            [$minSpend, $maxSpend] = [$maxSpend, $minSpend];
        }
        if ($minSpend !== null) $accounts = $accounts->where('total', '>=', $minSpend)->values();
        if ($maxSpend !== null) $accounts = $accounts->where('total', '<=', $maxSpend)->values();
        $accountName = trim((string) ($filters['account_name'] ?? ''));
        $accountNumber = trim((string) ($filters['account_number'] ?? ''));
        if ($accountName !== '') $accounts = $accounts->filter(fn (array $account) => mb_stripos((string) $account['account_name'], $accountName) !== false)->values();
        if ($accountNumber !== '') $accounts = $accounts->filter(fn (array $account) => mb_stripos((string) $account['account_number'], $accountNumber) !== false)->values();
        $riskStatus = (string) ($filters['risk_status'] ?? '');
        if ($riskStatus !== '') {
            $accounts = $accounts->filter(fn (array $account): bool => $riskStatus === 'filled'
                ? trim((string) $account['risk_factors']) !== ''
                : trim((string) $account['risk_factors']) === '')->values();
        }
        $attachmentStatuses = array_values($filters['attachment_status'] ?? []);
        if ($attachmentStatuses !== []) $accounts = $accounts->filter(fn (array $account): bool =>
            ($account['is_attached'] === null && in_array('unset', $attachmentStatuses, true))
            || ($account['is_attached'] === true && in_array('1', $attachmentStatuses, true))
            || ($account['is_attached'] === false && in_array('0', $attachmentStatuses, true))
        )->values();
        return view('portals.operation.daily-submissions.applovin-spend', [
            'portal' => $context['portal']->loadMissing('menus'), 'user' => $context['user'],
            'accounts' => $this->paginate($accounts, $request), 'threshold' => 5000, 'overThreshold' => $filters['over_threshold'] ?? '',
            'minSpend' => $minSpend, 'maxSpend' => $maxSpend, 'riskStatus' => $riskStatus, 'agency' => $agency, 'agencyOptions' => $agencyOptions,
            'accountName' => $accountName, 'accountNumber' => $accountNumber,
            'departments' => $departments, 'operators' => $operators,
            'departmentId' => $departmentId, 'operatorId' => $operatorId, 'attachmentStatuses' => $attachmentStatuses,
        ]);
    }

    public function uploadScreenshot(Request $request): RedirectResponse
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) abort($context->getStatusCode());
        $this->access->assertPortal($context['portal'], ProductRequestAccessService::OPERATION_PORTAL_CODE);
        $validated = $request->validate(['account_key' => ['required', 'string', 'size:64'], 'screenshot' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        $user = $context['user'];
        $reports = $this->reportsFor($user, false)->get();
        $account = $this->sharedAccountSpend->attachTotals($this->summarize($reports))->firstWhere('account_key', $validated['account_key']);
        if (! $account || $account['total'] < 5000) throw ValidationException::withMessages(['screenshot' => '同一 AppLovin 账号所有使用人的累计消耗达到 $5,000 后才可以上传礼金图。']);
        $path = $validated['screenshot']->store('applovin-spend-screenshots', 'local');
        $existing = AppLovinSpendScreenshot::query()->where('account_key', $account['account_key'])->first();
        if ($existing && Storage::disk('local')->exists($existing->screenshot_path)) Storage::disk('local')->delete($existing->screenshot_path);
        AppLovinSpendScreenshot::query()->updateOrCreate(['account_key' => $account['account_key']], [
            'operator_user_id'=>$account['operator_user_id'],'operation_department_id'=>$account['operation_department_id'],'agency'=>$account['agency'],'media'=>$account['media'],
            'account_name'=>$account['account_name'],'account_number'=>$account['account_number'],'screenshot_path'=>$path,'uploaded_by'=>$user->getKey(),
        ]);
        return back()->with('success', '账户消耗图片已上传。');
    }

    public function saveRiskNote(Request $request): RedirectResponse
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) abort($context->getStatusCode());
        $this->access->assertPortal($context['portal'], ProductRequestAccessService::OPERATION_PORTAL_CODE);
        $validated = $request->validate([
            'account_key' => ['required', 'string', 'size:64'],
            'risk_factors' => ['nullable', 'string', 'max:1000'],
        ]);
        $account = $this->summarize($this->reportsFor($context['user'], false)->get())
            ->firstWhere('account_key', $validated['account_key']);
        abort_unless($account, 403);
        $number = AppLovinAccountRiskNote::normalizeAccountNumber((string) $account['account_number']);
        abort_if($number === '', 422, '账号编号为空，无法保存账户限额/风控等因素。');
        $content = trim((string) ($validated['risk_factors'] ?? ''));
        if ($content === '') {
            $note = AppLovinAccountRiskNote::query()->where('account_number', $number)->first();
            if ($note) {
                $note->risk_factors = null;
                $note->updated_by = $context['user']->getKey();
                if ($note->closed_at || $note->gift_granted_at || trim((string) $note->account_status_note) !== '' || $note->is_attached !== null) {
                    $note->save();
                } else {
                    $note->delete();
                }
            }
        } else {
            AppLovinAccountRiskNote::query()->updateOrCreate(['account_number' => $number], [
                'risk_factors' => $content, 'updated_by' => $context['user']->getKey(),
            ]);
        }

        return back()->with('success', '账户限额/风控等因素已保存。');
    }

    public function saveAttachmentStatus(Request $request): RedirectResponse
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) abort($context->getStatusCode());
        $this->access->assertPortal($context['portal'], ProductRequestAccessService::OPERATION_PORTAL_CODE);
        $validated = $request->validate(['account_key' => ['required', 'string', 'size:64'], 'is_attached' => ['nullable', 'boolean']]);
        $account = $this->summarize($this->reportsFor($context['user'], false)->get())->firstWhere('account_key', $validated['account_key']);
        abort_unless($account, 403);
        $number = AppLovinAccountRiskNote::normalizeAccountNumber((string) $account['account_number']);
        abort_if($number === '', 422, '账号编号为空，无法保存是否挂户。');
        AppLovinAccountRiskNote::query()->updateOrCreate(['account_number' => $number], [
            'is_attached' => $request->input('is_attached') === null || $request->input('is_attached') === '' ? null : $request->boolean('is_attached'),
            'updated_by' => $context['user']->getKey(),
        ]);
        return back()->with('success', '是否挂户已保存。');
    }

    public function pendingCount(Request $request): JsonResponse
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            abort($context->getStatusCode());
        }

        $this->access->assertPortal($context['portal'], ProductRequestAccessService::OPERATION_PORTAL_CODE);
        $user = $context['user'];
        $reports = $this->reportsFor($user)->get();
        $accounts = $this->withScreenshots(
            $this->sharedAccountSpend->attachTotals($this->summarize($reports))
        )->where('total', '>=', 5000)->values();

        return response()->json([
            'count' => $accounts->whereNull('uploaded_screenshot')->count(),
        ]);
    }

    public function screenshot(Request $request, AppLovinSpendScreenshot $screenshot): BinaryFileResponse
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) abort($context->getStatusCode());
        $this->access->assertPortal($context['portal'], ProductRequestAccessService::OPERATION_PORTAL_CODE);
        $user=$context['user'];
        abort_unless(
            $this->canViewOperator($user, (int) $screenshot->operator_user_id)
                || $this->userUsesAccount($user, (string) $screenshot->account_number),
            403
        );
        abort_unless(Storage::disk('local')->exists($screenshot->screenshot_path),404);
        return response()->file(Storage::disk('local')->path($screenshot->screenshot_path));
    }

    private function summarize($reports)
    {
        return $reports->flatMap(fn (OperationReport $report) => collect($report->advertising_rows ?: [])
            ->filter(fn (array $row) => mb_strtolower(trim((string) ($row['media_source'] ?? ''))) === 'applovin')
            ->map(fn (array $row) => [...$row, 'report_id' => $report->getKey(), 'date' => $report->report_date->format('Y-m-d'), 'operator_user_id' => (int)$report->operator_user_id, 'operation_department_id' => $report->operation_department_id, 'operator_name' => $report->operator_name, 'department' => $report->operation_department_name]))
            ->groupBy(fn (array $row) => implode('|', [(int)($row['operator_user_id']??0), mb_strtolower(trim((string)($row['agency']??''))), trim((string)($row['account_number']??''))]))
            ->map(function ($rows): array {
                $first = $rows->first();
                $agency=(string)($first['agency']??''); $media=(string)($first['media_source']??''); $number=trim((string)($first['account_number']??''));
                $names=$rows->pluck('account_name')->map(fn($name)=>trim((string)$name))->filter()->values();
                $name=$names->filter(fn($candidate)=>$candidate!==$number&&!ctype_digit($candidate))->last() ?: $names->last() ?: $number;
                $storeDomain = (string) ($rows->pluck('store_domain')->filter()->last() ?: '');
                return ['account_key'=>AppLovinSpendScreenshot::accountKey((int)$first['operator_user_id'],$agency,$media,$name,$number),'operator_user_id'=>(int)$first['operator_user_id'],'operation_department_id'=>$first['operation_department_id'],'operator_name' => $first['operator_name'], 'department' => $first['department'], 'agency' => $agency, 'media' => $media, 'account_name' => $name, 'account_number' => $number,
                    'store_domain' => $storeDomain, 'total' => (float) $rows->sum('actual_spend'), 'details' => $rows->values()];
            })->sortByDesc('total')->values();
    }

    private function reportsFor($user, bool $includeManaged = true)
    {
        $query = OperationReport::query()->where('status', '!=', OperationReport::STATUS_REJECTED);
        if ($this->canSeeAll($user)) return $query;

        $departmentIds = $includeManaged ? $this->departmentAuthorization->managedDepartmentIds($user) : collect();
        if ($departmentIds->isEmpty()) {
            return $query->where('operator_user_id', $user->getKey());
        }

        return $query->where(function ($scope) use ($user, $departmentIds): void {
            $scope->where('operator_user_id', $user->getKey())
                ->orWhereIn('operation_department_id', $departmentIds->all());
        });
    }

    private function canViewOperator($user, int $operatorId): bool
    {
        if ($this->canSeeAll($user) || $operatorId === (int) $user->getKey()) return true;
        $departmentIds = $this->departmentAuthorization->managedDepartmentIds($user);
        return $departmentIds->isNotEmpty() && OperationReport::query()
            ->where('operator_user_id', $operatorId)->whereIn('operation_department_id', $departmentIds->all())->exists();
    }

    private function canSeeAll($user): bool
    {
        return $user->isAdministrator() || strcasecmp((string) $user->username, 'kky_boss') === 0;
    }

    private function withScreenshots($accounts)
    {
        $screenshots = AppLovinSpendScreenshot::query()->whereIn('account_key', $accounts->pluck('account_key'))->get()->keyBy('account_key');
        $numbers = $accounts->pluck('account_number')->map(fn ($number) => AppLovinAccountRiskNote::normalizeAccountNumber((string) $number))->filter()->unique();
        $numberIdentities = $accounts->pluck('account_number')
            ->map(fn ($number): string => $this->sharedAccountSpend->accountIdentity((string) $number))
            ->filter()->unique();
        $screenshotsByNumber = AppLovinSpendScreenshot::query()
            ->whereNotNull('account_number')->where('account_number', '!=', '')
            ->latest('updated_at')->get()
            ->filter(fn (AppLovinSpendScreenshot $screenshot): bool => $numberIdentities->contains(
                $this->sharedAccountSpend->accountIdentity((string) $screenshot->account_number)
            ))
            ->groupBy(fn (AppLovinSpendScreenshot $screenshot): string => $this->sharedAccountSpend->accountIdentity((string) $screenshot->account_number))
            ->map->first();
        $notes = AppLovinAccountRiskNote::query()->whereIn('account_number', $numbers)->get()->keyBy('account_number');
        return $accounts->map(function (array $account) use ($screenshots, $screenshotsByNumber, $notes): array {
            $number = AppLovinAccountRiskNote::normalizeAccountNumber((string) $account['account_number']);
            $numberIdentity = $this->sharedAccountSpend->accountIdentity((string) $account['account_number']);
            $screenshot = $screenshotsByNumber->get($numberIdentity) ?: $screenshots->get($account['account_key']);
            $note = $notes->get($number);
            return [
                ...$account,
                'uploaded_screenshot' => $screenshot,
                'gift_uploaded_at' => $note?->gift_granted_at ?: $screenshot?->updated_at,
                'risk_factors' => (string) ($note?->risk_factors ?: ''),
                'closed_at' => $note?->closed_at,
                'is_attached' => $note?->is_attached,
            ];
        });
    }

    private function userUsesAccount($user, string $accountNumber): bool
    {
        $identity = $this->sharedAccountSpend->accountIdentity($accountNumber);
        if ($identity === '') return false;

        return $this->summarize($this->reportsFor($user, false)->get())
            ->contains(fn (array $account): bool => $this->sharedAccountSpend->accountIdentity((string) $account['account_number']) === $identity);
    }

    private function paginate($items, Request $request): LengthAwarePaginator
    {
        $page=max(1,(int)$request->query('page',1));
        $perPage = in_array((int) $request->query('per_page', 20), [20, 50, 100], true)
            ? (int) $request->query('per_page', 20)
            : 20;

        return new LengthAwarePaginator($items->forPage($page,$perPage)->values(),$items->count(),$perPage,$page,['path'=>$request->url(),'query'=>$request->query()]);
    }

}
