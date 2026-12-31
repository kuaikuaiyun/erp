@extends('portal.layout')
@section('page_title', '全项目汇总')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/report-calculations.css') }}?v=20261218-6">
<style>
.dept-report{color:#183952;font-variant-numeric:tabular-nums}
.dept-report .ds-box{margin-bottom:16px;background:white;border:1px solid #dae6ef;border-radius:10px;box-shadow:0 3px 12px #20476608}
.dept-report form{display:flex;gap:14px;align-items:end;flex-wrap:wrap;padding:16px}
.dept-report label{display:block;font-size:13px;margin:0}
.dept-report .form-control{margin-top:6px;font-weight:400;border-radius:5px}
.ds-departments,.ds-operators,.ds-projects{width:220px;max-width:100%;min-width:0;margin:0}
.ds-departments select[hidden],.ds-projects select[hidden],.ds-operators select[hidden]{display:none}
.ds-departments details{position:relative;margin-top:6px;font-weight:400}
.ds-departments summary{cursor:pointer;list-style:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;border:1px solid #ccdbe8;border-radius:5px;padding:6px 28px 6px 12px;line-height:20px}
.ds-departments summary:after{content:'⌄';position:absolute;right:10px;color:#6082a0}
.ds-departments .flt-picker-panel{position:absolute;z-index:1050;top:100%;left:0;width:max(100%,250px);background:white;padding:10px;border:1px solid #dae6ef;border-radius:6px;box-shadow:0 6px 18px #20476624}
.ds-departments input[type=search]{width:100%;padding:6px;border:1px solid #ccdbe8;border-radius:4px}
.ds-departments .flt-picker-options{max-height:min(30vh,280px);overflow:auto;margin:6px 0}
.ds-departments .flt-picker-options label{display:flex;align-items:center;gap:7px;font-weight:400;padding:7px;cursor:pointer}
.ds-departments .flt-picker-options label:hover,.ds-departments label:has(input:checked){background:#edf7ff}
.ds-departments .flt-picker-actions{display:flex;justify-content:space-between}
.ds-departments button{background:white;border:0;color:#1974a8;padding:6px}
.dept-report .ds-note{margin:10px 0 14px;color:#506c82;line-height:1.7}
#report-calculation-tip{box-sizing:border-box}
.dept-report .ds-rate{background:#f2f9ff;border-left:4px solid #2185bf;display:flex;align-items:center;gap:12px 24px;flex-wrap:wrap;padding:14px 16px}
.dept-report .ds-rate h2{font-size:16px;font-weight:600;margin:0 0 6px;color:#145d8c}
.dept-report .ds-rate p{margin:0;line-height:1.6;color:#47647a}
.dept-report .ds-rate form,.dept-report .ds-rate label{display:flex;gap:8px;align-items:center;padding:0;flex-wrap:wrap}
.dept-report .ds-rate input.form-control{width:112px;margin:0}
.dept-report .ds-rate [role=alert]{flex-basis:100%}
.ds-table-wrap{overflow:auto;border-radius:10px}
.ds-table{width:100%;font-size:13px;white-space:nowrap}
.ds-table caption{padding:13px 16px;background:#cee4f5;color:#153851;font-weight:bold;font-size:16px}
.ds-table td,.ds-table th{padding:11px 10px;text-align:right;border:1px solid #dce7ef}
.ds-table th{background:#edf5fb;font-weight:600}
.ds-table th[data-formula]{padding:0}
.ds-formula{display:flex;align-items:center;justify-content:flex-end;gap:4px;width:100%;padding:11px 8px;border:0;background:none;font:inherit;color:inherit;white-space:nowrap;cursor:pointer}
.ds-formula:after{content:'i';display:inline-grid;place-items:center;width:14px;height:14px;border:1px solid currentColor;border-radius:50%;font:bold 10px Arial;color:#2577a8}
.ds-formula:hover,.ds-formula:focus-visible,.ds-formula[aria-describedby]{color:#056395;background:#d9ecfb}
.ds-table td .ds-formula{display:none}
.ds-table tr>:nth-child(-n+4){text-align:left}
.ds-table tbody tr:nth-child(even){background:#f8fbfd}
.ds-table tbody tr:hover{background:#eff8ff}
.ds-table tfoot,.ds-grand{background:#ddf1db;font-weight:bold;color:#194e39}
.ds-table .ds-loss{color:#bb3636}
.ds-grand{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:16px;border-radius:9px;flex-wrap:wrap}
.ds-grand strong{font-size:22px}
@media(max-width:900px){
.dept-report form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.dept-report .form-control{min-width:0;width:100%}
}
@media(max-width:900px) and (pointer:fine){
.ds-table,.ds-table caption,.ds-table tbody,.ds-table tfoot{display:block}
.ds-table thead{display:none}
.ds-table tr{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));padding:8px;border-bottom:1px solid #dce7ef}
.ds-table tr td{border:none;text-align:left;padding:5px;white-space:normal;overflow-wrap:anywhere}
.ds-table td:before{display:block;content:attr(data-label);font-size:11px;color:#587389;font-weight:400}
.ds-table td.ds-has-formula:before{display:none}
.ds-table td .ds-formula{display:flex;justify-content:flex-start;font-size:12px;color:#28577b;padding:5px 0;min-height:32px}
.ds-table td .ds-formula:before{content:attr(data-label)}
.ds-table tfoot td:nth-child(n+2):nth-child(-n+4){display:none}
.ds-table tfoot td:first-child{grid-column:1/-1}
.ds-table tfoot td:first-child:before{display:none}
}
@media(min-width:620px) and (max-width:900px) and (pointer:fine){.ds-table tbody{display:grid;grid-template-columns:1fr 1fr}.ds-table tfoot tr{grid-template-columns:repeat(4,1fr)}}
</style>
@endpush
@include('portals.partials.report-responsive')
@section('content')
<section class="content-header"><h1>全项目汇总 <small>按运营部门统计 · 含 Shopify 订阅项目</small></h1></section>
<section class="content dept-report">
    <form class="ds-box" method="get" action="{{ route($reportRoute) }}">
        <label>开始日期<input class="form-control" type="date" name="date_from" value="{{ $filters['date_from'] }}" required></label>
        <label>结束日期<input class="form-control" type="date" name="date_to" value="{{ $filters['date_to'] }}" required></label>
        <label>统计时区<select class="form-control" name="timezone">
            @foreach($timezoneOptions as $key => $label)
                <option value="{{ $key }}" @selected($filters['timezone']===$key)>{{ $label }}</option>
            @endforeach
        </select></label>
        <label>毛利单位<select class="form-control" name="currency">
            <option value="rmb" @selected(($filters['currency'] ?? 'usd') === 'rmb')>人民币（RMB）</option>
            <option value="usd" @selected(($filters['currency'] ?? 'usd') === 'usd')>美元（USD）</option>
        </select></label>
        <label>数据模式<select class="form-control" name="display_mode">
            <option value="department" @selected(($filters['display_mode'] ?? 'department') === 'department')>部门汇总</option>
            <option value="timezone_roi" @selected(($filters['display_mode'] ?? 'department') === 'timezone_roi')>账号时区 ROI 模式</option>
        </select></label>
        <div class="form-group ds-projects"><label for="ds-project">项目（多选）</label><select class="form-control" id="ds-project" name="project_codes[]" multiple data-filter-multiselect
                data-placeholder="全部项目" data-search-placeholder="搜索项目" data-selected-text="已选 :count 个项目">
            @foreach($projectOptions as $code => $name)
                <option value="{{ $code }}" @selected(in_array($code, $selectedProjects ?? [], true))>{{ $name }}</option>
            @endforeach
        </select></div>
        <div class="form-group ds-departments">
            <label for="ds-department">运营部门（多选）</label>
            <select class="form-control" id="ds-department" name="department_ids[]" multiple data-filter-multiselect
                    data-placeholder="全部可见部门" data-search-placeholder="搜索运营部门" data-selected-text="已选 :count 个部门">
            @foreach(array_diff($filters['department_ids'], $departments->pluck('id')->all()) as $id)
                <option value="{{ $id }}" selected>所选部门不在当前范围</option>
            @endforeach
            @foreach($departments as $dept)
                <option value="{{ $dept['id'] }}" @selected(in_array($dept['id'], $filters['department_ids']))>{{ $dept['name'] }}</option>
            @endforeach
            </select>
        </div>
        <div class="form-group ds-operators"><label for="ds-operator">运营人员（多选）</label><select class="form-control" id="ds-operator" name="operator_names[]" multiple data-filter-multiselect
                data-placeholder="全部运营人员" data-search-placeholder="搜索运营人员" data-selected-text="已选 :count 个人员">
            @foreach($operatorFilterOptions ?? [] as $operator)
                <option value="{{ $operator['name'] }}" data-department-id="{{ $operator['department_id'] }}" @selected(in_array($operator['name'], $filters['operator_names'] ?? [], true))>{{ $operator['name'] }}</option>
            @endforeach
        </select></div>
        <button class="btn btn-primary">查询</button>
        <a class="btn btn-default" href="{{ route($reportRoute) }}">重置</a>
        @if($sections->isNotEmpty())
            <button type="button" class="btn btn-default" id="ds-download"><i class="fa fa-download"></i> 下载图片</button>
        @endif
    </form>
    @if($portal->code === 'zhuli')
        @if(session('summary_rate_saved'))
            <div class="alert alert-success" role="status">{{ session('summary_rate_saved') }}</div>
        @endif
        <section class="ds-box ds-rate" aria-labelledby="ds-rate-title">
            <div>
                <h2 id="ds-rate-title"><i class="fa fa-exchange" aria-hidden="true"></i> 全项目汇总汇率设置</h2>
                <p id="ds-rate-help">在此输入汇率，点击「保存汇率」后对所有用户生效。四个项目的业绩报表和全项目汇总共用此毛利汇率，重新查询历史报表也会按新汇率计算毛利。</p>
            </div>
            <form action="{{ route('assistant.department-summary.exchange-rate') }}" method="post">
                @csrf
                <label>1 美元 =
                    <input class="form-control" type="number" name="summary_exchange_rate" aria-describedby="ds-rate-help" min="0.0001" max="9999.9999" step="0.0001" required value="{{ old('summary_exchange_rate', $filters['exchange_rate']) }}"> 人民币
                </label>
                <button type="submit" class="btn btn-primary"><i class="fa fa-save" aria-hidden="true"></i> 保存汇率</button>
                @error('summary_exchange_rate')<span class="text-danger" role="alert">{{ $message }}</span>@enderror
            </form>
        </section>
    @endif
    @if($sections->isNotEmpty())
        <p class="ds-note">点击带 ⓘ 的指标标题查看计算公式，电脑上也可将鼠标悬停在标题上。</p>
    @endif
    @include('portals.assistant.fashion-operation-reports.department-tables')
</section>
@endsection
@push('scripts')
<script src="{{ asset('js/assistant-filter-multiselect.js') }}?v=20261124-1"></script>
<script>
(() => {
    const form = document.querySelector('.dept-report form[method="get"]');
    const project = form.querySelector('#ds-project');
    const department = form.querySelector('#ds-department');
    const operator = form.querySelector('#ds-operator');
    window.ErpAssistantFilterMultiselect.initialize(form, {
        dynamic: true,
        renderOption(select, option, label) {
            label.querySelector('input').removeAttribute('name');
            return label;
        }
    });
    const groups = @json($departmentsByProject);
    const all = [...new Map(Object.values(groups).flat().map(item => [item.id, item])).values()];
    const operators = @json(($operatorFilterOptions ?? collect())->values());
    const selectedValues = select => new Set(Array.from(select.selectedOptions, option => option.value));
    function updateDepartments() {
        const previous = selectedValues(department);
        const selectedProjects = Array.from(project.selectedOptions, option => option.value);
        const items = selectedProjects.length ? [...new Map(selectedProjects.flatMap(code => groups[code] || []).map(item => [item.id, item])).values()] : all;
        department.replaceChildren(...items.map(item => new Option(item.name, item.id, false, previous.has(String(item.id)))));
        form.querySelector('.assistant-filter-multiselect-search').value = '';
        department.dispatchEvent(new Event('change', {bubbles: true}));
        updateOperators();
    }
    function updateOperators() {
        if (!operator) return;
        const previous = selectedValues(operator);
        const selectedDepartments = selectedValues(department);
        const visible = selectedDepartments.size
            ? operators.filter(item => (item.department_ids || [item.department_id]).some(id => selectedDepartments.has(String(id))))
            : operators;
        operator.replaceChildren(...visible.map(item => new Option(item.name, item.name, false, previous.has(item.name))));
        operator.dispatchEvent(new Event('change', {bubbles: true}));
    }
    project.addEventListener('change', updateDepartments);
    department.addEventListener('change', updateOperators);
    window.addEventListener('pageshow', event => {
        if (event.persisted) updateDepartments();
    });
})();
</script>
<script src="{{ asset('js/department-report-formulas.js') }}"></script>
<script src="{{ asset('js/department-report-image.js') }}?v=5"></script>
@endpush
