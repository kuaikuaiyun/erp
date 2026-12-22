@extends('portal.layout')
@section('page_title', '全项目汇总')
@push('styles')
<style>
.dept-report{color:#183952;font-variant-numeric:tabular-nums}
.dept-report .ds-box{margin-bottom:16px;background:white;border:1px solid #dae6ef;border-radius:10px;box-shadow:0 3px 12px #20476608}
.dept-report form{display:flex;gap:14px;align-items:end;flex-wrap:wrap;padding:16px}
.dept-report label{display:block;font-size:13px;margin:0}
.dept-report .form-control{margin-top:6px;font-weight:400;border-radius:5px}
.dept-report .ds-note{margin:10px 0 14px;color:#506c82;line-height:1.7}
.ds-table-wrap{overflow:auto;border-radius:10px}
.ds-table{width:100%;font-size:13px;white-space:nowrap}
.ds-table caption{padding:13px 16px;background:#cee4f5;color:#153851;font-weight:bold;font-size:16px}
.ds-table td,.ds-table th{padding:11px 10px;text-align:right;border:1px solid #dce7ef}
.ds-table th{background:#edf5fb;font-weight:600}
.ds-table th[title]{text-decoration:underline dotted #6796b7;text-underline-offset:4px;cursor:help}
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
.ds-table,.ds-table caption,.ds-table tbody,.ds-table tfoot{display:block}
.ds-table thead{display:none}
.ds-table tr{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));padding:8px;border-bottom:1px solid #dce7ef}
.ds-table tr td{border:none;text-align:left;padding:5px;white-space:normal;overflow-wrap:anywhere}
.ds-table td:before{display:block;content:attr(data-label);font-size:11px;color:#587389;font-weight:400}
.ds-table tfoot td:nth-child(n+2):nth-child(-n+4){display:none}
.ds-table tfoot td:first-child{grid-column:1/-1}
.ds-table tfoot td:first-child:before{display:none}
}
@media(min-width:620px) and (max-width:900px){.ds-table tbody{display:grid;grid-template-columns:1fr 1fr}.ds-table tfoot tr{grid-template-columns:repeat(4,1fr)}}
</style>
@endpush
@section('content')
<section class="content-header"><h1>全项目汇总 <small>按运营部门统计 · 不含 Shopify 订阅</small></h1></section>
<section class="content dept-report">
    <form class="ds-box" method="get" action="{{ route($reportRoute) }}">
        <label>开始日期<input class="form-control" type="date" name="date_from" value="{{ $filters['date_from'] }}" required></label>
        <label>结束日期<input class="form-control" type="date" name="date_to" value="{{ $filters['date_to'] }}" required></label>
        <label>统计时区<select class="form-control" name="timezone">
            @foreach($timezoneOptions as $key => $label)
                <option value="{{ $key }}" @selected($filters['timezone']===$key)>{{ $label }}</option>
            @endforeach
        </select></label>
        <label>项目<select class="form-control" name="project_code">
            <option value="">全部项目</option>
            @foreach($projectOptions as $code => $name)
                <option value="{{ $code }}" @selected($selectedProject === $code)>{{ $name }}</option>
            @endforeach
        </select></label>
        <label>运营部门<select class="form-control" name="department_id">
            <option value="">全部可见部门</option>
            @if($filters['department_ids'] && !$departments->contains('id', $filters['department_ids'][0]))
                <option value="{{ $filters['department_ids'][0] }}" selected>所选部门不在当前范围</option>
            @endif
            @foreach($departments as $dept)
                <option value="{{ $dept['id'] }}" @selected(in_array($dept['id'], $filters['department_ids']))>{{ $dept['name'] }}</option>
            @endforeach
        </select></label>
        <label>运营人员<select name="exclude_resigned" class="form-control">
            <option value="0">全部人员</option><option value="1" @selected($filters['exclude_resigned'])>仅在职</option>
        </select></label>
        <button class="btn btn-primary">查询</button>
        <a class="btn btn-default" href="{{ route($reportRoute) }}">重置</a>
        @if($sections->isNotEmpty())
            <button type="button" class="btn btn-default" id="ds-download"><i class="fa fa-download"></i> 下载图片</button>
        @endif
    </form>
    @include('portals.assistant.fashion-operation-reports.department-tables')
</section>
@endsection
@push('scripts')
<script>
(() => {
    const form = document.querySelector('.dept-report form');
    const project = form.elements.project_code;
    const department = form.elements.department_id;
    const groups = @json($departmentsByProject);
    const all = [...new Map(Object.values(groups).flat().map(item => [item.id, item])).values()];
    function updateDepartments() {
        const previous = department.value;
        const items = project.value ? (groups[project.value] || []) : all;
        department.replaceChildren(new Option('全部可见部门', ''));
        for (const item of items) {
            department.add(new Option(item.name, item.id, false, String(item.id) === previous));
        }
    }
    project.addEventListener('change', updateDepartments);
    window.addEventListener('pageshow', event => {
        if (event.persisted) updateDepartments();
    });
})();
</script>
<script src="{{ asset('js/department-report-image.js') }}?v=3"></script>
@endpush
