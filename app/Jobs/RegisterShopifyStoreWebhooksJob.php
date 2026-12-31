<?php

namespace App\Jobs;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\LogisticsShopifySyncTask;
use App\Portals\Logistics\ShopifyOrderSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use Throwable;

class RegisterShopifyStoreWebhooksJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 600;
    public int $tries = 1;

    public function __construct(public readonly int $taskId)
    {
    }

    public function handle(ShopifyOrderSyncService $shopify): void
    {
        $task = LogisticsShopifySyncTask::query()->with('batch')->find($this->taskId);
        if (!$task || $task->isTerminal()) {
            return;
        }

        $batch = $task->batch;
        $actor = $batch?->actor_id ? AdminUser::query()->find($batch->actor_id) : null;
        $store = AssistantDomainStore::query()->find($task->assistant_domain_store_id);
        if (!$batch || !$actor || !$store) {
            $this->finish($task, false, '同步任务缺少店铺或操作人。');

            return;
        }

        try {
            $summary = $shopify->registerStoreWebhooks($store, $actor);
            $this->finish(
                $task,
                (bool) ($summary['webhook_active'] ?? false),
                filled($summary['webhook_error'] ?? null) ? Str::limit((string) $summary['webhook_error'], 1000) : null,
            );
        } catch (Throwable $exception) {
            $this->finish($task, false, Str::limit($exception->getMessage(), 1000));
        }
    }

    public function failed(Throwable $exception): void
    {
        $task = LogisticsShopifySyncTask::query()->with('batch')->find($this->taskId);
        if ($task && !$task->isTerminal()) {
            $this->finish($task, false, Str::limit($exception->getMessage(), 1000));
        }
    }

    private function finish(LogisticsShopifySyncTask $task, bool $active, ?string $error): void
    {
        $task->forceFill([
            'status' => LogisticsShopifySyncTask::STATUS_SUCCESS,
            'webhook_active' => $active,
            'webhook_error' => $error,
            'completed_at' => now(),
        ])->save();
        $task->batch?->refreshProgress();
    }
}
