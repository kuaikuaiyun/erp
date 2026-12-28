<?php

namespace App\Http\Middleware;

use App\Http\Controllers\OrderQueryController;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class AuthenticateOrderQuery
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('order_query.enabled')) abort(404);
        if ((app()->isProduction() || config('order_query.require_https')) && ! $request->isSecure()) abort(403, 'HTTPS_REQUIRED');
        if (! $this->hasValidToken($request->bearerToken())) abort(401, '', ['WWW-Authenticate' => 'Bearer']);
        $started = hrtime(true);
        $status = 500;
        try {
            $this->enforceRate();
            $response = $next($request);
            $status = $response->getStatusCode();
            return $response;
        } catch (HttpExceptionInterface $exception) {
            $status = $exception->getStatusCode();
            throw $exception;
        } finally {
            Log::info('order_query.request', [
                'route' => $request->route()?->getName(),
                'request_id' => OrderQueryController::requestId($request),
                'status' => $status,
                'count' => $request->attributes->get('order_query_count', 0),
                'duration_ms' => round((hrtime(true) - $started) / 1_000_000, 2),
            ]);
        }
    }

    private function hasValidToken(?string $token): bool
    {
        if ($token === null || ! preg_match('/^[A-Za-z0-9_\-]{43,128}$/D', $token)) return false;
        $configured = strtolower(trim((string) config('order_query.token_sha256')));
        return $configured !== '' && hash_equals($configured, hash('sha256', $token));
    }

    private function enforceRate(): void
    {
        $key = 'order-query:v1:client';
        $max = max(1, (int) config('order_query.requests_per_minute'));
        try {
            $store = Cache::store(config('order_query.rate_store'));
            $limiter = new RateLimiter($store);
            $lock = $store->lock($key.':lock', 5);
            $retry = 1;
            if ($lock->get()) {
                try {
                    $retry = $limiter->tooManyAttempts($key, $max) ? max(1, $limiter->availableIn($key)) : 0;
                    if ($retry === 0) $limiter->hit($key, 60);
                } finally { $lock->release(); }
            }
        } catch (Throwable $exception) {
            report($exception);
            abort(503, 'SERVICE_UNAVAILABLE', ['Retry-After' => '60']);
        }
        if ($retry > 0) abort(429, '', ['Retry-After' => (string) $retry]);
    }
}
