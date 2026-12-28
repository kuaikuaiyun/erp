<?php

namespace App\PaymentCollection;

use App\Models\DingTalkCompany;
use Encore\Admin\Layout\Content;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class DashboardController
{
    public function __construct(private readonly DashboardData $data)
    {
    }

    public function index(Request $request, Content $content): Content|JsonResponse
    {
        $input = $request->validate([
            'detail' => 'nullable|integer|min:1',
            'detail_project' => ['nullable', 'string', 'regex:/^[a-z0-9_-]{8,64}$/D'],
            'detail_start' => ['nullable', 'date_format:Y-m-d'],
            'detail_end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:detail_start'],
        ]);
        if (isset($input['detail'])) {
            return response()->json($this->data->details($input['detail']));
        }
        if (isset($input['detail_project'], $input['detail_start'], $input['detail_end'])) {
            return response()->json($this->data->rangeDetails($input['detail_project'], $input['detail_start'], $input['detail_end']));
        }

        $bindings = DB::table('payment_collection_portal_bindings')->get()->groupBy('company_id');
        $companies = DingTalkCompany::query()->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'corp_id', 'enabled', 'deleted_at'])->map(fn (DingTalkCompany $company): array => [
                'id' => (string) $company->id,
                'name' => $company->name,
                'assignable' => $company->isAssignable(),
                'portal_codes_by_project' => $bindings->get($company->id, collect())->groupBy('project_key')
                    ->map(fn ($portals) => $portals->pluck('portal_code')->sort()->values()->all())->all(),
            ]);

        return $content->title(__('payment_collection.title'))
            ->body(view('admin.configuration.payment-collection', [
                ...$this->data->overview(),
                'companies' => $companies,
            ]));
    }

    public function saveCompanyBindings(Request $request): JsonResponse
    {
        $portalCode = ['required', 'string', 'distinct', Rule::in(DashboardData::PORTAL_CODES)];
        $input = $request->validate([
            'company_id' => ['required', 'integer', 'min:1'],
            'project_key' => ['required', 'string', 'regex:/^[a-z0-9_-]{8,64}$/D'],
            'add' => ['present', 'array', 'list', 'max:'.count(DashboardData::PORTAL_CODES)],
            'add.*' => $portalCode,
            'remove' => ['present', 'array', 'list', 'max:'.count(DashboardData::PORTAL_CODES)],
            'remove.*' => $portalCode,
        ]);
        $add = $input['add'];
        $remove = $input['remove'];
        if (array_intersect($add, $remove)) {
            throw ValidationException::withMessages(['add' => __('payment_collection.company_binding.conflicting_changes')]);
        }

        $portalCodes = DB::transaction(function () use ($input, $add, $remove): array {
            $company = DingTalkCompany::query()->assignable()->lockForUpdate()->find($input['company_id']);
            if (!$company) {
                throw ValidationException::withMessages(['company_id' => __('payment_collection.company_binding.invalid_company')]);
            }
            if ($add && !DB::table('payment_collection_daily')->where('project_key', $input['project_key'])->exists()) {
                throw ValidationException::withMessages(['project_key' => __('payment_collection.company_binding.invalid_project')]);
            }

            $scope = ['company_id' => $company->id, 'project_key' => $input['project_key']];
            $bindings = DB::table('payment_collection_portal_bindings')->where($scope);
            if ($remove) {
                (clone $bindings)->whereIn('portal_code', $remove)->delete();
            }
            if ($add) {
                $rows = array_map(fn (string $code): array => $scope + ['portal_code' => $code], $add);
                DB::table('payment_collection_portal_bindings')->upsert($rows, ['company_id', 'portal_code', 'project_key'], ['portal_code']);
            }

            return $bindings->orderBy('portal_code')->pluck('portal_code')->all();
        }, 3);

        return response()->json(['portal_codes' => $portalCodes]);
    }
}
