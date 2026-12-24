<?php

namespace App\Portals\Assistant;

use App\Models\AssistantDomainStore;
use App\Models\FashionLogisticsOrder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;

class AssistantFashionStoreAnalyticsService
{
    public function __construct(private readonly AssistantFashionOperationAnalyticsService $operations) {}

    /** @return Builder<FashionLogisticsOrder> */
    public function paidOrders(): Builder
    {
        return FashionLogisticsOrder::query()
            ->whereNotNull('paid_at_utc')
            ->where(function (Builder $paid): void {
                $paid->whereNotIn(DB::raw('LOWER(TRIM(source_platform))'), ['nbc', 'shopyy'])
                    ->orWhere('payment_status', '230');
            });
    }

    /**
     * @param Builder<AssistantDomainStore> $stores Authorized, filtered stores before assignment filtering.
     * @param list<array{date:string,to:string}>|null $dates
     * @return Builder<AssistantDomainStore>
     */
    public function rows(Builder $stores, array $filters, ?array $dates = null): Builder
    {
        return $this->operations->rows($this->paidOrders(), $stores, $filters, $dates);
    }

    /** Each cutoff is the next local midnight in UTC. */
    public static function groupByPaymentDay(Query $metrics, string $column, array $dates): void
    {
        $cases = str_repeat("WHEN {$column} < ? THEN ? ", count($dates));
        $bindings = [];
        foreach ($dates as $day) {
            $bindings[] = $day['to'];
            $bindings[] = $day['date'];
        }
        $metrics->selectRaw("CASE {$cases}END AS report_date", $bindings)->groupBy('report_date');
    }

    /** @return array{from:string, to:string, original_from:string, original_to:?string}|null */
    public function ownershipPeriod(AssistantDomainStore $row, array $filters, ?string $date = null): ?array
    {
        if (!$row->ownership_from) {
            return null;
        }

        $zone = $filters['timezone'];
        $originalFrom = CarbonImmutable::parse($row->ownership_from, 'UTC')->setTimezone($zone);
        $originalUntil = $row->ownership_until
            ? CarbonImmutable::parse($row->ownership_until, 'UTC')->setTimezone($zone)
            : null;
        $from = CarbonImmutable::parse($date ?? $filters['from_date'], $zone)->startOfDay()->max($originalFrom);
        $until = CarbonImmutable::parse($date ?? $filters['to_date'], $zone)->startOfDay()->addDay();
        if ($originalUntil) {
            $until = $until->min($originalUntil);
        }

        // Keep the SQL boundary exclusive. Only the displayed final second is inclusive.
        return [
            'from' => $from->setTimezone($zone)->toDateTimeString(),
            'to' => $until->subSecond()->setTimezone($zone)->toDateTimeString(),
            'original_from' => $originalFrom->toDateTimeString(),
            'original_to' => $originalUntil?->subSecond()->toDateTimeString(),
        ];
    }
}
