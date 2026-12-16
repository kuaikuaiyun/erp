<?php

namespace App\Portals\AliExpress;

use App\Models\AliExpressProcurementAccount;
use App\Models\AliExpressProcurementApp;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class DropshipApiClient
{
    private const GATEWAY = 'https://api-sg.aliexpress.com/sync';

    public function account(?int $id = null): AliExpressProcurementAccount
    {
        $account = AliExpressProcurementAccount::query()->where('is_enabled', true)->where('access_token', '<>', '')
            ->where(fn ($query) => $query->whereNull('access_token_expires_at')->orWhere('access_token_expires_at', '>', now()))
            ->when($id !== null, fn ($query) => $query->whereKey($id))
            ->orderBy('id')->first();
        if (!$account) {
            throw ValidationException::withMessages(['supplier_url' => __('aliexpress.api.configuration_missing')]);
        }

        return $account;
    }

    public function call(string $method, array $arguments, ?AliExpressProcurementAccount $account = null): array
    {
        $account ??= $this->account();
        $application = $this->application();
        $parameters = $this->signedParameters($method, $arguments, $account, $application);

        try {
            $response = Http::asForm()->acceptJson()->withoutRedirecting()
                ->connectTimeout(5)->timeout(15)->post(self::GATEWAY, $parameters);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['supplier_url' => __('aliexpress.api.unavailable')]);
        }

        $payload = $this->payload($response);
        if ($payload === null) {
            throw ValidationException::withMessages(['supplier_url' => __('aliexpress.api.unavailable')]);
        }

        return $payload;
    }

    public function callMany(string $method, array $argumentsByKey, AliExpressProcurementAccount $account): array
    {
        if ($argumentsByKey === []) {
            return [];
        }

        $application = $this->application();
        $responses = Http::pool(function (Pool $pool) use ($method, $argumentsByKey, $account, $application): void {
            foreach ($argumentsByKey as $key => $arguments) {
                $pool->as((string) $key)->asForm()->acceptJson()->withoutRedirecting()
                    ->connectTimeout(3)->timeout(5)->post(self::GATEWAY, $this->signedParameters($method, $arguments, $account, $application));
            }
        }, concurrency: 10);

        return array_map(fn ($response) => $response instanceof Response ? $this->payload($response) : null, $responses);
    }

    private function application(): AliExpressProcurementApp
    {
        $application = AliExpressProcurementApp::query()->find(AliExpressProcurementApp::CONFIGURATION_ID);
        if (!$application || blank($application->app_key) || blank($application->app_secret)) {
            throw ValidationException::withMessages(['supplier_url' => __('aliexpress.api.configuration_missing')]);
        }

        return $application;
    }

    private function signedParameters(string $method, array $arguments, AliExpressProcurementAccount $account, AliExpressProcurementApp $application): array
    {
        $parameters = [
            'app_key' => $application->app_key,
            'method' => $method,
            'timestamp' => (string) now()->getTimestampMs(),
            'sign_method' => 'sha256',
            'access_token' => $account->access_token,
        ] + $arguments;
        ksort($parameters, SORT_STRING);
        $message = '';
        foreach ($parameters as $name => $value) {
            $message .= $name.$value;
        }
        $parameters['sign'] = strtoupper(hash_hmac('sha256', $message, $application->app_secret));

        return $parameters;
    }

    private function payload(Response $response): ?array
    {
        $payload = $response->json(flags: JSON_BIGINT_AS_STRING);

        return $response->successful() && is_array($payload) ? $payload : null;
    }
}
