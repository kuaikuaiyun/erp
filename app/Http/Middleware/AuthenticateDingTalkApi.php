<?php

namespace App\Http\Middleware;

use App\Models\DingTalkApiToken;
use App\Services\DingTalk\BindingService;
use App\Services\DingTalk\CompanyService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateDingTalkApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $plainToken = $request->bearerToken();
        if (!is_string($plainToken) || !preg_match('/\A[A-Za-z0-9]{64}\z/', $plainToken)) {
            return $this->unauthorized();
        }

        $token = DingTalkApiToken::query()->with(['company', 'identity', 'binding', 'account'])
            ->where('token_hash', hash('sha256', $plainToken))->first();
        if (!$token || $token->revoked_at || !$token->expires_at || $token->expires_at->isPast()
            || !$token->company || !$token->identity || !$token->binding || !$token->account) {
            return $this->unauthorized();
        }

        try {
            app(CompanyService::class)->assertVersion($token->company, (int) $token->company_version);
        } catch (\Throwable) {
            return $this->unauthorized();
        }

        $identity = $token->identity;
        $binding = $token->binding;
        $account = $token->account;
        if (!$identity->active || !$binding->active
            || (int) $identity->version !== (int) $token->identity_version
            || (int) $binding->version !== (int) $token->binding_version
            || (int) $binding->identity_id !== (int) $identity->id
            || (int) $binding->account_id !== (int) $account->id
            || !hash_equals((string) $token->company->corp_id, (string) $identity->corp_id)
            || !app(BindingService::class)->eligibleAccount($account)) {
            return $this->unauthorized();
        }

        $request->attributes->set('dingtalk.api_token', $token);
        $request->attributes->set('dingtalk.identity', $identity);
        $request->attributes->set('dingtalk.account_id', (int) $account->id);
        $request->attributes->set('erp.auth_mode', 'dingtalk_api');
        $request->setUserResolver(static fn () => $account);
        if (!$token->last_used_at || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        return $response;
    }

    private function unauthorized(): Response
    {
        return response()->json(['message' => '钉钉 API 登录已失效或无权限'], 401)
            ->header('WWW-Authenticate', 'Bearer');
    }
}
