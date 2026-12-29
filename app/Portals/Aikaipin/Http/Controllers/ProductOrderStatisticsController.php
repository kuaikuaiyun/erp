<?php

namespace App\Portals\Aikaipin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AiProductShopifyPublication;
use App\Models\AikaipinManualOrderStatisticAssignment;
use App\Models\AikaipinProduct;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Aikaipin\AiProductOrderStatisticsService;
use App\Portals\Aikaipin\AikaipinPortalAuthorizationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ProductOrderStatisticsController extends Controller
{
    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly AikaipinPortalAuthorizationService $authorization,
        private readonly AiProductOrderStatisticsService $statistics,
    ) {}

    public function index(Request $request): Response|View
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        $this->authorization->assertPortal($context['portal']);
        $context['portal']->loadMissing('menus');
        $canViewAllStatistics = $this->authorization->canViewAllOrderStatistics($context['user']);

        $filters = $this->filters($request);
        $timezone = (string) config('app.timezone', 'UTC');
        $from = CarbonImmutable::parse($filters['date_from'], $timezone)->startOfDay()->utc();
        $toExclusive = CarbonImmutable::parse($filters['date_to'], $timezone)->addDay()->startOfDay()->utc();
        $query = $this->publicationQuery($filters, $context['user'], $canViewAllStatistics)
            ->where('published_at', '<', $toExclusive);
        $days = (int) $from->diffInDays($toExclusive);
        $previousFrom = $from->subDays($days);
        [$candidates, $skuItems, $conflictProductIds] = $this->fallbackItems($filters, $context['user'], $canViewAllStatistics, $previousFrom, $toExclusive);
        $manualAssignments = $this->manualAssignments($context['user'], $canViewAllStatistics, $filters);
        $manualProducts = $this->manualAssignmentProducts($manualAssignments);
        $manualItems = $this->statistics->manualAssignmentItems($manualAssignments, $previousFrom, $toExclusive);
        $candidates = $candidates->union($manualProducts);
        $skuItems = $skuItems->concat($manualItems)->values();
        $publicationIndex = (clone $query)->get(['id', 'aikaipin_product_id', 'assistant_domain_store_id', 'platform', 'published_at']);
        $firstPublishedAt = $this->firstPublishedAt($publicationIndex->pluck('aikaipin_product_id')
            ->concat($skuItems->pluck('product_id'))->unique());
        $period = $this->period($publicationIndex, $firstPublishedAt, $candidates, $skuItems, $from, $toExclusive, $conflictProductIds);
        $previous = $this->period($publicationIndex, $firstPublishedAt, $candidates, $skuItems, $previousFrom, $from, $conflictProductIds)['summary'];
        $previous['date_from'] = $previousFrom->setTimezone($timezone)->toDateString();
        $previous['date_to'] = $from->subSecond()->setTimezone($timezone)->toDateString();
        $summary = $period['summary'];
        $newProductIds = $period['newProductIds'];
        $productStatistics = $period['statistics'];
        $displayProductIds = ($filters['product_scope'] === 'all' ? $period['productIds'] : $newProductIds)
            ->concat($period['conflictProductIds'])
            ->concat($manualProducts->keys())
            ->unique()->values();
        if ($filters['sold_status'] !== '') {
            $displayProductIds = $displayProductIds->filter(function (int $productId) use ($filters, $productStatistics): bool {
                $sold = ($productStatistics->get($productId, $this->emptyStatistics())['order_count'] ?? 0) > 0;
                return $filters['sold_status'] === 'sold' ? $sold : ! $sold;
            })->values();
        }

        $orderedProductIds = $displayProductIds
            ->sort(function (int $leftId, int $rightId) use ($productStatistics): int {
                $left = $productStatistics->get($leftId, $this->emptyStatistics());
                $right = $productStatistics->get($rightId, $this->emptyStatistics());

                return ($right['order_count'] <=> $left['order_count'])
                    ?: ($right['revenue'] <=> $left['revenue'])
                    ?: ($rightId <=> $leftId);
            })
            ->values();
        $currentPage = max(1, LengthAwarePaginator::resolveCurrentPage());
        $lastPage = max(1, (int) ceil($orderedProductIds->count() / $filters['per_page']));
        $currentPage = min($currentPage, $lastPage);
        $pageProductIds = $orderedProductIds
            ->slice(($currentPage - 1) * $filters['per_page'], $filters['per_page'])
            ->values();
        $pagePositions = $pageProductIds->flip();
        $pagePublications = $query
            ->with([
                'product:id,product_code,name,images,created_by,created_by_name,updated_at',
            ])
            ->whereIn('ai_product_shopify_publications.aikaipin_product_id', $pageProductIds->all())
            ->get()
            ->groupBy('aikaipin_product_id');

        $pageProducts = $pageProductIds->map(function (int $productId) use ($candidates, $pagePublications, $pagePositions, $productStatistics, $firstPublishedAt, $newProductIds, $from, $toExclusive) {
            /** @var Collection<int, AiProductShopifyPublication> $group */
            $group = $pagePublications->get($productId, collect());
            /** @var AiProductShopifyPublication|null $productRow */
            $productRow = $group->sortBy([
                ['published_at', 'desc'],
                ['id', 'desc'],
            ])->first();
            if (! $productRow) {
                $product = $candidates->get($productId);
                return (object) [
                    'product' => $product, 'aikaipin_product_id' => $productId, 'sku' => $product->sku,
                    'order_statistics' => $productStatistics->get($productId, $this->emptyStatistics()), 'publication_count' => 0,
                    'platform_publication_counts' => [], 'first_published_at' => $firstPublishedAt->get($productId), 'sku_match' => true,
                    'sku_conflict' => (bool) $product->getAttribute('sku_conflict'),
                    'manual_assignment' => (bool) $product->getAttribute('manual_assignment'),
                    'manual_assignment_id' => $product->getAttribute('manual_assignment_id'),
                    'reference_match' => (bool) $product->getAttribute('reference_match'),
                    'is_new_product' => $newProductIds->contains($productId),
                    'product_sort_position' => $pagePositions->get($productId),
                ];
            }

            $productRow->setAttribute('order_statistics', $productStatistics->get($productId, $this->emptyStatistics()));
            $periodRows = $group->filter(fn (AiProductShopifyPublication $row): bool => $row->published_at !== null
                && $row->published_at->greaterThanOrEqualTo($from) && $row->published_at->lessThan($toExclusive));
            $productRow->setAttribute('publication_count', $periodRows->unique(fn (AiProductShopifyPublication $row): string => strtolower((string) $row->platform).'|'.(int) $row->assistant_domain_store_id)->count());
            $productRow->setAttribute('platform_publication_counts', [
                'shopify' => $periodRows->where('platform', 'shopify')->unique('assistant_domain_store_id')->count(),
                'shopline' => $periodRows->where('platform', 'shopline')->unique('assistant_domain_store_id')->count(),
                'xshoppy' => $periodRows->where('platform', 'xshoppy')->unique('assistant_domain_store_id')->count(),
            ]);
            $productRow->setAttribute('first_published_at', $firstPublishedAt->get($productId));
            if ($candidate = $candidates->get($productId)) {
                $productRow->product?->setAttribute('sku_conflict', (bool) $candidate->getAttribute('sku_conflict'));
                $productRow->setAttribute('sku_conflict', (bool) $candidate->getAttribute('sku_conflict'));
            }
            $productRow->setAttribute('is_new_product', $newProductIds->contains($productId));
            $productRow->setAttribute('manual_assignment', (bool) $candidates->get($productId)?->getAttribute('manual_assignment'));
            $productRow->setAttribute('manual_assignment_id', $candidates->get($productId)?->getAttribute('manual_assignment_id'));
            $productRow->setAttribute('product_sort_position', (int) $pagePositions->get($productId));

            return $productRow;
        })->filter()->sortBy('product_sort_position')->values();

        $products = new LengthAwarePaginator(
            $pageProducts,
            $orderedProductIds->count(),
            $filters['per_page'],
            $currentPage,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('portals.aikaipin.product-order-statistics.index', [
            ...$context,
            'products' => $products,
            'filters' => $filters,
            'productCreatorOptions' => $this->productCreatorOptions($context['user'], $canViewAllStatistics, $candidates),
            'publisherOptions' => $this->publisherOptions($context['user'], $canViewAllStatistics),
            'storeOptions' => $this->storeOptions($context['user'], $canViewAllStatistics)
                ->union($skuItems->mapWithKeys(fn ($item) => [(int) $item->assistant_domain_store_id =>
                    $this->storeLabel($item->shop_name ?: $item->store_name, $item->domain ?: $item->source_shop_domain)]))->sort(),
            'canViewAllStatistics' => $canViewAllStatistics,
            'summary' => $summary,
            'previousSummary' => $previous,
            'manualAssignments' => $manualAssignments,
            'manualAssignmentCreators' => $this->manualAssignmentCreatorOptions(),
        ]);
    }

    public function searchManualAssignment(Request $request): JsonResponse
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) return new JsonResponse(['message' => '未登录'], 401);
        $this->authorization->assertPortal($context['portal']);
        abort_unless($this->authorization->canViewAllOrderStatistics($context['user']), 403);
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:191'],
            'store_id' => ['nullable', 'integer', 'min:0'],
        ]);
        $items = $this->statistics->searchManualOrderItems(trim((string) $data['sku']), (int) ($data['store_id'] ?? 0));
        return new JsonResponse([
            'count' => $items->count(),
            'order_count' => $items->pluck('order_id')->unique()->count(),
            'items' => $items->map(fn ($item): array => [
                'item_id' => (int) $item->item_id,
                'order_number' => trim((string) ($item->shopify_order_number ?: $item->shopify_order_id ?: $item->order_id)),
                'ordered_at' => $item->order_created_at,
                'store' => trim((string) ($item->store_name ?: $item->source_shop_domain)),
                'sku' => trim((string) ($item->shopify_sku ?: $item->tongtu_sku ?: $item->tongtu_product_code)),
                'quantity' => (float) $item->quantity,
                'revenue' => (float) $item->line_revenue_usd,
            ])->values(),
        ]);
    }

    public function storeManualAssignment(Request $request): Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) return $context;
        $this->authorization->assertPortal($context['portal']);
        abort_unless($this->authorization->canViewAllOrderStatistics($context['user']), 403);

        $data = $request->validate([
            'sku' => ['required', 'string', 'max:191'],
            'store_id' => ['nullable', 'integer', 'min:0'],
            'creator_id' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:1000'],
            'item_ids' => ['required', 'json'],
        ]);
        $sku = trim((string) $data['sku']);
        $itemIds = collect(json_decode((string) $data['item_ids'], true) ?: [])->map(fn ($id): int => (int) $id)->filter()->unique()->values();
        if ($itemIds->isEmpty()) return redirect()->back()->withInput()->withErrors(['item_ids' => '请先搜索并选择要归属的订单。']);
        $storeId = (int) ($data['store_id'] ?? 0);
        $creator = AdminUser::query()->findOrFail((int) $data['creator_id']);
        $items = $this->statistics->searchManualOrderItems($sku, $storeId)->whereIn('item_id', $itemIds->all())->values();
        if ($items->isEmpty()) {
            return redirect()->back()->withInput()->withErrors(['sku' => '没有找到符合该 SKU 和店铺条件的已付款订单。']);
        }

        $storeName = null;
        if ($storeId > 0) {
            $store = DB::connection(config('admin.database.connection') ?: config('database.default'))
                ->table('assistant_domain_stores')->where('id', $storeId)->first(['shop_name', 'domain']);
            if ($store) $storeName = trim((string) ($store->shop_name ?: $store->domain));
        }
        $creatorName = trim((string) ($creator->name ?: $creator->username)) ?: ('用户 #'.$creator->getKey());
        AikaipinManualOrderStatisticAssignment::query()->create([
            'sku' => $sku,
            'store_id' => $storeId > 0 ? $storeId : null,
            'store_name' => $storeName,
            'creator_id' => (int) $creator->getKey(),
            'creator_name' => $creatorName,
            'assigned_by' => (int) $context['user']->getKey(),
            'assigned_by_name' => (string) ($context['user']->name ?: $context['user']->username),
            'matched_item_count' => $items->count(),
            'matched_order_count' => $items->pluck('order_id')->unique()->count(),
            'order_item_ids' => $items->pluck('item_id')->map(fn ($id): int => (int) $id)->values()->all(),
            'note' => trim((string) ($data['note'] ?? '')) ?: null,
        ]);

        return redirect()->back()->with('success', "已将 {$items->pluck('order_id')->unique()->count()} 单（{$items->count()} 个商品行）归属到 {$creatorName}，出单统计会标记为“手动归属”。");
    }

    public function syncManualAssignment(Request $request, AikaipinManualOrderStatisticAssignment $assignment): Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) return $context;
        $this->authorization->assertPortal($context['portal']);
        abort_unless($this->authorization->canViewAllOrderStatistics($context['user']), 403);

        $items = $this->statistics->searchManualOrderItems(
            trim((string) $assignment->sku),
            (int) ($assignment->store_id ?? 0),
        )->unique(fn ($item): int => (int) $item->item_id)->values();

        $assignment->update([
            'matched_item_count' => $items->count(),
            'matched_order_count' => $items->pluck('order_id')->unique()->count(),
            'order_item_ids' => $items->pluck('item_id')->map(fn ($id): int => (int) $id)->values()->all(),
            'assigned_by' => (int) $context['user']->getKey(),
            'assigned_by_name' => (string) ($context['user']->name ?: $context['user']->username),
        ]);

        return redirect()->back()->with('success', "已同步“{$assignment->sku}”，新增订单会按去重后的结果计入统计。");
    }

    /** @return Collection<int, AikaipinManualOrderStatisticAssignment> */
    private function manualAssignments(AdminUser $user, bool $canViewAllStatistics, array $filters): Collection
    {
        return AikaipinManualOrderStatisticAssignment::query()
            ->when(! $canViewAllStatistics, fn ($query) => $query->where('creator_id', (int) $user->getKey()))
            ->when($filters['created_by'] !== '', fn ($query) => $query->where('creator_id', (int) $filters['created_by']))
            ->when($filters['store_id'] > 0, fn ($query) => $query->where('store_id', (int) $filters['store_id']))
            ->when($filters['keyword'] !== '', function ($query) use ($filters): void {
                $like = '%'.$filters['keyword'].'%';
                $query->where(function ($nested) use ($like): void {
                    $nested->where('sku', 'like', $like)->orWhere('store_name', 'like', $like);
                });
            })
            ->latest('id')->limit(100)->get();
    }

    /** @return Collection<int, AikaipinProduct> */
    private function manualAssignmentProducts(Collection $assignments): Collection
    {
        return $assignments->mapWithKeys(function (AikaipinManualOrderStatisticAssignment $assignment): array {
            $product = new AikaipinProduct();
            $product->forceFill([
                'id' => -1 * (int) $assignment->getKey(),
                'product_code' => 'MANUAL-'.$assignment->getKey(),
                'name' => '手动归属：'.trim((string) $assignment->sku),
                'sku' => $assignment->sku,
                'created_by' => $assignment->creator_id,
                'created_by_name' => $assignment->creator_name,
                'created_at' => null,
                'updated_at' => $assignment->updated_at,
            ]);
            $product->setAttribute('manual_assignment', true);
            $product->setAttribute('manual_assignment_id', (int) $assignment->getKey());
            $product->exists = true;
            return [-1 * (int) $assignment->getKey() => $product];
        });
    }

    /** @return Collection<int, string> */
    private function manualAssignmentCreatorOptions(): Collection
    {
        return AikaipinProduct::query()->whereNotNull('created_by')->where('created_by', '>', 0)
            ->orderBy('created_by_name')->get(['created_by', 'created_by_name'])
            ->mapWithKeys(fn (AikaipinProduct $product): array => [
                (int) $product->created_by => trim((string) $product->created_by_name) ?: ('用户 #'.(int) $product->created_by),
            ])->unique()->sort();
    }

    public function productDetails(Request $request, int $product): Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) return $context;
        $this->authorization->assertPortal($context['portal']);
        $canViewAllStatistics = $this->authorization->canViewAllOrderStatistics($context['user']);

        $filters = $this->filters($request);
        $timezone = (string) config('app.timezone', 'UTC');
        $from = CarbonImmutable::parse($filters['date_from'], $timezone)->startOfDay()->utc();
        $to = CarbonImmutable::parse($filters['date_to'], $timezone)->addDay()->startOfDay()->utc();
        if ($product < 0) {
            $assignment = AikaipinManualOrderStatisticAssignment::query()->findOrFail(abs($product));
            if (! $canViewAllStatistics) abort_unless((int) $assignment->creator_id === (int) $context['user']->getKey(), 404);
            $orders = $this->statistics->formatOrders($this->statistics->manualAssignmentItems(collect([$assignment]), $from, $to));
            return new JsonResponse([
                'publications' => [],
                'orders' => $orders,
                'summary' => [
                    'publication_count' => 0,
                    'store_count' => $orders->pluck('store_id')->unique()->count(),
                    'order_count' => $orders->count(),
                    'item_quantity' => (float) $orders->sum('item_quantity'),
                    'revenue' => round((float) $orders->sum('revenue'), 4),
                ],
            ]);
        }
        $publications = $this->publicationQuery($filters, $context['user'], $canViewAllStatistics)
            ->where('published_at', '<', $to)
            ->where('aikaipin_product_id', $product)
            ->with(['store:id,shop_name,domain', 'productPage:id,aikaipin_product_id,name'])
            ->orderBy('published_at')
            ->orderBy('id')
            ->get();
        [, $fallback, $conflictProductIds] = $this->fallbackItems($filters, $context['user'], $canViewAllStatistics, $from, $to, $product);
        abort_if($publications->isEmpty() && $fallback->isEmpty() && ! $conflictProductIds->contains($product), 404);
        $items = $this->statistics->markRefundedItems($this->matchedItems($publications, $fallback, $from, $to));
        $orders = $this->statistics->formatOrders($items->sortBy([
            ['order_created_at', 'desc'], ['order_id', 'desc'], ['item_id', 'asc'],
        ]));

        return new JsonResponse([
            'publications' => $publications->map(function (AiProductShopifyPublication $publication) use ($orders, $from, $to): array {
                $publicationId = (int) $publication->getKey();
                $publicationOrders = $orders->filter(
                    fn (array $order): bool => in_array($publicationId, $order['publication_ids'] ?? [], true)
                );
                $publicationItems = $publicationOrders->flatMap(
                    fn (array $order): array => collect($order['items'] ?? [])
                        ->where('publication_id', $publicationId)
                        ->values()
                        ->all()
                );

                return [
                    'id' => $publicationId,
                    'platform' => in_array($publication->platform, ['shopify', 'shopline', 'xshoppy'], true) ? $publication->platform : 'shopify',
                    'platform_label' => __('aikaipin.upload.source_options.'.$publication->platform),
                    'publisher' => (string) ($publication->published_by_name ?: '未知用户'),
                    'store_id' => (int) $publication->assistant_domain_store_id,
                    'store' => $this->storeLabel($publication->store?->shop_name, $publication->store?->domain),
                    'sku' => (string) ($publication->sku ?: '—'),
                    'page' => (string) ($publication->productPage?->name ?: '—'),
                    'published_at' => $publication->published_at?->timezone((string) config('app.timezone', 'UTC'))->format('Y-m-d H:i'),
                    'is_period_publication' => $publication->published_at !== null
                        && $publication->published_at->greaterThanOrEqualTo($from)
                        && $publication->published_at->lessThan($to),
                    'order_count' => $publicationOrders->count(),
                    'item_quantity' => (float) $publicationItems->sum('quantity'),
                    'revenue' => (float) $publicationItems->sum('revenue'),
                ];
            })->sortBy([
                ['order_count', 'desc'],
                ['revenue', 'desc'],
                ['published_at', 'desc'],
            ])->values(),
            'orders' => $orders,
            'summary' => [
                'publication_count' => $publications->count(),
                'store_count' => $publications->pluck('assistant_domain_store_id')->concat($orders->pluck('store_id'))->unique()->count(),
                'order_count' => $orders->count(),
                'item_quantity' => (float) $orders->sum('item_quantity'),
                'revenue' => round((float) $orders->sum('revenue'), 4),
            ],
        ]);
    }

    public function orders(Request $request, AiProductShopifyPublication $publication): Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        $this->authorization->assertPortal($context['portal']);

        abort_unless($publication->status === 'success' && $publication->published_at !== null, 404);
        $this->assertPublicationVisible($publication, $context['user']);

        $filters = $this->filters($request);
        $timezone = (string) config('app.timezone', 'UTC');
        $from = CarbonImmutable::parse($filters['date_from'], $timezone)->startOfDay()->utc();
        $to = CarbonImmutable::parse($filters['date_to'], $timezone)->addDay()->startOfDay()->utc();
        $orders = $this->statistics->ordersForPublication((int) $publication->getKey(), $from, $to);

        return new JsonResponse([
            'orders' => $orders,
            'summary' => [
                'order_count' => $orders->count(),
                'item_quantity' => (float) $orders->sum('item_quantity'),
                'revenue' => (float) $orders->sum('revenue'),
            ],
        ]);
    }

    /** @return array{keyword:string,platform:string,created_by:string,published_by:string,store_id:int,date_from:string,date_to:string,product_scope:string,sold_status:string,per_page:int} */
    private function filters(Request $request): array
    {
        $timezone = (string) config('app.timezone', 'UTC');
        $today = now($timezone)->toDateString();
        $dateFrom = trim((string) $request->query('date_from', now($timezone)->subDays(7)->toDateString()));
        $dateTo = trim((string) $request->query('date_to', $today));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) $dateFrom = now($timezone)->subDays(7)->toDateString();
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) $dateTo = $today;
        if ($dateFrom > $dateTo) [$dateFrom, $dateTo] = [$dateTo, $dateFrom];

        $perPage = (int) $request->query('per_page', 20);
        if (! in_array($perPage, [20, 50, 100], true)) $perPage = 20;

        return [
            'keyword' => trim((string) $request->query('keyword', '')),
            'platform' => in_array($request->query('platform'), ['shopify', 'shopline', 'xshoppy'], true) ? (string) $request->query('platform') : '',
            'created_by' => trim((string) $request->query('created_by', '')),
            'published_by' => trim((string) $request->query('published_by', '')),
            'store_id' => max(0, (int) $request->query('store_id', 0)),
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'product_scope' => $request->query('product_scope') === 'all' ? 'all' : 'new',
            'sold_status' => in_array($request->query('sold_status'), ['sold', 'unsold'], true) ? (string) $request->query('sold_status') : '',
            'per_page' => $perPage,
        ];
    }

    /** @param array{keyword:string,platform:string,created_by:string,published_by:string,store_id:int,date_from:string,date_to:string,per_page:int} $filters */
    private function publicationQuery(array $filters, AdminUser $user, bool $canViewAllStatistics): Builder
    {
        $query = $this->visiblePublications($user, $canViewAllStatistics);

        if ($filters['keyword'] !== '') {
            $like = '%'.$filters['keyword'].'%';
            $query->where(function (Builder $builder) use ($like): void {
                $builder->where('sku', 'like', $like)
                    ->orWhere('shopify_product_id', 'like', $like)
                    ->orWhere('external_product_id', 'like', $like)
                    ->orWhereHas('product', fn (Builder $product) => $product
                        ->where('product_code', 'like', $like)
                        ->orWhere('name', 'like', $like))
                    ->orWhereHas('store', fn (Builder $store) => $store
                        ->where('domain', 'like', $like)
                        ->orWhere('shop_name', 'like', $like));
            });
        }
        if ($filters['platform'] !== '') $query->where('platform', $filters['platform']);
        if ($filters['created_by'] !== '') {
            $query->whereHas('product', fn (Builder $product) => $product
                ->where('created_by', (int) $filters['created_by']));
        }
        if ($filters['published_by'] !== '') $query->where('published_by', (int) $filters['published_by']);
        if ($filters['store_id'] > 0) $query->where('assistant_domain_store_id', $filters['store_id']);

        return $query;
    }

    /** @return Collection<int, string> */
    private function productCreatorOptions(AdminUser $user, bool $canViewAllStatistics, Collection $candidates): Collection
    {
        $productIds = $this->visiblePublications($user, $canViewAllStatistics)
            ->pluck('aikaipin_product_id')
            ->map(fn ($id): int => (int) $id)
            ->filter()
            ->unique()
            ->values();

        return AikaipinProduct::query()
            ->whereIn('id', $productIds->concat($candidates->keys())->all())
            ->whereNotNull('created_by')
            ->orderBy('created_by_name')
            ->get(['created_by', 'created_by_name'])
            ->filter(fn (AikaipinProduct $product): bool => (int) $product->created_by > 0)
            ->unique('created_by')
            ->mapWithKeys(fn (AikaipinProduct $product): array => [
                (int) $product->created_by => trim((string) $product->created_by_name) ?: ('用户 #'.(int) $product->created_by),
            ]);
    }

    /** @return Collection<int, string> */
    private function publisherOptions(AdminUser $user, bool $canViewAllStatistics): Collection
    {
        return $this->visiblePublications($user, $canViewAllStatistics)
            ->orderBy('published_by_name')
            ->get(['published_by', 'published_by_name'])
            ->unique('published_by')
            ->mapWithKeys(fn ($row): array => [(int) $row->published_by => (string) $row->published_by_name]);
    }

    /** @return Collection<int, string> */
    private function storeOptions(AdminUser $user, bool $canViewAllStatistics): Collection
    {
        $publicationStores = $this->visiblePublications($user, $canViewAllStatistics)
            ->with('store:id,domain,shop_name')
            ->get(['assistant_domain_store_id'])
            ->mapWithKeys(function ($row): array {
                $label = $this->storeLabel($row->store?->shop_name, $row->store?->domain);
                return $label === '' ? [] : [(int) $row->assistant_domain_store_id => $label];
            });
        $allStores = DB::connection(config('admin.database.connection') ?: config('database.default'))
            ->table('assistant_domain_stores')->get(['id', 'shop_name', 'domain'])
            ->mapWithKeys(function ($row): array {
                $label = $this->storeLabel($row->shop_name, $row->domain);
                return $label === '' ? [] : [(int) $row->id => $label];
            });
        return $publicationStores->union($allStores)->sort();
    }

    private function storeLabel(?string $shopName, ?string $domain): string
    {
        $shopName = trim((string) $shopName);
        $domain = trim((string) $domain);

        if ($shopName !== '' && $domain !== '' && strcasecmp($shopName, $domain) !== 0) {
            return $shopName.'（'.$domain.'）';
        }

        return $shopName !== '' ? $shopName : ($domain !== '' ? $domain : '—');
    }

    /** @param Collection<int, int|string> $productIds
     *  @return Collection<int, CarbonImmutable>
     */
    private function firstPublishedAt(Collection $productIds): Collection
    {
        if ($productIds->isEmpty()) return collect();

        return AiProductShopifyPublication::query()
            ->where('status', 'success')
            ->whereNotNull('published_at')
            ->whereIn('aikaipin_product_id', $productIds->map(fn ($id): int => (int) $id)->all())
            ->groupBy('aikaipin_product_id')
            ->selectRaw('aikaipin_product_id, MIN(published_at) AS first_published_at')
            ->get()
            ->mapWithKeys(fn ($row): array => [
                (int) $row->aikaipin_product_id => CarbonImmutable::parse((string) $row->first_published_at, 'UTC'),
            ]);
    }

    private function fallbackItems(array $filters, AdminUser $user, bool $all, CarbonImmutable $from, CarbonImmutable $to, ?int $productId = null): array
    {
        if ($filters['published_by'] !== '') return [collect(), collect(), collect()];

        // 同一产品可能只在部分店铺有上架记录。skuItems 按订单商品行排除已归属的记录。
        $query = AikaipinProduct::query();
        if (! $all) $query->where('created_by', $user->getKey());
        if ($filters['created_by'] !== '') $query->where('created_by', (int) $filters['created_by']);
        if ($productId !== null) $query->whereKey($productId);
        $products = $query->get(['id', 'product_code', 'name', 'sku', 'images', 'created_by_name', 'created_at', 'updated_at'])->keyBy('id');
        if ($products->isEmpty()) return [collect(), collect(), collect()];

        $ownership = $this->statistics->skuOwnership();
        $conflictSkus = array_fill_keys($ownership['conflicts'], true);
        $referenceOwners = array_filter($ownership['reference_owners'], fn ($id) => $products->has($id) && (int) $id > 0);
        $referenceConflictProductIds = array_fill_keys($ownership['reference_conflict_product_ids'], true);
        $products->each(function (AikaipinProduct $product) use ($conflictSkus, $referenceConflictProductIds): void {
            $product->setAttribute('sku_conflict', collect($product->skuValues())->contains(
                fn (string $value): bool => isset($conflictSkus[mb_strtolower(trim($value))])
            ) || isset($referenceConflictProductIds[(int) $product->getKey()]));
        });
        $owners = array_filter($ownership['owners'], fn ($id) => $products->has($id));
        // 选择具体店铺时只展示该店铺有数据的产品，避免冲突提示把无关店铺的产品带进结果。
        $conflictProductIds = $filters['store_id']
            ? collect()
            : $products->filter(fn (AikaipinProduct $product): bool => (bool) $product->getAttribute('sku_conflict'))->keys()->map(fn ($id): int => (int) $id)->values();
        $items = $this->statistics->skuItems($owners, $filters, $from, $to, $referenceOwners);
        if ($filters['keyword'] !== '') {
            $keyword = mb_strtolower($filters['keyword']);
            $items = $items->filter(function ($item) use ($products, $keyword) {
                $product = $products->get($item->product_id);
                foreach ([$product->product_code, $product->name, $product->sku, $item->shop_name, $item->domain, $item->store_name, $item->source_shop_domain] as $value) {
                    if (str_contains(mb_strtolower((string) $value), $keyword)) return true;
                }

                return false;
            });
        }

        $items->groupBy('product_id')->each(function (Collection $rows, $id) use ($products): void {
            $products->get((int) $id)?->setAttribute(
                'reference_match',
                $rows->contains(fn ($row): bool => ($row->match_type ?? 'sku') === 'reference')
            );
        });

        return [$products, $items, $conflictProductIds];
    }

    private function matchedItems(Collection $publications, Collection $fallback, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        // A logistics order item can be found through a publication, SKU fallback,
        // or a manual assignment. Keep the first (normal publication) match and
        // remove later matches by item ID so one imported line is counted once.
        return $this->statistics->publicationItems($publications->pluck('id')->all(), $from, $to)
            ->concat($fallback)
            ->unique(fn ($item): int => (int) $item->item_id)
            ->values();
    }

    private function period(Collection $index, Collection $firstPublishedAt, Collection $products, Collection $skuItems, CarbonImmutable $from, CarbonImmutable $to, Collection $conflictProductIds = new Collection()): array
    {
        $publications = $index->filter(fn ($row) => $row->published_at->lt($to));
        $start = $from->toDateTimeString();
        $end = $to->toDateTimeString();
        $fallback = $skuItems->filter(fn ($item) => $item->order_created_at >= $start && $item->order_created_at < $end);
        $items = $this->statistics->markRefundedItems($this->matchedItems($publications, $fallback, $from, $to));
        $productIds = $publications->pluck('aikaipin_product_id')->concat($items->pluck('product_id'))
            ->map(fn ($id) => (int) $id)->unique()->values();
        $newProductIds = $productIds->filter(function ($id) use ($firstPublishedAt, $products, $from, $to) {
            $date = $firstPublishedAt->get($id) ?? $products->get($id)?->created_at;
            return $date && $date->gte($from) && $date->lt($to);
        })->values();
        $newIds = $newProductIds->flip();
        $newItems = $items->filter(fn ($item) => $newIds->has($item->product_id));
        $newRows = $publications->filter(fn ($row) => $newIds->has($row->aikaipin_product_id) && $row->published_at->gte($from))
            ->unique(fn ($row) => $row->aikaipin_product_id.'|'.strtolower((string) $row->platform).'|'.$row->assistant_domain_store_id);
        $newProductCount = $newProductIds->count();
        $convertedProducts = $newItems->pluck('product_id')->unique()->count();
        $statistics = $items->groupBy('product_id')->map(fn ($rows) => $this->statistics->itemTotals($rows));
        $summary = [
            'new_product_count' => $newProductCount,
            'converted_new_product_count' => $convertedProducts,
            'conversion_rate' => $newProductCount > 0 ? $convertedProducts / $newProductCount * 100 : null,
            'new_publication_count' => $newRows->count(),
            'average_publications' => $newProductCount > 0 ? (float) $newRows->count() / $newProductCount : null,
            'new_order_count' => $newItems->pluck('order_id')->unique()->count(),
            'new_revenue' => round((float) $newItems->sum('line_revenue_usd'), 4),
            'all_order_count' => $items->pluck('order_id')->unique()->count(),
            'all_revenue' => round((float) $items->sum('line_revenue_usd'), 4),
        ];

        return compact('summary', 'statistics', 'productIds', 'newProductIds', 'conflictProductIds');
    }

    /** @return array{order_count:int,manual_order_count:int,refunded_order_count:int,refund_base_order_count:int,refund_rate:float,item_quantity:float,revenue:float,first_order_at:?string,last_order_at:?string} */
    private function emptyStatistics(): array
    {
        return ['order_count' => 0, 'manual_order_count' => 0, 'refunded_order_count' => 0, 'refund_base_order_count' => 0, 'refund_rate' => 0.0, 'item_quantity' => 0.0, 'revenue' => 0.0, 'first_order_at' => null, 'last_order_at' => null];
    }

    private function visiblePublications(AdminUser $user, bool $canViewAllStatistics): Builder
    {
        $query = AiProductShopifyPublication::query()
            ->where('status', 'success')
            ->whereNotNull('published_at');

        if (! $canViewAllStatistics) {
            $query->whereHas('product', fn (Builder $product) => $product
                ->where('created_by', (int) $user->getKey()));
        }

        return $query;
    }

    private function assertPublicationVisible(AiProductShopifyPublication $publication, AdminUser $user): void
    {
        if ($this->authorization->canViewAllOrderStatistics($user)) {
            return;
        }

        abort_unless((int) $publication->product()->value('created_by') === (int) $user->getKey(), 404);
    }

}
