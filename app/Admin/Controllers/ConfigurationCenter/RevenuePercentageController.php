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
            ->description('营业额比例设置')
            ->body(view('admin.configuration.revenue-percentages', [
                'revenuePercentages' => $this->settings->reportRevenuePercentages(),
                'regions' => AssistantDomainStore::regionLabels(),
                'projects' => array_keys(OperationProjectCatalog::all()),
                'changes' => $this->settings->recentRevenuePercentageChanges(),
                'saveUrl' => admin_url('configuration/revenue-percentages'),
            ]));
    }

    public function save(Request $request)
    {
        $projects = implode(',', array_keys(OperationProjectCatalog::all()));
        $regions = implode(',', AssistantDomainStore::REGION_CODES);
        $data = $request->validate([
            'percentages' => ['required', 'array:'.$projects, 'required_array_keys:'.$projects],
            'percentages.*' => ['required', 'array:'.$regions, 'required_array_keys:'.$regions],
            'percentages.*.*' => ['nullable', 'numeric', 'between:0,100', 'decimal:0,2'],
        ], ['percentages.*.*.*' => '营业额比例应为 0 到 100 之间的数字，最多保留两位小数。']);

        $this->settings->saveReportRevenuePercentages($data['percentages'], Admin::user(), $request->ip(), $request->userAgent());
        admin_success('保存成功', '毛利计算使用的营业额比例已更新。');

        return redirect(admin_url('configuration/revenue-percentages'));
    }
}
