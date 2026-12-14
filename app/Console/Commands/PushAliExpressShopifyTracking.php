<?php

namespace App\Console\Commands;

use App\Models\AliExpressProcurementItem;
use App\Portals\AliExpress\ShopifyTrackingPush;
use Illuminate\Console\Command;
use DomainException;

class PushAliExpressShopifyTracking extends Command
{
    protected $signature = 'aliexpress:push-shopify-tracking {id} {--submit}';

    public function __construct()
    {
        parent::__construct();
        $this->setDescription(__('aliexpress.shopify_tracking.description', [], 'zh-CN'));
    }

    public function handle(ShopifyTrackingPush $push): int
    {
        app()->setLocale('zh-CN');
        $id = (string) $this->argument('id');
        $item = preg_match('/\A[1-9][0-9]{0,19}\z/', $id) ? AliExpressProcurementItem::query()->find($id) : null;
        if (!$item) {
            $this->error(__('aliexpress.shopify_tracking.item_missing'));

            return self::FAILURE;
        }

        if ($item->shopify_fulfillment_id) {
            $this->info(__('aliexpress.shopify_tracking.already_sent', ['id' => $item->shopify_fulfillment_id]));

            return self::SUCCESS;
        }

        try {
            if ($this->option('submit')) {
                $fulfillmentId = $push->push($item);
                if ($fulfillmentId === null) {
                    $this->error(__('aliexpress.shopify_tracking.in_progress'));

                    return self::FAILURE;
                }
                $this->info(__('aliexpress.shopify_tracking.sent', ['id' => $fulfillmentId]));

                return self::SUCCESS;
            }

            $target = $push->target($item);
            $this->table([__('aliexpress.shopify_tracking.field'), __('aliexpress.shopify_tracking.value')], [
                [__('aliexpress.shopify_tracking.procurement_id'), $item->getKey()],
                [__('aliexpress.shopify_tracking.store'), $item->shop_domain],
                [__('aliexpress.shopify_tracking.shopify_order'), $target['order']->shopify_order_number.' ('.$item->shopify_order_id.')'],
                [__('aliexpress.shopify_tracking.line'), $item->shopify_line_item_id],
                [__('aliexpress.fields.sku'), $item->sku],
                [__('aliexpress.fields.quantity'), $item->quantity],
                [__('aliexpress.shopify_tracking.aliexpress_order'), implode(', ', $item->purchaseOrderIds())],
                [__('aliexpress.shopify_tracking.numbers'), implode(', ', $target['numbers'])],
            ]);
            $this->info(__('aliexpress.shopify_tracking.preview'));

            return self::SUCCESS;
        } catch (DomainException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
