<?php

namespace App\Portals\Uppay;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class RiskExchangeController
{
    public function head(Request $request, RiskStore $store): JsonResponse
    {
        $this->authorizePush($request);

        return response()->json(['batches' => $store->batches()->pluck('source_id', 'period')]);
    }

    public function displayHead(Request $request, RiskStore $store, RiskOrderMonths $orders): JsonResponse
    {
        $this->authorizePush($request);

        $head = ['revisions' => $store->displaySnapshots()->pluck('revision', 'period')];
        if ($error = $orders->setupError()) {
            $head['order_error'] = $error;
        } else {
            $head['order_months'] = $orders->table()->pluck('revision', 'month');
            $head['order_gzip'] = function_exists('gzdecode');
        }

        return response()->json($head)->header('Cache-Control', 'private, no-store');
    }

    public function publishOrders(Request $request, RiskOrderMonths $orders): JsonResponse
    {
        $this->authorizePush($request);
        abort_if(strlen($request->getContent()) > 12000000, 413);
        // Preserve empty account and dimension strings, which the normal request middleware converts to null.
        $body = $request->getContent();
        if ($request->header('Content-Type') === 'application/gzip') {
            abort_unless(function_exists('gzdecode'), 415);
            $body = @gzdecode($body, 12000000);
            abort_unless(is_string($body), 422);
        }
        $data = json_decode($body, true);
        abort_unless(is_array($data), 422);

        return response()->json(['status' => $orders->publish($data)]);
    }

    public function publishDisplay(Request $request, RiskStore $store, string $period): JsonResponse
    {
        $this->authorizePush($request);
        abort_unless(in_array((int) $period, RiskStore::PERIODS, true), 404);
        abort_if(strlen($request->getContent()) > 12000000, 413);

        $data = RiskDisplay::validateUpload($request->only(['revision', 'accounts']));
        $accounts = $data['accounts'];
        if (($accounts[0]['account'] ?? '') !== '' || collect($accounts)->skip(1)->contains(fn ($account) => blank($account['account'] ?? null))) {
            throw ValidationException::withMessages(['accounts' => '第一项须为全部账户，其余项须提供账户编码。']);
        }

        return response()->json(['status' => $store->publishDisplay((int) $period, $data['revision'], $accounts)]);
    }

    public function publish(Request $request, RiskStore $store, string $period): JsonResponse
    {
        $this->authorizePush($request);
        abort_unless(in_array((int) $period, RiskStore::PERIODS, true), 404);
        abort_if(strlen($request->getContent()) > 3000000, 413);
        $decimal = ['required', 'string', 'regex:/^-?\d{1,12}(?:\.\d{1,12})?$/D'];
        $payload = $request->validate([
            'channel' => ['required', Rule::in(['ye'])],
            'source_id' => 'required|integer|min:1',
            'check_id' => 'sometimes|nullable|integer|min:1',
            'checked_at' => 'sometimes|nullable|date_format:Y-m-d H:i:s',
            'orders_from' => 'required|date_format:Y-m-d',
            'orders_to' => 'required|date_format:Y-m-d|after_or_equal:orders_from',
            'regions' => 'present|array|list|max:400',
            'regions.*' => 'required|string|max:96',
            'teams' => 'present|array|list',
            'teams.*' => 'required|string|max:128',
            'projects' => 'sometimes|array|list',
            'projects.*' => 'required|string|max:128',
            'domains' => 'sometimes|array|list',
            'domains.*' => 'required|string|max:253',
            'alerts' => 'present|array|list|max:5000',
            'alerts.*' => 'array:dimension,domain,owner,domains,project,currency,region,team,account,status,orders,settled,ratio,yellow_line,red_line,peers,median,trimmed_mean',
            'alerts.*.account' => 'sometimes|nullable|string|max:191',
            'alerts.*.dimension' => 'required|in:domain,owner,department,region',
            'alerts.*.owner' => 'present|nullable|string|max:128',
            'alerts.*.domains' => 'present|array|list|max:5000',
            'alerts.*.domains.*' => 'required|string|max:253',
            'alerts.*.peers' => 'required|integer|min:1|max:10000000',
            'alerts.*.median' => $decimal,
            'alerts.*.trimmed_mean' => ['present', 'nullable', 'string', $decimal[2]],
            'alerts.*.domain' => 'required|string|max:253',
            'alerts.*.project' => 'required|string|max:128',
            'alerts.*.currency' => 'required|string|max:12',
            'alerts.*.region' => 'present|nullable|string|max:96',
            'alerts.*.team' => 'present|nullable|string|max:128',
            'alerts.*.status' => 'required|in:red,yellow',
            'alerts.*.orders' => 'required|integer|min:1|max:100000000',
            'alerts.*.settled' => 'required|integer|min:0|max:100000000|lte:alerts.*.orders',
            'alerts.*.ratio' => $decimal,
            'alerts.*.yellow_line' => $decimal,
            'alerts.*.red_line' => $decimal,
        ]);
        $regions = array_fill_keys($payload['regions'], true);
        $teams = array_fill_keys($payload['teams'], true);
        foreach ($payload['alerts'] as $index => &$row) {
            $row['region'] = $row['region'] ?? '';
            $row['team'] = $row['team'] ?? '';
            if ($row['region'] !== '' && ! isset($regions[$row['region']])) {
                throw ValidationException::withMessages(['alerts.'.$index.'.region' => '预警地区须来自本批次地区目录。']);
            }
            if ($row['team'] !== '' && ! isset($teams[$row['team']])) {
                throw ValidationException::withMessages(['alerts.'.$index.'.team' => '预警团队须来自本批次团队目录。']);
            }
            $row['owner'] = $row['owner'] ?? '';
            $row['account'] = $row['account'] ?? '';
        }
        unset($row);

        $status = $store->publish((int) $period, $payload);
        return response()->json(['status' => $status], $status === 'conflict' ? 409 : 200);
    }

    private function authorizePush(Request $request): void
    {
        $digest = (string) config('uppay_risk.push_token_sha256');
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $digest), 404);
        abort_if(app()->isProduction() && ! $request->isSecure(), 403);
        $token = $request->bearerToken();
        abort_unless(is_string($token) && strlen($token) >= 32 && hash_equals($digest, hash('sha256', $token)), 401);
    }
}
