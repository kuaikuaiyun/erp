<?php

namespace App\Portals\Uppay;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Validator;

final class RiskOrderMonths
{
    public function __construct(private readonly RiskStore $store) {}

    public function setupError(): ?string
    {
        if (! function_exists('bcdiv')) return 'ERP 的 PHP 需要启用 BCMath 扩展。';
        if (! app('router')->has('uppay.risk.orders.store')) return 'ERP 订单接口尚未加载，请刷新路由缓存。';
        $schema = $this->store->database()->getSchemaBuilder();
        if (! $schema->hasTable('uppay_risk_order_months') || ! $schema->hasTable('uppay_risk_date_queries')) {
            return 'ERP 订单同步表或日期查询表尚未就绪，请检查数据库迁移。';
        }

        return null;
    }

    public function table(): Builder
    {
        return $this->store->database()->table('uppay_risk_order_months')->useWritePdo();
    }

    public function publish(array $data): string
    {
        $hash = 'regex:/^[0-9a-f]{64}$/D';
        Validator::make($data, [
            'from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'revision' => ['required', $hash], 'previous' => ['present', 'nullable', $hash],
            'orders' => 'present|array|list|max:50000', 'rates' => 'present|array|max:200',
            'pools' => 'present|array|list|max:1000',
        ])->validate();
        $month = substr($data['from'], 0, 7);
        abort_unless(str_starts_with($data['to'], $month.'-'), 422);
        $inputs = array_intersect_key($data, array_flip(['orders', 'rates', 'pools']));
        $this->validateInputs($inputs, $data['from'], $data['to']);
        $record = [
            'month' => $month, 'revision' => $data['revision'], 'received_at' => now(),
            'orders_from' => $data['from'], 'orders_to' => $data['to'],
            'inputs' => json_encode($inputs, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ];

        // Compare-and-swap prevents a delayed retry from replacing a newer month.
        $written = $data['previous'] === null ? $this->table()->insertOrIgnore($record)
            : $this->table()->where('month', $month)->where('revision', $data['previous'])->update($record);
        if (! $written) {
            return $this->table()->where('month', $month)->value('revision') === $data['revision'] ? 'duplicate' : 'superseded';
        }

        return 'published';
    }

    private function validateInputs(array $inputs, string $from, string $to): void
    {
        $decimal = static fn ($v) => is_string($v) && preg_match('/^-?\d{1,24}(?:\.\d{1,18})?$/D', $v);
        $label = static fn ($v) => is_string($v) && mb_strlen($v) <= 253;
        $day = static fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $v) && $v >= $from && $v <= $to;
        // Avoid expanding wildcard validation rules across thousands of rows.
        foreach ($inputs['orders'] as $row) {
            abort_unless(is_array($row) && count($row) === 16 && $day($row['day'] ?? null)
                && is_array($row['link'] ?? null) && isset($row['link']['domain'])
                && ! array_diff(array_keys($row['link']), ['domain', 'owner', 'region', 'department']), 422);
            foreach ($row['link'] as $value) abort_unless($label($value), 422);
            foreach (['account', 'project', 'currency', 'last', 'fee_team'] as $key) abort_unless($label($row[$key] ?? null), 422);
            foreach (['cost', 'subject', 'settlement'] as $key) abort_unless($decimal($row[$key] ?? null), 422);
            foreach (['estimate', 'logistics', 'platform', 'cny'] as $key) {
                abort_unless(array_key_exists($key, $row) && ($row[$key] === null || $decimal($row[$key])), 422);
            }
            abort_unless(is_int($row['orders'] ?? null) && is_int($row['settled'] ?? null)
                && $row['settled'] >= 0 && $row['settled'] <= $row['orders'] && $row['orders'] <= 100000000, 422);
        }
        foreach ($inputs['pools'] as $pool) {
            abort_unless(is_array($pool) && count($pool) === 5 && $label($pool['currency'] ?? null) && $label($pool['project'] ?? null)
                && $decimal($pool['amount'] ?? null) && $decimal($pool['basis'] ?? null)
                && array_key_exists('teams', $pool) && ($pool['teams'] === null || (is_array($pool['teams']) && array_is_list($pool['teams']))), 422);
            foreach ($pool['teams'] ?? [] as $team) abort_unless($label($team), 422);
        }
        foreach ($inputs['rates'] as $currency => $rates) {
            abort_unless($label($currency) && is_array($rates), 422);
            foreach ($rates as $date => $value) abort_unless($day($date) && ($value === null || $decimal($value)), 422);
        }
    }
}
