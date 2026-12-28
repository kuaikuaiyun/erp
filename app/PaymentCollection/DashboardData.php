<?php

namespace App\PaymentCollection;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class DashboardData
{
    public const PORTAL_CODES = ['fuzhuang', 'danbao-general', 'yunying'];

    public function overview(?Builder $projectKeys = null): array
    {
        $now = CarbonImmutable::now('Asia/Shanghai');
        $days = ['today' => $now->toDateString(), 'yesterday' => $now->subDay()->toDateString()];
        $rangeStart = $now->subDays(6)->toDateString();
        $monthStart = $now->subDays(29)->toDateString();
        $reference = $now->subMinutes(5)->timestamp;

        $daily = $this->projectRows('payment_collection_daily', $projectKeys);
        $schedules = $this->projectRows('payment_collection_schedules', $projectKeys)->get()->keyBy('project_key');
        $lastDays = (clone $daily)->where('stat_date', '<=', $days['today'])
            ->select('project_key')->selectRaw('MAX(stat_date) AS last_date')->groupBy('project_key');
        $periods = (clone $daily)->whereIn('stat_date', array_values($days))
            ->get()->groupBy('project_key')->map->keyBy('stat_date');
        $rangeRows = (clone $daily)->whereBetween('stat_date', [$rangeStart, $days['today']])->get();
        $monthRows = (clone $daily)->whereBetween('stat_date', [$monthStart, $days['today']])->get();
        $projects = DB::table('payment_collection_daily as daily')->joinSub($lastDays, 'recent', function ($join): void {
            $join->on('recent.project_key', '=', 'daily.project_key')->on('recent.last_date', '=', 'daily.stat_date');
        })->orderBy('daily.channel_name')->orderBy('daily.project_name')->orderBy('daily.project_key')
            ->get(['daily.project_key', 'daily.project_name', 'daily.channel_name', 'daily.provider'])
            ->map(function ($record) use ($days, $now, $periods, $rangeRows, $monthRows, $reference, $schedules): array {
                $snapshots = $periods->get($record->project_key);
                $schedule = $schedules->get($record->project_key);

                return [
                    'key' => $record->project_key, 'name' => $record->project_name, 'channel' => $record->channel_name,
                    'failure_details' => in_array($record->provider, ['adyen', 'conflux', 'fintrixtech'], true),
                    'periods' => [
                        'today' => $this->period($snapshots?->get($days['today']), $this->expectedCutoff($schedule, $now, $reference)),
                        'yesterday' => $this->period($snapshots?->get($days['yesterday']), $days['yesterday'].' 23:59:59'),
                    ],
                    'ranges' => [
                        'week' => $this->range($rangeRows->where('project_key', $record->project_key)),
                        'month' => $this->range($monthRows->where('project_key', $record->project_key)),
                    ],
                ];
            });

        return [
            'projects' => $projects,
            'channels' => $projects->pluck('channel')->unique()->values(),
            'days' => $days,
            'range' => ['start' => $rangeStart, 'end' => $days['today']],
        ];
    }

    public function details(int $id, ?Builder $projectKeys = null): Collection
    {
        $daily = $this->projectRows('payment_collection_daily', $projectKeys)->where('id', $id);
        abort_unless($daily->exists(), 404);

        return DB::table('payment_collection_details')
            ->whereIn('daily_id', $daily->select('id'))->orderByDesc('total_orders')->orderBy('id')
            ->get(['site', 'dimension', 'total_orders', 'success_orders', 'rate_orders', 'reported_rate', 'reported_block_rate', 'amounts'])
            ->map(function ($detail) {
                $detail->amounts = $this->decodeAmounts($detail->amounts);

                return $detail;
            });
    }

    public function rangeDetails(string $projectKey, string $start, string $end, ?Builder $projectKeys = null): Collection
    {
        $dailyIds = $this->projectRows('payment_collection_daily', $projectKeys)
            ->where('project_key', $projectKey)->whereBetween('stat_date', [$start, $end])->select('id');

        $rows = DB::table('payment_collection_details')
            ->whereIn('daily_id', $dailyIds)
            ->get(['dimension', 'site', 'total_orders', 'success_orders', 'rate_orders', 'reported_block_rate', 'amounts']);
        $groups = [];
        foreach ($rows as $row) {
            $key = $row->dimension."\0".$row->site;
            $group = $groups[$key] ?? (object) [
                'dimension' => $row->dimension, 'site' => $row->site,
                'total_orders' => 0, 'success_orders' => 0, 'rate_orders' => null,
                'reported_rate' => null, 'reported_block_rate' => null, 'amounts' => [],
                '_block_rate_sum' => 0.0, '_block_rate_weight' => 0,
            ];
            $group->total_orders += (int) $row->total_orders;
            $group->success_orders += (int) $row->success_orders;
            if ($row->rate_orders !== null) {
                $group->rate_orders = ($group->rate_orders ?? 0) + (int) $row->rate_orders;
            }
            if ($row->reported_block_rate !== null && (int) $row->total_orders > 0) {
                $group->_block_rate_sum += (float) $row->reported_block_rate * (int) $row->total_orders;
                $group->_block_rate_weight += (int) $row->total_orders;
            }
            foreach ($this->decodeAmounts($row->amounts) as $amount) {
                $currency = $amount['currency'];
                $index = array_search($currency, array_column($group->amounts, 'currency'), true);
                if ($index === false) {
                    $group->amounts[] = [
                        'currency' => $currency, 'total_amount' => '0.00', 'success_amount' => '0.00',
                        'success_orders' => 0,
                    ];
                    $index = array_key_last($group->amounts);
                }
                $group->amounts[$index]['total_amount'] = $this->addAmount($group->amounts[$index]['total_amount'], $amount['total_amount']);
                $group->amounts[$index]['success_amount'] = $this->addAmount($group->amounts[$index]['success_amount'], $amount['success_amount']);
                $group->amounts[$index]['success_orders'] += (int) $amount['success_orders'];
            }
            $groups[$key] = $group;
        }

        foreach ($groups as $group) {
            $group->reported_block_rate = $group->_block_rate_weight > 0
                ? round($group->_block_rate_sum / $group->_block_rate_weight, 2) : null;
            unset($group->_block_rate_sum, $group->_block_rate_weight);
        }

        return collect(array_values($groups))->sort(function ($left, $right) {
            return [$right->total_orders, $left->dimension, $left->site] <=> [$left->total_orders, $right->dimension, $right->site];
        })->values();
    }

