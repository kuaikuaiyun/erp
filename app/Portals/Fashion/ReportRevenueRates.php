<?php

namespace App\Portals\Fashion;

use App\Models\AssistantDomainStore;
use App\Portals\Assistant\AssistantStoreTeamService;
use App\Services\SystemSettingService;

final class ReportRevenueRates
{
    private ?array $departmentRegions = null;

    public function __construct(
        private readonly SystemSettingService $settings,
        private readonly AssistantStoreTeamService $teams,
    ) {}

    public function formula(string $code): ?array
    {
        $formula = OperationProjectCatalog::performanceFormula($code);
        if ($formula === null) {
            return null;
        }

        $formula['usd_to_rmb_rate'] = $this->settings->summaryExchangeRate();
        $rois = $this->settings->reportProfitRois()[$code] ?? [];
        $storeFees = $this->settings->reportStoreFeeRates()[$code] ?? [];

        // 部门名称为中文，不能随当前登录用户的界面语言改变匹配结果。
        $labels = __('assistant.domain_stores.regions', [], 'zh-CN');
        foreach (AssistantDomainStore::REGION_CODES as $region) {
            if (is_numeric($rois[$region] ?? null) && $rois[$region] > 0) {
                $formula['department_profit_rois'][$labels[$region]] = (float) $rois[$region];
            }
            if (is_numeric($storeFees[$region] ?? null) && $storeFees[$region] >= 0) {
                $formula['department_store_fee_rates'][$labels[$region]] = (float) $storeFees[$region];
            }
        }
        if ($this->departmentRegions === null) {
            $regions = $this->teams->regions();
            $this->departmentRegions = $this->teams->legacyDepartmentMappings()
                ->map(fn ($team) => $labels[$regions->get($team)] ?? null)->filter()->all();
        }
        $formula['department_regions'] = $this->departmentRegions;

        return $formula;
    }
}
