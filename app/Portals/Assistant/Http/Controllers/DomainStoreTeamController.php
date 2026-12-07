<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AssistantDomainStoreQuickOption;
use App\Models\Department;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Assistant\AssistantStoreOwnerService;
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
        private readonly AssistantStoreOwnerService $owners,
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
        $teamNames = $this->teamNames($mappings);

        if ($data['action'] === 'create') {
            $existing = $teamNames->first(fn (string $name) => mb_strtolower($name) === mb_strtolower($team));
            $team = $this->rememberTeam($existing ?? $team);

            return $this->settings($mappings, $team)->with('notice',
                __('assistant.domain_stores.team_mapping.team_ready', ['team' => $team]));
        }

        $departmentIds = $this->owners->selectableScopeConfigurationDepartments()->pluck('id')->all();
        $selection = $request->validate([
            'team' => ['required', Rule::in($teamNames->all())],
            'department_ids' => ['nullable', 'array'],
            'department_ids.*' => ['required', 'integer', 'distinct', Rule::in($departmentIds)],
            'revision' => ['required_if:action,apply', 'nullable', 'string', 'size:64'],
        ]);
        $selected = array_map('intval', $selection['department_ids'] ?? []);
        sort($selected);

        if ($data['action'] === 'apply') {
            // Mappings created before the team picker may not have a reusable name yet.
            $this->rememberTeam($team);
            $updated = $this->teams->replaceTeam($team, $selected, $selection['revision'], $context['user']);
            $message = __('assistant.domain_stores.team_mapping.saved', ['count' => $updated]);
            if ($request->ajax()) {
                session()->flash('success', $message);

                return response()->json(['refresh' => true]);
            }

            return redirect()->route('assistant.domain-stores.index')->with('success', $message);
        }

        $proposed = $this->teams->proposedMappings($mappings, $team, $selected);
        $preview = $this->teams->preview($proposed, $team, $selected);
        $preview['revision'] = $this->teams->revision($mappings, $team, $selected);

        return $this->settings($mappings, $team, $selected, $preview);
    }

    private function settings(Collection $mappings, string $team, ?array $selected = null, ?array $preview = null): View
    {
        $departments = $this->owners->selectableScopeConfigurationDepartments();
        $departmentIds = $mappings->keys()
            ->merge(($preview['unmapped'] ?? collect())->keys())
            ->merge($departments->pluck('parent_id')->filter())
            ->unique();

        return view('portals.assistant.domain-stores.team-mapping', [
            'mappings' => $mappings,
            'departmentGroups' => $departments->groupBy('parent_id'),
            'departmentNames' => Department::query()->whereKey($departmentIds->all())->pluck('name', 'id'),
            'teamNames' => $this->teamNames($mappings),
            'team' => $team,
            'selected' => $selected ?? $mappings->filter(fn (string $name) => $name === $team)->keys()->all(),
            'preview' => $preview,
        ]);
    }

    private function teamNames(Collection $mappings): Collection
    {
        return $mappings->values()->merge(AssistantDomainStoreQuickOption::query()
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
