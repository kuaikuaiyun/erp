<?php

namespace App\Portals\Aikaipin;

use App\Models\AikaipinProduct;
use App\Models\AikaipinProductPage;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AiProductOrderStatisticsService
{
    /**
     * Logistics orders may contain either the normalized FinanceSync values or
     * the Chinese values written by the Shopify order synchronization service.
     */
    private const ELIGIBLE_PAYMENT_STATUSES = [
        'paid',
        'partially_paid',
        'partially_refunded',
        'refunded',
        '已付款',
        '部分付款',
        '部分退款',
        '已退款',
    ];

    /**
     * @param  list<int>  $publicationIds
     * @return Collection<int, array{order_count:int,item_quantity:float,revenue:float,first_order_at:?string,last_order_at:?string}>
     */
    public function forPublications(array $publicationIds, ?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection
    {
        $publicationIds = collect($publicationIds)
            ->map(static fn (mixed $id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values();

        if ($publicationIds->isEmpty()) {
            return collect();
        }

        $statistics = collect();
        foreach ($publicationIds->chunk(500) as $ids) {
            $rows = $this->query($ids->all(), $from, $to);
            foreach ($rows as $row) {
                $statistics->put((int) $row->publication_id, [
                    'order_count' => (int) $row->order_count,
                    'item_quantity' => (float) $row->item_quantity,
                    'revenue' => (float) $row->revenue,
                    'first_order_at' => $row->first_order_at ?: null,
                    'last_order_at' => $row->last_order_at ?: null,
                ]);
            }
        }

        return $statistics;
    }

    /**
     * Aggregate successful publications by product. Orders are de-duplicated
     * within each product even when one order contains multiple matching SKUs.
     *
     * @param list<int> $publicationIds
     * @return Collection<int, array{order_count:int,item_quantity:float,revenue:float,first_order_at:?string,last_order_at:?string}>
     */
    public function forProducts(array $publicationIds, ?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection
    {
        return $this->publicationItems($publicationIds, $from, $to)->groupBy('product_id')
            ->map(fn ($items) => $this->itemTotals($items));
    }

    public function itemTotals(Collection $items): array
    {
        $orderIds = $items->pluck('order_id')->map(static fn (mixed $id): int => (int) $id)->filter()->unique();
        $rateOrderIds = $items->filter(static fn (object $item): bool => (bool) ($item->refund_rate_base ?? false))
            ->pluck('order_id')->map(static fn (mixed $id): int => (int) $id)->filter()->unique();
        // Older/manual rows may not carry payment metadata. Keep the rate
        // usable for them by falling back to the displayed order population.
        if ($rateOrderIds->isEmpty()) $rateOrderIds = $orderIds;
        $refundedOrderCount = $items->filter(static fn (object $item): bool => (bool) ($item->has_refund ?? false))
            ->pluck('order_id')->map(static fn (mixed $id): int => (int) $id)->filter()->unique()->count();
        $refundedOrderCount = $items->filter(static fn (object $item): bool => (bool) ($item->has_refund ?? false)
            && $rateOrderIds->contains((int) $item->order_id))
            ->pluck('order_id')->map(static fn (mixed $id): int => (int) $id)->filter()->unique()->count();

        return [
            'order_count' => $orderIds->count(),
            'manual_order_count' => $items->filter(static fn (object $item): bool => ! empty($item->manual_assignment_id))
                ->pluck('order_id')->unique()->count(),
            'refunded_order_count' => $refundedOrderCount,
            'refund_base_order_count' => $rateOrderIds->count(),
            'refund_rate' => $rateOrderIds->count() > 0 ? round($refundedOrderCount / $rateOrderIds->count() * 100, 2) : 0.0,
            'item_quantity' => (float) $items->sum('quantity'),
            'revenue' => round((float) $items->sum('line_revenue_usd'), 4),
            'first_order_at' => $items->min('order_created_at'),
            'last_order_at' => $items->max('order_created_at'),
        ];
    }

    /**
     * Mark matched order lines that have a real refund in either payment channel.
     * The payment portal uses the same order-level de-duplicated denominator.
     */
    public function markRefundedItems(Collection $items): Collection
    {
        $orderIds = $items->pluck('order_id')->map(static fn (mixed $id): int => (int) $id)->filter()->unique()->values();
        if ($orderIds->isEmpty()) return $items;

        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $orders = $db->table('logistics_orders')->whereIn('id', $orderIds->all())
            ->get(['id', 'payment_type', 'payment_method', 'paypal_account_id', 'paypal_association_source'])
            ->keyBy('id');
        $paypalAccounts = $orders->filter(fn ($order): bool => (string) ($order->payment_type ?? '') === 'paypal'
            && (int) ($order->paypal_account_id ?? 0) > 0
            && (string) ($order->paypal_association_source ?? '') === 'actual_transaction')
            ->mapWithKeys(fn ($order): array => [(int) $order->id => (int) $order->paypal_account_id]);
        $cardOrders = $orders->filter(fn ($order): bool => (string) ($order->payment_type ?? '') === 'credit_card')
            ->keys()->map(fn ($id): int => (int) $id)->flip();
        $refunded = collect();
        foreach ($orderIds->chunk(1000) as $chunk) {
            $ids = $chunk->all();
            foreach ($db->table('logistics_paypal_refunds')->whereIn('logistics_order_id', $ids)
                ->get(['logistics_order_id', 'logistics_paypal_account_id']) as $refund) {
                $orderId = (int) $refund->logistics_order_id;
                if (($paypalAccounts->get($orderId) ?? 0) === (int) $refund->logistics_paypal_account_id) $refunded->push($orderId);
            }
            $refunded = $refunded->merge($db->table('logistics_credit_card_refunds')->whereIn('logistics_order_id', $ids)
                ->where('refund_amount_usd', '>', 0)->pluck('logistics_order_id'));
        }
        $refundedIds = $refunded->map(static fn (mixed $id): int => (int) $id)->filter()->unique()->flip();

        return $items->map(static function (object $item) use ($refundedIds, $paypalAccounts, $cardOrders): object {
            $item->refund_rate_base = $paypalAccounts->has((int) $item->order_id) || $cardOrders->has((int) $item->order_id);
            $item->has_refund = $refundedIds->has((int) $item->order_id);
            return $item;
        });
    }

    /**
     * @return Collection<int, array{
     *     id:int,order_number:string,shopify_order_id:string,store_id:int,store_name:string,store_domain:string,
     *     ordered_at:?string,item_quantity:float,revenue:float,items:list<array{product_title:string,variant_title:string,sku:string,quantity:float,revenue:float}>
     * }>
     */
    public function ordersForPublication(int $publicationId, ?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection
    {
        return $this->ordersForPublications([$publicationId], $from, $to);
    }

    /**
     * @param list<int> $publicationIds
     * @return Collection<int, array{
     *     id:int,order_number:string,shopify_order_id:string,store_name:string,store_domain:string,
     *     ordered_at:?string,item_quantity:float,revenue:float,publishers:list<string>,publication_ids:list<int>,
     *     items:list<array{publication_id:int,product_title:string,variant_title:string,sku:string,quantity:float,revenue:float}>
     * }>
     */
    public function ordersForPublications(array $publicationIds, ?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection
    {
        return $this->formatOrders($this->publicationItems($publicationIds, $from, $to));
    }

    public function publicationItems(array $publicationIds, ?CarbonInterface $from, ?CarbonInterface $to): Collection
    {
        $publicationIds = collect($publicationIds)
            ->map(static fn (mixed $id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
        if ($publicationIds === []) {
            return collect();
        }

        $currentMatch = $this->identifierMatchSql('publications', 'items');
        $candidateMatch = $this->identifierMatchSql('candidate', 'items');
        $placeholders = implode(',', array_fill(0, count($publicationIds), '?'));
        $bindings = $publicationIds;
        $dateSql = '';

        if ($from !== null) {
            $dateSql .= ' AND orders.paid_at >= ?';
            $bindings[] = $from->toDateTimeString();
        }
        if ($to !== null) {
            $dateSql .= ' AND orders.paid_at < ?';
            $bindings[] = $to->toDateTimeString();
        }

        $sql = <<<SQL
            SELECT
                publications.id AS publication_id,
                publications.aikaipin_product_id AS product_id,
                publications.published_by_name,
                orders.id AS order_id,
                orders.shopify_order_number,
                orders.shopify_order_id,
                orders.assistant_domain_store_id,
                orders.store_name,
                orders.source_shop_domain,
                orders.paid_at AS order_created_at,
                items.id AS item_id,
                items.product_title,
                items.variant_title,
                items.shopify_sku,
                items.quantity,
                items.line_revenue_usd
            FROM ai_product_shopify_publications AS publications
            INNER JOIN logistics_orders AS orders
                ON orders.assistant_domain_store_id = publications.assistant_domain_store_id
                AND orders.paid_at >= publications.published_at
            INNER JOIN logistics_order_items AS items
                ON items.logistics_order_id = orders.id
                AND {$currentMatch}
            LEFT JOIN assistant_shopify_store_orders AS source_orders
                ON source_orders.assistant_domain_store_id = orders.assistant_domain_store_id
                AND source_orders.shopify_order_id = orders.shopify_order_id
            WHERE publications.id IN ({$placeholders})
                AND publications.status = 'success'
                AND publications.published_at IS NOT NULL
                AND orders.paid_at IS NOT NULL
                AND {$this->eligiblePaymentStatusSql('orders')}
                AND (source_orders.id IS NULL OR (source_orders.is_test = 0 AND source_orders.shopify_cancelled_at IS NULL))
                {$dateSql}
                AND publications.id = (
                    SELECT candidate.id
                    FROM ai_product_shopify_publications AS candidate
                    WHERE candidate.status = 'success'
                        AND candidate.published_at IS NOT NULL
                        AND candidate.assistant_domain_store_id = orders.assistant_domain_store_id
                        AND candidate.published_at <= orders.paid_at
                        AND {$candidateMatch}
                    ORDER BY candidate.published_at DESC, candidate.id DESC
                    LIMIT 1
                )
            ORDER BY orders.paid_at DESC, orders.id DESC, items.id ASC
        SQL;

        $rows = DB::connection(config('admin.database.connection') ?: config('database.default'))
            ->select($sql, $bindings);

        return collect($rows)->keyBy('item_id')->values();
    }

    /** 全库判重，不能先按创建人或关键词缩小范围。 */
    public function skuOwnership(): array
    {
        $owners = [];
        $conflicts = [];
        foreach (AikaipinProduct::query()->select(['id', 'sku'])->lazyById() as $product) {
            foreach ($product->skuValues() as $value) {
                $sku = mb_strtolower(trim($value));
                // AI 开品的兜底归属只认 AI- 前缀，避免普通 SKU 与产品库中的历史 SKU 误匹配。
                if ($sku === '' || ! preg_match('/^ai-/i', $sku)) continue;
                $owners[$sku] ??= (int) $product->id;
                if ($owners[$sku] !== (int) $product->id) {
                    $owners[$sku] = 0;
                    $conflicts[$sku] = true;
                }
            }
        }

        $referenceOwners = [];
        $referenceConflicts = [];
        $referenceProductIds = [];
        foreach (AikaipinProductPage::query()->select(['aikaipin_product_id', 'shopify_data'])->lazyById() as $page) {
            $title = mb_strtolower(trim((string) (($page->shopifyData()['title'] ?? '') ?: $page->name)));
            if ($title === '') continue;
            $referenceProductIds[$title][(int) $page->aikaipin_product_id] = true;
            $referenceOwners[$title] ??= (int) $page->aikaipin_product_id;
            if ($referenceOwners[$title] !== (int) $page->aikaipin_product_id) {
                $referenceOwners[$title] = 0;
                $referenceConflicts[$title] = true;
            }
        }

        return [
            'owners' => $owners,
            'conflicts' => array_keys($conflicts),
            'reference_owners' => $referenceOwners,
            'reference_conflicts' => array_keys($referenceConflicts),
            'reference_conflict_product_ids' => collect($referenceConflicts)
                ->keys()->flatMap(fn (string $title): array => array_keys($referenceProductIds[$title] ?? []))
                ->map(fn ($id): int => (int) $id)->unique()->values()->all(),
        ];
    }

    /** 全库判重，不能先按创建人或关键词缩小范围。仅返回唯一且以 AI- 开头的 SKU。 */
    public function uniqueSkuOwners(): array
    {
        return array_filter($this->skuOwnership()['owners']);
    }

    /** 已被任何有效上架记录认领的订单行不能再按 SKU 归属，即使该记录不在当前筛选范围内。 */
    public function skuItems(array $owners, array $filters, CarbonInterface $from, CarbonInterface $to, array $referenceOwners = []): Collection
    {
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $match = $this->identifierMatchSql('candidate', 'items');
        $items = collect();
        $matchKeys = array_values(array_unique(array_merge(array_keys($owners), array_keys($referenceOwners))));
        foreach (array_chunk($matchKeys, 1000) as $skus) {
            $query = $db->table('logistics_order_items as items')
                ->join('logistics_orders as orders', 'orders.id', '=', 'items.logistics_order_id')
                ->leftJoin('assistant_domain_stores as stores', 'stores.id', '=', 'orders.assistant_domain_store_id')
                ->leftJoin('assistant_shopify_store_orders as source_orders', function ($join) {
                    $join->on('source_orders.assistant_domain_store_id', '=', 'orders.assistant_domain_store_id')
                        ->on('source_orders.shopify_order_id', '=', 'orders.shopify_order_id');
                })
                ->where(function ($query) use ($skus, $owners, $referenceOwners): void {
                    foreach (['shopify_sku', 'tongtu_sku', 'tongtu_product_code'] as $column) {
                        $skuKeys = array_values(array_intersect($skus, array_keys($owners)));
                        if ($skuKeys !== []) $query->orWhereIn(DB::raw("LOWER(TRIM(items.{$column}))"), $skuKeys);
                    }
                    $referenceKeys = array_values(array_intersect($skus, array_keys($referenceOwners)));
                    if ($referenceKeys !== []) $query->orWhereIn(DB::raw('LOWER(TRIM(items.product_title))'), $referenceKeys);
                })
                ->where('orders.paid_at', '>=', $from)->where('orders.paid_at', '<', $to)
                ->whereRaw($this->eligiblePaymentStatusSql('orders'))
                ->whereRaw('(source_orders.id IS NULL OR (source_orders.is_test = 0 AND source_orders.shopify_cancelled_at IS NULL))')
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ai_product_shopify_publications as candidate')
                    ->where('candidate.status', 'success')
                    ->whereColumn('candidate.assistant_domain_store_id', 'orders.assistant_domain_store_id')
                    ->whereColumn('candidate.published_at', '<=', 'orders.paid_at')->whereRaw($match))
                ->selectRaw('NULL AS publication_id, NULL AS published_by_name, orders.id AS order_id,
                    orders.shopify_order_number, orders.shopify_order_id, orders.assistant_domain_store_id,
                    orders.store_name, orders.source_shop_domain, orders.paid_at AS order_created_at,
                    items.id AS item_id, items.product_title, items.variant_title, items.shopify_sku,
                    items.tongtu_sku, items.tongtu_product_code,
                    items.quantity, items.line_revenue_usd, stores.shop_name, stores.domain');
            if ($filters['store_id']) $query->where('orders.assistant_domain_store_id', $filters['store_id']);
            if ($filters['platform'] !== '') $query->where('stores.site_builder', $filters['platform']);
            foreach ($query->get() as $row) {
                $matchedOwners = collect([$row->shopify_sku, $row->tongtu_sku, $row->tongtu_product_code])
                    ->map(fn ($value): string => mb_strtolower(trim((string) $value)))
                    ->filter(fn (string $value): bool => $value !== '' && isset($owners[$value]))
                    ->map(fn (string $value): int => (int) $owners[$value])
                    ->unique()->values();
                $referenceTitle = mb_strtolower(trim((string) $row->product_title));
                $referenceOwner = (int) ($referenceOwners[$referenceTitle] ?? 0);
                if ($referenceOwner > 0) $matchedOwners->push($referenceOwner);
                $matchedOwners = $matchedOwners->filter()->unique()->values();
                // 一条商品行若同时命中多个产品，无法确定归属，按冲突处理，不纳入统计。
                $row->product_id = $matchedOwners->count() === 1 ? $matchedOwners->first() : null;
                $row->match_type = $referenceOwner > 0 && (int) $row->product_id === $referenceOwner ? 'reference' : 'sku';
                if ($row->product_id) $items->put($row->item_id, $row);
            }
        }

        return $items->sortBy([['order_created_at', 'desc'], ['order_id', 'desc'], ['item_id', 'asc']])->values();
    }

    /**
     * Find paid order lines by an exact SKU and optional store. This is used for
     * explicit statistic attribution when a product was published with another SKU.
     */
    public function searchManualOrderItems(string $sku, int $storeId = 0, ?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection
    {
        return $this->queryManualOrderItems($sku, $storeId, $from, $to, null);
    }

    /** @param Collection<int, object> $assignments */
    public function manualAssignmentItems(Collection $assignments, ?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection
    {
        $items = collect();
        foreach ($assignments->sortByDesc('id') as $assignment) {
            $assignmentItems = $this->queryManualOrderItems(
                trim((string) $assignment->sku),
                (int) ($assignment->store_id ?? 0),
                $from,
                $to,
                (int) $assignment->id,
                // Keep the assignment live. New paid orders that arrive after
                // the original selection must be included automatically.
                null,
            );
            foreach ($assignmentItems as $item) {
                $item->product_id = -1 * (int) $assignment->id;
                $item->manual_assignment_id = (int) $assignment->id;
                $item->manual_creator_id = (int) $assignment->creator_id;
                $item->manual_creator_name = (string) ($assignment->creator_name ?? '');
                $item->match_type = 'manual';
                // The latest manual operation wins when the same item was assigned twice.
                if (! $items->has((int) $item->item_id)) $items->put((int) $item->item_id, $item);
            }
        }

        return $items->sortBy([['order_created_at', 'desc'], ['order_id', 'desc'], ['item_id', 'asc']])->values();
    }

    private function queryManualOrderItems(string $sku, int $storeId, ?CarbonInterface $from, ?CarbonInterface $to, ?int $assignmentId, ?array $itemIds = null): Collection
    {
        $sku = mb_strtolower(trim($sku));
        if ($sku === '') return collect();
        $db = DB::connection(config('admin.database.connection') ?: config('database.default'));
        $query = $db->table('logistics_order_items as items')
            ->join('logistics_orders as orders', 'orders.id', '=', 'items.logistics_order_id')
            ->leftJoin('assistant_domain_stores as stores', 'stores.id', '=', 'orders.assistant_domain_store_id')
            ->leftJoin('assistant_shopify_store_orders as source_orders', function ($join): void {
                $join->on('source_orders.assistant_domain_store_id', '=', 'orders.assistant_domain_store_id')
                    ->on('source_orders.shopify_order_id', '=', 'orders.shopify_order_id');
            })
            ->where(function ($query) use ($sku): void {
                foreach (['shopify_sku', 'tongtu_sku', 'tongtu_product_code'] as $column) {
                    $query->orWhereRaw("LOWER(TRIM(COALESCE(items.{$column}, ''))) = ?", [$sku]);
                }
            })
            ->whereNotNull('orders.paid_at')
            ->whereRaw($this->eligiblePaymentStatusSql('orders'))
            ->whereRaw('(source_orders.id IS NULL OR (source_orders.is_test = 0 AND source_orders.shopify_cancelled_at IS NULL))')
            ->when($storeId > 0, fn ($q) => $q->where('orders.assistant_domain_store_id', $storeId))
            ->when($from !== null, fn ($q) => $q->where('orders.paid_at', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('orders.paid_at', '<', $to))
            ->when($itemIds !== null, fn ($q) => $q->whereIn('items.id', array_map('intval', $itemIds)))
            ->selectRaw('NULL AS publication_id, NULL AS published_by_name, orders.id AS order_id,
                orders.shopify_order_number, orders.shopify_order_id, orders.assistant_domain_store_id,
                orders.store_name, orders.source_shop_domain, orders.paid_at AS order_created_at,
                items.id AS item_id, items.product_title, items.variant_title, items.shopify_sku,
                items.tongtu_sku, items.tongtu_product_code, items.quantity, items.line_revenue_usd,
                stores.shop_name, stores.domain');

        return collect($query->get());
    }

    public function formatOrders(Collection $rows): Collection
    {
        return $rows->groupBy(static fn (object $row): int => (int) $row->order_id)
            ->map(static function (Collection $items): array {
                $order = $items->first();

                return [
                    'id' => (int) $order->order_id,
                    'order_number' => trim((string) ($order->shopify_order_number ?: $order->shopify_order_id ?: $order->order_id)),
                    'shopify_order_id' => trim((string) $order->shopify_order_id),
                    'store_id' => (int) $order->assistant_domain_store_id,
                    'store_name' => trim((string) $order->store_name),
                    'store_domain' => trim((string) $order->source_shop_domain),
                    'ordered_at' => $order->order_created_at ?: null,
                    'publishers' => $items->pluck('published_by_name')->filter()->unique()->values()->all(),
                    'publication_ids' => $items->pluck('publication_id')->filter()->map(static fn (mixed $id): int => (int) $id)->unique()->values()->all(),
                    'manual_assignment_ids' => $items->pluck('manual_assignment_id')->filter()->map(static fn (mixed $id): int => (int) $id)->unique()->values()->all(),
                    'item_quantity' => (float) $items->sum(static fn (object $item): float => (float) $item->quantity),
                    'revenue' => (float) $items->sum(static fn (object $item): float => (float) $item->line_revenue_usd),
                    'items' => $items->map(static fn (object $item): array => [
                        'publication_id' => $item->publication_id === null ? null : (int) $item->publication_id,
                        'product_title' => trim((string) $item->product_title),
                        'variant_title' => trim((string) $item->variant_title),
                        'sku' => trim((string) $item->shopify_sku),
                        'quantity' => (float) $item->quantity,
                        'revenue' => (float) $item->line_revenue_usd,
                        'manual_assignment_id' => $item->manual_assignment_id ?? null,
                    ])->values()->all(),
                ];
            })
            ->values();
    }

    /** @param list<int> $publicationIds */
    private function query(array $publicationIds, ?CarbonInterface $from, ?CarbonInterface $to): array
    {
        // Collection::chunk() preserves the original numeric keys. The second
        // and subsequent chunks therefore start at 500, 1000, ...; PDO only
        // accepts positional bindings with consecutive zero-based keys.
        $publicationIds = array_values($publicationIds);
        $placeholders = implode(',', array_fill(0, count($publicationIds), '?'));
        $currentMatch = $this->identifierMatchSql('publications', 'items');
        $candidateMatch = $this->identifierMatchSql('candidate', 'items');
        $bindings = $publicationIds;
        $dateSql = '';

        if ($from !== null) {
            $dateSql .= ' AND orders.paid_at >= ?';
            $bindings[] = $from->toDateTimeString();
        }
        if ($to !== null) {
            $dateSql .= ' AND orders.paid_at < ?';
            $bindings[] = $to->toDateTimeString();
        }

        $sql = <<<SQL
            SELECT
                publications.id AS publication_id,
                COUNT(DISTINCT orders.id) AS order_count,
                COALESCE(SUM(items.quantity), 0) AS item_quantity,
                COALESCE(SUM(items.line_revenue_usd), 0) AS revenue,
                MIN(orders.paid_at) AS first_order_at,
                MAX(orders.paid_at) AS last_order_at
            FROM ai_product_shopify_publications AS publications
            INNER JOIN logistics_orders AS orders
                ON orders.assistant_domain_store_id = publications.assistant_domain_store_id
                AND orders.paid_at >= publications.published_at
            INNER JOIN logistics_order_items AS items
                ON items.logistics_order_id = orders.id
                AND {$currentMatch}
            LEFT JOIN assistant_shopify_store_orders AS source_orders
                ON source_orders.assistant_domain_store_id = orders.assistant_domain_store_id
                AND source_orders.shopify_order_id = orders.shopify_order_id
            WHERE publications.id IN ({$placeholders})
                AND publications.status = 'success'
                AND publications.published_at IS NOT NULL
                AND orders.paid_at IS NOT NULL
                AND {$this->eligiblePaymentStatusSql('orders')}
                AND (source_orders.id IS NULL OR (source_orders.is_test = 0 AND source_orders.shopify_cancelled_at IS NULL))
                {$dateSql}
                AND publications.id = (
                    SELECT candidate.id
                    FROM ai_product_shopify_publications AS candidate
                    WHERE candidate.status = 'success'
                        AND candidate.published_at IS NOT NULL
                        AND candidate.assistant_domain_store_id = orders.assistant_domain_store_id
                        AND candidate.published_at <= orders.paid_at
                        AND {$candidateMatch}
                    ORDER BY candidate.published_at DESC, candidate.id DESC
                    LIMIT 1
                )
            GROUP BY publications.id
        SQL;

        return DB::connection(config('admin.database.connection') ?: config('database.default'))
            ->select($sql, array_values($bindings));
    }

    private function identifierMatchSql(string $publicationAlias, string $itemAlias): string
    {
        $publicationProduct = "NULLIF(TRIM({$publicationAlias}.shopify_product_id), '')";
        $itemProduct = "NULLIF(TRIM({$itemAlias}.shopify_product_id), '')";
        $publicationVariant = "NULLIF(TRIM({$publicationAlias}.shopify_variant_id), '')";
        $itemVariant = "NULLIF(TRIM({$itemAlias}.shopify_variant_id), '')";
        $publicationSku = "NULLIF(TRIM({$publicationAlias}.sku), '')";
        $itemSku = "NULLIF(TRIM({$itemAlias}.shopify_sku), '')";

        return <<<SQL
            (
                (
                    {$publicationProduct} IS NOT NULL
                    AND {$itemProduct} IS NOT NULL
                    AND SUBSTRING_INDEX({$publicationAlias}.shopify_product_id, '/', -1) = SUBSTRING_INDEX({$itemAlias}.shopify_product_id, '/', -1)
                )
                OR (
                    ({$publicationProduct} IS NULL OR {$itemProduct} IS NULL)
                    AND {$publicationVariant} IS NOT NULL
                    AND {$itemVariant} IS NOT NULL
                    AND SUBSTRING_INDEX({$publicationAlias}.shopify_variant_id, '/', -1) = SUBSTRING_INDEX({$itemAlias}.shopify_variant_id, '/', -1)
                )
                OR (
                    ({$publicationProduct} IS NULL OR {$itemProduct} IS NULL)
                    AND ({$publicationVariant} IS NULL OR {$itemVariant} IS NULL)
                    AND {$publicationSku} IS NOT NULL
                    AND {$itemSku} IS NOT NULL
                    AND LOWER({$publicationAlias}.sku) = LOWER({$itemAlias}.shopify_sku)
                )
            )
        SQL;
    }

    private function eligiblePaymentStatusSql(string $orderAlias): string
    {
        $statuses = collect(self::ELIGIBLE_PAYMENT_STATUSES)
            ->map(static fn (string $status): string => "'".str_replace("'", "''", $status)."'")
            ->implode(', ');

        return "LOWER(TRIM(COALESCE({$orderAlias}.payment_status, ''))) IN ({$statuses})";
    }
}
