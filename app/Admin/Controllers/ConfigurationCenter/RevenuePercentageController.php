<?php

namespace App\Admin\Controllers\ConfigurationCenter;

use App\Http\Controllers\Controller;
use App\Models\AssistantDomainStore;
use App\Portals\Fashion\OperationProjectCatalog;
use App\Services\SystemSettingService;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;

class RevenuePercentageController extends Controller
{
    public function __construct(private readonly SystemSettingService $settings)
    {
    }

    public function index(Content $content): Content
    {
        return $content
            ->title(__('configuration.menu.configuration_center'))
            ->description('设置ROI比例')
            ->body(view('admin.configuration.revenue-percentages', [
                'profitRois' => $this->settings->reportProfitRois(),
                'regions' => AssistantDomainStore::regionLabels(),
                'exchangeRate' => $this->settings->summaryExchangeRate(),
                'projects' => array_keys(OperationProjectCatalog::all()),
                'changes' => $this->settings->recentProfitRoiChanges(),
                'saveUrl' => admin_url('configuration/revenue-percentages'),
            ]));
    }

    public function save(Request $request)
    {
        $projects = implode(',', array_keys(OperationProjectCatalog::all()));
        $regions = implode(',', AssistantDomainStore::REGION_CODES);
        $data = $request->validate([
            'rois' => ['required', 'array:'.$projects, 'required_array_keys:'.$projects],
            'rois.*' => ['required', 'array:'.$regions, 'required_array_keys:'.$regions],
            'rois.*.*' => ['nullable', 'numeric', 'min:0.0001', 'decimal:0,4'],
        ], ['rois.*.*.*' => '毛利 ROI 必须大于 0，最多保留四位小数。']);

        $this->settings->saveReportProfitRois($data['rois'], Admin::user(), $request->ip(), $request->userAgent());
        admin_success('保存成功', '毛利 ROI 已更新。');

        return redirect(admin_url('configuration/revenue-percentages'));
    }
}
