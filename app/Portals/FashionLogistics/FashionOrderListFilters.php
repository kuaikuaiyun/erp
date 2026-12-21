<?php

namespace App\Portals\FashionLogistics;

use App\Models\AssistantDomainStore;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

final class FashionOrderListFilters
{
    public const DEFAULT_TIMEZONE = '+08:00';

    public const UNSET_REGION = 'unset';

    public static function timezones(): array
    {
        return array_map(
            static fn (int $offset): string => sprintf('%+03d:00', $offset),
            range(-12, 14),
        );
    }

    public static function rules(): array
    {
        return [
            'region' => ['nullable', 'string', Rule::in([...AssistantDomainStore::REGION_CODES, self::UNSET_REGION])],
            'timezone' => ['nullable', 'string', Rule::in(self::timezones())],
        ];
    }

    public static function apply(Builder $orders, array $filters): void
    {
        $region = $filters['region'] ?? '';
        if ($region !== '') {
            $orders->whereHas('store', static function (Builder $stores) use ($region): void {
                if ($region === self::UNSET_REGION) {
                    $stores->where(static fn (Builder $store) => $store->whereNull('region')->orWhere('region', ''));

                    return;
                }

                $stores->where('region', $region);
            });
        }

        // The normalized payment column stores Beijing wall-clock time.
        $timezone = $filters['timezone'] ?? self::DEFAULT_TIMEZONE;
        if ($dateFrom = $filters['date_from'] ?? null) {
            $start = CarbonImmutable::parse($dateFrom.' 00:00:00', $timezone)->setTimezone('Asia/Shanghai');
            $orders->where('paid_at_utc', '>=', $start->toDateTimeString());
        }
        if ($dateTo = $filters['date_to'] ?? null) {
            $end = CarbonImmutable::parse($dateTo.' 00:00:00', $timezone)->addDay()->setTimezone('Asia/Shanghai');
            $orders->where('paid_at_utc', '<', $end->toDateTimeString());
        }
    }
}
