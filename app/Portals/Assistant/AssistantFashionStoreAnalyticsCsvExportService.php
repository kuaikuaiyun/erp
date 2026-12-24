<?php

namespace App\Portals\Assistant;

use App\Models\AssistantDomainStore;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as StoreCollection;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssistantFashionStoreAnalyticsCsvExportService
{
    public function __construct(private readonly AssistantFashionStoreAnalyticsService $analytics) {}

    /** @param Builder<AssistantDomainStore> $stores */
    public function download(Builder $stores, array $filters, string $groupBy, string $projectName): StreamedResponse
    {
        $labels = __('assistant.fashion_store_analytics.csv');
        if ($filters['operations'] ?? false) {
            $projectName .= '_'.__('assistant.fashion_store_analytics.new_statistics');
            array_splice($labels['columns'], 4, 0, $labels['operation_columns']);
        }
        $filename = __('assistant.fashion_store_analytics.export_filename', [
            'project' => $projectName,
            'group' => $labels[$groupBy === 'date' ? 'by_date' : 'by_store'],
            'from' => $filters['from_date'], 'to' => $filters['to_date'], 'time' => now()->format('Ymd-His'),
        ]);

        return response()->streamDownload(function () use ($stores, $filters, $groupBy, $labels): void {
            set_time_limit(0);
            $output = fopen('php://output', 'wb');
            if ($output === false) return;
            fwrite($output, "\xEF\xBB\xBF");
            $daily = $groupBy === 'date';
            fputcsv($output, [...($daily ? [$labels['date']] : [$labels['from'], $labels['to']]), ...$labels['columns']]);
            $dates = $daily ? $this->dates($filters) : null;

            // Chunk store IDs, not report rows: one store can have multiple owners on the same day.
            (clone $stores)->select('assistant_domain_stores.id')->chunkById(100, function (StoreCollection $chunk) use ($output, $stores, $filters, $dates): void {
                $batch = (clone $stores)->whereIn('assistant_domain_stores.id', $chunk->modelKeys());
                $rows = $this->analytics->rows($batch, $filters, $dates)
                    ->orderBy('assistant_domain_stores.id')->orderBy('fashion_metrics.last_paid_at')
                    ->orderBy('fashion_metrics.snapshot_id')
                    ->cursor();

                if ($dates === null) {
                    foreach ($rows as $row) {
                        fputcsv($output, $this->row($row, $filters));
                    }
                } else {
                    $byStore = $rows->chunkWhile(fn ($row, $key, Collection $group) => $row->id === $group->first()->id);
                    foreach ($byStore as $storeRows) {
                        $byDate = $storeRows->collect()->groupBy('report_date');
                        foreach ($dates as ['date' => $date]) {
                            if (!$byDate->has($date)) {
                                fputcsv($output, $this->row($storeRows->first(), $filters, $date));
                                continue;
                            }
                            foreach ($byDate->get($date) as $row) {
                                fputcsv($output, $this->row($row, $filters, $date));
                            }
                        }
                    }
                }
                fflush($output);
            }, 'assistant_domain_stores.id', 'id');
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, no-cache']);
    }

    private function dates(array $filters): array
    {
        $cursor = CarbonImmutable::parse($filters['from_date'], $filters['timezone'])->startOfDay();
        $last = CarbonImmutable::parse($filters['to_date'], $filters['timezone'])->startOfDay();
        $dates = [];
        while ($cursor->lte($last)) {
            $dates[] = ['date' => $cursor->toDateString(), 'to' => $cursor->addDay()->utc()->format('Y-m-d H:i:s')];
            $cursor = $cursor->addDay();
        }
        return $dates;
    }

    private function row(AssistantDomainStore $store, array $filters, ?string $date = null): array
    {
        // A padded day has no payment. Never copy another day's owner or metrics into it.
        $metric = $date === null || $date === $store->report_date ? $store : null;
        $period = $metric ? $this->analytics->ownershipPeriod($metric, $filters, $date) : null;
        $orders = (int) ($metric?->analytics_orders_count ?? 0);
        $sales = (float) ($metric?->analytics_total_sales ?? 0);
        $owner = $metric !== null || !$store->analytics_orders_count
            ? ($store->owner_name ?: __('assistant.fashion_store_analytics.unassigned'))
            : '';
        $platform = mb_strtolower(trim((string) $store->site_builder));
        $prefix = $date === null ? [$filters['from_date'], $filters['to_date']] : [$date];
        $preview = $filters['operations'] ?? false;
        $padded = $preview && !$metric && $store->analytics_orders_count;
        $operation = $preview && !$padded ? [
            $this->text(AssistantDomainStore::regionLabels()[$store->region] ?? __('assistant.fashion_store_analytics.unset')),
            $this->text($store->operation_department_name ?: __('assistant.fashion_store_analytics.unset')),
            $this->text($store->project),
        ] : [];
        return [...$prefix, $this->text($padded ? $store->current_shop_name : $store->shop_name),
            $this->text($padded ? $store->current_domain : $store->domain),
            in_array($platform, ['xshoppy','xshopy'], true) ? 'XShoppy' : ($platform === 'shopline' ? 'Shopline' : $this->text($store->site_builder)),
            $padded ? '' : $this->text(AssistantDomainStore::displayMultiValue($store->team)),
            ...($padded ? ['', '', ''] : $operation), $this->text($owner), $filters['timezone'],
            (string) $orders, number_format($sales, 2, '.', ''), number_format($orders > 0 ? $sales / $orders : 0, 2, '.', ''),
            $metric?->analytics_last_paid_at ? CarbonImmutable::parse($metric->analytics_last_paid_at, 'UTC')->timezone($filters['timezone'])->format('Y-m-d H:i:s') : '',
            $metric?->analytics_last_synced_at ? CarbonImmutable::parse($metric->analytics_last_synced_at, 'UTC')->timezone($filters['timezone'])->format('Y-m-d H:i:s') : '',
            $period['from'] ?? '', $period['to'] ?? ''];
    }

    private function text(mixed $value): string
    {
        $value = is_scalar($value) ? (string) $value : '';
        return preg_match('/^[=+\-@]/', $value) ? "'".$value : $value;
    }
}
