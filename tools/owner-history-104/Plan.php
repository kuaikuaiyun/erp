<?php

declare(strict_types=1);

namespace OwnerRepair104;

use RuntimeException;

/** Values and intervals use database time (UTC); IDs are compared, not display names. */
final class Plan
{
    public const STORE = ['id', 'shop_name', 'domain', 'shop_status', 'owner_user_id', 'owner_operation_department_id', 'updated_at'];
    public const HISTORY = ['id', 'owner_user_id', 'operation_department_id', 'effective_from', 'effective_to',
        'owner_name_snapshot', 'operation_department_name_snapshot', 'event', 'created_at', 'updated_at'];
    public const OPERATIONS = [...self::HISTORY, 'revision'];
    public const OWNER = ['owner_user_id', 'operation_department_id', 'owner_name_snapshot', 'operation_department_name_snapshot'];
    public const EDIT = [...self::OWNER, 'effective_from', 'effective_to', 'event'];

    public static function fields(array $row, array $keys): array
    {
        $result = [];
        foreach ($keys as $field) {
            if (!array_key_exists($field, $row)) {
                throw new RuntimeException('schema');
            }
            $value = $row[$field];
            $result[$field] = $value !== null && ($field === 'id' || $field === 'revision' || str_ends_with($field, '_id'))
                ? (int) $value : $value;
        }
        return $result;
    }

    public static function sourceMismatch(array $state, array $scope): ?string
    {
        if (!$state['store'] || array_values($state['store']) !== $scope['store']) {
            return 'store';
        }
        foreach (['old' => self::HISTORY, 'ops' => self::OPERATIONS] as $key => $keys) {
            $values = array_map(fn ($r) => array_values(self::fields($r, $keys)), $state[$key]);
            if ($values !== $scope[$key]) {
                return $key;
            }
        }
        return null;
    }

    public static function identity(?array $row): array
    {
        return [$row['owner_user_id'] ?? null, $row['operation_department_id'] ?? null];
    }

    public static function at(array $rows, string $utc): ?array
    {
        for ($i = count($rows) - 1; $i >= 0; --$i) {
            $r = $rows[$i];
            if ($r['effective_from'] <= $utc && ($r['effective_to'] === null || $utc < $r['effective_to'])) {
                return $r;
            }
        }
        return null;
    }

    private static function validate(array $rows): void
    {
        if (!$rows || $rows[array_key_last($rows)]['effective_to'] !== null) {
            throw new RuntimeException('invalid');
        }
        foreach ($rows as $n => $row) {
            if (!$row['effective_from'] || ($row['effective_to'] !== null && $row['effective_to'] <= $row['effective_from'])
                || ($n && $rows[$n - 1]['effective_to'] !== $row['effective_from'])) {
                throw new RuntimeException('invalid');
            }
        }
    }

    /** Keep the row already selected by the V1 latest-start / highest-ID read rule. */
    private static function closeOverlaps(array $old, int $group): array
    {
        $starts = [];
        foreach ($old as $row) {
            $t = $row['effective_from'];
            if (isset($starts[$t]) && ($group !== 2 || self::identity($row) !== self::identity($starts[$t]))) {
                throw new RuntimeException('invalid');
            }
            $starts[$t] = $row;
        }
        $rows = array_values($starts);
        foreach ($rows as $n => $row) {
            $rows[$n]['effective_to'] = $rows[$n + 1]['effective_from'] ?? null;
        }
        // Check every possible change of winner, including a closed interval ending.
        foreach ($old as $row) {
            foreach ([$row['effective_from'], $row['effective_to']] as $time) {
                if ($time !== null && self::at($old, $time)['id'] !== self::at($rows, $time)['id']) {
                    throw new RuntimeException('invalid');
                }
            }
        }
        return $rows;
    }

    /** Project only changes of account or department. Never copy domain/team/project boundaries. */
    private static function project(array $old, array $ops, int $storeId): array
    {
        $rows = [];
        foreach ($ops as $op) {
            $last = array_key_last($rows);
            if ($last !== null && self::identity($rows[$last]) === self::identity($op)) {
                $rows[$last]['effective_to'] = $op['effective_to'];
                continue;
            }
            $found = null;
            foreach ($old as $n => $r) {
                if (self::identity($r) !== self::identity($op)) {
                    continue;
                }
                if ($r['effective_from'] === $op['effective_from'] || in_array($storeId, [1678, 1891], true)) {
                    $found = $n;
                }
            }
            if ($found === null) {
                if ($storeId !== 1581 || self::identity($op) !== [204, 71]) {
                    throw new RuntimeException('invalid');
                }
                $row = ['id' => null, 'assistant_domain_store_id' => $storeId, 'actor_id' => null, 'event' => 'transferred'];
            } else {
                $row = $old[$found];
                unset($old[$found]);
            }
            if (in_array($storeId, [1678, 1891], true)) {
                $row['event'] = $rows ? 'transferred' : 'assigned';
            }
            $rows[] = array_replace($row, self::fields($op, [...self::OWNER, 'effective_from', 'effective_to']));
        }
        return $rows;
    }

