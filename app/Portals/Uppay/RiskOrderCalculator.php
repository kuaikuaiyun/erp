<?php

namespace App\Portals\Uppay;

/** Rebuild the four risk dimensions from daily inputs, applying fees before combining months. */
final class RiskOrderCalculator
{
    private const MIN_ORDERS = 20;
    private const SCALE = 18;

    public function calculate(iterable $months, string $account, string $from, string $to, array $owners): array
    {
        $groups = [];
        foreach ($months as $inputs) {
            $this->addMonth($groups, $inputs, $account, $from, $to);
        }
        $rows = $references = [];
        ksort($groups);
        foreach ($groups as $group) {
            $values = [];
            foreach ($group['domain'] ?? [] as $item) {
                $ratio = $this->metrics($item)['ratio'];
                if ($group['project'] !== '未分类' && $group['currency'] !== '' && $item['orders'] >= self::MIN_ORDERS
                    && $item['settled'] >= $item['orders'] && $ratio !== null) $values[] = $ratio;
            }
            $stats = $this->statistics($values) + ['project' => $group['project'], 'currency' => $group['currency']];
            foreach (['domain', 'owner', 'department', 'region'] as $dimension) {
                if (empty($group[$dimension])) continue;
                $reference = ['dimension' => $dimension] + $stats;
                $references[] = $reference;
                ksort($group[$dimension], SORT_STRING);
                foreach ($group[$dimension] as $subject => $item) {
                    $metrics = $this->metrics($item);
                    $links = array_values($item['links']);
                    if ($dimension === 'owner') {
                        foreach ($links as &$link) {
                            if ($link['domain'] === '') continue;
                            $link['owner'] = $owners[$link['domain']] ?? '';
                            $detail = $group['owner_domain'][serialize([(string) $subject, $link['domain']])] ?? null;
                            if ($detail) $link['metrics'] = $this->metrics($detail);
                        }
                        unset($link);
                    }
                    $rows[] = $reference + $metrics + [
                        'domain' => (string) $subject, 'links' => $links, 'group_current_owners' => $dimension === 'owner',
                        'owner' => match ($dimension) {
                            'owner' => (string) $subject, 'domain' => $item['owner'] ?? '', default => '',
                        },
                        'status' => $this->status($metrics, $stats),
                    ];
                }
            }
        }

        return compact('rows', 'references');
    }

    private function addMonth(array &$groups, array $inputs, string $account, string $from, string $to): void
    {
        $monthly = $pools = $estimates = [];
        $last = '';
        foreach ($inputs['pools'] as $pool) {
            $pools[serialize([$pool['project'], $pool['currency']])][] = $pool;
        }
        foreach ($inputs['orders'] as $row) {
            if ($row['day'] < $from || $row['day'] > $to || ($account !== '' && $row['account'] !== $account)) continue;
            $last = max($last, $row['day']);
            $currency = $row['currency'];
            if ($row['estimate'] !== null) $estimates[$currency] = true;
            $key = serialize([$row['project'], $currency]);
            $subjects = $row['link'];
            $link = ['domain' => $subjects['domain'], 'owner' => $subjects['owner'] ?? '',
                'team' => $subjects['department'] ?? '', 'region' => $subjects['region'] ?? ''];
            if ($link['owner'] !== '' && $link['domain'] !== '') {
                $subjects['owner_domain'] = serialize([$link['owner'], $link['domain']]);
            }
            foreach ($subjects as $dimension => $subject) {
                if (in_array($subject, ['', '合计', '未匹配域名', '未匹配', '未分配', '未分组'], true)) continue;
                $groups[$key] ??= ['currency' => $currency, 'project' => $row['project']];
                $item = &$groups[$key][$dimension][$subject];
                $item ??= ['orders' => 0, 'settled' => 0, 'estimate' => '0', 'loss' => '0', 'missing' => false];
                $item['orders'] += $row['orders'];
                $item['settled'] += $row['settled'];
                if ($dimension !== 'owner_domain') $item['links'][serialize($link)] = $link;
                if ($link['owner'] !== '' && $row['last'] > ($item['last'] ?? '')) {
                    $item['owner'] = $link['owner'];
                    $item['last'] = $row['last'];
                }
                $part = &$monthly[$key][$dimension][$subject];
                $part ??= ['settlement' => '0', 'cost' => '0', 'logistics' => '0', 'platform' => '0', 'subject' => '0',
                    'cny' => $row['cny'], 'estimate' => null, 'teams' => [], 'orders' => 0];
                $part['orders'] += $row['orders'];
                foreach (['cost', 'settlement', 'subject'] as $field) $part[$field] = bcadd($part[$field], $row[$field], 12);
                // Unknown platform or logistics costs invalidate that column for the entire monthly group.
                foreach (['platform', 'logistics'] as $field) {
                    $part[$field] = $part[$field] === null || ! isset($row[$field]) ? null : bcadd($part[$field], $row[$field], 12);
                }
                if ($row['estimate'] !== null) $part['estimate'] = bcadd($part['estimate'] ?? '0', $row['estimate'], 8);
                $team = $row['fee_team'];
                if ($team !== '') $part['teams'][$team] = bcadd($part['teams'][$team] ?? '0', $row['settlement'], 8);
                unset($part, $item);
            }
        }

        foreach ($monthly as $key => $dimensions) {
            $currency = $groups[$key]['currency'];
            $rate = $currency === 'USD' ? '1' : (isset($estimates[$currency]) ? ($inputs['rates'][$currency][$last] ?? null) : null);
            foreach ($dimensions as $dimension => $subjects) {
                foreach ($subjects as $subject => $part) {
                    $item = &$groups[$key][$dimension][$subject];
                    $loss = bcadd($part['cost'], $this->subjectFee($part, $pools[$key] ?? []), 12);
                    $loss = bcadd($loss, $part['platform'] ?? '0', 12);
                    if ($part['logistics'] !== null && $part['cny'] !== null && bccomp($part['cny'], '0', 12) > 0) {
                        $loss = bcadd($loss, bcdiv($part['logistics'], $part['cny'], 12), 12);
                    }
                    if (($part['orders'] > 0 && $part['estimate'] === null) || ($rate === null && bccomp($loss, '0', 12) !== 0)) {
                        $item['missing'] = true;
                    }
                    $item['loss'] = bcadd($item['loss'], bcmul($loss, $rate ?? '0', 12), self::SCALE);
                    $item['estimate'] = bcadd($item['estimate'], $part['estimate'] ?? '0', self::SCALE);
                    unset($item);
                }
            }
        }
    }

