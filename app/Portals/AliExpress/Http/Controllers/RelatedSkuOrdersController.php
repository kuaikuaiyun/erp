<?php

namespace App\Portals\AliExpress\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AliExpressSelectionSku;
use App\Portal\Http\Controllers\PortalEntryController;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class RelatedSkuOrdersController extends Controller
{
    public function __construct(private readonly PortalEntryController $entries)
    {
    }

    public function index(Request $request, int $sku): Response
    {
        $context = $this->entries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($context['portal']->code === 'caigou', 404);
        abort_unless($context['portal']->menus->contains(fn ($menu) => $menu->code === 'aliexpress_procurement' && $menu->is_enabled), 403);
        app()->setLocale('zh-CN');

        $selection = AliExpressSelectionSku::query()->findOrFail($sku);
        $db = $selection->getConnection();
        $lineId = DB::raw("CASE WHEN item.shopify_line_item_id LIKE 'gid://shopify/LineItem/%' THEN SUBSTR(item.shopify_line_item_id, 24) ELSE item.shopify_line_item_id END");

        // Prefer the original Shopify SKU where the procurement matcher has indexed a line.
        $projected = $db->table('aliexpress_procurement_items as matched')
            ->leftJoin('logistics_order_items as item', function (JoinClause $join) use ($lineId): void {
                $join->on('item.logistics_order_id', '=', 'matched.logistics_order_id')
                    ->on('matched.shopify_line_item_id', '=', $lineId);
            })
            ->where('matched.sku_key', $selection->sku_key)
            ->where(fn ($query) => $query->whereNull('matched.source_issue')->orWhere('matched.source_issue', '<>', 'line_changed'))
            ->select('matched.logistics_order_id', 'matched.quantity', 'item.line_revenue_usd');

        $historical = $db->table('logistics_order_items as item')
            ->where('item.shopify_sku', $selection->sku)
            // Retain the indexed lookup, while guarding against case-insensitive database collations.
            ->whereRaw('HEX(item.shopify_sku) = ?', [strtoupper(bin2hex($selection->sku))])
            ->whereNotExists(function ($query) use ($lineId): void {
                $query->selectRaw('1')->from('aliexpress_procurement_items as matched')
                    ->whereColumn('matched.logistics_order_id', 'item.logistics_order_id')
                    ->whereColumn('matched.shopify_line_item_id', '=', $lineId);
            })
            ->select('item.logistics_order_id', 'item.quantity', 'item.line_revenue_usd');

        $perOrder = $db->query()->fromSub($projected->unionAll($historical), 'matched_lines')
            ->select('logistics_order_id')
            ->selectRaw('SUM(quantity) AS sku_quantity, SUM(line_revenue_usd) AS sku_amount')
            ->groupBy('logistics_order_id');

        $query = $db->table('logistics_orders as orders')
            ->joinSub($perOrder, 'matched_orders', 'matched_orders.logistics_order_id', '=', 'orders.id')
            ->whereNotNull('orders.source_shop_domain')->where('orders.source_shop_domain', '<>', '')
            ->whereNotNull('orders.shopify_order_id')->where('orders.shopify_order_id', '<>', '');
        $summary = (clone $query)->selectRaw('COUNT(*) AS order_count, SUM(sku_quantity) AS sku_quantity, SUM(orders.paid_amount_usd) AS order_amount, SUM(sku_amount) AS sku_amount')->first();
        $orders = $query->select([
            'orders.source_shop_domain', 'orders.store_name', 'orders.shopify_order_id', 'orders.shopify_order_number',
            'orders.order_created_at', 'orders.paid_amount_usd', 'orders.payment_status', 'orders.refunded_at',
            'orders.shopify_refund_amount_usd', 'orders.channel_refund_amount_usd',
            'matched_orders.sku_quantity', 'matched_orders.sku_amount',
        ])->orderByDesc('orders.order_created_at')->orderByDesc('orders.id')->simplePaginate(20);

        return response()->view('portals.aliexpress.selection.related-orders', compact('selection', 'orders', 'summary'))
            ->header('Cache-Control', 'private, no-store');
    }
}