    private function projectRows(string $table, ?Builder $projectKeys): Builder
    {
        return DB::table($table)->when($projectKeys, fn (Builder $query) => $query->whereIn('project_key', $projectKeys));
    }

    private function expectedCutoff(?\stdClass $schedule, CarbonImmutable $now, int $reference): string
    {
        $midnight = $now->startOfDay()->timestamp;
        if ($schedule && $schedule->interval_minutes === null) {
            return $now->startOfDay()->format('Y-m-d H:i:s');
        }

        $interval = ($schedule->interval_minutes ?? 30) * 60;
        $anchor = $schedule->anchor_at ?? 0;
        $latest = $reference >= $anchor ? $anchor + intdiv($reference - $anchor, $interval) * $interval : $midnight;

        return CarbonImmutable::createFromTimestamp(max($midnight, $latest), 'Asia/Shanghai')->format('Y-m-d H:i:s');
    }

    private function period(?\stdClass $record, string $expected): array
    {
        $status = match (true) {
            $record === null => 'uncollected',
            $record->status === 'verification' => 'verification',
            $record->status === 'failed' => 'failed',
            $record->covered_until === null => 'uncollected',
            $record->covered_until < $expected => 'stale',
            default => 'fresh',
        };

        return [
            'id' => $record?->covered_until ? $record->id : null,
            'status' => $status, 'total' => $record?->total_orders, 'success' => $record?->success_orders,
            'rate_orders' => $record?->rate_orders, 'reported_rate' => $record?->reported_rate,
            'reported_block_rate' => $record?->reported_block_rate,
            'currency' => $record?->currency,
            'amounts' => $this->decodeAmounts($record?->amounts),
            'covered' => $record?->covered_until ? substr($record->covered_until, 11) : null,
            'received' => $record?->received_at
                ? CarbonImmutable::parse($record->received_at, 'UTC')->setTimezone('Asia/Shanghai')->format('Y-m-d H:i:s') : null,
        ];
    }

    private function range(Collection $rows): array
    {
        $included = $rows->filter(fn ($row) => $row->covered_until !== null && $row->total_orders !== null);
        $rated = $included->filter(fn ($row) => $row->rate_orders !== null && $row->success_orders !== null);
        $total = $included->sum('total_orders');
        $success = $included->sum('success_orders');
        $denominator = $rated->sum('rate_orders');
        $blockRateRows = $included->filter(fn ($row) => $row->reported_block_rate !== null && (int) $row->total_orders > 0);
        $blockRateWeight = $blockRateRows->sum('total_orders');

        return [
            'days' => $included->pluck('stat_date')->values(),
            'total' => $included->isNotEmpty() ? $total : null,
            'success' => $included->isNotEmpty() ? $success : null,
            'rate_orders' => $rated->isNotEmpty() ? $denominator : null,
            'rate' => $denominator > 0 ? round(100 * $success / $denominator, 2) : null,
            'reported_block_rate' => $blockRateWeight > 0
                ? round($blockRateRows->sum(fn ($row) => (float) $row->reported_block_rate * (int) $row->total_orders) / $blockRateWeight, 2)
                : null,
            'amounts' => $this->aggregateAmounts($included),
        ];
    }

    private function aggregateAmounts(Collection $rows): array
    {
        $amounts = [];
        foreach ($rows as $row) {
            foreach ($this->decodeAmounts($row->amounts) as $amount) {
                $currency = $amount['currency'];
                if (!isset($amounts[$currency])) {
                    $amounts[$currency] = [
                        'currency' => $currency, 'total_amount' => '0.00', 'success_amount' => '0.00',
                        'success_orders' => 0,
                    ];
                }
                $amounts[$currency]['total_amount'] = $this->addAmount($amounts[$currency]['total_amount'], $amount['total_amount']);
                $amounts[$currency]['success_amount'] = $this->addAmount($amounts[$currency]['success_amount'], $amount['success_amount']);
                $amounts[$currency]['success_orders'] += (int) $amount['success_orders'];
            }
        }

        return array_values($amounts);
    }

    private function decodeAmounts(?string $amounts): array
    {
        return $amounts === null ? [] : json_decode($amounts, true, flags: JSON_THROW_ON_ERROR);
    }

    private function addAmount(string $left, string $right): string
    {
        $toMinor = static function (string $value): int {
            $negative = str_starts_with($value, '-');
            $value = ltrim($value, '+-');
            [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '0');
            $minor = ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0');

            return $negative ? -$minor : $minor;
        };
        $minor = $toMinor($left) + $toMinor($right);
        $sign = $minor < 0 ? '-' : '';
        $minor = abs($minor);

        return $sign.intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }
}
