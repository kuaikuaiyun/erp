<?php

namespace App\Services;

use App\Models\FashionAdvertisingReport;
use App\Models\OperationReport;
use Illuminate\Support\Collection;

class AppLovinSharedAccountSpendService
{
    private ?Collection $totals = null;

    public function attachTotals(Collection $accounts): Collection
    {
        $totals = $this->totals();

        return $accounts->map(function (array $account) use ($totals): array {
            $operatorTotal = (float) ($account['total'] ?? 0);
            $identity = $this->accountIdentity((string) ($account['account_number'] ?? ''));
            $sharedTotal = $identity !== '' ? (float) $totals->get($identity, $operatorTotal) : $operatorTotal;

            return [
                ...$account,
                'operator_total' => $operatorTotal,
                'total' => $sharedTotal,
            ];
        });
    }

    public function totalFor(string $accountNumber): float
    {
        $identity = $this->accountIdentity($accountNumber);

        return $identity === '' ? 0.0 : (float) $this->totals()->get($identity, 0.0);
    }

    private function totals(): Collection
    {
        if ($this->totals !== null) {
            return $this->totals;
        }

        $totals = collect();
        OperationReport::query()
            ->where('status', '!=', OperationReport::STATUS_REJECTED)
            ->select(['id', 'advertising_rows'])
            ->chunkById(500, function ($reports) use ($totals): void {
                foreach ($reports as $report) {
                    foreach ((array) ($report->advertising_rows ?: []) as $row) {
                        if (mb_strtolower(trim((string) ($row['media_source'] ?? ''))) !== 'applovin') {
                            continue;
                        }
                        $this->add($totals, (string) ($row['account_number'] ?? ''), (float) ($row['actual_spend'] ?? 0));
                    }
                }
            });

        FashionAdvertisingReport::query()
            ->where('status', '!=', FashionAdvertisingReport::STATUS_REJECTED)
            ->whereHas('adSpendEntries', fn ($query) => $query->whereRaw('LOWER(TRIM(media)) = ?', ['applovin']))
            ->with(['adSpendEntries' => fn ($query) => $query->whereRaw('LOWER(TRIM(media)) = ?', ['applovin'])])
            ->select(['id'])
            ->chunkById(500, function ($reports) use ($totals): void {
                foreach ($reports as $report) {
                    foreach ($report->adSpendEntries as $entry) {
                        $this->add($totals, (string) $entry->account_number, (float) $entry->actual_spend_usd);
                    }
                }
            });

        return $this->totals = $totals;
    }

    private function add(Collection $totals, string $accountNumber, float $spend): void
    {
        $identity = $this->accountIdentity($accountNumber);
        if ($identity === '') {
            return;
        }

        $totals->put($identity, (float) $totals->get($identity, 0.0) + $spend);
    }

    public function accountIdentity(string $accountNumber): string
    {
        return preg_replace('/[^0-9a-z]+/i', '', mb_strtolower(trim($accountNumber))) ?? '';
    }
}
