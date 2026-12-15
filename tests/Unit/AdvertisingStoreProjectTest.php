<?php

namespace Tests\Unit;

use App\Models\FashionAdvertisingReport;
use App\Models\FashionAdSpendEntry;
use App\Models\OperationReport;
use App\Services\AdvertisingStoreProject;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdvertisingStoreProjectTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.database.connection' => 'project_test', 'database.connections.project_test' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        $db = DB::connection('project_test');
        $db->statement('CREATE TABLE assistant_domain_stores (
            id INTEGER PRIMARY KEY, owner_user_id INTEGER, domain TEXT, shop_name TEXT, project TEXT
        )');
        foreach (['shopify订阅', '单包服装项目', '单包百货项目', '爆款服装项目', '爆款百货项目',
                  null, '单包服装项目', ' 单包百货 ', '鲲鹏shopify项目'] as $i => $project) {
            $db->table('assistant_domain_stores')->insert([
                'id' => $i + 1, 'owner_user_id' => $i === 6 ? 12 : 11,
                'domain' => 'shop'.($i + 1).'.example', 'project' => $project,
            ]);
        }
    }

    public function test_dropdown_and_submission_agree_for_all_five_projects(): void
    {
        foreach (['shopify', 'fuzhuang', 'danbao-general', 'baokuan-fashion', 'baokuan-general'] as $i => $code) {
            $options = AdvertisingStoreProject::options(11, $code)->keyBy('id');
            $this->assertFalse($options->has(7));
            $this->assertNull($options[$i + 1]['project_error']);
            $rows = AdvertisingStoreProject::validateRows([
                ['assistant_domain_store_id' => (string) ($i + 1), 'store_domain' => 'forged.example'],
            ], 11, $code, 'ads');
            $this->assertSame('shop'.($i + 1).'.example', $rows[0]['store_domain']);
            foreach ([1, 2, 3, 4, 5, 6, 9] as $id) {
                if ($id === $i + 1) continue;
                try {
                    AdvertisingStoreProject::validateRows([['assistant_domain_store_id' => $id]], 11, $code, 'ads');
                    $this->fail('Unexpected match: '.$code.' / '.$id);
                } catch (ValidationException $e) {
                    $this->assertSame('第 1 条广告费：'.$options[$id]['project_error'], $e->errors()['ads.0.assistant_domain_store_id'][0]);
                }
            }
        }
        $this->assertNull(AdvertisingStoreProject::options(11, 'danbao-general')->firstWhere('id', 8)['project_error']);
    }

    public function test_mixed_rows_fail_with_project_detail_and_without_exposing_another_operators_store(): void
    {
        try {
            AdvertisingStoreProject::validateRows([
                1 => ['assistant_domain_store_id' => 2],
                4 => ['assistant_domain_store_id' => 3],
                5 => ['assistant_domain_store_id' => 7],
                6 => ['assistant_domain_store_id' => 6],
            ], 11, 'fuzhuang', 'advertising');
            $this->fail('Mixed rows should not be accepted');
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $this->assertCount(3, $errors);
            $this->assertStringContainsString('第 2 条广告费：店铺「shop3.example」属于单包百货项目，请改选单包服装项目的店铺', $errors['advertising.4.assistant_domain_store_id'][0]);
            $this->assertStringNotContainsString('shop7', $errors['advertising.5.assistant_domain_store_id'][0]);
            $this->assertStringContainsString('未设置项目', $errors['advertising.6.assistant_domain_store_id'][0]);
        }
    }

    public function test_shopify_review_rejects_an_old_cross_project_binding_even_when_the_id_is_omitted(): void
    {
        $old = collect([['assistant_domain_store_id' => 3, 'store_domain' => 'shop3.example']]);
        $corrected = AdvertisingStoreProject::validateRows(
            [['assistant_domain_store_id' => 1]], 11, 'shopify', 'ads', $old
        );
        $this->assertSame('shop1.example', $corrected[0]['store_domain']);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('请改选Shopify订阅项目的店铺');
        AdvertisingStoreProject::validateRows([[]], 11, 'shopify', 'ads', $old);
    }

    public function test_review_rechecks_previous_store_and_allows_correction_and_unbound_history(): void
    {
        $old = collect([20 => ['assistant_domain_store_id' => 2], 21 => ['store_domain' => 'shop2.example'], 22 => []]);
        $rows = AdvertisingStoreProject::validateRows([
            ['id' => 20, 'assistant_domain_store_id' => 2], ['id' => 21], ['id' => 22],
        ], 11, 'fuzhuang', 'entries', $old);
        $this->assertSame(2, $rows[1]['assistant_domain_store_id']);
        $this->assertNull($rows[2]['store_domain']);
        DB::connection('project_test')->table('assistant_domain_stores')->where('id', 2)->update(['project' => '单包百货项目']);
        $this->expectException(ValidationException::class);
        AdvertisingStoreProject::validateRows([['id' => 20]], 11, 'fuzhuang', 'entries', $old);
    }

    public function test_review_shows_actual_store_project_for_both_report_types_in_one_query(): void
    {
        $shopify = (new OperationReport)->forceFill(['id' => 21, 'operator_user_id' => 11, 'advertising_rows' => [
            ['assistant_domain_store_id' => 1, 'store_domain' => 'shop1.example'],
            ['assistant_domain_store_id' => 3, 'store_domain' => 'shop3.example'],
            ['assistant_domain_store_id' => 6],
            [],
        ]]);
        $fashion = (new FashionAdvertisingReport)->forceFill(['id' => 22, 'submitter_id' => 11, 'project_code' => 'fuzhuang']);
        $fashion->setRelation('adSpendEntries', collect([
            new FashionAdSpendEntry(['store_domain' => 'SHOP2.EXAMPLE']),
            new FashionAdSpendEntry(['assistant_domain_store_id' => 3, 'store_domain' => 'shop3.example']),
            new FashionAdSpendEntry(['store_domain' => 'shop7.example']),
        ]));
        $db = DB::connection('project_test');
        $db->enableQueryLog();
        $reviewStores = AdvertisingStoreProject::reviewDetails([$shopify, $fashion]);
        $this->assertCount(1, $db->getQueryLog());
        $this->assertSame('shopify订阅', $reviewStores[21][0]['project']);
        $this->assertNull($reviewStores[21][0]['warning']);
        $this->assertSame('项目不一致', $reviewStores[21][1]['warning']);
        $this->assertSame('未设置项目', $reviewStores[21][2]['warning']);
        $this->assertNull($reviewStores[21][3]['warning']);
        $this->assertSame('单包服装项目', $reviewStores[22][0]['project']);
        $this->assertSame('单包百货项目', $reviewStores[22][1]['project']);
        $this->assertSame('店铺待核对', $reviewStores[22][2]['warning']);

        $html = Blade::render(<<<'BLADE'
            @foreach($report->adSpendEntries as $entry)
                @include('portals.assistant.partials.advertising-review-store')
            @endforeach
            BLADE, ['report' => $fashion, 'reviewStores' => $reviewStores]);
        $this->assertStringContainsString('店铺项目：单包百货项目', $html);
        $this->assertStringContainsString('（项目不一致）', $html);
    }

    public function test_legacy_review_does_not_guess_when_an_owner_has_duplicate_domains(): void
    {
        DB::connection('project_test')->table('assistant_domain_stores')->insert([
            'id' => 10, 'owner_user_id' => 11, 'domain' => 'shop1.example', 'project' => '单包服装项目',
        ]);
        $report = (new OperationReport)->forceFill(['id' => 23, 'operator_user_id' => 11,
            'advertising_rows' => [['store_domain' => 'shop1.example']]]);
        $row = AdvertisingStoreProject::reviewDetails([$report])[23][0];
        $this->assertSame('店铺待核对', $row['warning']);
        $this->assertSame('', $row['project']);
    }
}
