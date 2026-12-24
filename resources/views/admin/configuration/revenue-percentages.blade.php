<div class="erp-config-workspace basic-settings row">
    <div class="col-md-7 erp-config-primary">
        <form id="profit-rois" method="POST" action="{{ $saveUrl }}" class="box box-primary erp-config-card">
            @csrf
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-line-chart"></i> ROI及店铺手续费</h3>
                <p class="erp-config-card__intro">按运营所属部门的地区和项目设置。留空时使用默认 ROI {{ \App\Portals\Fashion\OperationProjectCatalog::DEFAULT_PROFIT_ROI }}。</p>
                <p>毛利（人民币）＝（营业额 ÷ 配置 ROI − 实际广告费 − 店铺手续费）× {{ $exchangeRate }} − 杂费（人民币）。ROI 和店铺手续费比例使用当前保存的配置，汇率取自助理系统的「全项目汇总」。</p>
            </div>
            <div class="box-body">
                @if($errors->has('rois') || $errors->has('rois.*'))
                    <div class="alert alert-danger">请填写大于 0 的 ROI，最多保留四位小数。</div>
                @endif
                <div class="table-responsive">
                    <table class="table table-bordered" style="min-width:540px;margin-bottom:8px">
                        <thead><tr style="background:#f3f8fc">
                            <th scope="col">地区</th>
                            @foreach($projects as $project)
                                <th scope="col">{{ \App\Portals\Fashion\OperationProjectCatalog::shortName($project) }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                        @foreach($regions as $region => $label)
                            <tr>
                                <th scope="row" style="vertical-align:middle;white-space:nowrap">{{ $label }}</th>
                                @foreach($projects as $project)
                                    <td @class(['has-error' => $errors->has("rois.$project.$region")])>
                                        <div class="input-group input-group-sm">
                                            <input class="form-control" type="number" step="0.0001" min="0.0001"
                                                aria-label="{{ $label }}{{ \App\Portals\Fashion\OperationProjectCatalog::shortName($project) }}毛利 ROI"
                                                name="rois[{{ $project }}][{{ $region }}]"
                                                placeholder="{{ \App\Portals\Fashion\OperationProjectCatalog::DEFAULT_PROFIT_ROI }}"
                                                value="{{ old("rois.$project.$region", $profitRois[$project][$region] ?? '') }}">
                                            <span class="input-group-addon">ROI</span>
                                        </div>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="setting-help">保存后重新查询即生效，历史报表也会按新配置计算毛利。报表中的实际投放 ROI 保持不变。</div>
                <hr>
                <h4><i class="fa fa-shopping-bag"></i> 设置店铺手续费比例</h4>
                <p class="text-muted">按运营所属部门的地区和项目设置，单位为百分比。留空时默认按 1% 计算，可填写 0 表示免收。</p>
                <div class="table-responsive">
                    <table class="table table-bordered" style="min-width:540px;margin-bottom:8px">
                        <thead><tr style="background:#f3f8fc"><th scope="col">地区</th>@foreach($projects as $project)<th scope="col">{{ \App\Portals\Fashion\OperationProjectCatalog::shortName($project) }}</th>@endforeach</tr></thead>
                        <tbody>
                        @foreach($regions as $region => $label)
                            <tr><th scope="row" style="vertical-align:middle;white-space:nowrap">{{ $label }}</th>
                                @foreach($projects as $project)
                                    <td @class(['has-error' => $errors->has("store_fees.$project.$region")])><div class="input-group input-group-sm"><input class="form-control" type="number" step="0.01" min="0" max="100" aria-label="{{ $label }}{{ \App\Portals\Fashion\OperationProjectCatalog::shortName($project) }}店铺手续费比例" name="store_fees[{{ $project }}][{{ $region }}]" placeholder="1.00" value="{{ old("store_fees.$project.$region", isset($storeFeeRates[$project][$region]) ? number_format((float) $storeFeeRates[$project][$region] * 100, 4, '.', '') : '') }}"><span class="input-group-addon">%</span></div></td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="box-footer">
                <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> 保存 ROI 和店铺手续费</button>
            </div>
        </form>
    </div>

    <div class="col-md-5 erp-config-secondary">
        <div class="box box-default erp-config-card erp-config-audit">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-history"></i> {{ __('configuration.basic.changes.title') }}</h3>
            </div>
            <div class="box-body table-responsive">
                <table class="table table-hover change-table">
                    <thead>
                    <tr>
                        <th>{{ __('configuration.basic.changes.time') }}</th>
                        <th>{{ __('configuration.basic.changes.operator') }}</th>
                        <th>{{ __('configuration.basic.changes.new_value') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($changes as $change)
                        <tr>
                            <td style="white-space:nowrap;">{{ optional($change->created_at)->format('m-d H:i') }}</td>
                            <td>{{ $change->admin_username ?: __('configuration.basic.changes.empty_value') }}</td>
                            <td>
                                @forelse((json_decode($change->new_value, true) ?: []) as $code => $values)
                                    <div>{{ \App\Portals\Fashion\OperationProjectCatalog::shortName($code) }}
                                        @foreach($values as $region => $value)
                                            {{ $regions[$region] ?? $region }} {{ $change->key === \App\Services\SystemSettingService::REPORT_STORE_FEE_RATES ? number_format((float) $value * 100, 2).'%' : $value }}
                                        @endforeach
                                    </div>
                                @empty
                                    使用默认比例
                                @endforelse
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-muted">{{ __('configuration.basic.changes.empty') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

