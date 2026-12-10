<?php

namespace App\Portals\Uppay;

use App\Portal\Http\Controllers\PortalEntryController;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class RiskRemediationController
{
    public function __construct(private readonly RiskRemediation $ledger, private readonly PortalEntryController $entry) {}

    public function index(Request $request): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;

        $filters = $request->validate([
            'q' => 'nullable|string|max:191',
            'status' => ['nullable', Rule::in(['all', 'active', ...array_keys(RiskRemediation::STATUSES)])],
            'alert_from' => 'nullable|date_format:Y-m-d',
            'alert_to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('alert_from'), 'after_or_equal:alert_from')],
            'per_page' => ['nullable', 'integer', Rule::in([5, 10, 20, 50, 100])],
            'page' => 'nullable|integer|min:1',
        ], [
            'alert_from.date_format' => '请选择有效的预警开始日期。',
            'alert_to.date_format' => '请选择有效的预警结束日期。',
            'alert_to.after_or_equal' => '预警结束日期不能早于开始日期。',
        ]);
        $status = $filters['status'] ?? 'active';
        $keyword = trim($filters['q'] ?? '');
        $alertFrom = $filters['alert_from'] ?? null;
        $alertTo = $filters['alert_to'] ?? null;
        $dateFiltered = $alertFrom !== null || $alertTo !== null;
        $visible = $this->ledger->visibleCases($context['user']);
        $matches = (clone $visible)
            ->when($status === 'active', fn ($query) => $query->whereNull('cases.closed_through'))
            ->when(isset(RiskRemediation::STATUSES[$status]), fn ($query) => $query->where('cases.status', $status))
            ->when($keyword !== '', fn ($query) => $query->where(fn ($search) => $search
                ->whereLike('groups.domain', '%'.$keyword.'%')->orWhereLike('groups.project', '%'.$keyword.'%')));
        if ($dateFiltered) {
            $matches->joinSub($this->ledger->latestAlertsInRange($alertFrom, $alertTo), 'matched_alerts', 'cases.id', '=', 'matched_alerts.case_id');
        }
        $latestAlert = $dateFiltered ? 'matched_alerts.latest_alert' : 'cases.last_alert_on';
        $domainQuery = (clone $matches)->select('groups.domain')->selectRaw("MAX({$latestAlert}) as latest_alert")
            ->groupBy('groups.domain')->orderByDesc('latest_alert')->orderBy('groups.domain');
        $perPage = (int) ($filters['per_page'] ?? 10);
        $domains = $domainQuery->paginate($perPage);
        if ($domains->currentPage() > $domains->lastPage()) {
            $domains = $domainQuery->paginate($perPage, page: $domains->lastPage(), total: $domains->total());
        }
        $domains->withQueryString();
        $names = $domains->getCollection()->pluck('domain');
        $allRounds = (clone $visible)->whereIn('groups.domain', $names)
            ->latest('cases.last_alert_on')->latest('cases.id')->get();
        $matchingIds = $matches->whereIn('groups.domain', $names)->pluck('cases.id')->flip();
        $matchingRounds = $allRounds->filter(fn (object $case) => $matchingIds->has($case->id));

        return response()->view('portals.uppay.remediation.index', $context + [
            'domains' => $domains, 'roundsByDomain' => $matchingRounds->groupBy('domain'),
            'owners' => $this->ledger->domainOwners($allRounds), 'badges' => $this->ledger->badgeData($matchingRounds, $alertFrom, $alertTo),
            'closedCounts' => $allRounds->where('status', 'closed')->countBy('domain'), 'status' => $status, 'keyword' => $keyword,
            'filters' => $filters, 'alertFrom' => $alertFrom, 'alertTo' => $alertTo, 'dateFiltered' => $dateFiltered,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function domain(Request $request, string $domain): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;

        $rounds = $this->ledger->visibleCases($context['user'])->where('groups.domain', $domain)
            ->latest('cases.last_alert_on')->latest('cases.id')->get();
        abort_if($rounds->isEmpty(), 404);

        return response()->view('portals.uppay.remediation.domain', $context + [
            'domain' => $rounds->first()->domain, 'openRounds' => $rounds->where('status', '!=', 'closed'),
            'closedRounds' => $rounds->where('status', 'closed'), 'owners' => $this->ledger->domainOwners($rounds),
            'badges' => $this->ledger->badgeData($rounds), 'feedback' => $this->ledger->roundFeedback($rounds),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $id): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;

        $cases = $this->ledger->visibleCases($context['user']);
        $case = (clone $cases)->where('cases.id', $id)->first();
        abort_unless($case, 404);
        $next = $cases->where('cases.previous_id', $case->id)->value('cases.id');

        return response()->view('portals.uppay.remediation.show', $context + [
            'case' => $case, 'next' => $next, 'timeline' => $this->ledger->timeline($case->id),
            'domainOwner' => $this->ledger->domainOwners(collect([$case]))->get($case->group_id),
            'review' => $case->status === 'review' ? $this->ledger->review($case) : collect(),
            'canOperate' => RiskRemediation::canOperate($context['user'], $case),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function act(Request $request, string $id): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;

        $input = $request->validate([
            'action' => ['bail', 'required', Rule::in(array_keys(RiskRemediation::ACTIONS))],
            'note' => [Rule::requiredIf(in_array($request->input('action'), ['submit', 'return', 'close', 'exception'], true)), 'nullable', 'string', 'max:4000'],
        ], [
            'action.required' => '请选择整改操作后再提交。',
            'action.in' => '该整改操作无效，请刷新页面后重试。',
            'note.required' => '请填写整改措施、复核意见或结案原因。',
        ]);
        $this->ledger->act($context['user'], (int) $id, $input['action'], $input['note'] ?? null);

        return redirect()->route('uppay.risk.remediation.show', $id)->with('success', '整改记录已更新。');
    }

    private function context(Request $request): array|Response
    {
        $context = $this->entry->portalContext($request);
        if (is_array($context)) abort_unless($context['portal']->code === 'uppay', 404);

        return $context;
    }
}
