<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Portals\Assistant\StoreOperations;
use App\Portals\Assistant\StoreBatchReview;
use App\Models\AssistantDomainStoreOperationHistory as Operation;
use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\AssistantDomainStoreChangeLog;
use App\Models\AssistantDomainStoreQuickOption;
use App\Models\Department;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantDomainCheckService;
use App\Portals\Assistant\AssistantDomainStoreHistoryService;
use App\Portals\Assistant\AssistantDomainStorePermissions;
use App\Portals\Assistant\DomainStoreSaveDiagnostic;
use App\Portals\Assistant\AssistantEmailPurchaseSyncService;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\AssistantStoreOwnerService;
use App\Portals\Assistant\AssistantStoreOwnerTimelineService;
use App\Portals\Assistant\AssistantStoreTeamService;
use App\Portals\Assistant\AssistantDomainStoreSpreadsheetService;
use App\Portals\Logistics\ShopifyOrderSyncService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class DomainStoreController extends Controller
{
    private const FILTER_UNMATCHED = '__unmatched__';

    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly AssistantPortalAuthorizationService $authorization,
        private readonly AssistantDomainStoreHistoryService $history,
        private readonly AssistantDomainStoreSpreadsheetService $spreadsheets,
        private readonly AssistantDomainCheckService $domainChecks,
        private readonly AssistantEmailPurchaseSyncService $emailPurchases,
        private readonly AssistantStoreOwnerService $storeOwners,
        private readonly AssistantStoreOwnerTimelineService $ownerTimeline,
        private readonly AssistantStoreTeamService $storeTeams,
        private readonly ShopifyOrderSyncService $shopify,
        private readonly AssistantDomainStorePermissions $permissions,
    ) {
    }

    public function index(Request $request): Response|View
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        $filters = $this->filters($request);
        $asOf = now()->utc();
        $stores = $this->storeQuery($context['user'], $filters)
            ->addSelect(['original_shop_name' => $this->history->originalXshoppyNameQuery()])
            ->with([
                'ownerUser:id,name,username', 'ownerDepartment:id,name', 'ownerOperationDepartment:id,name',
                'ownerHistories' => fn ($query) => $query
                    ->select(['id', 'assistant_domain_store_id', 'owner_user_id', 'operation_department_id', 'effective_from'])
                    ->where('effective_from', '<=', $asOf)
                    ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>', $asOf))
                    ->orderByDesc('effective_from')->orderByDesc('id'),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page'])
            ->withQueryString();
        $emailPurchaseStatuses = $this->emailPurchases->statusesForStores($stores->getCollection());
        $latestFieldChanges = $this->history->latestFieldChanges($stores->getCollection()->modelKeys());
        $stores->getCollection()->each(function (AssistantDomainStore $store) use ($emailPurchaseStatuses): void {
            $assignment = $store->ownerHistories->first();
            if ($assignment && $this->matchesCurrentOwnership($store, $assignment->owner_user_id, $assignment->operation_department_id)) {
                $store->setAttribute('list_owner_effective_at', $assignment->effective_from->timezone('Asia/Shanghai')->format('Y-m-d H:i:s'));
            }
            $store->setAttribute('email_purchase_sync_status', $emailPurchaseStatuses[$store->getKey()]);
        });
        $storeActions = $this->permissions->forUser($context['user']);
        $canManageStoreOwnership = $storeActions['edit'] && $this->authorization->canAssignStoreOwners($context['user']);
        $canConfigureStoreOwnership = $this->authorization->canManageAllDomainStores($context['user']);
        $domainRenewalReminderStores = $this->scopedStoreQuery($context['user'])
            ->with([
                'ownerUser:id,name,username,employment_status,resigned_at',
                'ownerHistories' => fn ($query) => $query
                    ->select(['id', 'assistant_domain_store_id', 'owner_name_snapshot', 'effective_from', 'effective_to'])
                    ->whereNull('effective_to')
                    ->orderByDesc('effective_from'),
            ])
            ->dueForDomainRenewal()
            ->orderBy('domain_expires_at')
            ->orderBy('domain')
            ->get();
        $assistantChildDepartments = $this->authorization->assistantChildDepartments();
        $operationScopeMap = $canConfigureStoreOwnership
            ? $this->storeOwners->scopeMap()
            : [];
        return view('portals.assistant.domain-stores.index', [
            ...$this->viewContext($context),
            ...$this->storeOptionLabels(),
            'stores' => $stores,
            'latestFieldChanges' => $latestFieldChanges,
            'filters' => $filters,
            'filterChoices' => $this->visibleStoreFilterChoices($context['user']),
            'canManage' => $this->authorization->canManageDomainStores($context['user']),
            'canSeeOrderAlerts' => $this->authorization->isAssistantDepartmentMember($context['user']),
            'storeActions' => $storeActions,
            'departmentOperationPermissions' => $canConfigureStoreOwnership
                ? $this->permissions->forConfiguration($context['user'])
                : [],
            'domainRenewalReminderStores' => $domainRenewalReminderStores,
            'canManageDepartmentAccess' => $this->authorization->canManageAllDomainStores($context['user']),
            'canManageStoreOwnership' => $canManageStoreOwnership,
            'canConfigureStoreOwnership' => $canConfigureStoreOwnership,
            'canSyncEmailPurchases' => $this->emailPurchases->canSynchronize($context['user']),
            'assistantChildDepartments' => $assistantChildDepartments,
            'ownerAssignableOperationDepartments' => $canManageStoreOwnership
                ? $this->assignableOperationDepartments($context['user'])
                : collect(),
            'operationDepartments' => $canConfigureStoreOwnership
                ? $this->storeOwners->scopeConfigurationDepartments()
                : collect(),
            'selectableOperationDepartmentIds' => $canConfigureStoreOwnership
                ? $this->storeOwners->selectableScopeConfigurationDepartments()->pluck('id')->map(static fn ($id): int => (int) $id)->all()
                : [],
            'operationScopeMap' => $operationScopeMap,
            'domainCheckLabels' => AssistantDomainStore::domainCheckLabels(),
            'shopStatusLabels' => AssistantDomainStore::shopStatusLabels(),
        ]);
    }

    public function updateDepartmentOperationPermissions(Request $request, int $department): RedirectResponse
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            abort(403);
        }

        abort_unless($this->authorization->canManageAllDomainStores($context['user']), 403);
        $actions = AssistantDomainStorePermissions::ACTIONS;
        $rules = ['permissions' => ['required', 'array:'.implode(',', $actions)]];
        $attributes = [];
        foreach ($actions as $action) {
            $rules['permissions.'.$action] = ['required', 'boolean'];
            $attributes['permissions.'.$action] = __('assistant.domain_stores.operation_permissions.'.$action);
        }
        $validated = $request->validate($rules, [], $attributes);

        $this->permissions->save($context['user'], $department, $validated['permissions']);

        return redirect()->route('assistant.domain-stores.index')
            ->with('success', __('assistant.domain_stores.operation_permissions.saved'));
    }

    public function syncEmailPurchases(Request $request): RedirectResponse
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            abort(403);
        }

        abort_unless($this->emailPurchases->canSynchronize($context['user']), 403);

        try {
            $result = $this->emailPurchases->synchronize($context['user']);
        } catch (\LogicException $exception) {
            $message = match ($exception->getMessage()) {
                'email_purchase_source_not_configured' => __('assistant.domain_stores.messages.email_purchase_source_not_configured'),
                'email_purchase_source_token_missing' => __('assistant.domain_stores.messages.email_purchase_source_token_missing'),
                'email_purchase_storage_not_ready' => __('assistant.domain_stores.messages.email_purchase_storage_not_ready'),
                default => __('assistant.domain_stores.messages.email_purchase_sync_failed'),
            };

            return $this->domainStoresIndexRedirect($request)->with('error', $message);
        } catch (\Throwable) {
            return $this->domainStoresIndexRedirect($request)
                ->with('error', __('assistant.domain_stores.messages.email_purchase_sync_failed'));
        }

        $message = $result['scoped']
            ? 'assistant.domain_stores.messages.email_purchase_sync_scoped'
            : 'assistant.domain_stores.messages.email_purchase_sync_completed';

        return $this->domainStoresIndexRedirect($request)->with('success', __($message, [
            'source' => $result['source_count'],
            'matched' => $result['matched_store_count'],
            'unmatched' => $result['unmatched_store_count'],
        ]));
    }

    public function emailPurchaseStatus(Request $request): JsonResponse
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            abort(403);
        }

        $this->authorization->ensureCanManageDomainStores($context['user']);
        $validated = $request->validate(['email' => ['nullable', 'email', 'max:191']]);
        $status = $this->emailPurchases->statusFor($validated['email'] ?? null);
        $labels = $this->emailPurchases->statusLabels();

        return response()->json([
            'status' => $status,
            'label' => $labels[$status] ?? $labels[AssistantEmailPurchaseSyncService::STATUS_UNSYNCED],
            'purchased' => $status === AssistantEmailPurchaseSyncService::STATUS_CURRENT,
        ]);
    }

    public function updateDomainRenewalReminder(Request $request, AssistantDomainStore $domainStore): RedirectResponse
    {
        $context = $this->portalContext($request);
        if ($context instanceof Response) {
            abort(403);
        }

        $this->permissions->ensureAllowed($context['user'], 'edit');
        abort_unless($this->scopedStoreQuery($context['user'])->whereKey($domainStore->getKey())->exists(), 403);
        $data = $request->validate([
            'exempt' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $exempt = (bool) $data['exempt'];
        $reason = trim((string) ($data['reason'] ?? ''));

        $domainStore->forceFill([
            'domain_renewal_reminder_exempt' => $exempt,
            'domain_renewal_reminder_exempt_reason' => $exempt && $reason !== '' ? $reason : null,
            'domain_renewal_reminder_exempted_by' => $exempt ? $context['user']->getKey() : null,
            'domain_renewal_reminder_exempted_at' => $exempt ? now() : null,
        ])->save();

        return back()->with('success', $exempt
            ? '该店铺域名已设置为无需续费，并已从到期提醒中隐藏。'
            : '已恢复该店铺的域名续费提醒。');
    }

    public function export(Request $request): Response
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        $this->permissions->ensureAllowed($context['user'], 'export');
        $validated = $request->validate([
            'scope' => ['required', 'in:selected,filtered'],
            'selected_ids' => ['required_if:scope,selected', 'array'],
            'selected_ids.*' => ['integer', 'distinct'],
        ]);
        $query = $this->storeQuery($context['user'], $this->filters($request));

        if ($validated['scope'] === 'selected') {
            $query->whereKey($validated['selected_ids'] ?? []);
        }

        $stores = $query->with('ownerUser:id,name,username')->orderByDesc('created_at')->orderByDesc('id')->get();

        if ($stores->isEmpty()) {
            throw ValidationException::withMessages([
                'scope' => __('assistant.domain_stores.export.none'),
            ]);
        }

        return $this->spreadsheets->exportResponse($stores);
    }

    public function importTemplate(Request $request): Response
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        $this->permissions->ensureAllowed($context['user'], 'import');

        return $this->spreadsheets->templateResponse();
    }

    public function import(Request $request): Response|RedirectResponse
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        $this->permissions->ensureAllowed($context['user'], 'import');
        $departmentAccess = $this->departmentAccessForRequest($request, $context['user']);
        $request->validate([
            'import_file' => [
                'required',
                'file',
                'max:10240',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $extension = strtolower((string) $value->getClientOriginalExtension());

                    if (!in_array($extension, ['csv', 'xls', 'xlsx'], true)) {
                        $fail(__('assistant.domain_stores.import.invalid_extension'));
                    }
                },
            ],
        ]);

        try {
            $rows = $this->spreadsheets->readImportFile($request->file('import_file'));
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['import_file' => $exception->getMessage()]);
        }

        $result = DB::connection(config('admin.database.connection') ?: config('database.default'))
            ->transaction(function () use ($rows, $context, $departmentAccess): array {
                $created = 0;
                $errors = [];
                $webhookCandidates = [];

                foreach ($rows as $row) {
                    $validator = Validator::make($row['data'], $this->importRules());

                    if ($validator->fails()) {
                        $errors[] = [
                            'row' => $row['row'],
                            'issues' => $this->formatImportValidationIssues($row['data'], $validator->failed()),
                        ];

                        continue;
                    }

                    try {
                        $data = $this->normalizeValidatedData($validator->validated());
                        // Imports must use the same option sources as the create form.
                        // Even users who can maintain quick options must add the option first
                        // instead of introducing a new value implicitly through Excel.
                        $this->ensureQuickOptionValuesAreAllowed($data, $context['user'], null, '', false);
                    } catch (ValidationException $exception) {
                        $errors[] = [
                            'row' => $row['row'],
                            'issues' => $this->formatImportExceptionIssues($row['data'], $exception),
                        ];
                        continue;
                    }

                    $ownerRequest = new Request($data);
                    $ownerUserId = null;
                    $ownerOperationDepartmentId = null;

                    // Ownership is intentionally optional for imports. If either ownership
                    // field is supplied, validate the complete pair using the create flow.
                    if (filled($data['owner_user_id'] ?? null) || filled($data['operation_department_id'] ?? null)) {
                        try {
                            $ownerUserId = $this->ownerAssignmentForRequest($ownerRequest, $context['user'], includeDisabled: false);
                            $ownerOperationDepartmentId = $this->ownerOperationDepartmentIdForRequest(
                                $ownerRequest,
                                null,
                                $ownerUserId,
                            );
                        } catch (ValidationException $exception) {
                            $errors[] = [
                                'row' => $row['row'],
                                'issues' => $this->formatImportExceptionIssues($data, $exception),
                            ];
                            continue;
                        }
                    }
                    unset($data['owner_user_id'], $data['operation_department_id']);

                    if ($this->storeDomainPairExists($data)) {
                        $errors[] = [
                            'row' => $row['row'],
                            'issues' => [$this->duplicateStoreDomainImportIssue($data)],
                        ];

                        continue;
                    }

                    $store = new AssistantDomainStore($data);
                    $store->owner_user_id = $ownerUserId;
                    $store->owner_operation_department_id = $ownerOperationDepartmentId;
                    $this->storeTeams->populate($store);
                    $store->owner_department_id = $departmentAccess['owner_department_id'];
                    $this->setLastOperator($store, $context['user']);
                    $store->save();
                    $this->syncDepartmentAccess($store, $departmentAccess['department_ids']);
                    $this->ownerTimeline->ensureBaseline($store, $context['user']);
                    app(StoreOperations::class)->baseline($store, now(), $context['user'], 'import');
                    $this->history->recordImported($store, $context['user']);
                    $webhookCandidates[] = ['row' => $row['row'], 'store' => $store];
                    $created++;
                }

                return compact('created', 'errors', 'webhookCandidates');
            });

        foreach ($result['webhookCandidates'] as $candidate) {
            $webhook = $this->autoRegisterWebhook($candidate['store'], $context['user']);
            if ($webhook['attempted'] && !$webhook['webhook_active']) {
                $result['errors'][] = [
                    'row' => $candidate['row'],
                    'issues' => [[
                        'field' => 'Shopify Webhook',
                        'value' => (string) $candidate['store']->shop_name,
                        'reason' => '店铺已导入，但 Webhook 自动登记失败。',
                        'hint' => $webhook['webhook_error'] ?: '请在 Shopify 店铺同步页重新登记 Webhook。',
                    ]],
                ];
            }
        }

        return redirect()
            ->route('assistant.domain-stores.index')
            ->with('success', __('assistant.domain_stores.import.success', ['count' => $result['created']]))
            ->with('import_errors', $result['errors']);
    }

    public function addQuickOption(Request $request): Response|JsonResponse
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        $this->permissions->ensureAllowed($context['user'], 'edit');
        $this->authorization->ensureCanManageQuickOptions($context['user']);
        $rawValue = $request->input('value');

        if (is_scalar($rawValue)) {
            $request->merge(['value' => trim((string) $rawValue)]);
        }

        $validated = $request->validate([
            'field' => ['required', 'string', Rule::in(array_diff(AssistantDomainStoreQuickOption::supportedFields(), ['team']))],
            'value' => ['required', 'string', 'max:100'],
        ]);

        $option = AssistantDomainStoreQuickOption::query()->firstOrCreate([
            'field' => $validated['field'],
            'value' => $validated['value'],
        ]);

        return response()->json([
            'option' => [
                'field' => $option->field,
                'value' => $option->value,
            ],
        ]);
    }

    public function removeQuickOption(Request $request): Response|JsonResponse
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        $this->permissions->ensureAllowed($context['user'], 'edit');
        $this->authorization->ensureCanManageQuickOptions($context['user']);
        $rawValue = $request->input('value');

        if (is_scalar($rawValue)) {
            $request->merge(['value' => trim((string) $rawValue)]);
        }

        $validated = $request->validate([
            'field' => ['required', 'string', Rule::in(array_diff(AssistantDomainStoreQuickOption::supportedFields(), ['team']))],
            'value' => ['required', 'string', 'max:100'],
        ]);

        AssistantDomainStoreQuickOption::query()
            ->where('field', $validated['field'])
            ->where('value', $validated['value'])
            ->delete();

        return response()->json([
            'option' => [
                'field' => $validated['field'],
                'value' => $validated['value'],
            ],
        ]);
    }

    public function create(Request $request): Response|View
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        $this->permissions->ensureAllowed($context['user'], 'create');

        return view('portals.assistant.domain-stores.form', [
            ...$this->viewContext($context),
            ...$this->formOptions(),
            ...$this->departmentAccessFormData($context['user']),
            ...$this->ownerAssignmentFormData($context['user']),
            'store' => new AssistantDomainStore([
                'domain_check_status' => AssistantDomainStore::DOMAIN_CHECK_NOT_CHECKED,
                'shop_status' => AssistantDomainStore::SHOP_STATUS_IN_USE,
                'email_bound' => null,
                'email_purchased' => false,
            ]),
            'canManageQuickOptions' => $this->canManageStoreQuickOptions($context['user']),
            'formMode' => 'create',
            'modalForm' => $this->isModalFormRequest($request),
        ]);
    }

    public function store(Request $request): Response|RedirectResponse
    {
        DomainStoreSaveDiagnostic::mark($request, 'portal_context');
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        DomainStoreSaveDiagnostic::mark($request, 'authorization');
        $this->permissions->ensureAllowed($context['user'], 'create');
        DomainStoreSaveDiagnostic::mark($request, 'form_validation');
        $data = $this->validatedData($request, null, $context['user']);
        $manualRegion = $this->requestedStoreRegion($request);
        DomainStoreSaveDiagnostic::mark($request, 'department_access_validation');
        $departmentAccess = $this->departmentAccessForRequest($request, $context['user']);
        DomainStoreSaveDiagnostic::mark($request, 'owner_validation');
        $ownerUserId = $this->ownerAssignmentForRequest($request, $context['user']);
        $ownerOperationDepartmentId = $this->ownerOperationDepartmentIdForRequest($request, null, $ownerUserId);
        DomainStoreSaveDiagnostic::mark($request, 'owner_effective_time_validation');
        $ownerEffectiveAt = $this->operationTime($request) ?? $this->ownerEffectiveAt($request);

        $store = DomainStoreSaveDiagnostic::transaction($request,
            DB::connection(config('admin.database.connection') ?: config('database.default')),
            function () use ($request, $data, $context, $departmentAccess, $ownerUserId, $ownerOperationDepartmentId, $ownerEffectiveAt, $manualRegion): AssistantDomainStore {
                $store = new AssistantDomainStore($data);
                $store->owner_department_id = $departmentAccess['owner_department_id'];
                $store->owner_user_id = $ownerUserId;
                $store->owner_operation_department_id = $ownerOperationDepartmentId;
                $this->storeTeams->populate($store, $manualRegion);
                $this->requireBrushRegion($store);
                $this->setLastOperator($store, $context['user']);
                DomainStoreSaveDiagnostic::mark($request, 'store_write');
                $store->save();
                DomainStoreSaveDiagnostic::mark($request, 'owner_history_baseline', (int) $store->getKey());
                // New records do not have an existing ownership range. Use the
                // submitted effective time for their initial range, not save time.
                $this->ownerTimeline->ensureBaseline($store, $context['user'], $ownerEffectiveAt);
                app(StoreOperations::class)->baseline($store, $ownerEffectiveAt, $context['user'], 'created');
                DomainStoreSaveDiagnostic::mark($request, 'department_access_write');
                $this->syncDepartmentAccess($store, $departmentAccess['department_ids']);
                DomainStoreSaveDiagnostic::mark($request, 'audit_history_write');
                $this->history->recordCreated($store, $context['user']);

                return $store;
            });

        DomainStoreSaveDiagnostic::mark($request, 'webhook_registration');
        $webhook = $this->autoRegisterWebhook($store, $context['user']);

        DomainStoreSaveDiagnostic::mark($request, 'response_build');
        if ($this->isModalFormRequest($request)) {
            return response()->json([
                'message' => __('assistant.domain_stores.messages.created', ['name' => $store->shop_name]),
                'store_id' => $store->getKey(),
                'webhook_warning' => $webhook['attempted'] && !$webhook['webhook_active'],
            ]);
        }

        $redirect = redirect()
            ->route('assistant.domain-stores.index')
            ->with('success', __('assistant.domain_stores.messages.created', ['name' => $store->shop_name])
                .($webhook['webhook_active'] ? ' Webhook 已自动登记。' : ''));

        return $webhook['attempted'] && !$webhook['webhook_active']
            ? $redirect->with('error', '店铺已保存，但 Webhook 自动登记失败：'.($webhook['webhook_error'] ?: '未知错误'))
            : $redirect;
    }

    public function edit(Request $request, AssistantDomainStore $domainStore): Response|View
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        $this->permissions->ensureAllowed($context['user'], 'edit');
        $domainStore = $this->findAccessibleStoreOrFail($context['user'], $domainStore->getKey());

        return view('portals.assistant.domain-stores.form', [
            ...$this->viewContext($context),
            ...$this->formOptions(),
            ...$this->departmentAccessFormData($context['user'], $domainStore),
            ...$this->ownerAssignmentFormData($context['user'], $domainStore),
            'store' => $domainStore,
            'canManageQuickOptions' => $this->authorization->canManageQuickOptions($context['user']),
            'formMode' => 'edit',
            'modalForm' => $this->isModalFormRequest($request),
        ]);
    }

    public function update(Request $request, AssistantDomainStore $domainStore): Response|RedirectResponse
    {
        DomainStoreSaveDiagnostic::mark($request, 'portal_context');
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        DomainStoreSaveDiagnostic::mark($request, 'authorization');
        $this->permissions->ensureAllowed($context['user'], 'edit');
        DomainStoreSaveDiagnostic::mark($request, 'store_lookup');
        $domainStore = $this->findAccessibleStoreOrFail($context['user'], $domainStore->getKey());
        DomainStoreSaveDiagnostic::mark($request, 'form_validation');
        $data = $this->validatedData($request, $domainStore, $context['user']);
        $manualRegion = $this->requestedStoreRegion($request);
        DomainStoreSaveDiagnostic::mark($request, 'department_access_validation');
        $departmentAccess = $this->departmentAccessForRequest($request, $context['user'], $domainStore);
        $domainStore = DomainStoreSaveDiagnostic::transaction($request, DB::connection($domainStore->getConnectionName()), function () use ($request, $domainStore, $data, $context, $departmentAccess, $manualRegion): AssistantDomainStore {
            $domainStore = $this->scopedStoreQuery($context['user'])->lockForUpdate()->findOrFail($domainStore->getKey());
            DomainStoreSaveDiagnostic::mark($request, 'owner_validation');
            $ops = app(StoreOperations::class);
            if ($request->filled('operation_version') && $ops->installed()
                && $request->input('operation_version') !== $ops->version($ops->rows($domainStore)->lockForUpdate()->get())) {
                $ops->fail('stale');
            }
            $previousFields = $ops->fields($domainStore);
            $ownerUserId = $this->ownerAssignmentForRequest($request, $context['user'], $domainStore);
            DomainStoreSaveDiagnostic::mark($request, 'audit_snapshot');
            $before = $domainStore->historySnapshot();
            $hadManualRegion = $domainStore->allowsManualRegion();
            $previousOwnerId = $domainStore->owner_user_id === null ? null : (int) $domainStore->owner_user_id;
            $previousOperationDepartmentId = $domainStore->owner_operation_department_id === null ? null : (int) $domainStore->owner_operation_department_id;
            $ownerOperationDepartmentId = $this->authorization->canAssignStoreOwners($context['user'])
                ? $this->ownerOperationDepartmentIdForRequest($request, $domainStore, $ownerUserId)
                : $previousOperationDepartmentId;

            if ($previousOwnerId !== $ownerUserId || $previousOperationDepartmentId !== $ownerOperationDepartmentId) {
                DomainStoreSaveDiagnostic::mark($request, 'owner_effective_time_validation');
                $ownerEffectiveAt = $this->ownerEffectiveAt($request, required: true);
                $newOwner = $ownerUserId === null ? null : AdminUser::query()->findOrFail($ownerUserId);
                $operationDepartment = $ownerOperationDepartmentId === null ? null : Department::query()->findOrFail($ownerOperationDepartmentId);
                DomainStoreSaveDiagnostic::mark($request, 'owner_history_assignment_and_order_refresh');
                $this->ownerTimeline->assign($domainStore, $newOwner, $operationDepartment, $ownerEffectiveAt, $context['user'], appendOnly: true);
                if (app(StoreOperations::class)->installed() && !$this->matchesCurrentOwnership($domainStore, $ownerUserId, $ownerOperationDepartmentId)) {
                    app(StoreOperations::class)->fail('later');
                }
            }
            $this->fillEditedStore($domainStore, $data);
            // A partial edit may omit the builder. Check the locked store's final values too.
            if ($domainStore->missingRequiredLoginUrl()) {
                throw ValidationException::withMessages([
                    'shop_login_url' => __('assistant.domain_stores.validation.login_url_required'),
                ]);
            }
            // Compare against the locked row so saving an open editor cannot undo a newer check.
            $this->resetCheckForChangedDomain($domainStore);
            $domainStore->owner_department_id = $departmentAccess['owner_department_id'];
            $this->setLastOperator($domainStore, $context['user']);
            DomainStoreSaveDiagnostic::mark($request, 'store_write');
            $domainStore->save();
            DomainStoreSaveDiagnostic::mark($request, 'department_access_write');
            $this->syncDepartmentAccess($domainStore, $departmentAccess['department_ids']);
            DomainStoreSaveDiagnostic::mark($request, 'audit_history_write');
            $this->history->recordUpdated($domainStore, $before, $domainStore->historySnapshot(), $context['user']);
            $matchesCurrent = $this->matchesCurrentOwnership($domainStore, $ownerUserId, $ownerOperationDepartmentId);
            $this->storeTeams->sync($domainStore, $context['user'],
                ($matchesCurrent ? $manualRegion : null) ?? ($hadManualRegion ? null : ''));
            $this->requireBrushRegion($domainStore);
            if ($previousFields !== $ops->fields($domainStore)) {
                $this->recordOperation($request, $domainStore, $context['user'], 'edited', $ownerEffectiveAt ?? null);
            }

            return $domainStore;
        });

        DomainStoreSaveDiagnostic::mark($request, 'webhook_registration');
        $webhook = $this->autoRegisterWebhook($domainStore, $context['user']);

        DomainStoreSaveDiagnostic::mark($request, 'response_build');
        if ($this->isModalFormRequest($request)) {
            return response()->json([
                'message' => __('assistant.domain_stores.messages.updated', ['name' => $domainStore->shop_name]),
                'store_id' => $domainStore->getKey(),
                'webhook_warning' => $webhook['attempted'] && !$webhook['webhook_active'],
            ]);
        }

        $redirect = redirect()
            ->route('assistant.domain-stores.index')
            ->with('success', __('assistant.domain_stores.messages.updated', ['name' => $domainStore->shop_name])
                .($webhook['webhook_active'] ? ' Webhook 已自动登记。' : ''));

        return $webhook['attempted'] && !$webhook['webhook_active']
            ? $redirect->with('error', '店铺已保存，但 Webhook 自动登记失败：'.($webhook['webhook_error'] ?: '未知错误'))
            : $redirect;
    }

    public function destroy(Request $request, AssistantDomainStore $domainStore): Response|RedirectResponse
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        $this->permissions->ensureAllowed($context['user'], 'delete');
        $domainStore = $this->findAccessibleStoreOrFail($context['user'], $domainStore->getKey());
        $shopName = $domainStore->shop_name;

        DB::connection($domainStore->getConnectionName())->transaction(function () use ($domainStore): void {
            $domainStore->changeLogs()->delete();
            $domainStore->authorizedDepartments()->detach();
            $domainStore->delete();
        });

        return redirect()
            ->route('assistant.domain-stores.index')
            ->with('success', __('assistant.domain_stores.messages.deleted', ['name' => $shopName]));
    }

    public function destroyBatch(Request $request): Response|RedirectResponse
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        $this->permissions->ensureAllowed($context['user'], 'delete');
        $validated = $request->validate([
            'selected_ids' => ['required', 'array', 'min:1', 'max:100'],
            'selected_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $selectedIds = collect($validated['selected_ids'])->map(static fn (mixed $id): int => (int) $id)->unique()->values();

        $deletedCount = DB::connection(config('admin.database.connection') ?: config('database.default'))
            ->transaction(function () use ($selectedIds, $context): int {
                $storeIds = $this->scopedStoreQuery($context['user'])
                    ->whereKey($selectedIds->all())
                    ->pluck('id');

                if ($storeIds->isEmpty()) {
                    return 0;
                }

                AssistantDomainStoreChangeLog::query()
                    ->whereIn('domain_store_id', $storeIds->all())
                    ->delete();
                DB::connection(config('admin.database.connection') ?: config('database.default'))
                    ->table('assistant_domain_store_department_accesses')
                    ->whereIn('domain_store_id', $storeIds->all())
                    ->delete();
                AssistantDomainStore::query()
                    ->whereKey($storeIds->all())
                    ->delete();

                return $storeIds->count();
            });

        if ($deletedCount === 0) {
            return redirect()
                ->route('assistant.domain-stores.index')
                ->with('error', __('assistant.domain_stores.messages.batch_missing'));
        }

        return redirect()
            ->route('assistant.domain-stores.index')
            ->with('success', __('assistant.domain_stores.messages.batch_deleted', ['count' => $deletedCount]));
    }

    public function batchEdit(Request $request): Response|View
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        $this->permissions->ensureAllowed($context['user'], 'edit');
        $selectedIds = $this->selectedBatchStoreIds($request);
        $selectedFields = $this->selectedBatchEditableFields($request);
        $stores = $this->batchEditableStores($context['user'], $selectedIds);

        return view('portals.assistant.domain-stores.partials.batch-edit-form', [
            ...$this->formOptions(),
            'selectedIds' => $selectedIds,
            'selectedCount' => $stores->count(),
            'batchCanAdd' => $this->canManageStoreQuickOptions($context['user']),
            'batchSiteBuilder' => $stores->count() === 1 ? $stores->first()->site_builder : null,
            'selectedFields' => $selectedFields,
            'domainCheckLabels' => AssistantDomainStore::domainCheckLabels(),
            'shopStatusLabels' => AssistantDomainStore::shopStatusLabels(),
        ]);
    }

    public function updateBatch(Request $request): Response|RedirectResponse
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        $this->permissions->ensureAllowed($context['user'], 'edit');

        try {
            $payload = $this->batchUpdatePayload($request);
            $this->ensureQuickOptionValuesAreAllowed($payload['values'], $context['user'], null, 'values.');
            $updatedCount = DB::connection(config('admin.database.connection') ?: config('database.default'))
                ->transaction(function () use ($payload, $context, $request): int|JsonResponse {
                    $stores = $this->batchEditableStores($context['user'], $payload['selected_ids']);

                    if (array_intersect($payload['fields'], ['shop_name', 'domain']) !== []) {
                        $finalPairs = [];

                        foreach ($stores as $store) {
                            $finalPairs[(int) $store->getKey()] = [
                                'shop_name' => $payload['values']['shop_name'] ?? $store->shop_name,
                                'domain' => $payload['values']['domain'] ?? $store->domain,
                            ];
                        }

                        $pairField = in_array('shop_name', $payload['fields'], true) ? 'shop_name' : 'domain';
                        $this->ensureBatchStoreDomainPairsAreUnique($finalPairs, $payload['selected_ids'], $pairField);
                    }
                    $apply = function (AssistantDomainStore $store) use ($payload): void {
                        $this->fillEditedStore($store, $payload['values']);
                        $this->resetCheckForChangedDomain($store);
                    };
                    $preview = app(StoreBatchReview::class)->check($request, $stores, $context['user']->id,
                        $this->operationTime($request), $apply);
                    if ($preview) return $preview;

                    $updated = 0;

                    foreach ($stores as $store) {
                        $before = $store->historySnapshot() + ['user_name' => $store->user_name];
                        $apply($store);

                        if (!$store->isDirty()) {
                            continue;
                        }

                        $this->setLastOperator($store, $context['user']);
                        $store->save();
                        $this->history->recordUpdated($store, $before, $store->historySnapshot() + ['user_name' => $store->user_name], $context['user']);
                        if ($store->wasChanged(['shop_name', 'domain', 'project'])) {
                            $this->recordOperation($request, $store, $context['user'], 'batch');
                        }
                        $updated++;
                    }

                    return $updated;
                });
        } catch (ValidationException $exception) {
            throw $exception->errorBag('batchUpdate');
        }

        if ($updatedCount instanceof JsonResponse) return $updatedCount;
        $message = $updatedCount === 0
            ? __('assistant.domain_stores.messages.batch_unchanged')
            : __('assistant.domain_stores.messages.batch_updated', ['count' => $updatedCount]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'updated_count' => $updatedCount,
                'type' => $updatedCount === 0 ? 'warning' : 'success',
            ]);
        }

        return $this->domainStoresIndexRedirect($request)
            ->with($updatedCount === 0 ? 'error' : 'success', $message);
    }

    public function grantDepartmentAccessBatch(Request $request): Response|RedirectResponse
    {
        return $this->updateDepartmentAccessBatch($request, true);
    }

    public function revokeDepartmentAccessBatch(Request $request): Response|RedirectResponse
    {
        return $this->updateDepartmentAccessBatch($request, false);
    }

    public function ownerOptions(Request $request): JsonResponse
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            abort(403);
        }

        $this->permissions->ensureAllowed($context['user'], 'edit');
        abort_unless($this->authorization->canAssignStoreOwners($context['user']), 403);
        $validated = $request->validate([
            'selected_ids' => ['required', 'array', 'min:1', 'max:100'],
            'selected_ids.*' => ['required', 'integer', 'distinct'],
            'operation_department_id' => ['required', 'integer'],
        ]);
        $selectedIds = collect($validated['selected_ids'])
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();
        $stores = $this->scopedStoreQuery($context['user'])
            ->whereKey($selectedIds->all())
            ->get();

        if ($stores->count() !== $selectedIds->count()) {
            throw ValidationException::withMessages([
                'selected_ids' => __('assistant.domain_stores.validation.owner_selection_changed'),
            ]);
        }

        $availableDepartments = $this->assignableOperationDepartments($context['user'])->keyBy('id');
        $selectedDepartmentId = (int) $validated['operation_department_id'];

        if (!$availableDepartments->has($selectedDepartmentId)) {
            throw ValidationException::withMessages([
                'operation_department_id' => __('assistant.domain_stores.validation.invalid_owner_operation_department'),
            ]);
        }

        $candidates = $this->storeOwners->eligibleUsersForOperationDepartment($selectedDepartmentId, includeDisabled: true);
        $teams = $this->storeTeams->mappings();
        $regions = $this->storeTeams->regions();
        $retainedRegions = $stores->map(static function (AssistantDomainStore $store) use ($regions): ?string {
            $storeTeams = AssistantDomainStore::normalizeMultiValue($store->getRawOriginal('team'));

            return count($storeTeams) === 1 ? $regions->get($storeTeams[0]) : null;
        })->unique();
        return response()->json([
            'users' => $candidates->map(static function (AdminUser $user) use ($teams, $regions, $retainedRegions): array {
                $departmentNames = $user->departments
                    ->pluck('name')
                    ->filter()
                    ->unique()
                    ->values()
                    ->implode(' / ');

                $team = $teams->get($user->company_id);

                return [
                    'id' => (int) $user->getKey(),
                    'name' => (string) ($user->name ?: $user->username),
                    'username' => (string) $user->username,
                    'is_disabled' => (int) $user->status === AdminUser::STATUS_BANNED,
                    'departments' => $departmentNames,
                    'region' => $team === null ? $retainedRegions->first() : $regions->get($team),
                    'region_varies' => $team === null && $retainedRegions->count() > 1,
                ];
            })->values(),
            'selected_count' => $stores->count(),
            'operation_department_id' => $selectedDepartmentId,
        ]);
    }

    public function assignOwnerBatch(Request $request): Response|RedirectResponse
    {
        return $this->updateOwnerBatch($request, false);
    }

    public function clearOwnerBatch(Request $request): Response|RedirectResponse
    {
        return $this->updateOwnerBatch($request, true);
    }

    public function updateOwnerDepartmentScopes(Request $request): RedirectResponse
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            abort(403);
        }

        abort_unless($this->authorization->canManageAllDomainStores($context['user']), 403);
        $validated = $request->validate([
            'scopes' => ['nullable', 'array'],
            'scopes.*' => ['nullable', 'array'],
            // The same Operations department may intentionally be selectable
            // from more than one Assistant department. De-duplicate each
            // department below instead of applying a global wildcard distinct rule.
            'scopes.*.*' => ['integer'],
        ]);
        $assistantDepartmentIds = $this->authorization->assistantChildDepartments()
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id);
        $operationDepartmentIds = $this->storeOwners->selectableScopeConfigurationDepartments()
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id);
        $scopeMap = [];

        foreach (($validated['scopes'] ?? []) as $assistantDepartmentId => $configuredOperationIds) {
            $assistantDepartmentId = (int) $assistantDepartmentId;
            $configuredOperationIds = collect($configuredOperationIds ?? [])
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->values();

            if (
                !$assistantDepartmentIds->contains($assistantDepartmentId)
                || $configuredOperationIds->diff($operationDepartmentIds)->isNotEmpty()
            ) {
                throw ValidationException::withMessages([
                    'scopes' => __('assistant.domain_stores.validation.invalid_owner_scope'),
                ]);
            }

            $scopeMap[$assistantDepartmentId] = $configuredOperationIds->all();
        }

        $this->storeOwners->replaceScopes($scopeMap, $context['user']);

        return $this->domainStoresIndexRedirect($request)
            ->with('success', __('assistant.domain_stores.messages.owner_scopes_updated'));
    }

    public function checkBatch(Request $request): Response|RedirectResponse
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        $this->permissions->ensureAllowed($context['user'], 'edit');
        $validated = $request->validate([
            'selected_ids' => ['required', 'array', 'min:1', 'max:100'],
            'selected_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $selectedIds = collect($validated['selected_ids'])
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();

        if ($selectedIds->count() > 20) {
            return redirect()
                ->route('assistant.domain-stores.index')
                ->with('error', __('assistant.domain_stores.domain_check.max_records'));
        }

        // This is intentionally a synchronous manual action. It does not require
        // a queue worker or scheduled task, and each request is short time-limited.
        @set_time_limit(180);
        $stores = $this->scopedStoreQuery($context['user'])
            ->whereKey($selectedIds->all())
            ->orderBy('id')
            ->get();

        if ($stores->isEmpty()) {
            return redirect()
                ->route('assistant.domain-stores.index')
                ->with('error', __('assistant.domain_stores.domain_check.none'));
        }

        $counts = [
            AssistantDomainStore::DOMAIN_CHECK_NORMAL => 0,
            AssistantDomainStore::DOMAIN_CHECK_ABNORMAL => 0,
            AssistantDomainStore::DOMAIN_CHECK_REVIEW => 0,
            AssistantDomainStore::DOMAIN_CHECK_FAILED => 0,
        ];

        foreach ($stores as $store) {
            $before = $store->historySnapshot();
            $result = $this->domainChecks->check($store->domain);
            $store->fill([
                'domain_check_status' => $result['status'],
                'domain_check_root' => $result['root_domain'],
                'domain_checked_at' => now(),
                'domain_check_http_status' => $result['http_status'],
                'domain_check_message' => $result['message'],
            ]);
            $this->setLastOperator($store, $context['user']);
            $store->save();
            $this->history->recordUpdated($store, $before, $store->historySnapshot(), $context['user']);

            if (array_key_exists($result['status'], $counts)) {
                $counts[$result['status']]++;
            }
        }

        return redirect()
            ->route('assistant.domain-stores.index')
            ->with('success', __('assistant.domain_stores.messages.domain_check_completed', [
                'normal' => $counts[AssistantDomainStore::DOMAIN_CHECK_NORMAL],
                'abnormal' => $counts[AssistantDomainStore::DOMAIN_CHECK_ABNORMAL],
                'review' => $counts[AssistantDomainStore::DOMAIN_CHECK_REVIEW],
                'failed' => $counts[AssistantDomainStore::DOMAIN_CHECK_FAILED],
            ]));
    }

    private function canReviseOperations(AdminUser $user): bool
    {
        $permissions = $this->permissions->forUser($user);
        return $permissions['maintain_operations'] && $this->authorization->canAssignStoreOwners($user);
    }

    public function operations(Request $request, AssistantDomainStore $domainStore, StoreOperations $operations): JsonResponse
    {
        $context = $this->portalContext($request);
        if ($context instanceof Response) abort(403);
        $user = $context['user'];
        $store = $this->findAccessibleStoreOrFail($user, $domainStore->id);
        if (!$operations->installed()) $operations->fail('migrate');
        $rows = $operations->rows($store)->get();
        $editable = $this->canReviseOperations($user);
        $departmentTeams = $editable ? $this->storeTeams->operationDepartmentTeams() : collect();
        $options = $editable ? $this->ownerAssignmentFormData($user, departmentTeams: $departmentTeams) : [];
        $presets = $editable ? AssistantDomainStoreQuickOption::valuesByField() : [];
        $regions = $options['teamRegions'] ?? collect();
        if ($editable && $options['ownerOperationDepartments']->isEmpty() && $rows->isNotEmpty()) {
            $regions = $this->storeTeams->regions();
        }

        return response()->json([
            'version' => $operations->version($rows),
            'rows' => $rows->reverse()->values()->map(fn ($row) => $row->only(Operation::SNAPSHOT) + [
                'id' => $row->id, 'event' => $row->event, 'reason' => $row->reason,
                'actor' => $row->actor_name_snapshot,
                'updated' => $row->updated_at?->timezone('Asia/Shanghai')->toDateTimeString(),
                'from' => $row->effective_from->timezone('Asia/Shanghai')->toDateTimeString(),
                'until' => $row->effective_to?->timezone('Asia/Shanghai')->toDateTimeString(),
            ]),
            'current' => $operations->snapshot($store),
            'editable' => $editable,
            'departments' => collect($options['ownerOperationDepartments'] ?? [])->map(fn ($d) => [
                'id' => $d->id, 'name' => $d->name, 'manual' => AssistantDomainStore::isManualRegionDepartment($d->name),
            ])->values(),
            'owners' => $options['ownerCandidatesByDepartment'] ?? [],
            'projects' => $presets['project'] ?? [],
            'regions' => AssistantDomainStore::regionLabels(),
            'teams' => $regions,
            'teamsByRegion' => $this->storeTeams->teamsByRegion($regions),
            'editDefaults' => $editable ? $this->storeTeams->operationDefaults($rows, $regions, $departmentTeams) : [],
        ])->header('Cache-Control', 'no-store');
    }

    public function saveOperation(Request $request, AssistantDomainStore $domainStore, StoreOperations $operations): JsonResponse
    {
        $context = $this->portalContext($request);
        if ($context instanceof Response) abort(403);
        $user = $context['user'];
        abort_unless($this->canReviseOperations($user), 403);
        if (!$operations->installed()) $operations->fail('migrate');
        $values = $request->validate([
            'id' => ['nullable', 'integer', 'min:1'],
            'version' => ['required', 'string'],
            'confirmation' => ['nullable', 'string'],
            'effective_from' => ['required', 'date'],
            'shop_name' => ['required', 'string', 'max:100'],
            'domain' => ['required', 'string', 'max:191'],
            'operation_department_id' => ['required', 'integer', 'min:1'],
            'owner_user_id' => ['required', 'integer', 'min:1'],
            'project' => ['required', 'string', 'max:100'],
            'region' => ['nullable', Rule::in(AssistantDomainStore::REGION_CODES)],
            'reason' => ['required', 'string', 'max:255'],
        ], [], __('assistant.operations.fields'));
        $at = Carbon::parse($values['effective_from'], 'Asia/Shanghai')->utc()->startOfSecond();

        return $domainStore->getConnection()->transaction(function () use ($request, $user, $domainStore, $operations, $values, $at) {
            $store = $this->scopedStoreQuery($user)->lockForUpdate()->findOrFail($domainStore->id);
            $rows = $operations->rows($store)->lockForUpdate()->get();
            if ($operations->version($rows) !== $values['version']) $operations->fail('stale');
            $neighbors = $operations->neighbors($rows, $values['id'] ?? null, $at);
            [, $row, $next] = $neighbors;
            $same = $row && $row->owner_user_id === (int) $values['owner_user_id']
                && $row->operation_department_id === (int) $values['operation_department_id'];
            if (!$next) {
                $this->ownerAssignmentForRequest($request, $user, $store);
            } elseif (!$same) {
                $this->ownerAssignmentForRequest($request, $user);
            }
            $target = clone $store;
            $target->unsetRelation('ownerUser')->unsetRelation('ownerOperationDepartment');
            $target->owner_user_id = (int) $values['owner_user_id'];
            $target->owner_operation_department_id = (int) $values['operation_department_id'];
            $target->shop_name = $values['shop_name'];
            $target->domain = $values['domain'];
            $target->project = $values['project'];
            if (!$next) {
                if ($this->storeDomainPairExists($values, $store)) {
                    throw ValidationException::withMessages(['shop_name' => __('assistant.domain_stores.validation.store_domain_exists')]);
                }
                $this->ensureQuickOptionValuesAreAllowed(['project' => $target->project], $user, $store);
            }
            // Recompute the suggestion for both preview and confirmation. Never trust posted teams.
            $locationPreserved = $this->storeTeams->populateOperation($target, $same ? $row : null, $values['region'] ?? null);
            $this->requireBrushRegion($target);
            $data = $operations->snapshot($target);
            if ($same) {
                $data['owner_name_snapshot'] = $row->owner_name_snapshot;
                $data['operation_department_name_snapshot'] = $row->operation_department_name_snapshot;
            }
            $preview = [
                'locationPreserved' => $locationPreserved,
                'current' => $next ? null : $operations->snapshot($store),
                'ownership' => $next ? null : $operations->ownerPlan($store, $row, $at, $data),
                'from' => $at->copy()->timezone('Asia/Shanghai')->toDateTimeString(),
                'old' => $row?->effective_from->timezone('Asia/Shanghai')->toDateTimeString(),
                'until' => $next?->effective_from->timezone('Asia/Shanghai')->toDateTimeString(),
                'result' => $data,
            ];
            $token = hash_hmac('sha256', json_encode([$store->id, $user->id, $values['version'], $values['id'] ?? null,
                $preview, $values['reason']], JSON_THROW_ON_ERROR), config('app.key'));
            if (empty($values['confirmation'])) {
                return response()->json($preview + ['confirmation' => $token]);
            }
            if (!hash_equals($token, $values['confirmation'])) $operations->fail('stale');
            $operations->revise($store, $neighbors, $at, $data, $user, $values['reason']);
            if (!$next) {
                $before = $store->historySnapshot();
                if ($preview['ownership']) {
                    $operations->applyOwnerPlan($this->ownerTimeline, $store, $target, $at, $user, $preview['ownership']);
                }
                $store->forceFill($target->only(['shop_name', 'domain', 'project', 'team', 'region']));
                $this->resetCheckForChangedDomain($store);
                $this->setLastOperator($store, $user);
                $store->save();
                $this->history->recordUpdated($store, $before, $store->historySnapshot(), $user);
            }
            return response()->json(['current' => !$next, 'message' => __('assistant.operations.saved')]);
        });
    }

    public function history(Request $request, AssistantDomainStore $domainStore): Response|JsonResponse
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        $domainStore = $this->findAccessibleStoreOrFail($context['user'], $domainStore->getKey());

        $scope = $request->input('scope');
        if (in_array($scope, AssistantDomainStoreHistoryService::LIST_HISTORY_FIELDS, true)) {
            $logs = $this->history->fieldChanges([$domainStore->getKey()], [$scope])->get();

            return response()->json([
                'html' => view('portals.assistant.domain-stores.partials.field-history', ['logs' => $logs, 'field' => $scope])->render(),
            ]);
        }

        $ownerHistories = $domainStore->ownerHistories()
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();

        if ($scope === 'owner') {
            return response()->json([
                'html' => view('portals.assistant.domain-stores.partials.owner-history-cards', [
                    'ownerHistories' => $ownerHistories,
                ])->render(),
            ]);
        }

        $logs = $domainStore->changeLogs()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'html' => view('portals.assistant.domain-stores.partials.history-cards', ['logs' => $logs, 'ownerHistories' => $ownerHistories])->render(),
        ]);
    }

    /** @return array{portal: \App\Models\Portal, user: AdminUser}|Response */
    private function portalContext(Request $request): array|Response
    {
        $context = $this->portalEntries->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        $this->authorization->assertAssistantPortal($context['portal']);

        return $context;
    }

    /** @param array{portal: \App\Models\Portal, user: AdminUser} $context
     *  @return array{portal: \App\Models\Portal, user: AdminUser}
     */
    private function viewContext(array $context): array
    {
        $context['portal']->loadMissing('menus');

        return $context;
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        $shopStatus = $this->filterEnum($request, 'shop_status', AssistantDomainStore::shopStatusLabels());
        $domainCheckStatus = $this->filterEnum($request, 'domain_check_status', AssistantDomainStore::domainCheckLabels());
        $rawPerPage = $request->input('per_page', 20);
        $perPage = is_scalar($rawPerPage) ? (int) $rawPerPage : 20;

        if (!in_array($perPage, [20, 50, 100], true)) {
            $perPage = 20;
        }

        return [
            'keyword' => $this->filterKeyword($request),
            'created_from' => $this->filterDate($request, 'created_from'),
            'created_to' => $this->filterDate($request, 'created_to'),
            'site_builder' => $this->filterTextList($request, 'site_builder'),
            'shop_name' => $this->filterText($request, 'shop_name'),
            'domain' => $this->filterText($request, 'domain'),
            'domain_expires_from' => $this->filterDate($request, 'domain_expires_from'),
            'domain_expires_to' => $this->filterDate($request, 'domain_expires_to'),
            'domain_renewal_status' => $this->filterEnum($request, 'domain_renewal_status', [
                'expiring' => 'expiring',
                'exempt' => 'exempt',
            ]),
            'shop_status' => $shopStatus,
            'order_alert' => $this->filterBoolean($request, 'order_alert'),
            'domain_check_status' => $domainCheckStatus,
            'department_id' => $this->filterPositiveInteger($request, 'department_id'),
            'email' => $this->filterText($request, 'email'),
            'email_bound' => $this->filterBoolean($request, 'email_bound'),
            'email_purchased' => $this->filterBoolean($request, 'email_purchased'),
            'team' => $this->filterTextList($request, 'team'),
            'region' => $this->filterEnum($request, 'region', array_fill_keys(
                [...AssistantDomainStore::REGION_CODES, self::FILTER_UNMATCHED], '',
            )),
            'project' => $this->filterTextList($request, 'project'),
            'user_name' => $this->filterText($request, 'user_name'),
            'owner_assignment' => $this->filterEnum($request, 'owner_assignment', [
                'assigned' => 'assigned',
                'unassigned' => 'unassigned',
            ]),
            'erp' => $this->filterTextList($request, 'erp'),
            'credit_card' => $this->filterTextList($request, 'credit_card'),
            'wallet' => $this->filterTextList($request, 'wallet'),
            'paypal' => $this->filterTextList($request, 'paypal'),
            'other_payment' => $this->filterTextList($request, 'other_payment'),
            'shop_login_url' => $this->filterText($request, 'shop_login_url'),
            'plan_expires_from' => $this->filterDate($request, 'plan_expires_from'),
            'plan_expires_to' => $this->filterDate($request, 'plan_expires_to'),
            'payment_card' => $this->filterText($request, 'payment_card'),
            'last_operator_name' => $this->filterText($request, 'last_operator_name'),
            'updated_from' => $this->filterDate($request, 'updated_from'),
            'updated_to' => $this->filterDate($request, 'updated_to'),
            'remark' => $this->filterText($request, 'remark'),
            'per_page' => $perPage,
        ];
    }

    /** @param array<string, mixed> $filters */
    private function storeQuery(AdminUser $user, array $filters): Builder
    {
        $keywordTerms = $this->keywordTerms((string) $filters['keyword']);
        $query = $this->scopedStoreQuery($user)
            ->when($keywordTerms !== [], function (Builder $query) use ($keywordTerms): void {
                $query->where(function (Builder $matches) use ($keywordTerms): void {
                    foreach ($keywordTerms as $term) {
                        $matches->orWhere(function (Builder $search) use ($term): void {
                            $this->applyKeywordSearch($search, $term);
                        });
                    }
                });
            })
            ->when($filters['shop_status'] !== '', fn (Builder $query) => $query->where('shop_status', $filters['shop_status']))
            ->when($filters['domain_check_status'] !== '', fn (Builder $query) => $query->where('domain_check_status', $filters['domain_check_status']));

        if (($filters['order_alert'] ?? '') !== '' && $this->authorization->isAssistantDepartmentMember($user)) {
            $query->where('order_alert', $filters['order_alert'] === '1');
        }
        if (($filters['region'] ?? '') !== '') {
            $this->applyScalarListFilter($query, 'region', [$filters['region']], true);
        }

        $departmentId = (int) $filters['department_id'];
        if (
            $departmentId > 0
            && $this->authorization->canManageAllDomainStores($user)
            && $this->authorization->assistantChildDepartments()->contains('id', $departmentId)
        ) {
            $query->whereHas('authorizedDepartments', fn (Builder $access) => $access->whereKey($departmentId));
        }

        if ($filters['shop_name'] !== '') {
            $this->matchShopName($query, $filters['shop_name']);
        }

        foreach ([
            'domain' => 'domain',
            'email' => 'email',
            'user_name' => 'user_name',
            'shop_login_url' => 'shop_login_url',
            'payment_card' => 'payment_card',
            'last_operator_name' => 'last_operator_name',
            'remark' => 'remark',
        ] as $filter => $column) {
            if ($filters[$filter] !== '') {
                $query->where($column, 'like', $this->containsValue((string) $filters[$filter]));
            }
        }

        $this->applyScalarListFilter($query, 'site_builder', $filters['site_builder'], true);
        $this->applyJsonListFilter($query, 'team', $filters['team'], true);
        $this->applyScalarListFilter($query, 'project', $filters['project'], true);
        $this->applyJsonListFilter($query, 'erp', $filters['erp'], true);
        $this->applyScalarListFilter($query, 'credit_card', $filters['credit_card']);
        $this->applyScalarListFilter($query, 'wallet', $filters['wallet']);
        $this->applyScalarListFilter($query, 'paypal', $filters['paypal']);
        $this->applyScalarListFilter($query, 'other_payment', $filters['other_payment']);

        if ($filters['owner_assignment'] === 'assigned') {
            $query->whereNotNull('owner_user_id');
        } elseif ($filters['owner_assignment'] === 'unassigned') {
            $query->whereNull('owner_user_id');
        }

        if ($filters['domain_renewal_status'] === 'expiring') {
            $query->dueForDomainRenewal();
        } elseif ($filters['domain_renewal_status'] === 'exempt') {
            $query->where('domain_renewal_reminder_exempt', true);
        }

        foreach ([
            'created_from' => ['created_at', '>='],
            'created_to' => ['created_at', '<='],
            'domain_expires_from' => ['domain_expires_at', '>='],
            'domain_expires_to' => ['domain_expires_at', '<='],
            'plan_expires_from' => ['plan_expires_at', '>='],
            'plan_expires_to' => ['plan_expires_at', '<='],
            'updated_from' => ['updated_at', '>='],
            'updated_to' => ['updated_at', '<='],
        ] as $filter => [$column, $operator]) {
            if ($filters[$filter] !== '') {
                $query->whereDate($column, $operator, $filters[$filter]);
            }
        }

        if ($filters['email_bound'] !== '') {
            $query->where('email_bound', $filters['email_bound'] === '1');
        }
        if ($filters['email_purchased'] !== '') {
            $this->emailPurchases->applyPurchaseFilter($query, $filters['email_purchased'] === '1');
        }

        return $query;
    }

    private function matchShopName(Builder $query, string $term): Builder
    {
        $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $original = $this->history->originalXshoppyNameQuery();

        // Match only after choosing the first name, never a matching intermediate rename.
        return $query->where(function (Builder $names) use ($original, $pattern): void {
            $names->whereRaw("shop_name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(({$original->toSql()})) LIKE LOWER(?) ESCAPE '!'", [
                    ...$original->getBindings(), $pattern,
                ]);
        });
    }

    private function applyKeywordSearch(Builder $query, string $term): void
    {
        $keyword = $this->containsValue($term);

        $this->matchShopName($query, $term)
            ->orWhere('domain', 'like', $keyword)
            ->orWhere('email', 'like', $keyword)
            ->orWhere('team', 'like', $keyword)
            ->orWhere('project', 'like', $keyword)
            ->orWhere('user_name', 'like', $keyword)
            ->orWhereHas('ownerUser', static fn (Builder $owner) => $owner
                ->where('name', 'like', $keyword)
                ->orWhere('username', 'like', $keyword))
            ->orWhere('erp', 'like', $keyword)
            ->orWhere('credit_card', 'like', $keyword)
            ->orWhere('wallet', 'like', $keyword)
            ->orWhere('paypal', 'like', $keyword)
            ->orWhere('other_payment', 'like', $keyword)
            ->orWhere('shop_login_url', 'like', $keyword)
            ->orWhere('payment_card', 'like', $keyword)
            ->orWhere('last_operator_name', 'like', $keyword)
            ->orWhere('remark', 'like', $keyword)
            ->orWhereHas('changeLogs', fn (Builder $logs) => $this->history->matchHistoricalValue($logs, $keyword));
    }

    /**
     * Restrict Assistant department users before any search, filter, pagination,
     * export, or batch condition is applied. Other portal-authorized departments
     * retain their existing read-only view of all records.
     */
    private function scopedStoreQuery(AdminUser $user): Builder
    {
        if (!$this->authorization->isAssistantDepartmentMember($user)) {
            return AssistantDomainStore::query();
        }

        return $this->authorization->scopeDomainStores(AssistantDomainStore::query(), $user);
    }

    private function findAccessibleStoreOrFail(AdminUser $user, int|string|null $storeId): AssistantDomainStore
    {
        return $this->scopedStoreQuery($user)
            ->whereKey($storeId)
            ->firstOrFail();
    }

    /** @return array<string, list<string>> */
    private function visibleStoreFilterChoices(AdminUser $user): array
    {
        $fields = ['site_builder', 'team', 'region', 'project', 'erp', 'credit_card', 'wallet', 'paypal', 'other_payment'];
        $choices = array_fill_keys($fields, []);

        foreach ($this->scopedStoreQuery($user)->select(['id', ...$fields])->lazyById() as $store) {
            foreach ($fields as $field) {
                $values = in_array($field, ['team', 'erp'], true)
                    ? AssistantDomainStore::normalizeMultiValue($store->getRawOriginal($field))
                    : [trim((string) $store->{$field})];

                foreach ($values as $value) {
                    if ($value !== '' && $value !== self::FILTER_UNMATCHED) {
                        $choices[$field][$value] = $value;
                    }
                }
            }
        }

        foreach ($choices as $field => $values) {
            natcasesort($values);
            $choices[$field] = array_values($values);
        }

        return $choices;
    }

    /** @return array<string, array<string, string>> */
    private function storeOptionLabels(): array
    {
        return [
            'siteBuilderOptions' => AssistantDomainStore::siteBuilderOptions(),
            'regionLabels' => AssistantDomainStore::regionLabels(),
            'erpOptions' => AssistantDomainStore::erpOptions(),
            'creditCardOptions' => AssistantDomainStore::creditCardOptions(),
            'walletOptions' => AssistantDomainStore::walletOptions(),
            'paypalOptions' => AssistantDomainStore::paypalOptions(),
            'otherPaymentOptions' => AssistantDomainStore::otherPaymentOptions(),
            'domainCheckLabels' => AssistantDomainStore::domainCheckLabels(),
            'shopStatusLabels' => AssistantDomainStore::shopStatusLabels(),
        ];
    }

    private function formOptions(): array
    {
        return [
            ...$this->storeOptionLabels(),
            'quickOptions' => AssistantDomainStoreQuickOption::valuesByField(),
        ];
    }

    /** @return array<string, mixed> */
    private function departmentAccessFormData(AdminUser $user, ?AssistantDomainStore $store = null): array
    {
        $departments = $this->authorization->assistantChildDepartments();
        $canManageDepartmentAccess = $this->authorization->canManageAllDomainStores($user);
        $childDepartmentId = $this->authorization->assistantChildDepartmentFor($user)?->getKey();
        $authorizedDepartmentIds = old(
            'authorized_department_ids',
            $store?->exists
                ? $store->authorizedDepartments()->pluck('admin_roles.id')->map(static fn ($id): int => (int) $id)->all()
                : ($canManageDepartmentAccess || $childDepartmentId === null ? [] : [(int) $childDepartmentId]),
        );
        $ownerDepartmentId = old(
            'owner_department_id',
            $store?->owner_department_id ?? ($canManageDepartmentAccess ? null : $childDepartmentId),
        );

        return [
            'canManageDepartmentAccess' => $canManageDepartmentAccess,
            'assistantChildDepartments' => $departments,
            'authorizedDepartmentIds' => collect(is_array($authorizedDepartmentIds) ? $authorizedDepartmentIds : [])
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all(),
            'ownerDepartmentId' => $ownerDepartmentId === null || $ownerDepartmentId === ''
                ? null
                : (int) $ownerDepartmentId,
        ];
    }

    /** @return array<string, mixed> */
    private function ownerAssignmentFormData(AdminUser $user, ?AssistantDomainStore $store = null, ?Collection $departmentTeams = null): array
    {
        // The caller gates the entry point (create, edit or history maintenance).
        $canAssignStoreOwner = $this->authorization->canAssignStoreOwners($user);
        $departments = $canAssignStoreOwner
            ? $this->assignableOperationDepartments($user)
            : collect();
        $candidatesByDepartment = [];
        $teamsByCompany = $departments->isEmpty() ? collect() : $this->storeTeams->mappings();

        foreach ($departments as $department) {
            $candidatesByDepartment[(int) $department->getKey()] = $this->storeOwners
                ->eligibleUsersForOperationDepartment((int) $department->getKey(), includeDisabled: true)
                ->map(static function (AdminUser $candidate) use ($teamsByCompany, $departmentTeams, $department): array {
                    $departmentNames = $candidate->departments
                        ->pluck('name')
                        ->filter()
                        ->unique()
                        ->values()
                        ->implode(' / ');

                    return [
                        'id' => (int) $candidate->getKey(),
                        'name' => (string) ($candidate->name ?: $candidate->username),
                        'username' => (string) $candidate->username,
                        'is_disabled' => (int) $candidate->status === AdminUser::STATUS_BANNED,
                        'departments' => $departmentNames,
                        'team' => $candidate->company_id === null
                            ? $departmentTeams?->get($department->id) : $teamsByCompany->get($candidate->company_id),
                    ];
                })
                ->values()
                ->all();
        }

        $ownerUserId = old('owner_user_id', $store?->owner_user_id);
        $ownerUserId = $ownerUserId === null || $ownerUserId === '' ? null : (int) $ownerUserId;
        $storedOwnerId = $store?->owner_user_id;
        $storedDepartmentId = $store?->owner_operation_department_id;
        $legacyUnassigned = $store?->exists && $storedOwnerId === null && $storedDepartmentId === null;
        $operationDepartmentId = old('operation_department_id', $storedDepartmentId);
        $operationDepartmentId = is_numeric($operationDepartmentId) ? (int) $operationDepartmentId : null;
        $ownerIsReserve = $legacyUnassigned && $operationDepartmentId === null && $ownerUserId === null;
        $ownershipChanged = $store?->exists
            && ((string) $operationDepartmentId !== (string) $storedDepartmentId
                || (string) $ownerUserId !== (string) $storedOwnerId);
        $storedDepartment = null;
        if ($canAssignStoreOwner && $storedDepartmentId !== null && !$departments->contains('id', $storedDepartmentId)) {
            $storedDepartment = $store->ownerOperationDepartment()->first(['id', 'name']);
        }

        $currentOwner = null;
        if ($canAssignStoreOwner && $storedOwnerId !== null
            && !collect($candidatesByDepartment[$storedDepartmentId] ?? [])->contains('id', $storedOwnerId)) {
            $owner = $store->ownerUser()->first(['id', 'name', 'username', 'status']);
            if ($owner !== null) {
                $currentOwner = [
                    'id' => (int) $owner->getKey(),
                    'name' => (string) ($owner->name ?: $owner->username),
                    'username' => (string) $owner->username,
                    'is_disabled' => (int) $owner->status === AdminUser::STATUS_BANNED,
                ];
            }
        }

        $storedEffectiveAt = $store?->exists && $canAssignStoreOwner
            ? $this->ownerTimeline->resolveAt($store, now())['effective_from']?->timezone('Asia/Shanghai')->format('Y-m-d\\TH:i')
            : null;
        if ($store?->exists && app(StoreOperations::class)->installed()) {
            $operationRows = app(StoreOperations::class)->rows($store)->get();
            $latest = $operationRows->last();
            $storedEffectiveAt = $latest?->effective_from->timezone('Asia/Shanghai')->format('Y-m-d\\TH:i:s') ?? $storedEffectiveAt;
        }
        $ownerEffectiveAt = $store?->exists && !$ownershipChanged ? $storedEffectiveAt : old('owner_effective_at');
        $selectedDepartment = $departments->firstWhere('id', $operationDepartmentId);
        $selectedDepartment ??= $operationDepartmentId === (int) $storedDepartmentId ? $storedDepartment : null;

        return [
            'canAssignStoreOwner' => $canAssignStoreOwner,
            'teamRegions' => $departments->isEmpty() ? collect() : $this->storeTeams->regions(),
            'canSelectStoreRegion' => $canAssignStoreOwner
                ? $ownerIsReserve || AssistantDomainStore::isManualRegionDepartment($selectedDepartment?->name)
                : ($store?->exists && $store->allowsManualRegion()),
            'storedManualRegion' => $store?->exists && $store->allowsManualRegion() ? $store->region : null,
            'ownerOperationDepartments' => $departments,
            'ownerTeam' => $ownerIsReserve ? null
                : collect($candidatesByDepartment[$operationDepartmentId] ?? [])->firstWhere('id', $ownerUserId)['team'] ?? null,
            'ownerCandidatesByDepartment' => $candidatesByDepartment,
            'ownerOperationDepartmentId' => $operationDepartmentId,
            'ownerUserId' => $ownerUserId,
            'ownerIsReserve' => $ownerIsReserve,
            'currentOwnerOutsideScope' => $currentOwner,
            'storedOwnerId' => $storedOwnerId,
            'storedOwnerDepartment' => $storedDepartment,
            'storedOwnerDepartmentValue' => $storedDepartmentId,
            'legacyUnassigned' => $legacyUnassigned,
            'operationVersion' => isset($operationRows) ? app(StoreOperations::class)->version($operationRows) : null,
            'storedOwnerEffectiveAt' => (string) ($storedEffectiveAt ?? ''),
            'ownershipChanged' => $ownershipChanged,
            'ownerEffectiveAt' => (string) ($ownerEffectiveAt ?? ''),
        ];
    }

    private function ownerAssignmentForRequest(
        Request $request,
        AdminUser $user,
        ?AssistantDomainStore $existingStore = null,
        bool $includeDisabled = true,
    ): ?int {
        // Create/import, daily edits and corrections each have their own action gate.
        // The eligible operations department and candidate checks below apply to all.
        if (!$this->authorization->canAssignStoreOwners($user)) {
            if ($existingStore === null) {
                throw ValidationException::withMessages(['owner_user_id' => __('assistant.domain_stores.javascript.owner_choose_required')]);
            }
            return $existingStore?->owner_user_id === null
                ? null
                : (int) $existingStore->owner_user_id;
        }

        if ($request->input('operation_department_id') === 'reserve') {
            $request->validate(['owner_user_id' => ['prohibited']], [], [
                'owner_user_id' => __('assistant.domain_stores.fields.owner_user'),
            ]);

            return null;
        }

        if ($existingStore?->exists
            && (!$request->hasAny(['operation_department_id', 'owner_user_id'])
                || ((string) $request->input('operation_department_id') === (string) $existingStore->owner_operation_department_id
                    && (string) $request->input('owner_user_id') === (string) $existingStore->owner_user_id))) {
            return $existingStore->owner_user_id === null ? null : (int) $existingStore->owner_user_id;
        }

        $validated = $request->validate([
            'operation_department_id' => ['required', 'integer', 'min:1'],
            'owner_user_id' => ['required', 'integer', 'min:1'],
        ], [], [
            'operation_department_id' => __('assistant.domain_stores.fields.owner_operation_department'),
            'owner_user_id' => __('assistant.domain_stores.fields.owner_user'),
        ]);
        $operationDepartmentId = isset($validated['operation_department_id'])
            ? (int) $validated['operation_department_id']
            : null;
        $ownerUserId = isset($validated['owner_user_id'])
            ? (int) $validated['owner_user_id']
            : null;

        if ($operationDepartmentId === null && $ownerUserId === null) {
            return null;
        }

        if (
            $operationDepartmentId === null
            && $ownerUserId !== null
            && $existingStore?->owner_user_id !== null
            && $ownerUserId === (int) $existingStore->owner_user_id
        ) {
            return $ownerUserId;
        }

        if ($operationDepartmentId === null) {
            throw ValidationException::withMessages([
                'operation_department_id' => __('assistant.domain_stores.javascript.owner_department_required'),
            ]);
        }

        if ($ownerUserId === null) {
            throw ValidationException::withMessages([
                'owner_user_id' => __('assistant.domain_stores.javascript.owner_choose_required'),
            ]);
        }

        $availableDepartments = $this->assignableOperationDepartments($user)->keyBy('id');
        if (!$availableDepartments->has($operationDepartmentId)) {
            throw ValidationException::withMessages([
                'operation_department_id' => __('assistant.domain_stores.validation.invalid_owner_operation_department'),
            ]);
        }

        $candidates = $this->storeOwners->eligibleUsersForOperationDepartment($operationDepartmentId, $includeDisabled);
        if (!$candidates->contains('id', $ownerUserId)) {
            throw ValidationException::withMessages([
                'owner_user_id' => __('assistant.domain_stores.validation.invalid_owner_user'),
            ]);
        }

        return $ownerUserId;
    }

    private function ownerOperationDepartmentIdForRequest(Request $request, ?AssistantDomainStore $existingStore, ?int $ownerUserId): ?int
    {
        if ($ownerUserId === null) {
            return null;
        }

        $value = $request->input('operation_department_id');

        if ($value === null || $value === '' || $value === 'reserve') {
            return $ownerUserId === null
                ? null
                : ($existingStore?->owner_operation_department_id === null ? null : (int) $existingStore->owner_operation_department_id);
        }

        return (int) $value;
    }

    /**
     * A primary manager or administrator chooses the child departments explicitly.
     * A child-department member cannot alter access and new records are shared with
     * that member's own child department automatically.
     *
     * @return array{department_ids: list<int>, owner_department_id: ?int}
     */
    private function departmentAccessForRequest(
        Request $request,
        AdminUser $user,
        ?AssistantDomainStore $existingStore = null,
    ): array
    {
        if (!$this->authorization->canManageAllDomainStores($user)) {
            $department = $this->authorization->assistantChildDepartmentFor($user);

            abort_unless($department !== null, 403);

            if ($existingStore !== null) {
                return [
                    'department_ids' => $existingStore->authorizedDepartments()
                        ->pluck('admin_roles.id')
                        ->map(static fn ($id): int => (int) $id)
                        ->values()
                        ->all(),
                    'owner_department_id' => $existingStore->owner_department_id === null
                        ? null
                        : (int) $existingStore->owner_department_id,
                ];
            }

            return [
                'department_ids' => [(int) $department->getKey()],
                'owner_department_id' => (int) $department->getKey(),
            ];
        }

        $validated = $request->validate([
            'authorized_department_ids' => ['nullable', 'array'],
            'authorized_department_ids.*' => ['integer', 'distinct'],
            'owner_department_id' => ['nullable', 'integer'],
        ]);
        $departments = $this->authorization->assistantChildDepartments()->keyBy('id');
        $departmentIds = collect($validated['authorized_department_ids'] ?? [])
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values();

        if ($departmentIds->diff($departments->keys())->isNotEmpty()) {
            throw ValidationException::withMessages([
                'authorized_department_ids' => __('assistant.domain_stores.validation.invalid_department_access'),
            ]);
        }

        $ownerDepartmentId = isset($validated['owner_department_id'])
            ? (int) $validated['owner_department_id']
            : ($existingStore?->owner_department_id ? (int) $existingStore->owner_department_id : null);

        if ($ownerDepartmentId !== null && !$departments->has($ownerDepartmentId)) {
            throw ValidationException::withMessages([
                'owner_department_id' => __('assistant.domain_stores.validation.invalid_owner_department'),
            ]);
        }

        if ($ownerDepartmentId === null && $departmentIds->count() === 1) {
            $ownerDepartmentId = (int) $departmentIds->first();
        }

        return [
            'department_ids' => $departmentIds->all(),
            'owner_department_id' => $ownerDepartmentId,
        ];
    }

    private function updateDepartmentAccessBatch(Request $request, bool $grant): Response|RedirectResponse
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        abort_unless($this->authorization->canManageAllDomainStores($context['user']), 403);
        $validated = $request->validate([
            'selected_ids' => ['required', 'array', 'min:1', 'max:100'],
            'selected_ids.*' => ['required', 'integer', 'distinct'],
            'department_ids' => ['required', 'array', 'min:1'],
            'department_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $departmentIds = collect($validated['department_ids'])
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();
        $availableDepartmentIds = $this->authorization->assistantChildDepartments()
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id);

        if ($departmentIds->diff($availableDepartmentIds)->isNotEmpty()) {
            throw ValidationException::withMessages([
                'department_ids' => __('assistant.domain_stores.validation.invalid_department_access'),
            ]);
        }

        $selectedIds = collect($validated['selected_ids'])
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();
        $affected = DB::connection(config('admin.database.connection') ?: config('database.default'))
            ->transaction(function () use ($context, $departmentIds, $grant, $selectedIds): int {
                $stores = $this->scopedStoreQuery($context['user'])
                    ->whereKey($selectedIds->all())
                    ->orderBy('id')
                    ->get();
                $affected = 0;

                foreach ($stores as $store) {
                    $currentIds = $store->authorizedDepartments()
                        ->pluck('admin_roles.id')
                        ->map(static fn (mixed $id): int => (int) $id);
                    $changedIds = $grant
                        ? $departmentIds->diff($currentIds)
                        : $departmentIds->intersect($currentIds);

                    if ($changedIds->isEmpty()) {
                        continue;
                    }

                    $before = $store->historySnapshot();

                    if ($grant) {
                        $store->authorizedDepartments()->syncWithoutDetaching($changedIds->all());
                    } else {
                        $store->authorizedDepartments()->detach($changedIds->all());
                    }

                    $store->unsetRelation('authorizedDepartments');
                    $this->setLastOperator($store, $context['user']);
                    $store->save();
                    $this->history->recordUpdated($store, $before, $store->historySnapshot(), $context['user']);
                    $affected++;
                }

                return $affected;
            });

        return redirect()
            ->route('assistant.domain-stores.index')
            ->with($affected === 0 ? 'error' : 'success', $affected === 0
                ? __('assistant.domain_stores.messages.batch_access_unchanged')
                : __($grant
                    ? 'assistant.domain_stores.messages.batch_access_granted'
                    : 'assistant.domain_stores.messages.batch_access_revoked', ['count' => $affected]));
    }

    /** @return Collection<int, \App\Models\Department> */
    private function assignableOperationDepartments(AdminUser $user): Collection
    {
        $scopeMap = $this->storeOwners->scopeMap();
        $assistantDepartmentIds = $this->authorization->canManageAllDomainStores($user)
            ? collect(array_keys($scopeMap))
            : $this->authorization->assistantChildDepartmentsFor($user)->pluck('id');
        $operationDepartmentIds = $assistantDepartmentIds
            ->flatMap(static fn (mixed $departmentId): array => $scopeMap[(int) $departmentId] ?? [])
            ->map(static fn (mixed $departmentId): int => (int) $departmentId)
            ->unique()
            ->values();

        return $this->storeOwners->selectableScopeConfigurationDepartments()
            ->whereIn('id', $operationDepartmentIds->all())
            ->values();
    }

    private function updateOwnerBatch(Request $request, bool $clear): Response|RedirectResponse
    {
        $context = $this->portalContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        $this->permissions->ensureAllowed($context['user'], 'edit');
        abort_unless($this->authorization->canAssignStoreOwners($context['user']), 403);
        if ($clear) {
            throw ValidationException::withMessages(['owner_user_id' => __('assistant.domain_stores.javascript.owner_choose_required')]);
        }
        $clear = $request->input('operation_department_id') === 'reserve';
        $rules = [
            'selected_ids' => ['required', 'array', 'min:1', 'max:100'],
            'selected_ids.*' => ['required', 'integer', 'distinct'],
        ];

        if ($clear) {
            $rules['owner_user_id'] = ['prohibited'];
        } else {
            $rules['owner_user_id'] = ['required', 'integer'];
            $rules['operation_department_id'] = ['required', 'integer'];
        }
        $validated = $request->validate($rules);
        $selectedIds = collect($validated['selected_ids'])
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();
        $ownerUserId = null;
        $operationDepartment = null;

        if (!$clear) {
            $selectedDepartmentId = (int) $validated['operation_department_id'];
            $availableDepartments = $this->assignableOperationDepartments($context['user'])->keyBy('id');

            if (!$availableDepartments->has($selectedDepartmentId)) {
                throw ValidationException::withMessages([
                    'operation_department_id' => __('assistant.domain_stores.validation.invalid_owner_operation_department'),
                ]);
            }

            $ownerUserId = (int) $validated['owner_user_id'];
            $candidates = $this->storeOwners->eligibleUsersForOperationDepartment($selectedDepartmentId, includeDisabled: true);

            if (!$candidates->contains('id', $ownerUserId)) {
                throw ValidationException::withMessages([
                    'owner_user_id' => __('assistant.domain_stores.validation.invalid_owner_user'),
                ]);
            }

            $operationDepartment = $availableDepartments[$selectedDepartmentId];
        }

        $manualRegion = $this->requestedStoreRegion($request) ?: null;
        if (!$clear && !AssistantDomainStore::isManualRegionDepartment($operationDepartment?->name)) {
            $manualRegion = null;
        }
        $effectiveAt = $this->ownerEffectiveAt($request, required: true);
        $updated = DB::connection(config('admin.database.connection') ?: config('database.default'))
            ->transaction(function () use ($selectedIds, $ownerUserId, $operationDepartment, $context, $effectiveAt, $manualRegion, $request): int|JsonResponse {
                $stores = $this->scopedStoreQuery($context['user'])->whereKey($selectedIds->all())
                    ->with('ownerOperationDepartment:id,name')->orderBy('id')->lockForUpdate()->get();
                if ($stores->count() !== $selectedIds->count()) {
                    throw ValidationException::withMessages([
                        'selected_ids' => __('assistant.domain_stores.validation.owner_selection_changed'),
                    ]);
                }

                $count = 0;
                $newOwner = $ownerUserId === null ? null : AdminUser::query()->findOrFail($ownerUserId);
                $departmentId = $operationDepartment === null ? null : (int) $operationDepartment->getKey();

                if ($request->has('review') || app(StoreOperations::class)->installed()) {
                    $project = function (AssistantDomainStore $store) use ($ownerUserId, $departmentId, $manualRegion, $operationDepartment, $newOwner): void {
                        $manual = $store->allowsManualRegion();
                        if ($this->matchesCurrentOwnership($store, $ownerUserId, $departmentId)
                            && (!$manual || $manualRegion === null || $manualRegion === $store->region)) return;
                        $store->forceFill(['owner_user_id' => $ownerUserId, 'owner_operation_department_id' => $departmentId]);
                        $store->setRelation('ownerUser', $newOwner)->setRelation('ownerOperationDepartment', $operationDepartment);
                        $this->storeTeams->populate($store, $manualRegion ?? ($manual ? null : ''));
                    };
                    $preview = app(StoreBatchReview::class)->check($request, $stores, $context['user']->id, $effectiveAt, $project, true);
                    if ($preview) return $preview;
                }

                foreach ($stores as $store) {
                    $ownershipUnchanged = $this->matchesCurrentOwnership($store, $ownerUserId, $departmentId);
                    $hadManualRegion = $store->allowsManualRegion();
                    if ($ownershipUnchanged && (!$hadManualRegion || $manualRegion === null || $manualRegion === $store->region)) {
                        continue;
                    }

                    $before = $store->historySnapshot();
                    if (!$ownershipUnchanged && !$this->ownerTimeline->assign($store, $newOwner, $operationDepartment, $effectiveAt, $context['user'], appendOnly: true)) {
                        continue;
                    }
                    $matchesCurrent = $this->matchesCurrentOwnership($store, $ownerUserId, $departmentId);
                    $this->storeTeams->populate($store,
                        ($matchesCurrent ? $manualRegion : null) ?? ($hadManualRegion ? null : ''));
                    if (!$matchesCurrent && app(StoreOperations::class)->installed()) app(StoreOperations::class)->fail('later');
                    app(StoreOperations::class)->record($store, $effectiveAt, $context['user'], 'assigned');
                    $this->setLastOperator($store, $context['user']);
                    $store->save();
                    $this->history->recordUpdated($store, $before, $store->historySnapshot(), $context['user']);
                    $count++;
                }

                return $count;
            });

        if ($updated instanceof JsonResponse) return $updated;
        $message = $updated === 0
            ? __('assistant.domain_stores.messages.owner_unchanged')
            : __($clear
                ? 'assistant.domain_stores.messages.owner_set_to_reserve'
                : 'assistant.domain_stores.messages.owner_assigned', ['count' => $updated]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'updated_count' => $updated,
                'type' => $updated === 0 ? 'warning' : 'success',
            ]);
        }

        return $this->domainStoresIndexRedirect($request)
            ->with($updated === 0 ? 'error' : 'success', $message);
    }

    private function matchesCurrentOwnership(AssistantDomainStore $store, ?int $ownerId, ?int $departmentId): bool
    {
        return (string) $store->owner_user_id === (string) $ownerId
            && (string) $store->owner_operation_department_id === (string) $departmentId;
    }

    private function fillEditedStore(AssistantDomainStore $store, array $values): void
    {
        // The locked store may have a newer department sync than the global mailbox list.
        if (!array_key_exists('email', $values)
            || $this->emailPurchases->normalizedEmail($values['email']) === $this->emailPurchases->normalizedEmail($store->email)) {
            unset($values['email_purchased']);
        }
        $store->fill($values);
    }

    private function resetCheckForChangedDomain(AssistantDomainStore $store): void
    {
        if ($store->isDirty('domain')) {
            $store->forceFill(['domain_check_status' => AssistantDomainStore::DOMAIN_CHECK_NOT_CHECKED,
                'domain_check_root' => null, 'domain_checked_at' => null, 'domain_check_http_status' => null,
                'domain_check_message' => null]);
        }
    }

    private function requireBrushRegion(AssistantDomainStore $store): void
    {
        if ($store->owner_operation_department_id && $store->allowsManualRegion() && !$store->region) {
            throw ValidationException::withMessages(['region' => __('assistant.operations.region_required')]);
        }
    }

    private function recordOperation(Request $request, AssistantDomainStore $store, AdminUser $actor, string $event, ?Carbon $at = null): void
    {
        $operations = app(StoreOperations::class);
        if (!$operations->installed()) return;
        $at ??= $this->operationTime($request);
        if (!$at && $request->filled('owner_effective_at')) $at = $this->ownerEffectiveAt($request);
        $operations->record($store, $at, $actor, $event);
    }

    private function operationTime(Request $request): ?Carbon
    {
        if (!$request->filled('operation_effective_at')) return null;
        $request->validate(['operation_effective_at' => ['date']]);
        $at = Carbon::parse($request->input('operation_effective_at'), 'Asia/Shanghai')->utc();
        if ($at->isFuture()) app(StoreOperations::class)->fail('future');
        return $at;
    }

    private function requestedStoreRegion(Request $request): ?string
    {
        $validated = $request->validate([
            'region' => ['nullable', Rule::in(AssistantDomainStore::REGION_CODES)],
        ], [], [
            'region' => __('assistant.domain_stores.fields.region'),
        ]);

        return array_key_exists('region', $validated) ? (string) ($validated['region'] ?? '') : null;
    }

    private function ownerEffectiveAt(Request $request, bool $required = false): Carbon
    {
        $validated = $request->validate([
            'owner_effective_at' => [$required ? 'required' : 'nullable', 'date'],
        ], [
            'owner_effective_at.required' => __('assistant.domain_stores.validation.owner_effective_at_required'),
        ], [
            'owner_effective_at' => __('assistant.domain_stores.form.owner_effective_at'),
        ]);
        $value = $validated['owner_effective_at'] ?? null;
        if ($value === null || $value === '') return now()->utc();

        $effectiveAt = Carbon::parse($value, 'Asia/Shanghai')->utc();
        if ($effectiveAt->greaterThan(now()->utc())) {
            throw ValidationException::withMessages([
                'owner_effective_at' => __('assistant.domain_stores.validation.owner_effective_at_future'),
            ]);
        }

        return $effectiveAt;
    }

    /** @param list<int> $departmentIds */
    private function syncDepartmentAccess(AssistantDomainStore $store, array $departmentIds): void
    {
        $store->authorizedDepartments()->sync($departmentIds);
        $store->unsetRelation('authorizedDepartments');
    }

    /** @return array<string, mixed> */
    private function validatedData(Request $request, ?AssistantDomainStore $ignoreStore = null, ?AdminUser $user = null): array
    {
        foreach ([
            'site_builder', 'shop_name', 'domain', 'email', 'project', 'user_name',
            'credit_card', 'wallet', 'paypal', 'other_payment', 'shop_login_url', 'store_prefix',
            'tongtu_prefix',
            'shopify_client_id', 'shopify_client_secret', 'xshoppy_api_key', 'xshoppy_password', 'shopline_app_token', 'nbc_app_token', 'shopyy_app_token', 'payment_card', 'remark',
        ] as $field) {
            if ($request->has($field)) {
                $request->merge([$field => trim((string) $request->input($field))]);
            }
        }

        $rules = $ignoreStore === null ? $this->createRules() : $this->storeRules();
        // Only the single-store editor delegates this field to the domain checker.
        unset($rules['domain_check_status']);
        if ($request->input('operation_department_id') === 'reserve') {
            throw ValidationException::withMessages([
                'operation_department_id' => __('assistant.domain_stores.javascript.owner_department_required'),
            ]);
        }
        $attributes = [];
        foreach (array_keys($rules) as $field) {
            $attributes[$field] = AssistantDomainStore::fieldLabel(explode('.', $field)[0]);
        }
        $data = $this->normalizeValidatedData($request->validate($rules, [
            'shop_login_url.required' => __('assistant.domain_stores.validation.login_url_required'),
        ], $attributes));
        if ($ignoreStore === null) {
            $data['domain_check_status'] = AssistantDomainStore::DOMAIN_CHECK_NOT_CHECKED;
        }

        if ($user !== null) {
            $this->ensureQuickOptionValuesAreAllowed($data, $user, $ignoreStore);
        }

        if ($this->storeDomainPairExists($data, $ignoreStore)) {
            throw ValidationException::withMessages([
                'shop_name' => __('assistant.domain_stores.validation.store_domain_exists'),
            ]);
        }

        return $data;
    }

    private function canManageStoreQuickOptions(AdminUser $user): bool
    {
        return $this->authorization->canManageQuickOptions($user)
            && $this->permissions->forUser($user)['edit'];
    }

    /** @param array<string, mixed> $data */
    private function ensureQuickOptionValuesAreAllowed(
        array $data,
        AdminUser $user,
        ?AssistantDomainStore $existingStore = null,
        string $fieldPrefix = '',
        bool $allowQuickOptionManagerCustomValues = true,
    ): void
    {
        if ($allowQuickOptionManagerCustomValues && $this->canManageStoreQuickOptions($user)) {
            return;
        }

        $quickOptions = AssistantDomainStoreQuickOption::valuesByField();
        $allowed = [
            'site_builder' => [...array_keys(AssistantDomainStore::siteBuilderOptions()), ...($quickOptions['site_builder'] ?? [])],
            'credit_card' => [...array_keys(AssistantDomainStore::creditCardOptions()), ...($quickOptions['credit_card'] ?? [])],
            'wallet' => [...array_keys(AssistantDomainStore::walletOptions()), ...($quickOptions['wallet'] ?? [])],
            'paypal' => [...array_keys(AssistantDomainStore::paypalOptions()), ...($quickOptions['paypal'] ?? [])],
            'other_payment' => [...array_keys(AssistantDomainStore::otherPaymentOptions()), ...($quickOptions['other_payment'] ?? [])],
            'project' => $quickOptions['project'] ?? [],
            'erp' => [...array_keys(AssistantDomainStore::erpOptions()), ...($quickOptions['erp'] ?? [])],
        ];
        $existingValues = [
            'site_builder' => (string) ($existingStore?->site_builder ?? ''),
            'credit_card' => (string) ($existingStore?->credit_card ?? ''),
            'wallet' => (string) ($existingStore?->wallet ?? ''),
            'paypal' => (string) ($existingStore?->paypal ?? ''),
            'other_payment' => (string) ($existingStore?->other_payment ?? ''),
            'project' => (string) ($existingStore?->project ?? ''),
            'erp' => AssistantDomainStore::normalizeMultiValue($existingStore?->erp),
        ];
        $errors = [];

        foreach (['site_builder', 'credit_card', 'wallet', 'paypal', 'other_payment', 'project'] as $field) {
            $value = trim((string) ($data[$field] ?? ''));
            if ($value !== '' && !in_array($value, [...$allowed[$field], $existingValues[$field]], true)) {
                $errors[$fieldPrefix.$field] = __('assistant.domain_stores.form.picker_invalid');
            }
        }
        foreach (AssistantDomainStore::normalizeMultiValue($data['erp'] ?? null) as $value) {
            if (!in_array($value, [...$allowed['erp'], ...$existingValues['erp']], true)) {
                $errors[$fieldPrefix.'erp'] = __('assistant.domain_stores.form.picker_invalid');
                break;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @param array<string, mixed> $data
     *  @return array<string, mixed>
     */
    private function normalizeValidatedData(array $data): array
    {
        $erp = AssistantDomainStore::normalizeMultiValue($data['erp'] ?? null);
        $data['erp'] = $erp === [] ? null : $erp;

        $data['email_purchased'] = $this->emailPurchases->isPurchased($data['email'] ?? null);

        return $data;
    }

    /** @param array<string, mixed> $data */
    private function storeDomainPairExists(array $data, ?AssistantDomainStore $ignoreStore = null): bool
    {
        $query = AssistantDomainStore::query()
            ->where('shop_name', (string) $data['shop_name'])
            ->where('domain', (string) $data['domain']);

        if ($ignoreStore?->getKey() !== null) {
            $query->where('id', '<>', $ignoreStore->getKey());
        }

        return $query->exists();
    }

    /**
     * @return array{selected_ids: list<int>, fields: list<string>, values: array<string, mixed>}
     */
    private function batchUpdatePayload(Request $request): array
    {
        $selectedIds = $this->selectedBatchStoreIds($request);
        $selectedFields = $this->selectedBatchEditableFields($request);
        if (count($selectedIds) > 1 && array_intersect($selectedFields, ['shop_name', 'domain', 'shop_login_url', 'shopify_client_id', 'shopify_client_secret'])) {
            throw ValidationException::withMessages(['fields' => __('assistant.review.confirm_one')]);
        }
        $submittedValues = $request->input('values', []);

        if (!is_array($submittedValues)) {
            throw ValidationException::withMessages([
                'values' => __('assistant.domain_stores.batch_update.records_required'),
            ]);
        }

        $values = array_intersect_key($submittedValues, array_flip($selectedFields));

        $clear = $request->validate(['clear' => ['sometimes', 'array'], 'clear.*' => ['string']])['clear'] ?? [];
        foreach ($selectedFields as $field) {
            if (in_array($field, $clear, true) && in_array('nullable', $this->storeRules()[$field], true)) {
                $values[$field] = null;
            } elseif (blank($values[$field] ?? null) || ($field === 'erp' && !AssistantDomainStore::normalizeMultiValue($values[$field]))) {
                throw ValidationException::withMessages(['values.'.$field => __('assistant.review.blank')]);
            }
        }

        foreach (array_intersect($this->batchEditableStringFields(), $selectedFields) as $field) {
            if (array_key_exists($field, $values) && is_scalar($values[$field])) {
                $values[$field] = trim((string) $values[$field]);
            }
        }

        foreach (array_intersect(['team', 'erp'], $selectedFields) as $field) {
            $values[$field] = AssistantDomainStore::normalizeMultiValue($values[$field] ?? null);
        }

        $validator = Validator::make($values, $this->batchRulesForFields($selectedFields));

        if ($validator->fails()) {
            $errors = [];

            foreach ($validator->errors()->toArray() as $field => $messages) {
                $errors['values.'.$field] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }

        $values = $validator->validated();

        foreach (array_intersect(['team', 'erp'], $selectedFields) as $field) {
            $normalized = AssistantDomainStore::normalizeMultiValue($values[$field] ?? null);
            $values[$field] = $normalized === [] ? null : $normalized;
        }

        if (in_array('email', $selectedFields, true)) {
            $values['email_purchased'] = $this->emailPurchases->isPurchased($values['email'] ?? null);
        }

        return [
            'selected_ids' => $selectedIds,
            'fields' => $selectedFields,
            'values' => $values,
        ];
    }

    /**
     * Validate every final pair before writing any selected record, so batch
     * editing cannot create duplicate store/domain records or partial saves.
     *
     * @param array<int, array<string, mixed>> $records
     * @param list<int> $selectedIds
     */
    private function ensureBatchStoreDomainPairsAreUnique(array $records, array $selectedIds, string $errorField): void
    {
        $pairs = [];

        foreach ($records as $storeId => $data) {
            $shopName = (string) $data['shop_name'];
            $domain = (string) $data['domain'];
            $key = strtolower($shopName)."\0".strtolower($domain);

            if (isset($pairs[$key])) {
                throw ValidationException::withMessages([
                    'values.'.$errorField => __('assistant.domain_stores.batch_update.duplicate_pair'),
                ]);
            }

            $pairs[$key] = [
                'store_id' => $storeId,
                'shop_name' => $shopName,
                'domain' => $domain,
            ];
        }

        $conflicts = AssistantDomainStore::query()
            ->whereNotIn('id', $selectedIds)
            ->where(function (Builder $query) use ($pairs): void {
                foreach ($pairs as $pair) {
                    $query->orWhere(function (Builder $pairQuery) use ($pair): void {
                        $pairQuery
                            ->where('shop_name', $pair['shop_name'])
                            ->where('domain', $pair['domain']);
                    });
                }
            })
            ->get(['shop_name', 'domain']);

        if ($conflicts->isNotEmpty()) {
            $errors = [];

            foreach ($conflicts as $conflict) {
                $key = strtolower((string) $conflict->shop_name)."\0".strtolower((string) $conflict->domain);
                $storeId = $pairs[$key]['store_id'] ?? null;

                if ($storeId !== null) {
                    $errors['values.'.$errorField] = [
                        __('assistant.domain_stores.validation.store_domain_exists'),
                    ];
                }
            }

            if ($errors === []) {
                $errors['values'] = [__('assistant.domain_stores.validation.store_domain_exists')];
            }

            throw ValidationException::withMessages($errors);
        }
    }

    /** @return list<int> */
    private function selectedBatchStoreIds(Request $request): array
    {
        $validated = Validator::make($request->all(), [
            'selected_ids' => ['required', 'array', 'min:1', 'max:100'],
            'selected_ids.*' => ['required', 'integer', 'distinct'],
        ])->validate();
        $selectedIds = collect($validated['selected_ids'])
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();

        if ($selectedIds->count() > 20) {
            throw ValidationException::withMessages([
                'selected_ids' => __('assistant.domain_stores.batch_update.max_records', ['count' => 20]),
            ]);
        }

        return $selectedIds->all();
    }

    /** @return list<string> */
    private function selectedBatchEditableFields(Request $request): array
    {
        $validated = Validator::make($request->all(), [
            'fields' => ['required', 'array', 'min:1', 'max:25'],
            'fields.*' => ['required', 'string', 'distinct'],
        ])->validate();
        $requestedFields = collect($validated['fields'])
            ->filter(static fn (mixed $field): bool => is_string($field))
            ->values()
            ->all();
        $fields = collect($requestedFields)
            ->filter(fn (string $field): bool => in_array($field, $this->batchEditableFields(), true))
            ->values()
            ->all();

        if ($fields === [] || count($fields) !== count($requestedFields)) {
            throw ValidationException::withMessages([
                'fields' => __('assistant.domain_stores.batch_update.choose_fields'),
            ]);
        }

        return $fields;
    }

    /** @return list<string> */
    private function batchEditableFields(): array
    {
        return [
            'shop_name', 'domain', 'shop_login_url', 'email', 'domain_expires_at', 'email_bound',
            'project', 'user_name',
            'site_builder', 'erp', 'credit_card', 'wallet', 'paypal', 'other_payment', 'payment_card',
            'store_prefix', 'tongtu_prefix', 'shopify_client_id', 'shopify_client_secret',
            'shop_status', 'plan_expires_at', 'remark',
        ];
    }

    /** @param list<string> $fields
     *  @return array<string, array<int, string>>
     */
    private function batchRulesForFields(array $fields): array
    {
        // The batch preview validates the merged fields for each shop separately.
        $rules = $this->storeRules(batch: true);
        $selectedRules = [];

        foreach ($fields as $field) {
            if (isset($rules[$field])) {
                $selectedRules[$field] = $rules[$field];
            }

            if (in_array($field, ['team', 'erp'], true) && isset($rules[$field.'.*'])) {
                $selectedRules[$field.'.*'] = $rules[$field.'.*'];
            }
        }

        return $selectedRules;
    }

    /** @return list<string> */
    private function batchEditableStringFields(): array
    {
        return [
            'site_builder', 'shop_name', 'domain', 'email', 'project', 'user_name',
            'credit_card', 'wallet', 'paypal', 'other_payment', 'shop_login_url', 'store_prefix',
            'tongtu_prefix',
            'shopify_client_id', 'shopify_client_secret', 'payment_card', 'remark',
        ];
    }

    /** @return \Illuminate\Support\Collection<int, AssistantDomainStore> */
    private function batchEditableStores(AdminUser $user, array $selectedIds)
    {
        $stores = $this->scopedStoreQuery($user)
            ->with('authorizedDepartments')
            ->whereKey($selectedIds)
            ->orderBy('id')->lockForUpdate()
            ->get();

        if ($stores->count() !== count($selectedIds)) {
            throw ValidationException::withMessages([
                'selected_ids' => __('assistant.domain_stores.messages.batch_update_missing'),
            ]);
        }

        return $stores;
    }

    private function domainStoresIndexRedirect(Request $request): RedirectResponse
    {
        $fallback = redirect()->route('assistant.domain-stores.index');
        $returnTo = $request->input('return_to');

        if (!is_string($returnTo) || $returnTo === '') {
            return $fallback;
        }

        $expected = parse_url(route('assistant.domain-stores.index'));
        $candidate = parse_url($returnTo);

        if (!is_array($expected) || !is_array($candidate)) {
            return $fallback;
        }

        foreach (['scheme', 'host', 'port', 'path'] as $part) {
            if (($candidate[$part] ?? null) !== ($expected[$part] ?? null)) {
                return $fallback;
            }
        }

        return redirect()->to($returnTo);
    }

    private function isModalFormRequest(Request $request): bool
    {
        return $request->boolean('modal') && $request->ajax();
    }

    /** @return array{attempted:bool, webhook_active:bool, webhook_error:?string} */
    private function autoRegisterWebhook(AssistantDomainStore $store, AdminUser $actor): array
    {
        if (!$this->canAutoRegisterWebhook($store)) {
            return ['attempted' => false, 'webhook_active' => false, 'webhook_error' => null];
        }

        $result = $this->shopify->registerStoreWebhooks($store, $actor);

        return ['attempted' => true, ...$result];
    }

    private function canAutoRegisterWebhook(AssistantDomainStore $store): bool
    {
        return $store->site_builder === 'shopify'
            && $store->shop_status === AssistantDomainStore::SHOP_STATUS_IN_USE
            && filled($store->shop_login_url)
            && filled($store->shopify_client_id)
            && filled($store->shopify_client_secret);
    }

    /** @param array<string, mixed> $data
     *  @return array{field: string, value: string, reason: string, hint: string}
     */
    private function duplicateStoreDomainImportIssue(array $data): array
    {
        return [
            'field' => __('assistant.domain_stores.validation.store_domain_pair'),
            'value' => __('assistant.domain_stores.validation.store_domain_pair_value', [
                'shop_name' => (string) $data['shop_name'],
                'domain' => (string) $data['domain'],
            ]),
            'reason' => __('assistant.domain_stores.validation.store_domain_exists'),
            'hint' => __('assistant.domain_stores.validation.store_domain_exists_hint'),
        ];
    }

    /** @return array<string, array<int, string>> */
    private function importRules(): array
    {
        return array_replace($this->createRules(), [
            'owner_user_id' => ['nullable', 'required_with:operation_department_id', 'integer', 'min:1'],
            'operation_department_id' => ['nullable', 'required_with:owner_user_id', 'integer', 'min:1'],
        ]);
    }

    /** New records, including imports, require a builder and domain expiry. */
    private function createRules(): array
    {
        return array_replace($this->storeRules(), [
            'site_builder' => ['required', 'string', 'max:100'],
            'domain_expires_at' => ['required', 'date'],
        ]);
    }

    private function storeRules(bool $batch = false): array
    {
        $rules = [
            'site_builder' => ['nullable', 'string', 'max:100'],
            'shop_name' => ['required', 'string', 'max:100'],
            'domain' => ['required', 'string', 'max:191'],
            'domain_expires_at' => ['nullable', 'date'],
            'domain_check_status' => ['required', 'in:'.implode(',', array_keys(AssistantDomainStore::domainCheckLabels()))],
            'email' => ['nullable', 'email', 'max:191'],
            'email_bound' => ['required', 'boolean'],
            'project' => ['required', 'string', 'max:100'],
            'user_name' => ['nullable', 'string', 'max:100'],
            'erp' => ['nullable', 'array', 'max:20'],
            'erp.*' => ['required', 'string', 'max:100'],
            'credit_card' => ['nullable', 'string', 'max:100'],
            'wallet' => ['nullable', 'string', 'max:100'],
            'paypal' => ['nullable', 'string', 'max:100'],
            'other_payment' => ['nullable', 'string', 'max:100'],
            'shop_login_url' => ['nullable', 'string', 'max:2048'],
            'store_prefix' => ['nullable', 'string', 'max:100'],
            'tongtu_prefix' => ['nullable', 'string', 'max:100'],
            'shopify_client_id' => ['nullable', 'string', 'max:255'],
            'shopify_client_secret' => ['nullable', 'string', 'max:255'],
            'xshoppy_api_key' => ['nullable', 'string', 'max:255'],
            'xshoppy_password' => ['nullable', 'string', 'max:255'],
            'shopline_app_token' => ['nullable', 'string', 'max:65535'],
            'nbc_app_token' => ['nullable', 'string', 'max:65535'],
            'shopyy_app_token' => ['nullable', 'string', 'max:65535'],
            'shop_status' => ['required', 'in:'.implode(',', array_keys(AssistantDomainStore::shopStatusLabels()))],
            'plan_expires_at' => ['nullable', 'date'],
            'payment_card' => ['nullable', 'string', 'max:255'],
            'remark' => ['nullable', 'string', 'max:2000'],
        ];
        if (!$batch) {
            $rules['shop_login_url'][] = Rule::when(
                static fn ($input) => AssistantDomainStore::requiresLoginUrl($input->site_builder),
                ['required']
            );
        }

        return $rules;
    }

    /**
     * Convert internal validator rule names into import-friendly, field-level messages.
     *
     * @param array<string, mixed> $data
     * @param array<string, array<string, array<int, mixed>>> $failedRules
     * @return list<array{field: string, value: string, reason: string, hint: ?string}>
     */
    private function formatImportValidationIssues(array $data, array $failedRules): array
    {
        $issues = [];

        foreach ($failedRules as $attribute => $rules) {
            $field = explode('.', $attribute)[0];
            $value = data_get($data, $attribute);

            foreach ($rules as $rule => $parameters) {
                $rule = strtolower($rule);

                $issues[] = [
                    'field' => $this->importFieldLabel($field, $attribute),
                    'value' => $this->formatImportIssueValue($value),
                    'reason' => $this->importValidationReason($field, $attribute, $rule),
                    'hint' => $this->importValidationHint($field, $attribute, $rule, $parameters),
                ];
            }
        }

        return $issues;
    }

    /**
     * @param array<string, mixed> $data
     * @return list<array{field: string, value: string, reason: string, hint: null}>
     */
    private function formatImportExceptionIssues(array $data, ValidationException $exception): array
    {
        return collect($exception->errors())
            ->map(function (array $messages, string $attribute) use ($data): array {
                $field = explode('.', $attribute)[0];

                return [
                    'field' => $this->importFieldLabel($field, $attribute),
                    'value' => $this->formatImportIssueValue(data_get($data, $attribute)),
                    'reason' => implode(' ', $messages),
                    'hint' => null,
                ];
            })
            ->values()
            ->all();
    }

    private function importFieldLabel(string $field, string $attribute): string
    {
        $label = AssistantDomainStore::fieldLabel($field);
        $segments = explode('.', $attribute);

        if (isset($segments[1]) && ctype_digit($segments[1])) {
            return __('assistant.domain_stores.import.nested_field', [
                'field' => $label,
                'number' => (int) $segments[1] + 1,
            ]);
        }

        return $label;
    }

    private function formatImportIssueValue(mixed $value): string
    {
        if ($value === null || $value === '' || (is_array($value) && $value === [])) {
            return __('assistant.domain_stores.validation.empty_value');
        }

        if (is_bool($value)) {
            return $value ? __('assistant.domain_stores.common.yes') : __('assistant.domain_stores.common.no');
        }

        if (is_array($value)) {
            return implode(',', array_map(static fn (mixed $item): string => (string) $item, $value));
        }

        return (string) $value;
    }

    private function importValidationReason(string $field, string $attribute, string $rule): string
    {
        return match ($rule) {
            'required' => __('assistant.domain_stores.validation.required'),
            'email' => __('assistant.domain_stores.validation.email'),
            'url' => __('assistant.domain_stores.validation.url'),
            'date' => __('assistant.domain_stores.validation.date'),
            'in' => __('assistant.domain_stores.validation.in'),
            'boolean' => __('assistant.domain_stores.validation.boolean'),
            'array' => __('assistant.domain_stores.validation.array'),
            'max' => in_array($field, ['team', 'erp'], true) && !str_contains($attribute, '.')
                ? __('assistant.domain_stores.validation.max_items')
                : __('assistant.domain_stores.validation.max_length'),
            default => __('assistant.domain_stores.validation.invalid'),
        };
    }

    /** @param array<int, mixed> $parameters */
    private function importValidationHint(string $field, string $attribute, string $rule, array $parameters): ?string
    {
        if ($field === 'shop_login_url' && $rule === 'required') {
            return __('assistant.domain_stores.validation.login_url_required');
        }

        if ($rule === 'email') {
            return __('assistant.domain_stores.validation.email_hint');
        }

        if ($rule === 'url') {
            return __('assistant.domain_stores.validation.url_hint');
        }

        if ($rule === 'date') {
            return __('assistant.domain_stores.validation.date_hint');
        }

        if ($rule === 'boolean') {
            return __('assistant.domain_stores.validation.boolean_hint');
        }

        if ($rule === 'array') {
            return __('assistant.domain_stores.validation.array_hint');
        }

        if ($rule === 'max') {
            if (in_array($field, ['team', 'erp'], true) && !str_contains($attribute, '.')) {
                return __('assistant.domain_stores.validation.max_items_hint');
            }

            return isset($parameters[0])
                ? __('assistant.domain_stores.validation.max_length_hint', ['max' => $parameters[0]])
                : null;
        }

        if ($rule !== 'in') {
            return null;
        }

        $options = match ($field) {
            'site_builder' => array_values(AssistantDomainStore::siteBuilderOptions()),
            'domain_check_status' => array_values(AssistantDomainStore::domainCheckLabels()),
            'shop_status' => array_values(AssistantDomainStore::shopStatusLabels()),
            'credit_card' => array_values(AssistantDomainStore::creditCardOptions()),
            'wallet' => array_values(AssistantDomainStore::walletOptions()),
            'paypal' => array_values(AssistantDomainStore::paypalOptions()),
            'other_payment' => array_values(AssistantDomainStore::otherPaymentOptions()),
            default => [],
        };

        return $options === []
            ? null
            : __('assistant.domain_stores.validation.allowed_values_hint', ['values' => implode('、', $options)]);
    }

    /** @param array<string, string> $allowed */
    private function filterEnum(Request $request, string $field, array $allowed): string
    {
        $rawValue = $request->input($field, '');
        $value = is_scalar($rawValue) ? trim((string) $rawValue) : '';

        return array_key_exists($value, $allowed) ? $value : '';
    }

    private function filterText(Request $request, string $field): string
    {
        $value = $request->input($field, '');

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** @param list<string> $values */
    private function applyScalarListFilter(Builder $query, string $column, array $values, bool $allowUnmatched = false): void
    {
        if ($values === []) {
            return;
        }

        $includeUnmatched = $allowUnmatched && in_array(self::FILTER_UNMATCHED, $values, true);
        $matchedValues = array_values(array_filter(
            $values,
            static fn (string $value): bool => $value !== self::FILTER_UNMATCHED,
        ));

        $query->where(function (Builder $choices) use ($column, $matchedValues, $includeUnmatched): void {
            if ($matchedValues !== []) {
                $choices->whereIn($column, $matchedValues);
            }

            if ($includeUnmatched) {
                $missing = static fn (Builder $value): Builder => $value
                    ->whereNull($column)
                    ->orWhere($column, '');

                $matchedValues === [] ? $choices->where($missing) : $choices->orWhere($missing);
            }
        });
    }

    /** @param list<string> $values */
    private function applyJsonListFilter(Builder $query, string $column, array $values, bool $allowUnmatched = false): void
    {
        if ($values === []) {
            return;
        }

        $includeUnmatched = $allowUnmatched && in_array(self::FILTER_UNMATCHED, $values, true);
        $matchedValues = array_values(array_filter(
            $values,
            static fn (string $value): bool => $value !== self::FILTER_UNMATCHED,
        ));

        $query->where(function (Builder $choices) use ($column, $matchedValues, $includeUnmatched): void {
            foreach ($matchedValues as $index => $value) {
                $index === 0
                    ? $choices->whereJsonContains($column, $value)
                    : $choices->orWhereJsonContains($column, $value);
            }

            if ($includeUnmatched) {
                $missing = static fn (Builder $value): Builder => $value
                    ->whereNull($column)
                    ->orWhereJsonLength($column, 0);

                $matchedValues === [] ? $choices->where($missing) : $choices->orWhere($missing);
            }
        });
    }

    /** @return list<string> */
    private function filterTextList(Request $request, string $field): array
    {
        $value = $request->input($field, []);
        $values = is_array($value) ? $value : [$value];

        return collect($values)
            ->filter(static fn (mixed $item): bool => is_scalar($item))
            ->map(static fn (mixed $item): string => trim((string) $item))
            ->filter(static fn (string $item): bool => $item !== '')
            ->unique()
            ->take(50)
            ->values()
            ->all();
    }

    private function filterKeyword(Request $request): string
    {
        $keyword = $this->filterText($request, 'keyword');

        return $this->keywordTerms($keyword) === [] ? '' : $keyword;
    }

    private function filterBoolean(Request $request, string $field): string
    {
        $rawValue = $request->input($field, '');
        $value = is_scalar($rawValue) ? (string) $rawValue : '';

        return in_array($value, ['0', '1'], true) ? $value : '';
    }

    private function filterPositiveInteger(Request $request, string $field): string
    {
        $rawValue = $request->input($field, '');
        $value = is_scalar($rawValue) ? (int) $rawValue : 0;

        return $value > 0 ? (string) $value : '';
    }

    private function filterDate(Request $request, string $field): string
    {
        $rawValue = $request->input($field, '');
        $value = is_scalar($rawValue) ? trim((string) $rawValue) : '';
        $date = \DateTime::createFromFormat('!Y-m-d', $value);

        return $date instanceof \DateTimeInterface && $date->format('Y-m-d') === $value ? $value : '';
    }

    /** @return list<string> */
    private function keywordTerms(string $keyword): array
    {
        $terms = [];

        foreach (preg_split('/[,，]+/u', $keyword) ?: [] as $term) {
            $term = trim($term);

            if ($term !== '' && !in_array($term, $terms, true)) {
                $terms[] = $term;
            }
        }

        return $terms;
    }

    private function containsValue(string $value): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value).'%';
    }

    private function setLastOperator(AssistantDomainStore $store, AdminUser $user): void
    {
        $store->last_operator_id = $user->getKey();
        $store->last_operator_name = $user->name;
    }
}
