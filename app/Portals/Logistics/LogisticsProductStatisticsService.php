<?php

namespace App\Portals\Logistics;

use App\Models\LogisticsOrder;
use App\Models\LogisticsOrderItem;
use App\Models\LogisticsCreditCardRefund;
use App\Models\LogisticsPayPalDispute;
use App\Models\LogisticsPayPalRefund;
use App\Models\LogisticsTongtuSkuMapping;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Product reporting is deliberately based on real source records only.
 *
 * Shopify channel refunds and the former proportional-refund fields are never
 * used here. PayPal refunds come from the imported PayPal source records and
 * independent credit-card refunds come from logistics_credit_card_refunds.
 */
class LogisticsProductStatisticsService
{
    private const ALIEXPRESS_PRODUCT_PREFIX = 'aliexpress-product:';

    /**
     * Imported credit-card refund reasons counted as operational alerts.
     *
     * Only the three external early-warning networks belong to this metric.
     *
     * @var list<string>
     */
    private const CREDIT_CARD_ALERT_REASON_KEYWORDS = LogisticsCreditCardRefundReason::ALERT;

    /** Warehouse rows need SKU metadata, not payment, refund or dispute metrics. */
    public function warehousePage(array $filters): array
    {
        if (!$this->canUseLightweightPageQuery($filters)) {
            return $this->page($filters, includeSummary: false);
        }

        $candidates = $this->lightweightProductCandidates($filters);
        $total = $candidates->count();
        $perPage = (int) ($filters['per_page'] ?? 10);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) ($filters['page'] ?? 1)), $lastPage);
        $offset = ($page - 1) * $perPage;
        $rows = $this->sortLightweightCandidates($candidates, $filters['sort'] ?? '', $filters['direction'] ?? '')
            ->slice($offset, $perPage)->values();
        $this->hydrateTongtuProductMetadata($rows);
        $products = $rows->map(fn (object $row) => $this->productIdentity($row))->all();
        $this->fillVariantSkuWeights($products);

        return [
            'products' => $products,
            'pagination' => [
                'current_page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => $lastPage,
                'from' => $total ? $offset + 1 : 0, 'to' => min($offset + $perPage, $total),
            ],
        ];
    }

    /** @var list<string> */
    private const CREDIT_CARD_CUSTOMER_SERVICE_REASON_KEYWORDS = LogisticsCreditCardRefundReason::CUSTOMER_SERVICE;

    /** @var list<string> */
    private const CREDIT_CARD_DISPUTE_REASON_KEYWORDS = LogisticsCreditCardRefundReason::DISPUTE;

    /**
     * @param array<string, mixed> $filters
     * @return array{products:list<array<string,mixed>>,summary:array<string,mixed>,pagination:array<string,int>}
     */
    public function page(array $filters, bool $keysOnly = false, bool $includeSummary = true): array
    {
        $perPage = (int) ($filters['per_page'] ?? 10);
        $page = max(1, (int) ($filters['page'] ?? 1));
        $useLightweightQuery = $this->canUseLightweightPageQuery($filters);
        $omitVariantDetails = $useLightweightQuery && !$includeSummary && ($filters['date_mode'] ?? '') === 'placed';

        if ($useLightweightQuery) {
            $candidates = $this->lightweightProductCandidates($filters, $omitVariantDetails);
            if ($keysOnly) {
                return $candidates->pluck('product_key')->all();
            }
            $summary = $includeSummary ? $this->cachedLightweightSummary($candidates, $filters) : [];
            $total = $candidates->count();
            $lastPage = max(1, (int) ceil($total / $perPage));
            $page = min($page, $lastPage);
            $offset = ($page - 1) * $perPage;
            $pageCandidates = $this->sortLightweightCandidates(
                $candidates,
                trim((string) ($filters['sort'] ?? '')),
                trim((string) ($filters['direction'] ?? '')),
            )->slice($offset, $perPage)->values();
            $pageKeys = $pageCandidates->pluck('product_key')->map(static fn ($key): string => (string) $key)->all();
            if ($omitVariantDetails) {
                $productRows = $this->fillPagePaymentStatistics($pageCandidates, $filters, $pageKeys);
            } else {
                $fullRows = $this->productStatisticsQuery($filters, false, $pageKeys)->get()->keyBy('product_key');
                $productRows = $pageCandidates
                    ->map(static fn (object $candidate) => $fullRows->get($candidate->product_key))
                    ->filter()
                    ->values();
            }
        } else {
            // Specialised sorts use the complete statistics data set.
            $query = $this->productStatisticsQuery($filters, false);
            if ($keysOnly) {
                return $query->pluck('product_statistics.product_key')->all();
            }
            $summary = $includeSummary ? $this->overallSummaryFromQuery($query, $filters) : [];
            $total = (clone $query)->count();
            $lastPage = max(1, (int) ceil($total / $perPage));
            $page = min($page, $lastPage);
            $offset = ($page - 1) * $perPage;
            $this->applyDatabaseSort($query, trim((string) ($filters['sort'] ?? '')), trim((string) ($filters['direction'] ?? '')), $filters);
            $productRows = $query->forPage($page, $perPage)->get();
        }

        $this->hydrateTongtuProductMetadata($productRows);
        $products = $productRows
            ->map(fn (object $row): array => $this->listProduct($row))
            ->all();
        if (!$omitVariantDetails) {
            $this->fillVariantSkuWeights($products);
        }

        return [
            'products' => $products,
            'summary' => $summary,
            // 退款原因报表聚合非常重（~19s），不展示它的门户（如仓库系统）可通过
            // filters.skip_refund_report=true 跳过，避免白等。
            'refund_reason_report' => !empty($filters['skip_refund_report']) ? [] : $this->cachedRefundReasonReport($filters),
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
                'from' => $total === 0 ? 0 : $offset + 1,
                'to' => min($offset + $perPage, $total),
            ],
        ];
    }

    /**
     * Cache the matching product keys, sort values and totals together so later
     * pages only need to hydrate the selected products.
     *
     * @param array<string,array{min?:float,max?:float}> $ranges
     * @param list<string> $extraMetrics
     * @param Closure(Builder, Builder): void $addMetrics
     */
    public function pageWithMetrics(array $filters, array $ranges, array $extraMetrics, Closure $addMetrics, bool $keysOnly = false, bool $includeSummary = true): array
    {
        $sort = (string) $filters['sort'];
        [$selection, $baseMetrics] = $this->paymentMetricSelection($filters, $ranges, $extraMetrics, $addMetrics, $includeSummary);

        $candidates = collect($selection['rows'])->map(static fn (array $row): object => (object) $row);
        if ($keysOnly) {
            return $candidates->pluck('product_key')->all();
        }
        $total = $candidates->count();
        $perPage = (int) $filters['per_page'];
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($lastPage, max(1, (int) $filters['page']));
        $offset = ($page - 1) * $perPage;
        $keys = $this->sortLightweightCandidates($candidates, $sort, $filters['direction'], [...$baseMetrics, ...$extraMetrics])
            ->slice($offset, $perPage)->pluck('product_key')->all();
        $rows = $this->productRowsByKeys($filters, $keys);
        $this->hydrateTongtuProductMetadata($rows);
        $products = $rows->map(fn (object $row): array => $this->listProduct($row))->all();
        $this->fillVariantSkuWeights($products);

        return [
            'products' => $products,
            'summary' => $selection['summary'],
            'pagination' => [
                'current_page' => $page, 'last_page' => $lastPage, 'per_page' => $perPage, 'total' => $total,
                'from' => $total === 0 ? 0 : $offset + 1, 'to' => min($offset + $perPage, $total),
            ],
        ];
    }

    /**
     * Select and order the matching items once, then hydrate only the keys for each output batch.
     *
     * @param Closure(Builder, Builder): void|null $addMetrics
     * @return \Generator<int,list<array<string,mixed>>>
     */
    public function paymentExportBatches(array $filters, array $ranges, array $extraMetrics, ?Closure $addMetrics): \Generator
    {
        $sort = (string) $filters['sort'];
        $direction = (string) $filters['direction'];
        $lightweight = $addMetrics === null && $this->canUseLightweightPageQuery($filters);
        $omitVariantDetails = $lightweight && ($filters['date_mode'] ?? '') === 'placed';

        if ($addMetrics !== null) {
            [$selection, $baseMetrics] = $this->paymentMetricSelection($filters, $ranges, $extraMetrics, $addMetrics, false);
            $candidates = collect($selection['rows'])->map(static fn (array $row): object => (object) $row);
            $ordered = $this->sortLightweightCandidates($candidates, $sort, $direction, [...$baseMetrics, ...$extraMetrics]);
            unset($selection, $candidates);
        } elseif ($lightweight) {
            $ordered = $this->sortLightweightCandidates($this->lightweightProductCandidates($filters, $omitVariantDetails), $sort, $direction);
        } else {
            $query = $this->productStatisticsQuery($filters, false);
            $this->applyDatabaseSort($query, $sort, $direction, $filters);
            $ordered = $query->select('product_statistics.product_key')->get();
        }

        for ($offset = 0, $total = $ordered->count(); $offset < $total; $offset += 100) {
            $batch = $ordered->slice($offset, 100)->values();
            $keys = $batch->pluck('product_key')->map(static fn ($key): string => (string) $key)->all();
            $rows = $omitVariantDetails
                ? $this->fillPagePaymentStatistics($batch, $filters, $keys)
                : $this->productRowsByKeys($filters, $keys);
            $this->hydrateTongtuProductMetadata($rows);
            yield $rows->map(fn (object $row): array => $this->listProduct($row))->all();
        }
    }

    /** @param list<string> $keys */
    private function productRowsByKeys(array $filters, array $keys): Collection
    {
        if ($keys === []) {
            return collect();
        }

        $fullRows = $this->productStatisticsQuery($filters, false, $keys)->get()->keyBy('product_key');

        return collect($keys)->map(static fn (string $key) => $fullRows->get($key))->filter()->values();
    }

    private function paymentMetricSelection(array $filters, array $ranges, array $extraMetrics, Closure $addMetrics, bool $includeSummary): array
    {
        $sort = (string) $filters['sort'];
        $baseSort = in_array($sort, $extraMetrics, true) ? '' : $sort;
        $useFullQuery = !$this->canUseLightweightPageQuery([...$filters, 'sort' => $baseSort])
            || array_diff(array_keys($ranges), $extraMetrics) !== [];
        $baseMetrics = $useFullQuery ? [
            'paypal_refund_amount', 'paypal_refund_rate', 'paypal_dispute_count',
            'paypal_dispute_rate', 'credit_card_refund_amount', 'credit_card_refund_rate', 'combined_refund_rate',
        ] : [];
        $cacheKey = $this->statisticsCacheKey('payment-metric-selection-v3', $filters)
            .'.'.sha1(json_encode([$ranges, $extraMetrics, $useFullQuery, $filters['only_abnormal'], $includeSummary]));

        $selection = Cache::flexible($cacheKey, [120, 600], function () use ($filters, $ranges, $baseMetrics, $useFullQuery, $addMetrics, $includeSummary): array {
            $base = $useFullQuery ? $this->productStatisticsQuery($filters, false) : $this->metricCandidateQuery($filters);
            $query = $this->database()->query()->fromSub($base, 'base')
                ->select([
                    'base.product_key', 'base.first_item_id', 'base.latest_order_at', 'base.product_title',
                    'base.tongtu_product_name', 'base.tongtu_product_code', 'base.shop_count', 'base.sales', 'base.revenue',
                ])->addSelect(array_map(static fn (string $column): string => 'base.'.$column, $baseMetrics));
            $candidateKeys = $this->baseItemQuery($filters)
                ->selectRaw($this->productKeyExpression('items', 'sku_mappings', $filters))
                ->distinct();
            $addMetrics($query, $candidateKeys);

            $matching = $this->database()->query()->fromSub($query, 'product_statistics');
            foreach ($ranges as $metric => $bounds) {
                // Rate thresholds are applied to the same two decimals shown in the list.
                $column = 'product_statistics.'.$metric;
                $value = $metric === 'order_count' ? $column : "ROUND({$column}, 2)";
                if (isset($bounds['min'])) {
                    $matching->whereRaw("{$value} > ?", [$bounds['min']]);
                }
                if (isset($bounds['max'])) {
                    $matching->whereRaw("{$value} < ?", [$bounds['max']]);
                }
            }
            if (!empty($filters['only_abnormal'])) {
                $matching->where(function (Builder $query): void {
                    $query->whereRaw('ROUND(product_statistics.combined_refund_rate, 2) > 0')
                        ->orWhere('product_statistics.paypal_dispute_count', '>', 0);
                });
            }

            $candidates = $matching->get();
            $selection = [
                'rows' => $candidates->map(static fn (object $row): array => (array) $row)->all(),
                'summary' => [],
            ];
            if (!$includeSummary) {
                return $selection;
            }

            $refunds = ['paypal' => 0.0, 'credit_card' => 0.0];
            if ($candidates->isNotEmpty()) {
                $keys = $candidates->count() <= 500 ? $candidates->pluck('product_key')->all() : null;
                $refunds = $ranges !== [] || !empty($filters['only_abnormal'])
                    ? $this->uniqueRefundSummary($matching, $filters, $keys)
                    : $this->uniqueRefundSummaryForBaseFilters($filters);
            }

            $selection['summary'] = $this->overallSummaryFromCandidates($candidates, $filters, $refunds);

            return $selection;
        });

        return [$selection, $baseMetrics];
    }

    /**
     * Read-only entry point for portals that need the same cached refund-reason
     * aggregation without rebuilding the complete product statistics page.
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    public function refundReasonReportForFilters(array $filters): array
    {
        return $this->cachedRefundReasonReport($filters);
    }

    /**
     * @param array<string, mixed> $filters
     * @param list<string>|null $selectedIds
     * @return \Generator<int,array<string,mixed>>
     */
    public function exportRows(array $filters, ?array $selectedIds = null): \Generator
    {
        $query = $this->queryForExport($filters, $selectedIds);
        $this->applyDatabaseSort($query, trim((string) ($filters['sort'] ?? '')), trim((string) ($filters['direction'] ?? '')), $filters);

        foreach ($query->cursor() as $row) {
            yield $this->listProduct($row);
        }
    }

    /** @param array<string,mixed> $filters
     * @param list<string>|null $selectedIds
     */
    public function hasExportRows(array $filters, ?array $selectedIds = null): bool
    {
        return $this->queryForExport($filters, $selectedIds)->exists();
    }

    /**
     * Kept as a generator for the spreadsheet export contract. Rows supplied by
     * exportRows are already fully calculated and must not be recalculated.
     *
     * @param iterable<array<string,mixed>> $rows
     * @param array<string,mixed> $filters
     * @return \Generator<int,array<string,mixed>>
     */
    public function productsForRows(iterable $rows, array $filters): \Generator
    {
        foreach ($rows as $row) {
            yield $row;
        }
    }

    /**
     * @param array<string,mixed> $filters
     * @return list<string>
     */
    public function storeOptions(array $filters): array
    {
        $optionFilters = $filters;
        unset($optionFilters['store'], $optionFilters['sort'], $optionFilters['direction'], $optionFilters['page'], $optionFilters['per_page']);

        // Reuse the list's lightweight index instead of issuing another
        // whole-table scan just to build the store dropdown.
        return $this->lightweightProductCandidates($optionFilters, omitVariantDetails: ($filters['date_mode'] ?? '') === 'placed')
            ->flatMap(static fn (object $row): array => explode("\x1F", (string) ($row->store_names ?? '')))
            ->filter(static fn (string $store): bool => $store !== '' && $store !== '__unassigned__')
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * 订单行 sale_weight_gram 本身来自通途 goodsWeight，优先使用（精确到该 SKU）；
     * 为空时再取 PCL 商品资料（logistics_tongtu_sku_mappings.goods_weight_gram）。
     * 订单行的 tongtu_sku 可能是产品级（无规格后缀），PCL 资料里的 tongtu_sku 带
     * 规格后缀，所以 SKU 精确匹配不到时按 tongtu_product_code 回落。
     *
     * @param list<array<string,mixed>> $products
     */
    private function fillVariantSkuWeights(array &$products): void
    {
        $tongtuProducts = array_filter($products, static fn (array $product): bool => empty($product['aliexpress_product_id']));
        [$skus, $codes] = $this->collectWeightLookupKeys($tongtuProducts, 'variant_skus', 'sku', 'product_code');
        $weights = $this->lookupPclWeights($skus, $codes);
        if ($weights === null) {
            return;
        }

        [$bySku, $byCode] = $weights;
        foreach ($tongtuProducts as $index => $product) {
            $code = mb_strtolower(trim((string) ($product['product_code'] ?? '')));
            foreach (($product['variant_skus'] ?? []) as $variantIndex => $variant) {
                if ((float) ($variant['weight'] ?? 0) > 0) {
                    continue;
                }
                $sku = mb_strtolower(trim((string) ($variant['sku'] ?? '')));
                $weight = $bySku[$sku] ?? $byCode[$code] ?? null;
                if ($weight !== null) {
                    $products[$index]['variant_skus'][$variantIndex]['weight'] = $weight;
                }
            }
        }
    }

    /**
     * 从产品列表里收集重量查询键：SKU 与产品编号（均小写去空格）。
     *
     * @param list<array<string,mixed>> $products
     * @return array{0: array<string,string>, 1: array<string,string>}
     */
    private function collectWeightLookupKeys(array $products, string $listKey, string $skuKey, string $codeKey): array
    {
        $skus = [];
        $codes = [];
        foreach ($products as $product) {
            $code = mb_strtolower(trim((string) ($product[$codeKey] ?? '')));
            if ($code !== '') {
                $codes[$code] = $code;
            }
            foreach (($product[$listKey] ?? []) as $item) {
                $sku = mb_strtolower(trim((string) ($item[$skuKey] ?? '')));
                if ($sku !== '') {
                    $skus[$sku] = $sku;
                }
            }
        }

        return [$skus, $codes];
    }

    /**
     * 一次查询取 PCL 商品资料的重量，返回 [按 SKU => 重量, 按产品编号 => 重量]。
     *
     * @param array<string,string> $skus
     * @param array<string,string> $codes
     * @return array{0: array<string,float>, 1: array<string,float>}|null
     */
    private function lookupPclWeights(array $skus, array $codes): ?array
    {
        if ($skus === [] && $codes === []) {
            return null;
        }

        $mappings = LogisticsTongtuSkuMapping::query()
            ->where('status', LogisticsTongtuSkuMapping::STATUS_MATCHED)
            ->whereNotNull('goods_weight_gram')
            ->where(function ($query) use ($skus, $codes): void {
                if ($skus !== []) {
                    $query->where(function ($skuQuery) use ($skus): void {
                        $skuQuery->whereIn(DB::raw('LOWER(TRIM(tongtu_sku))'), array_values($skus))
                            ->orWhereIn(DB::raw('LOWER(TRIM(shopify_sku))'), array_values($skus));
                    });
                }
                if ($codes !== []) {
                    $method = $skus === [] ? 'whereIn' : 'orWhereIn';
                    $query->{$method}(DB::raw('LOWER(TRIM(tongtu_product_code))'), array_values($codes));
                }
            })
            ->get(['shopify_sku', 'tongtu_sku', 'tongtu_product_code', 'goods_weight_gram']);

        $bySku = [];
        $byCode = [];
        foreach ($mappings as $mapping) {
            $weight = (float) $mapping->goods_weight_gram;
            if ($weight <= 0) {
                continue;
            }
            $sku = mb_strtolower(trim((string) $mapping->tongtu_sku));
            $shopifySku = mb_strtolower(trim((string) $mapping->shopify_sku));
            $code = mb_strtolower(trim((string) $mapping->tongtu_product_code));
            if ($sku !== '' && !isset($bySku[$sku])) {
                $bySku[$sku] = $weight;
            }
            if ($shopifySku !== '' && !isset($bySku[$shopifySku])) {
                $bySku[$shopifySku] = $weight;
            }
            if ($code !== '' && !isset($byCode[$code])) {
                $byCode[$code] = $weight;
            }
        }

        if ($bySku === [] && $byCode === []) {
            return null;
        }

        return [$bySku, $byCode];
    }

    /**
     * 解析 GROUP_CONCAT 拼出来的 SKU 片段。
     * 格式：`SKU|重量`（旧格式兼容：裸 `SKU`），按 SKU 去重取最小重量。
     *
     * @return array<int, array{sku:string, weight:float}>
     */
    public static function parseVariantSkus(string $raw): array
    {
        if ($raw === '') {
            return [];
        }

        $weightBySku = [];
        foreach (explode("\x1F", $raw) as $segment) {
            $segment = trim((string) $segment);
            if ($segment === '') {
                continue;
            }
            if (str_contains($segment, '|')) {
                [$sku, $weightStr] = explode('|', $segment, 2);
                $sku = trim((string) $sku);
                $weight = (float) $weightStr;
            } else {
                $sku = $segment;
                $weight = 0.0;
            }
            if ($sku === '') {
                continue;
            }
            if (!isset($weightBySku[$sku]) || $weightBySku[$sku] < $weight) {
                $weightBySku[$sku] = $weight;
            }
        }

        $result = [];
        foreach ($weightBySku as $sku => $weight) {
            $result[] = ['sku' => $sku, 'weight' => $weight];
        }

        return $result;
    }

    /** @param array<string,mixed> $filters */
    private function canUseLightweightPageQuery(array $filters): bool
    {
        if (!empty($filters['only_abnormal'])) {
            return false;
        }

        return in_array(trim((string) ($filters['sort'] ?? '')), [
            '', 'name', 'sku', 'product_code', 'shop_count', 'sales', 'revenue',
        ], true);
    }

    /**
     * @param array<string,mixed> $filters
     * @return Collection<int,object>
     */
    private function lightweightProductCandidates(array $filters, bool $omitVariantDetails = false): Collection
    {
        $cacheKey = $this->statisticsCacheKey($omitVariantDetails ? 'candidates-compact' : 'candidates', $filters);
        $rows = Cache::remember($cacheKey, now()->addSeconds(45), function () use ($filters, $omitVariantDetails): array {
            $query = $this->lightweightProductCandidateQuery($filters, $omitVariantDetails);
            if (!empty($filters['require_tongtu_match'])) {
                $query->where('item_statistics.product_key', 'like', 'tongtu-product-code:%');
            }

            return $query
                ->get()
                ->map(static fn (object $row): array => (array) $row)
                ->all();
        });

        return collect($rows)->map(static fn (array $row): object => (object) $row)->values();
    }

    /**
     * @param Collection<int,object> $candidates
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function cachedLightweightSummary(Collection $candidates, array $filters): array
    {
        return Cache::remember(
            $this->statisticsCacheKey('summary', $filters),
            now()->addSeconds(45),
            fn (): array => $this->overallSummaryFromCandidates($candidates, $filters),
        );
    }

    /**
     * Product keys depend on the current Tongtu mapping status.  A manual
     * retry changes that status immediately, so the short-lived candidate
     * cache must be discarded before the browser is redirected back to the
     * list; otherwise cached keys and live row data can briefly disagree.
     *
     * @param array<string,mixed> $filters
     */
    public function forgetPageCache(array $filters): void
    {
        Cache::forget($this->statisticsCacheKey('candidates', $filters));
        Cache::forget($this->statisticsCacheKey('candidates-compact', $filters));
        Cache::forget($this->statisticsCacheKey('summary', $filters));
        Cache::forget($this->statisticsCacheKey('refund-reasons', $filters));
    }

    /**
     * @param Collection<int,object> $candidates
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function overallSummaryFromCandidates(Collection $candidates, array $filters, ?array $refunds = null): array
    {
        $refunds ??= $this->uniqueRefundSummaryForBaseFilters($filters);
        $sales = round((float) $candidates->sum(static fn (object $row): float => (float) $row->sales), 4);
        $revenue = round((float) $candidates->sum(static fn (object $row): float => (float) $row->revenue), 4);
        $actualRefunds = round((float) $refunds['paypal'] + (float) $refunds['credit_card'], 4);

        return [
            'product_count' => $candidates->count(),
            'variant_count' => 0,
            'sales' => $sales,
            'revenue' => $revenue,
            'actual_refunds' => $actualRefunds,
        ];
    }

    /**
     * @param Collection<int,object> $candidates
     * @return Collection<int,object>
     */
    private function sortLightweightCandidates(Collection $candidates, string $sort, string $direction, array $numericMetrics = []): Collection
    {
        $descending = $sort === '' || $direction === 'desc';
        $isMetric = in_array($sort, $numericMetrics, true);
        $rows = $candidates->all();
        usort($rows, function (object $left, object $right) use ($sort, $descending, $isMetric): int {
            $leftValue = $isMetric ? (float) $left->{$sort} : $this->lightweightCandidateSortValue($left, $sort);
            $rightValue = $isMetric ? (float) $right->{$sort} : $this->lightweightCandidateSortValue($right, $sort);
            $numeric = is_int($leftValue) || is_float($leftValue) || is_int($rightValue) || is_float($rightValue);
            $comparison = $numeric
                ? ((float) $leftValue <=> (float) $rightValue)
                : strnatcasecmp((string) $leftValue, (string) $rightValue);
            if ($comparison !== 0 && $descending) {
                $comparison *= -1;
            }

            if ($comparison !== 0) {
                return $comparison;
            }

            if ($isMetric) return (int) $left->first_item_id <=> (int) $right->first_item_id;

            return $descending
                ? ((int) $right->first_item_id <=> (int) $left->first_item_id)
                : ((int) $left->first_item_id <=> (int) $right->first_item_id);
        });

        return collect($rows)->values();
    }

    private function lightweightCandidateSortValue(object $row, string $sort): string|int|float
    {
        return match ($sort) {
            'name' => trim((string) ($row->product_title ?: $row->tongtu_product_name)),
            'sku', 'product_code' => $this->aliExpressProductId((string) $row->product_key) ?? trim((string) $row->tongtu_product_code),
            'shop_count' => (int) $row->shop_count,
            'sales' => (float) $row->sales,
            'revenue' => (float) $row->revenue,
            default => (string) ($row->latest_order_at ?? ''),
        };
    }

    /** @param array<string,mixed> $filters */
    private function statisticsCacheKey(string $segment, array $filters): string
    {
        $keyFilters = [
            'schema_version' => 5,
            'data_version' => Cache::get('logistics.product-statistics.data-version', 1),
        ];
        foreach (['date_from', 'date_to', 'date_mode', 'name', 'keyword', 'store', 'match_status'] as $key) {
            $keyFilters[$key] = (string) ($filters[$key] ?? '');
        }
        $keyFilters['require_tongtu_match'] = (bool) ($filters['require_tongtu_match'] ?? false);
        if (!empty($filters['include_aliexpress_products'])) {
            $keyFilters['include_aliexpress_products'] = true;
        }
        $keyFilters['exclude_tipping'] = (bool) ($filters['exclude_tipping'] ?? false);
        if (!empty($filters['use_payment_type'])) {
            $keyFilters['use_payment_type'] = true;
        }
        if (!empty($filters['skip_product_store_aggregates'])) {
            $keyFilters['skip_product_store_aggregates'] = true;
        }
        // An empty review-status match means no products, unlike an unfiltered list.
        $keyFilters['include_product_codes'] = array_values($filters['include_product_codes'] ?? []);
        if (isset($filters['include_product_codes']) && $filters['include_product_codes'] === []) {
            $keyFilters['empty_inclusion'] = true;
        }
        $keyFilters['exclude_product_codes'] = array_values($filters['exclude_product_codes'] ?? []);

        return 'logistics.product-statistics.'.$segment.'.'.sha1(json_encode($keyFilters));
    }

    /** Invalidate every filtered product-statistics cache after live SKU data changes. */
    public function invalidateAllPageCaches(): void
    {
        Cache::forever('logistics.product-statistics.data-version', (string) microtime(true));
    }

    /** @param array<string,mixed> $filters @return array<string,mixed> */
    private function cachedRefundReasonReport(array $filters): array
    {
        return Cache::remember(
            $this->statisticsCacheKey('refund-reasons', $filters),
            now()->addSeconds(45),
            fn (): array => $this->refundReasonReport($filters),
        );
    }

    /** @param array<string,mixed> $filters @return array<string,mixed> */
    private function refundReasonReport(array $filters): array
    {
        $selectedOrders = $this->selectedOrderIdsForReasonReport($filters);
        $paypal = $this->database()->table('logistics_paypal_refunds as refund')
            ->whereIn('refund.logistics_order_id', clone $selectedOrders)
            ->selectRaw('refund.id as record_id')
            ->selectRaw('refund.refund_reason as source_reason')
            ->selectRaw('refund.manual_reason as manual_reason')
            ->selectRaw("COALESCE(refund.refund_amount_usd, CASE WHEN UPPER(refund.currency_code) = 'USD' THEN refund.original_amount ELSE 0 END) as amount");
        $this->applyStoredPaymentEventScope($paypal, $filters, 'refund', 'paypal');
        $this->applyPayPalEventDateFilters($paypal, $filters, 'refund.refunded_at');
        $creditCard = $this->database()->table('logistics_credit_card_refunds as refund')
            ->whereIn('refund.logistics_order_id', clone $selectedOrders)
            ->selectRaw('refund.id as record_id')
            ->selectRaw("'' as source_reason")
            ->selectRaw('refund.refund_reason as manual_reason')
            ->selectRaw('refund.refund_amount_usd as amount');
        $this->applyStoredPaymentEventScope($creditCard, $filters, 'refund', 'credit_card');
        $rows = $this->database()->query()->fromSub($paypal->unionAll($creditCard), 'refund_reason_rows');
        $totals = (clone $rows)
            ->selectRaw('COUNT(*) as record_count')
            ->selectRaw('COALESCE(SUM(amount), 0) as amount')
            ->first();
        $totalCount = (int) ($totals->record_count ?? 0);
        $totalAmount = round((float) ($totals->amount ?? 0), 4);

        return [
            'record_count' => $totalCount,
            'amount' => $totalAmount,
            'source_reason' => $this->refundReasonDistribution(clone $rows, 'source_reason', $totalCount, $totalAmount),
            'manual_reason' => $this->refundReasonDistribution(clone $rows, 'manual_reason', $totalCount, $totalAmount),
        ];
    }

    /** @param array<string,mixed> $filters */
    private function selectedOrderIdsForReasonReport(array $filters): Builder
    {
        return $this->database()->query()
            ->fromSub($this->productOrderQuery($filters, false, includeShopifyPayload: false), 'reason_product_orders')
            ->select('reason_product_orders.order_id')
            ->distinct();
    }

    /** @return list<array<string,mixed>> */
    private function refundReasonDistribution(Builder $query, string $column, int $totalCount, float $totalAmount): array
    {
        $rows = $query
            ->selectRaw("COALESCE(NULLIF(TRIM({$column}), ''), '__empty__') as reason_value")
            ->selectRaw('COUNT(*) as record_count')
            ->selectRaw('COALESCE(SUM(amount), 0) as amount')
            ->groupBy('reason_value')
            ->orderByDesc('record_count')
            ->orderByDesc('amount')
            ->get()
            ->map(static function (object $row) use ($totalCount, $totalAmount): array {
                $count = (int) $row->record_count;
                $amount = round((float) $row->amount, 4);

                return [
                    'reason' => (string) $row->reason_value,
                    'record_count' => $count,
                    'amount' => $amount,
                    'count_ratio' => $totalCount > 0 ? round($count / $totalCount * 100, 2) : 0.0,
                    'amount_ratio' => $totalAmount > 0 ? round($amount / $totalAmount * 100, 2) : 0.0,
                    'is_other' => false,
                ];
            })
            ->all();

        if (count($rows) <= 8) {
            return $rows;
        }

        $visible = array_slice($rows, 0, 8);
        $remaining = array_slice($rows, 8);
        $otherCount = array_sum(array_column($remaining, 'record_count'));
        $otherAmount = round(array_sum(array_column($remaining, 'amount')), 4);
        $visible[] = [
            'reason' => '__other__',
            'record_count' => $otherCount,
            'amount' => $otherAmount,
            'count_ratio' => $totalCount > 0 ? round($otherCount / $totalCount * 100, 2) : 0.0,
            'amount_ratio' => $totalAmount > 0 ? round($otherAmount / $totalAmount * 100, 2) : 0.0,
            'is_other' => true,
        ];

        return $visible;
    }

    /**
     * @param array<string,mixed> $filters
     * @return array<string,mixed>|null
     */
    public function detail(array $filters, string $productId): ?array
    {
        $key = $this->decodeProductId($productId);
        if ($key === null) {
            return null;
        }

        $items = $this->detailItemsForProduct($filters, $key);
        if ($items->isEmpty()) {
            return null;
        }

        return $this->product($items->all(), $key);
    }

    /**
     * Return the source Shopify SKUs behind selected statistics products.
     * Product keys may be a Tongtu PCL or an unresolved Shopify SKU; querying
     * the item rows keeps the retry target correct in both cases.
     *
     * @param array<string,mixed> $filters
     * @param list<string> $productIds
     * @return list<string>
     */
    public function shopifySkusForProductIds(array $filters, array $productIds): array
    {
        $keys = array_values(array_filter(array_map(
            fn (string $id): ?string => $this->decodeProductId($id),
            $productIds,
        ), fn (?string $key): bool => $key !== null && $this->aliExpressProductId($key) === null));
        if ($keys === []) {
            return [];
        }

        return $this->baseItemQuery($filters)
            ->whereIn(DB::raw($this->productKeyExpression('items', 'sku_mappings', $filters)), $keys)
            ->whereNotNull('items.shopify_sku')
            ->whereRaw("TRIM(items.shopify_sku) <> ''")
            ->selectRaw('LOWER(TRIM(items.shopify_sku)) as shopify_sku')
            ->distinct()
            ->orderBy('shopify_sku')
            ->pluck('shopify_sku')
            ->map(static fn ($sku): string => (string) $sku)
            ->all();
    }

    /**
     * Returns the product modal in small, independently paginated pieces.
     *
     * The old detail() method remains for compatibility with any external
     * caller, but the portal endpoint must use this method.  In particular it
     * must never load every order/refund/dispute into the browser just to show
     * one page of a tab.
     *
     * @param array<string,mixed> $filters
     * @param array<string,mixed> $options
     * @return array<string,mixed>|null
     */
    public function detailPage(array $filters, string $productId, array $options = []): ?array
    {
        $key = $this->decodeProductId($productId);
        if ($key === null) {
            return null;
        }

        $tab = (string) ($options['tab'] ?? 'overview');
        $withOverview = $tab === 'overview';
        $row = $this->productStatisticsQuery($filters, $withOverview, [$key])->first();
        if ($row === null) {
            return null;
        }

        $this->hydrateTongtuProductMetadata(collect([$row]));
        $product = $this->listProduct($row);
        if ($withOverview) {
            if (!empty($filters['use_payment_type'])) {
                $overall = &$product['overview_modules']['overall'];
                $received = (float) $row->paypal_module_revenue + (float) $row->credit_card_module_revenue;
                $orderCount = (int) $row->paid_order_count;
                $overall['refund_rate_received_amount'] = $received;
                $overall['dispute_rate_order_count'] = $orderCount;
                $overall['refund_rate'] = $received > 0 ? round($overall['refund_amount'] / $received * 100, 2) : 0.0;
                $overall['dispute_rate'] = $orderCount > 0 ? round($overall['dispute_order_count'] / $orderCount * 100, 2) : 0.0;
                unset($overall);
            }
            // The overview query deliberately keeps the main product list
            // lightweight.  Reason distribution is only needed inside this
            // one product modal, so fetch it here instead of loading every
            // dispute record for every product on the list page.
            $disputeReasonBreakdown = $this->overviewDisputeReasonBreakdown($filters, $key);
            $product['overview_modules']['overall']['dispute_reason_breakdown'] = $disputeReasonBreakdown;
            $product['overview_modules']['paypal']['dispute_reason_breakdown'] = $disputeReasonBreakdown;
            $creditCardReasonSummaries = $this->overviewCreditCardReasonSummaries($filters, $key);
            $product['overview_modules']['credit_card']['alert_record_summary'] = $creditCardReasonSummaries['alert'];
            $product['overview_modules']['credit_card']['dispute_record_summary'] = $creditCardReasonSummaries['dispute'];
            $product['store_order_distribution'] = $this->detailStoreOrderDistribution($filters, $key);
            $product['current_pcl_product_data'] = empty($product['aliexpress_product_id']) ? $this->currentPclProductData($product) : [];

            return [
                'tab' => 'overview',
                'product' => $product,
            ];
        }

        return [
            'tab' => $tab,
            'product' => $product, // 所有 tab 都带上 product，方便 Controller 层做临时字段覆盖（比如通途 goodsImageId 覆盖 Shopify 原图）
            'detail' => match ($tab) {
                'variants' => $this->variantDetailPage($filters, $key, $options),
                'refunds' => $this->refundDetailPage($filters, $key, $options),
                'disputes' => $this->disputeDetailPage($filters, $key, $options),
                'first_renewal' => $this->firstRenewalDetailPage($filters, $key),
                'paypal_orders' => $this->orderDetailPage($filters, $key, $options, 'paypal'),
                'credit_card_orders' => $this->orderDetailPage($filters, $key, $options, 'credit_card'),
                default => $this->orderDetailPage($filters, $key, $options),
            },
        ];
    }

    /**
     * Build the subscription lifecycle from the same logistics orders used by
     * product statistics. No stage is guessed when the subscription fields are
     * absent: those orders remain in the one-time group.
     *
     * @param array<string,mixed> $filters
     * @return array<string,mixed>
     */
    private function firstRenewalDetailPage(array $filters, string $key): array
    {
        $orderIds = $this->detailOrderIdsQuery($filters, $key)->pluck('order_id')
            ->map(static fn ($id): int => (int) $id)->all();
        $rows = collect($this->hydratedOrderRows($filters, $key, $orderIds))->keyBy('order_id');
        $orders = LogisticsOrder::query()->whereIn('id', $orderIds)
            ->when(!empty($filters['use_payment_type']), fn ($query) => $query->select([
                'id', 'payment_type', 'paid_at', 'subscription_type', 'subscription_origin_order_id',
                'shopify_order_id', 'shopify_order_number', 'subscription_link_status',
            ]))
            ->orderBy('paid_at')->orderBy('id')->get();

        $groups = [];
        foreach (['one_time', 'first_charge', 'first_renewal', 'later_renewal'] as $group) {
            $groups[$group] = [
                'order_count' => 0, 'unit_count' => 0.0, 'received_amount' => 0.0,
                'refund_count' => 0, 'refund_amount' => 0.0, 'dispute_count' => 0,
                'realised_loss' => 0.0,
            ];
        }

        $chains = [];
        $seenRecurring = [];
        $subscriptionFirstCount = 0;
        $linkedSubscriptionCount = 0;
        foreach ($orders as $order) {
            if (!empty($filters['use_payment_type']) && !in_array($order->payment_type, ['paypal', 'credit_card'], true)) {
                continue;
            }
            $row = $rows->get((int) $order->getKey(), []);
            $type = trim((string) $order->subscription_type);
            $origin = trim((string) $order->subscription_origin_order_id);
            $isSubscription = $origin !== '' || ($type !== '' && !str_contains($type, '无订阅'));
            if (!$isSubscription) {
                $group = 'one_time';
            } elseif ($origin === '') {
                $group = 'first_charge';
                $subscriptionFirstCount++;
            } else {
                $seenRecurring[$origin] = ($seenRecurring[$origin] ?? 0) + 1;
                preg_match('/(\d+)/u', $type, $renewalMatch);
                $renewalNumber = isset($renewalMatch[1]) ? (int) $renewalMatch[1] : $seenRecurring[$origin];
                $group = $renewalNumber <= 1 ? 'first_renewal' : 'later_renewal';
                $linkedSubscriptionCount++;
            }

            $refundAmount = (float) ($row['actual_refund'] ?? 0);
            $groups[$group]['order_count']++;
            $groups[$group]['unit_count'] += (float) ($row['quantity'] ?? 0);
            $groups[$group]['received_amount'] += (float) ($row['revenue'] ?? 0);
            $groups[$group]['refund_count'] += $refundAmount > 0 ? 1 : 0;
            $groups[$group]['refund_amount'] += $refundAmount;
            $groups[$group]['dispute_count'] += (int) ($row['paypal_dispute_count'] ?? 0);
            $groups[$group]['realised_loss'] += $refundAmount;

            if ($isSubscription) {
                $chainKey = $origin !== '' ? $origin : (string) ($order->shopify_order_id ?: $order->getKey());
                $chains[$chainKey] ??= ['origin' => $origin !== '' ? $origin : (string) ($order->shopify_order_number ?: $order->getKey()), 'orders' => []];
                $chains[$chainKey]['orders'][] = [
                    'order_id' => (int) $order->getKey(),
                    'order_number' => (string) ($order->shopify_order_number ?: $order->getKey()),
                    'stage' => $group,
                    'paid_at' => $this->dateTime($order->paid_at),
                    'amount' => round((float) ($row['revenue'] ?? 0), 4),
                    'refund_amount' => round($refundAmount, 4),
                    'link_status' => (string) ($order->subscription_link_status ?: ''),
                ];
            }
        }

        foreach ($groups as &$group) {
            $group['unit_count'] = round($group['unit_count'], 4);
            $group['received_amount'] = round($group['received_amount'], 4);
            $group['refund_amount'] = round($group['refund_amount'], 4);
            $group['realised_loss'] = round($group['realised_loss'], 4);
            $group['refund_rate'] = $group['received_amount'] > 0 ? round($group['refund_amount'] / $group['received_amount'] * 100, 2) : 0.0;
            $group['dispute_rate'] = $group['order_count'] > 0 ? round($group['dispute_count'] / $group['order_count'] * 100, 2) : 0.0;
        }
        unset($group);

        $firstRenewalCount = $groups['first_renewal']['order_count'];
        $laterRenewalCount = $groups['later_renewal']['order_count'];

        return [
            'groups' => $groups,
            'metrics' => [
                'renewal_success_rate' => $subscriptionFirstCount > 0 ? round($firstRenewalCount / $subscriptionFirstCount * 100, 2) : 0.0,
                'first_renewal_retention' => $subscriptionFirstCount > 0 ? round($firstRenewalCount / $subscriptionFirstCount * 100, 2) : 0.0,
                'later_renewal_rate' => $firstRenewalCount > 0 ? round($laterRenewalCount / $firstRenewalCount * 100, 2) : 0.0,
                'link_coverage_rate' => ($subscriptionFirstCount + $linkedSubscriptionCount) > 0
                    ? round($linkedSubscriptionCount / ($subscriptionFirstCount + $linkedSubscriptionCount) * 100, 2) : 0.0,
            ],
            'chains' => array_values($chains),
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @return list<array{name:string,order_count:int}>
     */
    private function detailStoreOrderDistribution(array $filters, string $key): array
    {
        return $this->baseItemQuery($filters)
            ->whereRaw($this->productKeyExpression('items', 'sku_mappings', $filters).' = ?', [$key])
            ->selectRaw("COALESCE(NULLIF(TRIM(orders.store_name), ''), '__unassigned__') as store_name")
            ->selectRaw('COUNT(DISTINCT orders.id) as order_count')
            ->groupBy('store_name')
            ->orderBy('store_name')
            ->get()
            ->map(static fn (object $row): array => [
                'name' => $row->store_name === '__unassigned__' ? __('logistics.common.unassigned_store') : (string) $row->store_name,
                'order_count' => (int) $row->order_count,
            ])
            ->all();
    }

    /**
     * Return the PayPal dispute-reason distribution for just one product
     * overview.  The selected orders and account association intentionally
     * follow the same rules as the PayPal overview module: actual PayPal
     * transactions only, excluding independent CreditCardBy orders.
     *
     * @param array<string,mixed> $filters
     * @return list<array{reason:string,count:int,amount:float,ratio:float}>
     */
    private function overviewDisputeReasonBreakdown(array $filters, string $key): array
    {
        $creditCardTag = "(CASE WHEN JSON_VALID(COALESCE(orders.shopify_payload, '')) THEN JSON_SEARCH(JSON_EXTRACT(orders.shopify_payload, '$.tags'), 'one', '%CreditCardBy%') ELSE NULL END IS NOT NULL)";
        $productOrders = $this->baseItemQuery($filters)
            ->whereRaw($this->productKeyExpression('items', 'sku_mappings', $filters).' = ?', [$key])
            ->whereNotNull('orders.paypal_account_id')
            ->where('orders.paypal_association_source', 'actual_transaction')
            ->when(!empty($filters['use_payment_type']),
                fn (Builder $query) => $query->where('orders.payment_type', 'paypal')
                    ->whereRaw('(orders.paid_at IS NOT NULL OR COALESCE(orders.paid_amount_usd, 0) > 0)'),
                fn (Builder $query) => $query->whereRaw("NOT {$creditCardTag}"))
            ->select([
                'orders.id as order_id',
                'orders.paypal_account_id as paypal_account_id',
            ])
            ->groupBy('orders.id', 'orders.paypal_account_id');

        $rowsQuery = $this->database()->table('logistics_paypal_disputes as dispute')
            ->joinSub($productOrders, 'product_orders', function ($join): void {
                $join->on('product_orders.order_id', '=', 'dispute.logistics_order_id')
                    ->on('product_orders.paypal_account_id', '=', 'dispute.logistics_paypal_account_id');
            })
            ->selectRaw("COALESCE(NULLIF(TRIM(dispute.reason), ''), '__unknown__') as reason_code")
            ->selectRaw('COUNT(DISTINCT dispute.id) as dispute_count')
            ->selectRaw("SUM(COALESCE(dispute.dispute_amount_usd, CASE WHEN UPPER(dispute.currency_code) = 'USD' THEN dispute.original_amount ELSE 0 END)) as dispute_amount")
            ->groupBy('reason_code')
            ->orderByDesc('dispute_count')
            ->orderByDesc('dispute_amount');
        $this->applyPayPalEventDateFilters($rowsQuery, $filters, 'dispute.dispute_created_at');
        $rows = $rowsQuery->get();

        $total = (int) $rows->sum(static fn (object $row): int => (int) $row->dispute_count);

        return $rows
            ->map(static function (object $row) use ($total): array {
                $reasonCode = (string) $row->reason_code;

                return [
                    'reason' => $reasonCode === '__unknown__'
                        ? __('logistics.common.not_available')
                        : LogisticsPayPalDispute::reasonLabelFor($reasonCode),
                    'count' => (int) $row->dispute_count,
                    'amount' => round((float) $row->dispute_amount, 4),
                    'ratio' => $total > 0 ? round((int) $row->dispute_count / $total * 100, 2) : 0.0,
                ];
            })
            ->all();
    }

    /**
     * Build record-level summaries for the credit-card module only.  These
     * figures intentionally do not flow into the overall module.
     *
     * @param array<string,mixed> $filters
     * @return array{alert:array<string,mixed>,dispute:array<string,mixed>}
     */
    private function overviewCreditCardReasonSummaries(array $filters, string $key): array
    {
        $usePaymentType = !empty($filters['use_payment_type']);
        $productOrders = $this->productOrderQuery($filters, false, [$key], includeShopifyPayload: !$usePaymentType);
        $creditCardTag = "(CASE WHEN JSON_VALID(COALESCE(product_orders.shopify_payload, '')) THEN JSON_SEARCH(JSON_EXTRACT(product_orders.shopify_payload, '$.tags'), 'one', '%CreditCardBy%') ELSE NULL END IS NOT NULL)";

        $records = $this->database()->table('logistics_credit_card_refunds as refund')
            ->joinSub($productOrders, 'product_orders', 'product_orders.order_id', '=', 'refund.logistics_order_id')
            ->when($usePaymentType,
                fn (Builder $query) => $query->where('product_orders.payment_type', 'credit_card')
                    ->whereRaw('(product_orders.paid_at IS NOT NULL OR product_orders.paid_amount_usd > 0)'),
                fn (Builder $query) => $query->whereRaw($creditCardTag))
            ->select([
                'refund.id',
                'refund.logistics_order_id as order_id',
                'refund.refund_reason as reason',
                'refund.refund_amount_usd as amount',
            ])
            ->get()
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'order_id' => (int) $row->order_id,
                'reason' => trim((string) $row->reason),
                'amount' => (float) $row->amount,
            ])
            ->all();

        return [
            'alert' => $this->creditCardReasonSummary($records, self::CREDIT_CARD_ALERT_REASON_KEYWORDS),
            'dispute' => $this->creditCardReasonSummary($records, self::CREDIT_CARD_DISPUTE_REASON_KEYWORDS),
        ];
    }

    /**
     * @param list<array{id:int,order_id:int,reason:string,amount:float}> $records
     * @param list<string> $keywords
     * @return array{record_count:int,order_count:int,amount:float,reason_breakdown:list<array{reason:string,count:int,amount:float,ratio:float}>}
     */
    private function creditCardReasonSummary(array $records, array $keywords): array
    {
        $matched = array_values(array_filter(
            $records,
            fn (array $record): bool => $this->creditCardReasonMatches($record['reason'], $keywords),
        ));
        $recordCount = count($matched);
        $breakdown = [];

        foreach ($matched as $record) {
            $label = $this->matchedCreditCardReasonLabel($record['reason'], $keywords) ?? $record['reason'];
            $breakdown[$label] ??= ['reason' => $label, 'count' => 0, 'amount' => 0.0];
            $breakdown[$label]['count']++;
            $breakdown[$label]['amount'] += $record['amount'];
        }

        $breakdown = array_values(array_map(static function (array $row) use ($recordCount): array {
            $row['amount'] = round((float) $row['amount'], 4);
            $row['ratio'] = $recordCount > 0 ? round((int) $row['count'] / $recordCount * 100, 2) : 0.0;

            return $row;
        }, $breakdown));

        usort($breakdown, static fn (array $left, array $right): int => [$right['count'], $right['amount']] <=> [$left['count'], $left['amount']]);

        return [
            'record_count' => $recordCount,
            'order_count' => count(array_unique(array_column($matched, 'order_id'))),
            'amount' => round(array_sum(array_column($matched, 'amount')), 4),
            'reason_breakdown' => $breakdown,
        ];
    }

    /** @param list<string> $keywords */
    private function matchedCreditCardReasonLabel(string $reason, array $keywords): ?string
    {
        $value = LogisticsCreditCardRefundReason::normalize($reason);

        foreach ($keywords as $keyword) {
            if (str_contains($value, LogisticsCreditCardRefundReason::normalize($keyword))) {
                return $keyword;
            }
        }

        return null;
    }

    /**
     * @param array<string,mixed> $filters
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    private function orderDetailPage(array $filters, string $key, array $options, ?string $paymentKind = null): array
    {
        $orderMetrics = $this->detailOrderMetricsQuery($filters, $key, $options, $paymentKind);
        $rowsQuery = $this->database()->query()
            ->fromSub($orderMetrics, 'detail_order_metrics')
            ->join('logistics_orders as orders', 'orders.id', '=', 'detail_order_metrics.order_id')
            ->select('orders.id')
            ->addSelect('detail_order_metrics.quantity as detail_quantity')
            ->addSelect('detail_order_metrics.revenue as detail_revenue');

        $sort = (string) ($options['sort'] ?? '');
        $sortColumns = [
            'shopify_order_number' => 'orders.shopify_order_number',
            'store' => 'orders.store_name',
            'bill_number' => 'orders.bill_number',
            'payment_method' => 'orders.payment_method',
            'tracking_number' => 'orders.tracking_number',
            'logistics_status' => 'orders.logistics_status',
            'order_created_at' => 'orders.paid_at',
            'quantity' => 'detail_order_metrics.quantity',
            'revenue' => 'detail_order_metrics.revenue',
        ];
        $this->applyDetailSort($rowsQuery, $sortColumns[$sort] ?? 'orders.paid_at', $options, 'orders.id');
        $page = $this->paginateDetailQuery($rowsQuery, $options);
        $orderIdsOnPage = $page['rows']
            ->map(static fn (object $row): int => (int) $row->id)
            ->all();

        return [
            'rows' => $this->hydratedOrderRows($filters, $key, $orderIdsOnPage, $paymentKind),
            'pagination' => $page['pagination'],
            'options' => [
                'logistics_status' => $this->detailLogisticsStatuses($filters, $key, $paymentKind),
            ],
        ];
    }

    /**
     * @param array<string,mixed> $filters
     * @param list<int> $orderIds
     * @return list<array<string,mixed>>
     */
    private function hydratedOrderRows(array $filters, string $key, array $orderIds, ?string $paymentKind = null): array
    {
        if ($orderIds === []) {
            return [];
        }

        $usePaymentType = !empty($filters['use_payment_type']);
        $orders = LogisticsOrder::query()
            ->when($usePaymentType, fn ($query) => $query->select([
                'id', 'store_name', 'shopify_order_number', 'bill_number', 'tracking_number', 'logistics_status',
                'paid_at', 'paid_amount_usd', 'payment_type', 'payment_status', 'subscription_type',
                'paypal_account_id', 'paypal_association_source',
            ]))
            ->with([
                'paypalRefunds.disputeLinks.dispute',
                'paypalDisputes.refundLinks.refund',
                'creditCardRefunds',
            ])
            ->whereIn('id', $orderIds)
            ->get()
            ->keyBy(static fn (LogisticsOrder $order): int => (int) $order->getKey());

        $items = LogisticsOrderItem::query()
            ->leftJoin('logistics_tongtu_sku_mappings as sku_mappings', DB::raw('LOWER(TRIM(logistics_order_items.shopify_sku))'), '=', 'sku_mappings.shopify_sku')
            ->select('logistics_order_items.*')
            ->whereIn('logistics_order_id', $orderIds)
            ->whereRaw($this->productKeyExpression('logistics_order_items', 'sku_mappings', $filters).' = ?', [$key])
            ->get()
            ->filter(function (LogisticsOrderItem $item) use ($orders): bool {
                $order = $orders->get((int) $item->logistics_order_id);
                if (!$order instanceof LogisticsOrder) {
                    return false;
                }
                $item->setRelation('order', $order);

                return true;
            })
            ->values();

        $payment = $this->realPaymentSummary($orders->values(), $usePaymentType);
        $rows = collect($this->relatedOrders($items->all(), $payment, $usePaymentType))
            ->keyBy(static fn (array $row): int => (int) $row['order_id']);

        return array_values(array_filter(array_map(
            static function (int $orderId) use ($rows, $paymentKind): ?array {
                $row = $rows->get($orderId);
                if (!is_array($row)) {
                    return null;
                }

                // Keep the API contract as strict as the visible tab. A PayPal
                // order row never carries independent card-refund data, while
                // a card order row never carries PayPal refunds or disputes.
                if ($paymentKind === 'paypal') {
                    unset($row['credit_card_refund']);
                } elseif ($paymentKind === 'credit_card') {
                    unset($row['paypal_refund'], $row['paypal_dispute_count']);
                }

                return $row;
            },
            $orderIds,
        )));
    }

    /**
     * @param array<string,mixed> $filters
     * @param array<string,mixed> $options
     */
    private function detailOrderIdsQuery(array $filters, string $key, array $options = [], ?string $paymentKind = null): Builder
    {
        $query = $this->baseItemQuery($filters)
            ->whereRaw($this->productKeyExpression('items', 'sku_mappings', $filters).' = ?', [$key]);
        $this->applyDetailPaymentKind($query, $paymentKind, 'orders', !empty($filters['use_payment_type']));
        $this->applyDetailOrderFilters($query, $options, 'orders');

        return $query->select('orders.id as order_id')->distinct();
    }

    /**
     * @param array<string,mixed> $filters
     * @param array<string,mixed> $options
     */
    private function detailOrderMetricsQuery(array $filters, string $key, array $options = [], ?string $paymentKind = null): Builder
    {
        $query = $this->baseItemQuery($filters)
            ->whereRaw($this->productKeyExpression('items', 'sku_mappings', $filters).' = ?', [$key]);
        $this->applyDetailPaymentKind($query, $paymentKind, 'orders', !empty($filters['use_payment_type']));
        $this->applyDetailOrderFilters($query, $options, 'orders');

        return $query
            ->select('orders.id as order_id')
            ->selectRaw('SUM(COALESCE(items.quantity, 0)) as quantity')
            ->selectRaw('SUM(COALESCE(items.line_revenue_usd, 0)) as revenue')
            ->groupBy('orders.id');
    }

    /** @param array<string,mixed> $options */
    private function applyDetailOrderFilters(object $query, array $options, string $orderTable): void
    {
        $keyword = trim((string) ($options['keyword'] ?? ''));
        if ($keyword !== '') {
            $like = '%'.$this->escapeLike($keyword).'%';
            $query->where(function ($nested) use ($like, $orderTable): void {
                $nested->where("{$orderTable}.shopify_order_number", 'like', $like)
                    ->orWhere("{$orderTable}.store_name", 'like', $like)
                    ->orWhere("{$orderTable}.bill_number", 'like', $like)
                    ->orWhere("{$orderTable}.tracking_number", 'like', $like)
                    ->orWhere("{$orderTable}.payment_method", 'like', $like);
            });
        }

        $status = trim((string) ($options['logistics_status'] ?? ''));
        if ($status !== '') {
            $query->where("{$orderTable}.logistics_status", $status);
        }
    }

    private function applyDetailPaymentKind(object $query, ?string $paymentKind, string $orderTable, bool $usePaymentType = false): void
    {
        if ($paymentKind === null) {
            return;
        }

        if ($usePaymentType) {
            $query->where("{$orderTable}.payment_type", $paymentKind);

            return;
        }

        $creditCardTag = "(CASE WHEN JSON_VALID(COALESCE({$orderTable}.shopify_payload, '')) THEN JSON_SEARCH(JSON_EXTRACT({$orderTable}.shopify_payload, '$.tags'), 'one', '%CreditCardBy%') ELSE NULL END IS NOT NULL)";
        if ($paymentKind === 'credit_card') {
            $query->whereRaw($creditCardTag);

            return;
        }

        $query->whereNotNull("{$orderTable}.paypal_account_id")
            ->where("{$orderTable}.paypal_association_source", 'actual_transaction')
            ->whereRaw("NOT {$creditCardTag}");
    }

    private function applyStoredPaymentEventScope(object $query, array $filters, string $eventAlias, string $paymentType): void
    {
        if (empty($filters['use_payment_type'])) {
            return;
        }

        $query->whereExists(function (Builder $orders) use ($eventAlias, $paymentType): void {
            $orders->selectRaw('1')
                ->from('logistics_orders as payment_order')
                ->whereColumn('payment_order.id', $eventAlias.'.logistics_order_id')
                ->where('payment_order.payment_type', $paymentType);
            if ($paymentType === 'paypal') {
                $orders->where('payment_order.paypal_association_source', 'actual_transaction')
                    ->whereColumn('payment_order.paypal_account_id', $eventAlias.'.logistics_paypal_account_id');
            }
        });
    }

    /**
     * @param array<string,mixed> $filters
     * @return list<string>
     */
    private function detailLogisticsStatuses(array $filters, string $key, ?string $paymentKind): array
    {
        $query = $this->baseItemQuery($filters)
            ->whereRaw($this->productKeyExpression('items', 'sku_mappings', $filters).' = ?', [$key]);
        $this->applyDetailPaymentKind($query, $paymentKind, 'orders', !empty($filters['use_payment_type']));

        return $query
            ->whereNotNull('orders.logistics_status')
            ->distinct()
            ->orderBy('orders.logistics_status')
            ->pluck('orders.logistics_status')
            ->map(static fn ($value): string => (string) $value)
            ->values()
            ->all();
    }

    /**
     * @param array<string,mixed> $filters
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    private function refundDetailPage(array $filters, string $key, array $options): array
    {
        $orderOptions = $options;
        $orderOptions['keyword'] = '';
        $orderOptions['logistics_status'] = '';
        $paypalOrderIds = $this->detailOrderIdsQuery($filters, $key, $orderOptions, 'paypal');
        $creditCardOrderIds = $this->detailOrderIdsQuery($filters, $key, $orderOptions, 'credit_card');

        $paypal = $this->database()->table('logistics_paypal_refunds as refund')
            ->join('logistics_orders as orders', 'orders.id', '=', 'refund.logistics_order_id')
            ->whereIn('refund.logistics_order_id', $paypalOrderIds)
            ->selectRaw("'paypal' as payment_method")
            ->selectRaw('refund.id as record_id')
            ->selectRaw('refund.status as raw_status')
            ->selectRaw('refund.refund_transaction_id as reference')
            ->selectRaw('refund.refund_reason as source_reason')
            ->selectRaw('refund.manual_reason as manual_reason')
            ->selectRaw('COALESCE(refund.refund_amount_usd, CASE WHEN UPPER(refund.currency_code) = \'USD\' THEN refund.original_amount ELSE 0 END) as amount')
            ->selectRaw('COALESCE(refund.refunded_at, refund.created_at) as happened_at');
        $this->applyStoredPaymentEventScope($paypal, $filters, 'refund', 'paypal');
        $this->applyPayPalEventDateFilters($paypal, $filters, 'refund.refunded_at');
        $creditCard = $this->database()->table('logistics_credit_card_refunds as refund')
            ->join('logistics_orders as orders', 'orders.id', '=', 'refund.logistics_order_id')
            ->whereIn('refund.logistics_order_id', $creditCardOrderIds)
            ->selectRaw("'credit_card' as payment_method")
            ->selectRaw('refund.id as record_id')
            ->selectRaw("'credit_card' as raw_status")
            ->selectRaw('refund.refund_reference as reference')
            ->selectRaw("'' as source_reason")
            ->selectRaw('refund.refund_reason as manual_reason')
            ->selectRaw('refund.refund_amount_usd as amount')
            ->selectRaw('refund.occurred_at as happened_at');

        $baseQuery = $this->database()->query()->fromSub($paypal->unionAll($creditCard), 'refund_rows');
        $this->applyDetailTextFilter($baseQuery, $options, ['reference', 'source_reason', 'manual_reason']);
        if (filled($options['payment_method'] ?? null)) {
            $baseQuery->where('payment_method', (string) $options['payment_method']);
        }
        if (filled($options['status'] ?? null)) {
            $baseQuery->where('raw_status', (string) $options['status']);
        }

        $reasonOptions = [
            'source_reason' => $this->refundReasonOptions(clone $baseQuery, 'source_reason'),
            'manual_reason' => $this->refundReasonOptions(clone $baseQuery, 'manual_reason'),
        ];
        $query = clone $baseQuery;
        $this->applyRefundReasonFilter($query, 'source_reason', (string) ($options['source_reason'] ?? ''));
        $this->applyRefundReasonFilter($query, 'manual_reason', (string) ($options['manual_reason'] ?? ''));
        $summary = $this->refundReasonSelectionSummary(clone $baseQuery, clone $query);
        $this->applyDetailSort($query, [
            'payment_method_label' => 'payment_method', 'refund_number' => 'reference', 'amount' => 'amount',
            'source_reason' => 'source_reason', 'manual_reason' => 'manual_reason', 'status' => 'raw_status', 'imported_at' => 'happened_at',
        ][(string) ($options['sort'] ?? '')] ?? 'happened_at', $options, 'record_id');
        $page = $this->paginateDetailQuery($query, $options);

        $paypalIds = [];
        $creditCardIds = [];
        foreach ($page['rows'] as $row) {
            if ($row->payment_method === 'paypal') $paypalIds[] = (int) $row->record_id;
            if ($row->payment_method === 'credit_card') $creditCardIds[] = (int) $row->record_id;
        }
        $paypalRows = LogisticsPayPalRefund::query()->with('disputeLinks.dispute')->whereIn('id', $paypalIds)->get()->keyBy('id');
        $creditCardRows = LogisticsCreditCardRefund::query()->whereIn('id', $creditCardIds)->get()->keyBy('id');
        $orderIds = array_values(array_unique(array_merge(
            $paypalRows->pluck('logistics_order_id')->map(static fn ($id): int => (int) $id)->all(),
            $creditCardRows->pluck('logistics_order_id')->map(static fn ($id): int => (int) $id)->all(),
        )));
        $orders = LogisticsOrder::query()->whereIn('id', $orderIds)
            ->when(!empty($filters['use_payment_type']), fn ($query) => $query->select([
                'id', 'store_name', 'shopify_order_number', 'bill_number', 'subscription_type', 'paid_amount_usd', 'payment_status',
            ]))
            ->get()->keyBy('id');
        $rows = [];
        foreach ($page['rows'] as $row) {
            $refund = $row->payment_method === 'paypal' ? $paypalRows->get((int) $row->record_id) : $creditCardRows->get((int) $row->record_id);
            $order = $refund ? $orders->get((int) $refund->logistics_order_id) : null;
            if ($refund && $order instanceof LogisticsOrder) {
                $rows[] = $row->payment_method === 'paypal'
                    ? $this->paypalRefundDetail($refund, $order)
                    : $this->creditCardRefundDetail($refund, $order);
            }
        }

        return [
            'rows' => $rows,
            'pagination' => $page['pagination'],
            'options' => [
                'payment_method' => [
                    ['value' => 'paypal', 'label' => __('logistics.product_statistics.payment_methods.paypal')],
                    ['value' => 'credit_card', 'label' => __('logistics.product_statistics.payment_methods.credit_card')],
                ],
                'status' => $this->refundStatusOptions($filters, $key),
                'source_reason' => $reasonOptions['source_reason'],
                'manual_reason' => $reasonOptions['manual_reason'],
            ],
            'summary' => $summary,
        ];
    }

    /** @return list<array{value:string,label:string}> */
    private function refundReasonOptions(Builder $query, string $column): array
    {
        $values = $query
            ->selectRaw("COALESCE(NULLIF(TRIM({$column}), ''), '__empty__') as reason_value")
            ->distinct()
            ->orderBy('reason_value')
            ->pluck('reason_value')
            ->map(static fn ($value): string => (string) $value)
            ->all();

        if (!in_array('__empty__', $values, true)) {
            array_unshift($values, '__empty__');
        }

        return array_map(static fn (string $value): array => [
            'value' => $value,
            'label' => $value === '__empty__'
                ? __('logistics.product_statistics.ui.no_reason')
                : $value,
        ], $values);
    }

    private function applyRefundReasonFilter(Builder $query, string $column, string $value): void
    {
        if ($value === '') {
            return;
        }

        if ($value === '__empty__') {
            $query->where(function (Builder $nested) use ($column): void {
                $nested->whereNull($column)->orWhereRaw("TRIM({$column}) = ''");
            });

            return;
        }

        $query->where($column, $value);
    }

    /** @return array<string,int|float> */
    private function refundReasonSelectionSummary(Builder $baseQuery, Builder $filteredQuery): array
    {
        $total = $baseQuery
            ->selectRaw('COUNT(*) as record_count')
            ->selectRaw('COALESCE(SUM(amount), 0) as amount')
            ->first();
        $selected = $filteredQuery
            ->selectRaw('COUNT(*) as record_count')
            ->selectRaw('COALESCE(SUM(amount), 0) as amount')
            ->first();
        $totalCount = (int) ($total->record_count ?? 0);
        $selectedCount = (int) ($selected->record_count ?? 0);
        $totalAmount = round((float) ($total->amount ?? 0), 4);
        $selectedAmount = round((float) ($selected->amount ?? 0), 4);

        return [
            'record_count' => $selectedCount,
            'amount' => $selectedAmount,
            'total_record_count' => $totalCount,
            'total_amount' => $totalAmount,
            'count_ratio' => $totalCount > 0 ? round($selectedCount / $totalCount * 100, 2) : 0.0,
            'amount_ratio' => $totalAmount > 0 ? round($selectedAmount / $totalAmount * 100, 2) : 0.0,
        ];
    }

    /** @param array<string,mixed> $filters @return list<array{value:string,label:string}> */
    private function refundStatusOptions(array $filters, string $key): array
    {
        $options = ['keyword' => '', 'logistics_status' => ''];
        $paypalIds = $this->detailOrderIdsQuery($filters, $key, $options, 'paypal');
        $creditIds = $this->detailOrderIdsQuery($filters, $key, $options, 'credit_card');

        $values = $this->database()->query()
            ->fromSub(
                tap($this->database()->table('logistics_paypal_refunds as refund')->whereIn('refund.logistics_order_id', $paypalIds), function (Builder $query) use ($filters): void {
                    $this->applyStoredPaymentEventScope($query, $filters, 'refund', 'paypal');
                    $this->applyPayPalEventDateFilters($query, $filters, 'refund.refunded_at');
                })->select('refund.status as value')
                    ->unionAll($this->database()->table('logistics_credit_card_refunds as refund')->whereIn('refund.logistics_order_id', $creditIds)->selectRaw("'credit_card' as value")),
                'refund_status_options',
            )
            ->whereNotNull('value')->where('value', '<>', '')
            ->distinct()->orderBy('value')->pluck('value')->map(static fn ($value): string => (string) $value)->all();

        return array_map(static fn (string $value): array => [
            'value' => $value,
            'label' => $value === 'credit_card'
                ? __('logistics.product_statistics.credit_card_refund_status')
                : LogisticsPayPalRefund::statusLabelFor($value),
        ], $values);
    }

    /**
     * @param array<string,mixed> $filters
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    private function disputeDetailPage(array $filters, string $key, array $options): array
    {
        $orderOptions = $options;
        $orderOptions['keyword'] = '';
        $orderOptions['logistics_status'] = '';
        $orderIds = $this->detailOrderIdsQuery($filters, $key, $orderOptions, 'paypal');
        $query = LogisticsPayPalDispute::query()
            ->join('logistics_orders as orders', 'orders.id', '=', 'logistics_paypal_disputes.logistics_order_id')
            ->whereIn('logistics_paypal_disputes.logistics_order_id', $orderIds)
            ->select('logistics_paypal_disputes.*')
            ->selectRaw($this->disputeTypeKeyExpression().' as display_type_key');
        $this->applyStoredPaymentEventScope($query, $filters, 'logistics_paypal_disputes', 'paypal');
        $this->applyPayPalEventDateFilters($query, $filters, 'logistics_paypal_disputes.dispute_created_at');
        $this->applyDetailTextFilter($query, $options, [
            'logistics_paypal_disputes.dispute_id', 'logistics_paypal_disputes.reason', 'orders.shopify_order_number', 'orders.store_name', 'orders.bill_number',
        ]);
        foreach (['status' => 'status', 'outcome' => 'outcome_code'] as $option => $column) {
            if (filled($options[$option] ?? null)) {
                $query->where('logistics_paypal_disputes.'.$column, (string) $options[$option]);
            }
        }
        if (filled($options['type'] ?? null)) {
            $this->applyDisputeTypeFilter($query, (string) $options['type']);
        }
        $this->applyDetailSort($query, [
            'dispute_id' => 'logistics_paypal_disputes.dispute_id', 'amount' => 'logistics_paypal_disputes.dispute_amount_usd',
            'status' => 'logistics_paypal_disputes.status', 'stage' => 'display_type_key',
            'outcome' => 'logistics_paypal_disputes.outcome_code', 'updated_at' => 'logistics_paypal_disputes.dispute_updated_at',
        ][(string) ($options['sort'] ?? '')] ?? 'logistics_paypal_disputes.dispute_updated_at', $options, 'logistics_paypal_disputes.id');
        $page = $this->paginateDetailQuery($query, $options);
        $ids = $page['rows']
            ->map(static fn (object $row): int => (int) $row->id)
            ->all();
        $orderRelation = !empty($filters['use_payment_type']) ? 'order:id,store_name,shopify_order_number,bill_number' : 'order';
        $details = LogisticsPayPalDispute::query()->with([$orderRelation, 'refundLinks.refund'])->whereIn('id', $ids)->get()->keyBy('id');
        $rows = array_values(array_filter(array_map(function (int $id) use ($details): ?array {
            $dispute = $details->get($id);
            return $dispute instanceof LogisticsPayPalDispute && $dispute->order instanceof LogisticsOrder
                ? $this->paypalDisputeDetail($dispute, $dispute->order)
                : null;
        }, $ids)));

        return [
            'rows' => $rows,
            'pagination' => $page['pagination'],
            'options' => $this->disputeOptions($filters, $key),
        ];
    }

    /** @param array<string,mixed> $filters @return array<string,list<array{value:string,label:string}>> */
    private function disputeOptions(array $filters, string $key): array
    {
        $options = ['keyword' => '', 'logistics_status' => ''];
        $orderIds = $this->detailOrderIdsQuery($filters, $key, $options, 'paypal');
        $base = $this->database()->table('logistics_paypal_disputes as dispute')->whereIn('dispute.logistics_order_id', $orderIds);
        $this->applyStoredPaymentEventScope($base, $filters, 'dispute', 'paypal');
        $this->applyPayPalEventDateFilters($base, $filters, 'dispute.dispute_created_at');
        $values = static function (Builder $query, string $column): array {
            return $query->whereNotNull($column)->where($column, '<>', '')->distinct()->orderBy($column)->pluck($column)
                ->map(static fn ($value): string => (string) $value)->all();
        };

        $types = (clone $base)
            ->select(['dispute.channel', 'dispute.life_cycle_stage'])
            ->where(function (Builder $query): void {
                $query->whereNotNull('dispute.channel')
                    ->orWhereNotNull('dispute.life_cycle_stage');
            })
            ->distinct()
            ->get()
            ->map(static fn (object $row): array => [
                'value' => LogisticsPayPalDispute::typeKeyFor($row->channel ?? null, $row->life_cycle_stage ?? null),
                'label' => LogisticsPayPalDispute::typeLabelFor($row->channel ?? null, $row->life_cycle_stage ?? null),
            ])
            ->filter(static fn (array $option): bool => $option['value'] !== '')
            ->unique('value')
            ->sortBy('label', SORT_NATURAL)
            ->values()
            ->all();
        $statuses = $values(clone $base, 'dispute.status');
        $outcomes = $values(clone $base, 'dispute.outcome_code');

        return [
            'type' => $types,
            'status' => array_map(static fn (string $value): array => [
                'value' => $value,
                'label' => LogisticsPayPalDispute::statusLabelFor($value),
            ], $statuses),
            'outcome' => array_map(static fn (string $value): array => [
                'value' => $value,
                'label' => LogisticsPayPalDispute::outcomeLabelFor($value),
            ], $outcomes),
        ];
    }

    private function disputeTypeKeyExpression(): string
    {
        return "CASE WHEN logistics_paypal_disputes.channel = 'ALERT' THEN 'ALERT' WHEN logistics_paypal_disputes.life_cycle_stage = 'INQUIRY' THEN 'INQUIRY' ELSE COALESCE(logistics_paypal_disputes.channel, '') END";
    }

    /** @param \Illuminate\Database\Eloquent\Builder<LogisticsPayPalDispute> $query */
    private function applyDisputeTypeFilter($query, string $type): void
    {
        $type = strtoupper(trim($type));

        if ($type === 'ALERT') {
            $query->where('logistics_paypal_disputes.channel', 'ALERT');

            return;
        }

        if ($type === 'INQUIRY') {
            $query->where('logistics_paypal_disputes.life_cycle_stage', 'INQUIRY')
                ->where(function ($nested): void {
                    $nested->whereNull('logistics_paypal_disputes.channel')
                        ->orWhere('logistics_paypal_disputes.channel', '<>', 'ALERT');
                });

            return;
        }

        $query->where('logistics_paypal_disputes.channel', $type)
            ->where(function ($nested): void {
                $nested->whereNull('logistics_paypal_disputes.life_cycle_stage')
                    ->orWhere('logistics_paypal_disputes.life_cycle_stage', '<>', 'INQUIRY');
            });
    }

    public function warehouseDetail(array $filters, string $productId, array $options): ?array
    {
        $key = $this->decodeProductId($productId);
        if ($key === null) {
            return null;
        }
        // Resolve the original (possibly padded) SKU strings using the covering SKU index.
        // Keep the full product-key predicate below to verify the mapping and all list filters.
        if (str_starts_with($key, 'tongtu-product-code:') || str_starts_with($key, 'shopify-sku:')) {
            $lookup = $this->database()->table('logistics_order_items')->distinct();
            $normalized = DB::raw('LOWER(TRIM(shopify_sku))');
            if (str_starts_with($key, 'tongtu-product-code:')) {
                $mapped = $this->database()->table('logistics_tongtu_sku_mappings')
                    ->where('status', LogisticsTongtuSkuMapping::STATUS_MATCHED)
                    ->whereRaw('LOWER(TRIM(tongtu_product_code)) = ?', [substr($key, strlen('tongtu-product-code:'))])
                    ->pluck('shopify_sku');
                $lookup->whereIn($normalized, $mapped);
            } else {
                $lookup->where($normalized, substr($key, strlen('shopify-sku:')));
            }
            $filters['warehouse_item_skus'] = $lookup->pluck('shopify_sku')->all();
        }
        $row = $this->lightweightProductCandidateQuery($filters, false, [$key])->first();
        if (!$row) {
            return null;
        }
        $this->hydrateTongtuProductMetadata(collect([$row]));
        $query = $this->baseItemQuery($filters)
            ->whereRaw($this->productKeyExpression('items', 'sku_mappings', $filters).' = ?', [$key])
            ->select(['items.id', 'items.tongtu_sku', 'items.shopify_sku', 'items.tongtu_product_name',
                'items.tongtu_product_code', 'items.product_image_url', 'items.sale_weight_gram'])
            ->selectRaw($this->detailVariantKeyExpression('items').' as variant_key');
        $this->applyDetailTextFilter($query, $options, ['items.tongtu_sku', 'items.shopify_sku',
            'items.tongtu_product_name', 'items.product_title', 'orders.store_name']);
        $query->orderBy('variant_key', ($options['direction'] ?? '') === 'asc' ? 'asc' : 'desc')->orderBy('items.id');

        $variants = $this->warehouseVariantRows($query->cursor());
        $total = count($variants);
        $perPage = max(1, (int) ($options['per_page'] ?? 10));
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) ($options['page'] ?? 1)), $lastPage);
        $offset = ($page - 1) * $perPage;
        $rows = array_values(array_slice($variants, $offset, $perPage));
        foreach ($rows as $index => $variant) {
            $rows[$index]['shopify_skus'] = collect($variant['shopify_skus'])->sort()->values()->all();
        }
        $this->fillRowWeightsFromMappings($rows);

        return [
            'tab' => 'variants',
            'product' => $this->productIdentity($row),
            'detail' => [
                'rows' => $rows, 'options' => [],
                'pagination' => [
                    'current_page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => $lastPage,
                    'from' => $total ? $offset + 1 : 0, 'to' => min($offset + $perPage, $total),
                ],
            ],
        ];
    }

    /** @param iterable<object> $items */
    private function warehouseVariantRows(iterable $items): array
    {
        // Keep only one entry per variant and unique Shopify SKU, even for high-volume products.
        $variants = [];
        foreach ($items as $item) {
            $id = $item->variant_key;
            $variants[$id] ??= [
                'tongtu_sku' => trim((string) $item->tongtu_sku) ?: __('logistics.common.not_available'),
                'shopify_skus' => [],
                'tongtu_product_name' => trim((string) $item->tongtu_product_name) ?: __('logistics.common.not_available'),
                'tongtu_product_code' => trim((string) $item->tongtu_product_code),
                'product_image_url' => null,
                'sale_weight_gram' => 0.0,
            ];
            $sku = trim((string) $item->shopify_sku);
            if ($sku) {
                $variants[$id]['shopify_skus'][$sku] = $sku;
            }
            $variants[$id]['product_image_url'] ??= trim((string) $item->product_image_url) ?: null;
            if (!$variants[$id]['sale_weight_gram'] && $item->sale_weight_gram > 0) {
                $variants[$id]['sale_weight_gram'] = (float) $item->sale_weight_gram;
            }
        }

        return $variants;
    }

    /**
     * @param array<string,mixed> $filters
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    private function variantDetailPage(array $filters, string $key, array $options): array
    {
        $aliExpress = $this->aliExpressProductId($key) !== null;
        $variantExpression = $this->detailVariantKeyExpression('items', $aliExpress);
        $query = $this->baseItemQuery($filters)
            ->whereRaw($this->productKeyExpression('items', 'sku_mappings', $filters).' = ?', [$key])
            ->selectRaw("{$variantExpression} as variant_key")
            ->groupByRaw($variantExpression);
        $this->applyDetailTextFilter($query, $options, $aliExpress ? ['items.shopify_sku', 'items.product_title', 'orders.store_name']
            : ['items.tongtu_sku', 'items.shopify_sku', 'items.tongtu_product_name', 'items.product_title', 'orders.store_name']);
        $this->applyDetailSort($query, 'variant_key', $options, 'variant_key');
        $page = $this->paginateDetailQuery($query, $options);
        $keys = $page['rows']
            ->map(static fn (object $row): string => (string) $row->variant_key)
            ->all();
        if ($keys === []) {
            return ['rows' => [], 'pagination' => $page['pagination'], 'options' => []];
        }

        $items = LogisticsOrderItem::query()
            ->with([
                'order',
                'order.paypalRefunds.disputeLinks.dispute',
                'order.paypalDisputes.refundLinks.refund',
                'order.creditCardRefunds',
            ])
            ->select('logistics_order_items.*')
            ->selectRaw('logistics_orders.store_name as statistics_store_name')
            ->selectRaw('logistics_orders.paid_at as statistics_order_created_at')
            ->join('logistics_orders', 'logistics_orders.id', '=', 'logistics_order_items.logistics_order_id')
            ->leftJoin('logistics_tongtu_sku_mappings as sku_mappings', DB::raw('LOWER(TRIM(logistics_order_items.shopify_sku))'), '=', 'sku_mappings.shopify_sku')
            ->whereNotNull('logistics_order_items.line_revenue_usd')
            ->whereRaw($this->productKeyExpression('logistics_order_items', 'sku_mappings', $filters).' = ?', [$key])
            ->whereIn(DB::raw($this->detailVariantKeyExpression('logistics_order_items', $aliExpress)), $keys);
        $this->applyBaseFilters($items, $filters, 'logistics_order_items', 'logistics_orders', 'sku_mappings');
        $groups = [];
        foreach ($items->get()->all() as $item) {
            $groups[$this->detailVariantKeyFromItem($item, $aliExpress)][] = $item;
        }
        foreach ($groups as $variantKey => $groupItems) {
            $metrics = $this->variantMetrics($groupItems, $aliExpress);
            $groups[$variantKey] = $metrics[0] ?? null;
        }

        $rows = array_values(array_filter(array_map(static fn (string $variantKey): ?array => $groups[$variantKey] ?? null, $keys)));
        if (!$aliExpress) {
            $this->fillRowWeightsFromMappings($rows);
        }

        return [
            'rows' => $rows,
            'pagination' => $page['pagination'],
            'options' => [],
        ];
    }

    /**
     * 详情行重量同样统一取 PCL 商品资料的产品重量，精确 SKU 匹配不到时按产品编号回落。
     *
     * @param list<array<string,mixed>> $rows
     */
    private function fillRowWeightsFromMappings(array &$rows): void
    {
        $skus = [];
        $codes = [];
        foreach ($rows as $row) {
            $sku = mb_strtolower(trim((string) ($row['tongtu_sku'] ?? '')));
            $code = mb_strtolower(trim((string) ($row['tongtu_product_code'] ?? '')));
            if ($sku !== '') {
                $skus[$sku] = $sku;
            }
            if ($code !== '') {
                $codes[$code] = $code;
            }
        }

        $weights = $this->lookupPclWeights($skus, $codes);
        if ($weights === null) {
            return;
        }

        [$bySku, $byCode] = $weights;
        foreach ($rows as $index => $row) {
            if ((float) ($row['sale_weight_gram'] ?? 0) > 0) {
                continue;
            }
            $sku = mb_strtolower(trim((string) ($row['tongtu_sku'] ?? '')));
            $code = mb_strtolower(trim((string) ($row['tongtu_product_code'] ?? '')));
            $weight = $bySku[$sku] ?? $byCode[$code] ?? null;
            if ($weight !== null) {
                $rows[$index]['sale_weight_gram'] = $weight;
            }
        }
    }

    /** @param array<string,mixed> $options */
    private function applyDetailTextFilter(object $query, array $options, array $columns): void
    {
        $keyword = trim((string) ($options['keyword'] ?? ''));
        if ($keyword === '') {
            return;
        }
        $like = '%'.$this->escapeLike($keyword).'%';
        $query->where(function ($nested) use ($columns, $like): void {
            foreach ($columns as $index => $column) {
                if ($index === 0) $nested->where($column, 'like', $like);
                else $nested->orWhere($column, 'like', $like);
            }
        });
    }

    /** @param array<string,mixed> $options */
    private function applyDetailSort(object $query, string $column, array $options, string $tieBreaker): void
    {
        $direction = ($options['direction'] ?? '') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($column, $direction)->orderBy($tieBreaker, $direction);
    }

    /**
     * @param array<string,mixed> $options
     * @return array{rows:Collection<int,object>,pagination:array<string,int>}
     */
    private function paginateDetailQuery(object $query, array $options): array
    {
        $perPage = in_array((int) ($options['per_page'] ?? 10), [5, 10, 20, 50, 100], true) ? (int) $options['per_page'] : 10;
        $countQuery = clone $query;
        if (method_exists($countQuery, 'reorder')) {
            $countQuery->reorder();
        }
        if ($countQuery instanceof \Illuminate\Database\Eloquent\Builder) {
            $countQuery = $countQuery->toBase();
        }
        $total = $this->database()->query()->fromSub($countQuery, 'detail_page_count')->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) ($options['page'] ?? 1)), $lastPage);
        $rows = $query->forPage($page, $perPage)->get();

        return [
            'rows' => $rows,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
                'from' => $total === 0 ? 0 : (($page - 1) * $perPage) + 1,
                'to' => min($page * $perPage, $total),
            ],
        ];
    }

    private function detailVariantKeyExpression(string $alias, bool $aliExpress = false): string
    {
        $tongtu = $aliExpress ? '' : "WHEN NULLIF(TRIM({$alias}.tongtu_sku), '') IS NOT NULL THEN CONCAT('tongtu:', LOWER(TRIM({$alias}.tongtu_sku))) ";
        $shopifySku = $aliExpress ? "HEX(TRIM({$alias}.shopify_sku))" : "LOWER(TRIM({$alias}.shopify_sku))";

        return "CASE ".$tongtu
            . "WHEN NULLIF(TRIM({$alias}.shopify_sku), '') IS NOT NULL THEN CONCAT('shopify:', {$shopifySku}) "
            . "ELSE CONCAT('item:', {$alias}.id) END";
    }

    private function detailVariantKeyFromItem(LogisticsOrderItem $item, bool $aliExpress = false): string
    {
        $tongtuSku = trim((string) $item->tongtu_sku);
        if (!$aliExpress && $tongtuSku !== '') {
            return 'tongtu:'.mb_strtolower($tongtuSku);
        }

        $shopifySku = trim((string) $item->shopify_sku);
        if ($shopifySku !== '') {
            return 'shopify:'.($aliExpress ? strtoupper(bin2hex($shopifySku)) : mb_strtolower($shopifySku));
        }

        return 'item:'.(int) $item->getKey();
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * @param array<string,mixed> $filters
     * @return Collection<int,LogisticsOrderItem>
     */
    private function detailItemsForProduct(array $filters, string $key): Collection
    {
        $query = LogisticsOrderItem::query()
            ->with([
                'order',
                'order.paypalRefunds.disputeLinks.dispute',
                'order.paypalDisputes.refundLinks.refund',
                'order.creditCardRefunds',
            ])
            ->select('logistics_order_items.*')
            ->selectRaw('logistics_orders.store_name as statistics_store_name')
            ->selectRaw('logistics_orders.paid_at as statistics_order_created_at')
            ->selectRaw('logistics_orders.shopify_order_number as statistics_shopify_order_number')
            ->selectRaw('logistics_orders.bill_number as statistics_bill_number')
            ->join('logistics_orders', 'logistics_orders.id', '=', 'logistics_order_items.logistics_order_id')
            ->leftJoin('logistics_tongtu_sku_mappings as sku_mappings', DB::raw('LOWER(TRIM(logistics_order_items.shopify_sku))'), '=', 'sku_mappings.shopify_sku')
            ->whereNotNull('logistics_order_items.line_revenue_usd')
            ->whereRaw($this->productKeyExpression('logistics_order_items', 'sku_mappings', $filters).' = ?', [$key]);
        $this->applyBaseFilters($query, $filters, 'logistics_order_items', 'logistics_orders', 'sku_mappings');

        return $query->orderBy('logistics_order_items.id')->get();
    }

    private function fillPagePaymentStatistics(Collection $candidates, array $filters, array $productKeys): Collection
    {
        if ($candidates->isEmpty()) {
            return $candidates;
        }

        $orders = $this->productOrderStatisticsQuery($filters, false, $productKeys);
        $statistics = $this->withPaymentRates($orders)->get()->keyBy('product_key');

        return $candidates
            ->map(static function (object $candidate) use ($statistics): ?object {
                $payment = $statistics->get($candidate->product_key);

                return $payment === null ? null : (object) [...(array) $candidate, ...(array) $payment];
            })
            ->filter()
            ->values();
    }

    /** @param array<string,mixed> $filters */
    private function productStatisticsQuery(array $filters, bool $withOverviewModules = true, ?array $productKeys = null): Builder
    {
        $itemStatistics = $this->itemAggregateQuery($filters, $productKeys);
        $orderStatistics = $this->productOrderStatisticsQuery($filters, $withOverviewModules, $productKeys);
        $query = $this->database()->query()
            ->fromSub($itemStatistics, 'item_statistics')
            ->join('logistics_order_items as first_item', 'first_item.id', '=', 'item_statistics.first_item_id')
            ->leftJoin('logistics_order_items as image_item', 'image_item.id', '=', 'item_statistics.image_item_id')
            ->leftJoinSub($orderStatistics, 'order_statistics', 'order_statistics.product_key', '=', 'item_statistics.product_key')
            ->select([
                'item_statistics.product_key',
                'item_statistics.first_item_id',
                'item_statistics.latest_order_at',
                'item_statistics.latest_order_id',
                'item_statistics.store_names',
                'item_statistics.shop_count',
                'item_statistics.tongtu_skus',
                'item_statistics.tongtu_variant_count',
                'item_statistics.sales',
                'item_statistics.revenue',
                'first_item.product_title',
                'first_item.tongtu_product_name',
                'first_item.tongtu_product_code',
                'first_item.tongtu_sku',
                'first_item.shopify_sku',
            ])
            ->selectRaw("COALESCE(NULLIF(TRIM(first_item.product_image_url), ''), NULLIF(TRIM(image_item.product_image_url), '')) as product_image_url")
            ->selectRaw('COALESCE(order_statistics.paypal_refund_amount, 0) as paypal_refund_amount')
            ->selectRaw('COALESCE(order_statistics.paypal_refund_count, 0) as paypal_refund_count')
            ->selectRaw('COALESCE(order_statistics.paypal_refund_order_count, 0) as paypal_refund_order_count')
            ->selectRaw('COALESCE(order_statistics.paypal_order_count, 0) as paypal_order_count')
            ->selectRaw('COALESCE(order_statistics.paypal_dispute_count, 0) as paypal_dispute_count')
            ->selectRaw('COALESCE(order_statistics.paypal_dispute_order_count, 0) as paypal_dispute_order_count')
            ->selectRaw('COALESCE(order_statistics.credit_card_refund_amount, 0) as credit_card_refund_amount')
            ->selectRaw('COALESCE(order_statistics.credit_card_refund_count, 0) as credit_card_refund_count')
            ->selectRaw('COALESCE(order_statistics.credit_card_refund_order_count, 0) as credit_card_refund_order_count')
            ->selectRaw('COALESCE(order_statistics.credit_card_order_count, 0) as credit_card_order_count')
            ->selectRaw('COALESCE(order_statistics.combined_refund_order_count, 0) as combined_refund_order_count')
            ->selectRaw('COALESCE(order_statistics.paid_order_count, 0) as paid_order_count')
            ->selectRaw('COALESCE(order_statistics.order_count, 0) as order_count');

        if ($withOverviewModules) {
            $query
                ->selectRaw('COALESCE(order_statistics.shipped_order_count, 0) as shipped_order_count')
                ->selectRaw('COALESCE(order_statistics.delivered_order_count, 0) as delivered_order_count')
                ->selectRaw('COALESCE(order_statistics.paypal_module_unit_count, 0) as paypal_module_unit_count')
                ->selectRaw('COALESCE(order_statistics.paypal_module_revenue, 0) as paypal_module_revenue')
                ->selectRaw('COALESCE(order_statistics.paypal_module_order_count, 0) as paypal_module_order_count')
                ->selectRaw('COALESCE(order_statistics.paypal_module_refund_amount, 0) as paypal_module_refund_amount')
                ->selectRaw('COALESCE(order_statistics.paypal_module_refund_count, 0) as paypal_module_refund_count')
                ->selectRaw('COALESCE(order_statistics.paypal_module_dispute_count, 0) as paypal_module_dispute_count')
                ->selectRaw('COALESCE(order_statistics.paypal_module_dispute_order_count, 0) as paypal_module_dispute_order_count')
                ->selectRaw('COALESCE(order_statistics.paypal_module_dispute_amount, 0) as paypal_module_dispute_amount')
                ->selectRaw('COALESCE(order_statistics.paypal_module_shipped_order_count, 0) as paypal_module_shipped_order_count')
                ->selectRaw('COALESCE(order_statistics.paypal_module_delivered_order_count, 0) as paypal_module_delivered_order_count')
                ->selectRaw('COALESCE(order_statistics.credit_card_module_unit_count, 0) as credit_card_module_unit_count')
                ->selectRaw('COALESCE(order_statistics.credit_card_module_revenue, 0) as credit_card_module_revenue')
                ->selectRaw('COALESCE(order_statistics.credit_card_module_order_count, 0) as credit_card_module_order_count')
                ->selectRaw('COALESCE(order_statistics.credit_card_module_refund_amount, 0) as credit_card_module_refund_amount')
                ->selectRaw('COALESCE(order_statistics.credit_card_module_refund_count, 0) as credit_card_module_refund_count')
                ->selectRaw('COALESCE(order_statistics.credit_card_module_chargeback_count, 0) as credit_card_module_chargeback_count')
                ->selectRaw('COALESCE(order_statistics.credit_card_module_chargeback_order_count, 0) as credit_card_module_chargeback_order_count')
                ->selectRaw('COALESCE(order_statistics.credit_card_module_chargeback_amount, 0) as credit_card_module_chargeback_amount')
                ->selectRaw('COALESCE(order_statistics.credit_card_module_customer_service_refund_count, 0) as credit_card_module_customer_service_refund_count')
                ->selectRaw('COALESCE(order_statistics.credit_card_module_customer_service_refund_amount, 0) as credit_card_module_customer_service_refund_amount')
                ->selectRaw('COALESCE(order_statistics.credit_card_module_dispute_refund_count, 0) as credit_card_module_dispute_refund_count')
                ->selectRaw('COALESCE(order_statistics.credit_card_module_dispute_refund_amount, 0) as credit_card_module_dispute_refund_amount')
                ->selectRaw('COALESCE(order_statistics.credit_card_module_shipped_order_count, 0) as credit_card_module_shipped_order_count')
                ->selectRaw('COALESCE(order_statistics.credit_card_module_delivered_order_count, 0) as credit_card_module_delivered_order_count');
        }

        $result = $this->database()->query()->fromSub($this->withPaymentRates($query), 'product_statistics')->select('product_statistics.*');
        if (!empty($filters['require_tongtu_match'])) {
            $result->where('product_statistics.product_key', 'like', 'tongtu-product-code:%');
        }
        if (!empty($filters['only_abnormal'])) {
            $result->where(function (Builder $query): void {
                $query->where('product_statistics.combined_refund_order_count', '>', 0)
                    ->orWhere('product_statistics.paypal_dispute_count', '>', 0);
            });
        }

        return $result;
    }

    private function withPaymentRates(Builder $query): Builder
    {
        return $this->database()->query()
            ->fromSub($query, 'product_data')
            ->select('product_data.*')
            ->selectRaw('(product_data.paypal_refund_amount + product_data.credit_card_refund_amount) as actual_refunds')
            ->selectRaw('CASE WHEN product_data.paypal_order_count > 0 THEN product_data.paypal_refund_order_count / product_data.paypal_order_count * 100 ELSE 0 END as paypal_refund_rate')
            ->selectRaw('CASE WHEN product_data.paypal_order_count > 0 THEN product_data.paypal_dispute_order_count / product_data.paypal_order_count * 100 ELSE 0 END as paypal_dispute_rate')
            ->selectRaw('CASE WHEN product_data.credit_card_order_count > 0 THEN product_data.credit_card_refund_order_count / product_data.credit_card_order_count * 100 ELSE 0 END as credit_card_refund_rate')
            ->selectRaw('CASE WHEN product_data.paid_order_count > 0 THEN product_data.combined_refund_order_count / product_data.paid_order_count * 100 ELSE 0 END as combined_refund_rate');
    }

    /**
     * The primary list selector deliberately only uses item-level data. It is
     * enough to find and order a page of products, while the payment-heavy
     * statistics are fetched afterwards for just that page.
     *
     * @param array<string,mixed> $filters
     */
    private function lightweightProductCandidateQuery(array $filters, bool $omitVariantDetails = false, ?array $productKeys = null): Builder
    {
        $itemStatistics = $this->itemAggregateQuery($filters, $productKeys, $omitVariantDetails);

        return $this->database()->query()
            ->fromSub($itemStatistics, 'item_statistics')
            ->join('logistics_order_items as first_item', 'first_item.id', '=', 'item_statistics.first_item_id')
            ->leftJoin('logistics_order_items as image_item', 'image_item.id', '=', 'item_statistics.image_item_id')
            ->select([
                'item_statistics.product_key',
                'item_statistics.first_item_id',
                'item_statistics.latest_order_at',
                'item_statistics.store_names',
                'item_statistics.shop_count',
                'item_statistics.sales',
                'item_statistics.revenue',
                'first_item.product_title',
                'first_item.tongtu_product_name',
                'first_item.tongtu_product_code',
                'first_item.tongtu_sku',
                'first_item.shopify_sku',
            ])
            ->when(!$omitVariantDetails, fn (Builder $query) => $query->addSelect([
                'item_statistics.latest_order_id', 'item_statistics.tongtu_skus', 'item_statistics.tongtu_variant_count',
            ]))
            ->selectRaw("COALESCE(NULLIF(TRIM(first_item.product_image_url), ''), NULLIF(TRIM(image_item.product_image_url), '')) as product_image_url");
    }

    /** @param list<string>|Builder $productKeys */
    public function relatedOrderCountsQuery(array $filters, array|Builder $productKeys): Builder
    {
        $key = $this->productKeyExpression('items', 'sku_mappings', $filters);

        return $this->baseItemQuery($filters)
            ->whereIn(DB::raw($key), $productKeys)
            ->selectRaw("{$key} as product_key")
            ->selectRaw('COUNT(DISTINCT orders.id) as order_count')
            ->groupByRaw($key);
    }

    private function metricCandidateQuery(array $filters): Builder
    {
        $key = $this->productKeyExpression('items', 'sku_mappings', $filters);
        $items = $this->baseItemQuery($filters)
            ->selectRaw("{$key} as product_key")
            ->selectRaw('MIN(items.id) as first_item_id')
            ->selectRaw('MAX(COALESCE(orders.order_created_at, orders.paid_at, orders.created_at)) as latest_order_at')
            ->when(!empty($filters['skip_product_store_aggregates']),
                fn (Builder $query) => $query->selectRaw('0 as shop_count'),
                fn (Builder $query) => $query->selectRaw("COUNT(DISTINCT COALESCE(NULLIF(TRIM(orders.store_name), ''), '__unassigned__')) as shop_count"))
            ->selectRaw('SUM(COALESCE(items.quantity, 0)) as sales')
            ->selectRaw('SUM(COALESCE(items.line_revenue_usd, 0)) as revenue')
            ->groupByRaw($key);

        return $this->database()->query()->fromSub($items, 'items')
            ->join('logistics_order_items as first_item', 'first_item.id', '=', 'items.first_item_id')
            ->select(['items.*', 'first_item.product_title', 'first_item.tongtu_product_name', 'first_item.tongtu_product_code']);
    }

    /**
     * @param array<string,mixed> $filters
     * @param list<string>|null $productKeys
     */
    private function itemAggregateQuery(array $filters, ?array $productKeys = null, bool $omitVariantDetails = false): Builder
    {
        $key = $this->productKeyExpression('items', 'sku_mappings', $filters);
        $query = $this->baseItemQuery($filters);
        if ($productKeys !== null) {
            $query->whereIn(DB::raw($key), $productKeys);
        }

        $query
            ->selectRaw("{$key} as product_key")
            ->selectRaw('MIN(items.id) as first_item_id')
            ->selectRaw('MAX(COALESCE(orders.order_created_at, orders.paid_at, orders.created_at)) as latest_order_at')
            ->selectRaw("MIN(CASE WHEN NULLIF(TRIM(items.product_image_url), '') IS NOT NULL THEN items.id END) as image_item_id")
            ->selectRaw('SUM(COALESCE(items.quantity, 0)) as sales')
            ->selectRaw('SUM(COALESCE(items.line_revenue_usd, 0)) as revenue')
            ->groupByRaw($key);

        if (!empty($filters['skip_product_store_aggregates'])) {
            $query->selectRaw('NULL as store_names, 0 as shop_count');
        } else {
            $store = "COALESCE(NULLIF(TRIM(orders.store_name), ''), '__unassigned__')";
            $query->selectRaw("GROUP_CONCAT(DISTINCT {$store} ORDER BY {$store} SEPARATOR 0x1F) as store_names")
                ->selectRaw("COUNT(DISTINCT {$store}) as shop_count");
        }

        if (!$omitVariantDetails) {
            $variantSku = "COALESCE(NULLIF(TRIM(sku_mappings.tongtu_sku), ''), NULLIF(TRIM(items.tongtu_sku), ''), NULLIF(TRIM(items.shopify_sku), ''), '未填写 SKU')";
            $variantKey = $variantSku;
            if (!empty($filters['include_aliexpress_products'])) {
                $variantSku = "CASE WHEN items.aliexpress_product_id IS NOT NULL THEN items.shopify_sku ELSE {$variantSku} END";
                $variantKey = "CASE WHEN items.aliexpress_product_id IS NOT NULL THEN HEX(TRIM(items.shopify_sku)) ELSE {$variantKey} END";
            }
            $query
                ->selectRaw('SUBSTRING_INDEX(GROUP_CONCAT(orders.id ORDER BY COALESCE(orders.order_created_at, orders.paid_at, orders.created_at) DESC, orders.id DESC SEPARATOR 0x1F), 0x1F, 1) as latest_order_id')
                ->selectRaw("GROUP_CONCAT(DISTINCT CONCAT({$variantSku}, '|', CAST(ROUND(COALESCE(items.sale_weight_gram, 0), 2) AS CHAR)) ORDER BY {$variantSku} SEPARATOR 0x1F) as tongtu_skus")
                ->selectRaw("COUNT(DISTINCT {$variantKey}) as tongtu_variant_count");
        }

        return $query;
    }

    /**
     * Product statistics intentionally uses current Tongtu primary pictures.
     * Shopify pictures remain exclusive to the logistics order list.
     *
     * @param Collection<int,object> $rows
     */
    private function hydrateTongtuProductMetadata(Collection $rows): void
    {
        $rows = $rows->reject(fn (object $row): bool => $this->aliExpressProductId((string) $row->product_key) !== null);
        if ($rows->isEmpty()) {
            return;
        }

        $productCodes = $rows->map(function (object $row): string {
            $key = (string) ($row->product_key ?? '');
            if (str_starts_with($key, 'tongtu-product-code:')) {
                return mb_strtolower(trim(substr($key, strlen('tongtu-product-code:'))));
            }

            return mb_strtolower(trim((string) ($row->tongtu_product_code ?? '')));
        })
            ->filter()->unique()->values()->all();
        $shopifySkus = $rows->map(static fn (object $row): string => mb_strtolower(trim((string) ($row->shopify_sku ?? ''))))
            ->filter()->unique()->values()->all();
        if ($productCodes === [] && $shopifySkus === []) {
            foreach ($rows as $row) {
                $row->product_image_url = $row->product_image_url ?: null;
                $row->match_status = LogisticsTongtuSkuMapping::STATUS_UNMATCHED;
                $row->match_status_label = $this->matchStatusLabel($row->match_status);
            }

            return;
        }

        $mappings = LogisticsTongtuSkuMapping::query()
            ->where(function ($query) use ($productCodes, $shopifySkus): void {
                if ($productCodes !== []) {
                    $query->whereIn(DB::raw("LOWER(TRIM(tongtu_product_code))"), $productCodes);
                }
                if ($shopifySkus !== []) {
                    $method = $productCodes === [] ? 'whereIn' : 'orWhereIn';
                    $query->{$method}(DB::raw("LOWER(TRIM(shopify_sku))"), $shopifySkus);
                }
            })
            ->orderByDesc('last_synced_at')
            ->orderByDesc('id')
            ->get();

        $byProductCode = [];
        $byShopifySku = [];
        foreach ($mappings as $mapping) {
            $productCode = mb_strtolower(trim((string) $mapping->tongtu_product_code));
            $shopifySku = mb_strtolower(trim((string) $mapping->shopify_sku));
            if ($productCode !== '') {
                $byProductCode[$productCode] ??= $mapping;
            }
            if ($shopifySku !== '') {
                $byShopifySku[$shopifySku] ??= $mapping;
            }
        }

        foreach ($rows as $row) {
            $key = (string) ($row->product_key ?? '');
            $productCode = str_starts_with($key, 'tongtu-product-code:')
                ? mb_strtolower(trim(substr($key, strlen('tongtu-product-code:'))))
                : mb_strtolower(trim((string) ($row->tongtu_product_code ?? '')));
            $shopifySku = mb_strtolower(trim((string) ($row->shopify_sku ?? '')));
            // The match-status filter is evaluated against the current
            // Shopify SKU mapping.  A PCL can contain several variants and
            // one of its other SKU mappings may already be matched, so using
            // the PCL mapping first would incorrectly render a failed SKU as
            // "matched" in a failed/queued/conflict result set.
            //
            // Keep the PCL lookup only as a fallback for legacy order rows
            // that have no Shopify SKU mapping record.
            $mapping = $byShopifySku[$shopifySku] ?? $byProductCode[$productCode] ?? null;

            if ($mapping?->status === LogisticsTongtuSkuMapping::STATUS_MATCHED) {
                $row->tongtu_product_code = $mapping->tongtu_product_code;
                $row->tongtu_sku = $mapping->tongtu_sku;
                $row->tongtu_product_name = $mapping->tongtu_product_packing_name ?: $mapping->tongtu_product_name;
            } elseif (str_starts_with($key, 'shopify-sku:')) {
                // Do not inherit a legacy PCL after a mapping was reset or failed.
                $row->tongtu_product_code = null;
                $row->tongtu_sku = null;
                $row->tongtu_product_name = null;
            }

            $row->product_image_url = $mapping?->status === LogisticsTongtuSkuMapping::STATUS_MATCHED
                && filled($mapping->tongtu_primary_image_url)
                // 优先用通途货品图；通途没匹配上或没图时，保留订单行自带的
                // Shopify 货品图，避免列表出现无图。
                ? (string) $mapping->tongtu_primary_image_url
                : ($row->product_image_url ?: null);
            $row->match_status = $mapping?->status ?: LogisticsTongtuSkuMapping::STATUS_UNMATCHED;
            $row->match_status_label = $this->matchStatusLabel((string) $row->match_status);
        }
    }

    /** @return list<array<string,mixed>> */
    private function currentPclProductData(array $product): array
    {
        $productCode = mb_strtolower(trim((string) ($product['product_code'] ?? '')));
        if ($productCode === '') {
            return [];
        }

        return LogisticsTongtuSkuMapping::query()
            ->where('status', LogisticsTongtuSkuMapping::STATUS_MATCHED)
            ->whereRaw("LOWER(TRIM(tongtu_product_code)) = ?", [$productCode])
            ->orderBy('tongtu_sku')
            ->orderBy('shopify_sku')
            ->get()
            ->map(fn (LogisticsTongtuSkuMapping $mapping): array => [
                'shopify_sku' => $mapping->shopify_sku,
                'tongtu_sku' => $mapping->tongtu_sku,
                'product_name' => $mapping->tongtu_product_packing_name ?: $mapping->tongtu_product_name,
                'goods_weight_gram' => $mapping->goods_weight_gram,
                'package_weight_gram' => $mapping->package_weight_gram,
                'goods_current_cost_cny' => $mapping->goods_current_cost_cny,
                'goods_average_cost_cny' => $mapping->goods_average_cost_cny,
                'package_cost_cny' => $mapping->package_cost_cny,
                'product_guide_cost_cny' => $mapping->product_guide_cost_cny,
                'product_dimensions' => $this->dimensions($mapping->product_length_cm, $mapping->product_width_cm, $mapping->product_height_cm),
                'package_dimensions' => $this->dimensions($mapping->package_length_cm, $mapping->package_width_cm, $mapping->package_height_cm),
                'tongtu_updated_at' => $this->dateTime($mapping->tongtu_updated_at),
                'last_synced_at' => $this->dateTime($mapping->last_synced_at),
            ])
            ->all();
    }

    private function dimensions(mixed $length, mixed $width, mixed $height): ?string
    {
        $values = array_map(fn ($value): ?float => $this->number($value), [$length, $width, $height]);
        if (in_array(null, $values, true)) {
            return null;
        }

        return implode(' × ', array_map(static fn (float $value): string => rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.'), $values)).' cm';
    }

    private function matchStatusLabel(string $status): string
    {
        return __('logistics.product_statistics.mapping.statuses.'.(in_array($status, [
            LogisticsTongtuSkuMapping::STATUS_MATCHED,
            LogisticsTongtuSkuMapping::STATUS_QUEUED,
            LogisticsTongtuSkuMapping::STATUS_NOT_FOUND,
            LogisticsTongtuSkuMapping::STATUS_CONFLICT,
            LogisticsTongtuSkuMapping::STATUS_FAILED,
            LogisticsTongtuSkuMapping::STATUS_UNMATCHED,
        ], true) ? $status : LogisticsTongtuSkuMapping::STATUS_UNMATCHED));
    }

    /** @param array<string,mixed> $filters */
    public function paymentOrderTotals(array $filters, array $productKeys): object
    {
        return $this->productOrderStatisticsQuery($filters, false, $productKeys, acrossProducts: true)->first() ?? (object) [];
    }

    private function productOrderStatisticsQuery(array $filters, bool $withOverviewModules = true, ?array $productKeys = null, bool $acrossProducts = false): Builder
    {
        $usePaymentType = !empty($filters['use_payment_type']);
        $useStoredCardMethod = !$withOverviewModules && ($filters['date_mode'] ?? '') === 'placed';
        $orders = $this->productOrderQuery($filters, $withOverviewModules, $productKeys, includeShopifyPayload: !$usePaymentType && !$useStoredCardMethod, acrossProducts: $acrossProducts);
        $paypalRefunds = $this->paypalRefundAggregateQuery($filters);
        $paypalDisputes = $this->paypalDisputeAggregateQuery($withOverviewModules, $filters);
        $creditCardRefunds = $this->creditCardRefundAggregateQuery();
        $paid = '(product_orders.paid_at IS NOT NULL OR COALESCE(product_orders.paid_amount_usd, 0) > 0)';
        $actualPaypal = "(product_orders.paypal_account_id IS NOT NULL AND product_orders.paypal_association_source = 'actual_transaction')";
        $creditCardTag = "(CASE WHEN JSON_VALID(COALESCE(product_orders.shopify_payload, '')) THEN JSON_SEARCH(JSON_EXTRACT(product_orders.shopify_payload, '$.tags'), 'one', '%CreditCardBy%') ELSE NULL END IS NOT NULL)";
        $creditCard = $usePaymentType
            ? "(product_orders.payment_type = 'credit_card')"
            : ($useStoredCardMethod ? "(product_orders.payment_method = 'cc')" : $creditCardTag);
        $paypal = $usePaymentType ? "(product_orders.payment_type = 'paypal')" : $actualPaypal;
        $paypalEvents = $usePaymentType ? "({$paypal} AND {$actualPaypal})" : $actualPaypal;
        $paidChannels = $usePaymentType ? "({$paid} AND ({$paypal} OR {$creditCard}))" : $paid;
        $combinedRefund = $usePaymentType
            ? "(({$paypalEvents} AND COALESCE(paypal_refunds.refund_count, 0) > 0) OR ({$creditCard} AND COALESCE(credit_card_refunds.refund_count, 0) > 0))"
            : '(COALESCE(paypal_refunds.refund_count, 0) > 0 OR COALESCE(credit_card_refunds.refund_count, 0) > 0)';
        $cardRefundAmount = $usePaymentType ? "CASE WHEN {$creditCard} THEN COALESCE(credit_card_refunds.refund_amount, 0) ELSE 0 END" : 'COALESCE(credit_card_refunds.refund_amount, 0)';
        $cardRefundCount = $usePaymentType ? "CASE WHEN {$creditCard} THEN COALESCE(credit_card_refunds.refund_count, 0) ELSE 0 END" : 'COALESCE(credit_card_refunds.refund_count, 0)';
        $query = $this->database()->query()
            ->fromSub($orders, 'product_orders')
            ->leftJoinSub($paypalRefunds, 'paypal_refunds', function ($join): void {
                $join->on('paypal_refunds.logistics_order_id', '=', 'product_orders.order_id')
                    ->on('paypal_refunds.logistics_paypal_account_id', '=', 'product_orders.paypal_account_id');
            })
            ->leftJoinSub($paypalDisputes, 'paypal_disputes', function ($join): void {
                $join->on('paypal_disputes.logistics_order_id', '=', 'product_orders.order_id')
                    ->on('paypal_disputes.logistics_paypal_account_id', '=', 'product_orders.paypal_account_id');
            })
            ->leftJoinSub($creditCardRefunds, 'credit_card_refunds', 'credit_card_refunds.logistics_order_id', '=', 'product_orders.order_id')
            ->select('product_orders.product_key');

        if ($withOverviewModules) {
            $query->leftJoinSub(
                $this->creditCardReasonAggregateQuery(self::CREDIT_CARD_ALERT_REASON_KEYWORDS),
                'credit_card_chargebacks',
                'credit_card_chargebacks.logistics_order_id',
                '=',
                'product_orders.order_id',
            );
            $query->leftJoinSub(
                $this->creditCardReasonAggregateQuery(self::CREDIT_CARD_CUSTOMER_SERVICE_REASON_KEYWORDS),
                'credit_card_customer_service_refunds',
                'credit_card_customer_service_refunds.logistics_order_id',
                '=',
                'product_orders.order_id',
            );
            $query->leftJoinSub(
                $this->creditCardReasonAggregateQuery(self::CREDIT_CARD_DISPUTE_REASON_KEYWORDS),
                'credit_card_dispute_refunds',
                'credit_card_dispute_refunds.logistics_order_id',
                '=',
                'product_orders.order_id',
            );

            $paypalModule = $usePaymentType ? "({$paid} AND {$paypal})" : "({$actualPaypal} AND NOT {$creditCardTag})";
            $paypalModuleEvents = $usePaymentType ? "({$paid} AND {$paypalEvents})" : $paypalModule;
            $cardModule = $usePaymentType ? "({$paid} AND {$creditCard})" : $creditCard;
            $quote = fn (string $value): string => $this->database()->getPdo()->quote($value);
            $shipped = 'product_orders.logistics_status IN ('.implode(', ', array_map($quote, [
                LogisticsOrder::LOGISTICS_IN_TRANSIT,
                LogisticsOrder::LOGISTICS_EXCEPTION,
                LogisticsOrder::LOGISTICS_DELIVERED,
            ])).')';
            $delivered = 'product_orders.logistics_status = '.$quote(LogisticsOrder::LOGISTICS_DELIVERED);

            $query
                ->selectRaw("SUM(CASE WHEN {$shipped} THEN 1 ELSE 0 END) as shipped_order_count")
                ->selectRaw("SUM(CASE WHEN {$delivered} THEN 1 ELSE 0 END) as delivered_order_count")
                ->selectRaw("SUM(CASE WHEN {$paypalModule} THEN COALESCE(product_orders.unit_count, 0) ELSE 0 END) as paypal_module_unit_count")
                ->selectRaw("SUM(CASE WHEN {$paypalModule} THEN COALESCE(product_orders.revenue, 0) ELSE 0 END) as paypal_module_revenue")
                ->selectRaw("SUM(CASE WHEN {$paypalModule} THEN 1 ELSE 0 END) as paypal_module_order_count")
                ->selectRaw("SUM(CASE WHEN {$paypalModuleEvents} THEN COALESCE(paypal_refunds.refund_amount, 0) ELSE 0 END) as paypal_module_refund_amount")
                ->selectRaw("SUM(CASE WHEN {$paypalModuleEvents} THEN COALESCE(paypal_refunds.refund_count, 0) ELSE 0 END) as paypal_module_refund_count")
                ->selectRaw("SUM(CASE WHEN {$paypalModuleEvents} THEN COALESCE(paypal_disputes.dispute_count, 0) ELSE 0 END) as paypal_module_dispute_count")
                ->selectRaw("SUM(CASE WHEN {$paypalModuleEvents} AND COALESCE(paypal_disputes.dispute_count, 0) > 0 THEN 1 ELSE 0 END) as paypal_module_dispute_order_count")
                ->selectRaw("SUM(CASE WHEN {$paypalModuleEvents} THEN COALESCE(paypal_disputes.dispute_amount, 0) ELSE 0 END) as paypal_module_dispute_amount")
                ->selectRaw("SUM(CASE WHEN {$paypalModule} AND {$shipped} THEN 1 ELSE 0 END) as paypal_module_shipped_order_count")
                ->selectRaw("SUM(CASE WHEN {$paypalModule} AND {$delivered} THEN 1 ELSE 0 END) as paypal_module_delivered_order_count")
                ->selectRaw("SUM(CASE WHEN {$cardModule} THEN COALESCE(product_orders.unit_count, 0) ELSE 0 END) as credit_card_module_unit_count")
                ->selectRaw("SUM(CASE WHEN {$cardModule} THEN COALESCE(product_orders.revenue, 0) ELSE 0 END) as credit_card_module_revenue")
                ->selectRaw("SUM(CASE WHEN {$cardModule} THEN 1 ELSE 0 END) as credit_card_module_order_count")
                ->selectRaw("SUM(CASE WHEN {$cardModule} THEN COALESCE(credit_card_refunds.refund_amount, 0) ELSE 0 END) as credit_card_module_refund_amount")
                ->selectRaw("SUM(CASE WHEN {$cardModule} THEN COALESCE(credit_card_refunds.refund_count, 0) ELSE 0 END) as credit_card_module_refund_count")
                ->selectRaw("SUM(CASE WHEN {$cardModule} THEN COALESCE(credit_card_chargebacks.chargeback_count, 0) ELSE 0 END) as credit_card_module_chargeback_count")
                ->selectRaw("SUM(CASE WHEN {$cardModule} AND COALESCE(credit_card_chargebacks.chargeback_count, 0) > 0 THEN 1 ELSE 0 END) as credit_card_module_chargeback_order_count")
                ->selectRaw("SUM(CASE WHEN {$cardModule} THEN COALESCE(credit_card_chargebacks.chargeback_amount, 0) ELSE 0 END) as credit_card_module_chargeback_amount")
                ->selectRaw("SUM(CASE WHEN {$cardModule} THEN COALESCE(credit_card_customer_service_refunds.chargeback_count, 0) ELSE 0 END) as credit_card_module_customer_service_refund_count")
                ->selectRaw("SUM(CASE WHEN {$cardModule} THEN COALESCE(credit_card_customer_service_refunds.chargeback_amount, 0) ELSE 0 END) as credit_card_module_customer_service_refund_amount")
                ->selectRaw("SUM(CASE WHEN {$cardModule} THEN COALESCE(credit_card_dispute_refunds.chargeback_count, 0) ELSE 0 END) as credit_card_module_dispute_refund_count")
                ->selectRaw("SUM(CASE WHEN {$cardModule} THEN COALESCE(credit_card_dispute_refunds.chargeback_amount, 0) ELSE 0 END) as credit_card_module_dispute_refund_amount")
                ->selectRaw("SUM(CASE WHEN {$cardModule} AND {$shipped} THEN 1 ELSE 0 END) as credit_card_module_shipped_order_count")
                ->selectRaw("SUM(CASE WHEN {$cardModule} AND {$delivered} THEN 1 ELSE 0 END) as credit_card_module_delivered_order_count");
        }

        return $query
            ->selectRaw('COUNT(*) as order_count')
            ->when($acrossProducts, fn (Builder $query) => $query->selectRaw('SUM(product_orders.matched_revenue) as revenue'))
            ->selectRaw("SUM(CASE WHEN {$paidChannels} THEN 1 ELSE 0 END) as paid_order_count")
            ->selectRaw("SUM(CASE WHEN {$paid} AND {$paypal} THEN 1 ELSE 0 END) as paypal_order_count")
            ->selectRaw("SUM(CASE WHEN {$paypalEvents} THEN COALESCE(paypal_refunds.refund_amount, 0) ELSE 0 END) as paypal_refund_amount")
            ->selectRaw("SUM(CASE WHEN {$paypalEvents} THEN COALESCE(paypal_refunds.refund_count, 0) ELSE 0 END) as paypal_refund_count")
            ->selectRaw("SUM(CASE WHEN {$paid} AND {$paypalEvents} AND COALESCE(paypal_refunds.refund_count, 0) > 0 THEN 1 ELSE 0 END) as paypal_refund_order_count")
            ->selectRaw("SUM(CASE WHEN {$paypalEvents} THEN COALESCE(paypal_disputes.dispute_count, 0) ELSE 0 END) as paypal_dispute_count")
            ->selectRaw("SUM(CASE WHEN {$paid} AND {$paypalEvents} AND COALESCE(paypal_disputes.dispute_count, 0) > 0 THEN 1 ELSE 0 END) as paypal_dispute_order_count")
            ->selectRaw("SUM(CASE WHEN {$paid} AND {$creditCard} THEN 1 ELSE 0 END) as credit_card_order_count")
            ->selectRaw("SUM({$cardRefundAmount}) as credit_card_refund_amount")
            ->selectRaw("SUM({$cardRefundCount}) as credit_card_refund_count")
            ->selectRaw("SUM(CASE WHEN {$paid} AND {$creditCard} AND COALESCE(credit_card_refunds.refund_count, 0) > 0 THEN 1 ELSE 0 END) as credit_card_refund_order_count")
            ->selectRaw("SUM(CASE WHEN {$paid} AND {$combinedRefund} THEN 1 ELSE 0 END) as combined_refund_order_count")
            ->groupBy('product_orders.product_key');
    }

    /** @param array<string,mixed> $filters */
    private function productOrderQuery(array $filters, bool $withOverviewModules = true, ?array $productKeys = null, bool $includeShopifyPayload = true, bool $acrossProducts = false): Builder
    {
        $key = $this->productKeyExpression('items', 'sku_mappings', $filters);
        $query = $this->baseItemQuery($filters);
        if ($productKeys !== null) {
            $query->whereIn(DB::raw($key), $productKeys);
        }

        $query
            ->selectRaw(($acrossProducts ? "'summary'" : $key).' as product_key')
            ->addSelect('orders.id as order_id')
            ->selectRaw('MAX(orders.paid_at) as paid_at')
            ->selectRaw('MAX(COALESCE(orders.paid_amount_usd, 0)) as paid_amount_usd')
            ->selectRaw('MAX(orders.paypal_account_id) as paypal_account_id')
            ->selectRaw('MAX(orders.paypal_association_source) as paypal_association_source');

        if (!empty($filters['use_payment_type'])) {
            $query->selectRaw('MAX(orders.payment_type) as payment_type');
        } else {
            $query->selectRaw('MAX(orders.payment_method) as payment_method')
                ->selectRaw('MAX(orders.payment_gateway) as payment_gateway');
        }
        if ($includeShopifyPayload) {
            $query->selectRaw('MAX(orders.shopify_payload) as shopify_payload');
        }

        if ($withOverviewModules) {
            $query
                ->selectRaw('SUM(COALESCE(items.quantity, 0)) as unit_count')
                ->selectRaw('SUM(COALESCE(items.line_revenue_usd, 0)) as revenue')
                ->selectRaw('MAX(orders.logistics_status) as logistics_status');
        }

        if ($acrossProducts) {
            return $query->selectRaw('SUM(COALESCE(items.line_revenue_usd, 0)) as matched_revenue')->groupBy('orders.id');
        }

        return $query->groupByRaw("{$key}, orders.id");
    }

    private function paypalRefundAggregateQuery(array $filters = []): Builder
    {
        $query = $this->database()->table('logistics_paypal_refunds as refund')
            ->whereNotNull('refund.logistics_order_id')
            ->select(['refund.logistics_order_id', 'refund.logistics_paypal_account_id'])
            ->selectRaw("SUM(COALESCE(refund.refund_amount_usd, CASE WHEN UPPER(refund.currency_code) = 'USD' THEN refund.original_amount ELSE 0 END)) as refund_amount")
            ->selectRaw('COUNT(*) as refund_count');
        $this->applyPayPalEventDateFilters($query, $filters, 'refund.refunded_at');

        return $query->groupBy('refund.logistics_order_id', 'refund.logistics_paypal_account_id');
    }

    private function paypalDisputeAggregateQuery(bool $withOverviewModules = true, array $filters = []): Builder
    {
        $query = $this->database()->table('logistics_paypal_disputes as dispute')
            ->whereNotNull('dispute.logistics_order_id')
            ->select(['dispute.logistics_order_id', 'dispute.logistics_paypal_account_id'])
            ->selectRaw('COUNT(*) as dispute_count');

        if ($withOverviewModules) {
            $query->selectRaw("SUM(COALESCE(dispute.dispute_amount_usd, CASE WHEN UPPER(dispute.currency_code) = 'USD' THEN dispute.original_amount ELSE 0 END)) as dispute_amount");
        }

        $this->applyPayPalEventDateFilters($query, $filters, 'dispute.dispute_created_at');

        return $query->groupBy('dispute.logistics_order_id', 'dispute.logistics_paypal_account_id');
    }

    private function creditCardRefundAggregateQuery(): Builder
    {
        return $this->database()->table('logistics_credit_card_refunds as refund')
            ->whereNot(function (Builder $query): void {
                $this->applyCreditCardReasonFilter($query, self::CREDIT_CARD_DISPUTE_REASON_KEYWORDS);
            })
            ->select('refund.logistics_order_id')
            ->selectRaw('SUM(refund.refund_amount_usd) as refund_amount')
            ->selectRaw('COUNT(*) as refund_count')
            ->groupBy('refund.logistics_order_id');
    }

    /**
     * A credit-card refund is considered an operational alert when its
     * imported reason contains a configured marker. The imported reason is
     * user-supplied text, therefore matching is deliberately case-insensitive
     * and allows surrounding text.
     */
    /** @param list<string> $keywords */
    private function creditCardReasonAggregateQuery(array $keywords): Builder
    {
        return $this->database()->table('logistics_credit_card_refunds as refund')
            ->where(function (Builder $query) use ($keywords): void {
                $this->applyCreditCardReasonFilter($query, $keywords);
            })
            ->select('refund.logistics_order_id')
            ->selectRaw('COUNT(*) as chargeback_count')
            ->selectRaw('SUM(refund.refund_amount_usd) as chargeback_amount')
            ->groupBy('refund.logistics_order_id');
    }

    /** @param list<string> $keywords */
    private function applyCreditCardReasonFilter(Builder $query, array $keywords): void
    {
        $expression = "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(refund.refund_reason, ''), '（', ''), '）', ''), '(', ''), ')', ''), ' ', ''))";

        foreach ($keywords as $index => $keyword) {
            $method = $index === 0 ? 'whereRaw' : 'orWhereRaw';
            $query->{$method}($expression.' LIKE ?', [
                '%'.LogisticsCreditCardRefundReason::normalize($keyword).'%',
            ]);
        }
    }

    /** @param array<string,mixed> $filters */
    private function baseItemQuery(array $filters): Builder
    {
        $query = $this->database()->table('logistics_order_items as items')
            ->join('logistics_orders as orders', 'orders.id', '=', 'items.logistics_order_id')
            ->leftJoin('logistics_tongtu_sku_mappings as sku_mappings', DB::raw('LOWER(TRIM(items.shopify_sku))'), '=', 'sku_mappings.shopify_sku')
            ->whereNotNull('items.line_revenue_usd')
            ->whereRaw('NOT ('.$this->shippingInsuranceExpression('items').')');
        if (isset($filters['warehouse_item_skus'])) {
            $query->whereIn('items.shopify_sku', $filters['warehouse_item_skus']);
        }
        $this->applyBaseFilters($query, $filters, 'items', 'orders', 'sku_mappings');

        return $query;
    }

    private function shippingInsuranceExpression(string $alias): string
    {
        $productTitle = "LOWER(TRIM(COALESCE({$alias}.product_title, '')))";
        $tongtuName = "LOWER(TRIM(COALESCE({$alias}.tongtu_product_name, '')))";
        $productCode = "LOWER(TRIM(COALESCE({$alias}.tongtu_product_code, '')))";

        return "({$productTitle} LIKE '%shipping protection%' OR {$productTitle} LIKE '%shipping insurance%' OR {$productTitle} LIKE '%freight insurance%' OR {$productTitle} LIKE '%运费险%' OR {$tongtuName} LIKE '%运费险%' OR {$productCode} = 'arc-2yu9u1i-aa')";
    }

    /** @param array<string,mixed> $filters */
    private function queryForExport(array $filters, ?array $selectedIds): Builder
    {
        $query = $this->productStatisticsQuery($filters, false);
        if ($selectedIds === null) {
            return $query;
        }

        $keys = array_values(array_filter(array_map(fn (string $id): ?string => $this->decodeProductId($id), $selectedIds)));
        if ($keys === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('product_statistics.product_key', $keys);
    }

    /** @param array<string,mixed> $filters */
    private function overallSummaryFromQuery(Builder $products, array $filters): array
    {
        $aggregate = $this->database()->query()->fromSub(clone $products, 'filtered_products')
            ->selectRaw('COUNT(*) as product_count')
            ->selectRaw('COALESCE(SUM(filtered_products.sales), 0) as sales')
            ->selectRaw('COALESCE(SUM(filtered_products.revenue), 0) as revenue')
            ->first();
        $refunds = $this->uniqueRefundSummary($products, $filters);
        $revenue = round((float) ($aggregate->revenue ?? 0), 4);
        $actualRefunds = round((float) $refunds['paypal'] + (float) $refunds['credit_card'], 4);

        return [
            'product_count' => (int) ($aggregate->product_count ?? 0),
            'variant_count' => 0,
            'sales' => round((float) ($aggregate->sales ?? 0), 4),
            'revenue' => $revenue,
            'actual_refunds' => $actualRefunds,
        ];
    }

    /**
     * Refunds are intentionally unique across all filtered products in the
     * summary. A refund is fully shown on every affected product row, but must
     * not be counted repeatedly in the page-level total.
     *
     * @param array<string,mixed> $filters
     * @return array{paypal:float,credit_card:float}
     */
    private function uniqueRefundSummary(Builder $products, array $filters, ?array $keys = null): array
    {
        $orders = $this->productOrderQuery($filters, false, $keys, includeShopifyPayload: false);
        $selectedOrders = $this->database()->query()
            ->fromSub($orders, 'product_orders');
        if ($keys === null) {
            $selectedOrders->joinSub((clone $products)->select('product_statistics.product_key'), 'product_statistics', 'product_statistics.product_key', '=', 'product_orders.product_key');
        }
        $selectedOrders->select('product_orders.order_id')
            ->selectRaw('MAX(product_orders.paypal_account_id) as paypal_account_id')
            ->selectRaw('MAX(product_orders.paypal_association_source) as paypal_association_source')
            ->groupBy('product_orders.order_id');

        return $this->refundSummaryForOrders($selectedOrders, $filters);
    }

    /**
     * The default page summary reads matching order IDs directly instead of
     * rebuilding the whole per-product refunds/disputes statistics query.
     *
     * @param array<string,mixed> $filters
     * @return array{paypal:float,credit_card:float}
     */
    private function uniqueRefundSummaryForBaseFilters(array $filters): array
    {
        $selectedOrders = $this->database()->query()
            ->fromSub($this->productOrderQuery($filters, false, includeShopifyPayload: false), 'product_orders')
            ->select('product_orders.order_id')
            ->selectRaw('MAX(product_orders.paypal_account_id) as paypal_account_id')
            ->selectRaw('MAX(product_orders.paypal_association_source) as paypal_association_source')
            ->groupBy('product_orders.order_id');

        return $this->refundSummaryForOrders($selectedOrders, $filters);
    }

    /** @return array{paypal:float,credit_card:float} */
    private function refundSummaryForOrders(Builder $selectedOrders, array $filters = []): array
    {
        $paypalRefunds = $this->paypalRefundAggregateQuery($filters);
        $creditCardRefunds = $this->creditCardRefundAggregateQuery();
        $summary = $this->database()->query()
            ->fromSub($selectedOrders, 'selected_orders')
            ->leftJoinSub($paypalRefunds, 'paypal_refunds', function ($join): void {
                $join->on('paypal_refunds.logistics_order_id', '=', 'selected_orders.order_id')
                    ->on('paypal_refunds.logistics_paypal_account_id', '=', 'selected_orders.paypal_account_id');
            })
            ->leftJoinSub($creditCardRefunds, 'credit_card_refunds', 'credit_card_refunds.logistics_order_id', '=', 'selected_orders.order_id')
            ->selectRaw("COALESCE(SUM(CASE WHEN selected_orders.paypal_account_id IS NOT NULL AND selected_orders.paypal_association_source = 'actual_transaction' THEN COALESCE(paypal_refunds.refund_amount, 0) ELSE 0 END), 0) as paypal")
            ->selectRaw('COALESCE(SUM(COALESCE(credit_card_refunds.refund_amount, 0)), 0) as credit_card')
            ->first();

        return [
            'paypal' => round((float) ($summary->paypal ?? 0), 4),
            'credit_card' => round((float) ($summary->credit_card ?? 0), 4),
        ];
    }

    private function productIdentity(object $row): array
    {
        $stores = array_values(array_filter(explode("\x1F", (string) ($row->store_names ?? ''))));
        $stores = array_map(static fn (string $store): string => $store === '__unassigned__' ? __('logistics.common.unassigned_store') : $store, $stores);
        $tongtuProductCode = trim((string) ($row->tongtu_product_code ?? ''));
        $aliExpressProductId = $this->aliExpressProductId((string) $row->product_key);
        $shopifySku = trim((string) ($row->shopify_sku ?? ''));
        $tongtuSku = trim((string) ($row->tongtu_sku ?? ''));
        $fallbackSku = $shopifySku !== '' ? $shopifySku : $tongtuSku;
        $matchStatus = (string) ($row->match_status ?? ($tongtuProductCode !== '' ? LogisticsTongtuSkuMapping::STATUS_MATCHED : LogisticsTongtuSkuMapping::STATUS_UNMATCHED));
        $productCode = $aliExpressProductId ?? ($tongtuProductCode !== '' ? $tongtuProductCode : null);

        return [
            'id' => $this->productId((string) $row->product_key),
            'name' => trim((string) ($aliExpressProductId !== null ? $row->product_title : ($row->tongtu_product_name ?: $row->product_title))) ?: __('logistics.product_statistics.unnamed_product'),
            'matched_name' => $aliExpressProductId !== null ? null : $this->matchedChineseProductName(
                (string) $row->product_title,
                (string) $row->tongtu_product_name,
            ),
            'has_tongtu_match' => $aliExpressProductId === null && $matchStatus === LogisticsTongtuSkuMapping::STATUS_MATCHED && $tongtuProductCode !== '',
            'product_code' => $productCode,
            'aliexpress_product_id' => $aliExpressProductId,
            'match_status' => $aliExpressProductId !== null ? LogisticsTongtuSkuMapping::STATUS_MATCHED : $matchStatus,
            'match_status_label' => $aliExpressProductId !== null ? __('logistics.product_statistics.ui.aliexpress_matched')
                : (string) ($row->match_status_label ?? $this->matchStatusLabel($matchStatus)),
            'fallback_shopify_sku' => $fallbackSku !== '' ? $fallbackSku : null,
            // Keep this compatibility key for consumers which have not yet
            // switched from SKU to the product-level PCL identifier.
            'sku' => $productCode ?? ($fallbackSku ?: __('logistics.common.not_available')),
            'variant_count' => (int) ($row->tongtu_variant_count ?? 0),
            'variant_skus' => static::parseVariantSkus((string) ($row->tongtu_skus ?? '')),
            'category' => __('logistics.product_statistics.sold_product'),
            'image_url' => filled($row->product_image_url) ? (string) $row->product_image_url : null,
            'latest_order_at' => $this->dateTime($row->latest_order_at ?? null),
            'latest_order_id' => (int) ($row->latest_order_id ?? 0),
            'stores' => $stores,
            'shop_count' => (int) $row->shop_count,
            'sales' => round((float) $row->sales, 4),
            'revenue' => round((float) $row->revenue, 4),
        ];
    }

    private function listProduct(object $row): array
    {
        $refunds = round((float) $row->paypal_refund_amount + (float) $row->credit_card_refund_amount, 4);
        $product = [
            ...$this->productIdentity($row),
            'refunds' => $refunds,
            'actual_refunds' => $refunds,
            'paypal_refund_amount' => round((float) $row->paypal_refund_amount, 4),
            'paypal_refund_count' => (int) $row->paypal_refund_count,
            'paypal_refund_order_count' => (int) $row->paypal_refund_order_count,
            'paypal_order_count' => (int) $row->paypal_order_count,
            'paypal_refund_rate' => round((float) $row->paypal_refund_rate, 2),
            'paypal_dispute_count' => (int) $row->paypal_dispute_count,
            'paypal_dispute_order_count' => (int) $row->paypal_dispute_order_count,
            'paypal_dispute_rate' => round((float) $row->paypal_dispute_rate, 2),
            'credit_card_refund_amount' => round((float) $row->credit_card_refund_amount, 4),
            'credit_card_refund_count' => (int) $row->credit_card_refund_count,
            'credit_card_refund_order_count' => (int) $row->credit_card_refund_order_count,
            'credit_card_order_count' => (int) $row->credit_card_order_count,
            'credit_card_refund_rate' => round((float) $row->credit_card_refund_rate, 2),
            'combined_refund_order_count' => (int) $row->combined_refund_order_count,
            'paid_order_count' => (int) $row->paid_order_count,
            'order_count' => (int) $row->order_count,
            'combined_refund_rate' => round((float) $row->combined_refund_rate, 2),
            'refund_rate' => round((float) $row->combined_refund_rate, 2),
        ];

        if (isset($row->paypal_module_unit_count)) {
            $product['overview_modules'] = $this->overviewModulesFromRow($row);
        }

        return $product;
    }

    /**
     * The full statistics query can provide these compact aggregates to a
     * caller that specifically needs a product overview. The normal list
     * intentionally skips them, because the modal loads one product on demand.
     *
     * @return array{overall:array<string,mixed>,paypal:array<string,mixed>,credit_card:array<string,mixed>}
     */
    private function overviewModulesFromRow(object $row): array
    {
        $paypal = $this->overviewModuleFromAggregate(
            (float) $row->paypal_module_unit_count,
            (int) $row->paypal_module_order_count,
            (float) $row->paypal_module_revenue,
            (float) $row->paypal_module_refund_amount,
            (int) $row->paypal_module_refund_count,
            (int) $row->paypal_module_shipped_order_count,
            (int) $row->paypal_module_delivered_order_count,
            (int) $row->paypal_module_dispute_count,
            (int) $row->paypal_module_dispute_order_count,
            (float) $row->paypal_module_dispute_amount,
            true,
        );
        $creditCard = $this->overviewModuleFromAggregate(
            (float) $row->credit_card_module_unit_count,
            (int) $row->credit_card_module_order_count,
            (float) $row->credit_card_module_revenue,
            (float) $row->credit_card_module_refund_amount,
            (int) $row->credit_card_module_refund_count,
            (int) $row->credit_card_module_shipped_order_count,
            (int) $row->credit_card_module_delivered_order_count,
            0,
            0,
            0.0,
            false,
            true,
            (int) $row->credit_card_module_chargeback_count,
            (int) $row->credit_card_module_chargeback_order_count,
            (float) $row->credit_card_module_chargeback_amount,
            (int) $row->credit_card_module_customer_service_refund_count,
            (float) $row->credit_card_module_customer_service_refund_amount,
            (int) $row->credit_card_module_dispute_refund_count,
            (float) $row->credit_card_module_dispute_refund_amount,
        );

        return [
            'overall' => $this->overviewModuleFromAggregate(
                (float) $row->sales,
                (int) $row->order_count,
                (float) $row->revenue,
                $paypal['refund_amount'] + $creditCard['refund_amount'],
                $paypal['refund_count'] + $creditCard['refund_count'],
                (int) $row->shipped_order_count,
                (int) $row->delivered_order_count,
                (int) $row->paypal_module_dispute_count,
                (int) $row->paypal_module_dispute_order_count,
                (float) $row->paypal_module_dispute_amount,
                true,
                false,
            ),
            'paypal' => $paypal,
            'credit_card' => $creditCard,
        ];
    }

    /** @return array<string,mixed> */
    private function overviewModuleFromAggregate(
        float $unitCount,
        int $orderCount,
        float $receivedAmount,
        float $refundAmount,
        int $refundCount,
        int $shippingCount,
        int $deliveryCount,
        int $disputeCount,
        int $disputeOrderCount,
        float $disputeAmount,
        bool $disputesApplicable,
        bool $creditCardChargebacksApplicable = false,
        int $chargebackCount = 0,
        int $chargebackOrderCount = 0,
        float $chargebackAmount = 0.0,
        int $customerServiceRefundCount = 0,
        float $customerServiceRefundAmount = 0.0,
        int $creditCardDisputeCount = 0,
        float $creditCardDisputeAmount = 0.0,
    ): array {
        return [
            'unit_count' => round($unitCount, 4),
            'order_count' => $orderCount,
            'received_amount' => round($receivedAmount, 4),
            'refund_amount' => round($refundAmount, 4),
            'refund_count' => $refundCount,
            'refund_rate' => $receivedAmount > 0 ? round($refundAmount / $receivedAmount * 100, 2) : 0.0,
            'shipping_count' => $shippingCount,
            'delivery_count' => $deliveryCount,
            'shipping_rate' => $orderCount > 0 ? round($shippingCount / $orderCount * 100, 2) : 0.0,
            'delivery_rate' => $shippingCount > 0 ? round($deliveryCount / $shippingCount * 100, 2) : 0.0,
            'dispute_applicable' => $disputesApplicable,
            'dispute_count' => $disputeCount,
            'dispute_order_count' => $disputeOrderCount,
            'dispute_amount' => round($disputeAmount, 4),
            'dispute_rate' => $orderCount > 0 ? round($disputeOrderCount / $orderCount * 100, 2) : 0.0,
            'dispute_reason_breakdown' => [],
            'chargeback_applicable' => $creditCardChargebacksApplicable,
            'chargeback_count' => $chargebackCount,
            'chargeback_order_count' => $chargebackOrderCount,
            'chargeback_amount' => round($chargebackAmount, 4),
            'chargeback_rate' => $receivedAmount > 0 ? round($chargebackAmount / $receivedAmount * 100, 2) : 0.0,
            'customer_service_refund_count' => $customerServiceRefundCount,
            'customer_service_refund_amount' => round($customerServiceRefundAmount, 4),
            'customer_service_refund_rate' => $receivedAmount > 0 ? round($customerServiceRefundAmount / $receivedAmount * 100, 2) : 0.0,
            'credit_card_dispute_count' => $creditCardDisputeCount,
            'credit_card_dispute_amount' => round($creditCardDisputeAmount, 4),
            'credit_card_dispute_rate' => $orderCount > 0 ? round($creditCardDisputeCount / $orderCount * 100, 2) : 0.0,
            'alert_record_summary' => [
                'record_count' => 0,
                'order_count' => 0,
                'amount' => 0.0,
                'reason_breakdown' => [],
            ],
            'dispute_record_summary' => [
                'record_count' => 0,
                'order_count' => 0,
                'amount' => 0.0,
                'reason_breakdown' => [],
            ],
        ];
    }

    private function applyDatabaseSort(Builder $query, string $sort, string $direction, array $filters): void
    {
        $direction = $direction === 'asc' ? 'asc' : 'desc';
        if ($sort === '') {
            $query->orderByDesc('product_statistics.latest_order_at')
                ->orderByDesc('product_statistics.first_item_id');

            return;
        }

        if (!empty($filters['include_aliexpress_products']) && in_array($sort, ['sku', 'product_code'], true)) {
            $query->orderByRaw('CASE WHEN product_statistics.product_key LIKE ? THEN SUBSTRING(product_statistics.product_key, ?) '
                .'ELSE product_statistics.tongtu_product_code END '.$direction, [
                    self::ALIEXPRESS_PRODUCT_PREFIX.'%', strlen(self::ALIEXPRESS_PRODUCT_PREFIX) + 1,
                ]);
        } elseif (in_array($sort, [
            'name', 'sku', 'product_code', 'shop_count', 'sales', 'revenue', 'paypal_refund_amount', 'paypal_refund_rate',
            'paypal_dispute_count', 'paypal_dispute_rate', 'credit_card_refund_amount', 'credit_card_refund_rate',
            'combined_refund_rate',
        ], true)) {
            $column = match ($sort) {
                'name' => 'product_title',
                'sku', 'product_code' => 'tongtu_product_code',
                default => $sort,
            };
            $query->orderBy('product_statistics.'.$column, $direction);
        }
        $query->orderBy('product_statistics.first_item_id');
    }

    private function productId(string $key): string
    {
        return 'product-'.rtrim(strtr(base64_encode($key), '+/', '-_'), '=');
    }

    private function decodeProductId(string $productId): ?string
    {
        if (!str_starts_with($productId, 'product-')) {
            return null;
        }
        $encoded = substr($productId, strlen('product-'));
        if ($encoded === '') {
            return null;
        }
        $encoded = strtr($encoded, '-_', '+/');
        $encoded .= str_repeat('=', (4 - strlen($encoded) % 4) % 4);
        $decoded = base64_decode($encoded, true);

        return $decoded === false || $decoded === '' ? null : $decoded;
    }

    private function aliExpressProductId(string $key): ?string
    {
        return str_starts_with($key, self::ALIEXPRESS_PRODUCT_PREFIX)
            ? substr($key, strlen(self::ALIEXPRESS_PRODUCT_PREFIX)) : null;
    }

    private function productKeyExpression(string $alias, ?string $mappingAlias = null, array $filters = []): string
    {
        $aliExpress = empty($filters['include_aliexpress_products']) ? ''
            : "WHEN {$alias}.aliexpress_product_id IS NOT NULL THEN CONCAT('".self::ALIEXPRESS_PRODUCT_PREFIX."', {$alias}.aliexpress_product_id) ";
        if ($mappingAlias !== null) {
            return "CASE ".$aliExpress
                . "WHEN {$mappingAlias}.status = '".LogisticsTongtuSkuMapping::STATUS_MATCHED."' AND NULLIF(TRIM({$mappingAlias}.tongtu_product_code), '') IS NOT NULL THEN CONCAT('tongtu-product-code:', LOWER(TRIM({$mappingAlias}.tongtu_product_code))) "
                . "WHEN NULLIF(TRIM({$alias}.shopify_sku), '') IS NOT NULL THEN CONCAT('shopify-sku:', LOWER(TRIM({$alias}.shopify_sku))) "
                . "WHEN NULLIF(TRIM({$alias}.tongtu_sku), '') IS NOT NULL THEN CONCAT('tongtu-sku:', LOWER(TRIM({$alias}.tongtu_sku))) "
                . "WHEN NULLIF(TRIM({$alias}.shopify_product_id), '') IS NOT NULL THEN CONCAT('shopify-product:', LOWER(TRIM({$alias}.shopify_product_id))) "
                . "ELSE CONCAT('item:', {$alias}.id) END";
        }

        return "CASE ".$aliExpress
            . "WHEN NULLIF(TRIM({$alias}.tongtu_product_code), '') IS NOT NULL THEN CONCAT('tongtu-product-code:', LOWER(TRIM({$alias}.tongtu_product_code))) "
            . "WHEN NULLIF(TRIM({$alias}.shopify_sku), '') IS NOT NULL THEN CONCAT('shopify-sku:', LOWER(TRIM({$alias}.shopify_sku))) "
            . "WHEN NULLIF(TRIM({$alias}.tongtu_sku), '') IS NOT NULL THEN CONCAT('tongtu-sku:', LOWER(TRIM({$alias}.tongtu_sku))) "
            . "WHEN NULLIF(TRIM({$alias}.shopify_product_id), '') IS NOT NULL THEN CONCAT('shopify-product:', LOWER(TRIM({$alias}.shopify_product_id))) "
            . "WHEN NULLIF(TRIM(COALESCE({$alias}.tongtu_product_name, {$alias}.product_title)), '') IS NOT NULL THEN CONCAT('product-name:', LOWER(TRIM(COALESCE({$alias}.tongtu_product_name, {$alias}.product_title)))) "
            . "ELSE CONCAT('sku:', COALESCE(NULLIF(LOWER(TRIM({$alias}.tongtu_product_code)), ''), NULLIF(LOWER(TRIM({$alias}.tongtu_sku)), ''), NULLIF(LOWER(TRIM({$alias}.shopify_sku)), ''), '__missing__')) END";
    }

    private function database(): \Illuminate\Database\Connection
    {
        return DB::connection(config('admin.database.connection') ?: config('database.default'));
    }

    /**
     * @param list<LogisticsOrderItem> $items
     * @return array<string,mixed>
     */
    private function product(array $items, string $key): array
    {
        $first = $items[0];
        $summary = $this->summary($items);
        $tongtuProductCode = trim((string) $first->tongtu_product_code);
        $aliExpressProductId = $this->aliExpressProductId($key);
        $productCode = $aliExpressProductId ?? ($tongtuProductCode !== '' ? $tongtuProductCode : null);
        $shopifySku = trim((string) $first->shopify_sku);
        $tongtuSku = trim((string) $first->tongtu_sku);
        $fallbackSku = $shopifySku !== '' ? $shopifySku : $tongtuSku;

        return [
            'id' => $this->productId($key),
            '_key' => $key,
            '_first_item_id' => (int) $first->getKey(),
            '_search' => $this->searchText($items),
            'name' => $this->productTitle($first),
            'matched_name' => $this->matchedChineseProductName(
                (string) $first->product_title,
                (string) $first->tongtu_product_name,
            ),
            'has_tongtu_match' => $aliExpressProductId === null && $tongtuProductCode !== '',
            'product_code' => $productCode,
            'aliexpress_product_id' => $aliExpressProductId,
            'fallback_shopify_sku' => $fallbackSku !== '' ? $fallbackSku : null,
            'sku' => $productCode ?? ($fallbackSku ?: __('logistics.common.not_available')),
            'category' => __('logistics.product_statistics.sold_product'),
            'image_url' => $this->firstImage($items),
            ...$summary,
            'overview_modules' => $this->overviewModules($items),
            // Specs are display-only subdivisions. They never change the PCL
            // parent calculation or allocate a shared order refund/dispute.
            'variants' => $this->variantMetrics($items, $aliExpressProductId !== null),
            'store_metrics' => $this->storeMetrics($items),
            'trend' => $this->trend($items),
        ];
    }

    /**
     * Display true Tongtu specifications below one PCL product. The parent
     * product remains the reporting unit; a same order is therefore only
     * counted once at parent level even when it has several specifications.
     *
     * @param list<LogisticsOrderItem> $items
     * @return list<array<string,mixed>>
     */
    private function variantMetrics(array $items, bool $aliExpress = false): array
    {
        $groups = [];
        foreach ($items as $item) {
            $groups[$this->detailVariantKeyFromItem($item, $aliExpress)][] = $item;
        }
        ksort($groups);

        return array_values(array_map(function (array $group): array {
            $first = $group[0];
            $summary = $this->summary($group);
            $shopifySkus = collect($group)->map(static fn (LogisticsOrderItem $item): string => trim((string) $item->shopify_sku))
                ->filter()->unique()->sort()->values()->all();

            // 每组选首个有值的货品图片（product_image_url 来自 Shopify 订单行，
            // 同一 tongtu_sku 下多行图片一致，取首个非空即可）
            $variantImageUrl = collect($group)
                ->map(static fn (LogisticsOrderItem $item): string => trim((string) $item->product_image_url))
                ->first(static fn (string $url): bool => $url !== '');

            // 规格代表性重量：取组内首个非零的 sale_weight_gram（通途 goodsDetail 换算）
            $variantWeightGram = collect($group)
                ->map(static fn (LogisticsOrderItem $item): float => (float) ($item->sale_weight_gram ?? 0))
                ->first(static fn (float $w): bool => $w > 0);

            return [
                'tongtu_sku' => trim((string) $first->tongtu_sku) ?: __('logistics.common.not_available'),
                'shopify_skus' => $shopifySkus,
                'tongtu_product_name' => trim((string) $first->tongtu_product_name) ?: __('logistics.common.not_available'),
                'tongtu_product_code' => trim((string) $first->tongtu_product_code),
                'product_image_url' => $variantImageUrl !== '' ? $variantImageUrl : null,
                'sale_weight_gram' => $variantWeightGram ?? 0.0,
                'stores' => $summary['stores'],
                'shop_count' => $summary['shop_count'],
                'order_count' => $this->ordersForItems($group)->count(),
                'sales' => $summary['sales'],
                'revenue' => $summary['revenue'],
                'paypal_refund_amount' => $summary['paypal_refund_amount'],
                'paypal_dispute_count' => $summary['paypal_dispute_count'],
                'credit_card_refund_amount' => $summary['credit_card_refund_amount'],
                'shipping_rate' => $summary['shipping_rate'],
                'delivery_rate' => $summary['delivery_rate'],
            ];
        }, $groups));
    }

    /**
     * @param list<LogisticsOrderItem> $items
     * @return array<string,mixed>
     */
    private function summary(array $items): array
    {
        $stores = collect($items)
            ->map(fn (LogisticsOrderItem $item): string => trim((string) $item->getAttribute('statistics_store_name')) ?: __('logistics.common.unassigned_store'))
            ->unique()->sort()->values()->all();
        $orders = $this->ordersForItems($items);
        $revenue = $this->sum($items, 'line_revenue_usd');
        $payment = $this->realPaymentSummary($orders);
        $refunds = round($payment['paypal_refund_amount'] + $payment['credit_card_refund_amount'], 4);
        $paidOrders = $orders->filter(fn (LogisticsOrder $order): bool => $this->isPaidOrder($order));
        $shippedOrders = $paidOrders->filter(fn (LogisticsOrder $order): bool => $this->isActuallyShipped($order));
        $deliveredOrders = $shippedOrders->filter(fn (LogisticsOrder $order): bool => $this->isDelivered($order));
        $paypalOrders = $paidOrders->filter(fn (LogisticsOrder $order): bool => $this->isPayPalModuleOrder($order));
        $creditCardOrders = $paidOrders->filter(fn (LogisticsOrder $order): bool => $this->isCreditCardOrder($order));
        $paypalRefundOrderIds = array_fill_keys($payment['paypal_refund_order_ids'], true);
        $creditCardRefundOrderIds = array_fill_keys($payment['credit_card_refund_order_ids'], true);
        $disputeOrderIds = array_fill_keys($payment['paypal_dispute_order_ids'], true);
        $paypalRefundRate = $paypalOrders->isEmpty() ? 0.0 : round($paypalOrders->filter(fn (LogisticsOrder $order): bool => isset($paypalRefundOrderIds[(int) $order->getKey()]))->count() / $paypalOrders->count() * 100, 2);
        $paypalDisputeRate = $paypalOrders->isEmpty() ? 0.0 : round($paypalOrders->filter(fn (LogisticsOrder $order): bool => isset($disputeOrderIds[(int) $order->getKey()]))->count() / $paypalOrders->count() * 100, 2);
        $creditCardRefundRate = $creditCardOrders->isEmpty() ? 0.0 : round($creditCardOrders->filter(fn (LogisticsOrder $order): bool => isset($creditCardRefundOrderIds[(int) $order->getKey()]))->count() / $creditCardOrders->count() * 100, 2);
        $combinedRefundOrderIds = $paypalRefundOrderIds + $creditCardRefundOrderIds;
        $combinedRefundRate = $paidOrders->isEmpty() ? 0.0 : round($paidOrders->filter(fn (LogisticsOrder $order): bool => isset($combinedRefundOrderIds[(int) $order->getKey()]))->count() / $paidOrders->count() * 100, 2);

        $relatedOrders = $this->relatedOrders($items, $payment);

        return [
            'stores' => $stores,
            'shop_count' => count($stores),
            'sales' => $this->sum($items, 'quantity'),
            'revenue' => $revenue,
            // Compatibility aliases now both represent actual, source-backed refunds.
            'refunds' => $refunds,
            'actual_refunds' => $refunds,
            'actual_refund_count' => count($payment['refund_details']),
            'refund_details' => $payment['refund_details'],
            'paypal_refund_amount' => $payment['paypal_refund_amount'],
            'paypal_refund_count' => count($payment['paypal_refund_details']),
            'paypal_refund_rate' => $paypalRefundRate,
            'paypal_dispute_count' => count($payment['dispute_details']),
            'paypal_dispute_rate' => $paypalDisputeRate,
            'paypal_dispute_details' => $payment['dispute_details'],
            'credit_card_refund_amount' => $payment['credit_card_refund_amount'],
            'credit_card_refund_count' => count($payment['credit_card_actual_refund_details']),
            'credit_card_refund_rate' => $creditCardRefundRate,
            'combined_refund_rate' => $combinedRefundRate,
            'paid_order_count' => $paidOrders->count(),
            'shipped_order_count' => $shippedOrders->count(),
            'delivered_order_count' => $deliveredOrders->count(),
            'shipping_rate' => $paidOrders->isEmpty() ? 0.0 : round($shippedOrders->count() / $paidOrders->count() * 100, 2),
            // 发货率、签收率均以当前产品的已付款订单为分母；不能把签收率
            // 误展示为“已签收 / 已发货”，否则会掩盖尚未发货的订单。
            'delivery_rate' => $paidOrders->isEmpty() ? 0.0 : round($deliveredOrders->count() / $paidOrders->count() * 100, 2),
            'related_orders' => $relatedOrders,
            'store_order_distribution' => $this->storeOrderDistribution($relatedOrders),
            'refund_rate' => $combinedRefundRate,
        ];
    }

    /**
     * @param list<array<string,mixed>> $orders
     * @return list<array{name:string,order_count:int}>
     */
    private function storeOrderDistribution(array $orders): array
    {
        $stores = [];
        foreach ($orders as $order) {
            $store = trim((string) ($order['store'] ?? '')) ?: __('logistics.common.unassigned_store');
            $orderId = (int) ($order['order_id'] ?? 0);
            if ($orderId <= 0) {
                continue;
            }

            $stores[$store][$orderId] = true;
        }
        ksort($stores);

        return array_map(
            static fn (array $orderIds, string $store): array => [
                'name' => $store,
                'order_count' => count($orderIds),
            ],
            $stores,
            array_keys($stores),
        );
    }

    /**
     * Build the three independently readable blocks used by the product-detail
     * overview.  The raw Shopify, PayPal and tracking records stay untouched;
     * this only groups the already loaded records for display.
     *
     * @param list<LogisticsOrderItem> $items
     * @return array{overall:array<string,mixed>,paypal:array<string,mixed>,credit_card:array<string,mixed>}
     */
    private function overviewModules(array $items): array
    {
        $orders = $this->ordersForItems($items);
        $paypalOrders = $orders
            ->filter(fn (LogisticsOrder $order): bool => $this->isPayPalModuleOrder($order))
            ->values();
        $creditCardOrders = $orders
            ->filter(fn (LogisticsOrder $order): bool => $this->isCreditCardOrder($order))
            ->values();

        return [
            'overall' => $this->overviewModule($items, $orders, true, false, 'overall'),
            'paypal' => $this->overviewModule($this->itemsForOrders($items, $paypalOrders), $paypalOrders, true, false, 'paypal'),
            'credit_card' => $this->overviewModule($this->itemsForOrders($items, $creditCardOrders), $creditCardOrders, false, true, 'credit_card'),
        ];
    }

    /**
     * @param list<LogisticsOrderItem> $items
     * @param Collection<int,LogisticsOrder> $orders
     * @return list<LogisticsOrderItem>
     */
    private function itemsForOrders(array $items, Collection $orders): array
    {
        $orderIds = $orders
            ->map(static fn (LogisticsOrder $order): int => (int) $order->getKey())
            ->flip();

        return array_values(array_filter($items, static function (LogisticsOrderItem $item) use ($orderIds): bool {
            return $item->order instanceof LogisticsOrder
                && $orderIds->has((int) $item->order->getKey());
        }));
    }

    /**
     * @param list<LogisticsOrderItem> $items
     * @param Collection<int,LogisticsOrder> $orders
     * @return array<string,mixed>
     */
    private function overviewModule(array $items, Collection $orders, bool $disputesApplicable, bool $creditCardChargebacksApplicable = false, string $paymentKind = 'overall'): array
    {
        $payment = $this->realPaymentSummary($orders);
        $refundAmount = round(match ($paymentKind) {
            'paypal' => (float) $payment['paypal_refund_amount'],
            'credit_card' => (float) $payment['credit_card_refund_amount'],
            default => (float) $payment['paypal_refund_amount'] + (float) $payment['credit_card_refund_amount'],
        }, 4);
        $refundCount = match ($paymentKind) {
            'paypal' => count($payment['paypal_refund_details']),
            'credit_card' => count($payment['credit_card_actual_refund_details']),
            default => count($payment['refund_details']),
        };
        $receivedAmount = $this->sum($items, 'line_revenue_usd');
        $shippedOrders = $orders->filter(fn (LogisticsOrder $order): bool => $this->isActuallyShipped($order));
        $deliveredOrders = $orders->filter(fn (LogisticsOrder $order): bool => $this->isDelivered($order));
        $disputeDetails = $disputesApplicable ? $payment['dispute_details'] : [];
        $disputeCount = count($disputeDetails);
        $disputeOrderCount = count(array_unique(array_filter(array_map(
            static fn (array $dispute): int => (int) ($dispute['order_id'] ?? 0),
            $disputeDetails,
        ))));
        $chargebackDetails = $creditCardChargebacksApplicable
            ? array_values(array_filter(
                $payment['credit_card_refund_details'],
                fn (array $refund): bool => $this->creditCardReasonMatches($refund['refund_reason'] ?? '', self::CREDIT_CARD_ALERT_REASON_KEYWORDS),
            ))
            : [];
        $chargebackOrderCount = count(array_unique(array_filter(array_map(
            static fn (array $refund): int => (int) ($refund['order_id'] ?? 0),
            $chargebackDetails,
        ))));
        $customerServiceRefundDetails = $creditCardChargebacksApplicable
            ? array_values(array_filter(
                $payment['credit_card_refund_details'],
                fn (array $refund): bool => $this->creditCardReasonMatches($refund['refund_reason'] ?? '', self::CREDIT_CARD_CUSTOMER_SERVICE_REASON_KEYWORDS),
            ))
            : [];
        $creditCardDisputeDetails = $creditCardChargebacksApplicable
            ? array_values(array_filter(
                $payment['credit_card_refund_details'],
                fn (array $refund): bool => $this->creditCardReasonMatches($refund['refund_reason'] ?? '', self::CREDIT_CARD_DISPUTE_REASON_KEYWORDS),
            ))
            : [];

        return [
            'unit_count' => $this->sum($items, 'quantity'),
            'order_count' => $orders->count(),
            'received_amount' => $receivedAmount,
            'refund_amount' => $refundAmount,
            'refund_count' => $refundCount,
            'refund_rate' => $receivedAmount > 0 ? round($refundAmount / $receivedAmount * 100, 2) : 0.0,
            'shipping_count' => $shippedOrders->count(),
            'delivery_count' => $deliveredOrders->count(),
            'shipping_rate' => $orders->isEmpty() ? 0.0 : round($shippedOrders->count() / $orders->count() * 100, 2),
            'delivery_rate' => $shippedOrders->isEmpty() ? 0.0 : round($deliveredOrders->count() / $shippedOrders->count() * 100, 2),
            'dispute_applicable' => $disputesApplicable,
            'dispute_count' => $disputeCount,
            'dispute_order_count' => $disputeOrderCount,
            'dispute_amount' => round(array_sum(array_column($disputeDetails, 'amount')), 4),
            'dispute_rate' => $orders->isEmpty() ? 0.0 : round($disputeOrderCount / $orders->count() * 100, 2),
            'dispute_reason_breakdown' => $this->disputeReasonBreakdown($disputeDetails, $disputeCount),
            'chargeback_applicable' => $creditCardChargebacksApplicable,
            'chargeback_count' => count($chargebackDetails),
            'chargeback_order_count' => $chargebackOrderCount,
            'chargeback_amount' => round(array_sum(array_column($chargebackDetails, 'amount')), 4),
            'chargeback_rate' => $receivedAmount > 0 ? round(array_sum(array_column($chargebackDetails, 'amount')) / $receivedAmount * 100, 2) : 0.0,
            'customer_service_refund_count' => count($customerServiceRefundDetails),
            'customer_service_refund_amount' => round(array_sum(array_column($customerServiceRefundDetails, 'amount')), 4),
            'customer_service_refund_rate' => $receivedAmount > 0 ? round(array_sum(array_column($customerServiceRefundDetails, 'amount')) / $receivedAmount * 100, 2) : 0.0,
            'credit_card_dispute_count' => count($creditCardDisputeDetails),
            'credit_card_dispute_amount' => round(array_sum(array_column($creditCardDisputeDetails, 'amount')), 4),
            'credit_card_dispute_rate' => $orders->isEmpty() ? 0.0 : round(count($creditCardDisputeDetails) / $orders->count() * 100, 2),
        ];
    }

    /** @param list<string> $keywords */
    private function creditCardReasonMatches(mixed $reason, array $keywords): bool
    {
        $value = LogisticsCreditCardRefundReason::normalize($reason);

        if ($value === '') {
            return false;
        }

        foreach ($keywords as $keyword) {
            if (str_contains($value, LogisticsCreditCardRefundReason::normalize($keyword))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array<string,mixed>> $disputes
     * @return list<array{reason:string,count:int,amount:float,ratio:float}>
     */
    private function disputeReasonBreakdown(array $disputes, int $total): array
    {
        $groups = [];
        foreach ($disputes as $dispute) {
            $reason = trim((string) ($dispute['reason'] ?? '')) ?: __('logistics.common.not_available');
            $groups[$reason] ??= ['reason' => $reason, 'count' => 0, 'amount' => 0.0];
            $groups[$reason]['count']++;
            $groups[$reason]['amount'] += (float) ($dispute['amount'] ?? 0);
        }

        uasort($groups, static function (array $left, array $right): int {
            return $right['count'] <=> $left['count'] ?: $right['amount'] <=> $left['amount'];
        });

        return array_values(array_map(static function (array $group) use ($total): array {
            return [
                'reason' => $group['reason'],
                'count' => $group['count'],
                'amount' => round((float) $group['amount'], 4),
                'ratio' => $total > 0 ? round((int) $group['count'] / $total * 100, 2) : 0.0,
            ];
        }, $groups));
    }

    /**
     * @param Collection<int,LogisticsOrder> $orders
     * @return array{paypal_refund_amount:float,credit_card_refund_amount:float,paypal_refund_order_ids:list<int>,credit_card_refund_order_ids:list<int>,paypal_dispute_order_ids:list<int>,refund_details:list<array<string,mixed>>,paypal_refund_details:list<array<string,mixed>>,credit_card_refund_details:list<array<string,mixed>>,credit_card_actual_refund_details:list<array<string,mixed>>,dispute_details:list<array<string,mixed>>}
     */
    private function realPaymentSummary(Collection $orders, bool $usePaymentType = false): array
    {
        $paypalRefunds = [];
        $creditCardRefunds = [];
        $disputes = [];
        foreach ($orders as $order) {
            $orderId = (int) $order->getKey();
            if ($usePaymentType ? ($order->payment_type === 'paypal' && $this->isActualPayPalOrder($order)) : $this->isPayPalModuleOrder($order)) {
                foreach ($order->paypalRefunds as $refund) {
                    if (!$refund instanceof LogisticsPayPalRefund) {
                        continue;
                    }
                    if ((int) $refund->logistics_paypal_account_id !== (int) $order->paypal_account_id) {
                        continue;
                    }
                    $key = 'paypal:'.(int) $refund->getKey();
                    $paypalRefunds[$key] ??= $this->paypalRefundDetail($refund, $order);
                }
                foreach ($order->paypalDisputes as $dispute) {
                    if (!$dispute instanceof LogisticsPayPalDispute) {
                        continue;
                    }
                    if ((int) $dispute->logistics_paypal_account_id !== (int) $order->paypal_account_id) {
                        continue;
                    }
                    $key = 'dispute:'.(int) $dispute->getKey();
                    $disputes[$key] ??= $this->paypalDisputeDetail($dispute, $order);
                }
            }
            if ($usePaymentType ? $order->payment_type === 'credit_card' : $this->isCreditCardOrder($order)) {
                foreach ($order->creditCardRefunds as $refund) {
                    $key = 'credit_card:'.(int) $refund->getKey();
                    $creditCardRefunds[$key] ??= $this->creditCardRefundDetail($refund, $order);
                }
            }
        }

        $paypalDetails = array_values($paypalRefunds);
        $creditCardDetails = array_values($creditCardRefunds);
        $creditCardActualRefundDetails = array_values(array_filter(
            $creditCardDetails,
            fn (array $detail): bool => !$this->creditCardReasonMatches(
                $detail['refund_reason'] ?? '',
                self::CREDIT_CARD_DISPUTE_REASON_KEYWORDS,
            ),
        ));

        return [
            'paypal_refund_amount' => round(array_sum(array_column($paypalDetails, 'amount')), 4),
            'credit_card_refund_amount' => round(array_sum(array_column($creditCardActualRefundDetails, 'amount')), 4),
            'paypal_refund_order_ids' => array_values(array_unique(array_map(static fn (array $detail): int => (int) $detail['order_id'], $paypalDetails))),
            'credit_card_refund_order_ids' => array_values(array_unique(array_map(static fn (array $detail): int => (int) $detail['order_id'], $creditCardActualRefundDetails))),
            'paypal_dispute_order_ids' => array_values(array_unique(array_map(static fn (array $detail): int => (int) $detail['order_id'], array_values($disputes)))),
            'refund_details' => array_values(array_merge($paypalDetails, $creditCardActualRefundDetails)),
            'paypal_refund_details' => $paypalDetails,
            'credit_card_refund_details' => $creditCardDetails,
            'credit_card_actual_refund_details' => $creditCardActualRefundDetails,
            'dispute_details' => array_values($disputes),
        ];
    }

    /** @return array<string,mixed> */
    private function paypalRefundDetail(LogisticsPayPalRefund $refund, LogisticsOrder $order): array
    {
        $linkedDisputes = $refund->disputeLinks
            ->map(fn ($link): string => (string) ($link->dispute?->dispute_id ?? ''))
            ->filter()->unique()->values()->all();

        return [
            'id' => 'paypal:'.(int) $refund->getKey(),
            'payment_method' => 'paypal',
            'payment_method_label' => __('logistics.product_statistics.payment_methods.paypal'),
            'order_id' => (int) $order->getKey(),
            'order_detail_url' => route('logistics.orders.detail', ['order' => (int) $order->getKey()]),
            'store' => (string) ($order->store_name ?: __('logistics.common.unassigned_store')),
            'shopify_order_number' => (string) ($order->shopify_order_number ?: __('logistics.common.not_available')),
            'bill_number' => (string) ($order->bill_number ?: __('logistics.common.not_available')),
            'subscription_type' => (string) ($order->subscription_type ?: __('logistics.common.not_available')),
            'original_payment_amount' => round((float) $order->paid_amount_usd, 4),
            'payment_status' => (string) ($order->payment_status ?: __('logistics.common.not_available')),
            'refund_number' => (string) $refund->refund_transaction_id,
            'amount' => $this->paypalRefundAmount($refund),
            'refund_reason' => (string) ($refund->manual_reason ?: $refund->refund_reason ?: $refund->eventLabel()),
            'source_reason' => (string) ($refund->refund_reason ?: $refund->eventLabel()),
            'manual_reason' => (string) ($refund->manual_reason ?: ''),
            'status' => $refund->statusLabel(),
            'linked_disputes' => $linkedDisputes,
            'imported_at' => $this->dateTime($refund->refunded_at ?: $refund->created_at),
            'sort_time' => ($refund->refunded_at ?: $refund->created_at)?->timestamp ?? 0,
        ];
    }

    /** @return array<string,mixed> */
    private function creditCardRefundDetail(object $refund, LogisticsOrder $order): array
    {
        return [
            'id' => 'credit_card:'.(int) $refund->getKey(),
            'payment_method' => 'credit_card',
            'payment_method_label' => __('logistics.product_statistics.payment_methods.credit_card'),
            'order_id' => (int) $order->getKey(),
            'order_detail_url' => route('logistics.orders.detail', ['order' => (int) $order->getKey()]),
            'store' => (string) ($order->store_name ?: __('logistics.common.unassigned_store')),
            'shopify_order_number' => (string) ($order->shopify_order_number ?: __('logistics.common.not_available')),
            'bill_number' => (string) ($order->bill_number ?: __('logistics.common.not_available')),
            'subscription_type' => (string) ($order->subscription_type ?: __('logistics.common.not_available')),
            'original_payment_amount' => round((float) $order->paid_amount_usd, 4),
            'payment_status' => (string) ($order->payment_status ?: __('logistics.common.not_available')),
            'refund_number' => (string) $refund->refund_reference,
            'amount' => round((float) $refund->refund_amount_usd, 4),
            'refund_reason' => (string) ($refund->refund_reason ?: __('logistics.common.not_available')),
            'source_reason' => '',
            'manual_reason' => (string) ($refund->refund_reason ?: ''),
            'status' => __('logistics.product_statistics.credit_card_refund_status'),
            'linked_disputes' => [],
            'imported_at' => $this->dateTime($refund->occurred_at),
            'sort_time' => $refund->occurred_at?->timestamp ?? 0,
        ];
    }

    /** @return array<string,mixed> */
    private function paypalDisputeDetail(LogisticsPayPalDispute $dispute, LogisticsOrder $order): array
    {
        $refunds = $dispute->refundLinks
            ->map(function ($link): array {
                $refund = $link->refund;

                return [
                    'refund_number' => (string) ($refund?->refund_transaction_id ?: __('logistics.common.not_available')),
                    'amount' => $refund instanceof LogisticsPayPalRefund ? $this->paypalRefundAmount($refund) : 0.0,
                    'reason' => (string) ($refund?->manual_reason ?: $refund?->refund_reason ?: $refund?->eventLabel() ?: ''),
                ];
            })
            ->values()->all();

        return [
            'id' => 'dispute:'.(int) $dispute->getKey(),
            'order_id' => (int) $order->getKey(),
            'order_detail_url' => route('logistics.orders.detail', ['order' => (int) $order->getKey()]),
            'store' => (string) ($order->store_name ?: __('logistics.common.unassigned_store')),
            'shopify_order_number' => (string) ($order->shopify_order_number ?: __('logistics.common.not_available')),
            'bill_number' => (string) ($order->bill_number ?: __('logistics.common.not_available')),
            'dispute_id' => (string) $dispute->dispute_id,
            'disputed_transaction_id' => (string) ($dispute->disputed_transaction_id ?: __('logistics.common.not_available')),
            'amount' => round((float) ($dispute->dispute_amount_usd ?? $dispute->original_amount ?? 0), 4),
            'currency' => (string) ($dispute->currency_code ?: 'USD'),
            'reason' => $dispute->reasonLabel(),
            'stage' => $dispute->typeLabel(),
            'status' => $dispute->statusLabel(),
            'outcome' => $dispute->outcomeLabel(),
            'seller_response_due_at' => $this->dateTime($dispute->seller_response_due_at),
            'updated_at' => $this->dateTime($dispute->dispute_updated_at),
            'happened_at' => $this->dateTime($dispute->dispute_created_at),
            'linked_refunds' => $refunds,
            'sort_time' => ($dispute->dispute_updated_at ?: $dispute->dispute_created_at)?->timestamp ?? 0,
        ];
    }

    /**
     * Full source refund is shown against every product included in the same
     * order, as explicitly required. It is never revenue-ratio allocated.
     *
     * @param list<LogisticsOrderItem> $items
     * @param array<string,mixed> $payment
     * @return list<array<string,mixed>>
     */
    private function relatedOrders(array $items, array $payment, bool $usePaymentType = false): array
    {
        $orders = [];
        foreach ($items as $item) {
            $order = $item->order;
            if (!$order instanceof LogisticsOrder) {
                continue;
            }
            $id = (int) $order->getKey();
            $kind = $usePaymentType
                ? (in_array($order->payment_type, ['paypal', 'credit_card'], true) ? $order->payment_type : 'unknown')
                : ($this->isPayPalModuleOrder($order) ? 'paypal' : ($this->isCreditCardOrder($order) ? 'credit_card' : 'unknown'));
            $orders[$id] ??= [
                'order_id' => $id,
                'detail_url' => route('logistics.orders.detail', ['order' => $id]),
                'store' => (string) ($order->store_name ?: __('logistics.common.unassigned_store')),
                'shopify_order_number' => (string) ($order->shopify_order_number ?: __('logistics.common.not_available')),
                'bill_number' => (string) ($order->bill_number ?: __('logistics.common.not_available')),
                'tongtu_product_codes' => [],
                'tongtu_skus' => [],
                'shopify_skus' => [],
                'quantity' => 0.0,
                'revenue' => 0.0,
                'paypal_refund' => 0.0,
                'credit_card_refund' => 0.0,
                'actual_refund' => 0.0,
                'paypal_dispute_count' => 0,
                'tracking_number' => (string) ($order->tracking_number ?: __('logistics.common.not_available')),
                'logistics_status' => (string) ($order->logistics_status ?: __('logistics.common.not_available')),
                'payment_method' => $kind === 'unknown'
                    ? __('logistics.common.not_available')
                    : __('logistics.product_statistics.payment_methods.'.$kind),
                'payment_kind' => $kind,
                'order_created_at' => $this->dateTime($order->paid_at),
                '_sort_time' => $order->paid_at?->timestamp ?? 0,
            ];
            $orders[$id]['quantity'] += (float) $item->quantity;
            $orders[$id]['revenue'] += (float) $item->line_revenue_usd;
            foreach (['tongtu_product_code' => 'tongtu_product_codes', 'tongtu_sku' => 'tongtu_skus', 'shopify_sku' => 'shopify_skus'] as $field => $target) {
                $value = trim((string) $item->{$field});
                if ($value !== '') {
                    $orders[$id][$target][mb_strtolower($value)] = $value;
                }
            }
        }

        foreach ($payment['paypal_refund_details'] as $refund) {
            if (isset($orders[$refund['order_id']])) {
                $orders[$refund['order_id']]['paypal_refund'] += (float) $refund['amount'];
            }
        }
        foreach ($payment['credit_card_actual_refund_details'] as $refund) {
            if (isset($orders[$refund['order_id']])) {
                $orders[$refund['order_id']]['credit_card_refund'] += (float) $refund['amount'];
            }
        }
        foreach ($payment['dispute_details'] as $dispute) {
            if (isset($orders[$dispute['order_id']])) {
                $orders[$dispute['order_id']]['paypal_dispute_count']++;
            }
        }
        foreach ($orders as &$order) {
            $order['quantity'] = round((float) $order['quantity'], 4);
            $order['revenue'] = round((float) $order['revenue'], 4);
            $order['paypal_refund'] = round((float) $order['paypal_refund'], 4);
            $order['credit_card_refund'] = round((float) $order['credit_card_refund'], 4);
            $order['actual_refund'] = round($order['paypal_refund'] + $order['credit_card_refund'], 4);
            $order['tongtu_product_codes'] = array_values($order['tongtu_product_codes']);
            $order['tongtu_skus'] = array_values($order['tongtu_skus']);
            $order['shopify_skus'] = array_values($order['shopify_skus']);
        }
        unset($order);
        uasort($orders, static fn (array $left, array $right): int => $right['_sort_time'] <=> $left['_sort_time']);

        return array_values(array_map(static function (array $order): array {
            unset($order['_sort_time']);

            return $order;
        }, $orders));
    }

    /** @param list<LogisticsOrderItem> $items
     * @return list<array<string,mixed>>
     */
    private function storeMetrics(array $items): array
    {
        $groups = [];
        foreach ($items as $item) {
            $key = trim((string) $item->getAttribute('statistics_store_name')) ?: __('logistics.common.unassigned_store');
            $groups[$key][] = $item;
        }
        ksort($groups);

        return array_map(function (array $group, string $store): array {
            $summary = $this->summary($group);

            return ['name' => $store, ...$summary];
        }, $groups, array_keys($groups));
    }

    /** @param list<LogisticsOrderItem> $items
     * @return list<array<string,mixed>>
     */
    private function trend(array $items): array
    {
        $groups = [];
        foreach ($items as $item) {
            $date = $item->getAttribute('statistics_order_created_at')
                ? Carbon::parse($item->getAttribute('statistics_order_created_at'))->timezone('Asia/Shanghai')->format('Y-m-d')
                : __('logistics.common.not_available');
            $groups[$date][] = $item;
        }
        ksort($groups);

        return array_map(function (array $group, string $date): array {
            $summary = $this->summary($group);

            return ['label' => $date, ...$summary];
        }, $groups, array_keys($groups));
    }

    /**
     * Applies every row-level filter before any product aggregation.  This is
     * intentionally shared by the aggregate query and the detail query so a
     * product can never show a list total that differs from its detail modal.
     *
     * @param array<string,mixed> $filters
     */
    private function applyBaseFilters(object $query, array $filters, string $itemTable = 'logistics_order_items', string $orderTable = 'logistics_orders', ?string $mappingTable = null): void
    {
        $this->applyDateFilters($query, $filters, $orderTable);
        if (trim((string) ($filters['store'] ?? '')) !== '') {
            $query->where($orderTable.'.store_name', $filters['store']);
        }

        if (array_key_exists('include_product_codes', $filters)) {
            $codes = array_values(array_filter((array) $filters['include_product_codes']));
            if ($codes === []) $query->whereRaw('1 = 0');
            else $query->whereIn(DB::raw("LOWER(TRIM({$itemTable}.tongtu_product_code))"), $codes);
        }
        $excludedCodes = array_values(array_filter((array) ($filters['exclude_product_codes'] ?? [])));
        if ($excludedCodes !== []) {
            $query->whereNotIn(DB::raw("LOWER(TRIM({$itemTable}.tongtu_product_code))"), $excludedCodes);
        }

        if (!empty($filters['exclude_tipping'])) {
            $query->whereRaw("LOWER(TRIM(COALESCE({$itemTable}.product_title, ''))) <> 'tipping'")
                ->whereRaw("LOWER(TRIM(COALESCE({$itemTable}.tongtu_product_name, ''))) <> 'tipping'");
        }

        $name = trim((string) ($filters['name'] ?? ''));
        if ($name !== '') {
            $query->where(function ($nested) use ($itemTable, $name): void {
                $nested->where($itemTable.'.product_title', 'like', '%'.$name.'%')
                    ->orWhere($itemTable.'.tongtu_product_name', 'like', '%'.$name.'%');
            });
        }

        $includeAliExpress = !empty($filters['include_aliexpress_products']);
        $keyword = trim((string) ($filters['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($nested) use ($itemTable, $mappingTable, $keyword, $includeAliExpress): void {
                $nested->where($itemTable.'.shopify_sku', 'like', '%'.$keyword.'%')
                    ->orWhere($itemTable.'.tongtu_product_code', 'like', '%'.$keyword.'%')
                    ->orWhere($itemTable.'.tongtu_sku', 'like', '%'.$keyword.'%')
                    ->orWhere($itemTable.'.variant_title', 'like', '%'.$keyword.'%')
                    ->orWhere($itemTable.'.product_title', 'like', '%'.$keyword.'%')
                    ->orWhere($itemTable.'.tongtu_product_name', 'like', '%'.$keyword.'%');
                if ($mappingTable !== null) {
                    $nested->orWhere($mappingTable.'.tongtu_product_code', 'like', '%'.$keyword.'%')
                        ->orWhere($mappingTable.'.tongtu_sku', 'like', '%'.$keyword.'%')
                        ->orWhere($mappingTable.'.tongtu_product_name', 'like', '%'.$keyword.'%')
                        ->orWhere($mappingTable.'.tongtu_product_packing_name', 'like', '%'.$keyword.'%');
                }
                if ($includeAliExpress) {
                    $nested->orWhere($itemTable.'.aliexpress_product_id', 'like', '%'.$keyword.'%');
                }
            });
        }

        $matchStatus = trim((string) ($filters['match_status'] ?? ''));
        if ($includeAliExpress && $matchStatus !== '' && $matchStatus !== 'matched') {
            $query->whereNull($itemTable.'.aliexpress_product_id');
        }
        if ($matchStatus === 'matched') {
            $query->where(function ($matched) use ($itemTable, $mappingTable, $includeAliExpress): void {
                if ($mappingTable !== null) {
                    $matched->where($mappingTable.'.status', LogisticsTongtuSkuMapping::STATUS_MATCHED);
                } else {
                    $matched->whereNotNull($itemTable.'.tongtu_product_code')
                        ->whereRaw("TRIM({$itemTable}.tongtu_product_code) <> ''");
                }
                if ($includeAliExpress) {
                    $matched->orWhereNotNull($itemTable.'.aliexpress_product_id');
                }
            });
        } elseif ($matchStatus === 'unmatched') {
            if ($mappingTable !== null) {
                $query->where(function ($mapping) use ($mappingTable): void {
                    $mapping->whereNull($mappingTable.'.id')
                        ->orWhere($mappingTable.'.status', '<>', LogisticsTongtuSkuMapping::STATUS_MATCHED);
                });
            } else {
                $query->where(function ($productCode) use ($itemTable): void {
                    $productCode->whereNull($itemTable.'.tongtu_product_code')
                        ->orWhereRaw("TRIM({$itemTable}.tongtu_product_code) = ''");
                });
            }
        } elseif ($mappingTable !== null && in_array($matchStatus, [
            LogisticsTongtuSkuMapping::STATUS_QUEUED,
            LogisticsTongtuSkuMapping::STATUS_NOT_FOUND,
            LogisticsTongtuSkuMapping::STATUS_CONFLICT,
            LogisticsTongtuSkuMapping::STATUS_FAILED,
        ], true)) {
            $query->where($mappingTable.'.status', $matchStatus);
        }
    }

    /** @param array<string,mixed> $filters */
    private function applyDateFilters(object $query, array $filters, string $orderTable = 'logistics_orders'): void
    {
        $column = $orderTable.(($filters['date_mode'] ?? '') === 'placed' ? '.order_created_at' : '.paid_at');
        if (trim((string) ($filters['date_from'] ?? '')) !== '') {
            $query->where($column, '>=', Carbon::parse($filters['date_from'], 'Asia/Shanghai')->startOfDay()->utc()->toDateTimeString());
        }
        if (trim((string) ($filters['date_to'] ?? '')) !== '') {
            $query->where($column, '<=', Carbon::parse($filters['date_to'], 'Asia/Shanghai')->endOfDay()->utc()->toDateTimeString());
        }
    }

    /** PayPal switches to its real event timestamps only in event mode. */
    private function applyPayPalEventDateFilters(object $query, array $filters, string $column): void
    {
        if (($filters['date_mode'] ?? 'order') !== 'event') {
            return;
        }
        if (trim((string) ($filters['date_from'] ?? '')) !== '') {
            $query->where($column, '>=', Carbon::parse($filters['date_from'], 'Asia/Shanghai')->startOfDay()->utc()->toDateTimeString());
        }
        if (trim((string) ($filters['date_to'] ?? '')) !== '') {
            $query->where($column, '<=', Carbon::parse($filters['date_to'], 'Asia/Shanghai')->endOfDay()->utc()->toDateTimeString());
        }
    }

    /** @param list<LogisticsOrderItem> $items
     * @return Collection<int,LogisticsOrder>
     */
    private function ordersForItems(array $items): Collection
    {
        return collect($items)->map(fn (LogisticsOrderItem $item) => $item->order)
            ->filter(fn ($order): bool => $order instanceof LogisticsOrder)
            ->keyBy(fn (LogisticsOrder $order): int => (int) $order->getKey())
            ->values();
    }

    private function isPaidOrder(LogisticsOrder $order): bool
    {
        return $order->paid_at !== null || (float) $order->paid_amount_usd > 0;
    }

    private function isActuallyShipped(LogisticsOrder $order): bool
    {
        return in_array((string) $order->logistics_status, [
            LogisticsOrder::LOGISTICS_IN_TRANSIT,
            LogisticsOrder::LOGISTICS_EXCEPTION,
            LogisticsOrder::LOGISTICS_DELIVERED,
        ], true);
    }

    private function isDelivered(LogisticsOrder $order): bool
    {
        return (string) $order->logistics_status === LogisticsOrder::LOGISTICS_DELIVERED;
    }

    private function isActualPayPalOrder(LogisticsOrder $order): bool
    {
        return $order->paypal_account_id !== null && $order->paypal_association_source === 'actual_transaction';
    }

    private function isPayPalModuleOrder(LogisticsOrder $order): bool
    {
        return $this->isActualPayPalOrder($order) && !$this->hasCreditCardTag($order);
    }

    private function isCreditCardOrder(LogisticsOrder $order): bool
    {
        return $this->hasCreditCardTag($order);
    }

    private function hasCreditCardTag(LogisticsOrder $order): bool
    {
        $payload = $order->shopify_payload;
        if (is_string($payload)) {
            $payload = json_decode($payload, true);
        }
        if (!is_array($payload)) {
            return false;
        }

        $tags = $payload['tags'] ?? [];
        if (is_string($tags)) {
            $tags = explode(',', $tags);
        }

        foreach ((array) $tags as $tag) {
            if (is_string($tag) && str_contains(mb_strtolower(trim($tag)), 'creditcardby')) {
                return true;
            }
        }

        return false;
    }

    private function paypalRefundAmount(LogisticsPayPalRefund $refund): float
    {
        if ($refund->refund_amount_usd !== null) {
            return round((float) $refund->refund_amount_usd, 4);
        }

        return strtoupper((string) $refund->currency_code) === 'USD'
            ? round((float) $refund->original_amount, 4)
            : 0.0;
    }

    private function productKey(LogisticsOrderItem $item): string
    {
        $productCode = trim((string) $item->tongtu_product_code);
        if ($productCode !== '') {
            return 'tongtu-product-code:'.mb_strtolower($productCode);
        }

        $shopifySku = trim((string) $item->shopify_sku);
        if ($shopifySku !== '') {
            return 'shopify-sku:'.mb_strtolower($shopifySku);
        }

        $tongtuSku = trim((string) $item->tongtu_sku);
        if ($tongtuSku !== '') {
            return 'tongtu-sku:'.mb_strtolower($tongtuSku);
        }

        $shopifyProductId = trim((string) $item->shopify_product_id);
        if ($shopifyProductId !== '') {
            return 'shopify-product:'.mb_strtolower($shopifyProductId);
        }

        // Historic rows can lack a Shopify product ID. In that case the product
        // title is intentionally the fallback key, so variants are still kept
        // under one product rather than split by their individual SKU.
        $productName = mb_strtolower(trim((string) ($item->tongtu_product_name ?: $item->product_title)));
        if ($productName !== '') {
            return 'product-name:'.$productName;
        }

        return 'sku:'.(mb_strtolower(trim((string) ($item->tongtu_product_code ?: $item->tongtu_sku ?: $item->shopify_sku))) ?: '__missing__');
    }

    private function productTitle(LogisticsOrderItem $item): string
    {
        return trim((string) $item->product_title) ?: trim((string) $item->tongtu_product_name) ?: __('logistics.product_statistics.unnamed_product');
    }

    private function matchedChineseProductName(string $productTitle, string $matchedName): ?string
    {
        $productTitle = trim($productTitle);
        $matchedName = trim($matchedName);

        if ($matchedName === '' || $matchedName === $productTitle || !preg_match('/\\p{Han}/u', $matchedName)) {
            return null;
        }

        return $matchedName;
    }

    private function productCode(LogisticsOrderItem $item): string
    {
        return trim((string) ($item->tongtu_product_code ?: $item->tongtu_sku ?: $item->shopify_sku)) ?: __('logistics.common.not_available');
    }

    /** @param list<LogisticsOrderItem> $items */
    private function searchText(array $items): string
    {
        return implode(' ', array_map(static fn (LogisticsOrderItem $item): string => implode(' ', [
            (string) $item->product_title,
            (string) $item->variant_title,
            (string) $item->shopify_sku,
            (string) $item->tongtu_product_code,
            (string) $item->tongtu_sku,
            (string) $item->tongtu_product_name,
        ]), $items));
    }

    /** @param list<LogisticsOrderItem> $items */
    private function firstImage(array $items): ?string
    {
        foreach ($items as $item) {
            if (filled($item->product_image_url)) {
                return (string) $item->product_image_url;
            }
        }

        return null;
    }

    /** @param list<LogisticsOrderItem> $items */
    private function sum(array $items, string $field): float
    {
        return round(array_sum(array_map(fn (LogisticsOrderItem $item): float => $this->number($item->{$field}) ?? 0.0, $items)), 4);
    }

    private function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private function dateTime(mixed $value): string
    {
        if (!$value) {
            return __('logistics.common.not_available');
        }
        try {
            return Carbon::parse($value)->timezone('Asia/Shanghai')->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return __('logistics.common.not_available');
        }
    }
}
