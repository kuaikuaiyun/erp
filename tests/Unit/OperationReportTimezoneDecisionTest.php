<?php

namespace Tests\Unit;

use App\Models\OperationReport;
use App\Portals\Assistant\Http\Controllers\OperationReportDashboardController;
use ReflectionClass;
use Tests\TestCase;

class OperationReportTimezoneDecisionTest extends TestCase
{
    public function test_single_day_only_displays_the_current_operators_timezone(): void
    {
        $this->view('portals.assistant.partials.roi-statistics-timezone', [
            'operatorId' => 1, 'from' => '2026-12-18', 'to' => '2026-12-18', 'fallback' => '-04:00',
            'timezoneDecisions' => [
                '1|2026-12-17' => ['timezone' => '-03:00'],
                '1|2026-12-18' => ['timezone' => '+08:00'],
                '2|2026-12-18' => ['timezone' => '-05:00'],
            ],
        ])->assertSee('UTC+08:00')->assertDontSee('UTC-')->assertDontSee('按日查看');
    }

    public function test_multiple_days_group_contiguous_offsets_and_label_order_fallback(): void
    {
        $this->view('portals.assistant.partials.roi-statistics-timezone', [
            'operatorId' => 1, 'from' => '2026-12-16', 'to' => '2026-12-19', 'fallback' => '-08:00',
            'timezoneDecisions' => [
                '1|2026-12-16' => ['timezone' => '-08:00'],
                '1|2026-12-17' => ['timezone' => '-08:00'],
                '1|2026-12-18' => ['timezone' => '+00:00'],
                '1|2026-12-19' => ['timezone' => null, 'missing' => true],
            ],
        ])->assertSeeInOrder(['按日查看', '2026-12-16 至 2026-12-17', 'UTC-08:00',
            '2026-12-18', 'UTC+00:00', '2026-12-19', 'UTC-08:00（订单备用）']);
    }

    public function test_it_uses_the_highest_spend_accounts_timezone(): void
    {
        $decision = $this->decision([
            ['account_number' => 'low', 'actual_spend' => 20, 'timezone' => '+08:00'],
            ['account_number' => 'high', 'actual_spend' => 80, 'timezone' => '-08:00'],
        ]);

        $this->assertSame('-08:00', $decision['timezone']);
        $this->assertSame('high', $decision['account_number']);
        $this->assertFalse($decision['missing']);
    }

    public function test_it_does_not_fall_back_to_a_lower_spend_account_when_the_highest_is_missing_timezone(): void
    {
        $decision = $this->decision([
            ['account_number' => 'low', 'actual_spend' => 20, 'timezone' => '+08:00'],
            ['account_number' => 'high', 'actual_spend' => 80, 'timezone' => ''],
        ]);

        $this->assertNull($decision['timezone']);
        $this->assertSame('high', $decision['account_number']);
        $this->assertTrue($decision['missing']);
    }

    public function test_equal_spend_accounts_use_account_number_as_a_stable_tie_breaker(): void
    {
        $decision = $this->decision([
            ['account_number' => 'B-2', 'actual_spend' => 50, 'timezone' => '+08:00'],
            ['account_number' => 'A-1', 'actual_spend' => 50, 'timezone' => '-05:00'],
        ]);

        $this->assertSame('-05:00', $decision['timezone']);
        $this->assertSame('A-1', $decision['account_number']);
    }

    public function test_current_account_timezone_overrides_the_saved_report_snapshot(): void
    {
        $decision = $this->decision(
            [['account_number' => 'A-1', 'actual_spend' => 50, 'timezone' => '']],
            ['99|a-1' => '+08:00'],
            99,
        );

        $this->assertSame('+08:00', $decision['timezone']);
        $this->assertFalse($decision['missing']);
    }

    /** @param list<array<string, mixed>> $advertisingRows */
    private function decision(array $advertisingRows, array $accountTimezones = [], int $operatorUserId = 0): array
    {
        $report = new OperationReport(['advertising_rows' => $advertisingRows]);
        $reflection = new ReflectionClass(OperationReportDashboardController::class);
        $controller = $reflection->newInstanceWithoutConstructor();
        $method = $reflection->getMethod('advertisingTimezoneDecision');

        return $method->invoke($controller, $report, [
            '-08:00' => true,
            '-05:00' => true,
            '+08:00' => true,
        ], $accountTimezones, $operatorUserId);
    }
}
