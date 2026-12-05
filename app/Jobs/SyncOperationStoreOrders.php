<?php

namespace App\Jobs;

use App\Models\AssistantDomainStore;
use App\Portals\Fashion\ManualStoreOrderSync;
use App\Portals\FashionLogistics\NbcOrderSyncService;
use App\Portals\FashionLogistics\ShoplineOrderSyncService;
use App\Portals\FashionLogistics\XShoppyOrderSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class SyncOperationStoreOrders implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = ManualStoreOrderSync::TIMEOUT;

    public bool $failOnTimeout = true;

    public function __construct(public int $storeId, public string $syncId)
    {
        $this->onConnection('fashion_orders')->onQueue('fashion-orders');
    }

    public function handle(ManualStoreOrderSync $progress): void
    {
        if (!$progress->claim($this->storeId, $this->syncId)) {
            return;
        }

        $store = AssistantDomainStore::query()->find($this->storeId);
        $unavailable = $store ? $progress->unavailableReason($store) : 'unavailable';
        if ($unavailable !== null) {
            $progress->finish($this->storeId, $this->syncId, ['status' => 'failed', 'reason' => $unavailable]);

            return;
        }

        try {
            $result = match ($progress->platform($store)) {
                'shopline' => $this->syncShopline($store),
                'xshoppy' => app(XShoppyOrderSyncService::class)->syncStore($store, full: true, allHistory: true),
                'nbc', 'shopyy' => app(NbcOrderSyncService::class)->syncStore($store, full: true, all: true),
            };
            $result = [
                'status' => 'success',
                'created' => $result['created'],
                'updated' => $result['updated'],
            ];
        } catch (Throwable $error) {
            $reason = match ($error->getMessage()) {
                ShoplineOrderSyncService::SYNC_ALREADY_RUNNING,
                __('store_management.order_sync.busy'),
                __('nbc_orders.errors.locked') => 'busy',
                '店铺未填写 Shopline 店铺 Handle。',
                '店铺未填写有效的店铺登入网址。' => 'store_address',
                default => 'retry',
            };
            $result = ['status' => 'failed', 'reason' => $reason];
        }

        $progress->finish($this->storeId, $this->syncId, $result);
    }

    public function failed(?Throwable $error): void
    {
        app(ManualStoreOrderSync::class)->finish($this->storeId, $this->syncId, ['status' => 'failed', 'reason' => 'retry']);
    }

    private function syncShopline(AssistantDomainStore $store): array
    {
        // Jobs already queued before sharding still use the same per-store lock.
        $result = app(ShoplineOrderSyncService::class)->syncAll((int) $store->getKey(), full: true, allHistory: true);
        if ($result['success'] !== 1) {
            $message = $result['errors'][0] ?? '';
            foreach ([ShoplineOrderSyncService::SYNC_ALREADY_RUNNING, '店铺未填写 Shopline 店铺 Handle。'] as $reason) {
                if (str_ends_with($message, $reason)) {
                    $message = $reason;
                    break;
                }
            }
            throw new RuntimeException($message);
        }

        return $result;
    }
}
