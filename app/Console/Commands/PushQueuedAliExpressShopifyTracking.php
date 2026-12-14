<?php

namespace App\Console\Commands;

use App\Models\AliExpressProcurementItem;
use App\Portals\AliExpress\ShopifyTrackingPush;
use DomainException;
use Illuminate\Console\Command;

class PushQueuedAliExpressShopifyTracking extends Command
{
    protected $signature = 'aliexpress:push-queued-shopify-tracking';

    public function __construct()
    {
        parent::__construct();
        $this->setDescription(__('aliexpress.shopify_tracking.queue_description', [], 'zh-CN'));
    }

    public function handle(ShopifyTrackingPush $push): int
    {
        app()->setLocale('zh-CN');
        $items = AliExpressProcurementItem::query()->whereNotNull('shopify_fulfillment_queued_at')
            ->whereNull('shopify_fulfillment_id')->whereNull('shopify_fulfillment_started_at')
            ->orderBy('shopify_fulfillment_queued_at')->orderBy('id')->limit(10)->get();

        foreach ($items as $item) {
            try {
                if ($id = $push->push($item, queuedOnly: true)) {
                    $this->info($item->getKey().' '.__('aliexpress.shopify_tracking.sent', ['id' => $id]));
                }
            } catch (DomainException $exception) {
                $this->error($item->getKey().' '.$exception->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
