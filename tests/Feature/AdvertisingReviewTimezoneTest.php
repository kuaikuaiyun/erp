<?php

namespace Tests\Feature;

use App\Models\FashionAdvertisingReport;
use App\Portals\Assistant\Http\Controllers\FashionAdvertisingReviewController;
use App\Portals\Fashion\OperationProjectCatalog;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdvertisingReviewTimezoneTest extends TestCase
{
    public function test_review_uses_report_day_even_when_highest_spend_account_is_in_another_timezone(): void
    {
        config([
            'database.connections.review_tz' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'admin.database.connection' => 'review_tz',
            'cache.default' => 'array',
        ]);
        $db = DB::connection('review_tz');
        $db->statement('CREATE TABLE assistant_domain_stores (id INTEGER, owner_user_id INTEGER, site_builder TEXT, project TEXT)');
        $db->statement('CREATE TABLE fashion_logistics_orders (assistant_domain_store_id INTEGER, source_platform TEXT, paid_at_utc TEXT, total_amount REAL)');

        $controller = app(FashionAdvertisingReviewController::class);
        $load = new \ReflectionMethod($controller, 'loadPerformanceMetrics');
        foreach (array_keys(OperationProjectCatalog::all()) as $code) {
            $project = OperationProjectCatalog::get($code);
            $db->table('assistant_domain_stores')->delete();
            $db->table('fashion_logistics_orders')->delete();
            $db->table('assistant_domain_stores')->insert([
                'id' => 1, 'owner_user_id' => 9, 'site_builder' => 'shopline', 'project' => $project['store_projects'][0],
            ]);
            // The review query reads Beijing wall times. UTC-8 midnight is 16:00 in Beijing.
            foreach ([
                '2026-12-10 15:59:59' => 100,
                '2026-12-10 16:00:00' => 10,
                '2026-12-11 15:59:59' => 20,
                '2026-12-11 16:00:00' => 200,
            ] as $time => $amount) {
                $db->table('fashion_logistics_orders')->insert([
                    'assistant_domain_store_id' => 1, 'source_platform' => 'shopline',
                    'paid_at_utc' => $time, 'total_amount' => $amount,
                ]);
            }

            $report = (new FashionAdvertisingReport)->forceFill([
                'report_date' => '2026-12-10', 'submitter_id' => 9, 'total_ad_spend_usd' => 15,
            ])->setRelation('submitter', null)->setRelation('adSpendEntries', collect([
                (object) ['timezone' => '+08:00', 'actual_spend_usd' => 12],
                (object) ['timezone' => '-04:00', 'actual_spend_usd' => 3],
            ]));
            $load->invoke($controller, $report, $project);
            $this->assertSame('-08:00', $report->fashion_performance_timezone);
            $this->assertSame(2, $report->fashion_order_count);
            $this->assertSame(30.0, $report->fashion_revenue);
            $this->assertSame(2.0, $report->fashion_roi);
        }
    }
}
