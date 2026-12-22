<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use App\Models\AiProductPlacementTracking;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Aikaipin\AikaipinPortalAuthorizationService;
use App\Portals\ProductRequests\ProductRequestAccessService;
use App\Services\AiProductPlacementTrackingService;
use App\Services\DanbaoProductAssignments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class AiProductPlacementTrackingController extends Controller
{
    public function __construct(
        private readonly PortalEntryController $entries,
        private readonly ProductRequestAccessService $operationAccess,
        private readonly AikaipinPortalAuthorizationService $aikaipinAccess,
        private readonly AiProductPlacementTrackingService $service,
    ) {}

    public function operationIndex(Request $request): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $scope = $this->operationProducts($request, $context);

        $filters = $this->filters($request, false);
        $tab = $request->query('tab') === 'all' ? 'all' : 'mine';
        $base = $this->service->query([]);
        $query = $this->service->query($filters)->latest('updated_at')->latest('id');
        foreach ([$base, $query] as $builder) {
            if ($scope) $builder->whereIn('aikaipin_product_id', (clone $scope)->select('id'));
            if ($tab === 'mine') $builder->where('operator_id', $context['user']->getKey());
        }
        $baseRows = $base->get();
        $summaryRows = $tab === 'all' ? (clone $query)->get() : collect();
        $paginator = $query->paginate($filters['per_page'])->withQueryString();
        $rows = collect($paginator->items())->map(fn (AiProductPlacementTracking $tracking) => $this->service->payload($tracking, $context['user'], false));
        $paginator->setCollection($rows);

        return view('portals.placement-tracking.index', [
            ...$context, 'mode' => 'operation', 'tab' => $tab, 'filters' => $filters,
            'trackings' => $paginator, 'summaries' => $this->summaries($summaryRows, $baseRows),
            'operatorOptions' => collect(), 'dashboardStats' => $this->dashboardStats($baseRows),
            'categoryOptions' => $this->categoryOptions($scope),
            'libraryRoutePrefix' => $request->route('library_route_prefix', 'operation.ai-product-library'),
        ]);
    }

    public function aikaipinIndex(Request $request): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $this->aikaipinAccess->assertPortal($context['portal']);
        abort_unless($this->aikaipinAccess->canManageProductLibrary($context['user']), 403);

        $filters = $this->filters($request, true);
        $tab = $request->query('tab') === 'detail' ? 'detail' : 'summary';
        $query = $this->service->query($filters)->latest('updated_at')->latest('id');
        $all = $query->get();
        $baseRows = $this->service->query([])->get();
        $page = max(1, (int) $request->query('page', 1));
        $slice = $all->forPage($page, $filters['per_page'])->values();
        $paginator = new LengthAwarePaginator(
            $slice->map(fn (AiProductPlacementTracking $tracking) => $this->service->payload($tracking, $context['user'], true)),
            $all->count(), $filters['per_page'], $page, ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('portals.placement-tracking.index', [
            ...$context, 'mode' => 'aikaipin', 'tab' => $tab, 'filters' => $filters,
            'trackings' => $paginator, 'summaries' => $this->summaries($all, $baseRows),
            'operatorOptions' => AdminUser::query()->whereIn('id', AiProductPlacementTracking::query()->distinct()->pluck('operator_id'))->orderBy('name')->get(['id', 'name', 'username']),
            'dashboardStats' => $this->dashboardStats($baseRows),
            'categoryOptions' => $this->categoryOptions(),
        ]);
    }

    public function showOperation(Request $request, AiProductPlacementTracking $tracking): JsonResponse|Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $this->operationProducts($request, $context, $tracking);
        return response()->json($this->service->payload($tracking, $context['user'], false));
    }

    public function showAikaipin(Request $request, AiProductPlacementTracking $tracking): JsonResponse|Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $this->aikaipinAccess->assertPortal($context['portal']);
        abort_unless($this->aikaipinAccess->canManageProductLibrary($context['user']), 403);
        return response()->json($this->service->payload($tracking, $context['user'], true));
    }

    public function update(Request $request, AiProductPlacementTracking $tracking): JsonResponse|Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $this->operationProducts($request, $context, $tracking);
        $data = $request->validate([
            'status' => ['required', 'in:not_started,running,ended'],
            'status_reason' => ['nullable', 'string', 'max:2000'],
            'started_on' => ['nullable', 'date'], 'ended_on' => ['nullable', 'date', 'after_or_equal:started_on'],
            'data_cutoff_on' => ['nullable', 'date'], 'remark' => ['nullable', 'string', 'max:2000'],
            'metrics' => ['nullable', 'array', 'max:20'],
            'metrics.*.platform' => ['required_with:metrics', 'in:facebook,google,tiktok,mediago,newsbreak,applovin'],
            'metrics.*.currency' => ['required_with:metrics', 'in:usd,eur,cny'],
            'metrics.*.actual_spend' => ['required_with:metrics', 'numeric', 'min:0', 'max:99999999999999.99'],
            'metrics.*.orders' => ['required_with:metrics', 'integer', 'min:0', 'max:4294967295'],
            'metrics.*.roi' => ['required_with:metrics', 'numeric', 'min:0', 'max:99999999.9999'],
            'metrics.*.material_video_id' => ['nullable', 'integer', 'min:1'],
            'metrics.*.material_name' => ['nullable', 'string', 'max:255'],
        ]);
        $saved = $this->service->save($tracking, $context['user'], $data);
        return response()->json(['message' => '投放状态与累计数据已保存。', 'tracking' => $this->service->payload($saved, $context['user'], false)]);
    }

    /** @return array<string,string|int> */
    private function filters(Request $request, bool $allowOperator): array
    {
        $perPage = (int) $request->query('per_page', 15);
        if (! in_array($perPage, [15, 30, 50, 100], true)) $perPage = 15;
        return [
            'keyword' => trim((string) $request->query('keyword', '')),
            'operator_id' => $allowOperator && (int) $request->query('operator_id') > 0 ? (int) $request->query('operator_id') : '',
            'category' => trim((string) $request->query('category', '')),
            'status' => in_array($request->query('status'), ['unknown', 'not_started', 'running', 'ended'], true) ? (string) $request->query('status') : '',
            'data_status' => in_array($request->query('data_status'), ['filled', 'empty'], true) ? (string) $request->query('data_status') : '',
            'per_page' => $perPage,
        ];
    }

    /** @return Collection<int,array<string,mixed>> */
    private function summaries(Collection $trackings, Collection $baseRows): Collection
    {
        $allByProduct = $baseRows->groupBy('aikaipin_product_id');

        return $trackings->groupBy('aikaipin_product_id')->map(function (Collection $rows) use ($allByProduct): array {
            $product = $rows->first()->product;
            $allRows = $allByProduct->get($product?->getKey(), $rows);
            return [
                'product' => [
                    'id' => (int) $product?->id, 'code' => (string) $product?->product_code, 'name' => (string) $product?->name,
                    'categories' => $product?->categoryValues() ?? [], 'has_image' => ($product?->imageFiles() ?? []) !== [],
                ],
                'store_count' => $allRows->pluck('assistant_domain_store_id')->unique()->count(),
                'operator_count' => $allRows->pluck('operator_id')->unique()->count(), 'tracking_count' => $rows->count(),
                'status_counts' => $rows->countBy('status'),
                'filled_count' => $rows->filter(fn ($row) => $row->latestDataSnapshot?->metrics?->isNotEmpty())->count(),
                'totals' => $this->service->totals($rows),
            ];
        })->values();
    }

    /** @return array<string,int> */
    private function dashboardStats(Collection $rows): array
    {
        return [
            'products' => $rows->pluck('aikaipin_product_id')->unique()->count(), 'trackings' => $rows->count(),
            'not_started' => $rows->where('status', 'not_started')->pluck('aikaipin_product_id')->unique()->count(),
            'running' => $rows->where('status', 'running')->pluck('aikaipin_product_id')->unique()->count(),
            'ended' => $rows->where('status', 'ended')->pluck('aikaipin_product_id')->unique()->count(),
            'empty' => $rows->filter(fn ($row) => $row->latestDataSnapshot === null)->count(),
        ];
    }

    private function operationProducts(Request $request, array $context, ?AiProductPlacementTracking $tracking = null): ?Builder
    {
        $portal = $request->route('library_portal', ProductRequestAccessService::OPERATION_PORTAL_CODE);
        $this->operationAccess->assertPortal($context['portal'], $portal);
        abort_unless($this->operationAccess->canViewOperationAiProductLibrary($context['user']), 403);
        if ($portal !== 'danbao-general') return null;

        $scope = DanbaoProductAssignments::visibleProducts($context['user']);
        if ($tracking) {
            abort_unless((clone $scope)->whereKey($tracking->aikaipin_product_id)->exists(), 404);
        }

        return $scope;
    }

    private function categoryOptions(?Builder $scope = null): Collection
    {
        return ($scope ?? \App\Models\AikaipinProduct::query())->whereHas('placementTrackings')->get(['categories'])
            ->flatMap(fn ($product) => $product->categoryValues())->unique()->sort()->values();
    }

    /** @return array<string,mixed>|Response */
    private function context(Request $request): array|Response
    {
        $context = $this->entries->portalContext($request);
        if (! $context instanceof Response) $context['portal']->loadMissing('menus');
        return $context;
    }
}
