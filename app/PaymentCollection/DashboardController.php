<?php

namespace App\PaymentCollection;

use Carbon\CarbonImmutable;
use Encore\Admin\Layout\Content;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class DashboardController
{
    public function index(Request $request, Content $content): Content|JsonResponse
    {
        $input = $request->validate([
            'day' => 'nullable|date_format:Y-m-d',
            'detail' => 'nullable|integer|min:1',
        ]);
        if (isset($input['detail'])) {
            $id = DB::table('payment_collection_daily')->where('id', $input['detail'])->value('id');
            abort_unless($id, 404);

            return response()->json(DB::table('payment_collection_details')
                ->where('daily_id', $id)->orderByDesc('total_orders')->orderBy('id')
                ->get(['site', 'dimension', 'total_orders', 'success_orders', 'rate_orders', 'reported_rate']));
        }

        $now = CarbonImmutable::now('Asia/Shanghai');
        $day = $input['day'] ?? $now->toDateString();
        $reference = $now->subMinutes(5);
        $expected = $day === $now->toDateString()
            ? max($day.' 00:00:00', $reference->setMinute($reference->minute < 30 ? 0 : 30)->startOfMinute()->format('Y-m-d H:i:s'))
            : $day.' 23:59:59';

        $lastDays = DB::table('payment_collection_daily')->where('stat_date', '<=', $day)
            ->select('project_key')->selectRaw('MAX(stat_date) AS last_date')->groupBy('project_key');
        $projects = DB::table('payment_collection_daily as daily')->joinSub($lastDays, 'recent', function ($join): void {
            $join->on('recent.project_key', '=', 'daily.project_key')->on('recent.last_date', '=', 'daily.stat_date');
        })->orderBy('daily.channel_name')->orderBy('daily.project_name')->orderBy('daily.project_key')->get('daily.*')
            ->map(function ($record) use ($day, $expected): array {
                $isDay = $record->stat_date === $day;
                $status = match (true) {
                    ! $isDay => 'uncollected',
                    $record->status === 'verification' => 'verification',
                    $record->status === 'failed' => 'failed',
                    $record->covered_until === null => 'uncollected',
                    $record->covered_until < $expected => 'stale',
                    default => 'fresh',
                };

                return [
                    'key' => $record->project_key, 'id' => $isDay && $record->covered_until ? $record->id : null,
                    'name' => $record->project_name, 'channel' => $record->channel_name, 'status' => $status,
                    'total' => $isDay ? $record->total_orders : null, 'success' => $isDay ? $record->success_orders : null,
                    'rate_orders' => $isDay ? $record->rate_orders : null,
                    'reported_rate' => $isDay ? $record->reported_rate : null,
                    'currency' => $isDay ? $record->currency : null,
                    'covered' => $isDay && $record->covered_until ? substr($record->covered_until, 11) : null,
                    'received' => $isDay && $record->received_at
                        ? CarbonImmutable::parse($record->received_at, 'UTC')->setTimezone('Asia/Shanghai')->format('Y-m-d H:i:s') : null,
                ];
            });

        return $content->title(__('payment_collection.title'))
            ->body(view('admin.configuration.payment-collection', [
                'projects' => $projects, 'channels' => $projects->pluck('channel')->unique()->values(),
                'day' => $day, 'today' => $now->toDateString(),
            ]));
    }
}
