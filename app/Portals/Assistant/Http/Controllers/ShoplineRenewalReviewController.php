<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\DailyShoplineRenewal;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\DailyReportDepartmentScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ShoplineRenewalReviewController extends Controller
{
    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly AssistantPortalAuthorizationService $authorization,
        private readonly DailyReportDepartmentScopeService $departmentScopes,
    ) {}

    public function index(Request $request): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $filters = $request->validate([
            'operation_department_ids' => ['nullable', 'array'],
            'operation_department_ids.*' => ['integer', 'distinct'],
            'assistant_project_id' => ['nullable', 'integer'],
            'item_name' => ['nullable', Rule::in(DailyShoplineRenewal::ITEMS)],
            'store' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['pending', 'processing', 'processed', 'rejected'])],
            'operator' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', Rule::in([20, 50, 100])],
        ]);

        $query = DailyShoplineRenewal::query();
        $visibleIds = $this->departmentScopes->visibleIdsForReview($context['user']);
        if ($visibleIds !== null) {
            $visibleIds === [] ? $query->whereRaw('1=0') : $query->whereIn('operation_department_id', $visibleIds);
        }
        $departments = (clone $query)->toBase()->whereNotNull('operation_department_id')
            ->select('operation_department_id as id', 'operation_department_name as name')->distinct()->orderBy('name')->get()->unique('id');
        $projects = (clone $query)->toBase()->select('assistant_project_id as id', 'project_name as name')
            ->distinct()->orderBy('name')->get()->unique('id');
        $query
            ->when($filters['store'] ?? null, fn ($q, $term) => $q->where(fn ($stores) =>
                $stores->where('store_name', 'like', '%'.$term.'%')->orWhere('domain', 'like', '%'.$term.'%')))
            ->when($filters['operation_department_ids'] ?? [], fn ($q, $ids) => $q->whereIn('operation_department_id', $ids))
            ->when($filters['assistant_project_id'] ?? null, fn ($q, $id) => $q->where('assistant_project_id', $id))
            ->when($filters['item_name'] ?? null, fn ($q, $item) => $q->where('item_name', $item))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['operator'] ?? null, fn ($q, $operator) => $q->where('operator_name', 'like', '%'.$operator.'%'));

        return view('portals.assistant.daily-submissions.shopline-renewal', [
            'portal' => $context['portal']->loadMissing('menus'), 'user' => $context['user'],
            'filters' => $filters, 'departments' => $departments,
            'projects' => $projects, 'items' => DailyShoplineRenewal::ITEMS,
            'submissions' => $query->orderByRaw("CASE WHEN status IN ('pending', 'processing') THEN 0 ELSE 1 END")
                ->latest('id')->paginate((int) ($filters['per_page'] ?? 20))->withQueryString(),
        ]);
    }

    public function markProcessing(Request $request, DailyShoplineRenewal $submission): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) abort($context->getStatusCode());
        $this->assertVisible($context['user'], $submission);
        $updated = DailyShoplineRenewal::whereKey($submission->id)->where('status', DailyShoplineRenewal::STATUS_PENDING)
            ->update([
                'status' => DailyShoplineRenewal::STATUS_PROCESSING,
                'processed_by' => $context['user']->id,
                'processed_by_name' => $context['user']->name ?: $context['user']->username,
            ]);
        abort_unless($updated, 422, '该需求已开始处理或已完成。');
        return back()->with('success', 'shopline需求已标记为处理中。');
    }

    public function process(Request $request, DailyShoplineRenewal $submission): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) abort($context->getStatusCode());
        $this->assertVisible($context['user'], $submission);
        abort_unless(in_array($submission->status, [DailyShoplineRenewal::STATUS_PENDING, DailyShoplineRenewal::STATUS_PROCESSING], true), 422, '该shopline需求已经处理。');
        $data = $request->validate([
            'decision' => ['required', Rule::in([DailyShoplineRenewal::STATUS_PROCESSED, DailyShoplineRenewal::STATUS_REJECTED])],
            'response_text' => ['required', 'string', 'max:5000'],
        ]);
        $updated = DailyShoplineRenewal::whereKey($submission->id)
            ->whereIn('status', [DailyShoplineRenewal::STATUS_PENDING, DailyShoplineRenewal::STATUS_PROCESSING])
            ->update([
                'status' => $data['decision'], 'response_text' => trim($data['response_text']),
                'processed_by' => $context['user']->id,
                'processed_by_name' => $context['user']->name ?: $context['user']->username,
                'processed_at' => now(),
            ]);
        abort_unless($updated, 422, '该需求已经处理。');
        return back()->with('success', $data['decision'] === DailyShoplineRenewal::STATUS_REJECTED ? 'shopline需求已驳回。' : 'shopline需求已回复并标记为已处理。');
    }

    private function assertVisible($user, DailyShoplineRenewal $submission): void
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
