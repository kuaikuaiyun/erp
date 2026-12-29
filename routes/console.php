<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Models\LogisticsOrder;
use App\Models\LogisticsOrderItem;
use App\Portals\Logistics\LogisticsOrderItemService;
use App\Portals\Logistics\SkuDatabaseLookupService;
use App\Portals\Logistics\TongtuSkuMappingService;
use App\Portals\Logistics\TongtuOrderSnapshotService;
use App\Portals\FashionLogistics\ShoplineSyncShards;
use App\Portals\Operation\OperationReportMetricsService;
use App\Portals\Payment\PaymentAccountRiskSnapshotService;
use App\Portals\Payment\PaymentPayPalLedgerBackfillService;

// Existing dedicated scheduler processes must not start a second copy of the ERP jobs.
if (getenv('ERP_FINANCE_SCHEDULER_ONLY') === '1') {
    return;
}

require __DIR__.'/assistant_shopify_analytics_schedule.php';
require __DIR__.'/assistant_email_purchase_schedule.php';
require __DIR__.'/asset_reminders_schedule.php';

Schedule::command('advertising:repair-account-media --apply')
    ->everyFifteenMinutes()->withoutOverlapping(60)->runInBackground();

Schedule::command('work-orders:deliver')
    ->everyMinute()->when(fn () => config('work_orders.enabled'))->withoutOverlapping(10)->runInBackground();

Schedule::command('aliexpress:match-orders')->everyMinute()->withoutOverlapping(10)->runInBackground();
Schedule::command('aliexpress:sync-procurement-orders')->everyMinute()->runInBackground();
Schedule::command('aliexpress:push-queued-shopify-tracking')->everyMinute()->withoutOverlapping(40)->runInBackground();

Schedule::command('finance-sync:publish')
    ->everyMinute()
    ->when(fn () => config('finance_sync.enabled'))
    ->withoutOverlapping(10)
    ->runInBackground();

Schedule::command('dingtalk:directory-sync')->everyMinute()->withoutOverlapping(10);

Schedule::command('operation-tasks:uploads:purge --limit=200')
    ->hourly()
    ->withoutOverlapping(10)
    ->runInBackground();

Schedule::command('logistics:tracking:process --limit=80')
    ->everyThirtySeconds()
    ->withoutOverlapping(10)
    ->runInBackground();

Schedule::command('logistics:tongtu-skus:refresh --limit=200')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground();

Schedule::command('logistics:tongtu-orders:sync')
    ->everyMinute()
    ->withoutOverlapping(120)
    ->runInBackground();

Artisan::command('logistics:tongtu-orders:sync {--date=}', function (TongtuOrderSnapshotService $snapshots): int {
    $date = $this->option('date');
    if ($date !== null && validator(['date' => $date], [
        'date' => ['date_format:Y-m-d', 'before_or_equal:'.now('Asia/Shanghai')->toDateString()],
    ])->fails()) {
        $this->error('请输入有效的同步日期（YYYY-MM-DD）。');

        return 1;
    }

    $exitCode = 0;
    $batchSize = $date === null ? 5 : 1;
    for ($index = 0; $index < $batchSize; $index++) {
        try {
            $day = $snapshots->syncNextDay($date);
        } catch (\RuntimeException) {
            $this->error('通途订单同步未完成，该日期将延后重试。');
            $exitCode = 1;

            continue;
        }

        if ($day === null) {
            break;
        }
        $this->info("通途订单已同步 {$day}。");
    }

    return $exitCode;
});

Schedule::command('logistics:sku-database:backfill-guide-costs --batch=100')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->runInBackground();

Schedule::command('fashion-logistics:sync-orders --days=60')
    ->everyTenMinutes()
    ->withoutOverlapping(10)
    ->runInBackground();

Schedule::command('uppay:match-disputes')
    ->everyTenMinutes()
    ->withoutOverlapping(30)
    ->runInBackground();

for ($shard = 0; $shard < ShoplineSyncShards::count(); $shard++) {
    Schedule::command('fashion-logistics:sync-shopline-shard '.$shard)
        ->everyMinute()
        ->withoutOverlapping(10)
        ->runInBackground();
}

Schedule::command('fashion-logistics:sync-nbc-orders')
    ->everyTenMinutes()
    ->withoutOverlapping(1440)
    ->runInBackground();

