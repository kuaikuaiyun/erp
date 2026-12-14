<?php

namespace App\Portals\Uppay;

use App\Models\AdminUser;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class RiskRemediation
{
    public const ALERTS = ['red', 'yellow'];
    public const STATUSES = ['pending' => '待处理', 'working' => '处理中', 'review' => '待复核', 'closed' => '已结案'];
    public const CHECK_STATUSES = [
        'red' => '红色异常', 'yellow' => '黄色关注', 'normal' => '正常', 'unsettled' => '待结算',
        'sample' => '成功订单不足', 'peers' => '参考样本不足', 'review' => '待判断', 'missing' => '数据缺失',
        'unassigned_project' => '项目未归属',
    ];
    public const ACTIONS = [
        'start' => '开始处理', 'submit' => '提交整改', 'return' => '退回处理',
        'close' => '确认恢复并结案', 'exception' => '按原因结案',
    ];

    public function __construct(private readonly RiskStore $store) {}

    private function table(string $name): Builder
    {
        return $this->store->database()->table('uppay_risk_remediation_'.$name);
    }

    private static function hash(array $value): string
    {
        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
    }

    private static function scope(array $row): array
    {
        $links = [];
        foreach ($row['links'] as $link) {
            $scopeLink = ['domain' => $link['domain'] ?: null, 'team' => $link['team'] ?: null, 'region' => $link['region'] ?: null];
            $links[json_encode($scopeLink, JSON_THROW_ON_ERROR)] = $scopeLink;
        }
        ksort($links, SORT_STRING);

        $domain = strtolower(trim((string) $row['domain']));
        $domain = preg_replace('/^www\./', '', $domain);
        $domain = preg_replace('/\.myshoplaza(?=\.com$)/', '', $domain);
        $project = $row['project'];
        $links = array_values($links);

        return [
            'scope_key' => self::hash([$domain, $project, $links]), 'domain' => $domain,
            'project' => $project, 'project_key' => hash('sha256', $project),
            'scope_links' => json_encode($links, JSON_THROW_ON_ERROR),
        ];
    }

    /** Called with the publication's period row locked, within its transaction. */
    public function recordPublication(int $period, string $revision, array $accounts, bool $currentChannelOnly = false): bool
    {
        if (! $this->table('imports')->insertOrIgnore(['period' => $period, 'revision' => $revision])) return false;

        $scopes = $incoming = [];
        foreach ($accounts as $accountIndex => $account) {
            $check = $account['check'];
            if ($check === null) continue;
            foreach ($check['rows'] as $rowIndex => $row) {
                if ($row['dimension'] !== 'domain') continue;
                $scope = self::scope($row);
                $key = $scope['scope_key'];
                if (in_array($row['status'], self::ALERTS, true)) $scopes[$key] = $scope;

                $incoming[$key][] = [$accountIndex, $rowIndex];
            }
        }

        ksort($scopes, SORT_STRING);
        foreach (array_chunk($scopes, 200) as $chunk) {
            $this->table('groups')->insertOrIgnore($chunk);
        }
        $groups = collect();
        foreach (array_chunk(array_keys($incoming), 500) as $keys) {
            $groups = $groups->concat($this->table('groups')->whereIn('scope_key', $keys)->get());
        }
        $currentChecks = $this->table('checks')->where('period', $period)->where('is_current', true);
        if ($currentChannelOnly) $currentChecks->where('uppay_risk_remediation_checks.channel', 'ye');
        $previousGroups = (clone $currentChecks)
            ->join('uppay_risk_remediation_cases as cases', 'cases.id', '=', 'uppay_risk_remediation_checks.case_id')
            ->distinct()->pluck('cases.group_id');
        $groupIds = $groups->pluck('id')->concat($previousGroups)->unique()->sort()->values();
        foreach ($groupIds->chunk(500) as $ids) {
            $this->table('groups')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
        }
        $currentChecks->update(['is_current' => false]);

        $now = now();
        foreach ($groups->sortBy('id')->chunk(200) as $groupChunk) {
            $ids = $groupChunk->pluck('id');
            $rounds = $this->table('cases')->whereIn('group_id', $ids)->orderBy('id')->lockForUpdate()->get()->groupBy('group_id');
            $withLinks = $this->table('links')->whereIn('group_id', $ids)->lockForUpdate()->pluck('group_id')->unique()->flip();
            $checks = $links = [];
            foreach ($groupChunk as $group) {
                if (! $withLinks->has($group->id)) {
                    foreach (json_decode($group->scope_links, true, flags: JSON_THROW_ON_ERROR) as $link) {
                        $links[] = ['group_id' => $group->id] + self::linkKeys($link);
                    }
                }
                $cases = $rounds->get($group->id, collect());
                foreach ($incoming[$group->scope_key] as [$accountIndex, $rowIndex]) {
                    $account = $accounts[$accountIndex];
                    $check = $account['check'];
                    $row = $check['rows'][$rowIndex];
                    $date = $check['covered_through'];
                    $case = self::roundForDate($cases, $date);
                    $alert = in_array($row['status'], self::ALERTS, true);
                    if ($case === null) {
                        if (! $alert) continue;
                        $newCase = [
                            'group_id' => $group->id, 'previous_id' => $cases->last()?->id,
                            'status' => 'pending', 'first_alert_on' => $date, 'last_alert_on' => $date,
                            'created_at' => $now, 'updated_at' => $now,
                        ];
                        $case = (object) ($newCase + ['id' => $this->table('cases')->insertGetId($newCase), 'closed_through' => null]);
                        $cases->push($case);
                    } elseif ($alert && ($date < $case->first_alert_on || $date > $case->last_alert_on)) {
                        $case->first_alert_on = min($date, $case->first_alert_on);
                        $case->last_alert_on = max($date, $case->last_alert_on);
                        $this->table('cases')->where('id', $case->id)->update([
                            'first_alert_on' => $case->first_alert_on, 'last_alert_on' => $case->last_alert_on,
                        ]);
                    }
                    $source = [
                        'account' => $account['account'] ?? '', 'account_label' => $account['label'],
                        'checked_at' => $check['checked_at'], 'orders_from' => $check['orders_from'],
                        'orders_to' => $check['orders_to'], 'range_label' => $check['range_label'],
                    ] + $row;
                    $eventKey = self::hash([$period, $check['id'], $date, $source]);
                    $checks[$eventKey] = [
                        'case_id' => $case->id, 'period' => $period, 'check_id' => $check['id'], 'covered_through' => $date,
                        'revision' => $revision, 'status' => $row['status'], 'event_key' => $eventKey,
                        'slot_key' => self::hash([$period, $source['account'], $row['currency'] ?: '']),
                        'source_data' => json_encode($source, JSON_THROW_ON_ERROR), 'is_current' => true, 'created_at' => $now,
                    ];
                }
            }
            foreach (array_chunk($links, 500) as $chunk) {
                $this->table('links')->insert($chunk);
            }
            foreach (array_chunk($checks, 100) as $chunk) {
                $this->table('checks')->upsert($chunk, ['event_key'], ['is_current']);
            }
        }

        return true;
    }

    private static function roundForDate(Collection $cases, string $date): ?object
    {
        return $cases->first(fn ($case) => $case->closed_through === null || $date <= $case->closed_through);
    }

    private static function linkKeys(array $link): array
    {
        $keys = [];
        foreach ($link as $field => $label) {
            $keys[$field.'_key'] = $label === null ? null : hash('sha256', $label);
        }

        return $keys;
    }

    public function visibleCases(AdminUser $user): Builder
    {
        $query = $this->table('cases')->from('uppay_risk_remediation_cases as cases')
            ->join('uppay_risk_remediation_groups as groups', 'groups.id', '=', 'cases.group_id')
            ->where('groups.channel', 'ye')
            ->select('cases.*', 'groups.domain', 'groups.project', 'groups.scope_key', 'groups.scope_links');
        if ($user->isAdministrator()) return $query;

        $grant = $this->store->dataScopeFor($user);
        if (! array_filter($grant)) return $query->whereRaw('1 = 0');
        $catalogues = [
            'projects' => $this->store->database()->table('uppay_risk_projects'),
            'domains' => $this->store->database()->table('uppay_risk_domains'),
            'teams' => $this->store->teams()->where('is_verified', true),
            'regions' => $this->store->regions()->where('is_verified', true),
        ];
        foreach ($grant as $scope => $ids) {
            if ($ids === []) continue;
            $allowed = $catalogues[$scope]->whereIn('id', $ids)->pluck('label')
                ->map(fn ($label) => hash('sha256', $label))->all();
            if ($scope === 'projects') {
                $query->whereIn('groups.project_key', $allowed);
                continue;
            }
            $column = rtrim($scope, 's').'_key';
            $links = $this->table('links')->selectRaw('1')->whereColumn('group_id', 'groups.id');
            $query->whereExists(clone $links)->whereNotExists($links->where(fn ($link) => $link
                ->whereNull($column)->orWhereNotIn($column, $allowed)));
        }

        return $query;
    }

    public function forAlerts(AdminUser $user, iterable $alerts, string $date): array
    {
        $keys = [];
        foreach ($alerts as $row) {
            if ($row->dimension === 'domain') $keys[$row->id] = self::scope((array) $row)['scope_key'];
        }
        if ($keys === []) return [];
        $cases = $this->visibleCases($user)->whereIn('groups.scope_key', array_unique($keys))
            ->where(fn ($query) => $query->whereNull('closed_through')->orWhere('closed_through', '>=', $date))
            ->orderBy('cases.id')->get()->groupBy('scope_key');

        return array_filter(array_map(fn ($key) => $cases->get($key)?->first(), $keys));
    }

    public function checks(int $case): Builder
    {
        return $this->table('checks')->where('case_id', $case);
    }

    public function events(int $case): Builder
    {
        return $this->table('events')->where('case_id', $case);
    }

    public function timeline(int $case): LengthAwarePaginator
    {
        $entries = $this->checks($case)->selectRaw("id, created_at, 'check' as kind")
            ->unionAll($this->events($case)->selectRaw("id, created_at, 'event' as kind"));
        $page = $this->store->database()->query()->fromSub($entries, 'timeline')
            ->latest('created_at')->orderBy('kind')->latest('id')->paginate(20)->withQueryString();
        $byKind = $page->getCollection()->groupBy('kind');
        $checks = $this->checks($case)->whereIn('id', $byKind->get('check', collect())->pluck('id'))->get()->keyBy('id');
        $events = $this->events($case)->whereIn('id', $byKind->get('event', collect())->pluck('id'))->get()->keyBy('id');
        $reviewIds = $events->map(fn ($event) => json_decode($event->review_check_ids ?? '[]', true, flags: JSON_THROW_ON_ERROR));
        $evidence = $this->checks($case)->whereIn('id', $reviewIds->flatten()->unique())->get()->keyBy('id');

        return $page->through(fn ($entry) => [
            'kind' => $entry->kind, 'entry' => ($entry->kind === 'check' ? $checks : $events)->get($entry->id),
            'review' => collect($reviewIds->get($entry->id, []))->map(fn ($id) => $evidence->get($id))->filter(),
        ]);
    }

    private function alertChecks(?string $from, ?string $to): Builder
    {
        return $this->table('checks')->whereIn('status', self::ALERTS)
            ->when($from !== null, fn ($query) => $query->where('covered_through', '>=', $from))
            ->when($to !== null, fn ($query) => $query->where('covered_through', '<=', $to));
    }

    public function latestAlertsInRange(?string $from, ?string $to): Builder
    {
        return $this->alertChecks($from, $to)
            ->select('case_id')->selectRaw('MAX(covered_through) as latest_alert')->groupBy('case_id');
    }

    public function badgeData(Collection $cases, ?string $from = null, ?string $to = null): Collection
    {
        $fields = ['case_id', 'period', 'status', 'is_current', 'covered_through', 'source_data->ratio as ratio'];
        return $this->alertChecks($from, $to)->whereIn('case_id', $cases->pluck('id'))
            ->select($fields)->distinct()->orderByDesc('covered_through')->orderBy('period')->get()->groupBy('case_id');
    }

    public function domainOwners(Collection $cases): Collection
    {
        $owners = $this->table('checks')->whereIn('case_id', $cases->pluck('id'))
            ->whereNotNull('source_data->owner')->where('source_data->owner', '<>', '')
            ->orderByDesc('covered_through')->orderByDesc('check_id')->orderByDesc('id')
            ->get(['case_id', 'source_data->owner as owner'])->unique('case_id')->pluck('owner', 'case_id');

        return $cases->groupBy('group_id')->map(fn (Collection $rounds) => $rounds
            ->map(fn (object $case) => $owners->get($case->id))->filter()->first());
    }

    public function roundFeedback(Collection $rounds): Collection
    {
        return $this->table('events')->whereIn('case_id', $rounds->pluck('id'))
            ->whereIn('action', ['submit', 'close', 'exception'])->whereNotNull('note')->latest('id')
            ->get(['case_id', 'action', 'note'])->groupBy('case_id')
            ->map(fn (Collection $entries) => $entries->unique(fn (object $entry) => $entry->action === 'submit' ? 'submit' : 'close'));
    }

    public static function source(object $check): array
    {
        return json_decode($check->source_data, true, flags: JSON_THROW_ON_ERROR);
    }

    public function review(object $case, bool $lock = false): Collection
    {
        $triggered = $this->checks($case->id)->whereIn('status', self::ALERTS)->latest('covered_through')->latest('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get()->unique('slot_key');
        $current = $this->checks($case->id)->where('is_current', true)->latest('covered_through')->latest('check_id')->latest('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get()->groupBy('slot_key');

        return $triggered->map(function ($alert) use ($current, $case): array {
            $results = $current->get($alert->slot_key, collect());
            $result = $results->firstWhere('status', 'red') ?? $results->firstWhere('status', 'yellow') ?? $results->first();
            return [
                'alert' => $alert, 'source' => self::source($result ?? $alert), 'result' => $result,
                'recovered' => $case->review_after !== null && $results->isNotEmpty()
                    && $results->every(fn ($row) => $row->status === 'normal' && $row->covered_through > $case->review_after),
            ];
        })->sortBy(fn ($slot) => [$slot['alert']->period, $slot['source']['account'], $slot['source']['currency']])->values();
    }

    public static function canOperate(AdminUser $user, object $case): bool
    {
        return $user->isAdministrator() || $case->assignee_id === null || (int) $case->assignee_id === (int) $user->getKey();
    }

    public function act(AdminUser $user, int $id, string $action, ?string $note): void
    {
        $this->store->database()->transaction(function () use ($user, $id, $action, $note): void {
            $case = $this->visibleCases($user)->where('cases.id', $id)->first();
            abort_unless($case, 404);
            $this->table('groups')->where('id', $case->group_id)->lockForUpdate()->first();
            // Re-read the round under the lock. Another operator may have acted while the form was open.
            $case = $this->table('cases')->where('id', $id)->lockForUpdate()->first();
            abort_unless(self::canOperate($user, $case), 403);

            $expected = match ($action) {
                'start' => 'pending', 'submit' => 'working', 'return', 'close', 'exception' => 'review',
            };
            if ($case->status !== $expected) {
                throw ValidationException::withMessages(['action' => '整改状态已更新，请刷新后再操作。']);
            }
            $now = now();
            $update = ['updated_at' => $now];
            $reviewCheckIds = null;
            $latest = $this->checks($id)->latest('covered_through')->lockForUpdate()->value('covered_through') ?? $case->last_alert_on;
            if ($action === 'start') {
                $update += ['status' => 'working', 'assignee_id' => $user->getKey(), 'assignee_name' => $user->name];
            } elseif ($action === 'submit') {
                $update += ['status' => 'review', 'review_after' => $latest];
            } elseif ($action === 'return') {
                $update += ['status' => 'working', 'review_after' => null];
            } else {
                $review = $this->review($case, lock: true);
                if ($action === 'close' && ($review->isEmpty() || ! $review->every(fn ($slot) => $slot['recovered']))) {
                    throw ValidationException::withMessages(['action' => '各触发周期与账户均有整改后正常结果时，才能确认恢复。']);
                }
                $reviewCheckIds = $review->pluck('result.id')->filter()->values()->all();
                $update += ['status' => 'closed', 'closed_through' => $latest];
            }
            $this->table('cases')->where('id', $id)->update($update);
            $this->events($id)->insert([
                'case_id' => $id, 'actor_id' => $user->getKey(), 'actor_name' => $user->name,
                'action' => $action, 'note' => $note, 'created_at' => $now,
                'review_check_ids' => $reviewCheckIds === null ? null : json_encode($reviewCheckIds, JSON_THROW_ON_ERROR),
            ]);
        }, 3);
    }
}
