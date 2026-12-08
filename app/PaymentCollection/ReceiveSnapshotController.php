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

        $data = $request->validate([
            'batch_id' => 'required|uuid',
            'project_key' => 'required|string|regex:/^[a-z0-9_-]{8,64}$/D',
            'project_name' => 'required|string|max:160',
            'channel_name' => 'required|string|max:100',
            'provider' => ['required', Rule::in(['payzl', 'conflux', 'kingpro', 'fortunex'])],
            'stat_date' => 'required|date_format:Y-m-d',
            'attempted_at' => 'required|date_format:Y-m-d\TH:i:s.u\Z',
            'status' => ['required', Rule::in(['success', 'verification', 'failed'])],
            'covered_until' => 'required_if:status,success|prohibited_unless:status,success|date_format:Y-m-d H:i:s',
            'totals' => 'required_if:status,success|prohibited_unless:status,success|array:total_orders,success_orders,rate_orders,reported_rate',
            'totals.total_orders' => 'required_with:totals|integer|between:0,4294967295',
            'totals.success_orders' => 'required_with:totals|integer|between:0,4294967295|lte:totals.total_orders',
            'totals.rate_orders' => 'present_if:status,success|nullable|integer|between:0,4294967295|gte:totals.success_orders|lte:totals.total_orders',
            'totals.reported_rate' => 'nullable|numeric|between:0,100',
            'currency' => 'prohibited_unless:status,success|nullable|string|regex:/^[A-Z]{3}$/D',
            'details' => 'present_if:status,success|prohibited_unless:status,success|array|list|max:3000',
            'details.*' => 'array:site,dimension,total_orders,success_orders,rate_orders,reported_rate',
            'details.*.site' => 'required|string|max:255',
            'details.*.dimension' => ['required', Rule::in(['site', 'cardType', 'country', 'hppPaymentMethod'])],
            'details.*.total_orders' => 'required|integer|between:0,4294967295',
            'details.*.success_orders' => 'required|integer|between:0,4294967295',
            'details.*.rate_orders' => 'present|nullable|integer|between:0,4294967295',
            'details.*.reported_rate' => 'nullable|numeric|between:0,100',
        ]);

        $attempt = CarbonImmutable::parse($data['attempted_at'], 'UTC');
        $received = CarbonImmutable::now('UTC');
        $local = $attempt->setTimezone('Asia/Shanghai');
        abort_if($attempt->greaterThan($received->addMinutes(5)) || $data['stat_date'] > $local->toDateString(),
            422, __('payment_collection.invalid_period'));
        if ($data['status'] === 'success') {
            $cutoff = $data['covered_until'];
            abort_if(substr($cutoff, 0, 10) !== $data['stat_date'] || $cutoff > $local->format('Y-m-d H:i:s'),
                422, __('payment_collection.invalid_period'));
            foreach ($data['details'] as $detail) {
                abort_if($detail['success_orders'] > $detail['total_orders'] || ($detail['rate_orders'] !== null
                    && ($detail['rate_orders'] < $detail['success_orders'] || $detail['rate_orders'] > $detail['total_orders'])),
                    422, __('payment_collection.invalid_counts'));
            }
        }

        $result = DB::transaction(fn () => $this->save($data, $attempt->format('Y-m-d H:i:s.u'), $received->format('Y-m-d H:i:s.u')), 3);

        return response()->json(['result' => $result]);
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
            $update += $data['totals'] + [
                'covered_until' => $cutoff, 'collected_at' => $attemptedAt, 'received_at' => $receivedAt,
                'reported_rate' => null, 'currency' => $data['currency'] ?? null,
            ];
            $details = DB::table('payment_collection_details');
            $details->where('daily_id', $current->id)->delete();
            foreach (array_chunk($data['details'], 100) as $chunk) {
                $details->insert(array_map(fn (array $detail) => ['daily_id' => $current->id] + $detail + ['reported_rate' => null], $chunk));
            }
        }
        if ($update !== []) {
            $daily->update($update);
        }

        return $replace ? 'updated' : ($update !== [] ? 'status_saved' : 'stale');
    }

    private function timestamp(string $value): string
    {
        return CarbonImmutable::parse($value, 'UTC')->format('Y-m-d H:i:s.u');
    }
}

