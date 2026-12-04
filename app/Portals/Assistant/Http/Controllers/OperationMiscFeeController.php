<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AssistantOperationMiscFee;
use App\Models\Department;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\AssistantStoreOwnerService;
use App\Portals\Fashion\OperationProjectCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class OperationMiscFeeController extends Controller
{
    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly AssistantPortalAuthorizationService $authorization,
        private readonly AssistantStoreOwnerService $storeOwners,
    ) {}

    public function index(Request $request): Response|View
    {
        $context = $this->context($request);
        $projects = collect(OperationProjectCatalog::all())
            ->mapWithKeys(fn (array $project, string $code): array => [$code => OperationProjectCatalog::shortName($code)]);
        $validated = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'project_codes' => ['nullable', 'array'],
            'project_codes.*' => ['string', 'distinct', Rule::in($projects->keys()->all())],
            'department_ids' => ['nullable', 'array'],
            'department_ids.*' => ['integer', 'distinct'],
            'operator_ids' => ['nullable', 'array'],
            'operator_ids.*' => ['integer', 'distinct'],
            'per_page' => ['nullable', Rule::in(['20', '50', '100'])],
        ]);
        $dateFrom = $validated['date_from'] ?? now('Asia/Shanghai')->startOfMonth()->toDateString();
        $dateTo = $validated['date_to'] ?? now('Asia/Shanghai')->toDateString();
        abort_if($dateFrom > $dateTo, 422, '开始日期不能晚于结束日期。');

        $visibleDepartmentIds = $this->visibleDepartmentIds($context['user']);
        $projectDepartmentIds = $projects->keys()->flatMap(fn (string $code) => OperationProjectCatalog::departmentIds($code))->unique();
        $departmentIds = $visibleDepartmentIds === null
            ? $projectDepartmentIds
            : $projectDepartmentIds->intersect($visibleDepartmentIds);
        $departments = Department::business()->whereIn('id', $departmentIds)->orderBy('sort')->orderBy('id')->get(['id', 'name']);
        $departmentTree = Department::business()->get(['id', 'parent_id']);
        $departmentOperatorScopeIds = $departments->mapWithKeys(fn (Department $department): array => [
            (int) $department->id => $this->departmentScopeIds((int) $department->id, $departmentTree)->intersect($departmentIds)->values(),
        ]);
        $operators = AdminUser::query()->with(['departments:id,name'])->whereHas('departments', fn (Builder $query) => $query->whereIn('admin_roles.id', $departmentIds))
            ->orderBy('name')->get(['id', 'name', 'username']);

        $feeQuery = AssistantOperationMiscFee::query()->with(['operator.departments:id,name', 'updater:id,name'])
            ->whereBetween('fee_date', [$dateFrom, $dateTo])
            ->whereHas('operator.departments', fn (Builder $query) => $query->whereIn('admin_roles.id', $departmentIds))
            ->when(!empty($validated['project_codes']), fn (Builder $query) => $query->whereIn('project_code', $validated['project_codes']))
            ->when(!empty($validated['department_ids']), fn (Builder $query) => $query->whereHas('operator.departments', fn (Builder $departments) => $departments->whereIn('admin_roles.id', $validated['department_ids'])))
            ->when(!empty($validated['operator_ids']), fn (Builder $query) => $query->whereIn('operator_user_id', $validated['operator_ids']));
        $totals = (clone $feeQuery)->toBase()->selectRaw('COUNT(*) total, COALESCE(SUM(amount_rmb),0) rmb, COALESCE(SUM(amount_usd),0) usd')->first();
        $fees = $feeQuery->orderByDesc('fee_date')->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 20))->withQueryString();

        return view('portals.assistant.operation-misc-fees.index', [
            'portal' => $context['portal']->loadMissing('menus'), 'user' => $context['user'],
            'projects' => $projects, 'departments' => $departments, 'departmentOperatorScopeIds' => $departmentOperatorScopeIds,
            'operators' => $operators, 'fees' => $fees,
            'filters' => [...$validated, 'date_from' => $dateFrom, 'date_to' => $dateTo],
            'summary' => ['count' => (int) $totals->total, 'rmb' => (float) $totals->rmb, 'usd' => (float) $totals->usd],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $context = $this->context($request);
        $data = $this->validatedFee($request);
        $operator = $this->authorizedOperator(
            $context['user'],
            $data['project_code'],
            (int) $data['operator_user_id'],
            (int) $data['operation_department_id'],
        );
        $rate = (float) OperationProjectCatalog::usdToRmbRate($data['project_code']);
        $amount = round((float) $data['amount_rmb'], 2);
        $fee = AssistantOperationMiscFee::query()->firstOrNew(['project_code' => $data['project_code'], 'operator_user_id' => $operator->getKey(), 'fee_date' => $data['fee_date']]);
        if (!$fee->exists) $fee->created_by = $context['user']->getKey();
        $fee->fill(['amount_rmb' => $amount, 'exchange_rate' => $rate, 'amount_usd' => round($amount / $rate, 2), 'remark' => trim((string) ($data['remark'] ?? '')) ?: null, 'updated_by' => $context['user']->getKey()])->save();

        return back()->with('success', '杂费已保存；同一项目、运营人员和日期只保留一条记录。');
    }

    public function update(Request $request, AssistantOperationMiscFee $miscFee): RedirectResponse
    {
        $context = $this->context($request);
        $this->authorizedOperator($context['user'], (string) $miscFee->project_code, (int) $miscFee->operator_user_id);
        $data = $request->validate(['amount_rmb' => ['required', 'numeric', 'gt:0', 'max:999999999999.99'], 'remark' => ['nullable', 'string', 'max:1000']]);
        $amount = round((float) $data['amount_rmb'], 2);
        $miscFee->fill(['amount_rmb' => $amount, 'amount_usd' => round($amount / (float) $miscFee->exchange_rate, 2), 'remark' => trim((string) ($data['remark'] ?? '')) ?: null, 'updated_by' => $context['user']->getKey()])->save();
        return back()->with('success', '杂费记录已更新。');
    }

    public function destroy(Request $request, AssistantOperationMiscFee $miscFee): RedirectResponse
    {
        $context = $this->context($request);
        $this->authorizedOperator($context['user'], (string) $miscFee->project_code, (int) $miscFee->operator_user_id);
        $miscFee->delete();
        return back()->with('success', '杂费记录已删除，相关报表 ROI 将自动重新计算。');
    }

    private function context(Request $request): array
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) abort(403);
        $this->authorization->assertAssistantPortal($context['portal']);
        return $context;
    }

    private function validatedFee(Request $request): array
    {
        return $request->validate(['project_code' => ['required', Rule::in(array_keys(OperationProjectCatalog::all()))], 'operation_department_id' => ['required', 'integer'], 'operator_user_id' => ['required', 'integer'], 'fee_date' => ['required', 'date_format:Y-m-d'], 'amount_rmb' => ['required', 'numeric', 'gt:0', 'max:999999999999.99'], 'remark' => ['nullable', 'string', 'max:1000']]);
    }

    private function authorizedOperator(AdminUser $user, string $projectCode, int $operatorId, ?int $departmentId = null): AdminUser
    {
        if ($departmentId !== null) {
            abort_unless(OperationProjectCatalog::departmentIds($projectCode)->contains($departmentId), 422, '所选部门不属于该项目。');
            $visible = $this->visibleDepartmentIds($user);
            if ($visible !== null) abort_unless($visible->contains($departmentId), 403, '无权选择该业务部门。');
            abort_unless(Department::business()->whereKey($departmentId)->exists(), 422, '所选业务部门不存在。');
        }
        $operator = AdminUser::query()->with('departments')->whereKey($operatorId)
            ->whereHas('departments', fn (Builder $query) => $query->whereIn('admin_roles.id', OperationProjectCatalog::departmentIds($projectCode)))->firstOrFail();
        $visible = $this->visibleDepartmentIds($user);
        if ($visible !== null) abort_unless($operator->departments->pluck('id')->intersect($visible)->isNotEmpty(), 403, '无权为该部门人员填写杂费。');
        if ($departmentId !== null) {
            $scopeIds = $this->departmentScopeIds($departmentId, Department::business()->get(['id', 'parent_id']));
            abort_unless($operator->departments->pluck('id')->map(fn ($id): int => (int) $id)->intersect($scopeIds)->isNotEmpty(), 422, '所选运营人员不属于该业务部门或其下级部门。');
        }
        return $operator;
    }

    private function departmentScopeIds(int $departmentId, \Illuminate\Support\Collection $departments): \Illuminate\Support\Collection
    {
        $ids = collect([$departmentId]);
        do {
            $children = $departments->whereIn('parent_id', $ids)->pluck('id')->map(fn ($id): int => (int) $id)->diff($ids)->values();
            $before = $ids->count();
            $ids = $ids->merge($children)->unique()->values();
        } while ($ids->count() > $before);

        return $ids;
    }

    private function visibleDepartmentIds(AdminUser $user): ?\Illuminate\Support\Collection
    {
        return $user->isAdministrator() ? null : collect($this->storeOwners->visibleOperationDepartmentIds($user))->map(fn ($id): int => (int) $id);
    }
}
