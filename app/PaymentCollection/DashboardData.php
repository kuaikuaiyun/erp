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
        $reference = $now->subMinutes(5)->timestamp;

        $daily = $this->projectRows('payment_collection_daily', $projectKeys);
        $schedules = $this->projectRows('payment_collection_schedules', $projectKeys)->get()->keyBy('project_key');
        $lastDays = (clone $daily)->where('stat_date', '<=', $days['today'])
            ->select('project_key')->selectRaw('MAX(stat_date) AS last_date')->groupBy('project_key');
        $periods = $daily->whereIn('stat_date', array_values($days))
            ->get()->groupBy('project_key')->map->keyBy('stat_date');
        $projects = DB::table('payment_collection_daily as daily')->joinSub($lastDays, 'recent', function ($join): void {
            $join->on('recent.project_key', '=', 'daily.project_key')->on('recent.last_date', '=', 'daily.stat_date');
        })->orderBy('daily.channel_name')->orderBy('daily.project_name')->orderBy('daily.project_key')
            ->get(['daily.project_key', 'daily.project_name', 'daily.channel_name', 'daily.provider'])
            ->map(function ($record) use ($days, $now, $periods, $reference, $schedules): array {
                $snapshots = $periods->get($record->project_key);
                $schedule = $schedules->get($record->project_key);

                return [
                    'key' => $record->project_key, 'name' => $record->project_name, 'channel' => $record->channel_name,
                    'failure_details' => in_array($record->provider, ['adyen', 'conflux', 'fintrixtech'], true),
                    'periods' => [
                        'today' => $this->period($snapshots?->get($days['today']), $this->expectedCutoff($schedule, $now, $reference)),
                        'yesterday' => $this->period($snapshots?->get($days['yesterday']), $days['yesterday'].' 23:59:59'),
                    ],
                ];
            });

        return [
            'projects' => $projects,
            'channels' => $projects->pluck('channel')->unique()->values(),
            'days' => $days,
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

    private function decodeAmounts(?string $amounts): array
    {
        return $amounts === null ? [] : json_decode($amounts, true, flags: JSON_THROW_ON_ERROR);
    }
}
