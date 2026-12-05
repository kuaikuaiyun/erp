<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AssistantAdvertisingAccount;
use App\Models\AssistantAdvertisingAgency;
use App\Models\AssistantAdvertisingMedia;
use App\Models\AssistantDomainStore;
use App\Models\Department;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AdvertisingAccountSpreadsheetService;
use App\Portals\Assistant\AssistantAdvertisingScopeService;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\AssistantStoreOwnerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class AdvertisingAccountController extends Controller
{
    private const TIMEZONES = ['-12:00','-11:00','-10:00','-09:00','-08:00','-07:00','-06:00','-05:00','-04:00','-03:00','-02:00','-01:00','+00:00','+01:00','+02:00','+03:00','+04:00','+05:00','+05:30','+06:00','+07:00','+08:00','+09:00','+10:00','+11:00','+12:00','+13:00','+14:00'];

    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly AssistantPortalAuthorizationService $authorization,
        private readonly AssistantAdvertisingScopeService $scope,
        private readonly AssistantStoreOwnerService $owners,
        private readonly AdvertisingAccountSpreadsheetService $spreadsheets,
    ) {}

    public function index(Request $request): Response|View
    {
        $context = $this->context($request); if ($context instanceof Response) return $context;
        $department = $this->scope->selectedDepartment($context['user'], $request->input('assistant_department_id'));
        $eligibleOperators = $this->owners->eligibleUsersForAssistantDepartment((int) $department->id);
        $visibleOperationDepartmentIds = $eligibleOperators->flatMap(fn ($operator) => $operator->departments->pluck('id'))->map(fn ($id)=>(int)$id)->unique()->values();
        // Historical accounts were initially grouped by agency configuration. The
        // selected assistant department must instead follow its authorized business
        // departments, otherwise Xiamen operators can leak into Shenzhen lists.
        $baseAccounts = AssistantAdvertisingAccount::query()->where(function ($query) use ($department, $visibleOperationDepartmentIds): void {
            $query->whereIn('operation_department_id', $visibleOperationDepartmentIds)
                ->orWhere(function ($fallback) use ($visibleOperationDepartmentIds): void {
                    $fallback->whereNull('operation_department_id')->whereHas('operator.departments', fn ($departments) => $departments->whereIn('admin_roles.id', $visibleOperationDepartmentIds));
                })
                ->orWhere(function ($unmatched) use ($department): void {
                    $unmatched->whereNull('operation_department_id')->whereNull('operator_user_id')->where('assistant_department_id', $department->id);
                });
        })->where(function ($query) use ($department): void {
            $query->where('assistant_department_id', $department->id)
                ->orWhereNotExists(function ($preferred) use ($department): void {
                    $preferred->selectRaw('1')->from('assistant_advertising_accounts as preferred_account')
                        ->whereColumn('preferred_account.account_number', 'assistant_advertising_accounts.account_number')
                        ->where(function ($sameOwner): void {
                            $sameOwner->whereColumn('preferred_account.operator_user_id', 'assistant_advertising_accounts.operator_user_id')
                                ->orWhere(function ($bothEmpty): void {
                                    $bothEmpty->whereNull('preferred_account.operator_user_id')
                                        ->whereNull('assistant_advertising_accounts.operator_user_id');
                                });
                        })
                        ->where('preferred_account.assistant_department_id', $department->id);
                });
        });
        // Filter options must come exclusively from the selected assistant
        // department's configured scope. Historical accounts and users may also
        // belong to other cities, but those departments must never leak here.
        $operatorOptions = $eligibleOperators->sortBy(fn ($owner) => $owner->name ?: $owner->username)->values();
        $departmentOptions = $eligibleOperators->flatMap->departments->unique('id')->sortBy('name')->values();
        $operatorId = filter_var($request->input('operator_user_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $operationDepartmentId = filter_var($request->input('operation_department_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $agencyFilter = trim((string) $request->input('agency', ''));
        $mediaFilter = trim((string) $request->input('media', ''));
        $perPage = in_array((int) $request->input('per_page'), [20, 50, 100], true) ? (int) $request->input('per_page') : 20;
        $accounts = $baseAccounts
            ->with([
                'operator.departments' => fn ($query) => $query->whereIn('admin_roles.id', $visibleOperationDepartmentIds->all()),
                'operationDepartment' => fn ($query) => $query->whereIn('admin_roles.id', $visibleOperationDepartmentIds->all()),
                'store',
            ])
            ->when($operatorId, fn ($query, $id) => $query->where('operator_user_id', $id))
            ->when($operationDepartmentId, fn ($query, $id) => $query->where(fn ($scope) => $scope->where('operation_department_id', $id)->orWhereHas('operator.departments', fn ($q) => $q->where('admin_roles.id', $id))))
            ->when($agencyFilter !== '', fn ($query) => $query->where('agency', $agencyFilter))
            ->when($mediaFilter !== '', fn ($query) => $query->where('media', $mediaFilter))
            ->when($request->filled('keyword'), function ($query) use ($request): void {
                $keyword = '%'.trim((string) $request->keyword).'%';
                $query->where(fn ($scope) => $scope->where('account_name', 'like', $keyword)->orWhere('account_number', 'like', $keyword)->orWhere('store_domain', 'like', $keyword)
                    ->orWhereHas('operator', fn ($q) => $q->where('name', 'like', $keyword)->orWhere('username', 'like', $keyword)));
            })
            ->orderBy('agency')->orderBy('media')->orderBy('account_name')->paginate($perPage)->withQueryString();

        $agencies = AssistantAdvertisingAgency::query()->where('assistant_department_id', $department->id)->where('is_enabled', true)->with('advertisingMedia')->orderBy('sort')->orderBy('name')->get();
        $mediaOptions = AssistantAdvertisingMedia::query()->where('assistant_department_id', $department->id)->where('is_enabled', true)->orderBy('sort')->orderBy('name')->get();
        $editAssistantDepartmentIds = collect([(int) $department->id])->merge($accounts->pluck('assistant_department_id'))->map(fn ($id) => (int) $id)->unique()->values();
        $editAgencies = AssistantAdvertisingAgency::query()->whereIn('assistant_department_id', $editAssistantDepartmentIds)->where('is_enabled', true)->orderBy('sort')->orderBy('name')->get();
        $editMediaOptions = AssistantAdvertisingMedia::query()->whereIn('assistant_department_id', $editAssistantDepartmentIds)->where('is_enabled', true)->orderBy('sort')->orderBy('name')->get();
        $agencyMediaMap = $agencies->groupBy('name')->map(fn ($items) => $items
            ->pluck('advertisingMedia.name')->filter()->unique()->values()->all());
        $stores = AssistantDomainStore::query()->whereIn('owner_user_id', $eligibleOperators->pluck('id'))->orderBy('domain')->get(['id','owner_user_id','domain','shop_name']);
        return view('portals.assistant.advertising-accounts.index', [
            'portal'=>$context['portal']->loadMissing('menus'),'user'=>$context['user'],'accounts'=>$accounts,
            'assistantDepartments'=>$this->scope->departmentsFor($context['user']),'selectedAssistantDepartment'=>$department,
            'operatorOptions'=>$operatorOptions,'departmentOptions'=>$departmentOptions,'eligibleOperators'=>$eligibleOperators,
            'agencies'=>$agencies,'mediaOptions'=>$mediaOptions,'agencyMediaMap'=>$agencyMediaMap,
            'editAgencies'=>$editAgencies,'editMediaOptions'=>$editMediaOptions,'stores'=>$stores,'timezones'=>self::TIMEZONES,
            'operatorId'=>$operatorId,'operationDepartmentId'=>$operationDepartmentId,
            'agencyFilter'=>$agencyFilter,'mediaFilter'=>$mediaFilter,
            'keyword'=>(string)$request->input('keyword',''),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $context = $this->context($request); if ($context instanceof Response) return redirect()->back();
        $department = $this->scope->selectedDepartment($context['user'], $request->input('assistant_department_id'));
        $data = $request->validate([
            'operation_department_id'=>['required','integer'], 'operator_user_id'=>['required','integer'], 'advertising_agency_id'=>['required','integer'], 'advertising_media_id'=>['required','integer'],
            'account_name'=>['required','string','max:191'], 'account_number'=>['required','string','max:191'],
            'assistant_domain_store_id'=>['nullable','integer'], 'timezone'=>['nullable',Rule::in(self::TIMEZONES)],
        ], ['operation_department_id.required'=>'请选择所属部门。','operator_user_id.required'=>'请选择运营人员。','advertising_agency_id.required'=>'请选择代理。','advertising_media_id.required'=>'请选择社媒。','account_name.required'=>'请填写账号名称。','account_number.required'=>'请填写账号编号。']);
        $operator = $this->eligibleOperator((int) $department->id, (int) $data['operator_user_id']);
        $operationDepartment = $operator->departments->firstWhere('id', (int)$data['operation_department_id']);
        abort_unless($operationDepartment, 422, '所选运营人员不属于所选部门。');
        $agency = AssistantAdvertisingAgency::query()->where('assistant_department_id', $department->id)->where('is_enabled', true)->with('advertisingMedia')->findOrFail($data['advertising_agency_id']);
        $media = AssistantAdvertisingMedia::query()->where('assistant_department_id', $department->id)->where('is_enabled', true)->findOrFail($data['advertising_media_id']);
        $store = $this->optionalStore($data['assistant_domain_store_id'] ?? null, $operator);
        $this->saveAccount((int) $department->id, $operationDepartment, $operator, $agency, $media, $data, $store);
        return redirect()->route('assistant.advertising-accounts.index', ['assistant_department_id'=>$department->id])->with('success', '广告账号已保存。');
    }

    public function update(Request $request, AssistantAdvertisingAccount $assistantAdvertisingAccount): RedirectResponse
    {
        $context = $this->context($request); if ($context instanceof Response) return redirect()->back();
        $department = $this->scope->selectedDepartment($context['user'], $request->input('assistant_department_id'));
        $eligibleOperators = $this->owners->eligibleUsersForAssistantDepartment((int) $department->id);
        $allowedDepartmentIds = $eligibleOperators->flatMap(fn ($operator) => $operator->departments->pluck('id'))->map(fn ($id) => (int) $id)->unique();
        $accountInScope = $assistantAdvertisingAccount->operation_department_id
            ? $allowedDepartmentIds->contains((int) $assistantAdvertisingAccount->operation_department_id)
            : $eligibleOperators->contains('id', (int) $assistantAdvertisingAccount->operator_user_id);
        abort_unless($accountInScope, 403, '无权修改该业务部门的广告账号。');

        $data = $request->validate([
            'advertising_agency_id'=>['required','integer'], 'advertising_media_id'=>['required','integer'],
            'account_name'=>['required','string','max:191'], 'account_number'=>['required','string','max:191'],
            'assistant_domain_store_id'=>['nullable','integer'], 'timezone'=>['nullable',Rule::in(self::TIMEZONES)],
        ], ['advertising_agency_id.required'=>'请选择代理。','advertising_media_id.required'=>'请选择社媒。','account_name.required'=>'请填写账号名称。','account_number.required'=>'请填写账号编号。']);

        $duplicate = AssistantAdvertisingAccount::query()
            ->where('assistant_department_id', $assistantAdvertisingAccount->assistant_department_id)
            ->where('account_number', trim($data['account_number']))
            ->where('id', '<>', $assistantAdvertisingAccount->id)
            ->exists();
        if ($duplicate) return back()->withErrors(['account_number'=>'当前助理部门已存在相同账号编号。'])->withInput();

        $agency = AssistantAdvertisingAgency::query()->where('assistant_department_id', $assistantAdvertisingAccount->assistant_department_id)->where('is_enabled', true)->findOrFail($data['advertising_agency_id']);
        $media = AssistantAdvertisingMedia::query()->where('assistant_department_id', $assistantAdvertisingAccount->assistant_department_id)->where('is_enabled', true)->findOrFail($data['advertising_media_id']);
        $operator = $assistantAdvertisingAccount->operator;
        abort_if(($data['assistant_domain_store_id'] ?? null) && ! $operator, 422, '该账号未关联运营人员，不能绑定店铺。');
        $store = $operator ? $this->optionalStore($data['assistant_domain_store_id'] ?? null, $operator) : null;

        $assistantAdvertisingAccount->update([
            'advertising_agency_id'=>$agency->id,'advertising_media_id'=>$media->id,
            'agency'=>$agency->name,'media'=>$media->name,'account_name'=>trim($data['account_name']),
            'account_number'=>trim($data['account_number']),'assistant_domain_store_id'=>$store?->id,
            'store_domain'=>$store?->domain,'timezone'=>$data['timezone'] ?? null,
        ]);

        return redirect()->route('assistant.advertising-accounts.index', ['assistant_department_id'=>$department->id])->with('success', '广告账号已更新。');
    }

    public function importTemplate(Request $request): Response
    {
        $context = $this->context($request); if ($context instanceof Response) return $context;
        return $this->spreadsheets->template();
    }

    public function import(Request $request): RedirectResponse
    {
        $context = $this->context($request); if ($context instanceof Response) return redirect()->back();
        $department = $this->scope->selectedDepartment($context['user'], $request->input('assistant_department_id'));
        $request->validate(['import_file'=>['required','file','mimes:xlsx,xls','max:20480']], ['import_file.required'=>'请选择要导入的 Excel 文件。','import_file.mimes'=>'仅支持 XLSX、XLS 格式。']);
        try { $rows = $this->spreadsheets->read($request->file('import_file')); }
        catch (\Throwable $exception) { return back()->withErrors(['import_file'=>'读取失败：'.$exception->getMessage()]); }
        if ($rows === []) return back()->withErrors(['import_file'=>'表格中没有可导入的数据。']);

        $operators = $this->owners->eligibleUsersForAssistantDepartment((int) $department->id)->keyBy(fn ($user) => mb_strtolower(trim((string) $user->username)));
        $agencies = AssistantAdvertisingAgency::query()->where('assistant_department_id', $department->id)->where('is_enabled', true)->with('advertisingMedia')->get();
        $errors = []; $saved = 0;
        DB::connection(config('admin.database.connection') ?: config('database.default'))->transaction(function () use ($rows, $operators, $agencies, $department, &$errors, &$saved): void {
            foreach ($rows as $row) {
                $number = trim($row['账号编号'] ?? ''); $name = trim($row['账号名称'] ?? '');
                $operator = $operators->get(mb_strtolower(trim($row['运营人员账号'] ?? '')));
                $operationDepartment = $operator?->departments?->first(fn ($item) => mb_strtolower(trim($item->name)) === mb_strtolower(trim($row['所属部门'] ?? '')));
                $agency = $agencies->first(fn ($item) => mb_strtolower(trim($item->name)) === mb_strtolower(trim($row['代理'] ?? '')) && mb_strtolower(trim((string)$item->advertisingMedia?->name)) === mb_strtolower(trim($row['社媒'] ?? '')));
                $timezone = trim($row['时区（可空）'] ?? '');
                if (!$operator || !$operationDepartment || !$agency || $name === '' || $number === '' || ($timezone !== '' && !in_array($timezone, self::TIMEZONES, true))) {
                    $errors[] = '第'.$row['_row'].'行：'.(!$operator?'运营人员账号无权限或不存在；':'').($operator&&!$operationDepartment?'所属部门与运营人员不匹配；':'').(!$agency?'代理/社媒未匹配；':'').($name===''?'账号名称为空；':'').($number===''?'账号编号为空；':'').(($timezone!==''&&!in_array($timezone,self::TIMEZONES,true))?'时区格式不正确；':'');
                    continue;
                }
                $domain = trim($row['绑定店铺域名（可空）'] ?? '');
                $store = $domain === '' ? null : AssistantDomainStore::query()->where('owner_user_id', $operator->id)->where('domain', $domain)->first();
                if ($domain !== '' && !$store) { $errors[]='第'.$row['_row'].'行：店铺不属于该运营人员或域名不存在；'; continue; }
                $this->saveAccount((int)$department->id, $operationDepartment, $operator, $agency, $agency->advertisingMedia, ['account_name'=>$name,'account_number'=>$number,'timezone'=>$timezone ?: null], $store);
                $saved++;
            }
        });
        $redirect = redirect()->route('assistant.advertising-accounts.index', ['assistant_department_id'=>$department->id])->with('success', "成功导入 {$saved} 个广告账号。");
        return $errors === [] ? $redirect : $redirect->with('import_warnings', array_slice($errors, 0, 20));
    }

    private function saveAccount(int $assistantDepartmentId, Department $operationDepartment, AdminUser $operator, AssistantAdvertisingAgency $agency, AssistantAdvertisingMedia $media, array $data, ?AssistantDomainStore $store): void
    {
        $existing = AssistantAdvertisingAccount::query()->where('assistant_department_id', $assistantDepartmentId)->where('account_number', trim($data['account_number']))->first();
        AssistantAdvertisingAccount::query()->updateOrCreate(
            ['assistant_department_id'=>$assistantDepartmentId,'account_number'=>trim($data['account_number'])],
            ['advertising_agency_id'=>$agency->id,'advertising_media_id'=>$media->id,'agency'=>$agency->name,'media'=>$media->name,
             'account_name'=>trim($data['account_name']),'assistant_domain_store_id'=>$store?->id,'store_domain'=>$store?->domain,
             'timezone'=>($data['timezone'] ?? null) ?: $existing?->timezone,'operator_user_id'=>$operator->id,'operation_department_id'=>$operationDepartment?->id,'is_enabled'=>true]
        );
    }

    private function eligibleOperator(int $assistantDepartmentId, int $operatorId): AdminUser
    {
        $operator = $this->owners->eligibleUsersForAssistantDepartment($assistantDepartmentId)->firstWhere('id', $operatorId);
        abort_unless($operator, 422, '所选运营人员不在当前助理部门授权范围内。');
        return $operator;
    }

    private function optionalStore(mixed $storeId, AdminUser $operator): ?AssistantDomainStore
    {
        if (!$storeId) return null;
        $store = AssistantDomainStore::query()->where('owner_user_id', $operator->id)->find($storeId);
        abort_unless($store, 422, '所选店铺不属于该运营人员。');
        return $store;
    }

    private function context(Request $request): array|Response
    {
        $context=$this->portalEntries->portalContext($request); if($context instanceof Response)return $context;
        $this->authorization->assertAssistantPortal($context['portal']); return $context;
    }
}
