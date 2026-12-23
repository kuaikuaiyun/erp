<?php

namespace Tests\Feature;

use Tests\TestCase;

class FinanceXeImportTest extends TestCase
{
    public function test_import_is_scoped_authenticated_and_repeatable(): void
    {
        $token = bin2hex(random_bytes(32));
        $old = bin2hex(random_bytes(32));
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'finance_sync.enabled' => true,
            'finance_sync.token_sha256' => hash('sha256', $old), 'finance_sync.rate_store' => 'array',
            'finance_sync.xe_import_token_sha256' => '',
        ]);
        (require database_path('migrations/2026_12_23_000001_create_finance_xe_usd_rates.php'))->up();
        $url = 'https://localhost/api/v1/finance-sync/xe-usd-rates/import';
        $row = [
            'day' => '2026-12-22', 'currency' => 'EUR', 'usd_rate' => '1.25', 'updated_by' => 1,
            'sample_count' => 1, 'samples' => '{"1797868800000":"1.25"}',
            'created_at' => null, 'updated_at' => '2026-12-23 01:02:03',
        ];
        $params = ['rows' => [$row]];
        $this->postJson($url, $params)->assertNotFound();
        config(['finance_sync.xe_import_token_sha256' => hash('sha256', $token)]);
        $this->withToken($old)->postJson($url, $params)->assertUnauthorized();
        $this->withToken($token)->postJson($url, ['day' => '2026-12-22'])->assertStatus(422);
        $this->postJson($url, ['rows' => [$row, $row]])->assertStatus(422);
        $this->postJson($url, ['rows' => [$row, ['currency' => 'JPY', 'samples' => '[]'] + $row]])->assertStatus(422);
        $this->assertDatabaseCount('finance_xe_usd_rates', 0);
        $this->postJson($url, $params)->assertOk()->assertJsonPath('data.processed', 1);
        $this->postJson($url, $params)->assertOk();
        $row['usd_rate'] = '1.35';
        $row['samples'] = '{"1797868800000":"1.35"}';
        $this->postJson($url, ['rows' => [$row]])->assertOk();
        $this->assertDatabaseCount('finance_xe_usd_rates', 1);
        $this->assertDatabaseHas('finance_xe_usd_rates', $row);
    }
}
