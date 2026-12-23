<?php

namespace App\PaymentCollection;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class ReceiveSnapshotController
{
    public function __invoke(Request $request): JsonResponse
    {
        $request->headers->set('Accept', 'application/json');
        abort_if(app()->isProduction() && ! $request->isSecure(), 403, __('payment_collection.https_required'));
        $token = (string) config('payment_collection.token');
        abort_unless(strlen($token) >= 32, 503, __('payment_collection.api_disabled'));
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401, __('payment_collection.unauthorized'), ['WWW-Authenticate' => 'Bearer']);
        abort_unless($request->isJson(), 415);
        abort_if(strlen($request->getContent()) > 1024 * 1024, 413);

        if ($request->input('status') === 'schedule') {
            return $this->receiveSchedule($request);
        }

        $data = $request->validate([
            'batch_id' => 'required|uuid',
            'project_key' => 'required|string|regex:/^[a-z0-9_-]{8,64}$/D',
            'project_name' => 'required|string|max:160',
            'channel_name' => 'required|string|max:100',
            'provider' => ['required', Rule::in(['payzl', 'conflux', 'kingpro', 'fortunex', 'fintrixtech', 'adyen'])],
            'stat_date' => 'required|date_format:Y-m-d',
            'attempted_at' => 'required|date_format:Y-m-d\TH:i:s.u\Z',
            'status' => ['required', Rule::in(['success', 'verification', 'failed'])],
            'covered_until' => 'required_if:status,success|prohibited_unless:status,success|date_format:Y-m-d H:i:s',
            'totals' => 'required_if:status,success|prohibited_unless:status,success|array:total_orders,success_orders,rate_orders,reported_rate,reported_block_rate,amounts',
            'totals.total_orders' => 'required_with:totals|integer|between:0,4294967295',
            'totals.success_orders' => 'required_with:totals|integer|between:0,4294967295|lte:totals.total_orders',
            'totals.rate_orders' => 'present_if:status,success|nullable|integer|between:0,4294967295|gte:totals.success_orders|lte:totals.total_orders',
            'totals.reported_rate' => 'nullable|numeric|between:0,100',
            'totals.reported_block_rate' => 'nullable|numeric|between:0,100',
            'currency' => 'prohibited_unless:status,success|nullable|string|regex:/^[A-Z]{3}$/D',
            'details' => 'present_if:status,success|prohibited_unless:status,success|array|list|max:3000',
            'details.*' => 'array:site,dimension,total_orders,success_orders,rate_orders,reported_rate,reported_block_rate,amounts',
            'details.*.site' => 'required|string|max:255',
            'details.*.dimension' => ['required', Rule::in(['site', 'cardType', 'country', 'hppPaymentMethod', 'failureReason'])],
            'details.*.total_orders' => 'required|integer|between:0,4294967295',
            'details.*.success_orders' => 'required|integer|between:0,4294967295',
            'details.*.rate_orders' => 'present|nullable|integer|between:0,4294967295',
            'details.*.reported_rate' => 'nullable|numeric|between:0,100',
            'details.*.reported_block_rate' => 'nullable|numeric|between:0,100',
        ] + $this->amountRules('totals') + $this->amountRules('details.*'));

        $attempt = CarbonImmutable::parse($data['attempted_at'], 'UTC');
        $received = CarbonImmutable::now('UTC');
        $local = $attempt->setTimezone('Asia/Shanghai');
        abort_if($attempt->greaterThan($received->addMinutes(5)) || $data['stat_date'] > $local->toDateString(),
            422, __('payment_collection.invalid_period'));
        if ($data['status'] === 'success') {
            $cutoff = $data['covered_until'];
            abort_if(substr($cutoff, 0, 10) !== $data['stat_date'] || $cutoff > $local->format('Y-m-d H:i:s'),
                422, __('payment_collection.invalid_period'));
            $this->validateAmountCurrencies($data['totals']['amounts'] ?? []);
            foreach ($data['details'] as $detail) {
                abort_if($detail['success_orders'] > $detail['total_orders'] || ($detail['rate_orders'] !== null
                    && ($detail['rate_orders'] < $detail['success_orders'] || $detail['rate_orders'] > $detail['total_orders'])),
                    422, __('payment_collection.invalid_counts'));
                abort_if($detail['dimension'] === 'failureReason' && ((int) $detail['total_orders'] === 0
                    || (int) $detail['success_orders'] !== 0 || $detail['rate_orders'] !== null),
                    422, __('payment_collection.invalid_counts'));
                $this->validateAmountCurrencies($detail['amounts'] ?? []);
            }
        }

        $result = DB::transaction(fn () => $this->save($data, $attempt->format('Y-m-d H:i:s.u'), $received->format('Y-m-d H:i:s.u')), 3);

