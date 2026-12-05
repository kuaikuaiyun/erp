<?php

namespace App\Portals\Fashion;

use App\Jobs\SyncOperationStoreOrders;
use App\Models\AssistantDomainStore;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class ManualStoreOrderSync
{
    public const TIMEOUT = 21600;

    public function start(AssistantDomainStore $store): array
    {
        $storeId = (int) $store->getKey();
        $id = Str::uuid()->toString();
        $usesShard = $this->platform($store) === 'shopline';
        $state = $this->change($storeId, function (array $current) use ($store, $id, $usesShard): array {
            if ($this->active($current)) {
                return $current;
            }

            if ($reason = $this->unavailableReason($store)) {
                return ['status' => 'failed', 'reason' => $reason];
            }

            return ['status' => 'queued', 'id' => $id, 'shopline_shard' => $usesShard, 'requested_at' => now()->timestamp];
        });

        if (!$usesShard && ($state['id'] ?? null) === $id) {
            try {
                Bus::dispatch(new SyncOperationStoreOrders($storeId, $id));
            } catch (Throwable $error) {
                $state = ['status' => 'failed', 'reason' => 'retry'];
                $this->finish($storeId, $id, $state);
                report($error);
            }
        }

        return $this->presentation($state);
    }

    public function claim(int $storeId, string $id): bool
    {
        $claimed = false;
        $this->change($storeId, function (array $state) use ($id, &$claimed): array {
            if (($state['id'] ?? null) === $id && $state['status'] === 'queued') {
                $claimed = true;
                $state['status'] = 'running';
            }

            return $state;
        });

        return $claimed;
    }

    public function finish(int $storeId, string $id, array $result): void
    {
        $this->change($storeId, fn (array $state): array => ($state['id'] ?? null) === $id && $this->active($state)
            ? $result
            : $state);
    }

    public function status(int $storeId): array
    {
        return $this->presentation(Cache::get($this->key($storeId), ['status' => 'idle']));
    }

    public function statuses(iterable $stores): array
    {
        $keys = [];
        foreach ($stores as $store) {
            $keys[$store->getKey()] = $this->key((int) $store->getKey());
        }

        $cached = Cache::many(array_values($keys));

        return array_map(fn (string $key): array => $this->presentation($cached[$key] ?? ['status' => 'idle']), $keys);
    }

    public function shoplineRequests(iterable $storeIds): array
    {
        $keys = [];
        foreach ($storeIds as $id) {
            $keys[(int) $id] = $this->key((int) $id);
        }
        $cached = Cache::many(array_values($keys));
        $requests = array_map(fn (string $key) => $cached[$key] ?? null, $keys);

        return array_filter($requests, fn (?array $state): bool => ($state['shopline_shard'] ?? false) && $this->active($state));
    }

    public function unavailableReason(AssistantDomainStore $store): ?string
    {
        $platform = $this->platform($store);
        if (! in_array($platform, ['xshoppy', 'shopline', 'nbc', 'shopyy'], true)) {
            return 'unsupported';
        }

        if ($platform !== 'xshoppy' && $store->shop_status !== AssistantDomainStore::SHOP_STATUS_IN_USE) {
            return 'inactive';
        }

        $configured = match ($platform) {
            'xshoppy' => filled($store->xshoppy_api_key) && filled($store->xshoppy_password),
            'shopline' => filled($store->shopline_app_token),
            'shopyy' => filled($store->shopyy_app_token ?: $store->nbc_app_token),
            'nbc' => filled($store->nbc_app_token),
        };

        return $configured ? null : 'credentials';
    }

    public function platform(AssistantDomainStore $store): string
    {
        $platform = strtolower(trim((string) $store->site_builder));

        return $platform === 'xshopy' ? 'xshoppy' : $platform;
    }

    private function active(array $state): bool
    {
        return in_array($state['status'], ['queued', 'running'], true);
    }

    private function presentation(array $state): array
    {
        $status = $state['status'];
        $message = match ($status) {
            'idle' => '',
            'failed' => __('store_management.order_sync.'.$state['reason'], [], 'zh-CN'),
            default => __('store_management.order_sync.'.$status, [
                'created' => $state['created'] ?? 0, 'updated' => $state['updated'] ?? 0,
            ], 'zh-CN'),
        };

        return ['status' => $status, 'active' => $this->active($state), 'message' => $message];
    }

    private function key(int $storeId): string
    {
        return 'fashion:manual-store-order-sync:'.$storeId;
    }

    private function change(int $storeId, callable $change): array
    {
        $key = $this->key($storeId);

        return Cache::lock($key.':state', 15)->block(3, function () use ($key, $change): array {
            $current = Cache::get($key, ['status' => 'idle']);
            $next = $change($current);
            if ($next !== $current) {
                $ttl = $next['status'] === 'running' || ($next['shopline_shard'] ?? false) ? self::TIMEOUT + 300 : 1800;
                Cache::put($key, $next, $ttl);
            }

            return $next;
        });
    }
}
