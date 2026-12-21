<?php

namespace App\Portals\Operation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AssistantAdvertisingAgency;
use App\Models\AdminUser;
use App\Models\DailyAdvertisingRecharge;
use App\Models\DailyAccountOpening;
use App\Models\DailyStoreLaunch;
use App\Portals\Operation\SubmissionProgressDiscussion;
use App\Models\DailyAdvertisingAccountAuthorization;
use App\Models\DailyAccountStoreTransfer;
use App\Models\DailyPurchaseRenewal;
use App\Models\DailyShoplineRenewal;
use App\Models\AssistantDomainStore;
use App\Models\OperationReport;
use App\Models\AssistantProject;
use App\Models\AssistantWebsiteSystem;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantStoreOwnerService;
use App\Portals\ProductRequests\ProductRequestAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class DailySubmissionController extends Controller
{
    private const DAILY_REPORT_PORTAL_CODE = 'daily-report';

    private const TYPES = [
        'advertising-recharge' => ['title' => '广告充值', 'icon' => 'fa-credit-card'],
        'account-opening' => ['title' => '开户需求', 'icon' => 'fa-user-plus'],
        'store-launch' => ['title' => '下店需求', 'icon' => 'fa-shopping-bag'],
        'advertising-account-authorization' => ['title' => '广告账号授权', 'icon' => 'fa-key'],
        'account-store-transfer' => ['title' => '账号/店铺弃用转让', 'icon' => 'fa-exchange'],
        'shopline-renewal' => ['title' => 'shopline套餐续费和佣金支付', 'icon' => 'fa-credit-card'],
        'purchase-renewal' => ['title' => '采购/续费', 'icon' => 'fa-shopping-cart'],
    ];

    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly ProductRequestAccessService $access,
        private readonly AssistantStoreOwnerService $assistantStoreOwners,
    ) {}

    public function index(Request $request, string $type): Response|View
    {
        abort_unless(isset(self::TYPES[$type]), 404);

        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }

        $this->assertDailyReportPortal($context['portal']);

        if ($type === 'advertising-recharge') {
            return $this->advertisingRecharge($request, $context);
        }
        if ($type === 'account-opening') {
            return $this->accountOpening($request, $context);
        }
        if ($type === 'store-launch') {
            return $this->storeLaunch($request, $context);
        }
        if ($type === 'advertising-account-authorization') {
            return $this->advertisingAccountAuthorization($request, $context);
        }
        if ($type === 'account-store-transfer') {
            return $this->accountStoreTransfer($request, $context);
        }
        if (in_array($type, ['purchase-renewal', 'shopline-renewal'], true)) {
            return $this->renewalForm($request, $context, $type);
        }

        return view('portals.operation.daily-submissions.index', [
            'portal' => $context['portal']->loadMissing('menus'),
            'user' => $context['user'],
            'type' => $type,
            'page' => self::TYPES[$type],
        ]);
    }

    public function storeAdvertisingRecharge(Request $request): RedirectResponse
    {
        $context = $this->operationContext($request);
        $now = now('Asia/Shanghai');
        if ($now->greaterThanOrEqualTo($now->copy()->setTime(15, 0))) {
            throw ValidationException::withMessages(['submission_time' => '广告充值每天仅可在 15:00 前提交，今日提交时间已截止。']);
        }
        $user = $context['user'];
        $isBoss = $this->isBoss($user);
        $operatorOptions = $isBoss ? $this->operatorOptions() : collect([$user]);
        $operatorId = $isBoss ? $request->integer('operator_user_id') : (int) $user->getKey();
        if ($isBoss) {
            abort_unless($operatorId > 0 && $operatorOptions->contains('id', $operatorId), 422, '请选择有效的运营账号。');
        }
        /** @var AdminUser $operator */
        $operator = $operatorOptions->firstWhere('id', $operatorId) ?: $user;
        $operationDepartment = $this->assistantStoreOwners->boundBusinessDepartmentForUser($operator);
        abort_unless($operationDepartment !== null || $user->isAdministrator(), 422, '当前账号未配置运营部门，无法提交广告充值。');

        $assistantDepartmentIds = $operationDepartment
            ? $this->assistantStoreOwners->assistantDepartmentIdsForOperationDepartment((int) $operationDepartment->getKey())
            : null;
        $agencies = AssistantAdvertisingAgency::query()
            ->where('is_enabled', true)
            ->whereHas('advertisingMedia', fn ($query) => $query->where('is_enabled', true))
            ->when($assistantDepartmentIds !== null, fn ($query) => $query->whereIn('assistant_department_id', $assistantDepartmentIds))
            ->with('advertisingMedia')
            ->get()
            ->keyBy(fn (AssistantAdvertisingAgency $agency): string => (string) $agency->getKey());

        $validated = $request->validate([
            'entries' => ['required', 'array', 'min:1', 'max:50'],
            'entries.*.agency_id' => ['required', 'integer', Rule::in($agencies->keys()->all())],
            'entries.*.account_name' => ['required', 'string', 'max:191'],
            'entries.*.account_number' => ['required', 'string', 'max:191'],
            'entries.*.amount' => ['required', 'numeric', 'min:0.01', 'max:999999999.99'],
        ], [
            'entries.required' => '请至少填写一条广告充值信息。',
            'entries.*.agency_id.required' => '请选择广告代理。',
            'entries.*.account_name.required' => '请填写广告账户名称。',
            'entries.*.account_number.required' => '请填写广告账户编号。',
            'entries.*.amount.required' => '请填写充值金额。',
        ]);

        $accountMatches = $this->advertisingRechargeAccountMatches($agencies->keys()->map(fn ($id) => (int) $id)->all());
        foreach ($validated['entries'] as $index => $entry) {
            $agencyId = (string) (int) $entry['agency_id'];
            $name = mb_strtolower(trim((string) $entry['account_name']));
            $number = mb_strtolower(trim((string) $entry['account_number']));
            $match = $accountMatches[$agencyId] ?? ['by_number' => []];
            $expectedNames = $match['by_number'][$number] ?? [];
            if ($expectedNames !== [] && ! collect($expectedNames)->contains(fn ($value) => mb_strtolower($value) === $name)) {
                throw ValidationException::withMessages(['entries.'.$index.'.account_name' => '广告账户编号“'.$entry['account_number'].'”对应的历史账户名称是“'.implode('、', $expectedNames).'”，当前填写的“'.$entry['account_name'].'”不一致。']);
            }
        }

        $entries = collect($validated['entries'])->map(function (array $entry) use ($agencies): array {
            /** @var AssistantAdvertisingAgency|null $agency */
            $agency = $agencies->get((string) $entry['agency_id']);
            if (! $agency) {
                throw ValidationException::withMessages(['entries' => '广告代理不属于当前运营部门可用范围。']);
            }

            return [
                'agency_id' => (int) $agency->getKey(),
                'agency' => (string) $agency->name,
                'media' => (string) ($agency->advertisingMedia?->name ?? ''),
                'account_name' => trim((string) $entry['account_name']),
                'account_number' => trim((string) $entry['account_number']),
                'amount' => round((float) $entry['amount'], 2),
                'status' => DailyAdvertisingRecharge::STATUS_PENDING,
                'processed_by' => null,
                'processed_by_name' => null,
                'processed_at' => null,
            ];
        })->values()->all();

        app(\App\Portals\AssetManager\SubmissionNotificationService::class)->create(DailyAdvertisingRecharge::class, [
            'report_date' => $now->toDateString(),
            'operator_user_id' => (int) $operator->getKey(),
            'operator_name' => (string) ($operator->name ?: $operator->username),
            'operation_department_id' => $operationDepartment?->getKey(),
            'operation_department_name' => $operationDepartment?->name,
            'entries' => $entries,
            'total_amount' => collect($entries)->sum('amount'),
            'status' => DailyAdvertisingRecharge::STATUS_PENDING,
        ]);

        return redirect()->route('operation.daily-submissions.index', [
            'type' => 'advertising-recharge',
            'operator_user_id' => $isBoss ? $operator->getKey() : null,
        ])
            ->with('success', '广告充值提报已提交。');
    }

    public function storeAccountOpening(Request $request): RedirectResponse
    {
        $context = $this->operationContext($request);
        $user = $context['user'];
        $isBoss = $this->isBoss($user);
        $operatorOptions = $isBoss ? $this->operatorOptions() : collect([$user]);
        $operatorId = $isBoss ? $request->integer('operator_user_id') : (int) $user->getKey();
        if ($isBoss) abort_unless($operatorId > 0 && $operatorOptions->contains('id', $operatorId), 422, '请选择有效的运营账号。');
        /** @var AdminUser $operator */
        $operator = $operatorOptions->firstWhere('id', $operatorId) ?: $user;
        $operationDepartment = $this->assistantStoreOwners->boundBusinessDepartmentForUser($operator);
        abort_unless($operationDepartment !== null || $user->isAdministrator(), 422, '该运营账号未配置运营部门，无法提交开户需求。');
        $assistantDepartmentIds = $operationDepartment
            ? $this->assistantStoreOwners->assistantDepartmentIdsForOperationDepartment((int) $operationDepartment->getKey())
            : null;
        $agencies = AssistantAdvertisingAgency::query()
            ->where('is_enabled', true)
            ->when($assistantDepartmentIds !== null, fn ($query) => $query->whereIn('assistant_department_id', $assistantDepartmentIds))
            ->with('advertisingMedia')->get()->keyBy('id');
        $projects = AssistantProject::query()->where('is_enabled', true)
            ->when($assistantDepartmentIds !== null, fn ($query) => $query->whereIn('assistant_department_id', $assistantDepartmentIds))
            ->get()->keyBy('id');
        $selectedAgency = $agencies->get($request->integer('agency_id'));
        $mediaType = $this->accountOpeningMediaType((string) ($selectedAgency?->advertisingMedia?->name ?? ''));

        $validated = $request->validate([
            'project_id' => ['required', 'integer', Rule::in($projects->keys()->all())],
            'agency_id' => ['required', 'integer', Rule::in($agencies->keys()->all())],
            'quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'email' => [Rule::requiredIf(in_array($mediaType, ['facebook', 'email', 'google'], true)), 'nullable', 'string', 'max:191'],
            'domain' => [Rule::excludeIf($mediaType !== 'google'), 'required', 'string', 'max:253'],
            'profile_link' => [Rule::requiredIf($mediaType === 'facebook'), 'nullable', 'string', 'max:2000'],
            'bcid' => [Rule::requiredIf($mediaType === 'tiktok'), 'nullable', 'string', 'max:191'],
            'remark' => ['nullable', 'string', 'max:2000'],
        ], [
            'project_id.required' => '请选择项目。',
            'project_id.in' => '所选项目不属于当前运营部门可用范围。',
            'agency_id.required' => '请先选择广告代理，再选择对应社媒。',
            'agency_id.in' => '所选广告代理和社媒不属于当前运营部门可用范围。',
            'quantity.required' => '请填写开户数量。',
            'email.required' => '该社媒必须填写邮箱。',
            'domain.required' => 'Google 开户必须填写域名。',
            'profile_link.required' => 'Facebook 必须填写个号链接。',
            'bcid.required' => 'TikTok 必须填写 BCID。',
        ]);
        /** @var AssistantAdvertisingAgency $selectedAgency */
        $selectedAgency = $agencies->get((int) $validated['agency_id']);
        /** @var AssistantProject $selectedProject */
        $selectedProject = $projects->get((int) $validated['project_id']);

        app(\App\Portals\AssetManager\SubmissionNotificationService::class)->create(DailyAccountOpening::class, [
            'operator_user_id' => (int) $operator->getKey(),
            'operator_name' => (string) ($operator->name ?: $operator->username),
            'operation_department_id' => $operationDepartment?->getKey(),
            'operation_department_name' => $operationDepartment?->name,
            'project_id' => (int) $selectedProject->getKey(),
            'project_name' => (string) $selectedProject->name,
            'agency_id' => (int) $selectedAgency->getKey(),
            'agency_name' => (string) $selectedAgency->name,
            'media' => (string) $selectedAgency->advertisingMedia?->name,
            'quantity' => (int) $validated['quantity'],
            'email' => isset($validated['email']) ? trim((string) $validated['email']) : null,
            'domain' => $validated['domain'] ?? null,
            'profile_link' => isset($validated['profile_link']) ? trim((string) $validated['profile_link']) : null,
            'bcid' => isset($validated['bcid']) ? trim((string) $validated['bcid']) : null,
            'remark' => isset($validated['remark']) && trim((string) $validated['remark']) !== ''
                ? trim((string) $validated['remark'])
                : null,
            'status' => DailyAccountOpening::STATUS_PENDING,
        ]);

        return redirect()->route('operation.daily-submissions.index', [
            'type' => 'account-opening',
            'operator_user_id' => $isBoss ? $operator->getKey() : null,
        ])->with('success', '开户需求已提交。');
    }

    public function accountOpeningComments(Request $request, DailyAccountOpening $submission, SubmissionProgressDiscussion $discussion): Response
    {
        $user = $this->operationContext($request)['user'];
        abort_unless($submission->operator_user_id === (int) $user->getKey()
            || ($this->isBoss($user) && $this->operatorOptions()->contains('id', $submission->operator_user_id)), 403);

        return $discussion->respond($request, $submission, $user, 'operation');
    }

    public function storeLaunchComments(Request $request, DailyStoreLaunch $submission, SubmissionProgressDiscussion $discussion): Response
    {
        $user = $this->operationContext($request)['user'];
        abort_unless($submission->operator_user_id === (int) $user->getKey()
            || ($this->isBoss($user) && $this->operatorOptions()->contains('id', $submission->operator_user_id)), 403);

        return $discussion->respond($request, $submission, $user, 'operation');
    }

    public function storeStoreLaunch(Request $request): RedirectResponse
    {
        $context = $this->operationContext($request);
        $user = $context['user'];
        $isBoss = $this->isBoss($user);
        $operatorOptions = $isBoss ? $this->operatorOptions() : collect([$user]);
        $operatorId = $isBoss ? $request->integer('operator_user_id') : (int) $user->getKey();
        if ($isBoss) abort_unless($operatorId > 0 && $operatorOptions->contains('id', $operatorId), 422, '请选择有效的运营账号。');
        $operator = $operatorOptions->firstWhere('id', $operatorId) ?: $user;
        $operationDepartment = $this->assistantStoreOwners->boundBusinessDepartmentForUser($operator);
        abort_unless($operationDepartment !== null || $user->isAdministrator(), 422, '该运营账号未配置运营部门，无法提交下店需求。');
        $assistantDepartmentIds = $operationDepartment
            ? $this->assistantStoreOwners->assistantDepartmentIdsForOperationDepartment((int) $operationDepartment->getKey())
            : null;
        $projects = AssistantProject::query()->where('is_enabled', true)
            ->when($assistantDepartmentIds !== null, fn ($q) => $q->whereIn('assistant_department_id', $assistantDepartmentIds))
            ->with(['websiteSystems' => fn ($q) => $q->where('is_enabled', true)])
            ->get()->keyBy('id');
        $systems = AssistantWebsiteSystem::query()->where('is_enabled', true)
            ->when($assistantDepartmentIds !== null, fn ($q) => $q->whereIn('assistant_department_id', $assistantDepartmentIds))
            ->get()->keyBy('id');
        $system = $systems->get($request->integer('website_system_id'));
        $requiresEmail = $system && str_contains(mb_strtolower(trim($system->name)), 'shopline');
        $validated = $request->validate([
            'project_id' => ['required', 'integer', Rule::in($projects->keys()->all())],
            'website_system_id' => ['required', 'integer', Rule::in($systems->keys()->all())],
            'email' => [Rule::requiredIf($requiresEmail), 'nullable', 'string', 'max:191'],
            'remark' => ['nullable', 'string', 'max:2000'],
        ], ['email.required' => '选择 Shopline 建站系统时必须填写邮箱。']);
        $project = $projects->get((int) $validated['project_id']);
        $system = $systems->get((int) $validated['website_system_id']);
        abort_unless($project && $system && (int) $system->project_id === (int) $project->id, 422, '建站系统与所选项目不匹配。');
        app(\App\Portals\AssetManager\SubmissionNotificationService::class)->create(DailyStoreLaunch::class, [
            'operator_user_id' => $operator->id, 'operator_name' => $operator->name ?: $operator->username,
            'operation_department_id' => $operationDepartment?->id, 'operation_department_name' => $operationDepartment?->name,
            'assistant_department_id' => $project->assistant_department_id,
            'project_id' => $project->id, 'project_name' => $project->name,
            'website_system_id' => $system->id, 'website_system_name' => $system->name,
            'email' => $requiresEmail ? trim((string) $validated['email']) : null,
            'remark' => trim((string) ($validated['remark'] ?? '')), 'status' => DailyStoreLaunch::STATUS_PENDING,
        ]);
        return redirect()->route('operation.daily-submissions.index', ['type' => 'store-launch', 'operator_user_id' => $isBoss ? $operator->id : null])->with('success', '下店需求已提交。');
    }

    public function storeAdvertisingAccountAuthorization(Request $request): RedirectResponse
    {
        $context=$this->operationContext($request);$user=$context['user'];$isBoss=$this->isBoss($user);
        $operatorOptions=$isBoss?$this->operatorOptions():collect([$user]);$operatorId=$isBoss?$request->integer('operator_user_id'):(int)$user->id;
        if($isBoss)abort_unless($operatorId>0&&$operatorOptions->contains('id',$operatorId),422,'请选择有效的运营账号。');
        $operator=$operatorOptions->firstWhere('id',$operatorId)?:$user;$department=$this->assistantStoreOwners->boundBusinessDepartmentForUser($operator);
        abort_unless($department!==null||$user->isAdministrator(),422,'该账号未配置可提报的业务部门。');
        $assistantIds=$department?$this->assistantStoreOwners->assistantDepartmentIdsForOperationDepartment((int)$department->id):null;
        $agencies=AssistantAdvertisingAgency::query()->where('is_enabled',true)->when($assistantIds!==null,fn($q)=>$q->whereIn('assistant_department_id',$assistantIds))->with('advertisingMedia')->get()->keyBy('id');
        $data=$request->validate(['agency_id'=>['required','integer',Rule::in($agencies->keys()->all())],'account_name'=>['required','string','max:191'],'account_number'=>['required','string','max:191'],'new_email'=>['nullable','string','max:191'],'old_email'=>['nullable','string','max:191'],'old_email_abandoned'=>['nullable','boolean'],'remark'=>['nullable','string','max:2000']],['agency_id.required'=>'请选择广告代理和社媒。']);
        $agency=$agencies->get((int)$data['agency_id']);
        $oldEmail = trim((string) ($data['old_email'] ?? '')) ?: null;
        DailyAdvertisingAccountAuthorization::query()->create(['operator_user_id'=>$operator->id,'operator_name'=>$operator->name?:$operator->username,'operation_department_id'=>$department?->id,'operation_department_name'=>$department?->name,'assistant_department_id'=>$agency->assistant_department_id,'agency_id'=>$agency->id,'agency_name'=>$agency->name,'media_name'=>$agency->advertisingMedia?->name,'account_name'=>trim($data['account_name']),'account_number'=>trim($data['account_number']),'new_email'=>trim((string)($data['new_email']??''))?:null,'old_email'=>$oldEmail,'old_email_abandoned'=>$oldEmail ? (bool)($data['old_email_abandoned']??false) : false,'remark'=>trim((string)($data['remark']??''))?:null,'status'=>DailyAdvertisingAccountAuthorization::STATUS_PENDING]);
        return redirect()->route('operation.daily-submissions.index',['type'=>'advertising-account-authorization','operator_user_id'=>$isBoss?$operator->id:null])->with('success','广告账号授权需求已提交。');
    }

    public function storeAccountStoreTransfer(Request $request): RedirectResponse
    {
        $context = $this->operationContext($request); $user = $context['user']; $isBoss = $this->isBoss($user);
        $operatorOptions = $isBoss ? $this->operatorOptions() : collect([$user]);
        $operatorId = $isBoss ? $request->integer('operator_user_id') : (int) $user->id;
        if ($isBoss) abort_unless($operatorId > 0 && $operatorOptions->contains('id', $operatorId), 422, '请选择有效的运营账号。');
        $operator = $operatorOptions->firstWhere('id', $operatorId) ?: $user;
        $department = $this->assistantStoreOwners->boundBusinessDepartmentForUser($operator);
        abort_unless($department !== null || $user->isAdministrator(), 422, '该账号未配置可提报的业务部门。');
        $assistantIds = $department ? $this->assistantStoreOwners->assistantDepartmentIdsForOperationDepartment((int) $department->id) : null;
        $agencies = AssistantAdvertisingAgency::query()->where('is_enabled', true)->when($assistantIds !== null, fn ($q) => $q->whereIn('assistant_department_id', $assistantIds))->with('advertisingMedia')->get()->keyBy('id');
        $projects = AssistantProject::query()->where('is_enabled', true)->when($assistantIds !== null, fn ($q) => $q->whereIn('assistant_department_id', $assistantIds))->get()->keyBy('id');
        $systems = AssistantWebsiteSystem::query()->where('is_enabled', true)->when($assistantIds !== null, fn ($q) => $q->whereIn('assistant_department_id', $assistantIds))->get()->keyBy('id');
        $targetType = (string) $request->input('target_type');
        $actionType = (string) $request->input('action_type');
        $data = $request->validate([
            'target_type' => ['required', Rule::in(['account', 'store'])], 'action_type' => ['required', Rule::in([
                DailyAccountStoreTransfer::ACTION_DISCARD,
                DailyAccountStoreTransfer::ACTION_TRANSFER,
                DailyAccountStoreTransfer::ACTION_RESET_APPEAL,
            ])],
            'reason' => ['required', 'string', 'max:2000'],
            'reason_images' => ['nullable', 'array', 'max:5'],
            'reason_images.*' => ['image', 'mimes:jpg,jpeg,png,webp,gif', 'max:10240'],
            'agency_id' => [Rule::requiredIf($targetType === 'account'), 'nullable', 'integer', Rule::in($agencies->keys()->all())],
            'account_name' => [Rule::requiredIf($targetType === 'account'), 'nullable', 'string', 'max:191'],
            'account_number' => [Rule::requiredIf($targetType === 'account'), 'nullable', 'string', 'max:191'],
            'project_id' => [Rule::requiredIf($targetType === 'store'), 'nullable', 'integer', Rule::in($projects->keys()->all())],
            'website_system_id' => [Rule::requiredIf($targetType === 'store'), 'nullable', 'integer', Rule::in($systems->keys()->all())],
            'store_domain' => [Rule::requiredIf($targetType === 'store'), 'nullable', 'string', 'max:255'],
        ], ['reason.required' => match ($actionType) {
            DailyAccountStoreTransfer::ACTION_TRANSFER => '请填写转让理由。',
            DailyAccountStoreTransfer::ACTION_RESET_APPEAL => '请填写清零申诉理由。',
            default => '请填写弃用理由。',
        }]);
        $agency = $targetType === 'account' ? $agencies->get((int) $data['agency_id']) : null;
        $project = $targetType === 'store' ? $projects->get((int) $data['project_id']) : null;
        $system = $targetType === 'store' ? $systems->get((int) $data['website_system_id']) : null;
        if ($targetType === 'store') abort_unless($project && $system && (int) $system->project_id === (int) $project->id, 422, '建站系统与所选项目不匹配。');
        $reasonImages = collect($request->file('reason_images', []))->map(function ($image): array {
            return [
                'path' => $image->store('daily-account-store-transfers/'.now()->format('Y/m'), 'local'),
                'name' => $image->getClientOriginalName(),
                'mime' => $image->getMimeType(),
                'size' => $image->getSize(),
            ];
        })->values()->all();
        DailyAccountStoreTransfer::query()->create([
            'operator_user_id' => $operator->id, 'operator_name' => $operator->name ?: $operator->username,
            'operation_department_id' => $department?->id, 'operation_department_name' => $department?->name,
            'assistant_department_id' => $agency?->assistant_department_id ?: $project?->assistant_department_id,
            'target_type' => $targetType, 'action_type' => $actionType, 'reason' => trim($data['reason']), 'reason_images' => $reasonImages ?: null,
            'agency_id' => $agency?->id, 'agency_name' => $agency?->name, 'media_name' => $agency?->advertisingMedia?->name,
            'account_name' => isset($data['account_name']) ? trim((string) $data['account_name']) : null,
            'account_number' => isset($data['account_number']) ? trim((string) $data['account_number']) : null,
            'project_id' => $project?->id, 'project_name' => $project?->name, 'website_system_id' => $system?->id,
            'website_system_name' => $system?->name, 'store_domain' => isset($data['store_domain']) ? trim((string) $data['store_domain']) : null,
            'status' => DailyAccountStoreTransfer::STATUS_PENDING,
        ]);
        return redirect()->route('operation.daily-submissions.index', ['type' => 'account-store-transfer', 'operator_user_id' => $isBoss ? $operator->id : null])->with('success', '账号/店铺弃用转让需求已提交。');
    }

    private function renewalSubmissionContext(Request $request): array
    {
        $context = $this->operationContext($request);
        $user = $context['user'];
        $isBoss = $this->isBoss($user);
        $operatorOptions = $isBoss ? $this->operatorOptions() : collect([$user]);
        $operatorId = $isBoss ? $request->integer('operator_user_id') : (int) $user->id;
        if ($isBoss) abort_unless($operatorId > 0 && $operatorOptions->contains('id', $operatorId), 422, '请选择有效的运营账号。');
        $operator = $operatorOptions->firstWhere('id', $operatorId) ?: $user;
        $department = $this->assistantStoreOwners->boundBusinessDepartmentForUser($operator);
        abort_unless($department !== null || $user->isAdministrator(), 422, '该账号未配置可提报的业务部门。');

        $assistantIds = $department
            ? $this->assistantStoreOwners->assistantDepartmentIdsForOperationDepartment((int) $department->id)
            : null;
        $projects = AssistantProject::query()->where('is_enabled', true)
            ->when($assistantIds !== null, fn ($query) => $query->whereIn('assistant_department_id', $assistantIds))
            ->get()->keyBy('id');

        return [$operator, $department, $projects, $isBoss];
    }

    private function shoplineStores(AdminUser $operator): Builder
    {
        return AssistantDomainStore::query()
            ->select(['id', 'shop_name', 'domain', 'project', 'shop_status'])
            ->where('owner_user_id', $operator->getKey())
            ->where('site_builder', 'shopline')
            ->where('shop_name', '<>', '')
            ->where('domain', '<>', '');
    }

    public function storeShoplineRenewal(Request $request): RedirectResponse
    {
        [$operator, $department, $projects, $isBoss] = $this->renewalSubmissionContext($request);
        $data = $request->validate([
            'assistant_project_id' => ['required', 'integer', Rule::in($projects->keys()->all())],
            'item_name' => ['required', Rule::in(DailyShoplineRenewal::ITEMS)],
            'store_id' => ['required', 'integer', 'min:1'],
            'remark' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'assistant_project_id' => '所属项目', 'item_name' => '续费内容',
            'store_id' => '店铺', 'remark' => '备注',
        ]);

        $store = $this->shoplineStores($operator)->find($data['store_id']);
        if (!$store) {
            throw ValidationException::withMessages(['store_id' => '店铺已不可用，请刷新后重新选择自己的 shopline 店铺。']);
        }
        $project = $projects->get((int) $data['assistant_project_id']);
        if (filled($store->project) && trim($store->project) !== trim($project->name)) {
            throw ValidationException::withMessages(['assistant_project_id' => '店铺所属项目与所选项目不一致，请核对店铺归属。']);
        }
        unset($data['store_id']);

        DailyShoplineRenewal::create([
            'store_name' => $store->shop_name,
            'domain' => $store->domain,
            ...$data,
            'operator_user_id' => $operator->id,
            'operator_name' => $operator->name ?: $operator->username,
            'operation_department_id' => $department?->id,
            'operation_department_name' => $department?->name,
            'project_name' => $project->name,
            'status' => DailyShoplineRenewal::STATUS_PENDING,
        ]);

        return redirect()->route('operation.daily-submissions.index', [
            'type' => 'shopline-renewal', 'operator_user_id' => $isBoss ? $operator->id : null,
        ])->with('success', 'shopline需求已提交。');
    }

    public function storePurchaseRenewal(Request $request): RedirectResponse
    {
        [$operator, $department, $projects, $isBoss] = $this->renewalSubmissionContext($request);
        $requestType = (string) $request->input('request_type');
        $allowedItems = $requestType === DailyPurchaseRenewal::TYPE_RENEWAL
            ? DailyPurchaseRenewal::RENEWAL_ITEMS
            : DailyPurchaseRenewal::PURCHASE_ITEMS;
        $data = $request->validate([
            'assistant_project_id' => ['required', 'integer', Rule::in($projects->keys()->all())],
            'request_type' => ['required', Rule::in([DailyPurchaseRenewal::TYPE_PURCHASE, DailyPurchaseRenewal::TYPE_RENEWAL])],
            'item_name' => ['required', Rule::in($allowedItems)],
            'remark' => ['nullable', 'string', 'max:2000'],
        ], [
            'request_type.required' => '请选择采购或续费。',
            'item_name.required' => '请选择具体项目。',
            'item_name.in' => '所选项目与采购/续费类型不匹配。',
        ]);
        $project = $projects->get((int) $data['assistant_project_id']);

        DailyPurchaseRenewal::query()->create([
            'operator_user_id' => $operator->id,
            'operator_name' => $operator->name ?: $operator->username,
            'operation_department_id' => $department?->id,
            'operation_department_name' => $department?->name,
            'assistant_project_id' => $project->id,
            'project_name' => $project->name,
            'request_type' => $data['request_type'],
            'item_name' => $data['item_name'],
            'remark' => trim((string) ($data['remark'] ?? '')) ?: null,
            'status' => DailyPurchaseRenewal::STATUS_PENDING,
        ]);

        return redirect()->route('operation.daily-submissions.index', [
            'type' => 'purchase-renewal', 'operator_user_id' => $isBoss ? $operator->id : null,
        ])->with('success', '采购/续费需求已提交。');
    }

    /** @param array{portal:mixed,user:\App\Models\AdminUser} $context */
    private function advertisingRecharge(Request $request, array $context): View
    {
        $now = now('Asia/Shanghai');
        $user = $context['user'];
        $isBoss = $this->isBoss($user);
        $operatorOptions = $isBoss ? $this->operatorOptions() : collect([$user]);
        $operatorId = $isBoss
            ? (int) ($request->integer('operator_user_id') ?: $operatorOptions->first()?->getKey())
            : (int) $user->getKey();
        $operator = $operatorOptions->firstWhere('id', $operatorId) ?: $user;
        $operationDepartment = $this->assistantStoreOwners->boundBusinessDepartmentForUser($operator);
        $assistantDepartmentIds = $operationDepartment
            ? $this->assistantStoreOwners->assistantDepartmentIdsForOperationDepartment((int) $operationDepartment->getKey())
            : ($user->isAdministrator() ? null : []);
        $advertisingAgencyGroups = AssistantAdvertisingAgency::enabledGroups($assistantDepartmentIds);

        return view('portals.operation.daily-submissions.advertising-recharge', [
            'portal' => $context['portal']->loadMissing('menus'),
            'user' => $user,
            'isBoss' => $isBoss,
            'operatorOptions' => $operatorOptions,
            'selectedOperator' => $operator,
            'advertisingAgencyGroups' => $advertisingAgencyGroups,
            'accountHistoryMatches' => $this->advertisingRechargeAccountMatches(
                collect($advertisingAgencyGroups)->flatten(1)->pluck('key')->map(fn ($id) => (int) $id)->all()
            ),
            'rechargeSubmissionClosed' => $now->greaterThanOrEqualTo($now->copy()->setTime(15, 0)),
            'rechargeSubmissionCutoff' => $now->copy()->setTime(15, 0)->format('Y-m-d H:i'),
            'history' => DailyAdvertisingRecharge::query()
                ->where('operator_user_id', $operator->getKey())
                ->latest('report_date')->latest('id')->paginate($this->historyPerPage($request))->withQueryString(),
        ]);
    }

    /** @param array{portal:mixed,user:\App\Models\AdminUser} $context */
    private function accountOpening(Request $request, array $context): View
    {
        $user = $context['user'];
        $isBoss = $this->isBoss($user);
        $operatorOptions = $isBoss ? $this->operatorOptions() : collect([$user]);
        $operatorId = $isBoss ? (int) ($request->integer('operator_user_id') ?: $operatorOptions->first()?->getKey()) : (int) $user->getKey();
        $operator = $operatorOptions->firstWhere('id', $operatorId) ?: $user;
        $operationDepartment = $this->assistantStoreOwners->boundBusinessDepartmentForUser($operator);
        $assistantDepartmentIds = $operationDepartment
            ? $this->assistantStoreOwners->assistantDepartmentIdsForOperationDepartment((int) $operationDepartment->getKey())
            : ($user->isAdministrator() ? null : []);

        $groups = AssistantAdvertisingAgency::enabledGroups($assistantDepartmentIds);
        foreach ($groups as $agency => $options) {
            foreach ($options as $index => $option) {
                $groups[$agency][$index]['openingType'] = $this->accountOpeningMediaType($option['media']);
            }
        }

        return view('portals.operation.daily-submissions.account-opening', [
            'portal' => $context['portal']->loadMissing('menus'),
            'user' => $user,
            'isBoss' => $isBoss,
            'operatorOptions' => $operatorOptions,
            'selectedOperator' => $operator,
            'projects' => AssistantProject::query()->where('is_enabled', true)
                ->when($assistantDepartmentIds !== null, fn ($query) => $query->whereIn('assistant_department_id', $assistantDepartmentIds))
                ->orderBy('sort')->orderBy('id')->get(),
            'advertisingAgencyGroups' => $groups,
            'history' => DailyAccountOpening::with('latestComment')->withCount('comments')->where('operator_user_id', $operator->getKey())->latest('id')->paginate($this->historyPerPage($request))->withQueryString(),
        ]);
    }

    private function storeLaunch(Request $request, array $context): View
    {
        $user = $context['user']; $isBoss = $this->isBoss($user);
        $operatorOptions = $isBoss ? $this->operatorOptions() : collect([$user]);
        $operatorId = $isBoss ? (int) ($request->integer('operator_user_id') ?: $operatorOptions->first()?->id) : (int) $user->id;
        $operator = $operatorOptions->firstWhere('id', $operatorId) ?: $user;
        $operationDepartment = $this->assistantStoreOwners->boundBusinessDepartmentForUser($operator);
        $assistantDepartmentIds = $operationDepartment ? $this->assistantStoreOwners->assistantDepartmentIdsForOperationDepartment((int) $operationDepartment->id) : ($user->isAdministrator() ? null : []);
        $projects = AssistantProject::query()->where('is_enabled', true)
            ->when($assistantDepartmentIds !== null, fn ($q) => $q->whereIn('assistant_department_id', $assistantDepartmentIds))
            ->with(['websiteSystems' => fn ($q) => $q->where('is_enabled', true)->orderBy('sort')->orderBy('id')])
            ->orderBy('sort')->orderBy('id')->get();
        return view('portals.operation.daily-submissions.store-launch', [
            'portal'=>$context['portal']->loadMissing('menus'),'user'=>$user,'isBoss'=>$isBoss,
            'operatorOptions'=>$operatorOptions,'selectedOperator'=>$operator,'projects'=>$projects,
            'history'=>DailyStoreLaunch::with('latestComment')->withCount('comments')->where('operator_user_id',$operator->id)->latest('id')->paginate($this->historyPerPage($request))->withQueryString(),
        ]);
    }

    private function advertisingAccountAuthorization(Request $request, array $context): View
    {
        $user=$context['user'];$isBoss=$this->isBoss($user);$operatorOptions=$isBoss?$this->operatorOptions():collect([$user]);$operatorId=$isBoss?(int)($request->integer('operator_user_id')?:$operatorOptions->first()?->id):(int)$user->id;$operator=$operatorOptions->firstWhere('id',$operatorId)?:$user;
        $department=$this->assistantStoreOwners->boundBusinessDepartmentForUser($operator);$assistantIds=$department?$this->assistantStoreOwners->assistantDepartmentIdsForOperationDepartment((int)$department->id):($user->isAdministrator()?null:[]);
        return view('portals.operation.daily-submissions.advertising-account-authorization',['portal'=>$context['portal']->loadMissing('menus'),'user'=>$user,'isBoss'=>$isBoss,'operatorOptions'=>$operatorOptions,'selectedOperator'=>$operator,'advertisingAgencyGroups'=>AssistantAdvertisingAgency::enabledGroups($assistantIds),'history'=>DailyAdvertisingAccountAuthorization::query()->where('operator_user_id',$operator->id)->latest('id')->paginate($this->historyPerPage($request))->withQueryString()]);
    }

    private function accountStoreTransfer(Request $request, array $context): View
    {
        $user = $context['user']; $isBoss = $this->isBoss($user); $operatorOptions = $isBoss ? $this->operatorOptions() : collect([$user]);
        $operatorId = $isBoss ? (int) ($request->integer('operator_user_id') ?: $operatorOptions->first()?->id) : (int) $user->id;
        $operator = $operatorOptions->firstWhere('id', $operatorId) ?: $user;
        $department = $this->assistantStoreOwners->boundBusinessDepartmentForUser($operator);
        $assistantIds = $department ? $this->assistantStoreOwners->assistantDepartmentIdsForOperationDepartment((int) $department->id) : ($user->isAdministrator() ? null : []);
        $projects = AssistantProject::query()->where('is_enabled', true)->when($assistantIds !== null, fn ($q) => $q->whereIn('assistant_department_id', $assistantIds))->with(['websiteSystems' => fn ($q) => $q->where('is_enabled', true)->orderBy('sort')->orderBy('id')])->orderBy('sort')->orderBy('id')->get();
        return view('portals.operation.daily-submissions.account-store-transfer', [
            'portal' => $context['portal']->loadMissing('menus'), 'user' => $user, 'isBoss' => $isBoss,
            'operatorOptions' => $operatorOptions, 'selectedOperator' => $operator,
            'advertisingAgencyGroups' => AssistantAdvertisingAgency::enabledGroups($assistantIds), 'projects' => $projects,
            'history' => DailyAccountStoreTransfer::query()->where('operator_user_id', $operator->id)->latest('id')->paginate($this->historyPerPage($request))->withQueryString(),
        ]);
    }

    private function renewalForm(Request $request, array $context, string $type): View
    {
        $user = $context['user'];
        $isBoss = $this->isBoss($user);
        $operatorOptions = $isBoss ? $this->operatorOptions() : collect([$user]);
        $operatorId = $isBoss ? (int) ($request->integer('operator_user_id') ?: $operatorOptions->first()?->id) : (int) $user->id;
        $operator = $operatorOptions->firstWhere('id', $operatorId) ?: $user;
        $department = $this->assistantStoreOwners->boundBusinessDepartmentForUser($operator);
        $assistantIds = $department
            ? $this->assistantStoreOwners->assistantDepartmentIdsForOperationDepartment((int) $department->id)
            : ($user->isAdministrator() ? null : []);
        $projects = AssistantProject::query()->where('is_enabled', true)
            ->when($assistantIds !== null, fn ($query) => $query->whereIn('assistant_department_id', $assistantIds))
            ->orderBy('sort')->orderBy('id')->get();

        $shopline = $type === 'shopline-renewal';
        $history = $shopline ? DailyShoplineRenewal::query() : DailyPurchaseRenewal::query();

        return view('portals.operation.daily-submissions.'.$type, [
            'portal' => $context['portal']->loadMissing('menus'), 'user' => $user, 'isBoss' => $isBoss,
            'operatorOptions' => $operatorOptions, 'selectedOperator' => $operator,
            'projects' => $projects,
            'purchaseItems' => DailyPurchaseRenewal::PURCHASE_ITEMS,
            'renewalItems' => DailyPurchaseRenewal::RENEWAL_ITEMS,
            'shoplineItems' => DailyShoplineRenewal::ITEMS,
            'shoplineStores' => $shopline ? $this->shoplineStores($operator)->orderBy('shop_name')->get() : null,
            'history' => $history->where('operator_user_id', $operator->id)
                ->latest('id')->paginate($this->historyPerPage($request))->withQueryString(),
        ]);
    }

    private function historyPerPage(Request $request): int
    {
        $perPage = (int) $request->input('per_page', 20);

        return in_array($perPage, [20, 50, 100], true) ? $perPage : 20;
    }

    private function accountOpeningMediaType(string $media): string
    {
        $normalized = mb_strtolower((string) preg_replace('/[\s_-]+/u', '', trim($media)));
        if (str_contains($normalized, 'facebook') || str_contains($normalized, '脸书')) return 'facebook';
        if (str_contains($normalized, 'tiktok') || str_contains($normalized, '抖音')) return 'tiktok';
        if (str_contains($normalized, 'google') || str_contains($normalized, '谷歌')) return 'google';
        if (str_contains($normalized, 'bigo') || str_contains($normalized, 'mediago') || str_contains($normalized, 'applovin')) return 'email';
        return 'other';
    }

    /** @return array<string, array{by_number: array<string, list<string>>}> */
    private function advertisingRechargeAccountMatches(array $agencyIds): array
    {
        $allowed = array_fill_keys(array_map(fn ($id) => (string) (int) $id, $agencyIds), true);
        $matches = [];
        $agencyIdsByName = AssistantAdvertisingAgency::query()
            ->whereIn('id', $agencyIds)
            ->get(['id', 'name'])
            ->mapWithKeys(fn (AssistantAdvertisingAgency $agency) => [mb_strtolower(trim($agency->name)) => (string) $agency->id]);

        // The advertising rows in operation reports are the authoritative account source.
        // They take precedence over recharge history, which may itself contain a typo.
        OperationReport::query()
            ->where('status', OperationReport::STATUS_APPROVED)
            ->orderBy('id')
            ->get(['advertising_rows'])
            ->each(function (OperationReport $report) use (&$matches, $agencyIdsByName): void {
                foreach ($report->advertising_rows ?? [] as $entry) {
                    $agencyId = $agencyIdsByName->get(mb_strtolower(trim((string) ($entry['agency'] ?? ''))));
                    $name = trim((string) ($entry['account_name'] ?? ''));
                    $number = trim((string) ($entry['account_number'] ?? ''));
                    if (! $agencyId || $name === '' || $number === '') continue;
                    $matches[$agencyId]['by_number'][mb_strtolower($number)][] = $name;
                }
            });

        DailyAdvertisingRecharge::query()->orderBy('id')->get(['entries', 'status'])->each(function (DailyAdvertisingRecharge $submission) use (&$matches, $allowed): void {
            foreach ($submission->entries ?? [] as $entry) {
                $entryStatus = (string) ($entry['status'] ?? (
                    $submission->status === DailyAdvertisingRecharge::STATUS_PROCESSED
                        ? DailyAdvertisingRecharge::STATUS_PROCESSED
                        : DailyAdvertisingRecharge::STATUS_PENDING
                ));
                if ($entryStatus !== DailyAdvertisingRecharge::STATUS_PROCESSED) continue;

                $agencyId = (string) (int) ($entry['agency_id'] ?? 0);
                $name = trim((string) ($entry['account_name'] ?? ''));
                $number = trim((string) ($entry['account_number'] ?? ''));
                if (! isset($allowed[$agencyId]) || $name === '' || $number === '') continue;
                $numberKey = mb_strtolower($number);
                if (! isset($matches[$agencyId]['by_number'][$numberKey])) {
                    $matches[$agencyId]['by_number'][$numberKey][] = $name;
                }
            }
        });
        foreach ($matches as &$match) {
            foreach ($match['by_number'] as &$values) $values = array_values(array_unique($values));
            unset($values);
        }
        unset($match);
        return $matches;
    }

    private function isBoss(AdminUser $user): bool
    {
        return $user->isAdministrator() || strcasecmp((string) $user->username, 'kky_boss') === 0;
    }

    private function operatorOptions()
    {
        return $this->assistantStoreOwners->usersInBoundBusinessDepartments();
    }

    /** @return array{portal:mixed,user:\App\Models\AdminUser} */
    private function operationContext(Request $request): array
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            abort($context->getStatusCode());
        }
        $this->assertDailyReportPortal($context['portal']);

        return $context;
    }

    private function assertDailyReportPortal($portal): void
    {
        abort_unless((string) $portal->code === self::DAILY_REPORT_PORTAL_CODE, 403);
    }
}
