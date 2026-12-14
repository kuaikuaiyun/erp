<?php

namespace Tests\Feature;

use App\Models\LogisticsPayPalAccount;
use App\Models\LogisticsPayPalBalanceSnapshot;
use App\Portals\Payment\PaymentPayPalBalanceRefreshService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PaymentPayPalBalanceRefreshTest extends TestCase
{
    public function test_balance_refresh_still_uses_the_relay_settings_from_an_old_config_cache(): void
    {
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'admin.database.connection' => null,
            'app.key' => 'base64:'.base64_encode(str_repeat('x', 32)),
            'payment.paypal_relay' => null,
            'finance.relay' => [
                'ca_bundle' => 'original-ca.pem', 'timeout' => 20, 'max_response_bytes' => 4096, 'clock_skew' => 60,
            ],
        ]);
        Schema::create('logistics_paypal_accounts', function (Blueprint $table): void {
            $table->id();
            $table->boolean('is_enabled');
            $table->string('merchant_id');
            $table->string('relay_url');
            $table->string('relay_certificate_thumbprint_sha1');
            $table->string('relay_hmac_key_id');
            $table->text('relay_hmac_secret');
            $table->timestamps();
        });
        Schema::create('logistics_paypal_balance_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('logistics_paypal_account_id');
            $table->unsignedBigInteger('logistics_paypal_import_id')->nullable();
            $table->string('upload_id');
            $table->string('merchant_id');
            $table->string('currency_code');
            $table->decimal('total_balance', 20, 8);
            $table->decimal('available_balance', 20, 8);
            $table->decimal('withheld_balance', 20, 8);
            $table->dateTime('as_of_time')->nullable();
            $table->dateTime('last_refresh_time')->nullable();
            $table->text('raw_payload');
            $table->timestamps();
        });

        $secret = str_repeat('s', 32);
        $account = LogisticsPayPalAccount::query()->create([
            'merchant_id' => 'fixture', 'is_enabled' => true,
            'relay_url' => 'https://relay.test/relay/v1/paypal/read',
            'relay_certificate_thumbprint_sha1' => str_repeat('a', 40),
            'relay_hmac_key_id' => 'fixture-key', 'relay_hmac_secret' => base64_encode($secret),
        ]);
        $requestOptions = [];
        Http::preventStrayRequests();
        Http::fake([$account->relay_url => function ($request, array $options) use ($secret, &$requestOptions) {
            $requestOptions = $options;
            $timestamp = (int) $request->header('X-Relay-Timestamp')[0] + 10;
            $nonce = $request->header('X-Relay-Nonce')[0];
            $payload = json_encode(['balances' => [[
                'currency' => 'USD', 'total_balance' => ['value' => '12.34'],
                'available_balance' => ['value' => '11.34'], 'withheld_balance' => ['value' => '1.00'],
            ]]], JSON_THROW_ON_ERROR);
            $signature = hash_hmac('sha256', "200\n$timestamp\n$nonce\n".hash('sha256', $payload), $secret);

            return Http::response($payload, 200, [
                'X-Relay-Response-Timestamp' => (string) $timestamp,
                'X-Relay-Response-Signature' => $signature,
            ]);
        }]);

        app(PaymentPayPalBalanceRefreshService::class)->refresh($account);

        $snapshot = LogisticsPayPalBalanceSnapshot::query()->sole();
        self::assertSame('original-ca.pem', $requestOptions['verify']);
        self::assertSame(20, $requestOptions['timeout']);
        self::assertSame('USD', $snapshot->currency_code);
        self::assertSame('12.34000000', $snapshot->total_balance);
    }
}
