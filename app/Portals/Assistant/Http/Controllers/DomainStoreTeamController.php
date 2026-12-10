<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AssistantDomainStore;
use App\Models\AssistantDomainStoreQuickOption;
use App\Models\Department;
use App\Models\DingTalkCompany;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\AssistantStoreTeamService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

final class DomainStoreTeamController extends Controller
{
    public function __construct(
        private readonly PortalEntryController $portals,
        private readonly AssistantPortalAuthorizationService $authorization,
        private readonly AssistantStoreTeamService $teams,
    ) {}

    public function index(Request $request): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }

        $team = (string) ($request->validate(['team' => ['nullable', 'string', 'max:100']])['team'] ?? '');
        if (!$request->ajax()) {
            return redirect()->route('assistant.domain-stores.index', ['configure_team' => $team]);
        }

        $mappings = $this->teams->mappings();

        return $this->settings($mappings, $team);
    }

    public function update(Request $request): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }

        $data = $request->validate([
            'team' => ['required', 'string', 'max:100'],
            'action' => ['required', Rule::in(['create', 'preview', 'apply'])],
        ]);
        $team = trim($data['team']);
        $mappings = $this->teams->mappings();
        $regions = $this->teams->regions();
        $teamNames = $this->teamNames($mappings, $this->teams->legacyDepartmentMappings(), $regions);

        if ($data['action'] === 'create') {
            $existing = $teamNames->first(fn (string $name) => mb_strtolower($name) === mb_strtolower($team));
            $team = $this->rememberTeam($existing ?? $team);

            return $this->settings($mappings, $team)->with('notice',
                __('assistant.domain_stores.team_mapping.team_ready', ['team' => $team]));
        }

        $companyIds = $this->companies($mappings)->keys()->all();
        $previousRegion = $regions->get($team);
        $selection = $request->validate([
            'team' => ['required', Rule::in($teamNames->all())],
            'company_ids' => ['nullable', 'array'],
            'company_ids.*' => ['required', 'integer', 'distinct', Rule::in($companyIds)],
            'revision' => ['required_if:action,apply', 'nullable', 'string', 'size:64'],
            'region' => $team === AssistantDomainStore::MANUAL_REGION_TEAM
                ? ['prohibited'] : ['nullable', Rule::in(AssistantDomainStore::REGION_CODES)],
        ], [], [
            'region' => __('assistant.domain_stores.fields.region'),
        ]);
        $region = $team === AssistantDomainStore::MANUAL_REGION_TEAM ? null
            : ($request->has('region') ? (($selection['region'] ?? null) ?: null) : $previousRegion);
        $selected = array_map('intval', $selection['company_ids'] ?? []);
        sort($selected);

        if ($data['action'] === 'apply') {
            $updated = $this->teams->replaceTeam($team, $selected, $selection['revision'], $context['user'], $region);
            $this->rememberTeam($team);
            $message = __('assistant.domain_stores.team_mapping.saved', ['count' => $updated]);
            if ($request->ajax()) {
                session()->flash('success', $message);

                return response()->json(['refresh' => true]);
            }

            return redirect()->route('assistant.domain-stores.index')->with('success', $message);
        }

        $proposed = $this->teams->proposedMappings($mappings, $team, $selected);
        $preview = $this->teams->preview($proposed, $team, $selected, $region);
        $preview['region'] = $region;
        $preview['revision'] = $this->teams->revision($mappings, $team, $selected, $region, $previousRegion);

        return $this->settings($mappings, $team, $selected, $preview);
    }

    private function settings(Collection $mappings, string $team, ?array $selected = null, ?array $preview = null): View
    {
        $companies = $this->companies($mappings);
        $legacyMappings = $this->teams->legacyDepartmentMappings();
        $regions = $this->teams->regions();
        $missingCompanyIds = ($preview['unmapped'] ?? collect())->keys()->diff($companies->keys());

        return view('portals.assistant.domain-stores.team-mapping', [
            'mappings' => $mappings,
            'companies' => $companies,
            'companyNames' => $companies->union(DingTalkCompany::withTrashed()->whereKey($missingCompanyIds->all())->pluck('name', 'id')),
            'legacyMappings' => $legacyMappings,
            'regions' => $regions,
            'regionLabels' => AssistantDomainStore::regionLabels(),
            'manualRegionTeam' => AssistantDomainStore::MANUAL_REGION_TEAM,
            'departmentNames' => Department::query()->whereKey($legacyMappings->keys()->all())->pluck('name', 'id'),
            'teamNames' => $this->teamNames($mappings, $legacyMappings, $regions),
            'team' => $team,
            'selected' => $selected ?? $mappings->filter(fn (string $name) => $name === $team)->keys()->all(),
            'preview' => $preview,
        ]);
    }

    private function companies(Collection $mappings): Collection
    {
        return DingTalkCompany::withTrashed()
            ->where(fn ($companies) => $companies->whereNull('deleted_at')->orWhereIn('id', $mappings->keys()->all()))
            ->orderBy('name')->orderBy('id')->pluck('name', 'id');
    }

    private function teamNames(Collection $mappings, Collection $legacyMappings, Collection $regions): Collection
    {
        return $mappings->values()->merge($legacyMappings->values())->merge($regions->keys())->merge(AssistantDomainStoreQuickOption::query()
            ->where('field', AssistantDomainStoreQuickOption::FIELD_TEAM)->pluck('value'))
            ->unique()->sort()->values();
    }

    private function rememberTeam(string $team): string
    {
        return AssistantDomainStoreQuickOption::query()->firstOrCreate([
            'field' => AssistantDomainStoreQuickOption::FIELD_TEAM,
            'value' => $team,
        ])->value;
    }

    private function context(Request $request): array|Response
    {
        $context = $this->portals->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }

        $this->authorization->assertAssistantPortal($context['portal']);
        abort_unless($this->authorization->canManageAllDomainStores($context['user']), 403);

        return $context;
    }
}
