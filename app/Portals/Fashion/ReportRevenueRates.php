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

        $percentages = $this->settings->reportRevenuePercentages()[$code] ?? [];
        if (! $percentages) {
            return $formula;
        }

        // 部门名称为中文，不能随当前登录用户的界面语言改变匹配结果。
        $labels = __('assistant.domain_stores.regions', [], 'zh-CN');
        foreach (AssistantDomainStore::REGION_CODES as $region) {
            if (isset($percentages[$region])) {
                $formula['department_margin_rates'][$labels[$region]] = $percentages[$region] / 100.0;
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