        return response()->json(['result' => $result]);
    }

    private function amountRules(string $prefix): array
    {
        $decimal = ['required', 'string', 'regex:/^-?\d{1,14}\.\d{2}$/D'];

        return [
            $prefix.'.amounts' => 'sometimes|array|list|max:200',
            $prefix.'.amounts.*' => 'array:currency,total_amount,success_amount,success_orders',
            $prefix.'.amounts.*.currency' => 'required|string|regex:/^[A-Z]{3}$/D',
            $prefix.'.amounts.*.total_amount' => $decimal,
            $prefix.'.amounts.*.success_amount' => $decimal,
            $prefix.'.amounts.*.success_orders' => 'sometimes|required|integer|between:0,4294967295',
        ];
    }

    private function validateAmountCurrencies(array $amounts): void
    {
        abort_unless(count(array_unique(array_column($amounts, 'currency'))) === count($amounts),
            422, __('payment_collection.invalid_amounts'));
    }

    private function receiveSchedule(Request $request): JsonResponse
    {
        $data = $request->validate([
            'project_keys' => 'required|array|list|max:3000',
            'project_keys.*' => 'required|string|distinct|regex:/^[a-z0-9_-]{8,64}$/D',
            'configured_at' => 'required|date_format:Y-m-d\TH:i:s.u\Z',
            'interval_minutes' => 'present|nullable|integer|between:30,525600',
            'anchor_at' => 'present|nullable|integer|min:0',
        ]);
        $configured = CarbonImmutable::parse($data['configured_at'], 'UTC');
        $interval = isset($data['interval_minutes']) ? (int) $data['interval_minutes'] : null;
        $anchor = isset($data['anchor_at']) ? (int) $data['anchor_at'] : null;
        abort_if($configured->greaterThan(CarbonImmutable::now('UTC')->addMinutes(5))
            || (($interval === null) !== ($anchor === null))
            || ($interval !== null && $interval !== 30 && $interval % 60 !== 0)
            || ($anchor !== null && ($anchor % ($interval === 30 ? 1800 : 3600) !== 0
                || $anchor > $configured->timestamp + 3600)), 422, __('payment_collection.invalid_schedule'));

        $settings = ['interval_minutes' => $interval, 'anchor_at' => $anchor, 'configured_at' => $configured->format('Y-m-d H:i:s.u')];
        $projects = $data['project_keys'];
        sort($projects);
        DB::transaction(function () use ($settings, $projects): void {
            $schedules = DB::table('payment_collection_schedules');
            foreach ($projects as $project) {
                if ($schedules->insertOrIgnore(['project_key' => $project] + $settings) === 0) {
                    $schedules->where('project_key', $project)
                        ->where('configured_at', '<', $settings['configured_at'])->update($settings);
                }
            }
        }, 3);

        return response()->json(['result' => 'updated']);
    }

    private function save(array $data, string $attemptedAt, string $receivedAt): string
    {
        $batch = DB::table('payment_collection_batches');
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        if (! $batch->insertOrIgnore([
            'id' => $data['batch_id'], 'project_key' => $data['project_key'], 'stat_date' => $data['stat_date'],
            'status' => $data['status'], 'payload_hash' => $hash, 'received_at' => $receivedAt,
        ])) {
            abort_unless($batch->where('id', $data['batch_id'])->lockForUpdate()->value('payload_hash') === $hash,
                409, __('payment_collection.batch_conflict'));

            return 'duplicate';
        }

        $key = ['stat_date' => $data['stat_date'], 'project_key' => $data['project_key']];
        $project = array_intersect_key($data, array_flip(['project_name', 'channel_name', 'provider']));
        $daily = DB::table('payment_collection_daily');
        $daily->insertOrIgnore($key + $project);
        $current = $daily->where($key)->lockForUpdate()->first();
        abort_unless($current->provider === $data['provider'], 409, __('payment_collection.project_conflict'));

        $update = [];
        if ($current->attempted_at === null || $this->timestamp($current->attempted_at) < $attemptedAt) {
            $update = $project + ['status' => $data['status'], 'attempted_at' => $attemptedAt];
        }
        $cutoff = $data['covered_until'] ?? null;
        $replace = $data['status'] === 'success' && (
            $current->covered_until === null || $cutoff > $current->covered_until
            || ($cutoff === $current->covered_until && $attemptedAt > $this->timestamp($current->collected_at))
        );
        if ($replace) {
            $update += $this->encodeAmounts($data['totals']) + [
                'covered_until' => $cutoff, 'collected_at' => $attemptedAt, 'received_at' => $receivedAt,
                'reported_rate' => null, 'reported_block_rate' => null, 'currency' => $data['currency'] ?? null,
            ];
            $details = DB::table('payment_collection_details');
            $details->where('daily_id', $current->id)->delete();
            foreach (array_chunk($data['details'], 100) as $chunk) {
                $details->insert(array_map(
                    fn (array $detail) => ['daily_id' => $current->id] + $this->encodeAmounts($detail)
                        + ['reported_rate' => null, 'reported_block_rate' => null],
                    $chunk
                ));
            }
        }
        if ($update !== []) {
            $daily->update($update);
        }

        return $replace ? 'updated' : ($update !== [] ? 'status_saved' : 'stale');
    }

    private function encodeAmounts(array $row): array
    {
        $row['amounts'] = isset($row['amounts']) ? json_encode($row['amounts'], JSON_THROW_ON_ERROR) : null;

        return $row;
    }

    private function timestamp(string $value): string
    {
        return CarbonImmutable::parse($value, 'UTC')->format('Y-m-d H:i:s.u');
    }
}

