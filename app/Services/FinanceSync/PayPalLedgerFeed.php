<?php

namespace App\Services\FinanceSync;

use App\Models\LogisticsPayPalAccount;
use App\Models\LogisticsPayPalImport;
use App\Models\PaymentPayPalLedgerEntry;
use App\Portals\Logistics\PayPalSourceResponseParser;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

final class PayPalLedgerFeed
{
    public function __construct(private PayPalSourceResponseParser $parser) {}

    public function page(LogisticsPayPalAccount $wallet, array $query): array
    {
        $from = CarbonImmutable::parse($query['start_date'])->utc();
        $to = CarbonImmutable::parse($query['end_date'])->utc();
        $page = (int) $query['page'];
        $size = (int) $query['page_size'];
        $account = (string) $wallet->getKey();

        // A quiet day can have zero rows. Only successful imports establish coverage.
        $imports = LogisticsPayPalImport::query()->where('logistics_paypal_account_id', $account)
            ->where('merchant_id', $wallet->merchant_id)->where('environment', 'live')
            ->whereIn('status', ['success', 'partial'])->where('period_from', '<=', $to)->where('period_to', '>=', $from)
            ->orderBy('period_from')->orderBy('id')->get(['id', 'status', 'period_from', 'period_to', 'storage_path', 'payload_sha256']);
        $cursor = $from;
        foreach ($imports as $interval) {
            if ($interval->status !== 'success') continue;
            if ($interval->period_from->gt($cursor)) break;
            $cursor = $cursor->max($interval->period_to->toImmutable()->addSecond());
            if ($cursor->gt($to)) break;
        }
        $through = $cursor->gt($from) ? $cursor->subSecond()->min($to) : null;

        $ledger = PaymentPayPalLedgerEntry::query()->where('logistics_paypal_account_id', $account)
            ->where('merchant_id', $wallet->merchant_id)->whereBetween('event_at', [$from, $to]);
        $stats = (clone $ledger)->selectRaw('COUNT(*) AS entries, MAX(id) AS last_id, MAX(updated_at) AS latest')->first();
        $count = (int) $stats->entries;
        $pages = (int) ceil($count / $size);
        abort_if($page > max(1, $pages), 422);
        $rows = $ledger->orderBy('event_at')->orderBy('id')->forPage($page, $size)
            ->get(['transaction_id', 'event_code', 'raw_payload']);
        $details = [];
        foreach ($rows as $entry) {
            $detail = json_decode($entry->raw_payload, true, 512, JSON_THROW_ON_ERROR);
            $info = $detail['transaction_info'] ?? [];
            abort_unless(($info['transaction_id'] ?? null) === $entry->transaction_id
                && ($info['transaction_event_code'] ?? null) === $entry->event_code, 503);
            $details[] = $detail;
        }

        // Reconcile once against every page, including events whose counterpart
        // has a different initiation date outside this reporting window.
        [$additional, $unverified] = $page === 1
            ? $this->pairedEvents($wallet, $imports, $from, $to) : [[], 0];
        $batchRevision = hash('sha256', json_encode($imports->pluck('payload_sha256', 'id'), JSON_THROW_ON_ERROR));

        return [
            'account_id' => $account, 'query' => $query, 'source' => 'erp_ledger',
            'covered_until' => $through?->toIso8601ZuluString(),
            'revision' => implode(':', [$count, $stats->last_id, $stats->latest, $batchRevision]),
            'unverified_disputes' => $unverified, 'additional_events' => $additional,
            'report' => ['page' => $page, 'total_pages' => $pages, 'total_items' => $count,
                'transaction_details' => $details],
        ];
    }

    private function pairedEvents(LogisticsPayPalAccount $wallet, Collection $imports, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $archived = [];
        $archiveGap = false;
        $until = $to->addSecond();
        // Most recent verified copy wins when overlapping imports repeat an event.
        foreach ($imports->sortByDesc('id') as $import) {
            $rows = $this->archivedTransactions($import);
            if ($rows === null) {
                $archiveGap = true;
                continue;
            }
            foreach ($rows as $row) {
                $info = $row['transaction_info'] ?? [];
                $event = $info['transaction_event_code'] ?? null;
                if (! in_array($event, ['T1110', 'T1111'], true)) continue;
                $tx = $info['transaction_id'] ?? null;
                $date = $info['transaction_initiation_date'] ?? null;
                if (! is_string($tx) || $tx === '' || ! is_string($date) || $date === '') {
                    $archiveGap = true;
                    continue;
                }
                try {
                    $at = CarbonImmutable::parse($date)->utc();
                } catch (\Exception) {
                    $archiveGap = true;
                    continue;
                }
                if ($at->gte($from) && $at->lt($until)) $archived[$tx][$event] ??= $row;
            }
            unset($rows);
        }

        // An account can have only one ledger row per transaction ID. Remove
        // that exact event from the archive set, never the other event on the ID.
        $ledger = PaymentPayPalLedgerEntry::query()->where('logistics_paypal_account_id', $wallet->getKey())
            ->where('merchant_id', $wallet->merchant_id)->whereIn('event_code', ['T1110', 'T1111']);
        $present = (clone $ledger)->whereBetween('event_at', [$from, $to])->pluck('event_code', 'transaction_id');
        $extra = [];
        $unverified = 0;
        foreach ($present as $tx => $event) {
            if (! isset($archived[$tx][$event])) $unverified++;
            unset($archived[$tx][$event]);
        }
        foreach (array_chunk(array_keys(array_filter($archived)), 500) as $ids) {
            $known = (clone $ledger)->whereIn('transaction_id', $ids)->pluck('event_code', 'transaction_id');
            foreach ($ids as $tx) {
                if (! $known->has($tx)) {
                    $unverified++;
                    continue;
                }
                foreach ($archived[$tx] as $event => $row) {
                    if ($event !== $known[$tx]) $extra[] = $row;
                    else $unverified++;
                }
            }
        }

        // A missing file might be the only copy of an overwritten event.
        // Leave the window open even if the remaining rows all matched.
        return [$extra, $archiveGap ? max(1, $unverified) : $unverified];
    }

    private function archivedTransactions(LogisticsPayPalImport $import): ?array
    {
        $path = $import->storage_path;
        if (! is_string($path) || ! str_starts_with($path, 'paypal-imports/')) return null;
        $raw = Storage::disk('local')->get($path);
        if (! is_string($raw) || ! hash_equals((string) $import->payload_sha256, hash('sha256', $raw))) return null;
        // Skip decoding overlapping reports without hold/release codes.
        // An escaped code must still pass through the JSON decoder.
        if (! str_contains($raw, 'T111') && ! str_contains($raw, '\u')) return [];

        try {
            $source = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($source['source_responses']['transaction_search']['segments'] ?? null)) return null;
            return $this->parser->transactions($source);
        } catch (\JsonException) {
            return null;
        }
    }
}
