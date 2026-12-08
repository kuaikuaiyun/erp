<?php

namespace App\PaymentCollection;

use App\Models\DingTalkCompany;
use Encore\Admin\Layout\Content;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        ]);
        if (isset($input['detail'])) {
            return response()->json($this->data->details($input['detail']));
        }

        $bindings = DB::table('payment_collection_company_bindings')->get()->groupBy('company_id');
        $companies = DingTalkCompany::query()->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'corp_id', 'enabled', 'deleted_at'])->map(fn (DingTalkCompany $company): array => [
                'id' => (string) $company->id,
                'name' => $company->name,
                'assignable' => $company->isAssignable(),
                'project_keys' => $bindings->get($company->id, collect())->pluck('project_key')->all(),
            ]);

        return $content->title(__('payment_collection.title'))
            ->body(view('admin.configuration.payment-collection', [
                ...$this->data->overview(),
                'companies' => $companies,
            ]));
    }

    public function saveCompanyBindings(Request $request): JsonResponse
    {
        $projectKey = ['required', 'string', 'distinct', 'regex:/^[a-z0-9_-]{8,64}$/D'];
        $input = $request->validate([
            'company_id' => ['required', 'integer', 'min:1'],
            'add' => ['present', 'array', 'list', 'max:1000'],
            'add.*' => $projectKey,
            'remove' => ['present', 'array', 'list', 'max:1000'],
            'remove.*' => $projectKey,
        ]);
        $add = $input['add'];
        $remove = $input['remove'];
        if (array_intersect($add, $remove)) {
            throw ValidationException::withMessages(['add' => __('payment_collection.company_binding.conflicting_changes')]);
        }

        $projectKeys = DB::transaction(function () use ($input, $add, $remove): array {
            $company = DingTalkCompany::query()->assignable()->lockForUpdate()->find($input['company_id']);
            if (!$company) {
                throw ValidationException::withMessages(['company_id' => __('payment_collection.company_binding.invalid_company')]);
            }
            if ($add && DB::table('payment_collection_daily')->whereIn('project_key', $add)->distinct()->count('project_key') !== count($add)) {
                throw ValidationException::withMessages(['add' => __('payment_collection.company_binding.invalid_project')]);
            }

            $bindings = DB::table('payment_collection_company_bindings');
            if ($remove) {
                $bindings->where('company_id', $company->id)->whereIn('project_key', $remove)->delete();
            }
            if ($add) {
                $rows = array_map(fn (string $key): array => ['company_id' => $company->id, 'project_key' => $key], $add);
                DB::table('payment_collection_company_bindings')->upsert($rows, ['company_id', 'project_key'], ['project_key']);
            }

            return DB::table('payment_collection_company_bindings')->where('company_id', $company->id)
                ->orderBy('project_key')->pluck('project_key')->all();
        }, 3);

        return response()->json(['project_keys' => $projectKeys]);
    }
}
