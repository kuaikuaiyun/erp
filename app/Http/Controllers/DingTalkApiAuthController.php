<?php

namespace App\Http\Controllers;

use App\Models\DingTalkApiToken;
use App\Models\DingTalkIdentity;
use App\Services\DingTalk\AuditService;
use App\Services\DingTalk\BindingService;
use App\Services\DingTalk\Client;
use App\Services\DingTalk\CompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DingTalkApiAuthController extends Controller
{
    private const OAUTH_STATE_TTL = 300;

    public function authorize(Request $request, Client $client): JsonResponse
    {
        $data = $request->validate(['company_id' => ['nullable', 'integer', 'min:1']]);
        $company = $this->company($data['company_id'] ?? null);
        $client->forCompany($company)->assertConfigured();
        $state = Str::random(64);
        Cache::put($this->oauthStateKey($state), [
            'company_id' => (int) $company->id,
            'created_at' => now()->timestamp,
        ], self::OAUTH_STATE_TTL);
        $callback = route('dingtalk-api.oauth.callback');
        $url = 'https://login.dingtalk.com/oauth2/auth?'.http_build_query([
            'redirect_uri' => $callback, 'response_type' => 'code', 'client_id' => $company->app_key,
            'scope' => 'openid corpid', 'state' => $state, 'prompt' => 'consent', 'corpId' => $company->corp_id,
        ], '', '&', PHP_QUERY_RFC3986);

        return response()->json([
            'authorize_url' => $url,
            'callback_url' => $callback,
            'company_id' => (int) $company->id,
            'expires_in' => self::OAUTH_STATE_TTL,
        ])->header('Cache-Control', 'no-store');
    }

    public function callback(Request $request): JsonResponse
    {
        $state = $request->query('state');
        $code = $request->query('authCode', $request->query('code'));
        if (!is_string($state) || !preg_match('/\A[A-Za-z0-9]{64}\z/', $state)
            || !is_string($code) || $code === '' || strlen($code) > 2048) {
            throw new HttpException(401, '钉钉授权回调参数无效或已过期');
        }
        $payload = Cache::pull($this->oauthStateKey($state));
        if (!is_array($payload) || (int) ($payload['company_id'] ?? 0) <= 0) {
            throw new HttpException(401, '钉钉授权状态无效或已过期');
        }
        return response()->json([
            'message' => '授权成功，请使用 code 换取用户 access_token',
            'code' => $code,
            'company_id' => (int) $payload['company_id'],
            'exchange_url' => route('dingtalk-api.oauth.exchange'),
        ])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function exchange(Request $request, Client $client): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer', 'min:1'],
            'code' => ['required', 'string', 'max:2048'],
        ]);
        $company = $this->company($data['company_id']);
        $dingToken = $client->forCompany($company)->exchangeUserAccessToken($data['code']);
        $unionId = $client->forCompany($company)->unionIdByUserAccessToken($dingToken['access_token']);
        $member = $client->forCompany($company)->memberByUnionId($unionId);
        if (!$member) {
            throw new HttpException(403, '授权用户不属于当前企业');
        }
        return response()->json([
            'company_id' => (int) $company->id,
            'user_id' => $member['user_id'],
            'union_id' => $unionId,
            'access_token' => $dingToken['access_token'],
            'expires_in' => $dingToken['expires_in'],
        ])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function login(Request $request, Client $client, BindingService $bindings, AuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'string', 'max:128'],
            'access_token' => ['required', 'string', 'max:2048'],
            'company_id' => ['nullable', 'integer', 'min:1'],
            'account_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $company = $this->company($data['company_id'] ?? null);
        $unionId = $client->forCompany($company)->unionIdByUserAccessToken($data['access_token']);
        $member = $client->forCompany($company)->memberByUnionId($unionId);
        if (!$member || !hash_equals((string) $member['user_id'], (string) $data['user_id'])) {
            $audit->record('api_login.denied', null, null, ['reason' => 'not_member']);
            throw new HttpException(403, '钉钉 userid 与 access_token 不匹配，或用户不属于当前企业');
        }
        $identity = DingTalkIdentity::query()->where('corp_id', $company->corp_id)
            ->where('user_id', $member['user_id'])->first();
        if (!$identity || !$identity->active || !hash_equals((string) $identity->union_id, $unionId)) {
            $audit->record('api_login.denied', $identity, null, ['reason' => 'not_bound']);
            throw new HttpException(403, '钉钉账号未绑定系统用户');
        }
        $choices = $identity->bindings()->where('active', true)->with('account')->orderBy('account_id')->get()
            ->filter(fn ($binding) => $binding->account && $bindings->eligibleAccount($binding->account))->values();
        if ($choices->isEmpty()) {
            $audit->record('api_login.denied', $identity, null, ['reason' => 'no_account']);
            throw new HttpException(403, '没有可用的系统用户绑定');
        }
        $accountId = isset($data['account_id']) ? (int) $data['account_id'] : null;
        $binding = $accountId ? $choices->firstWhere('account_id', $accountId) : ($choices->count() === 1 ? $choices->first() : null);
        if (!$binding) {
            return response()->json([
                'message' => '该钉钉账号绑定了多个系统用户，请指定 account_id',
                'accounts' => $choices->map(fn ($item) => ['id' => (int) $item->account_id, 'name' => $item->account->name])->values(),
            ], 409);
        }

        [$plainToken, $token] = DB::transaction(function () use ($company, $identity, $binding): array {
            $plain = Str::random(64);
            $token = DingTalkApiToken::query()->create([
                'token_hash' => hash('sha256', $plain), 'company_id' => $company->id,
                'identity_id' => $identity->id, 'binding_id' => $binding->id, 'account_id' => $binding->account_id,
                'company_version' => $company->version, 'identity_version' => $identity->version,
                'binding_version' => $binding->version,
                'expires_at' => now()->addMinutes((int) config('dingtalk.api_token_minutes', 480)),
            ]);
            return [$plain, $token];
        });
        $audit->record('api_login.succeeded', $identity, (int) $binding->account_id, ['token_id' => $token->id]);
        return response()->json([
            'token_type' => 'Bearer', 'access_token' => $plainToken, 'expires_at' => $token->expires_at?->toISOString(),
            'user' => ['id' => (int) $binding->account->id, 'name' => $binding->account->name, 'ding_talk_name' => $identity->name],
        ])->header('Cache-Control', 'no-store');
    }

    public function me(Request $request): JsonResponse
    {
        $account = $request->user();
        $identity = $request->attributes->get('dingtalk.identity');
        return response()->json([
            'user' => ['id' => (int) $account->id, 'name' => $account->name, 'is_administrator' => $account->isAdministrator()],
            'dingtalk' => ['corp_id' => $identity->corp_id, 'user_id' => $identity->user_id, 'name' => $identity->name],
            'permissions' => $account->allPermissions()->pluck('slug')->values(),
        ])->header('Cache-Control', 'no-store');
    }

    private function company(mixed $id)
    {
        $service = app(CompanyService::class);
        if ($id !== null) {
            return $service->enabled((int) $id);
        }
        $options = $service->options();
        if ($options->count() !== 1) {
            throw new HttpException(422, '请传入 company_id');
        }
        return $service->enabled((int) $options->first()->id);
    }

    private function oauthStateKey(string $state): string
    {
        return 'dingtalk:api-oauth:state:'.hash('sha256', $state);
    }
}
