<?php

namespace App\Services;

use App\Models\AssistantDomainStore;
use App\Models\FashionAdvertisingReport;
use Illuminate\Support\Facades\DB;
use App\Portals\Fashion\OperationProjectCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class AdvertisingStoreProject
{
    public const SHOPIFY = 'shopify';

    public static function mismatch(AssistantDomainStore $store, string $code): ?string
    {
        $projects = $code === self::SHOPIFY
            ? ['Shopify订阅项目', 'Shopify订阅', 'Shopify订阅运营系统']
            : OperationProjectCatalog::storeProjectNames(OperationProjectCatalog::get($code));
        $actual = trim((string) $store->project);
        if ($actual === '') {
            return "店铺「{$store->domain}」未设置项目，请联系助理补全项目，或选择{$projects[0]}的店铺。";
        }
        foreach ($projects as $project) {
            if (strcasecmp($actual, $project) === 0) return null;
        }

        return "店铺「{$store->domain}」属于{$actual}，请改选{$projects[0]}的店铺。";
    }

    /** Resolve current store projects in one query for the visible reports only. */
    public static function reviewDetails(iterable $reports): array
    {
        $ids = $domains = $owners = $rows = [];
        foreach ($reports as $report) {
            $fashion = $report instanceof FashionAdvertisingReport;
            $code = $fashion ? $report->project_code : self::SHOPIFY;
            $owner = (int) ($fashion ? $report->submitter_id : $report->operator_user_id);
            $entries = $fashion ? $report->adSpendEntries : ($report->advertising_rows ?: []);
            foreach ($entries as $entry) {
                $id = (int) data_get($entry, 'assistant_domain_store_id');
                $domain = trim((string) data_get($entry, 'store_domain'));
                $rows[$report->getKey()][] = compact('id', 'domain', 'owner', 'code');
                if ($id) {
                    $ids[$id] = $id;
                } elseif ($owner && $domain !== '') {
                    $owners[$owner] = $owner;
                    $domains[] = mb_strtolower($domain);
                }
            }
        }

        $byId = $byDomain = [];
        if ($ids || $domains) {
            $stores = AssistantDomainStore::query()->whereKey(array_values($ids))
                ->when($domains, fn ($query) => $query->orWhere(fn ($legacy) => $legacy
                    ->whereIn('owner_user_id', $owners)
                    ->whereIn(DB::raw('LOWER(TRIM(domain))'), array_unique($domains))))
                ->get(['id', 'owner_user_id', 'domain', 'project']);
            foreach ($stores as $store) {
                $byId[$store->getKey()] = $store;
                $byDomain[$store->owner_user_id][mb_strtolower(trim((string) $store->domain))][] = $store;
            }
        }

        $details = [];
        foreach ($rows as $reportId => $entries) {
            foreach ($entries as ['id' => $id, 'domain' => $domain, 'owner' => $owner, 'code' => $code]) {
                $store = $byId[$id] ?? null;
                if (!$id && $domain !== '') {
                    $matches = $byDomain[$owner][mb_strtolower($domain)] ?? [];
                    if (count($matches) === 1) $store = $matches[0];
                }
                $project = trim((string) $store?->project);
                $details[$reportId][] = [
                    'domain' => $domain !== '' ? $domain : $store?->domain,
                    'project' => $project,
                    'warning' => match (true) {
                        !$id && $domain === '' => null,
                        !$store => '店铺待核对',
                        $project === '' => '未设置项目',
                        self::mismatch($store, $code) !== null => '项目不一致',
                        default => null,
                    },
                ];
            }
        }
        return $details;
    }

    private static function owned(int $operatorId): Builder
    {
        return AssistantDomainStore::query()->where('owner_user_id', $operatorId)
            ->whereRaw("TRIM(domain) <> ''");
    }

    public static function options(int $operatorId, string $code): Collection
    {
        return self::owned($operatorId)->orderBy('domain')->get(['id', 'domain', 'shop_name', 'project'])
            ->map(static fn ($store) => [
                'id' => $store->getKey(), 'domain' => $store->domain, 'shop_name' => $store->shop_name,
                'project' => trim((string) $store->project),
                'project_error' => self::mismatch($store, $code),
            ]);
    }

    /** Validate the entire submission before writing files, store bindings or spend records. */
    public static function validateRows(array $rows, int $operatorId, string $code, string $group, ?Collection $previous = null): array
    {
        $query = self::owned($operatorId);
        if ($previous === null) {
            $query->whereKey(array_column($rows, 'assistant_domain_store_id'));
        }
        $stores = $query->get(['id', 'domain', 'project'])->keyBy('id');
        $errors = [];
        $position = 0;
        foreach ($rows as $index => $row) {
            ++$position;
            $old = $previous?->get($group === 'entries' ? $row['id'] : $index);
            $id = $row['assistant_domain_store_id'] ?? data_get($old, 'assistant_domain_store_id');
            $domain = trim((string) data_get($old, 'store_domain'));
            // Historical imports with no store may still be edited without inventing a binding.
            if ($old !== null && $id === null && $domain === '') {
                $rows[$index]['assistant_domain_store_id'] = null;
                $rows[$index]['store_domain'] = null;
                continue;
            }
            $store = $stores->get($id);
            if (!$id && $previous !== null && $domain !== '') {
                $matches = $stores->filter(fn ($item) => strcasecmp(trim($item->domain), $domain) === 0);
                if ($matches->count() === 1) $store = $matches->first();
            }
            $error = $store ? self::mismatch($store, $code) : '请选择该运营已绑定的有效店铺域名。';
            if ($error) {
                $errors["{$group}.{$index}.assistant_domain_store_id"] = "第 {$position} 条广告费：".$error;
                continue;
            }
            $rows[$index]['assistant_domain_store_id'] = $store->getKey();
            $rows[$index]['store_domain'] = $store->domain;
        }
        if ($errors) throw ValidationException::withMessages($errors);

        return $rows;
    }
}
