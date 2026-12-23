<?php

namespace Tests\Unit;

use OwnerRepair\Plan;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once dirname(__DIR__, 2).'/tools/owner-history-85/Plan.php';

final class OwnerHistoryRepairPlanTest extends TestCase
{
    private const A = '2026-01-01 00:00:00';
    private const B = '2026-01-02 00:00:00';
    private const C = '2026-01-03 00:00:00';

    private function row(int $id, int $owner, string $start, ?string $end = null): array
    {
        return [
            'id' => $id, 'owner_user_id' => $owner, 'operation_department_id' => 71,
            'owner_name_snapshot' => "User $owner", 'operation_department_name_snapshot' => 'Team',
            'effective_from' => $start, 'effective_to' => $end, 'event' => 'assigned',
        ];
    }

    private function store(int $id, int $owner): array
    {
        return ['id' => $id, 'owner_user_id' => $owner, 'owner_operation_department_id' => 71];
    }

    public function test_close_and_deduplicate_keeps_the_existing_winner_at_every_boundary(): void
    {
        $old = [$this->row(1, 11, self::A), $this->row(2, 22, self::B), $this->row(3, 22, self::B)];
        $ops = [$this->row(4, 11, self::A, self::B), $this->row(5, 22, self::B)];
        $plan = Plan::build(['store' => $this->store(1, 22), 'old' => $old, 'ops' => $ops], 2);
        self::assertSame([1 => ['effective_to' => self::B]], $plan['updates']);
        self::assertSame([2], $plan['retire']);
        self::assertSame([], $plan['main']);
        foreach ([self::A, self::B, self::C] as $time) {
            self::assertSame(Plan::at($old, $time)['id'], Plan::at($plan['rows'], $time)['id']);
        }
    }

    public function test_closing_an_overlap_must_not_hide_a_return_to_the_former_owner(): void
    {
        $old = [$this->row(1, 11, self::A), $this->row(2, 22, self::B, self::C)];
        $this->expectException(RuntimeException::class);
        Plan::build(['store' => $this->store(1, 22), 'old' => $old, 'ops' => [$this->row(3, 22, self::A)]], 1);
    }

    public function test_only_the_approved_handover_is_inserted_and_non_owner_changes_are_ignored(): void
    {
        $old = [$this->row(1, 205, self::A), $this->row(2, 205, self::B)];
        $ops = [$this->row(3, 205, self::A, self::B), $this->row(4, 205, self::B, self::C), $this->row(5, 204, self::C)];
        $plan = Plan::build(['store' => $this->store(1581, 205), 'old' => $old, 'ops' => $ops], 4);
        self::assertSame(['owner_user_id' => 204], $plan['main']);
        self::assertSame([2], $plan['retire']);
        self::assertSame([self::A, self::C], array_column($plan['rows'], 'effective_from'));
        self::assertSame([204], array_column($plan['insert'], 'owner_user_id'));
        $this->expectException(RuntimeException::class);
        Plan::build(['store' => $this->store(12, 205), 'old' => $old, 'ops' => $ops], 4);
    }

    public function test_projection_refuses_non_contiguous_operations(): void
    {
        $ops = [$this->row(1, 11, self::A, self::B), $this->row(2, 11, self::C)];
        $this->expectException(RuntimeException::class);
        Plan::build(['store' => $this->store(12, 11), 'old' => [$this->row(3, 11, self::A)], 'ops' => $ops], 3);
    }
}
