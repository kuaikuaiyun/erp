<?php

namespace App\Portals\AliExpress;

use App\Models\AliExpressProcurementItem;
use App\Models\AliExpressSelectionSku;
use App\Models\LogisticsOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Database\Query\JoinClause;

class ProcurementQueueQuery
{
    public function query(): Builder
    {
        $db = (new AliExpressProcurementItem())->getConnection();
        $source = "CASE WHEN lines.shopify_current_quantity IS NULL THEN lines.shopify_sku ELSE lines.shopify_source_sku END";
        $lineId = "CASE WHEN SUBSTR(lines.shopify_line_item_id, 1, 23) = 'gid://shopify/LineItem/' THEN SUBSTR(lines.shopify_line_item_id, 24) ELSE lines.shopify_line_item_id END";
        // Compare bytes so case-insensitive database collations match hasPrefix().
        $prefixed = '('.implode(' OR ', array_map(
            fn (string $prefix) => "HEX(TRIM($source)) LIKE '".strtoupper(bin2hex($prefix))."__%'",
            AliExpressSelectionSku::PREFIXES
        )).')';
        $sqlite = $db->getDriverName() === 'sqlite';
        $skuKey = $sqlite ? 'NULL' : "SHA2(TRIM($source), 256)";
        $quantity = 'COALESCE(lines.shopify_current_quantity, lines.quantity, 0)';
        $read = fn (string $field): string => $sqlite
            ? "JSON_EXTRACT(CASE WHEN JSON_VALID(orders.shopify_payload) THEN orders.shopify_payload ELSE '{}' END, '$.$field')"
            : "NULLIF(JSON_UNQUOTE(JSON_EXTRACT(CASE WHEN JSON_VALID(orders.shopify_payload) THEN orders.shopify_payload ELSE '{}' END, '$.$field')), 'null')";
        $payment = $read('displayFinancialStatus');
        $fulfillment = $read('displayFulfillmentStatus');
        $cancelled = $read('cancelledAt');
        $cancelledRest = $read('cancelled_at');
        $sourceIssue = "CASE
            WHEN COALESCE($cancelled, $cancelledRest, '') <> '' THEN 'order_cancelled'
            WHEN UPPER($payment) IN ('REFUNDED','PARTIALLY_REFUNDED') THEN 'order_refunded'
            WHEN COALESCE(UPPER($payment), '') <> 'PAID' THEN 'payment_unconfirmed'
            WHEN UPPER($fulfillment) = 'FULFILLED' THEN 'order_fulfilled'
            WHEN UPPER($fulfillment) IN ('PARTIAL','PARTIALLY_FULFILLED') THEN 'order_partial_fulfilled'
            WHEN lines.id IS NULL OR $quantity <= 0 OR COALESCE(TRIM(orders.source_shop_domain), '') = '' THEN 'line_changed'
            ELSE NULL END";

        $records = $db->table('aliexpress_procurement_items as records')
            ->leftJoin('logistics_orders as orders', 'orders.id', '=', 'records.logistics_order_id')
            ->where(fn (Query $query) => $query->whereNull('orders.procurement_channel')
                ->orWhere('orders.procurement_channel', '<>', LogisticsOrder::PROCUREMENT_ALIEXPRESS)
                ->orWhereNotNull('records.purchased_at')->orWhereNotNull('records.purchase_started_at')
                ->orWhereNotExists(fn (Query $line) => $line->selectRaw('1')->from('logistics_order_items as lines')
                    ->whereColumn('lines.logistics_order_id', 'records.logistics_order_id')
                    ->whereRaw("records.shopify_line_item_id = $lineId")->whereRaw($prefixed)))
            ->select([
            'records.id', 'records.logistics_order_id', 'records.logistics_order_item_id', 'records.shop_domain', 'records.store_name',
            'records.shopify_order_id', 'records.shopify_order_number', 'records.shopify_line_item_id',
            'records.sku', 'records.sku_key', 'records.product_title', 'records.quantity',
        ])->selectRaw("CASE WHEN orders.procurement_channel = ? AND records.purchased_at IS NULL
            AND records.purchase_started_at IS NULL THEN 'line_changed' ELSE records.source_issue END AS source_issue", [LogisticsOrder::PROCUREMENT_ALIEXPRESS])
            ->addSelect([
            'records.order_created_at', 'records.purchased_at', 'records.purchase_started_at', 'records.purchase_account_id', 'records.purchase_order_ids', 'records.order_memo',
            'records.shopify_fulfillment_id', 'records.shopify_fulfillment_queued_at', 'records.shopify_fulfillment_started_at', 'records.shopify_fulfillment_error',
        ]);
        $drafts = $db->table('logistics_orders as orders')
            ->where('orders.procurement_channel', LogisticsOrder::PROCUREMENT_ALIEXPRESS)
            ->leftJoin('logistics_order_items as lines', fn (JoinClause $join) => $join
                ->on('lines.logistics_order_id', '=', 'orders.id')->whereNotNull('lines.shopify_line_item_id')
                ->whereRaw($prefixed))
            ->leftJoin('aliexpress_procurement_items as existing', fn (JoinClause $join) => $join
                ->on('existing.logistics_order_id', '=', 'orders.id')->whereRaw("existing.shopify_line_item_id = $lineId"))
            ->whereNull('existing.purchased_at')->whereNull('existing.purchase_started_at')
            ->where(fn (Query $query) => $query->whereNotNull('lines.id')->orWhereNotExists(fn (Query $record) => $record
                ->selectRaw('1')->from('aliexpress_procurement_items as any_record')->whereColumn('any_record.logistics_order_id', 'orders.id')))
            ->selectRaw("existing.id AS id, orders.id AS logistics_order_id, lines.id AS logistics_order_item_id,
                orders.source_shop_domain AS shop_domain, orders.store_name,
                orders.shopify_order_id, orders.shopify_order_number, $lineId AS shopify_line_item_id,
                TRIM($source) AS sku, $skuKey AS sku_key, lines.product_title, $quantity AS quantity, $sourceIssue AS source_issue,
                orders.order_created_at, NULL AS purchased_at, NULL AS purchase_started_at, NULL AS purchase_account_id, NULL AS purchase_order_ids, NULL AS order_memo,
                NULL AS shopify_fulfillment_id, NULL AS shopify_fulfillment_queued_at, NULL AS shopify_fulfillment_started_at, NULL AS shopify_fulfillment_error");

        return AliExpressProcurementItem::query()
            ->fromSub($records->unionAll($drafts), 'aliexpress_procurement_items')
            ->leftJoin('aliexpress_selection_skus as selections', function (JoinClause $join) use ($sqlite): void {
                $join->on('selections.sku_key', '=', 'aliexpress_procurement_items.sku_key');
                if ($sqlite) {
                    $join->orOn(fn (JoinClause $draft) => $draft->whereNull('aliexpress_procurement_items.sku_key')
                        ->on('selections.sku', '=', 'aliexpress_procurement_items.sku')
                        ->whereRaw('HEX(selections.sku) = HEX(aliexpress_procurement_items.sku)'));
                }
            })
            ->leftJoin('aliexpress_selection_products as products', 'products.id', '=', 'selections.product_id')
            ->leftJoin('aliexpress_procurement_accounts as purchase_accounts', 'purchase_accounts.id', '=', 'aliexpress_procurement_items.purchase_account_id')
            ->select([
                'aliexpress_procurement_items.*', 'purchase_accounts.name as purchase_account_name',
                'products.supplier_url', 'products.name as selection_name', 'selections.supplier_sku', 'selections.supplier_sku_attr', 'selections.is_enabled',
            ]);
    }
}
