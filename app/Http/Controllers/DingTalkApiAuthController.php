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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DingTalkApiAuthController extends Controller
{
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
}
