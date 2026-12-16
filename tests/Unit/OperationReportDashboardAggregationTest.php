<?php

namespace Tests\Unit;

use App\Portals\Assistant\Http\Controllers\OperationReportDashboardController;
use ReflectionClass;
use Tests\TestCase;

class OperationReportDashboardAggregationTest extends TestCase
{
    public function test_export_totals_count_each_group_once_and_explain_roi_revenue(): void
    {
        $controller = (new ReflectionClass(OperationReportDashboardController::class))->newInstanceWithoutConstructor();
        $totals = (new \ReflectionMethod($controller, 'totals'))->invoke($controller, [
            ['_report_id' => 'a', 'report_actual_ad_spend' => 1470.32, 'first_total_revenue' => 33.99],
            ['_report_id' => 'a', 'report_actual_ad_spend' => 1470.32, 'first_total_revenue' => 1725.53],
            ['_report_id' => 'b', 'report_actual_ad_spend' => 13869.10, 'first_total_revenue' => 15486.90],
            ['_report_id' => 'c', 'report_actual_ad_spend' => null, 'first_total_revenue' => 40.22],
            ['_report_id' => 'd', 'report_actual_ad_spend' => 0, 'renewal_orders' => 3, 'renewal_revenue' => 95.63],
        ]);
        self::assertEqualsWithDelta(15339.42, $totals['actual_ad_spend'], 0.001);
        self::assertEqualsWithDelta(17286.64, $totals['first_total_revenue'], 0.001);
        self::assertEqualsWithDelta(17246.42, $totals['first_roi_revenue'], 0.001);
        self::assertSame('1.12', number_format($totals['first_roi'], 2));
        self::assertSame(3.0, $totals['renewal_orders']);
        self::assertSame(95.63, $totals['renewal_revenue']);
    }

    public function test_advertising_only_operator_is_kept_in_range_rows(): void
    {
        $controller = (new ReflectionClass(OperationReportDashboardController::class))
            ->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod($controller, 'aggregateRangeRows');
        $method->setAccessible(true);

        $row = [
            '_report_id' => '12|2026-09-07',
            'operator_user_id' => 12,
            'date' => '2026-09-07',
            'operator_name' => '测试运营',
            'operation_department_name' => '订阅运营部',
            'operation_department_id' => 3,
            'team_position' => 'member',
            'shop_domain' => '—',
            'media_source' => 'Facebook',
            'hired_at' => null,
            'report_actual_ad_spend' => 16.78,
            'submission_status' => 'approved',
            'roi_timezone_missing' => false,
            'roi_timezone' => '-04:00',
            'roi_timezone_account' => null,
            'allocated_actual_ad_spend' => 16.78,
            'first_subscription_orders' => 0,
            'first_subscription_revenue' => 0.0,
            'first_normal_orders' => 0,
            'first_normal_revenue' => 0.0,
            'first_total_orders' => 0,
            'first_total_revenue' => 0.0,
            'first_purchase_cost' => 0.0,
            'first_shipping_cost' => 0.0,
            'first_return_fee' => 0.0,
            'renewal_orders' => 0,
            'renewal_revenue' => 0.0,
            'renewal_cost' => 0.0,
            'total_orders' => 0,
            'total_revenue' => 0.0,
        ];

        $result = $method->invoke($controller, [$row], '2026-09-07', '2026-09-13');

        self::assertCount(1, $result);
        self::assertSame('—', $result[0]['shop_domain']);
        self::assertSame(16.78, $result[0]['report_actual_ad_spend']);
        self::assertSame(16.78, $result[0]['allocated_actual_ad_spend']);
        self::assertSame(-16.78, $result[0]['first_profit']);
    }
}
