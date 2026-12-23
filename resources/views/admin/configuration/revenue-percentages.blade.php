<div class="erp-config-workspace basic-settings row">
    <div class="col-md-7 erp-config-primary">
        <form id="revenue-percentages" method="POST" action="{{ $saveUrl }}" class="box box-primary erp-config-card">
            @csrf
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-percent"></i> 毛利计算 · 营业额比例</h3>
                <p class="erp-config-card__intro">按运营所属部门的地区和项目设置。填写 60 表示营业额乘以 60%，留空使用默认值 {{ \App\Portals\Fashion\OperationProjectCatalog::DEFAULT_REVENUE_PERCENTAGE }}%。</p>
            </div>
            <div class="box-body">
                @if($errors->has('percentages') || $errors->has('percentages.*'))
                    <div class="alert alert-danger">请检查各地区的比例，填写 0 至 100 的数字，最多保留两位小数。</div>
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
                                    <td @class(['has-error' => $errors->has("percentages.$project.$region")])>
                                        <div class="input-group input-group-sm">
                                            <input class="form-control" type="number" step="0.01" min="0" max="100"
                                                aria-label="{{ $label }}{{ \App\Portals\Fashion\OperationProjectCatalog::shortName($project) }}营业额比例"
                                                name="percentages[{{ $project }}][{{ $region }}]"
                                                placeholder="{{ \App\Portals\Fashion\OperationProjectCatalog::DEFAULT_REVENUE_PERCENTAGE }}"
                                                value="{{ old("percentages.$project.$region", $revenuePercentages[$project][$region] ?? '') }}">
                                            <span class="input-group-addon">%</span>
                                        </div>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="setting-help">保存后重新查询即生效，历史报表也会按新比例计算毛利。营业额、ROI、汇率和各项费用保持不变。</div>
            </div>
            <div class="box-footer">
                <button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> 保存营业额比例</button>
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
                                            {{ $regions[$region] ?? $region }} {{ $value }}%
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
