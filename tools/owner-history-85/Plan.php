<?php

declare(strict_types=1);

namespace OwnerRepair;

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

    public static function build(array $state, int $group): array
    {
        $store = $state['store'];
        $id = $store['id'];
        $ops = $state['ops'];
        $old = $state['old'];
        self::validate($ops);
        $rows = $group <= 2 ? self::closeOverlaps($old, $group) : self::project($old, $ops, $id);
        self::validate($rows);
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
