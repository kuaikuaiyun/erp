<?php

namespace App\Portals\Uppay;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\FashionLogisticsOrder;
use App\Models\FashionLogisticsOrderItem;
use App\Portals\Fashion\OperationProjectCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class ProductAnalysisStore
{
    public const DISPUTES = 'uppay_product_disputes';
    private const CACHE_SECONDS = 45;
    private const MAX_CACHED_PRODUCTS = 30000;
    private const IDENTITY_TYPE = "CASE WHEN items.product_id > 0 THEN 'product' WHEN TRIM(COALESCE(items.sku, '')) <> '' THEN 'sku'
        WHEN items.variation_id > 0 THEN 'variation' WHEN TRIM(COALESCE(items.external_item_id, '')) <> '' THEN 'line' ELSE 'unidentified' END";

    private function orders(bool $includeDisputes = true): Builder
    {
        $orders = new FashionLogisticsOrder();
        $projects = OperationProjectCatalog::storeProjectNames(OperationProjectCatalog::get('danbao-general'));

        $query = $orders->getConnection()->table($orders->getTable().' as orders')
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
            });

        return !$includeDisputes ? $query : $query->leftJoin(self::DISPUTES.' as disputes', fn ($join) => $join
                ->on('disputes.store_id', '=', 'orders.assistant_domain_store_id')
                ->on('disputes.source_platform', '=', 'orders.source_platform')
                ->on('disputes.external_order_id', '=', 'orders.external_order_id'));
    }


    public function options(): array
    {
        $projects = OperationProjectCatalog::storeProjectNames(OperationProjectCatalog::get('danbao-general'));
        $stores = AssistantDomainStore::query()->whereIn($this->db()->raw('TRIM(project)'), $projects)
            ->orderBy('shop_name')->get(['id', 'shop_name', 'domain', 'owner_user_id']);
        $owners = AdminUser::query()->whereIn('id', $stores->pluck('owner_user_id')->filter()->unique())
            ->orderBy('name')->get(['id', 'name', 'username']);
        $tags = $this->db()->table('uppay_product_tags')->orderBy('name')->get(['id', 'name', 'category_id']);

        return [
            'shops' => $stores->mapWithKeys(fn ($store) => [$store->id => $store->shop_name ?: $store->domain]),
            'owners' => $owners->mapWithKeys(fn ($owner) => [$owner->id => $owner->name ?: $owner->username]),
            'tags' => $tags->pluck('name', 'id'),
            'parents' => $tags->pluck('category_id', 'id'),
            'categories' => $this->db()->table('uppay_product_categories')->orderBy('name')->get()->keyBy('id'),
        ];
    }

    public function db(): Connection
    {
        return (new FashionLogisticsOrder())->getConnection();
    }

    public static function code(int $id): string
    {
        return sprintf('UP%06d', $id);
    }

    private function identityValue(): string
    {
        // A resync replaces local line IDs. Scope external line IDs to their order.
        $line = $this->db()->getDriverName() === 'sqlite'
            ? "length(orders.external_order_id) || ':' || orders.external_order_id || ':' || items.external_item_id"
            : "CONCAT(CHAR_LENGTH(orders.external_order_id), ':', orders.external_order_id, ':', items.external_item_id)";

        return "CASE WHEN items.product_id > 0 THEN CAST(items.product_id AS CHAR)
            WHEN TRIM(COALESCE(items.sku, '')) <> '' THEN TRIM(items.sku)
            WHEN items.variation_id > 0 THEN CAST(items.variation_id AS CHAR)
            WHEN TRIM(COALESCE(items.external_item_id, '')) <> '' THEN $line ELSE CAST(items.id AS CHAR) END";
    }

    private function joinSources(Builder $items, string $type = 'inner'): Builder
    {
        return $items->join('uppay_products as src', fn ($join) => $join
            ->on('src.store_id', '=', 'orders.assistant_domain_store_id')
            ->on('src.platform', '=', 'orders.source_platform')
            ->whereRaw('src.identity_type = '.self::IDENTITY_TYPE)
            ->whereRaw('src.identity_value = '.$this->identityValue()), null, null, $type);
    }

    private function synchronize(): void
    {
        $key = $this->cachePrefix().':sources';
        Cache::remember($key, self::CACHE_SECONDS, function () {
            // One set-based insert for all missing source keys, including late paid orders.
            $missing = $this->joinSources($this->items([], false), 'left')->whereNull('src.id')
                ->select('orders.assistant_domain_store_id', 'orders.source_platform')
                ->selectRaw(self::IDENTITY_TYPE.' AS source_type, '.$this->identityValue().' AS source_value')
                ->distinct();
            return $this->db()->table('uppay_products')->insertOrIgnoreUsing(
                ['store_id', 'platform', 'identity_type', 'identity_value'], $missing
            );
        });
    }

    private function items(array $filters, bool $includeDisputes = true): Builder
    {
        return $this->orders($includeDisputes)
            ->join((new FashionLogisticsOrderItem())->getTable().' as items', 'items.fashion_logistics_order_id', '=', 'orders.id')
            ->where('items.quantity', '>', 0)
            ->when($filters['shop'] ?? null, fn ($q, $id) => $q->where('stores.id', $id))
            ->when($filters['owner'] ?? null, fn ($q, $id) => $q->where('stores.owner_user_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->where('orders.paid_at_utc', '>=', $date.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($q, $date) => $q->where('orders.paid_at_utc', '<=', $date.' 23:59:59'));
    }

    private function classifiedItems(array $filters, bool $includeDisputes): Builder
    {
        $items = $this->joinSources($this->items($filters, $includeDisputes))
            ->join('uppay_products as root', 'root.id', '=', $this->db()->raw('COALESCE(src.merged_into, src.id)'))
            ->leftJoin('uppay_product_tags as classification', 'classification.id', '=', 'root.tag_id')
            ->leftJoin('uppay_product_categories as category', 'category.id', '=', 'classification.category_id');

        // An explicit category wins. Before assignment, match only exact service titles.
        $services = $filters['services'] ?? 'exclude';
        if ($services !== 'include') {
            $names = ProductCatalog::serviceNames();
            $bind = implode(',', array_fill(0, count($names), '?'));
            $items->whereRaw("COALESCE(category.is_service, CASE WHEN LOWER(TRIM(items.product_name)) IN ($bind)
                OR LOWER(TRIM(classification.name)) IN ($bind) THEN 1 ELSE 0 END) = ?",
                [...$names, ...$names, $services === 'only' ? 1 : 0]);
        }
        if (isset($filters['category'])) {
            (int) $filters['category'] === 0 ? $items->whereNull('classification.category_id')
                : $items->where('classification.category_id', $filters['category']);
        }
        $tag = ($filters['view'] ?? '') === 'pending' ? 0 : ($filters['tag'] ?? null);
        if ($tag !== null) {
            (int) $tag === 0 ? $items->whereNull('root.tag_id') : $items->where('root.tag_id', $tag);
        }
        if (!empty($filters['product'])) {
            $items->where('root.id', $filters['product']);
        }
        if (($filters['state'] ?? '') === 'merged') {
            $items->whereNotNull('root.last_merge_id');
        } elseif (($filters['state'] ?? '') === 'single') {
            $items->whereNull('root.last_merge_id');
        }

        return $items;
    }

    private function searchQuery(array $filters, string $keyword, string $type): Builder
    {
        $query = $this->classifiedItems($filters, false)->select('root.id')->distinct();
        if ($type === 'sku') {
            return $query->where('items.sku', $keyword);
        }
        $titles = ['items.product_name', 'root.title', 'src.title'];
        $categories = ['classification.name', 'category.name'];
        $fields = match ($type) {
            'name' => $titles,
            'category' => $categories,
            default => [...$titles, 'items.sku', ...$categories],
        };
        $like = '%'.strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

        return $query->where(function (Builder $q) use ($fields, $like) {
            foreach ($fields as $field) {
                $q->orWhereRaw("$field LIKE ? ESCAPE '!'", [$like]);
            }
        });
    }

    // Cache only the product IDs. Aggregation still includes every eligible line of each product.
    private function searchIds(array $filters, string $keyword): array|Builder
    {
        $scope = Arr::only($filters, ['q', 'search_type', 'shop', 'owner', 'from', 'to', 'category', 'tag', 'services', 'state']);
        if (($filters['view'] ?? '') === 'pending') {
            $scope['tag'] = 0;
        }
        $type = $filters['search_type'] ?? 'auto';
        $matches = Cache::remember($this->cacheKey('matches', $scope), self::CACHE_SECONDS, function () use ($scope, $keyword, $type) {
            if ($type === 'code' || $type === 'auto') {
                if (preg_match('/^UP(\d{6,18})$/i', $keyword, $match)) {
                    $id = $this->db()->table('uppay_products')->where('id', (int) $match[1])
                        ->selectRaw('COALESCE(merged_into, id) AS main_id')->first()?->main_id;

                    return $id ? [(int) $id] : [];
                }
                if ($type === 'code') {
                    return [];
                }
            }
            foreach ($type === 'auto' ? ['sku', 'auto'] : [$type] as $mode) {
                $ids = $this->searchQuery($scope, $keyword, $mode)
                    ->limit(self::MAX_CACHED_PRODUCTS + 1)->pluck('root.id');
                if ($ids->isNotEmpty()) {
                    // For very broad matches, keep the unbounded set in SQL.
                    return $ids->count() > self::MAX_CACHED_PRODUCTS ? $mode : $ids->all();
                }
            }

            return [];
        });

        return is_array($matches) ? $matches : $this->searchQuery($scope, $keyword, $matches);
    }

    private function scoped(array $filters, ?bool &$empty = null): Builder
    {
        $this->synchronize();
        $items = $this->classifiedItems($filters, true);
        $keyword = trim($filters['q'] ?? '');
        if ($keyword !== '') {
            $ids = $this->searchIds($filters, $keyword);
            if ($ids === []) {
                $empty = true;

                return $items->whereRaw('1 = 0');
            }
            is_array($ids) ? $items->whereIntegerInRaw('root.id', $ids) : $items->whereIn('root.id', $ids);
        }
        if (($filters['minimum'] ?? 0) > 1) {
            $eligible = (clone $items)->select('root.id')->groupBy('root.id')
                ->havingRaw('COUNT(DISTINCT orders.id) >= ?', [(int) $filters['minimum']]);
            $items->whereIn('root.id', $eligible);
        }

        return $items;
    }

    private const COUNTS = 'COUNT(DISTINCT orders.id) AS order_count,
        COUNT(DISTINCT CASE WHEN disputes.id IS NOT NULL THEN orders.id END) AS dispute_count';

    private function summaries(Builder $items, string $level, bool $compact = false): Builder
    {
        $group = match ($level) {
            'categories' => 'classification.category_id',
            'tags' => 'root.tag_id',
            'sources' => 'src.id',
            default => 'root.id',
        };
        $groups = $items->selectRaw("$group AS group_id, MAX(items.id) AS representative_id,
            COUNT(DISTINCT orders.assistant_domain_store_id) AS store_count, ".self::COUNTS)->groupBy($group);
        $grouped = in_array($level, ['categories', 'tags'], true);
        if ($grouped) {
            $groups->selectRaw('COUNT(DISTINCT root.id) AS product_count,
                MAX(category.name) AS category_name, MAX(classification.category_id) AS category_id');
            if ($level === 'categories') {
                $groups->selectRaw('COUNT(DISTINCT root.tag_id) AS tag_count');
            } else {
                $groups->selectRaw('MAX(classification.name) AS tag_name');
            }
        }
        $rows = $this->db()->query()->fromSub($groups, 'products')
            ->select('products.*')->selectRaw('100.0 * products.dispute_count / products.order_count AS dispute_rate');
        if ($grouped || $compact) {
            return $rows;
        }
        $rows->join('uppay_products as p', 'p.id', '=', 'products.group_id')
            ->join((new FashionLogisticsOrderItem())->getTable().' as item', 'item.id', '=', 'products.representative_id');

        return $this->withProductFields($rows, $level === 'sources');
    }

    private function withProductFields(Builder $rows, bool $original): Builder
    {
        return $rows->join((new AssistantDomainStore())->getTable().' as store', 'store.id', '=', 'p.store_id')
            ->leftJoin('uppay_product_tags as tag', 'tag.id', '=', 'p.tag_id')
            ->leftJoin('uppay_product_categories as parent', 'parent.id', '=', 'tag.category_id')
            ->addSelect('tag.category_id', 'parent.name as category_name')
            ->addSelect('p.tag_id', 'p.identity_type', 'p.identity_value', 'p.platform as source_platform',
                'p.store_id as assistant_domain_store_id', 'p.last_merge_id', 'p.revision', 'tag.name as tag_name',
                'store.shop_name', 'store.domain', 'store.owner_user_id', 'item.sku', 'item.product_name as original_name')
            ->selectRaw($original ? 'item.product_name, item.image_url'
                : 'COALESCE(p.title, item.product_name) AS product_name, COALESCE(p.image_url, item.image_url) AS image_url');
    }

    private function pageFields(array $rows, string $key): ?array
    {
        // Resolve only this page's product text and images using indexed line IDs.
        $ids = array_column($rows, 'representative_id');
        sort($ids, SORT_NUMERIC);
        $pageKey = $key.':fields:'.hash('sha256', implode(',', $ids));
        $details = Cache::remember($pageKey, self::CACHE_SECONDS, function () use ($ids) {
            $query = $this->joinSources($this->items([], false))
                ->join('uppay_products as p', 'p.id', '=', $this->db()->raw('COALESCE(src.merged_into, src.id)'))
                ->join((new FashionLogisticsOrderItem())->getTable().' as item', 'item.id', '=', 'items.id')
                ->whereIntegerInRaw('items.id', $ids)
                ->select('items.id as representative_id', 'p.id as group_id');

            return $this->withProductFields($query, false)->get()->keyBy('representative_id');
        });
        $page = [];
        foreach ($rows as $row) {
            $fields = $details->get($row->representative_id);
            if (!$fields || $fields->group_id !== $row->group_id) {
                Cache::forget($pageKey);
                return null;
            }
            $page[] = (object) ((array) $row + (array) $fields);
        }

        return $page;
    }

    public function report(array $filters): Builder
    {
        return $this->summaries($this->scoped($filters), $filters['view'] ?? 'products');
    }

    public function selected(array $ids): Collection
    {
        return $this->summaries($this->scoped(['services' => 'include'])->whereIn('root.id', $ids), 'products')->get()->keyBy('group_id');
    }

    public function combined(array $ids): object
    {
        return $this->scoped(['services' => 'include'])->whereIn('root.id', $ids)->selectRaw(self::COUNTS)->first();
    }

    public function products(array $filters): LengthAwarePaginator
    {
        $sort = $filters['sort'] ?? 'order_count';
        $direction = $filters['direction'] ?? 'desc';
        $perPage = (int) ($filters['per_page'] ?? 50);
        $page = (int) ($filters['page'] ?? 1);
        $key = $this->cacheKey('products', $filters);
        $candidates = Cache::remember($key, self::CACHE_SECONDS, function () use ($filters) {
            $items = $this->scoped($filters, $empty);
            if ($empty) {
                return [];
            }
            $rows = $this->summaries($items, $filters['view'] ?? 'products', true)
                ->limit(self::MAX_CACHED_PRODUCTS + 1)->get();

            return $rows->count() <= self::MAX_CACHED_PRODUCTS ? $rows->all() : false;
        });
        if ($candidates === false) {
            $query = $this->report($filters);
            $total = Cache::remember($key.':count', self::CACHE_SECONDS, fn () => (clone $query)->count());
            $page = min($page, max(1, (int) ceil($total / $perPage)));

            return $query->orderBy($sort, $direction)->orderByDesc('products.representative_id')
                ->paginate($perPage, page: $page, total: $total)->appends($filters);
        }
        $factor = $direction === 'desc' ? -1 : 1;
        usort($candidates, static fn ($a, $b) => ($a->{$sort} <=> $b->{$sort}) * $factor
            ?: $b->representative_id <=> $a->representative_id);
        $page = min($page, max(1, (int) ceil(count($candidates) / $perPage)));
        $rows = array_slice($candidates, ($page - 1) * $perPage, $perPage);

        if ($rows && !in_array($filters['view'] ?? '', ['categories', 'tags'], true)) {
            $rows = $this->pageFields($rows, $key);
            if ($rows === null) {
                // The source platform may have replaced lines between the two reads.
                Cache::forget($key);
                Cache::forget($this->cachePrefix().':sources');

                return $this->report($filters)->orderBy($sort, $direction)->orderByDesc('products.representative_id')
                    ->paginate($perPage, page: $page)->appends($filters);
            }
        }

        return (new LengthAwarePaginator($rows, count($candidates), $perPage, $page))
            ->withPath(LengthAwarePaginator::resolveCurrentPath())->appends($filters);
    }

    public function metrics(array $filters): object
    {
        return Cache::remember($this->cacheKey('totals', $filters), self::CACHE_SECONDS, function () use ($filters) {
            $items = $this->scoped($filters, $empty);
            if ($empty) {
                return (object) ['order_count' => 0, 'dispute_count' => 0, 'product_count' => 0,
                    'tag_count' => 0, 'category_count' => 0, 'pending_count' => 0];
            }

            return $items->selectRaw(self::COUNTS.',
                COUNT(DISTINCT root.id) AS product_count, COUNT(DISTINCT root.tag_id) AS tag_count,
                COUNT(DISTINCT classification.category_id) AS category_count,
                COUNT(DISTINCT CASE WHEN root.tag_id IS NULL THEN root.id END) AS pending_count')->first();
        });
    }

    public function orderTotals(array $filters): object
    {
        $totals = $this->metrics($filters);

        return (object) ['order_count' => $totals->order_count, 'dispute_count' => $totals->dispute_count];
    }

    private function cacheKey(string $segment, array $filters): string
    {
        $prefix = $this->cachePrefix();
        $scope = Arr::except($filters, ['page', 'per_page', 'sort', 'direction']);
        // Query parameters arrive as strings, including the uncategorized ID "0".
        $scope = array_filter($scope, static fn ($value) => $value !== null && $value !== '');
        foreach (['category', 'tag', 'shop', 'owner', 'product', 'minimum'] as $key) {
            if (isset($scope[$key])) {
                $scope[$key] = (int) $scope[$key];
            }
        }
        if (($scope['services'] ?? '') === 'exclude') {
            unset($scope['services']);
        }
        if (in_array($segment, ['totals', 'days'], true) && ($scope['view'] ?? '') !== 'pending') {
            unset($scope['view']);
        }
        $scope['q'] = trim($filters['q'] ?? '');
        if ($scope['q'] === '' || ($scope['search_type'] ?? '') === 'auto') {
            unset($scope['search_type']);
        }
        ksort($scope);

        return $prefix.':'.$segment.':'.hash('sha256', json_encode([
            Cache::get($prefix.':revision', ''), $scope,
        ], JSON_THROW_ON_ERROR));
    }

    private function cachePrefix(): string
    {
        $connection = $this->db();

        return 'uppay:product-analysis:v5:'.hash('sha256', $connection->getName().'|'.$connection->getDatabaseName().'|'.$connection->getTablePrefix());
    }

    public function invalidate(): void
    {
        $invalidate = fn () => Cache::put($this->cachePrefix().':revision', (string) Str::uuid(), 300);
        if ($this->db()->transactionLevel() > 0) {
            $this->db()->afterCommit($invalidate);
        } else {
            $invalidate();
        }
    }

    private function trend(Builder $items, array $filters): array
    {
        $days = Cache::remember($this->cacheKey('days', Arr::except($filters, ['unit'])), self::CACHE_SECONDS,
            fn () => $items->selectRaw('DATE(orders.paid_at_utc) AS paid_day, '.self::COUNTS)
                ->groupByRaw('DATE(orders.paid_at_utc)')->orderByDesc('paid_day')->get());
        $unit = $filters['unit'] ?? 'month';
        $periods = [];
        foreach ($days as $row) {
            $day = $row->paid_day ? CarbonImmutable::parse($row->paid_day) : null;
            $start = match ($unit) {
                'month' => $day?->startOfMonth(),
                'week' => $day?->startOfWeek(CarbonImmutable::MONDAY),
                default => $day,
            };
            $end = match ($unit) {
                'month' => $day?->endOfMonth(),
                'week' => $day?->endOfWeek(CarbonImmutable::SUNDAY),
                default => $day,
            };
            $key = $start?->toDateString() ?? '';
            $periods[$key] ??= (object) ['start' => $key, 'end' => $end?->toDateString(), 'order_count' => 0, 'dispute_count' => 0];
            $periods[$key]->order_count += $row->order_count;
            $periods[$key]->dispute_count += $row->dispute_count;
        }
        $perPage = $filters['per_page'] ?? 10;
        $page = min($filters['page'] ?? 1, max(1, (int) ceil(count($periods) / $perPage)));

        return ['rows' => new LengthAwarePaginator(collect($periods)->values()->forPage($page, $perPage), count($periods), $perPage, $page)];
    }

    public function detail(array $filters): ?array
    {
        $items = $this->scoped($filters);
        if (isset($filters['store_id'])) {
            $items->where('src.store_id', $filters['store_id'])->where('src.platform', $filters['platform'])
                ->where('src.identity_type', $filters['identity_type'])->where('src.identity_value', $filters['identity_value']);
        }
        $tab = $filters['tab'];
        if ($tab === 'trend') {
            return $this->trend($items, $filters);
        }
        if ($tab === 'overview') {
            $level = match (true) {
                isset($filters['store_id']) => 'sources',
                isset($filters['product']) => 'products',
                ($filters['view'] ?? '') === 'categories' || !isset($filters['tag']) => 'categories',
                default => 'tags',
            };
            $product = $this->summaries($items, $level)->first();

            return $product ? ['product' => $product] : null;
        }
        if ($tab === 'sources') {
            $rows = $this->summaries($items, 'sources')->orderByDesc('order_count')->orderBy('group_id')
                ->paginate($filters['per_page'] ?? 10, page: $filters['page'] ?? 1);
            $owners = AdminUser::query()->whereKey($rows->pluck('owner_user_id')->filter()->unique()->all())->pluck('name', 'id');

            return compact('rows', 'owners');
        }
        if ($tab === 'history') {
            $ids = $this->db()->table('uppay_products')->where('id', $filters['product'])
                ->orWhere('merged_into', $filters['product'])->select('id');
            $rows = $this->db()->table('uppay_product_changes')->whereIn('product_id', $ids)
                ->orderByDesc('id')->paginate($filters['per_page'] ?? 10, page: $filters['page'] ?? 1);
            $actors = AdminUser::query()->whereKey($rows->pluck('actor_id')->unique()->all())->pluck('name', 'id');

            return compact('rows', 'actors');
        }
        if (!empty($filters['undated'])) {
            $items->whereNull('orders.paid_at_utc');
        }
        if (!empty($filters['period_from'])) {
            $items->whereBetween('orders.paid_at_utc', [$filters['period_from'].' 00:00:00', $filters['period_to'].' 23:59:59']);
        }
        $disputes = $filters['tab'] === 'disputes';
        $keyword = $filters['keyword'] ?? '';
        $rows = (clone $items)
            ->when($disputes, fn (Builder $query) => $query->whereNotNull('disputes.id'))
            ->when($keyword !== '', fn (Builder $query) => $query->whereRaw(
                "COALESCE(NULLIF(orders.order_number, ''), orders.external_order_id) LIKE ? ESCAPE '!'",
                ['%'.strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']).'%'],
            ))
            ->select('orders.id', 'orders.assistant_domain_store_id', 'orders.order_number', 'orders.external_order_id', 'orders.paid_at_utc',
                'orders.payment_method_title', 'orders.payment_method', 'orders.total_amount', 'orders.currency',
                'disputes.id as dispute_id', 'disputes.created_at as registered_at', 'disputes.imported_by')
            ->selectRaw('SUM(items.quantity) AS quantity')
            ->groupBy('orders.id', 'orders.assistant_domain_store_id', 'orders.order_number', 'orders.external_order_id', 'orders.paid_at_utc',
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
        $importers->put(DisputeInbox::FINANCE_IMPORTER, __('uppay_products.finance_importer'));
        $stores = AssistantDomainStore::query()->with('ownerUser:id,name,username')
            ->whereKey($page->pluck('assistant_domain_store_id')->unique()->all())
            ->get(['id', 'shop_name', 'domain', 'owner_user_id', 'team'])->keyBy('id');

        return ['rows' => $page, 'skus' => $skus, 'importers' => $importers, 'stores' => $stores];
    }

    /** Use the same project and payment scope as the product report. */
    public function financeCandidates(array $shoplineIds, array $numbers): Collection
    {
        $db = $this->db();

        return $this->orders(false)
            ->where(function (Builder $query) use ($db, $shoplineIds, $numbers) {
                $query->where(fn (Builder $q) => $q->where('orders.source_platform', 'shopline')
                    ->whereIn($db->raw('LOWER(TRIM(orders.external_order_id))'), $shoplineIds))
                    ->orWhere(fn (Builder $q) => $q->whereIn('orders.source_platform', ['nbc', 'xshoppy'])
                        ->whereIn($db->raw('LOWER(TRIM(orders.order_number))'), $numbers));
            })
            ->get(['orders.id', 'orders.assistant_domain_store_id', 'orders.source_platform',
                'orders.external_order_id', 'orders.order_number']);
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
            Cache::forget($this->cachePrefix().':sources');
            $this->invalidate();
        }

        return $added;
    }
}
