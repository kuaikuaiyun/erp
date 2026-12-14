<?php

namespace App\Console\Commands;

use App\Models\LogisticsOrder;
use App\Portals\Logistics\ShopifyOrderSyncService;
use Illuminate\Console\Command;
use RuntimeException;

class SyncShopifyOrderShippingAddress extends Command
{
    protected $signature = 'logistics:sync-shopify-order-address {id : ERP logistics_orders.id}';

    public function __construct()
    {
        parent::__construct();
        $this->setDescription(__('logistics.address_sync.description', [], 'zh-CN'));
    }

    public function handle(ShopifyOrderSyncService $sync): int
    {
        app()->setLocale('zh-CN');
        $id = (string) $this->argument('id');
        $order = ctype_digit($id) ? LogisticsOrder::query()->find($id) : null;
        if (!$order) {
            $this->error(__('logistics.address_sync.order_missing'));

            return self::FAILURE;
        }

        try {
            $address = $sync->refreshShippingAddress($order);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(__('logistics.address_sync.saved', ['id' => $id]));
        foreach (['address1', 'address2', 'zip', 'countryCodeV2'] as $field) {
            $this->line($field.'  '.__('logistics.address_sync.'.(filled($address[$field] ?? null) ? 'present' : 'empty')));
        }

        return self::SUCCESS;
    }
}
