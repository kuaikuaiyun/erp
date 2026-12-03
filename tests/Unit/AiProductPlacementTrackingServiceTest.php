<?php

namespace Tests\Unit;

use App\Services\AiProductPlacementTrackingService;
use PHPUnit\Framework\TestCase;

class AiProductPlacementTrackingServiceTest extends TestCase
{
    public function test_totals_use_only_each_tracking_latest_cumulative_snapshot_and_weight_roi_by_spend(): void
    {
        $trackingA = (object) ['latestDataSnapshot' => (object) ['metrics' => collect([
            (object) ['currency' => 'usd', 'actual_spend' => '100.00', 'orders' => 5, 'roi' => '2.0000'],
        ])]];
        $trackingB = (object) ['latestDataSnapshot' => (object) ['metrics' => collect([
            (object) ['currency' => 'usd', 'actual_spend' => '300.00', 'orders' => 12, 'roi' => '4.0000'],
            (object) ['currency' => 'eur', 'actual_spend' => '50.00', 'orders' => 2, 'roi' => '1.5000'],
        ])]];

        $totals = (new AiProductPlacementTrackingService())->totals(collect([$trackingA, $trackingB]));

        self::assertSame(400.0, $totals['USD']['spend']);
        self::assertSame(17, $totals['USD']['orders']);
        self::assertSame(3.5, $totals['USD']['roi']);
        self::assertSame(50.0, $totals['EUR']['spend']);
        self::assertSame(1.5, $totals['EUR']['roi']);
    }
}