Schedule::command('queue:work fashion_orders --queue=fashion-orders --stop-when-empty --max-jobs=1 --sleep=0')
    ->everyMinute()
    ->runInBackground();

// The existing VPS push endpoint remains available. This pull job is opt-in
// and must be enabled explicitly through LOGISTICS_PAYPAL_RELAY_SYNC_ENABLED.
Schedule::command('logistics:paypal-relay:sync')
    ->everyFifteenMinutes()
    ->when(fn (): bool => (bool) config('logistics.paypal.relay.sync_enabled', false))
    ->withoutOverlapping(120)
    ->runInBackground();

Schedule::command('payment:paypal-balances:refresh')
    ->hourly()
    ->timezone('Asia/Shanghai')
    ->withoutOverlapping(1440)
    ->sendOutputTo(storage_path('logs/payment-paypal-balances-schedule.log'))
    ->runInBackground();

Schedule::command('payment:paypal-risk:refresh-weekly')
    ->mondays()
    ->at('00:10')
    ->timezone('Asia/Shanghai')
    ->withoutOverlapping(30)
    ->runInBackground();

Artisan::command('payment:paypal-risk:refresh-weekly', function (PaymentAccountRiskSnapshotService $snapshots): int {
    $count = $snapshots->refresh();
    $this->info(__('payment.account_risk.risk_snapshot.refreshed', ['count' => $count]));

    return 0;
})->purpose(__('payment.account_risk.risk_snapshot.purpose'));

Artisan::command('payment:paypal-ledger:backfill {--limit=0 : '.__('payment.account_risk.monthly_report.backfill_limit').' }', function (PaymentPayPalLedgerBackfillService $backfill): int {
    $result = $backfill->run(max(0, (int) $this->option('limit')));
    $this->info(__('payment.account_risk.monthly_report.backfill_complete', $result));

    return $result['errors'] > 0 ? 1 : 0;
})->purpose(__('payment.account_risk.monthly_report.backfill_purpose'));

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('logistics:backfill-order-items {--chunk=100 : '.__('logistics.sku_mapping_commands.order_item_backfill_chunk').' }', function (LogisticsOrderItemService $items): int {
    $chunk = max(1, min(1000, (int) $this->option('chunk')));
    $processed = 0;
    $itemRows = 0;

    LogisticsOrder::query()
        ->whereNotNull('shopify_payload')
        ->orderBy('id')
        ->chunkById($chunk, function ($orders) use ($items, &$processed, &$itemRows): void {
            foreach ($orders as $order) {
                $itemRows += $items->backfill($order);
                $processed++;
            }
        });

    $this->info(__('logistics.sku_mapping_commands.order_item_backfill_done', ['orders' => $processed, 'items' => $itemRows]));

    return 0;
})->purpose(__('logistics.sku_mapping_commands.order_item_backfill_purpose'));

Artisan::command('logistics:media-sources:backfill {--order= : Shopify ID、Shopify 单号或通途订单号；留空修复全部订单} {--chunk=200}', function (): int {
    $orderNumber = trim((string) $this->option('order'));
    $chunk = max(1, min(1000, (int) $this->option('chunk')));
    $processed = 0;
    $updated = 0;

    $query = LogisticsOrder::query()->whereNotNull('shopify_payload');
    if ($orderNumber !== '') {
        $query->where(function ($query) use ($orderNumber): void {
            $query->where('shopify_order_id', $orderNumber)
                ->orWhere('shopify_order_number', $orderNumber)
                ->orWhere('tongtu_order_number', $orderNumber);
        });
    }

    $query->orderBy('id')->chunkById($chunk, function ($orders) use (&$processed, &$updated): void {
        foreach ($orders as $order) {
            $payload = $order->getRawOriginal('shopify_payload');
            if (is_string($payload)) $payload = json_decode($payload, true);
            $source = LogisticsOrder::mediaSourceFromTags(is_array($payload) ? ($payload['tags'] ?? []) : []);
            $processed++;
            if ((string) $order->media_source === $source) continue;
            $order->forceFill(['media_source' => $source])->saveQuietly();
            $updated++;
        }
    });

    $this->info("媒体来源重新匹配完成：检查 {$processed} 条，更新 {$updated} 条。");
    return 0;
})->purpose('按 Shopify tags 完整匹配并修复物流订单媒体来源');

