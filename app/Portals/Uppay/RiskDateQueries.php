<?php

namespace App\Portals\Uppay;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/** A local result cache. These entries are never sent to finance or used to open remediation cases. */
final class RiskDateQueries
{
    public function __construct(
        private readonly RiskStore $store,
        private readonly RiskOrderMonths $orders,
        private readonly RiskOrderCalculator $calculator,
    ) {}

    private function queries(): Builder
    {
        return $this->store->database()->table('uppay_risk_date_queries')->useWritePdo();
    }

    private function inputs(int $period, string $revision, array $filters): array
    {
        $from = $filters['order_from'];
        $to = $filters['order_to'];
        if ($this->orders->setupError()) return ['unavailable', null];
        $months = $this->orders->table()->whereBetween('month', [substr($from, 0, 7), substr($to, 0, 7)])
            ->orderBy('month')->get(['month', 'orders_from', 'orders_to', 'revision', 'received_at']);
        $next = $from;
        foreach ($months as $month) {
            if ($month->orders_from > $next || $month->orders_to < $next) break;
            $next = date('Y-m-d', strtotime($month->orders_to.' +1 day'));
        }
        $id = hash('sha256', json_encode(['erp-v2', $period, $revision, $filters['account'] ?? '',
            $from, $to, $months->pluck('revision')->all()], JSON_THROW_ON_ERROR));

        return [$id, $next > $to ? $months : null];
    }

    private function readMonths(Collection $months): iterable
    {
        foreach ($months as $month) {
            $json = $this->orders->table()->where('month', $month->month)->where('revision', $month->revision)->value('inputs');
            abort_if($json === null, 409, '订单数据刚刚更新，请重新查询。');
            yield json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        }
    }

    public function result(object $snapshot, array $filters): object
    {
        [$id, $months] = $this->inputs($snapshot->period, $snapshot->revision, $filters);
        if ($months === null) return (object) ['id' => $id, 'received_at' => null, 'accounts' => null];
        $cutoff = now()->subDay();
        if ($existing = $this->queries()->where('id', $id)->where('created_at', '>=', $cutoff)->first()) return $existing;

        $account = $filters['account'] ?? '';
        $scope = collect(json_decode($snapshot->accounts, true, flags: JSON_THROW_ON_ERROR))
            ->first(fn ($entry) => ($entry['account'] ?? '') === $account);
        $check = $scope['check'] ?? null;
        abort_unless($check, 404);
        $owners = [];
        foreach ($check['rows'] as $row) {
            if ($row['dimension'] !== 'owner') continue;
            foreach ($row['links'] as $link) $owners[$link['domain'] ?? ''] = $link['owner'] ?? '';
        }
        $from = $filters['order_from'];
        $to = $filters['order_to'];
        $result = $this->calculator->calculate($this->readMonths($months), $account, $from, $to, $owners);
        $scope['check'] = $result + [
            'orders_from' => $from, 'orders_to' => $to, 'range_label' => '所选日期',
            'order_sync' => $months->pluck('received_at', 'month')->all(),
        ] + $check;
        $record = [
            'id' => $id, 'period' => $snapshot->period, 'revision' => $snapshot->revision,
            'account' => $account, 'check_id' => $check['id'], 'orders_from' => $from, 'orders_to' => $to,
            'covered_through' => $check['covered_through'], 'created_at' => now(), 'received_at' => now(),
            'accounts' => json_encode([$scope], JSON_THROW_ON_ERROR),
        ];
        $this->queries()->where('created_at', '<', $cutoff)->delete();
        $this->queries()->insertOrIgnore($record);

        return (object) $record;
    }

    public function sourceId(int $period, string $revision, array $filters): string
    {
        [$id, $months] = $this->inputs($period, $revision, $filters);
        if (! $months) return $id.'-pending';

        return $this->queries()->where('id', $id)->where('created_at', '>=', now()->subDay())->exists() ? $id : $revision;
    }

    public function detail(int $period, string $id): ?object
    {
        $row = $this->queries()->where('period', $period)->where('id', $id)->where('created_at', '>=', now()->subDay())->first();
        if (! $row) return null;
        $revision = $this->store->displaySnapshots()->useWritePdo()->where('period', $period)->value('revision');
        if ($revision !== $row->revision || $id !== $this->sourceId($period, $revision, [
            'account' => $row->account, 'order_from' => $row->orders_from, 'order_to' => $row->orders_to,
        ])) return null;
        $row->revision = $id;

        return $row;
    }
}
