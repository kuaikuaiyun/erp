<?php

namespace App\Http\Controllers;

use App\Models\LogisticsPayPalAccount;
use App\Models\LogisticsPayPalBalanceSnapshot;
use App\Services\FinanceSync\FinanceSyncFeed;
use App\Services\FinanceSync\PayPalLedgerFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class FinanceSyncController extends Controller
{
    public function __construct(private FinanceSyncFeed $feed) {}

    public function paypalBalances(Request $request, string $account): JsonResponse
    {
        abort_if($request->query() !== [], 422, 'INVALID_REQUEST');
        $wallet = LogisticsPayPalAccount::query()->whereKey($account)
            ->where('is_enabled', true)->where('environment', 'live')->first(['id', 'merchant_id']);
        abort_unless($wallet && filled($wallet->merchant_id), 404);
        $rows = LogisticsPayPalBalanceSnapshot::query()
            ->where('logistics_paypal_account_id', $wallet->id)->where('merchant_id', $wallet->merchant_id)
            ->whereNotNull('as_of_time')->orderByDesc('as_of_time')->orderByDesc('id')
            ->get(['upload_id', 'as_of_time', 'currency_code', 'available_balance', 'withheld_balance', 'total_balance']);
        $latest = $rows->first();
        abort_unless($latest, 404);
        $balances = $rows->filter(fn ($row) => $row->upload_id === $latest->upload_id
            && $row->as_of_time->equalTo($latest->as_of_time))->map(function ($row) {
                $balance = ['currency' => $row->currency_code];
                foreach (['available_balance', 'withheld_balance', 'total_balance'] as $field) {
                    $balance[$field] = ['value' => $row->$field];
                }

                return $balance;
            })->values()->all();

        return $this->ok($request, [
            'account_id' => $account, 'as_of_time' => $latest->as_of_time->toIso8601String(),
            'balances' => $balances,
        ], single: true);
    }

    public function paypalTransactions(Request $request, string $account, PayPalLedgerFeed $ledger): JsonResponse
    {
        $query = $request->query();
        $rules = [
            'start_date' => ['required', 'string', 'date_format:Y-m-d\TH:i:s\Z'],
            'end_date' => ['required', 'string', 'date_format:Y-m-d\TH:i:s\Z'],
            'page' => ['required', 'integer', 'between:1,10000'],
            'page_size' => ['required', 'integer', 'between:1,500'],
        ];
        abort_if(array_diff_key($query, $rules) || validator($query, $rules)->fails(), 422);
        $duration = strtotime($query['end_date']) - strtotime($query['start_date']);
        abort_if($duration < 0 || $duration >= 30 * 86400 || strtotime($query['end_date']) > time() + 60, 422);
        $wallet = LogisticsPayPalAccount::query()->whereKey($account)
            ->where('is_enabled', true)->where('environment', 'live')->first(['id', 'merchant_id']);
        abort_unless($wallet && filled($wallet->merchant_id), 404);
        $data = $ledger->page($wallet, $query);
        $request->attributes->set('finance_sync_count', count($data['report']['transaction_details']));

        return self::response($request, 'OK', null, $data, []);
    }

    public function importXeRates(Request $request): JsonResponse
    {
        $rows = $request->json('rows');
        abort_unless($request->isJson() && is_array($rows) && array_is_list($rows)
            && count($rows) >= 1 && count($rows) <= 1000, 422);

        $keys = [];
        foreach ($rows as $row) {
            abort_unless(is_array($row) && Validator::make($row, [
                'day' => 'required|date_format:Y-m-d',
                'currency' => ['required', 'string', 'regex:/^[A-Z]{3,4}$/D'],
                'usd_rate' => ['required', 'string', 'regex:/^[0-9]{1,12}(?:\.[0-9]{1,18})?$/D'],
                'sample_count' => 'required|integer|min:1|max:65535',
                'samples' => 'required|string|json',
                'updated_by' => 'required|integer|min:0',
                'created_at' => 'present|nullable|date_format:Y-m-d H:i:s',
                'updated_at' => 'required|date_format:Y-m-d H:i:s',
            ])->passes() && count($row) === 8 && (float) $row['usd_rate'] > 0, 422);
            $samples = json_decode($row['samples'], true);
            $key = $row['day'].$row['currency'];
            abort_unless(is_array($samples) && count($samples) === (int) $row['sample_count']
                && ! isset($keys[$key]), 422);
            $keys[$key] = true;
        }

        DB::table('finance_xe_usd_rates')->upsert($rows, ['day', 'currency'],
            ['usd_rate', 'sample_count', 'samples', 'updated_by', 'updated_at']);
        $request->attributes->set('finance_sync_count', count($rows));

        return self::response($request, 'OK', null, ['processed' => count($rows)], []);
    }

    public function snapshot(Request $request, string $resource): JsonResponse
    {
        [$cursor, $limit] = $this->pagination($request);
        [$data, $meta] = $this->feed->snapshot($resource, $cursor, $limit);

        return $this->ok($request, $data, $meta);
    }

    public function changes(Request $request, string $resource): JsonResponse
    {
        [$cursor, $limit] = $this->pagination($request);
        abort_if($cursor === null, 422, 'INVALID_CURSOR');
        [$data, $meta] = $this->feed->changes($resource, $cursor, $limit);

        return $this->ok($request, $data, $meta);
    }

    public function logistics(Request $request, string $order): JsonResponse
    {
        abort_if($request->query() !== [], 422, 'INVALID_REQUEST');

        return $this->ok($request, $this->feed->logistics($this->orderId($order)), single: true);
    }

    public function logisticsLogs(Request $request, string $order): JsonResponse
    {
        [$cursor, $limit] = $this->pagination($request);
        [$data, $meta] = $this->feed->logisticsLogs($this->orderId($order), $cursor, $limit);

        return $this->ok($request, $data, $meta);
    }

    public static function requestId(Request $request): string
    {
        if (! $request->attributes->has('finance_sync_request_id')) {
            $request->attributes->set('finance_sync_request_id', (string) Str::uuid());
        }

        return $request->attributes->get('finance_sync_request_id');
    }

    public static function renderException(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! $request->is('api/v1/finance-sync', 'api/v1/finance-sync/*')) {
            return null;
        }

        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
        $headers = $exception instanceof HttpExceptionInterface
            ? array_intersect_key($exception->getHeaders(), array_flip(['Retry-After', 'WWW-Authenticate', 'Allow'])) : [];
        $code = match ($status) {
            401 => 'UNAUTHORIZED',
            403 => 'HTTPS_REQUIRED',
            404 => 'NOT_FOUND',
            405 => 'METHOD_NOT_ALLOWED',
            422 => $exception->getMessage() === 'INVALID_CURSOR' ? 'INVALID_CURSOR' : 'INVALID_REQUEST',
            429 => 'RATE_LIMITED',
            503 => $exception->getMessage() === 'SYNC_NOT_READY' ? 'SYNC_NOT_READY' : 'SERVICE_UNAVAILABLE',
            default => 'INTERNAL_ERROR',
        };

        return self::response($request, $code, __("finance_sync.errors.$code"), null, [],
            $code === 'INTERNAL_ERROR' ? 500 : $status, $headers);
    }

    private function pagination(Request $request): array
    {
        $params = $request->query();
        abort_if(array_diff_key($params, array_flip(['cursor', 'limit'])) !== [], 422, 'INVALID_REQUEST');
        $cursor = $params['cursor'] ?? null;
        abort_if($cursor !== null && (! is_string($cursor) || $cursor === '' || strlen($cursor) > 512), 422, 'INVALID_CURSOR');

        $limit = $params['limit'] ?? config('finance_sync.page_size');
        abort_unless(is_scalar($limit) && preg_match('/^[1-9][0-9]{0,2}$/D', (string) $limit)
            && (int) $limit <= (int) config('finance_sync.max_page_size'), 422, 'INVALID_REQUEST');

        return [$cursor, (int) $limit];
    }

    private function orderId(string $order): int
    {
        abort_unless((string) (int) $order === $order, 404);

        return (int) $order;
    }

    private function ok(Request $request, array $data, array $meta = [], bool $single = false): JsonResponse
    {
        $request->attributes->set('finance_sync_count', $single ? 1 : count($data));

        return self::response($request, 'OK', null, $data, $meta);
    }

    private static function response(
        Request $request,
        string $code,
        ?string $message,
        ?array $data,
        array $meta,
        int $status = 200,
        array $headers = [],
    ): JsonResponse {
        return response()->json([
            'code' => $code,
            'message' => $message,
            'data' => $data,
            'meta' => ['request_id' => self::requestId($request)] + $meta,
        ], $status, $headers + ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
