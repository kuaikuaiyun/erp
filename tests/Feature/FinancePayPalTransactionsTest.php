<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FinancePayPalTransactionsTest extends TestCase
{
    public function test_stored_ledger_and_archived_events_are_read_without_network(): void
    {
        Http::preventStrayRequests();
        Storage::fake('local');
        $token = bin2hex(random_bytes(32));
        config(['database.connections.orders_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'admin.database.connection' => 'orders_test', 'finance_sync.enabled' => true,
            'finance_sync.token_sha256' => hash('sha256', $token), 'finance_sync.rate_store' => 'array']);
        $db = DB::connection('orders_test');
        $db->statement('CREATE TABLE logistics_paypal_accounts (id INTEGER PRIMARY KEY, environment, is_enabled, merchant_id)');
        $db->statement('CREATE TABLE logistics_paypal_imports (id INTEGER PRIMARY KEY, logistics_paypal_account_id INTEGER, environment, merchant_id, period_from, period_to, status, storage_path, payload_sha256)');
        $db->statement('CREATE TABLE payment_paypal_ledger_entries (id INTEGER PRIMARY KEY, logistics_paypal_account_id INTEGER, merchant_id, logistics_paypal_import_id INTEGER, transaction_id, event_code, event_at, raw_payload, updated_at)');
        $db->table('logistics_paypal_accounts')->insert(['id' => 2, 'environment' => 'live', 'is_enabled' => 1, 'merchant_id' => 'test']);
        $info = ['transaction_id' => 't1', 'transaction_initiation_date' => '2025-12-01T01:00:00Z',
            'transaction_amount' => ['currency_code' => 'USD', 'value' => '2.55']];
        $hold = ['transaction_info' => $info + ['transaction_event_code' => 'T1110']];
        $release = ['transaction_info' => $info + ['transaction_event_code' => 'T1111']];
        $path = 'paypal-imports/test/batch.json';
        $raw = json_encode(['source_responses' => ['transaction_search' => ['segments' => [
            ['responses' => [['transaction_details' => [$hold, $release, $hold]]]],
        ]]]]);
        Storage::disk('local')->put($path, $raw);
        $db->table('logistics_paypal_imports')->insert(['id' => 5, 'logistics_paypal_account_id' => 2,
            'environment' => 'live', 'merchant_id' => 'test', 'status' => 'success', 'storage_path' => $path,
            'payload_sha256' => hash('sha256', $raw), 'period_from' => '2025-12-01 00:00:00', 'period_to' => '2025-12-01 23:30:00']);
        $entry = ['logistics_paypal_account_id' => 2, 'merchant_id' => 'test', 'logistics_paypal_import_id' => 5,
            'transaction_id' => 't1', 'event_code' => 'T1111', 'event_at' => '2025-12-01 01:00:00', 'raw_payload' => json_encode($release)];
        $db->table('payment_paypal_ledger_entries')->insert($entry);
        $db->table('payment_paypal_ledger_entries')->insert(['logistics_paypal_account_id' => 3] + $entry);
        $db->table('payment_paypal_ledger_entries')->insert(['event_at' => '2025-11-30 23:59:59'] + $entry);
        $url = 'https://localhost/api/v1/finance-sync/paypal-accounts/2/transactions?start_date=2025-12-01T00:00:00Z&end_date=2025-12-02T00:00:00Z&page=1&page_size=50';
        $this->getJson($url)->assertUnauthorized();
        $this->withToken($token)->getJson($url.'&balance_affecting_records_only=N')->assertStatus(422);
        $this->getJson($url)->assertOk()->assertJsonPath('data.account_id', '2')
            ->assertJsonPath('data.source', 'erp_ledger')->assertJsonPath('data.report.total_items', 1)
            ->assertJsonPath('data.covered_until', '2025-12-01T23:30:00Z')
            ->assertJsonPath('data.report.transaction_details.0.transaction_info.transaction_event_code', 'T1111')
            ->assertJsonCount(1, 'data.additional_events')->assertJsonPath('data.unverified_disputes', 0)
            ->assertJsonPath('data.additional_events.0.transaction_info.transaction_event_code', 'T1110');
        Storage::disk('local')->delete($path);
        $this->getJson($url)->assertOk()->assertJsonPath('data.unverified_disputes', 1);
        $db->table('logistics_paypal_imports')->update(['status' => 'partial']);
        $this->getJson($url)->assertOk()->assertJsonPath('data.covered_until', null);
        $db->table('logistics_paypal_accounts')->update(['is_enabled' => 0]);
        $this->getJson($url)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_cross_import_hold_is_returned_once_even_when_release_is_on_another_page_or_date(): void
    {
        Http::preventStrayRequests();
        Storage::fake('local');
        $token = bin2hex(random_bytes(32));
        config(['database.connections.cross_batch' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'admin.database.connection' => 'cross_batch', 'finance_sync.enabled' => true,
            'finance_sync.token_sha256' => hash('sha256', $token), 'finance_sync.rate_store' => 'array']);
        $db = DB::connection('cross_batch');
        $db->statement('CREATE TABLE logistics_paypal_accounts (id INTEGER PRIMARY KEY, environment, is_enabled, merchant_id)');
        $db->statement('CREATE TABLE logistics_paypal_imports (id INTEGER PRIMARY KEY, logistics_paypal_account_id INTEGER, environment, merchant_id, period_from, period_to, status, storage_path, payload_sha256)');
        $db->statement('CREATE TABLE payment_paypal_ledger_entries (id INTEGER PRIMARY KEY, logistics_paypal_account_id INTEGER, merchant_id, logistics_paypal_import_id INTEGER, transaction_id, event_code, event_at, raw_payload, updated_at)');
        $db->table('logistics_paypal_accounts')->insert(['id' => 2, 'environment' => 'live', 'is_enabled' => 1, 'merchant_id' => 'test']);
        $event = static fn ($tx, $code, $date) => ['transaction_info' => ['transaction_id' => $tx,
            'transaction_event_code' => $code, 'transaction_initiation_date' => $date]];
        $hold = $event('t1', 'T1110', '2025-12-01T23:59:59Z');
        $release = $event('t1', 'T1111', '2025-12-02T00:00:00Z');
        $payment = $event('p1', 'T0006', '2025-12-01T01:00:00Z');
        $old = $hold;
        $old['transaction_info']['note'] = 'old';
        foreach ([1 => [$old], 2 => [$hold, $hold], 3 => [$release], 4 => [$old], 5 => [$old]] as $id => $details) {
            $path = "paypal-imports/test/$id.json";
            $raw = json_encode(['source_responses' => ['transaction_search' => ['segments' => [
                ['responses' => [['transaction_details' => $details]]],
            ]]]]);
            Storage::disk('local')->put($path, $raw);
            $day = $id === 3 ? '2025-12-02' : '2025-12-01';
            $db->table('logistics_paypal_imports')->insert(['id' => $id, 'logistics_paypal_account_id' => $id === 4 ? 3 : 2,
                'environment' => 'live', 'merchant_id' => $id === 5 ? 'other' : 'test', 'status' => 'success',
                'storage_path' => $path, 'payload_sha256' => hash('sha256', $raw),
                'period_from' => "$day 00:00:00", 'period_to' => "$day 23:59:59"]);
        }
        foreach ([$payment, $release] as $row) {
            $info = $row['transaction_info'];
            $db->table('payment_paypal_ledger_entries')->insert(['logistics_paypal_account_id' => 2,
                'merchant_id' => 'test', 'logistics_paypal_import_id' => 3, 'transaction_id' => $info['transaction_id'],
                'event_code' => $info['transaction_event_code'], 'raw_payload' => json_encode($row),
                'event_at' => gmdate('Y-m-d H:i:s', strtotime($info['transaction_initiation_date']))]);
        }
        $url = 'https://localhost/api/v1/finance-sync/paypal-accounts/2/transactions?start_date=2025-12-01T00:00:00Z&end_date=2025-12-02T00:00:00Z&page_size=1&page=';
        $this->withToken($token)->getJson($url.'1')->assertOk()->assertJsonPath('data.report.total_items', 2)
            ->assertJsonPath('data.additional_events', [$hold])->assertJsonPath('data.unverified_disputes', 0);
        $this->getJson($url.'2')->assertOk()->assertJsonPath('data.additional_events', [])
            ->assertJsonPath('data.report.transaction_details', [$release]);
        $firstDay = str_replace('2025-12-02T00:00:00Z', '2025-12-01T23:59:59Z', $url).'1';
        $this->getJson($firstDay)->assertOk()->assertJsonPath('data.additional_events', [$hold]);
        Storage::disk('local')->put('paypal-imports/test/2.json', 'corrupt');
        Storage::disk('local')->delete('paypal-imports/test/1.json');
        $this->getJson($url.'1')->assertOk()->assertJsonPath('data.additional_events', [])
            ->assertJsonPath('data.unverified_disputes', 1);
        Http::assertNothingSent();
    }
}
