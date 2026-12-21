<?php

namespace App\Portals\Assistant;

use App\Models\AdminUser;
use App\Models\DailyAccountOpening;
use App\Models\DailyAccountStoreTransfer;
use App\Models\DailyAdvertisingAccountAuthorization;
use App\Models\DailyAdvertisingRecharge;
use App\Models\DailyStoreLaunch;
use App\Models\DailyPurchaseRenewal;
use App\Models\DailyShoplineRenewal;
use Illuminate\Database\Eloquent\Builder;

class AssistantDailySubmissionPendingCountService
{
    public function __construct(private readonly DailyReportDepartmentScopeService $departmentScopes) {}

    /** @return array<string, int> */
    public function forUser(AdminUser $user): array
    {
        $visibleDepartmentIds = $this->departmentScopes->visibleIdsForReview($user);

        $counts = [
            'assistant_daily_advertising_recharges' => $this->count(
                DailyAdvertisingRecharge::query(),
                $visibleDepartmentIds,
                [DailyAdvertisingRecharge::STATUS_PENDING, DailyAdvertisingRecharge::STATUS_PROCESSING],
            ),
            'assistant_daily_account_openings' => $this->count(
                DailyAccountOpening::query(),
                $visibleDepartmentIds,
                [DailyAccountOpening::STATUS_PENDING, DailyAccountOpening::STATUS_PROCESSING],
            ),
            'assistant_daily_store_launches' => $this->count(
                DailyStoreLaunch::query(),
                $visibleDepartmentIds,
                [DailyStoreLaunch::STATUS_PENDING, DailyStoreLaunch::STATUS_PROCESSING],
            ),
            'assistant_daily_ad_account_authorizations' => $this->count(
                DailyAdvertisingAccountAuthorization::query(),
                $visibleDepartmentIds,
                [DailyAdvertisingAccountAuthorization::STATUS_PENDING, DailyAdvertisingAccountAuthorization::STATUS_PROCESSING],
            ),
            'assistant_daily_account_store_transfers' => $this->count(
                DailyAccountStoreTransfer::query(),
                $visibleDepartmentIds,
                [DailyAccountStoreTransfer::STATUS_PENDING, DailyAccountStoreTransfer::STATUS_PROCESSING],
            ),
            'assistant_daily_purchase_renewals' => $this->count(
                DailyPurchaseRenewal::query(),
                $visibleDepartmentIds,
                [DailyPurchaseRenewal::STATUS_PENDING, DailyPurchaseRenewal::STATUS_PROCESSING],
            ),
            'assistant_daily_shopline_renewals' => $this->count(
                DailyShoplineRenewal::query(),
                $visibleDepartmentIds,
                [DailyShoplineRenewal::STATUS_PENDING, DailyShoplineRenewal::STATUS_PROCESSING],
            ),
        ];

        return ['assistant_daily_submissions' => array_sum($counts), ...$counts];
    }

    /** @param list<int>|null $visibleDepartmentIds */
    private function count(Builder $query, ?array $visibleDepartmentIds, array $statuses = ['pending']): int
    {
        $query->whereIn('status', $statuses);

        if ($visibleDepartmentIds !== null) {
            $visibleDepartmentIds === []
                ? $query->whereRaw('1 = 0')
                : $query->whereIn('operation_department_id', $visibleDepartmentIds);
        }

        return $query->count();
    }
}
