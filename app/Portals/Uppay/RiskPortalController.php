<?php

namespace App\Portals\Uppay;

use App\Models\AdminUser;
use App\Portal\Http\Controllers\PortalEntryController;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class RiskPortalController
{
    public function __construct(private readonly PortalEntryController $entry, private readonly RiskStore $store) {}

    public function index(Request $request, string $period): HttpResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $dimensions = ['domain' => '项目 - 域名', 'owner' => '项目 - 运营', 'department' => '项目 - 团队', 'region' => '项目 - 地区'];
        $filters = $request->validate([
            'dimension' => ['nullable', Rule::in(array_keys($dimensions))], 'q' => 'nullable|string|max:120',
            'status' => 'nullable|in:red,yellow', 'currency' => 'nullable|string|max:12', 'project' => 'nullable|string|max:128',
            'domain' => 'nullable|string|max:253', 'owner' => 'nullable|string|max:128',
            'team' => 'nullable|integer|min:1', 'region' => 'nullable|integer|min:1', 'account' => 'nullable|string|max:191',
            'per_page' => ['nullable', 'integer', Rule::in([10, 20, 50, 100])], 'page' => 'nullable|integer|min:1',
        ]);
        $dimension = $filters['dimension'] ?? 'domain';
        $period = (int) $period;
        $user = $context['user'];

        // A shared batch lock keeps the date header, facets and alerts on the
        // same publication while the sender can replace a completed batch.
        [$batch, $alerts, $facets, $references, $accountOptions, $facetLinks, $dataAuthorized] = $this->store->database()->transaction(function () use ($user, $period, $filters, $dimension): array {
            $batch = $this->store->batches()->where('period', $period)->sharedLock()->first();
            $administrator = $user->isAdministrator();
            $grant = $administrator ? [] : $this->store->dataScopeFor($user);
            $dataAuthorized = $administrator || (bool) array_filter($grant);
            $base = $this->store->visibleAlerts($user, $period, $grant);
            $accountOptions = (clone $base)
                ->select('alerts.account')->where('alerts.account', '<>', '')->distinct()->pluck('alerts.account')->sort();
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

            $alerts = $query->orderBy('alerts.status')->orderBy('alerts.domain')->orderBy('alerts.id')
                ->paginate((int) ($filters['per_page'] ?? 20))->withQueryString();

            return [$dataAuthorized ? $batch : null, $alerts, $facets, $references, $accountOptions, $facetLinks, $dataAuthorized];
        });

        return response()->view('portals.uppay.risk', $context + compact('period', 'batch', 'alerts', 'filters', 'dimensions', 'dimension', 'facets', 'references', 'accountOptions', 'facetLinks', 'dataAuthorized'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function detail(Request $request, string $period, string $alert): HttpResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $row = $this->store->visibleAlerts($context['user'], (int) $period)->where('alerts.id', $alert)->first();
        abort_unless($row, 404);

        return response()->view('portals.uppay.detail', $context + compact('period', 'row'))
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
