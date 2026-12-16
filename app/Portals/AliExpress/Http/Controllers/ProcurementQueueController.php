<?php

namespace App\Portals\AliExpress\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AliExpressProcurementItem;
use App\Models\AliExpressProcurementOrderUpdate;
use App\Models\LogisticsOrder;
use App\Models\LogisticsOrderItem;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\AliExpress\ProcurementQueueQuery;
use App\Portals\Assistant\AssistantStoreDomainTimelineService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ProcurementQueueController extends Controller
{
    public function __construct(private readonly PortalEntryController $entries)
    {
    }

    public function index(Request $request, ProcurementQueueQuery $queue): Response|View
    {
        $context = $this->procurementContext($request);
        if ($context instanceof Response) {
            return $context;
        }

        $keyword = $request->query('keyword', '');
        $keyword = is_string($keyword) ? mb_substr(trim($keyword), 0, 191) : '';
        $status = $request->query('status', '');
        $status = in_array($status, ['ready', 'exception', 'purchased', 'pending_review'], true) ? $status : '';
        $perPage = $request->integer('per_page', 50);
        $perPage = in_array($perPage, [20, 50, 100], true) ? $perPage : 50;

        $query = $queue->query()
            ->when($keyword !== '', function (Builder $query) use ($keyword): void {
                $like = '%'.$keyword.'%';
                $query->where(fn (Builder $query) => $query
                    ->where('aliexpress_procurement_items.sku', 'like', $like)
                    ->orWhere('aliexpress_procurement_items.shop_domain', 'like', $like)
                    ->orWhere('aliexpress_procurement_items.store_name', 'like', $like)
                    ->orWhere('aliexpress_procurement_items.shopify_order_id', 'like', $like)
                    ->orWhere('aliexpress_procurement_items.shopify_order_number', 'like', '%'.ltrim($keyword, '#').'%')
                    ->orWhere('aliexpress_procurement_items.product_title', 'like', $like));
            });

        $ready = $this->ready(...);
        $exception = fn (Builder $query) => $query->whereNull('aliexpress_procurement_items.purchased_at')->whereNull('aliexpress_procurement_items.purchase_started_at')
            ->where(fn (Builder $query) => $query->whereNotNull('aliexpress_procurement_items.source_issue')
                ->orWhereNull('selections.id')->orWhere('selections.is_enabled', false));

        $summary = ['ready' => $ready(clone $query)->count(), 'exception' => $exception(clone $query)->count()];
        $items = $query->when($status === 'ready', $ready)->when($status === 'exception', $exception)
            ->when($status === 'purchased', fn (Builder $query) => $query->whereNotNull('aliexpress_procurement_items.purchased_at'))
            ->when($status === 'pending_review', fn (Builder $query) => $query->whereNull('aliexpress_procurement_items.purchased_at')->whereNotNull('aliexpress_procurement_items.purchase_started_at'))
            ->orderByDesc('aliexpress_procurement_items.order_created_at')->orderByDesc('aliexpress_procurement_items.id')
            ->orderByDesc('aliexpress_procurement_items.logistics_order_id')->orderBy('aliexpress_procurement_items.logistics_order_item_id')
            ->paginate($perPage)->appends(array_filter(compact('keyword', 'status') + ['per_page' => $perPage], fn ($value) => $value !== ''));

        $orders = LogisticsOrder::query()
            ->whereKey($items->pluck('logistics_order_id')->filter()->unique()->values()->all())
            ->get([
                'id', 'assistant_domain_store_id', 'order_created_at', 'assigned_owner_name', 'operator_name',
                'group_names', 'payment_status', 'payment_method', 'payment_type', 'payment_gateway',
                'collection_account', 'collection_account_email', 'procurement_channel', 'shopify_payload',
            ])->keyBy('id');
        $orderLines = LogisticsOrderItem::query()
            ->whereKey($items->pluck('logistics_order_item_id')->filter()->unique()->values()->all())
            ->get(['id', 'logistics_order_id', 'product_title'])->keyBy('id');
        $historicalDomains = app(AssistantStoreDomainTimelineService::class)->domainsForOrders($orders);
        $orderUpdates = $this->orderUpdates($items->getCollection());
        $additionalProducts = $this->additionalOrderProducts($orders, $items->getCollection());

        return view('portals.aliexpress.procurement.index', $context + compact(
            'items', 'summary', 'keyword', 'status', 'perPage', 'orders', 'orderLines', 'historicalDomains', 'orderUpdates', 'additionalProducts',
        ));
    }

    private function additionalOrderProducts(Collection $orders, Collection $items): array
    {
        $products = [];
        foreach ($items->groupBy('logistics_order_id') as $orderId => $rows) {
            $order = $orders->get($orderId);
            if (!$order?->usesAliExpressProcurement()) {
                continue;
            }

            $visibleLines = $rows->pluck('shopify_line_item_id')->map(fn ($id): string => (string) $id)->flip();
            $payload = json_decode((string) $order->shopify_payload, true, flags: JSON_BIGINT_AS_STRING);
            $firstRowKey = $rows->first()->listKey();
            foreach ($payload['lineItems']['nodes'] ?? [] as $line) {
                $lineId = Str::after((string) ($line['id'] ?? ''), 'gid://shopify/LineItem/');
                if ($visibleLines->has($lineId)) {
                    continue;
                }

                $products[$firstRowKey][] = [
                    'title' => trim((string) ($line['title'] ?? $line['variant']['product']['title'] ?? '')),
                    'sku' => trim((string) ($line['sku'] ?? '')),
                    'quantity' => max(0, (int) ($line['currentQuantity'] ?? $line['quantity'] ?? 0)),
                ];
            }
        }

        return $products;
    }

    public function pendingCount(Request $request, ProcurementQueueQuery $queue): Response
    {
        $context = $this->procurementContext($request);
        if ($context instanceof Response) {
            return $context;
        }

        return response()->json(['count' => $this->ready($queue->query())->count()])
            ->header('Cache-Control', 'private, no-store');
    }

    private function ready(Builder $query): Builder
    {
        return $query->whereNull('aliexpress_procurement_items.purchased_at')
            ->whereNull('aliexpress_procurement_items.purchase_started_at')
            ->whereNull('aliexpress_procurement_items.source_issue')
            ->where('selections.is_enabled', true);
    }

    public function statuses(Request $request): Response
    {
        $context = $this->procurementContext($request);
        if ($context instanceof Response) {
            return $context;
        }

        $validated = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['required', 'integer', 'min:1']]);
        $items = AliExpressProcurementItem::query()->whereKey($validated['ids'])->whereNotNull('purchased_at')
            ->get([
                'id', 'purchase_order_ids', 'purchase_account_id', 'shopify_fulfillment_id',
                'shopify_fulfillment_queued_at', 'shopify_fulfillment_started_at', 'shopify_fulfillment_error',
            ]);
        $orderUpdates = $this->orderUpdates($items);
        $cells = $items->mapWithKeys(fn (AliExpressProcurementItem $item) => [
            $item->id => view('portals.aliexpress.procurement.order-status', ['item' => $item, 'orderUpdates' => $orderUpdates])->render(),
        ]);
        if ($request->boolean('include_fees')) {
            $cells->put('fees', $items->mapWithKeys(fn (AliExpressProcurementItem $item) => [
                $item->id => view('portals.aliexpress.procurement.order-fees', ['item' => $item, 'orderUpdates' => $orderUpdates])->render(),
            ]));
        }

        return response()->json($cells)->header('Cache-Control', 'no-store, private');
    }

    private function procurementContext(Request $request): array|Response
    {
        $context = $this->entries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($context['portal']->code === 'caigou', 404);
        abort_unless($context['portal']->menus->contains(fn ($menu) => $menu->code === 'aliexpress_procurement' && $menu->is_enabled), 403);
        app()->setLocale('zh-CN');

        return $context;
    }

    private function orderUpdates(Collection $items): Collection
    {
        $ids = $items->flatMap(fn (AliExpressProcurementItem $item) => $item->purchaseOrderIds())->unique()->values();

        return $ids->isEmpty() ? collect() : AliExpressProcurementOrderUpdate::query()->whereKey($ids->all())->get()->keyBy('order_id');
    }
}
