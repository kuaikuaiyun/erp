<?php

namespace App\Portals\FashionLogistics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\FashionLogisticsOrder;
use App\Models\FashionLogisticsSyncState;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\FashionLogistics\FashionLogisticsPortalService;
use App\Portals\FashionLogistics\FashionOrderExportService;
use App\Portals\FashionLogistics\XShoppyOrderSyncService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class FashionOrderController extends Controller
{
    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly FashionLogisticsPortalService $portalService,
        private readonly XShoppyOrderSyncService $orderSync,
    ) {
    }

    public function testApi(Request $request, AssistantDomainStore $store): Response|JsonResponse
    {
        $configuredToken = trim((string) config('services.xshoppy.order_test_token'));
        $requestToken = trim((string) ($request->bearerToken() ?: $request->query('token', '')));
        abort_if($configuredToken === '', 503, 'XShoppy 测试接口令牌尚未配置。');
        abort_unless($requestToken !== '' && hash_equals($configuredToken, $requestToken), 401, '测试接口令牌无效。');

        $validated = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);
        $after = Carbon::parse(($validated['date_from'] ?? now('Asia/Shanghai')->subDays(30)->toDateString()).' 00:00:00', 'Asia/Shanghai')->utc();
        $before = Carbon::parse(($validated['date_to'] ?? now('Asia/Shanghai')->toDateString()).' 23:59:59', 'Asia/Shanghai')->utc();
        abort_if($after->gt($before), 422, '开始日期不能晚于结束日期。');

        return response()->json([
            'success' => true,
            'message' => '测试接口只读取第三方数据，不会写入本地订单表。',
            'data' => $this->orderSync->previewStoreOrders($store, $after, $before, (int) ($validated['page'] ?? 1)),
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    public function index(Request $request): Response|View
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) return $context;
        $this->portalService->assertPortal($context['portal']);
        /** @var AdminUser $user */
        $user = $context['user'];

        $validated = $request->validate([
            'keyword' => ['nullable', 'string', 'max:191'],
            'store_id' => ['nullable', 'integer'],
            'store_keyword' => ['nullable', 'string', 'max:191'],
            'operator_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'in:completed,processing'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', 'in:20,50,100'],
        ]);

        $keyword = trim((string) ($validated['keyword'] ?? ''));
        $storeKeyword = trim((string) ($validated['store_keyword'] ?? ''));
        $selectedStatus = (string) ($validated['status'] ?? '');
        $query = FashionLogisticsOrder::query()
            ->select([
                'id', 'assistant_domain_store_id', 'store_name', 'source_domain', 'order_number', 'external_order_id',
                'status', 'customer_name', 'customer_email', 'customer_phone', 'payment_method', 'payment_method_title',
                'currency', 'total_amount', 'discount_amount', 'source_order_created_at', 'source_order_timezone', 'order_created_at',
            ])
            ->with([
                'items' => static fn ($items) => $items
                    ->select(['id', 'fashion_logistics_order_id', 'product_name', 'sku', 'quantity'])
                    ->orderBy('id')->limit(2),
                'store:id,shop_name,domain,shop_login_url,owner_user_id,user_name,team,region',
                'store.ownerUser:id,name,username',
            ])
            ->withCount('items')
            ->where('source_platform', 'xshoppy')
            ->whereHas('store', function (Builder $stores) use ($user): void {
                $this->applyStoreVisibility($stores, $user);
            });
        if ($keyword !== '') {
            $query->where(function ($query) use ($keyword): void {
                $query->where('order_number', 'like', "%{$keyword}%")
                    ->orWhere('external_order_id', 'like', "%{$keyword}%")
                    ->orWhere('transaction_id', 'like', "%{$keyword}%")
                    ->orWhere('customer_name', 'like', "%{$keyword}%")
                    ->orWhere('customer_email', 'like', "%{$keyword}%")
                    ->orWhereHas('items', fn ($items) => $items->where('sku', 'like', "%{$keyword}%")->orWhere('product_name', 'like', "%{$keyword}%"));
            });
        }
        $query->when($validated['store_id'] ?? null, fn ($query, $id) => $query->where('assistant_domain_store_id', $id));
        if ($storeKeyword !== '') {
            $query->where(function ($stores) use ($storeKeyword): void {
                $stores->where('store_name', 'like', "%{$storeKeyword}%")
                    ->orWhere('source_domain', 'like', "%{$storeKeyword}%")
                    ->orWhereHas('store', function ($store) use ($storeKeyword): void {
                        $store->where('shop_name', 'like', "%{$storeKeyword}%")
                            ->orWhere('domain', 'like', "%{$storeKeyword}%");
                    });
            });
        }
        $selectedOperator = isset($validated['operator_id'])
            ? AdminUser::query()->find((int) $validated['operator_id'])
            : null;
        if ($user->isAdministrator() && $selectedOperator) {
            $operatorNames = collect([$selectedOperator->name, $selectedOperator->username])
                ->filter()->map(fn ($name): string => trim((string) $name))->unique()->values()->all();
            $query->whereHas('store', function ($stores) use ($selectedOperator, $operatorNames): void {
                $stores->where(function ($owner) use ($selectedOperator, $operatorNames): void {
                    $owner->where('owner_user_id', $selectedOperator->getKey());
                    if ($operatorNames !== []) $owner->orWhereIn('user_name', $operatorNames);
                });
            });
        }
        $query->when($selectedStatus !== '', fn ($orders) => $orders->where('status', $selectedStatus));
        $query->when($validated['date_from'] ?? null, fn ($query, $date) => $query->where('order_created_at', '>=', $date.' 00:00:00'));
        $query->when($validated['date_to'] ?? null, fn ($query, $date) => $query->where('order_created_at', '<=', $date.' 23:59:59'));

        if ($request->routeIs('fashion-logistics.orders.export')) {
            abort_unless($user->can('portal.fuzhuangwuliu.orders'), 403, __('fashion_logistics_order_list.export_forbidden'));
            return app(FashionOrderExportService::class)->download($request, $query, 'xshoppy');
        }

        $orders = $query->latest('order_created_at')->latest('id')->paginate((int) ($validated['per_page'] ?? 20))->withQueryString();
        $stores = $this->applyStoreVisibility(
            AssistantDomainStore::query()->whereRaw("LOWER(TRIM(site_builder)) IN ('xshoppy','xshopy')"),
            $user,
        )->orderBy('shop_name')->get(['id', 'shop_name', 'domain', 'owner_user_id', 'user_name']);
        $ownerIds = $stores->pluck('owner_user_id')->filter()->map(fn ($id): int => (int) $id)->unique()->values();
        $ownerNames = $stores->pluck('user_name')->filter()->map(fn ($name): string => trim((string) $name))->unique()->values();
        $operators = AdminUser::query()
            ->where(function ($users) use ($ownerIds, $ownerNames): void {
                if ($ownerIds->isNotEmpty()) $users->whereIn('id', $ownerIds);
                if ($ownerNames->isNotEmpty()) {
                    $method = $ownerIds->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                    $users->{$method}('name', $ownerNames)->orWhereIn('username', $ownerNames);
                }
                if ($ownerIds->isEmpty() && $ownerNames->isEmpty()) $users->whereRaw('1 = 0');
            })
            ->orderBy('name')->orderBy('username')->get(['id', 'name', 'username']);
        $syncStates = FashionLogisticsSyncState::query()
            ->with('store:id,shop_name,domain')
            ->whereHas('store', function (Builder $stores) use ($user): void {
                $this->applyStoreVisibility($stores, $user)
                    ->whereRaw("LOWER(TRIM(site_builder)) IN ('xshoppy','xshopy')");
            })
            ->withCount(['orders as stored_orders_count' => static fn ($orders) => $orders
                ->where('source_platform', 'xshoppy')])
            ->latest('last_started_at')
            ->get();
        return view('portals.fashion-logistics.orders.index', [
            ...$context,
            'orders' => $orders,
            'stores' => $stores,
            'operators' => $operators,
            'syncStates' => $syncStates,
            'filters' => [...$validated, 'status' => $selectedStatus],
        ]);
    }

    public function show(Request $request, FashionLogisticsOrder $order): Response|JsonResponse
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        $this->portalService->assertPortal($context['portal']);
        $user = $context['user'];
        abort_unless($user->can('portal.fuzhuangwuliu.orders'), 403);
        abort_unless($order->source_platform === 'xshoppy', 404);
        abort_unless($this->applyStoreVisibility($order->store()->getQuery(), $user)->exists(), 403);

        $detail = $order->only([
            'store_name', 'source_domain', 'currency', 'status', 'payment_method_title', 'payment_method',
            'transaction_id', 'customer_name', 'customer_email', 'customer_phone', 'shipping_address',
        ]);
        $detail['order_number'] = $order->order_number ?: $order->external_order_id;
        $detail['source_order_created_at'] = ($order->source_order_created_at?->format('Y-m-d H:i:s') ?: '—')
            .($order->source_order_timezone ? ' · '.$order->source_order_timezone : '');
        foreach (['order_created_at', 'order_modified_at', 'paid_at', 'completed_at', 'source_synced_at'] as $field) {
            $detail[$field] = $order->{$field}?->format('Y-m-d H:i:s');
        }
        foreach (['total_amount', 'shipping_amount', 'discount_amount', 'tax_amount'] as $field) {
            $detail[$field] = number_format((float) $order->{$field}, 4);
        }
        $detail['source_payload'] = $order->source_payload ?? [];

        return response()->json([
            'order' => $detail,
            'items' => $order->items()->orderBy('id')->get(['product_name', 'sku', 'image_url', 'quantity', 'subtotal', 'total']),
        ]);
    }

    private function applyStoreVisibility(Builder $query, AdminUser $user): Builder
    {
        if ($user->isAdministrator()) {
            return $query;
        }

        $names = collect([$user->name, $user->username])
            ->filter()
            ->map(fn ($name): string => trim((string) $name))
            ->unique()
            ->values()
            ->all();

        return $query->where(function (Builder $stores) use ($user, $names): void {
            $stores->where('owner_user_id', $user->getKey());
            if ($names !== []) {
                $stores->orWhereIn('user_name', $names);
            }
        });
    }
}
