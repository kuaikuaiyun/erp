<?php

namespace App\Portals\Uppay;

use Illuminate\Support\Collection;

final class DisputeInbox
{
    public const FINANCE_IMPORTER = 0;
    private const TABLE = 'uppay_dispute_receipts';

    public function __construct(private readonly ProductAnalysisStore $store) {}

    private static function key(string $value): string
    {
        return mb_strtolower(ProductAnalysisStore::orderNumber($value));
    }

    /** @param list<array{order_no:string,transaction_no:string}> $items */
    public function receive(array $items): array
    {
        $db = $this->store->db();
        $keys = $rows = [];
        foreach ($items as $item) {
            $key = hash('sha256', self::key($item['order_no'])."\0".self::key($item['transaction_no']));
            $keys[] = $key;
            $rows[$key] = [
                'fingerprint' => $key,
                'order_no' => $item['order_no'],
                'transaction_no' => $item['transaction_no'],
                'created_at' => now(),
            ];
        }

        // Persist first, independently of order availability or reporting failures.
        ksort($rows);
        $db->table(self::TABLE)->upsert(array_values($rows), ['fingerprint'], ['fingerprint']);
        $receipts = $db->table(self::TABLE)->whereIn('fingerprint', array_keys($rows));
        try {
            $this->match((clone $receipts)->whereNull('dispute_id')->pluck('id')->all());
        } catch (\Throwable $error) {
            report($error);
        }

        $saved = $receipts->get(['fingerprint', 'id', 'status'])->keyBy('fingerprint');

        return array_map(static function (string $key) use ($saved) {
            $row = $saved->get($key);

            return ['receipt_id' => $row->id, 'status' => $row->status];
        }, $keys);
    }

    public function retry(): int
    {
        $total = 0;
        $this->store->db()->table(self::TABLE)->whereIn('status', ['pending', 'ambiguous'])
            ->select('id')->chunkById(200, function (Collection $rows) use (&$total) {
                $total += $this->match($rows->pluck('id')->all());
            });

        return $total;
    }

    private function match(array $ids): int
    {
        if (!$ids) {
            return 0;
        }
        $db = $this->store->db();

        return $db->transaction(function () use ($db, $ids) {
            $rows = $db->table(self::TABLE)->whereIn('id', $ids)->whereNull('dispute_id')
                ->orderBy('id')->lockForUpdate()->get();
            if ($rows->isEmpty()) {
                return 0;
            }
            $index = $this->candidateIndex($rows);
            $matches = [];
            foreach ($rows as $row) {
                $a = self::key($row->order_no);
                $b = self::key($row->transaction_no);
                // Union by ERP order ID so the two NBC fields may match the same row.
                $hits = ($index['shopline'][$a] ?? []) + ($index['xshoppy'][$b] ?? [])
                    + ($index['nbc'][$a] ?? []) + ($index['nbc'][$b] ?? []);
                if (count($hits) !== 1) {
                    $status = $hits ? 'ambiguous' : 'pending';
                    if ($status !== $row->status) {
                        $db->table(self::TABLE)->where('id', $row->id)->update(['status' => $status]);
                    }
                    continue;
                }

                $order = reset($hits);
                if (blank($order->order_number)) {
                    $order->order_number = $order->external_order_id;
                }
                $matches[$row->id] = $order;
            }
            if (!$matches) {
                return 0;
            }

            $this->store->record(array_values($matches), self::FINANCE_IMPORTER);
            foreach ($matches as $id => $order) {
                // A manual registration or concurrent notification may already own the dispute.
                $dispute = $db->table(ProductAnalysisStore::DISPUTES)->where([
                    'store_id' => $order->assistant_domain_store_id,
                    'source_platform' => $order->source_platform,
                    'external_order_id' => $order->external_order_id,
                ])->lockForUpdate()->firstOrFail(['id']);
                $db->table(self::TABLE)->where('id', $id)->update([
                    'status' => 'matched', 'dispute_id' => $dispute->id, 'matched_at' => now(),
                ]);
            }

            return count($matches);
        }, 3);
    }

    private function candidateIndex(Collection $rows): array
    {
        $ids = $numbers = [];
        foreach ($rows as $row) {
            $a = self::key($row->order_no);
            $b = self::key($row->transaction_no);
            array_push($ids, $a, '#'.$a);
            array_push($numbers, $a, '#'.$a, $b, '#'.$b);
        }
        $index = [];
        foreach ($this->store->financeCandidates(array_unique($ids), array_unique($numbers)) as $order) {
            $number = $order->source_platform === 'shopline' ? $order->external_order_id : $order->order_number;
            $index[$order->source_platform][self::key($number)][$order->id] = $order;
        }

        return $index;
    }
}
