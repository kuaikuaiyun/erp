<?php

namespace App\Portals\Uppay;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\FashionLogisticsOrder;
use App\Models\FashionLogisticsOrderItem;
use App\Portals\Fashion\OperationProjectCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class ProductAnalysisStore
{
    public const DISPUTES = 'uppay_product_disputes';
    private const CACHE_SECONDS = 45;
    private const MAX_CACHED_PRODUCTS = 4000;
    private const IDENTITY_TYPE = "CASE WHEN items.product_id > 0 THEN 'product' WHEN TRIM(COALESCE(items.sku, '')) <> '' THEN 'sku'
        WHEN items.variation_id > 0 THEN 'variation' ELSE 'unidentified' END";
    private const IDENTITY_VALUE = "CASE WHEN items.product_id > 0 THEN CAST(items.product_id AS CHAR) WHEN TRIM(COALESCE(items.sku, '')) <> '' THEN TRIM(items.sku)
        WHEN items.variation_id > 0 THEN CAST(items.variation_id AS CHAR) ELSE CAST(items.id AS CHAR) END";

    private function orders(): Builder
    {
        $orders = new FashionLogisticsOrder();
        $projects = OperationProjectCatalog::storeProjectNames(OperationProjectCatalog::get('danbao-general'));

        return $orders->getConnection()->table($orders->getTable().' as orders')
            ->join((new AssistantDomainStore())->getTable().' as stores', 'stores.id', '=', 'orders.assistant_domain_store_id')
            ->whereIn($orders->getConnection()->raw('TRIM(stores.project)'), $projects)
            ->where(function (Builder $paid): void {
                $paid->where(fn (Builder $nbc) => $nbc->whereIn('orders.source_platform', ['nbc', 'shopyy'])
                    ->whereIn('orders.payment_status', ['230', '250', '260']))
                    ->orWhere(fn (Builder $shopline) => $shopline->where('orders.source_platform', 'shopline')
                        ->whereIn('orders.payment_status', ['paid', 'partially_refunded', 'refunded']))
                    ->orWhere(fn (Builder $xshoppy) => $xshoppy->where('orders.source_platform', 'xshoppy')
                        ->where(fn (Builder $confirmed) => $confirmed->whereNotNull('orders.paid_at')
                            ->orWhereIn('orders.status', ['processing', 'completed'])));
            })
            ->leftJoin(self::DISPUTES.' as disputes', fn ($join) => $join
                ->on('disputes.store_id', '=', 'orders.assistant_domain_store_id')
                ->on('disputes.source_platform', '=', 'orders.source_platform')
                ->on('disputes.external_order_id', '=', 'orders.external_order_id'));
    }

    public function products(array $filters): LengthAwarePaginator
    {
        $sort = $filters['sort'] ?? 'order_count';
        $direction = $filters['direction'] ?? 'desc';
        $perPage = (int) ($filters['per_page'] ?? 50);
        $page = (int) ($filters['page'] ?? 1);
        $query = $this->filteredProducts($filters);
        $key = $this->cacheKey('products', $filters);
        $candidates = Cache::remember($key, self::CACHE_SECONDS, function () use ($query) {
            $rows = (clone $query)->limit(self::MAX_CACHED_PRODUCTS + 1)->get();

            return $rows->count() <= self::MAX_CACHED_PRODUCTS ? $rows->all() : false;
        });
        if ($candidates === false) {
            $total = Cache::remember($key.':count', self::CACHE_SECONDS, fn () => (clone $query)->count());

            return $query->orderBy($sort, $direction)->orderByDesc('products.representative_id')
                ->paginate($perPage, page: $page, total: $total)->appends($filters);
        }

        $sorted = collect($candidates)->sortBy([
            [$sort, $direction],
            ['representative_id', 'desc'],
        ]);

        return (new LengthAwarePaginator($sorted->forPage($page, $perPage)->values(), $sorted->count(), $perPage, $page))
            ->withPath(LengthAwarePaginator::resolveCurrentPath())->appends($filters);
    }

    private function filteredProducts(array $filters): Builder
    {
        $query = $this->summaries($this->items($filters));
        $keyword = trim($filters['q'] ?? '');
        if ($keyword !== '') {
            $query->whereRaw("item.product_name LIKE ? ESCAPE '!'", ['%'.strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']).'%']);
        }

        return $query;
    }

    public function orderTotals(array $filters): object
    {
        return Cache::remember($this->cacheKey('totals', $filters), self::CACHE_SECONDS,
            fn () => $this->calculateOrderTotals($filters));
    }

    private function cacheKey(string $segment, array $filters): string
    {
        $prefix = $this->cachePrefix();
        return $prefix.':'.$segment.':'.hash('sha256', json_encode([
            Cache::get($prefix.':revision', ''),
            trim($filters['q'] ?? ''),
            $filters['from'] ?? '',
            $filters['to'] ?? '',
        ], JSON_THROW_ON_ERROR));
    }

    private function cachePrefix(): string
    {
        $connection = (new FashionLogisticsOrder())->getConnection();

        return 'uppay:product-analysis:v1:'.hash('sha256', $connection->getName().'|'.$connection->getDatabaseName().'|'.$connection->getTablePrefix());
    }

    private function calculateOrderTotals(array $filters): object
    {
        $items = $this->items($filters);
        if (trim($filters['q'] ?? '') !== '') {
            $matches = $this->filteredProducts($filters)->select('products.assistant_domain_store_id',
                'products.source_platform', 'products.identity_type', 'products.identity_value');
            $items->joinSub($matches, 'matched', fn ($join) => $join
                ->on('matched.assistant_domain_store_id', '=', 'orders.assistant_domain_store_id')
                ->on('matched.source_platform', '=', 'orders.source_platform')
                ->whereRaw('matched.identity_type = '.self::IDENTITY_TYPE)
                ->whereRaw('matched.identity_value = '.self::IDENTITY_VALUE));
        }

        return $items->selectRaw('COUNT(DISTINCT orders.id) AS order_count,
            COUNT(DISTINCT CASE WHEN disputes.id IS NOT NULL THEN orders.id END) AS dispute_count')->first();
    }

    private function items(array $filters): Builder
    {
        return $this->orders()
            ->join((new FashionLogisticsOrderItem())->getTable().' as items', 'items.fashion_logistics_order_id', '=', 'orders.id')
            ->where('items.quantity', '>', 0)
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('orders.paid_at_utc', '>=', $from.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('orders.paid_at_utc', '<=', $to.' 23:59:59'));
    }

    private function summaries(Builder $items): Builder
    {
        $groups = $items->select('orders.assistant_domain_store_id', 'orders.source_platform')
            ->selectRaw(self::IDENTITY_TYPE.' AS identity_type')
            ->selectRaw(self::IDENTITY_VALUE.' AS identity_value')
            ->selectRaw('MAX(items.id) AS representative_id, COUNT(DISTINCT orders.id) AS order_count,
                COUNT(DISTINCT CASE WHEN disputes.id IS NOT NULL THEN orders.id END) AS dispute_count')
            ->groupBy('orders.assistant_domain_store_id', 'orders.source_platform', 'identity_type', 'identity_value');

        return $groups->getConnection()->query()->fromSub($groups, 'products')
            ->join((new FashionLogisticsOrderItem())->getTable().' as item', 'item.id', '=', 'products.representative_id')
            ->join((new AssistantDomainStore())->getTable().' as store', 'store.id', '=', 'products.assistant_domain_store_id')
            ->select('products.*', 'item.product_name', 'item.image_url', 'store.shop_name', 'store.domain')
            ->selectRaw('100.0 * products.dispute_count / products.order_count AS dispute_rate');
    }

    public function detail(array $filters): ?array
    {
        $items = $this->items($filters)
            ->where('orders.assistant_domain_store_id', $filters['store_id'])
            ->where('orders.source_platform', $filters['platform'])
            ->whereRaw(self::IDENTITY_TYPE.' = ?', [$filters['identity_type']])
            ->whereRaw(self::IDENTITY_VALUE.' = ?', [$filters['identity_value']]);

        if ($filters['tab'] === 'overview') {
            $product = $this->summaries($items)->first();

            return $product ? ['product' => $product] : null;
        }

        $disputes = $filters['tab'] === 'disputes';
        $keyword = $filters['keyword'] ?? '';
        $rows = (clone $items)
            ->when($disputes, fn (Builder $query) => $query->whereNotNull('disputes.id'))
            ->when($keyword !== '', fn (Builder $query) => $query->whereRaw(
                "COALESCE(NULLIF(orders.order_number, ''), orders.external_order_id) LIKE ? ESCAPE '!'",
                ['%'.strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']).'%'],
            ))
            ->select('orders.id', 'orders.order_number', 'orders.external_order_id', 'orders.paid_at_utc',
                'orders.payment_method_title', 'orders.payment_method', 'orders.total_amount', 'orders.currency',
                'disputes.id as dispute_id', 'disputes.created_at as registered_at', 'disputes.imported_by')
            ->selectRaw('SUM(items.quantity) AS quantity')
            ->groupBy('orders.id', 'orders.order_number', 'orders.external_order_id', 'orders.paid_at_utc',
                'orders.payment_method_title', 'orders.payment_method', 'orders.total_amount', 'orders.currency',
                'disputes.id', 'disputes.created_at', 'disputes.imported_by')
            ->orderByDesc($disputes ? 'registered_at' : 'orders.paid_at_utc')
            ->orderByDesc('orders.id');
        $perPage = (int) ($filters['per_page'] ?? 10);
        $page = $rows->paginate($perPage, page: (int) ($filters['page'] ?? 1));
        if ($page->currentPage() > $page->lastPage()) {
            $page = $rows->paginate($perPage, page: $page->lastPage());
        }
        $skus = $page->isEmpty() ? collect() : $items->whereIn('orders.id', $page->pluck('id'))
            ->whereNotNull('items.sku')->where('items.sku', '<>', '')
            ->distinct()->get(['orders.id', 'items.sku'])->groupBy('id');

        $importers = $disputes && $page->isNotEmpty()
            ? AdminUser::query()->whereKey($page->pluck('imported_by')->unique()->all())->pluck('name', 'id')
            : collect();
        $store = $page->isEmpty() ? null : AssistantDomainStore::query()
            ->with('ownerUser:id,name,username')
            ->find($filters['store_id'], ['id', 'shop_name', 'domain', 'owner_user_id', 'team']);

        return ['rows' => $page, 'skus' => $skus, 'importers' => $importers, 'store' => $store];
    }

    public function matches(array $numbers): Collection
    {
        $lookup = array_merge($numbers, array_map(fn (string $number) => '#'.$number, $numbers));

        return $this->orders()
            ->where(fn (Builder $query) => $query->whereIn('orders.order_number', $lookup)
                ->orWhere(fn (Builder $fallback) => $fallback->whereIn('orders.external_order_id', $lookup)
                    ->where(fn (Builder $blank) => $blank->whereNull('orders.order_number')->orWhere('orders.order_number', ''))))
            ->orderBy('orders.id')
            ->selectRaw("COALESCE(NULLIF(orders.order_number, ''), orders.external_order_id) as order_number")
            ->addSelect(['orders.id', 'orders.assistant_domain_store_id', 'orders.source_platform',
                'orders.external_order_id', 'orders.paid_at_utc', 'stores.shop_name', 'stores.domain', 'disputes.id as dispute_id'])
            ->get()
            ->groupBy(fn (object $order) => self::orderNumber($order->order_number));
    }

    public static function orderNumber(string $value): string
    {
        $value = trim($value);

        return str_starts_with($value, '#') ? substr($value, 1) : $value;
    }

    public function record(array $orders, int $userId): int
    {
        $now = now();
        $rows = array_map(fn (object $order) => [
            'store_id' => $order->assistant_domain_store_id,
            'source_platform' => $order->source_platform,
            'external_order_id' => $order->external_order_id,
            'order_number' => $order->order_number,
            'imported_by' => $userId,
            'created_at' => $now,
        ], $orders);

        $connection = (new FashionLogisticsOrder())->getConnection();
        $added = $connection->table(self::DISPUTES)->insertOrIgnore($rows);
        if ($added > 0) {
            $invalidate = fn () => Cache::put($this->cachePrefix().':revision', (string) Str::uuid(), 300);
            if ($connection->transactionLevel() > 0) {
                $connection->afterCommit($invalidate);
            } else {
                $invalidate();
            }
        }

        return $added;
    }
}
