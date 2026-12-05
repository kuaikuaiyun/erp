<?php

namespace App\Portals\FashionLogistics;

use App\Models\AssistantDomainStore;
use App\Portals\Fashion\ManualStoreOrderSync;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

class ShoplineSyncShards
{
    public const PAUSE_KEY = 'fashion-logistics:shopline-sync-paused';

    private const SLICE_PAGES = 3;

    private const RUN_SECONDS = 45;

    private const STALE_SECONDS = 150;

    public function __construct(
        private readonly ShoplineOrderSyncService $orders,
        private readonly ManualStoreOrderSync $manual,
    ) {}

    public static function count(): int
    {
        return max(1, min(20, (int) config('fashion_logistics.shopline.shards', 3)));
    }

    public function run(int $shard): void
    {
        $lock = Cache::lock($this->heartbeatKey($shard).':worker', 600);
        if (!$lock->get()) {
            return;
        }

        $deadline = microtime(true) + self::RUN_SECONDS;
        $writeHeartbeat = fn (?array $current = null) => Cache::put(
            $this->heartbeatKey($shard), ['timestamp' => now()->timestamp, 'current' => $current], now()->addDay()
        );
        $attempted = [];
        try {
            $writeHeartbeat();
            do {
                $candidates = $this->candidates($this->stores($shard), Cache::has(self::PAUSE_KEY))
                    ->reject(fn (array $task) => isset($attempted[$task['store']->getKey()]))
                    ->take(5);
                foreach ($candidates as $task) {
                    if (microtime(true) >= $deadline) {
                        break 2;
                    }
                    if ($task['request'] === null && Cache::has(self::PAUSE_KEY)) {
                        continue;
                    }
                    $attempted[$task['store']->getKey()] = true;
                    $current = [
                        'id' => (int) $task['store']->getKey(),
                        'handle' => (string) $task['store']->shop_name,
                        'type' => $task['type'],
                        'started_at' => now('Asia/Shanghai')->toDateTimeString(),
                    ];
                    $this->sync($task, function () use ($deadline, $writeHeartbeat, $current): bool {
                        if (microtime(true) >= $deadline) {
                            return false;
                        }
                        $writeHeartbeat($current);

                        return true;
                    });
                    $writeHeartbeat();
                }
            } while ($candidates->isNotEmpty() && microtime(true) < $deadline);
        } finally {
            $writeHeartbeat();
            $lock->release();
        }
    }

    public function snapshot(): array
    {
        $keys = [];
        for ($shard = 0; $shard < self::count(); $shard++) {
            $keys[$shard] = $this->heartbeatKey($shard);
        }
        $heartbeats = Cache::many(array_values($keys));
        $candidates = $this->candidates($this->stores())->keyBy(fn (array $task): int => $task['store']->getKey());
        $counts = $candidates->countBy(fn (array $task): int => $task['store']->getKey() % self::count());
        $paused = Cache::has(self::PAUSE_KEY);
        $now = now('Asia/Shanghai');
        $snapshot = [];

        foreach ($keys as $shard => $key) {
            $heartbeat = $heartbeats[$key] ?? null;
            $stale = $heartbeat === null || $now->timestamp - $heartbeat['timestamp'] >= self::STALE_SECONDS;
            $current = $stale ? null : $heartbeat['current'];
            $snapshot[] = [
                'number' => $shard + 1,
                'status' => match (true) {
                    $current !== null => 'running',
                    $paused => 'paused',
                    $stale => 'stale',
                    default => 'idle',
                },
                'last_heartbeat' => $heartbeat ? $now->copy()->setTimestamp($heartbeat['timestamp'])->toDateTimeString() : null,
                'current' => $current ? [
                    'handle' => $current['handle'], 'type' => $current['type'], 'started_at' => $current['started_at'],
                ] : null,
                'pending' => $counts->get($shard, 0) - (int) ($current !== null && $candidates->has($current['id'])),
            ];
        }

        return $snapshot;
    }

    private function stores(?int $shard = null): Collection
    {
        return AssistantDomainStore::query()
            ->leftJoin('fashion_logistics_sync_states as sync_state', 'sync_state.assistant_domain_store_id', '=', 'assistant_domain_stores.id')
            ->whereRaw("LOWER(TRIM(assistant_domain_stores.site_builder)) = 'shopline'")
            ->when($shard !== null, fn ($query) => $query->whereRaw('assistant_domain_stores.id % ? = ?', [self::count(), $shard]))
            ->get([
                'assistant_domain_stores.id', 'assistant_domain_stores.shop_name', 'assistant_domain_stores.site_builder',
                'assistant_domain_stores.shop_status', 'assistant_domain_stores.shopline_app_token',
                'sync_state.last_started_at as sync_attempted_at', 'sync_state.last_cursor_at as sync_cursor',
                'sync_state.status as order_sync_status',
            ]);
    }

    private function candidates(Collection $stores, bool $paused = false): Collection
    {
        $requests = $this->manual->shoplineRequests($stores->modelKeys());
        $cutoff = now()->subMinutes(max(1, (int) config('fashion_logistics.shopline.interval_minutes', 10)))->toDateTimeString();

        return $stores->map(function (AssistantDomainStore $store) use ($requests, $cutoff, $paused): ?array {
            $request = $requests[$store->getKey()] ?? null;
            if ($request !== null) {
                return ['store' => $store, 'type' => 'manual', 'request' => $request, 'priority' => 0];
            }
            if ($paused || !$this->orders->canSchedule($store)) {
                return null;
            }
            $waiting = $store->order_sync_status !== 'partial'
                && $store->sync_attempted_at !== null && $store->sync_attempted_at > $cutoff;
            if ($waiting) {
                return null;
            }
            $first = $store->sync_cursor === null;

            return ['store' => $store, 'type' => $first ? 'initial' : 'scheduled', 'request' => null, 'priority' => $first ? 1 : 2];
        })->filter()->sortBy([
            ['priority', 'asc'], ['store.sync_attempted_at', 'asc'], ['request.requested_at', 'asc'], ['store.id', 'asc'],
        ])->values();
    }

    private function sync(array $task, Closure $beforePage): void
    {
        $store = $task['store'];
        $id = (int) $store->getKey();
        $request = $task['request'];
        if ($request !== null && $request['status'] === 'queued' && !$this->manual->claim($id, $request['id'])) {
            return;
        }

        try {
            if ($request !== null && ($reason = $this->manual->unavailableReason($store))) {
                $this->manual->finish($id, $request['id'], ['status' => 'failed', 'reason' => $reason]);

                return;
            }
            $result = $this->orders->syncStore(
                $store, allHistory: $request !== null, pageLimit: self::SLICE_PAGES, beforePage: $beforePage
            );
            if ($request !== null && $result['complete']) {
                $this->manual->finish($id, $request['id'], ['status' => 'success', 'created' => $result['created'], 'updated' => $result['updated']]);
            }
        } catch (Throwable $error) {
            if ($request !== null) {
                $reason = match ($error->getMessage()) {
                    ShoplineOrderSyncService::SYNC_ALREADY_RUNNING => 'shopline_busy',
                    '店铺未填写 Shopline 店铺 Handle。' => 'store_address',
                    default => 'retry',
                };
                $this->manual->finish($id, $request['id'], ['status' => 'failed', 'reason' => $reason]);
            }
        }
    }

    private function heartbeatKey(int $shard): string
    {
        return 'fashion-logistics:shopline-shard:'.self::count().':'.$shard;
    }
}
