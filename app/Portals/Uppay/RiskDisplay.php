<?php

namespace App\Portals\Uppay;

use App\Models\AdminUser;
use App\Support\SimplifiedChinese;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class RiskDisplay
{
    private const ALERTS = ['red', 'yellow'];
    private const FACETS = ['project', 'domain', 'owner', 'team', 'region'];

    public function __construct(private readonly RiskStore $store, private readonly RiskDateQueries $dates) {}

    public static function percent(?string $number): string
    {
        return $number === null ? '—' : number_format((float) $number * 100, 2).'%';
    }

    public static function validateUpload(array $data): array
    {
        $metadata = $data;
        if (is_array($metadata['accounts'] ?? null)) {
            $metadata['accounts'] = array_map(static function ($scope) {
                if (is_array($scope['check'] ?? null)) {
                    $scope['check'] = Arr::except($scope['check'], ['rows', 'references']);
                }

                return $scope;
            }, $metadata['accounts']);
        }
        $validated = Validator::make($metadata, [
            'revision' => ['required', 'regex:/^[a-f0-9]{64}$/D'],
            'accounts' => 'required|array|list|max:200',
            'accounts.*' => 'array:account,label,check',
            'accounts.*.account' => 'present|nullable|string|max:191|distinct:strict',
            'accounts.*.label' => 'required|string|max:191',
            'accounts.*.check' => 'present|nullable|array:id,checked_at,orders_from,orders_to,covered_through,range_label,transaction_window,cumulative_window|required_array_keys:id,checked_at,orders_from,orders_to,covered_through,range_label',
            'accounts.*.check.id' => 'required_with:accounts.*.check|integer|min:1',
            'accounts.*.check.checked_at' => 'required_with:accounts.*.check|date_format:Y-m-d H:i:s',
            'accounts.*.check.orders_from' => 'required_with:accounts.*.check|date_format:Y-m-d',
            'accounts.*.check.orders_to' => 'required_with:accounts.*.check|date_format:Y-m-d',
            'accounts.*.check.covered_through' => 'required_with:accounts.*.check|date_format:Y-m-d',
            'accounts.*.check.range_label' => 'required_with:accounts.*.check|string|max:80',
            'accounts.*.check.transaction_window' => 'sometimes|boolean',
            'accounts.*.check.cumulative_window' => 'sometimes|boolean',
        ])->validate();
        foreach ($validated['accounts'] as $index => &$scope) {
            if ($scope['check'] === null) continue;
            $check = $data['accounts'][$index]['check'];
            $scope['check']['references'] = self::validateEntries($check['references'] ?? null, false);
            $scope['check']['rows'] = self::validateEntries($check['rows'] ?? null, true);
        }
        unset($scope);

        return $validated;
    }

    private static function validateEntries(mixed $entries, bool $rows): array
    {
        if (! is_array($entries) || ! array_is_list($entries) || count($entries) > ($rows ? 20000 : 800)) {
            throw ValidationException::withMessages([$rows ? 'rows' : 'references' => '财务检查明细格式无效。']);
        }

        $decimal = ['present', 'nullable', 'string', 'regex:/^-?\d{1,12}(?:\.\d{1,18})?$/D'];
        $fields = ['project' => 'required|string|max:191', 'currency' => 'present|nullable|string|max:16',
            'dimension' => 'required|in:domain,owner,department,region', 'peers' => 'required|integer|min:0',
            'median' => $decimal, 'trimmed_mean' => $decimal, 'yellow_line' => $decimal, 'red_line' => $decimal];
        if ($rows) {
            $fields += ['domain' => 'required|string|max:253', 'owner' => 'present|nullable|string|max:253',
                'status' => 'required|string|max:30', 'orders' => 'required|integer|min:0', 'settled' => 'required|integer|min:0', 'ratio' => $decimal];
            $fields['group_current_owners'] = 'sometimes|boolean';
        }
        $rules = ['entries.*' => 'array:'.implode(',', array_keys($fields))];
        foreach ($fields as $field => $rule) $rules['entries.*.'.$field] = $rule;

        // Bound wildcard expansion to one group of rows and validate contributing scopes independently.
        $validated = [];
        foreach (array_chunk($entries, 50) as $chunk) {
            $values = $rows ? array_map(static fn ($row) => is_array($row) ? Arr::except($row, 'links') : $row, $chunk) : $chunk;
            $group = Validator::make(['entries' => $values], $rules)->validate()['entries'];
            foreach ($group as $index => $entry) {
                if ($rows) {
                    if (in_array($entry['status'], self::ALERTS, true)
                        && ($entry['ratio'] === null || $entry['yellow_line'] === null || $entry['red_line'] === null)) {
                        throw ValidationException::withMessages(['rows' => '预警结果须提供占比和参考线。']);
                    }
                    $entry['links'] = self::validateLinks($chunk[$index]['links'] ?? null);
                }
                $validated[] = $entry;
            }
        }

        return $validated;
    }

    private static function validateLinks(mixed $links): array
    {
        $fields = array_flip(['domain', 'owner', 'team', 'region']);
        if (! is_array($links) || ! array_is_list($links)) {
            throw ValidationException::withMessages(['links' => '财务检查的归属明细须为列表。']);
        }
        foreach ($links as $link) {
            if (! is_array($link) || array_diff_key($fields, $link) !== [] || array_diff_key($link, $fields + ['metrics' => true]) !== []) {
                throw ValidationException::withMessages(['links' => '财务检查的归属明细字段无效。']);
            }
            foreach (array_intersect_key($link, $fields) as $value) {
                if ($value !== null && (! is_string($value) || mb_strlen($value) > 253)) {
                    throw ValidationException::withMessages(['links' => '财务检查的归属明细字段无效。']);
                }
            }
            if (array_key_exists('metrics', $link)) {
                $metrics = $link['metrics'];
                if (! is_array($metrics) || count($metrics) !== 3 || ! is_int($metrics['orders'] ?? null) || $metrics['orders'] < 0
                    || ! is_int($metrics['settled'] ?? null) || $metrics['settled'] < 0 || $metrics['settled'] > $metrics['orders']
                    || ! array_key_exists('ratio', $metrics) || ($metrics['ratio'] !== null
                        && (! is_string($metrics['ratio']) || ! preg_match('/^-?\d{1,12}(?:\.\d{1,18})?$/D', $metrics['ratio'])))) {
                    throw ValidationException::withMessages(['links' => '运营域名明细的订单或占比无效。']);
                }
            }
        }

        return $links;
    }

    public function page(object $snapshot, AdminUser $user, array $filters, string $dimension, ?array $grant = null): array
    {
        [$bindings, $available] = $this->visibleAccounts($snapshot, $user, $grant);
        $account = $filters['account'] ?? '';
        $check = $available[$account]['check'] ?? null;
        if (isset($filters['order_from'])) {
            abort_unless($check, 404);
            $from = $filters['order_from'];
            $to = $filters['order_to'];
            abort_if($from < $check['orders_from'] || $to > $check['orders_to'], 422,
                "请选择 {$check['orders_from']} 至 {$check['orders_to']} 内的日期。");
            if ($from !== $check['orders_from'] || $to !== $check['orders_to']) {
                $query = $this->dates->result($snapshot, $filters);
                $pending = $query->received_at === null;
                abort_if($pending && isset($filters['export']), 409, '请在订单数据同步完整后导出。');
                $snapshot = (object) ['revision' => $query->id.($pending ? '-pending' : ''), 'accounts' => $query->accounts];
                $result = null;
                if (! $pending) {
                    // Reapply the current user's grants to the returned aggregates, including detail links.
                    [, $scopes] = $this->visibleAccounts($snapshot, $user, $grant);
                    $result = $scopes[$account]['check'] ?? null;
                }
                $check = [
                    'period_from' => $check['orders_from'], 'period_to' => $check['orders_to'],
                    'orders_from' => $from, 'orders_to' => $to, 'range_label' => '所选日期',
                    'order_sync' => $result['order_sync'] ?? [],
                    'range_pending' => $pending, 'rows' => $result['rows'] ?? [], 'references' => $result['references'] ?? [],
                ] + $check;
            }
        }
        $rows = collect($check['rows'] ?? [])->where('dimension', $dimension);
        $accountOptions = collect($available)->except([''])->map(fn (array $item) => $item['label']);

        $links = $rows->flatMap(fn (array $row) => array_map(fn (array $link) => ['project' => $row['project']] + $link, $row['links']));
        $facets = ['currency' => $rows->pluck('currency')->filter()->unique()->sort()];
        foreach (self::FACETS as $field) {
            $values = $links->pluck($field)->filter(fn ($value) => filled($value))->unique()->sort(SORT_NATURAL);
            $facets[$field] = isset($bindings[$field]) ? $values->filter(fn ($value) => isset($bindings[$field][$value]))
                ->mapWithKeys(fn ($value) => [$bindings[$field][$value] => $value]) : $values;
        }
        $facetLinks = $links->map(function (array $link) use ($bindings): array {
            unset($link['metrics']);
            $link['region'] = (string) ($bindings['region'][$link['region'] ?? ''] ?? '');
            $link['team'] = (string) ($bindings['team'][$link['team'] ?? ''] ?? '');

            return array_map(static fn ($value) => (string) $value, $link);
        })->uniqueStrict()->values();

        $selection = array_filter(array_intersect_key($filters, array_flip(self::FACETS)), static fn ($value) => filled($value));
        foreach (array_intersect_key($bindings, $selection) as $field => $ids) {
            $label = array_search((int) $selection[$field], $ids);
            $selection[$field] = $label === false ? false : (string) $label;
        }
        $rows = $rows->filter(static fn (array $row) => (! isset($filters['currency']) || $row['currency'] === $filters['currency'])
            && (! isset($selection['project']) || $row['project'] === $selection['project']));
        unset($selection['project']);
        $term = mb_strtolower(SimplifiedChinese::convert(trim($filters['q'] ?? '')));
        $rows = $rows->map(function (array $row, int $id) use ($selection, $account): ?object {
            $links = array_filter($row['links'], static function (array $link) use ($selection): bool {
                foreach ($selection as $field => $value) {
                    if (($link[$field] ?? null) !== $value) return false;
                }

                return true;
            });
            if ($links === [] && $selection !== []) return null;

            return $this->present($row, $links, $account, $id);
        })->filter()->filter(static function (object $row) use ($term): bool {
            if ($term === '') return true;

            return collect([$row->project, $row->owner, $row->domain, $row->team_name, $row->region_label, $row->domain_names,
                $row->owner_names, ...array_column($row->visible_links, 'owner')])
                ->contains(static fn ($field) => str_contains(mb_strtolower(SimplifiedChinese::convert((string) $field)), $term));
        });

        $visibleGroups = $rows->groupBy(['project', 'currency']);
        $references = collect($check['references'] ?? [])->where('dimension', $dimension)
            ->filter(fn (array $line) => isset($visibleGroups[$line['project']][$line['currency'] ?? '']))->map(fn ($line) => (object) $line);
        $unsettled = $rows->whereStrict('status', 'unsettled');
        $checkSummary = [
            'groups' => $rows->count(),
            'unsettled' => $unsettled->count(),
            'unsettledOrders' => $unsettled->sum(fn ($row) => max(0, $row->orders - $row->settled)),
            'insufficientPeers' => $rows->whereStrict('status', 'peers')->count(),
        ];
        $rows = $rows->whereInStrict('status', isset($filters['status']) ? [$filters['status']] : self::ALERTS);
        $rows = $rows->flatMap(fn (object $row) => $this->ownerRows((array) $row, $row->visible_links, $account, $row->id))
            ->filter(static fn (object $row) => ! isset($row->owner_group) || $term === ''
                || collect([$row->project, $row->domain, $row->domain_names, $row->team_name, $row->region_label])
                    ->contains(static fn ($field) => str_contains(mb_strtolower(SimplifiedChinese::convert($field)), $term)));
        if ($dimension !== 'domain') $rows = $rows->sortBy('domain', SORT_NATURAL | SORT_FLAG_CASE);
        if (isset($filters['check_sort'])) {
            $field = $filters['check_sort'];
            $direction = ($filters['check_sort_direction'] ?? 'desc') === 'asc' ? 1 : -1;
            $rows = $rows->sort(fn ($a, $b) => $direction * ($field === 'orders' ? $a->orders <=> $b->orders : bccomp($a->ratio, $b->ratio, 18)));
        }

        if (isset($filters['export'])) {
            return [self::batch($snapshot, $check), $rows, $facets, $references, $accountOptions, $facetLinks, $checkSummary];
        }
        $perPage = (int) ($filters['per_page'] ?? 20);
        $page = min((int) ($filters['page'] ?? 1), max(1, (int) ceil($rows->count() / $perPage)));
        $alerts = (new LengthAwarePaginator($rows->values()->forPage($page, $perPage), $rows->count(), $perPage, $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath()]))->withQueryString();
        return [self::batch($snapshot, $check), $alerts, $facets, $references, $accountOptions, $facetLinks, $checkSummary];
    }

    public function detail(object $snapshot, AdminUser $user, string $account, int $id, ?string $ownerGroup = null): ?array
    {
        [, $available] = $this->visibleAccounts($snapshot, $user);
        $scope = $available[$account] ?? null;
        $check = $scope['check'] ?? null;
        $row = $check['rows'][$id] ?? null;
        if ($row === null || ! in_array($row['status'], self::ALERTS, true)) return null;

        $rows = $this->ownerRows($row, $row['links'], $account, $id);
        $presentation = $ownerGroup === null ? $this->present($row, $row['links'], $account, $id)
            : collect($rows)->first(fn ($item) => ($item->owner_group ?? null) === $ownerGroup);
        if ($presentation === null) return null;

        return [
            'batch' => self::batch($snapshot, $check),
            'row' => $presentation,
            'accountLabel' => $scope['label'],
        ];
    }

    private function ownerRows(array $row, array $links, string $account, int $id): array
    {
        if ($row['dimension'] !== 'owner' || empty($row['group_current_owners'])) {
            return [$this->present($row, $links, $account, $id)];
        }
        $groups = collect($links)->filter(fn ($link) => filled($link['domain'] ?? null))->groupBy(fn ($link) => $link['owner'] ?? '');
        if ($groups->isEmpty()) return [$this->present($row, $links, $account, $id)];

        return $groups->map(function (Collection $items, $owner) use ($row, $account, $id): object {
            $label = (string) $owner;
            return $this->present(array_replace($row, [
                'domain' => $label === '' ? '未分配归属人' : $label,
                'owner' => $label,
                'owner_group' => hash('sha256', $label),
                'original_owner' => $row['domain'],
            ]), $items->all(), $account, $id);
        })->values()->all();
    }

    private static function batch(object $snapshot, ?array $check): object
    {
        return (object) (['source_id' => $snapshot->revision, 'revision' => $snapshot->revision]
            + ($check === null ? [] : ['check_id' => $check['id'], 'received_at' => $check['checked_at']]
                + Arr::except($check, ['id', 'rows', 'references'])));
    }

    private function visibleAccounts(object $snapshot, AdminUser $user, ?array $grant = null): array
    {
        $bindings = [
            'region' => $this->store->regions()->where('is_verified', true)->pluck('id', 'label')->all(),
            'team' => $this->store->teams()->where('is_verified', true)->pluck('id', 'label')->all(),
        ];
        $accounts = collect(json_decode($snapshot->accounts, true, flags: JSON_THROW_ON_ERROR))->keyBy(fn ($scope) => $scope['account'] ?? '');
        if ($user->isAdministrator()) return [$bindings, $accounts];

        $grant = array_map(fn ($ids) => array_map('intval', $ids), $grant ?? $this->store->dataScopeFor($user));
        if (! array_filter($grant)) return [$bindings, collect()];

        $db = $this->store->database();
        $catalogues = [
            'project' => $db->table('uppay_risk_projects')->whereIn('id', $grant['projects'])->pluck('id', 'label')->all(),
            'domain' => $db->table('uppay_risk_domains')->whereIn('id', $grant['domains'])->pluck('id', 'label')->all(),
            'region' => array_filter($bindings['region'], fn ($id) => in_array((int) $id, $grant['regions'], true)),
            'team' => array_filter($bindings['team'], fn ($id) => in_array((int) $id, $grant['teams'], true)),
        ];
        $accounts = $accounts->map(function (array $scope) use ($grant, $catalogues): array {
            if ($scope['check'] === null) return $scope;
            // Preserve the source rows and their reference lines. An aggregate is visible only if all of its contributing scopes are authorized.
            $scope['check']['rows'] = array_filter($scope['check']['rows'] ?? [], function (array $row) use ($grant, $catalogues): bool {
                if ($grant['projects'] !== [] && ! isset($catalogues['project'][$row['project']])) return false;
                if ($grant['domains'] === [] && $grant['regions'] === [] && $grant['teams'] === []) return true;
                if ($row['links'] === []) return false;
                foreach ($row['links'] as $link) {
                    if (($grant['domains'] !== [] && ! isset($catalogues['domain'][$link['domain'] ?? '']))
                        || ($grant['regions'] !== [] && ! isset($catalogues['region'][$link['region'] ?? '']))
                        || ($grant['teams'] !== [] && ! isset($catalogues['team'][$link['team'] ?? '']))) return false;
                }

                return true;
            });

            return $scope;
        })->filter(fn (array $scope, $account) => $account === '' || ! empty($scope['check']['rows']));

        return [$bindings, $accounts];
    }

    private function present(array $row, array $links, string $account, int $id): object
    {
        $labels = [];
        foreach (['domain', 'owner', 'team', 'region'] as $field) {
            $values = array_unique(array_filter(array_column($links, $field), fn ($value) => filled($value)));
            natcasesort($values);
            $labels[$field] = implode('、', $values);
        }
        $labels[match ($row['dimension']) { 'department' => 'team', default => $row['dimension'] }] = $row['domain'];

        $row['owner'] ??= '';

        return (object) array_replace($row, ['id' => $id, 'account' => $account, 'visible_links' => $links,
            'team_name' => $labels['team'], 'region_label' => $labels['region'],
            'owner_names' => $labels['owner'], 'domain_names' => $labels['domain']]);
    }
}
