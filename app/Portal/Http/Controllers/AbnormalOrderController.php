<?php

namespace App\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AbnormalOrderRecord;
use App\Models\InternalMessage;
use App\Models\InternalMessageRecipient;
use App\Models\LogisticsOrder;
use App\Portals\Logistics\AbnormalOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class AbnormalOrderController extends Controller
{
    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly AbnormalOrderService $abnormalOrders,
    ) {
    }

    public function index(Request $request): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'processed'])],
            'abnormal_type' => ['nullable', Rule::in(['non_runnable', 'missing_sku'])],
            'keyword' => ['nullable', 'string', 'max:100'],
            'order_id' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', Rule::in([20, 50, 100])],
        ]);
        $status = (string) ($validated['status'] ?? '');
        $abnormalType = (string) ($validated['abnormal_type'] ?? '');
        $keyword = trim((string) ($validated['keyword'] ?? ''));
        $query = $this->abnormalOrders->query()->with(['items', 'store', 'abnormalRecord']);
        if (isset($validated['order_id'])) {
            $query->whereKey($validated['order_id']);
        }
        if ($context['portal']->code === 'yunying' && ! $context['user']->isAdministrator()) {
            $this->abnormalOrders->scopeForOwner($query, $context['user']);
        }
        $this->abnormalOrders->scopeType($query, $abnormalType);
        if ($status === 'processed') {
            $query->whereHas('abnormalRecord', fn ($record) => $record->where('status', AbnormalOrderRecord::STATUS_PROCESSED));
        } elseif ($status === 'pending') {
            $this->abnormalOrders->scopePending($query);
        }
        if ($keyword !== '') {
            $query->where(function ($search) use ($keyword): void {
                $like = '%'.$keyword.'%';
                $search->where('shopify_order_number', 'like', $like)->orWhere('shopify_order_id', 'like', $like)
                    ->orWhere('tongtu_order_number', 'like', $like)->orWhere('store_name', 'like', $like)
                    ->orWhere('source_shop_domain', 'like', $like)->orWhere('assigned_owner_name', 'like', $like)
                    ->orWhereHas('store', fn ($store) => $store->where('user_name', 'like', $like)->orWhere('team', 'like', $like))
                    ->orWhereHas('items', fn ($items) => $items->where('shopify_sku', 'like', $like)
                        ->orWhere('tongtu_sku', 'like', $like)->orWhere('tongtu_product_code', 'like', $like));
            });
        }
        $orders = $query->orderByDesc('order_created_at')->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 20))->withQueryString();
        $orders->getCollection()->each(function (LogisticsOrder $order): void {
            $details = $this->abnormalOrders->details($order);
            $order->setAttribute('abnormal_items', $details);
            $order->setAttribute('abnormal_types', collect($details)->pluck('types')->flatten()->unique()->values()->all());
            $owner = $this->abnormalOrders->effectiveOwner($order);
            $order->setAttribute('effective_owner_user_id', $owner['user_id']);
            $order->setAttribute('effective_owner_name', $owner['name']);
            $order->setAttribute('effective_owner_source', $owner['source']);
            $order->setAttribute('effective_team_name', $this->abnormalOrders->effectiveTeam($order));
        });

        return view('portal.abnormal-orders.index', [
            'portal' => $context['portal']->loadMissing('menus'), 'user' => $context['user'],
            'orders' => $orders, 'status' => $status, 'abnormalType' => $abnormalType, 'keyword' => $keyword,
            'isReviewPortal' => $context['portal']->code === 'caigou',
        ]);
    }

    public function pendingCount(Request $request): Response|JsonResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) return $context;
        abort_unless($context['portal']->code === 'yunying', 404);

        $query = $this->abnormalOrders->query();
        $this->abnormalOrders->scopePending($query);
        if (! $context['user']->isAdministrator()) {
            $this->abnormalOrders->scopeForOwner($query, $context['user']);
        }

        return response()->json(['count' => $query->count()]);
    }

    public function updateStatus(Request $request, LogisticsOrder $order): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) abort($context->getStatusCode());
        abort_unless($context['portal']->code === 'yunying', 403);
        $status = $request->validate(['status' => ['required', Rule::in(['pending', 'processed'])]])['status'];
        DB::connection($order->getConnectionName())->transaction(function () use ($order, $status, $context): void {
            $order = $this->abnormalOrders->query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $order->loadMissing('store');
            $owner = $this->abnormalOrders->effectiveOwner($order);
            abort_unless($context['user']->isAdministrator() || (int) $owner['user_id'] === (int) $context['user']->getKey(), 403);
            $processedAt = $status === 'processed' ? now() : null;
            $processor = $processedAt ? $context['user'] : null;

            AbnormalOrderRecord::query()->updateOrCreate(['logistics_order_id' => $order->getKey()], [
                'status' => $status,
                'processed_by_user_id' => $processor?->getKey(),
                'processed_by_name' => $processor ? ($processor->name ?: $processor->username) : null,
                'processed_at' => $processedAt,
            ]);
            InternalMessageRecipient::query()->whereHas('message', fn ($message) => $message
                ->where('kind', InternalMessage::KIND_ABNORMAL_ORDER)->where('logistics_order_id', $order->getKey()))
                ->update(['processed_at' => $processedAt, 'processed_by' => $processor?->getKey()]);
        });
        return back()->with('success', $status === 'processed' ? '该异常订单已标记为已处理。' : '该异常订单已恢复为未处理。');
    }

    public function notify(Request $request, LogisticsOrder $order): RedirectResponse
    {
        $context = $this->context($request);
        if ($context instanceof Response) abort($context->getStatusCode());
        abort_unless($context['portal']->code === 'caigou', 403);
        $recipientName = DB::connection($order->getConnectionName())->transaction(function () use ($order, $context): string {
            $order = $this->abnormalOrders->query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $order->load(['items', 'store', 'abnormalRecord']);
            abort_if($order->abnormalRecord?->status === AbnormalOrderRecord::STATUS_PROCESSED, 422, '已处理订单无需再次通知。');
            $owner = $this->abnormalOrders->effectiveOwner($order);
            $recipientId = (int) $owner['user_id'];
            abort_if($recipientId <= 0, 422, '该订单尚未匹配真实归属人，无法发送通知。');
            $details = $this->abnormalOrders->details($order);
            $message = InternalMessage::query()->create([
                'kind' => InternalMessage::KIND_ABNORMAL_ORDER,
                'logistics_order_id' => $order->getKey(),
                'title' => '异常订单通知：'.($order->shopify_order_number ?: $order->id),
                'content' => $this->abnormalOrders->messageContent($order, $details),
                'sender_user_id' => $context['user']->getKey(),
                'sender_name' => (string) ($context['user']->name ?: $context['user']->username),
                'sender_portal_code' => $context['portal']->code,
                'sender_portal_name' => $context['portal']->name,
                'published_at' => now(),
            ]);
            InternalMessageRecipient::query()->create(['internal_message_id' => $message->getKey(), 'recipient_user_id' => $recipientId]);
            AbnormalOrderRecord::query()->updateOrCreate(['logistics_order_id' => $order->getKey()], [
                'status' => AbnormalOrderRecord::STATUS_PENDING,
                'last_notified_by_user_id' => $context['user']->getKey(),
                'last_notified_by_name' => $context['user']->name ?: $context['user']->username,
                'last_notified_at' => now(),
            ]);

            return $owner['name'] ?: ('用户 #'.$recipientId);
        });
        return back()->with('success', '异常订单已通知运营：'.$recipientName.'。');
    }

    private function context(Request $request): array|Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) return $context;
        abort_unless(in_array($context['portal']->code, ['yunying', 'caigou'], true), 404);
        return $context;
    }
}
