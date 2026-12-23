<?php

namespace Tests\Unit;

use OwnerRepair104\Plan;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once dirname(__DIR__, 2).'/tools/owner-history-104/Plan.php';

final class OwnerHistoryRepair104PlanTest extends TestCase
{
    private const A = '2026-01-01 00:00:00';
    private const B = '2026-01-02 00:00:00';
    private const C = '2026-01-03 00:00:00';
    private const D = '2026-01-04 00:00:00';

    private function row(int $id, ?int $owner, ?int $dept, string $from, ?string $to = null): array
    {
        return [
            'id' => $id, 'owner_user_id' => $owner, 'operation_department_id' => $dept,
            'owner_name_snapshot' => $owner ? "User $owner" : null,
            'operation_department_name_snapshot' => $dept ? "Department $dept" : null,
            'effective_from' => $from, 'effective_to' => $to, 'event' => 'assigned',
        ];
    }

    private function plan(int $id, array $old, array $ops, int $group = 6): array
    {
        [$user, $department] = Plan::identity(end($ops));
        $store = ['id' => $id, 'owner_user_id' => $user, 'owner_operation_department_id' => $department];

        return Plan::build(compact('store', 'old', 'ops'), $group);
    }

    public function test_department_merge_preserves_the_earliest_start_and_empty_baseline(): void
    {
        $old = [
            $this->row(1, null, null, self::A, self::B),
            $this->row(2, 5, 60, self::B, self::C),
            $this->row(3, 5, 24, self::C),
        ];
        $ops = [$this->row(10, 205, 71, self::A, self::B), $this->row(11, 5, 60, self::B)];
        $p = $this->plan(1987, $old, $ops, 5);
        self::assertSame([], $p['main']);
        self::assertSame([3], $p['retire']);
        self::assertSame([2 => ['effective_to' => null]], $p['updates']);
        self::assertSame($old[0], $p['rows'][0]);
        self::assertSame([5, 60], Plan::identity(Plan::at($p['rows'], self::C)));
    }

    public function test_1683_uses_handover_not_a_later_non_owner_edit(): void
    {
        $old = [$this->row(1, 68, 30, self::A, self::B), $this->row(2, 46, 30, self::B)];
        $handover = '2026-12-09 06:09:31';
        $ops = [
            $this->row(12, 68, 30, self::A, self::B),
            $this->row(13, 46, 30, self::B, $handover),
            $this->row(3337, 68, 30, $handover, '2026-12-10 00:00:00'),
            $this->row(3338, 68, 30, '2026-12-10 00:00:00'),
        ];
        $p = $this->plan(1683, $old, $ops);
        self::assertSame([], $p['main']);
        self::assertSame([], $p['retire']);
        self::assertCount(1, $p['insert']);
        self::assertSame([46, 30], Plan::identity(Plan::at($p['rows'], '2026-12-09 06:09:30')));
        self::assertSame([68, 30], Plan::identity(Plan::at($p['rows'], $handover)));
        self::assertSame($handover, $p['insert'][0]['effective_from']);
        self::assertNull($p['insert'][0]['effective_to']);

        $ops[2]['id'] = 3336;
        $this->expectException(RuntimeException::class);
        $this->plan(1683, $old, $ops);
    }

    public function test_short_misplaced_assignments_and_missing_previous_department(): void
    {
        foreach ([[242, 850, 690, 206, 32, 23, 17], [1381, 2027, 2326, 204, 205, 71, 54]] as $example) {
            [$shop, $badRow, $operation, $next, $prior, $dept, $seconds] = $example;
            $at = '2026-01-02 00:00:'.$seconds;
            $old = [
                $this->row(1, null, null, self::A, self::B),
                $this->row($badRow, $next, 71, self::B, $at),
                $this->row(3, $prior, $shop === 242 ? null : 71, $at),
            ];
            $ops = [
                $this->row(11, 205, 71, self::A, $at),
                $this->row(12, $prior, $dept, $at, self::D),
                $this->row($operation, $next, 71, self::D),
            ];
            $p = $this->plan($shop, $old, $ops);
            self::assertSame([$badRow], $p['retire']);
            self::assertSame([], $p['main']);
            self::assertSame($at, $p['rows'][0]['effective_to']);
            self::assertSame([$prior, $dept], Plan::identity(Plan::at($p['rows'], $at)));
            self::assertSame([$next, 71], Plan::identity(Plan::at($p['rows'], self::D)));
        }
    }

    public function test_matching_current_owner_does_not_override_an_earlier_disagreement(): void
    {
        $old = [$this->row(1, 1, 71, self::A, self::B), $this->row(2, 2, 71, self::B)];
        $ops = [
            $this->row(51, 99, 71, self::A, self::B),
            $this->row(54, 2, 71, self::B, self::C),
            $this->row(55, 3, 71, self::C),
        ];
        $this->expectException(RuntimeException::class);
        $this->plan(93, $old, $ops);
    }
}