    /** In these 14 cases the earlier row already has the correct department.
     *  Extend it across the duplicate tail without moving any owner's start. */
    private static function restoreDepartment(array $old, array $ops): array
    {
        self::validate($old);
        $tail = array_pop($old);
        $keep = array_key_last($old);
        if ($keep === null || $old[$keep]['owner_user_id'] !== $tail['owner_user_id']
            || $old[$keep]['operation_department_id'] === $tail['operation_department_id']
            || self::identity($old[$keep]) !== self::identity($ops[array_key_last($ops)])) {
            throw new RuntimeException('invalid');
        }
        $old[$keep]['effective_to'] = null;
        return $old;
    }

    /** Only the confirmed final handover is missing. The last operation may
     *  instead be a domain, region or project edit that happened much later. */
    private static function restoreHandover(array $old, array $ops, int $id): array
    {
        self::validate($old);
        $tail = array_key_last($ops);
        while ($tail > 0 && self::identity($ops[$tail - 1]) === self::identity($ops[$tail])) {
            --$tail;
        }
        $op = $ops[$tail];
        // Pin the approved boundary by operation ID, in addition to the export checksum.
        $approved = [93 => 55, 242 => 690, 322 => 1052, 1381 => 2326, 1683 => 3337];
        if (!$tail || ($approved[$id] ?? null) !== $op['id']) {
            throw new RuntimeException('invalid');
        }

        // These two misplaced sections are respectively 17s and 54s long.
        // Preserve the original empty baseline, which represents the reserve owner.
        if ($id === 242 || $id === 1381) {
            if (count($old) !== 3 || $old[1]['id'] !== ($id === 242 ? 850 : 2027)
                || self::identity($old[0]) !== [null, null]) {
                throw new RuntimeException('invalid');
            }
            $old[0]['effective_to'] = $old[2]['effective_from'];
            array_splice($old, 1, 1);
        }
        $last = array_key_last($old);
        $prior = $ops[$tail - 1];
        if ($id === 242) {
            $old[$last]['operation_department_id'] = $prior['operation_department_id'];
            $old[$last]['operation_department_name_snapshot'] = $prior['operation_department_name_snapshot'];
        }
        if (self::identity($prior) !== self::identity($old[$last])
            || $old[$last]['effective_from'] >= $op['effective_from']) {
            throw new RuntimeException('invalid');
        }
        $old[$last]['effective_to'] = $op['effective_from'];
        $old[] = self::fields($op, self::OWNER) + [
            'id' => null, 'assistant_domain_store_id' => $id, 'actor_id' => null,
            'event' => 'transferred', 'effective_from' => $op['effective_from'], 'effective_to' => null,
        ];
        return $old;
    }

    /** Compare both timelines at every boundary. Legacy unassigned periods
     *  equal reserve for comparison only. An absent interval is never reserve. */
    private static function checkTimeline(array $rows, array $ops): void
    {
        $times = array_unique([...array_column($rows, 'effective_from'), ...array_column($ops, 'effective_from')]);
        foreach ($times as $time) {
            $legacy = self::at($rows, $time);
            $operation = self::at($ops, $time);
            if (!$legacy || !$operation) {
                throw new RuntimeException('invalid');
            }
            $actual = self::identity($legacy);
            if (($actual === [null, null] ? [205, 71] : $actual) !== self::identity($operation)) {
                throw new RuntimeException('invalid');
            }
        }
    }

    public static function build(array $state, int $group): array
    {
        $store = $state['store'];
        $id = $store['id'];
        $ops = $state['ops'];
        $old = $state['old'];
        self::validate($ops);
        $rows = match ($group) {
            1, 2 => self::closeOverlaps($old, $group),
            3, 4 => self::project($old, $ops, $id),
            5 => self::restoreDepartment($old, $ops),
            6 => self::restoreHandover($old, $ops, $id),
            default => throw new RuntimeException('invalid'),
        };
        self::validate($rows);
        self::checkTimeline($rows, $ops);
        $last = $rows[array_key_last($rows)];
        $current = [$store['owner_user_id'], $store['owner_operation_department_id']];
        $expected = [1567 => [35, 24], 1754 => [15, 23], 1581 => [204, 71]][$id] ?? $current;
        if (self::identity($last) !== $expected || self::identity($ops[array_key_last($ops)]) !== $expected) {
            throw new RuntimeException('invalid');
        }
        $main = array_diff_assoc(['owner_user_id' => $expected[0], 'owner_operation_department_id' => $expected[1]], $store);
        $updates = $insert = [];
        $unused = array_column($old, null, 'id');
        foreach ($rows as $r) {
            if ($r['id'] === null) {
                $insert[] = $r;
                continue;
            }
            $change = array_diff_assoc(self::fields($r, self::EDIT), self::fields($unused[$r['id']], self::EDIT));
            if ($change) {
                $updates[$r['id']] = $change;
            }
            unset($unused[$r['id']]);
        }
        return ['rows' => $rows, 'updates' => $updates, 'retire' => array_keys($unused), 'insert' => $insert, 'main' => $main];
    }
}
