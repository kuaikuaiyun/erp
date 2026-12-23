<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FinancePayPalBalancesTest extends TestCase
{
    public function test_only_latest_live_account_batch_is_returned(): void
    {
        $token = bin2hex(random_bytes(32));
        config(['database.connections.balance_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'admin.database.connection' => 'balance_test', 'finance_sync.enabled' => true,
            'finance_sync.token_sha256' => hash('sha256', $token), 'finance_sync.rate_store' => 'array']);
        $db = DB::connection('balance_test');
        $db->statement('CREATE TABLE logistics_paypal_accounts (id INTEGER PRIMARY KEY, environment, is_enabled, merchant_id)');
        $db->statement('CREATE TABLE logistics_paypal_balance_snapshots (id INTEGER PRIMARY KEY, logistics_paypal_account_id INTEGER, merchant_id, upload_id, as_of_time, currency_code, available_balance, withheld_balance, total_balance, raw_payload)');
        $db->table('logistics_paypal_accounts')->insert(['id' => 2, 'environment' => 'live', 'is_enabled' => 1, 'merchant_id' => 'test']);
        foreach (['JPY', 'USD', 'CAD'] as $currency) {
            $db->table('logistics_paypal_balance_snapshots')->insert([
                'logistics_paypal_account_id' => 2, 'merchant_id' => 'test', 'upload_id' => $currency === 'JPY' ? 'old' : 'new',
                'as_of_time' => '2026-12-22 04:00:00', 'currency_code' => $currency,
                'available_balance' => '2.01', 'withheld_balance' => '1', 'total_balance' => '3.01', 'raw_payload' => 'private',
            ]);
        }
        $url = 'https://localhost/api/v1/finance-sync/paypal-accounts/2/balances';
        $this->getJson($url)->assertUnauthorized();
        $this->withToken($token)->getJson($url)->assertOk()->assertJsonPath('data.account_id', '2')
            ->assertJsonCount(2, 'data.balances')->assertJsonPath('data.balances.0.total_balance.value', '3.01000000')
            ->assertDontSee('private')->assertDontSee('JPY');
        $db->table('logistics_paypal_accounts')->update(['is_enabled' => 0]);
        $this->getJson($url)->assertNotFound();
    }
}
