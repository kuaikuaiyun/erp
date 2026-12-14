<?php

namespace App\Portals\AliExpress;

use App\Models\AliExpressProcurementAccount;
use App\Models\AliExpressProcurementApp;
use Illuminate\Http\Client\ConnectionException;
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
        $application = AliExpressProcurementApp::query()->find(AliExpressProcurementApp::CONFIGURATION_ID);
        $account ??= $this->account();
        if (!$application || blank($application->app_key) || blank($application->app_secret)) {
            throw ValidationException::withMessages(['supplier_url' => __('aliexpress.api.configuration_missing')]);
        }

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

        try {
            $response = Http::asForm()->acceptJson()->withoutRedirecting()
                ->connectTimeout(5)->timeout(15)->post(self::GATEWAY, $parameters);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['supplier_url' => __('aliexpress.api.unavailable')]);
        }

        $payload = $response->json(flags: JSON_BIGINT_AS_STRING);
        if (!$response->successful() || !is_array($payload)) {
            throw ValidationException::withMessages(['supplier_url' => __('aliexpress.api.unavailable')]);
        }

        return $payload;
    }
}
