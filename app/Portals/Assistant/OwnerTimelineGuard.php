<?php

namespace App\Portals\Assistant;

use App\Models\AssistantDomainStore as Store;
use App\Models\AssistantDomainStoreOwnerHistory as History;
use App\Models\LogisticsOrder;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** The caller holds the store lock. The same checks run during preview and write. */
final class OwnerTimelineGuard
{
    public static function locked(Store $store): Collection
    {
        return $store->ownerHistories()->orderBy('effective_from')->orderBy('id')->lockForUpdate()->get();
    }

    public static function latest(Collection $rows): ?History
    {
        return $rows->last(static fn (History $row) => !$row->effective_to
            || !$row->effective_from->eq($row->effective_to));
    }

    public static function check(Store $store, Collection $rows): void
    {
        $previous = null;
        foreach ($rows as $row) {
            // An old zero-duration record covers no time. Never reopen it during an append.
            if ($row->effective_to && $row->effective_from->eq($row->effective_to)) {
                continue;
            }
            if ($row->effective_to && $row->effective_from->gt($row->effective_to)) {
                self::reject('conflict');
            }
            if ($previous && (!$previous->effective_to || $previous->effective_to->gt($row->effective_from))) {
                self::reject('history_overlap', [
                    'store' => $store->shop_name ?: $store->id,
                    'first' => self::describe($previous),
                    'second' => self::describe($row),
                ]);
            }
            $previous = $row;
        }

        if ($rows->isNotEmpty() && (!$previous || $previous->effective_to
            || $previous->effective_from->lt($rows->last()->effective_from)
            || $previous->effective_from->isFuture()
            || (int) $previous->owner_user_id !== (int) $store->owner_user_id
            || (int) $previous->operation_department_id !== (int) $store->owner_operation_department_id)) {
            self::reject('conflict');
        }
    }

    public static function checkAppend(Store $store, ?History $last, CarbonInterface $at): void
    {
        // Mirror ensureBaseline without creating a baseline in a preview.
        $boundary = $last?->effective_from ?? Carbon::parse(LogisticsOrder::query()
            ->where('assistant_domain_store_id', $store->id)->min('order_created_at') ?: $store->created_at);
        if ($at->copy()->startOfSecond()->lte($boundary)) {
            throw ValidationException::withMessages(['owner_effective_at' => __('assistant.review.later', [
                'time' => $boundary->copy()->timezone('Asia/Shanghai')->toDateTimeString(),
            ])]);
        }
    }

    private static function describe(History $row): string
    {
        return ($row->owner_name_snapshot ?: __('assistant.domain_stores.form.owner_reserve'))
            .' #'.$row->id.' ('.$row->effective_from->copy()->timezone('Asia/Shanghai')->toDateTimeString().')';
    }

    private static function reject(string $key, array $values = []): never
    {
        throw ValidationException::withMessages(['owner_effective_at' => __('assistant.operations.'.$key, $values)]);
    }
}
