<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\DailyPurchaseRenewal;
use App\Models\AssistantProject;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\AssistantStoreOwnerService;
use App\Portals\Assistant\DailyReportDepartmentScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PurchaseRenewalReviewController extends Controller
{
    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly AssistantPortalAuthorizationService $authorization,
        private readonly AssistantStoreOwnerService $storeOwners,
        private readonly DailyReportDepartmentScopeService $departmentScopes,
    ) {}

    public function index(Request $request): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $filters = $request->validate([
            'operation_department_ids' => ['nullable', 'array'],
            'operation_department_ids.*' => ['integer', 'distinct'],
            'request_type' => ['nullable', Rule::in([DailyPurchaseRenewal::TYPE_PURCHASE, DailyPurchaseRenewal::TYPE_RENEWAL])],
            'assistant_project_id' => ['nullable', 'integer'],
            'item_name' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['pending', 'processing', 'processed', 'rejected'])],
            'operator' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', Rule::in([20, 50, 100])],
        ]);

        $query = DailyPurchaseRenewal::query();
        $allDepartments = $this->storeOwners->boundBusinessDepartments();
        $visibleIds = $this->departmentScopes->visibleIdsForReview($context['user']);
        if ($visibleIds !== null) {
            $visibleIds === [] ? $query->whereRaw('1=0') : $query->whereIn('operation_department_id', $visibleIds);
        }
        $departments = $visibleIds === null ? $allDepartments : $allDepartments->whereIn('id', $visibleIds)->values();
        $query
            ->when($filters['operation_department_ids'] ?? [], fn ($q, $ids) => $q->whereIn('operation_department_id', $ids))
            ->when($filters['request_type'] ?? null, fn ($q, $type) => $q->where('request_type', $type))
            ->when($filters['assistant_project_id'] ?? null, fn ($q, $id) => $q->where('assistant_project_id', $id))
            ->when($filters['item_name'] ?? null, fn ($q, $item) => $q->where('item_name', $item))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['operator'] ?? null, fn ($q, $operator) => $q->where('operator_name', 'like', '%'.$operator.'%'));

        return view('portals.assistant.daily-submissions.purchase-renewal', [
            'portal' => $context['portal']->loadMissing('menus'), 'user' => $context['user'],
            'filters' => $filters, 'departments' => $departments,
            'projects' => AssistantProject::query()->where('is_enabled', true)->orderBy('sort')->orderBy('id')->get(['id', 'name']),
            'items' => array_values(array_unique([...DailyPurchaseRenewal::PURCHASE_ITEMS, ...DailyPurchaseRenewal::RENEWAL_ITEMS])),
            'submissions' => $query->orderByRaw("CASE WHEN status IN ('pending', 'processing') THEN 0 ELSE 1 END")
                ->latest('id')->paginate((int) ($filters['per_page'] ?? 20))->withQueryString(),
        ]);
    }

    public function markProcessing(Request $request, DailyPurchaseRenewal $submission): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) abort($context->getStatusCode());
        $this->assertVisible($context['user'], $submission);
        abort_unless($submission->status === DailyPurchaseRenewal::STATUS_PENDING, 422, '该采购/续费需求已开始处理或已完成。');
        $submission->update(['status' => DailyPurchaseRenewal::STATUS_PROCESSING]);
        return back()->with('success', '采购/续费需求已标记为处理中。');
    }

    public function process(Request $request, DailyPurchaseRenewal $submission): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) abort($context->getStatusCode());
        $this->assertVisible($context['user'], $submission);
        abort_unless(in_array($submission->status, [DailyPurchaseRenewal::STATUS_PENDING, DailyPurchaseRenewal::STATUS_PROCESSING], true), 422, '该采购/续费需求已经处理。');
        $data = $request->validate([
            'decision' => ['required', Rule::in([DailyPurchaseRenewal::STATUS_PROCESSED, DailyPurchaseRenewal::STATUS_REJECTED])],
            'response_text' => ['required', 'string', 'max:5000'],
        ]);
        $submission->update([
            'status' => $data['decision'], 'response_text' => trim($data['response_text']),
            'processed_by' => $context['user']->id,
            'processed_by_name' => $context['user']->name ?: $context['user']->username,
            'processed_at' => now(),
        ]);
        return back()->with('success', $data['decision'] === DailyPurchaseRenewal::STATUS_REJECTED ? '采购/续费需求已驳回。' : '采购/续费需求已回复并标记为已处理。');
    }

    private function assertVisible($user, DailyPurchaseRenewal $submission): void
    {
        $visibleIds = $this->departmentScopes->visibleIdsForReview($user);
        if ($visibleIds !== null) abort_unless(in_array((int) $submission->operation_department_id, $visibleIds, true), 403);
    }

    private function context(Request $request): array|Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) return $context;
        $this->authorization->assertAssistantPortal($context['portal']);
        abort_unless($this->authorization->isAssistantDepartmentMember($context['user']), 403);
        return $context;
    }
}
