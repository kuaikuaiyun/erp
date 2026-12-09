<?php

namespace App\Portals\Uppay;

use App\Models\AssistantDomainStore;
use App\Models\FashionLogisticsOrder;
use App\Models\FashionLogisticsOrderItem;
use App\Portals\Fashion\OperationProjectCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

final class ProductAnalysisStore
{
    public const DISPUTES = 'uppay_product_disputes';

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
        $items = (new FashionLogisticsOrderItem())->getTable();
        $groups = $this->orders()
            ->join($items.' as items', 'items.fashion_logistics_order_id', '=', 'orders.id')
            ->where('items.quantity', '>', 0)
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('orders.paid_at_utc', '>=', $from.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('orders.paid_at_utc', '<=', $to.' 23:59:59'))
            ->select('orders.assistant_domain_store_id', 'orders.source_platform')
            ->selectRaw("CASE WHEN items.product_id > 0 THEN 'product' WHEN TRIM(COALESCE(items.sku, '')) <> '' THEN 'sku'
                WHEN items.variation_id > 0 THEN 'variation' ELSE 'unidentified' END AS identity_type")
            ->selectRaw("CASE WHEN items.product_id > 0 THEN CAST(items.product_id AS CHAR) WHEN TRIM(COALESCE(items.sku, '')) <> '' THEN TRIM(items.sku)
                WHEN items.variation_id > 0 THEN CAST(items.variation_id AS CHAR) ELSE CAST(items.id AS CHAR) END AS identity_value")
            ->selectRaw('MAX(items.id) AS representative_id, COUNT(DISTINCT orders.id) AS order_count,
                COUNT(DISTINCT CASE WHEN disputes.id IS NOT NULL THEN orders.id END) AS dispute_count')
            ->groupBy('orders.assistant_domain_store_id', 'orders.source_platform', 'identity_type', 'identity_value');

        $connection = (new FashionLogisticsOrder())->getConnection();
        $query = $connection->query()->fromSub($groups, 'products')
            ->join($items.' as item', 'item.id', '=', 'products.representative_id')
            ->join((new AssistantDomainStore())->getTable().' as store', 'store.id', '=', 'products.assistant_domain_store_id')
            ->select('products.*', 'item.product_name', 'item.image_url', 'store.shop_name', 'store.domain')
            ->selectRaw('100.0 * products.dispute_count / products.order_count AS dispute_rate');

        $keyword = trim($filters['q'] ?? '');
        if ($keyword !== '') {
            $query->whereRaw("item.product_name LIKE ? ESCAPE '!'", ['%'.strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']).'%']);
        }

        return $query->orderByDesc($filters['sort'] ?? 'order_count')
            ->orderByDesc('products.representative_id')
            ->paginate((int) ($filters['per_page'] ?? 50))->appends($filters);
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

        return (new FashionLogisticsOrder())->getConnection()->table(self::DISPUTES)->insertOrIgnore($rows);
    }
}
