<?php

namespace App\Portals\Uppay;

use App\Models\AdminUser;
use App\Portal\Http\Controllers\PortalEntryController;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class RiskPortalController
{
    public function __construct(
        private readonly PortalEntryController $entry,
        private readonly RiskStore $store,
        private readonly RiskDisplay $display,
        private readonly RiskDateQueries $dates,
        private readonly RiskRemediation $remediation,
    ) {}

    public function index(Request $request, string $period): HttpResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;

        $user = $context['user'];
        $administrator = $user->isAdministrator();
        $grant = $administrator ? [] : $this->store->dataScopeFor($user);
        $dataAuthorized = $administrator || (bool) array_filter($grant);
        $scopeId = $administrator ? 'administrator' : hash('sha256', json_encode($grant, JSON_THROW_ON_ERROR));
        $period = (int) $period;
        $dateFilters = $request->validate([
            'account' => 'nullable|string|max:191',
            'order_from' => 'nullable|required_with:order_to|date_format:Y-m-d',
            'order_to' => 'nullable|required_with:order_from|date_format:Y-m-d|after_or_equal:order_from',
        ], [
            'order_from.*' => '请选择有效的开始日期。',
            'order_to.*' => '请选择有效的结束日期，不能早于开始日期。',
        ]);

        if ($request->isMethod('HEAD')) {
            $sourceId = $dataAuthorized
                ? ($this->store->displaySnapshots()->useWritePdo()->where('period', $period)->value('revision')
                    ?? $this->store->batches()->useWritePdo()->where('period', $period)->value('source_id') ?? 0)
                : 0;

            if ($sourceId && isset($dateFilters['order_from'])) {
                $sourceId = $this->dates->sourceId($period, (string) $sourceId, $dateFilters);
            }
            return response('', 200, [
                'Cache-Control' => 'private, no-store',
                'X-Uppay-Risk-Source-Id' => (string) $sourceId,
                'X-Uppay-Risk-View-Revision' => $sourceId.':'.$scopeId,
            ]);
        }

        $dimensions = ['domain' => '项目 - 域名', 'owner' => '项目 - 运营', 'department' => '项目 - 团队', 'region' => '项目 - 地区'];
        $filters = $dateFilters + $request->validate([
            'export' => 'sometimes|in:xlsx',
            'dimension' => ['nullable', Rule::in(array_keys($dimensions))], 'q' => 'nullable|string|max:120',
            'status' => 'nullable|in:red,yellow', 'currency' => 'nullable|string|max:16', 'project' => 'nullable|string|max:191',
            'domain' => 'nullable|string|max:253', 'owner' => 'nullable|string|max:253',
            'team' => 'nullable|integer|min:1', 'region' => 'nullable|integer|min:1',
            'per_page' => ['nullable', 'integer', Rule::in([5, 10, 20, 50, 100])], 'page' => 'nullable|integer|min:1',
            'check_sort' => 'nullable|in:orders,ratio', 'check_sort_direction' => 'nullable|in:asc,desc',
        ]);
        $dimension = $filters['dimension'] ?? 'domain';
        $refresh = $request->header('X-Uppay-Risk-Refresh') === '1';

        if ($dataAuthorized) {
            $snapshot = $this->store->displaySnapshots()->useWritePdo()->where('period', $period)->whereNotNull('revision')->first();
            abort_if(! $snapshot && isset($filters['order_from']), 422, '请等待财务端同步完整检查结果。');
            [$batch, $alerts, $facets, $references, $accountOptions, $facetLinks, $checkSummary] = $snapshot !== null
                ? $this->display->page($snapshot, $user, $filters, $dimension, $grant)
                : $this->legacyPage($user, $period, $filters, $dimension, $grant);
            if (isset($filters['export'])) {
                return RiskResultExport::download($period, $dimensions[$dimension], $batch, $alerts, $accountOptions);
            }
        } else {
            abort_if(isset($filters['export']), 403);
            $batch = null;
            $alerts = new LengthAwarePaginator([], 0, (int) ($filters['per_page'] ?? 20), 1);
            $facets = array_fill_keys(['currency', 'project', 'domain', 'owner', 'team', 'region'], collect());
            $references = $accountOptions = $facetLinks = collect();
            $checkSummary = null;
        }

        if (isset($filters['page'])) {
            $filters['page'] = $alerts->currentPage();
        }
        $remediationCases = isset($batch->covered_through)
            ? $this->remediation->forAlerts($user, $alerts, $batch->covered_through) : [];

        $view = $refresh ? 'portals.uppay.risk-panel' : 'portals.uppay.risk';
        return response()->view($view, $context + compact('period', 'batch', 'alerts', 'filters', 'dimensions', 'dimension', 'facets', 'references', 'accountOptions', 'facetLinks', 'checkSummary', 'dataAuthorized', 'scopeId', 'remediationCases'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function legacyPage(AdminUser $user, int $period, array $filters, string $dimension, array $grant): array
    {
        // A shared batch lock keeps the date header, facets and alerts on the
        // same publication while the sender can replace a completed batch.
        return $this->store->database()->transaction(function () use ($user, $period, $filters, $dimension, $grant): array {
            $batch = $this->store->batches()->where('period', $period)->sharedLock()->first();
            $base = $this->store->visibleAlerts($user, $period, $grant);
            $accountOptions = (clone $base)
                ->select('alerts.account')->where('alerts.account', '<>', '')->distinct()->pluck('alerts.account')->sort()
                ->mapWithKeys(static fn ($account) => [$account => $account]);
            $query = $base->where('alerts.dimension', $dimension)->where('alerts.account', $filters['account'] ?? '');
            $visible = (clone $query)->get();
            $facetLinks = $visible->flatMap(function ($row) {
                $domains = $row->domains ? json_decode($row->domains, true, flags: JSON_THROW_ON_ERROR) : [$row->domain];
                return array_map(fn ($domain) => ['project' => $row->project, 'domain' => $domain, 'owner' => $row->owner,
                    'region' => $row->region_label === null ? '' : (string) $row->region_id,
                    'team' => $row->team_name === null ? '' : (string) $row->team_scope_id], $domains);
            })->uniqueStrict()->values();
            $facets = [
                'currency' => $visible->pluck('currency')->filter()->unique()->sort(),
                'project' => $visible->pluck('project')->filter()->unique()->sort(),
                'domain' => $visible->flatMap(fn ($row) => $row->domains ? json_decode($row->domains, true, flags: JSON_THROW_ON_ERROR) : [$row->domain])->unique()->sort(),
                'owner' => $visible->pluck('owner')->filter()->unique()->sort(),
                'team' => $visible->whereNotNull('team_name')->pluck('team_name', 'team_scope_id')->sort(),
                'region' => $visible->whereNotNull('region_label')->pluck('region_label', 'region_id')->sort(),
            ];
            foreach (['currency' => 'alerts.currency', 'project' => 'alerts.project', 'owner' => 'alerts.owner', 'team' => 'teams.id', 'region' => 'regions.id'] as $filter => $column) {
                if (filled($filters[$filter] ?? null)) $query->where($column, $filters[$filter]);
            }
            if (filled($filters['domain'] ?? null)) {
                $query->where(fn ($domains) => $domains->whereJsonContains('alerts.domains', $filters['domain'])
                    ->orWhere(fn ($legacy) => $legacy->whereNull('alerts.domains')->where('alerts.domain', $filters['domain'])));
            }
            if (filled($filters['q'] ?? null)) {
                $text = '%'.$filters['q'].'%';
                $query->where(fn ($scope) => $scope->whereLike('alerts.domain', $text)->orWhereLike('alerts.owner', $text)
                    ->orWhereLike('alerts.project', $text)
                    ->orWhereLike('teams.label', $text)->orWhereLike('regions.label', $text)
                    ->orWhereJsonContains('alerts.domains', $filters['q']));
            }
            $references = (clone $query)->get()->whereNotNull('peers')
                ->unique(fn ($row) => json_encode([$row->project, $row->currency, $row->team_scope_id, $row->region_id], JSON_THROW_ON_ERROR))->values();
            if (filled($filters['status'] ?? null)) $query->where('alerts.status', $filters['status']);

            if (isset($filters['check_sort'])) {
                $query->orderBy('alerts.'.$filters['check_sort'], $filters['check_sort_direction'] ?? 'desc');
            } else {
                $query->orderBy('alerts.status');
            }
            $query->orderBy('alerts.domain')->orderBy('alerts.id');
            if (isset($filters['export'])) {
                return [$batch, $query->get(), $facets, $references, $accountOptions, $facetLinks, null];
            }
            $perPage = (int) ($filters['per_page'] ?? 20);
            $alerts = $query->paginate($perPage);
            if ($alerts->currentPage() > $alerts->lastPage()) {
                $alerts = $query->paginate($perPage, page: $alerts->lastPage(), total: $alerts->total());
            }

            return [$batch, $alerts->withQueryString(), $facets, $references, $accountOptions, $facetLinks, null];
        });
    }

    public function detail(Request $request, string $period, string $alert): HttpResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        [$batch, $row] = $this->store->database()->transaction(function () use ($context, $period, $alert): array {
            abort_if($this->store->displaySnapshots()->where('period', $period)->whereNotNull('revision')->exists(), 404);
            $batch = $this->store->batches()->where('period', $period)->sharedLock()->first();
            $row = $this->store->visibleAlerts($context['user'], (int) $period)->where('alerts.id', $alert)->first();
            abort_unless($row, 404);

            return [$batch, $row];
        });
        $accountLabel = $row->account ?: '全部账户';

        return response()->view('portals.uppay.detail', $context + compact('period', 'batch', 'row', 'accountLabel'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function displayDetail(Request $request, string $period, string $revision, string $alert): HttpResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $filters = $request->validate(['account' => 'nullable|string|max:191',
            'owner_group' => ['nullable', 'regex:/^[a-f0-9]{64}$/D']]);
        $snapshot = $this->store->displaySnapshots()->useWritePdo()->where(['period' => (int) $period, 'revision' => $revision])->first()
            ?? $this->dates->detail((int) $period, $revision);
        abort_unless($snapshot, 404);
        $detail = $this->display->detail($snapshot, $context['user'], $filters['account'] ?? '', (int) $alert, $filters['owner_group'] ?? null);
        abort_unless($detail, 404);
        if (isset($snapshot->orders_from)) {
            $detail['dateQuery'] = ['order_from' => $snapshot->orders_from, 'order_to' => $snapshot->orders_to];
        }
        $remediationCases = $this->remediation->forAlerts($context['user'], [$detail['row']], $detail['batch']->covered_through);

        return response()->view('portals.uppay.detail', $context + $detail + compact('period', 'remediationCases'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function permissions(Request $request): HttpResponse
    {
        $context = $this->context($request, true);
        if ($context instanceof Response) return $context;

        $filters = $request->validate([
            'user_id' => 'nullable|integer|min:1',
            'q' => 'nullable|string|max:120',
            'page' => 'nullable|integer|min:1',
        ]);
        $search = trim($filters['q'] ?? '');
        $activeAccounts = AdminUser::query()->where('status', AdminUser::STATUS_ACTIVE)->with('roles');
        $selected = isset($filters['user_id']) ? (clone $activeAccounts)->findOrFail($filters['user_id']) : null;
        $accounts = $activeAccounts
            ->when($search !== '', fn ($query) => $query->where(fn ($names) => $names
                ->whereLike('name', '%'.$search.'%')->orWhereLike('username', '%'.$search.'%')))
            ->orderBy('id')->paginate(20, ['id', 'name', 'username'])
            ->appends(['q' => $search, 'user_id' => $selected?->id]);

        $userIds = $accounts->getCollection()->modelKeys();
        if ($selected) {
            $userIds[] = $selected->id;
        }
        $grants = $this->store->grants()->whereIn('user_id', $userIds)->get()
            ->mapWithKeys(fn ($grant) => [$grant->user_id => RiskStore::grantScopes($grant)])->filter(fn (array $scopes) => (bool) array_filter($scopes));
        $options = [
            'regions' => ['label' => '地区', 'values' => $this->store->regions()->where('is_verified', true)->orderBy('label')->pluck('label', 'id')],
            'teams' => ['label' => '团队', 'values' => $this->store->teams()->where('is_verified', true)->orderBy('label')->pluck('label', 'id')],
            'projects' => ['label' => '项目', 'values' => $this->store->database()->table('uppay_risk_projects')->orderBy('label')->pluck('label', 'id')],
            'domains' => ['label' => '域名', 'values' => $this->store->database()->table('uppay_risk_domains')->orderBy('label')->pluck('label', 'id')],
        ];

        return response()->view('portals.uppay.permissions', $context + compact('accounts', 'selected', 'grants', 'options', 'search'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function savePermissions(Request $request): HttpResponse
    {
        $context = $this->context($request, true);
        if ($context instanceof Response) return $context;
        $db = $this->store->database();
        $rules = [
            'user_id' => 'required|integer|min:1',
            'scope_form_complete' => 'accepted',
            'q' => 'nullable|string|max:120',
            'page' => 'nullable|integer|min:1',
        ];
        foreach (array_keys(RiskStore::GRANT_COLUMNS) as $scope) {
            $rules[$scope] = 'sometimes|array|list';
            $exists = Rule::exists($db->getName().'.uppay_risk_'.$scope, 'id');
            if (in_array($scope, ['regions', 'teams'], true)) $exists->where('is_verified', true);
            $rules[$scope.'.*'] = ['integer', 'distinct', $exists];
        }
        $data = $request->validate($rules, ['scope_form_complete.accepted' => '权限表单提交不完整，请刷新后重新保存。']);
        $account = AdminUser::query()->where('status', AdminUser::STATUS_ACTIVE)->findOrFail($data['user_id']);
        abort_if($account->isAdministrator(), 403);

        $scopes = [];
        $hasGrant = false;
        foreach (RiskStore::GRANT_COLUMNS as $scope => $column) {
            $ids = array_map('intval', $data[$scope] ?? []);
            $hasGrant = $hasGrant || $ids !== [];
            $scopes[$column] = json_encode($ids, JSON_THROW_ON_ERROR);
        }
        if ($hasGrant) {
            $this->store->grants()->upsert(['user_id' => $account->id, 'created_at' => now(), 'updated_at' => now()] + $scopes,
                ['user_id'], [...array_keys($scopes), 'updated_at']);
        } else {
            $this->store->grants()->where('user_id', $account->id)->delete();
        }

        return redirect()->route('uppay.risk.permissions', [
            'q' => $data['q'] ?? null,
            'page' => $data['page'] ?? null,
        ])->with('success', __('portal.uppay.'.($hasGrant ? 'data_scope_saved' : 'data_scope_revoked')));
    }

    private function context(Request $request, bool $adminOnly = false): array|Response
    {
        $context = $this->entry->portalContext($request, $adminOnly);
        if (is_array($context)) {
            abort_unless($context['portal']->code === 'uppay', 404);
        }

        return $context;
    }
}
