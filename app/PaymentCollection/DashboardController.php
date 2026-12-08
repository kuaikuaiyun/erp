<?php

namespace App\PaymentCollection;

use App\Models\DingTalkCompany;
use Carbon\CarbonImmutable;
use Encore\Admin\Layout\Content;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DashboardController
{
    public function index(Request $request, Content $content): Content|JsonResponse
    {
        $input = $request->validate([
            'detail' => 'nullable|integer|min:1',
        ]);
        if (isset($input['detail'])) {
            $id = DB::table('payment_collection_daily')->where('id', $input['detail'])->value('id');
            abort_unless($id, 404);

            return response()->json(DB::table('payment_collection_details')
                ->where('daily_id', $id)->orderByDesc('total_orders')->orderBy('id')
                ->get(['site', 'dimension', 'total_orders', 'success_orders', 'rate_orders', 'reported_rate', 'reported_block_rate', 'amounts'])
                ->map(function ($detail) {
                    $detail->amounts = $this->decodeAmounts($detail->amounts);

                    return $detail;
                }));
        }

        $now = CarbonImmutable::now('Asia/Shanghai');
        $days = ['today' => $now->toDateString(), 'yesterday' => $now->subDay()->toDateString()];
        $reference = $now->subMinutes(5)->timestamp;
        $schedules = DB::table('payment_collection_schedules')->get()->keyBy('project_key');

        $lastDays = DB::table('payment_collection_daily')->where('stat_date', '<=', $days['today'])
            ->select('project_key')->selectRaw('MAX(stat_date) AS last_date')->groupBy('project_key');
        $periods = DB::table('payment_collection_daily')->whereIn('stat_date', array_values($days))
            ->get()->groupBy('project_key')->map->keyBy('stat_date');
        $projects = DB::table('payment_collection_daily as daily')->joinSub($lastDays, 'recent', function ($join): void {
            $join->on('recent.project_key', '=', 'daily.project_key')->on('recent.last_date', '=', 'daily.stat_date');
        })->orderBy('daily.channel_name')->orderBy('daily.project_name')->orderBy('daily.project_key')->get('daily.*')
            ->map(function ($record) use ($days, $now, $periods, $reference, $schedules): array {
                $snapshots = $periods->get($record->project_key);
                $schedule = $schedules->get($record->project_key);
                return [
                    'key' => $record->project_key, 'name' => $record->project_name, 'channel' => $record->channel_name,
                    'periods' => [
                        'today' => $this->period($snapshots?->get($days['today']), $this->expectedCutoff($schedule, $now, $reference)),
                        'yesterday' => $this->period($snapshots?->get($days['yesterday']), $days['yesterday'].' 23:59:59'),
                    ],
                ];
            });

        $bindings = DB::table('payment_collection_company_bindings')->get()->groupBy('company_id');
        $companies = DingTalkCompany::query()->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'corp_id', 'enabled', 'deleted_at'])->map(fn (DingTalkCompany $company): array => [
                'id' => (string) $company->id,
                'name' => $company->name,
                'assignable' => $company->isAssignable(),
                'project_keys' => $bindings->get($company->id, collect())->pluck('project_key')->all(),
            ]);

        return $content->title(__('payment_collection.title'))
            ->body(view('admin.configuration.payment-collection', [
                'projects' => $projects, 'channels' => $projects->pluck('channel')->unique()->values(),
                'days' => $days, 'companies' => $companies,
            ]));
    }

    public function saveCompanyBindings(Request $request): JsonResponse
    {
        $projectKey = ['required', 'string', 'distinct', 'regex:/^[a-z0-9_-]{8,64}$/D'];
        $input = $request->validate([
            'company_id' => ['required', 'integer', 'min:1'],
            'add' => ['present', 'array', 'list', 'max:1000'],
            'add.*' => $projectKey,
            'remove' => ['present', 'array', 'list', 'max:1000'],
            'remove.*' => $projectKey,
        ]);
        $add = $input['add'];
        $remove = $input['remove'];
        if (array_intersect($add, $remove)) {
            throw ValidationException::withMessages(['add' => __('payment_collection.company_binding.conflicting_changes')]);
        }

        $projectKeys = DB::transaction(function () use ($input, $add, $remove): array {
            $company = DingTalkCompany::query()->assignable()->lockForUpdate()->find($input['company_id']);
            if (!$company) {
                throw ValidationException::withMessages(['company_id' => __('payment_collection.company_binding.invalid_company')]);
            }
            if ($add && DB::table('payment_collection_daily')->whereIn('project_key', $add)->distinct()->count('project_key') !== count($add)) {
                throw ValidationException::withMessages(['add' => __('payment_collection.company_binding.invalid_project')]);
            }

            $bindings = DB::table('payment_collection_company_bindings');
            if ($remove) {
                $bindings->where('company_id', $company->id)->whereIn('project_key', $remove)->delete();
            }
            if ($add) {
                $rows = array_map(fn (string $key): array => ['company_id' => $company->id, 'project_key' => $key], $add);
                DB::table('payment_collection_company_bindings')->upsert($rows, ['company_id', 'project_key'], ['project_key']);
            }

            return DB::table('payment_collection_company_bindings')->where('company_id', $company->id)
                ->orderBy('project_key')->pluck('project_key')->all();
        }, 3);

        return response()->json(['project_keys' => $projectKeys]);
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