Artisan::command('logistics:tongtu-skus:refresh {--limit=200 : '.__('logistics.sku_mapping_commands.refresh_limit').' }', function (TongtuSkuMappingService $mappings): int {
    $count = $mappings->scheduleDueRefreshes((int) $this->option('limit'));
    $this->info(__('logistics.sku_mapping_commands.refresh_queued', ['count' => $count]));

    return 0;
})->purpose(__('logistics.sku_mapping_commands.refresh_purpose'));

Artisan::command('logistics:tongtu-skus:backfill {--limit=100 : '.__('logistics.sku_mapping_commands.backfill_limit').' }', function (TongtuSkuMappingService $mappings): int {
    $count = $mappings->queueHistoricalMappings((int) $this->option('limit'));
    $this->info(__('logistics.sku_mapping_commands.backfill_queued', ['count' => $count]));

    return 0;
})->purpose(__('logistics.sku_mapping_commands.backfill_purpose'));

Artisan::command('logistics:sku-database:backfill-guide-costs {--all : Resync every SKU found in order items} {--limit=0} {--batch=100}', function (OperationReportMetricsService $metrics, SkuDatabaseLookupService $database): int {
    $skus = $this->option('all')
        ? LogisticsOrderItem::query()->eligibleForTongtuMapping()
            ->selectRaw("DISTINCT COALESCE(NULLIF(TRIM(shopify_sku), ''), NULLIF(TRIM(tongtu_sku), ''), NULLIF(TRIM(tongtu_product_code), '')) as sync_sku")
            ->pluck('sync_sku')
        : collect($metrics->missingGuideSkuSummary())->pluck('sku');
    $skus = $skus
        ->map(fn ($sku): string => trim((string) $sku))
        ->reject(fn (string $sku): bool => $sku === '' || $sku === '未填写 SKU')
        ->unique(fn (string $sku): string => mb_strtolower($sku))
        ->values();
    $limit = max(0, (int) $this->option('limit'));
    if ($limit > 0) $skus = $skus->take($limit);
    $batchSize = max(1, min(100, (int) $this->option('batch')));

    if ($skus->isEmpty()) {
        $this->info('当前没有需要回填指导价的 SKU。');
        return 0;
    }

    $this->info('准备回填 '.$skus->count().' 个 SKU，每批 '.$batchSize.' 个。');
    $returned = 0;
    $withGuideCost = 0;
    foreach ($skus->chunk($batchSize) as $index => $chunk) {
        $result = $database->lookup($chunk->all(), true);
        $returned += count($result);
        $withGuideCost += collect($result)->filter(fn (array $row): bool => ($row['guide_cost_cny'] ?? null) !== null && (float) $row['guide_cost_cny'] > 0)->count();
        $this->line('第 '.($index + 1).' 批完成：请求 '.$chunk->count().' 个，接口返回 '.count($result).' 个，有效指导价 '.collect($result)->filter(fn (array $row): bool => ($row['guide_cost_cny'] ?? null) !== null && (float) $row['guide_cost_cny'] > 0)->count().' 个。');
    }

    $remaining = count($metrics->missingGuideSkuSummary());
    $this->info('批量回填完成：接口共返回 '.$returned.' 个 SKU，其中 '.$withGuideCost.' 个有有效指导价；当前仍缺少 '.$remaining.' 个。');

    return 0;
})->purpose('从私有 SKU 数据库批量同步缺失的指导价和重量');

Artisan::command('logistics:tongtu-skus:reset-all {--execute : Actually reset mapping rows and Tongtu SKU jobs}', function (TongtuSkuMappingService $mappings): int {
    if (!$this->option('execute')) {
        $this->warn('Dry run only. No data changed. Re-run with --execute to reset only Tongtu SKU mappings and their queued jobs.');
        return 0;
    }

    $result = $mappings->resetMappingsForRebuild();
    $this->info("Completed. Mapping rows removed: {$result['deleted_mappings']}; queued Tongtu jobs removed: {$result['deleted_jobs']}; SKU mappings queued: {$result['queued_skus']}.");
    return 0;
})->purpose('Safely rebuild Tongtu SKU mapping state without deleting logistics orders or order items');
