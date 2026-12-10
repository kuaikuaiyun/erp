<?php

namespace Tests\Unit;

use App\Portals\Assistant\Http\Controllers\OperationReportDashboardController;
use ReflectionClass;
use Tests\TestCase;

class OperationReportDashboardAggregationTest extends TestCase
{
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