    private function subjectFee(array $part, array $pools): string
    {
        $general = false;
        $fee = null;
        foreach ($pools as $pool) {
            $general = $general || $pool['teams'] === null;
            if (bccomp($pool['basis'], '0', 8) <= 0) continue;
            $amount = $pool['teams'] === null ? bcadd($part['settlement'], '0', 8) : '0';
            foreach ($pool['teams'] ?? [] as $team) $amount = bcadd($amount, $part['teams'][$team] ?? '0', 8);
            if (bccomp($amount, '0', 8) === 0) continue;
            $share = bcdiv(bcmul($amount, $pool['amount'], 12), $pool['basis'], 12);
            if ($pool['teams'] === null) $share = bcadd($share, bccomp($share, '0', 12) < 0 ? '-0.005' : '0.005', 2);
            $fee = bcadd($fee ?? '0', $share, 12);
        }

        return $fee ?? ($general ? '0' : $part['subject']);
    }

    private function metrics(array $item): array
    {
        return ['orders' => $item['orders'], 'settled' => $item['settled'],
            'ratio' => $item['missing'] || bccomp($item['estimate'], '0', self::SCALE) <= 0
                ? null : bcdiv($item['loss'], $item['estimate'], self::SCALE)];
    }

    private function status(array $metrics, array $stats): string
    {
        return match (true) {
            $metrics['settled'] < $metrics['orders'] => 'unsettled',
            $stats['project'] === '未分类' => 'unassigned_project',
            $metrics['orders'] < self::MIN_ORDERS => 'sample',
            $metrics['ratio'] === null => 'unavailable',
            ! $stats['peers'] => 'peers',
            bccomp($metrics['ratio'], $stats['red_line'], self::SCALE) > 0 => 'red',
            bccomp($metrics['ratio'], $stats['yellow_line'], self::SCALE) > 0 => 'yellow',
            default => 'normal',
        };
    }

    private function statistics(array $values): array
    {
        $count = count($values);
        usort($values, fn ($a, $b) => bccomp($a, $b, self::SCALE));
        $trimmed = array_slice($values, 1, max(0, $count - 2));
        $sum = array_reduce($trimmed, fn ($sum, $value) => bcadd($sum, $value, self::SCALE), '0');

        return ['peers' => $count, 'median' => $this->percentile($values, 50),
            'trimmed_mean' => $trimmed ? bcdiv($sum, (string) count($trimmed), self::SCALE) : null,
            'yellow_line' => $this->percentile($values, 75), 'red_line' => $this->percentile($values, 85)];
    }

    private function percentile(array $values, int $percent): ?string
    {
        if (! $values) return null;
        $position = (count($values) - 1) * $percent;
        $lower = intdiv($position, 100);
        $remaining = $position % 100;
        if (! $remaining) return $values[$lower];

        return bcadd($values[$lower], bcdiv(bcmul(
            bcsub($values[$lower + 1], $values[$lower], self::SCALE), (string) $remaining, self::SCALE,
        ), '100', self::SCALE), self::SCALE);
    }
}
