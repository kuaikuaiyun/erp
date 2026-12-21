@extends('portal.layout')
@section('page_title','运营账号统计')
@push('styles')
<style>
.aas-box{border:0;border-radius:11px;box-shadow:0 5px 18px rgba(31,67,98,.09);overflow:hidden}.aas-filter{display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap}.aas-filter .form-group{margin:0}.aas-filter label{display:block;font-size:12px;color:#60788c;margin-bottom:5px}.aas-kpis{display:grid;grid-template-columns:repeat(3,minmax(180px,1fr));gap:12px;margin-bottom:15px}.aas-kpi{padding:17px 20px;border-left:4px solid #3498db;border-radius:9px;background:#fff;box-shadow:0 4px 14px rgba(31,67,98,.08)}.aas-kpi span{display:block;color:#72889a;font-size:12px}.aas-kpi strong{display:block;margin-top:5px;color:#163f5c;font-size:22px}.aas-table th{background:#e9f4fb!important;color:#285675}.aas-table td,.aas-table th{vertical-align:middle!important}.aas-count{display:inline-block;min-width:42px;padding:5px 11px;border-radius:15px;background:#e4f5ed;color:#168355;font-weight:700;text-align:center}.aas-spend{font-weight:700;color:#d26b20}.aas-pagination{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;padding:14px 17px;background:#f8fbfd;border-top:1px solid #e2ebf1}.aas-page-summary{color:#6c8292;font-size:13px}.aas-page-summary strong{color:#285f7f}.aas-page-tools,.aas-pages{display:flex;align-items:center;gap:7px}.aas-page-size{display:flex;align-items:center;gap:6px;margin:0;color:#6c8292;font-size:12px;font-weight:400}.aas-page-size select{width:70px;height:34px;border:1px solid #d4e1e9;border-radius:7px;background:#fff;padding:4px 7px}.aas-page{display:inline-flex;align-items:center;justify-content:center;min-width:36px;height:34px;padding:0 11px;border:1px solid #d4e1e9;border-radius:7px;background:#fff;color:#397d9f;font-weight:600;box-shadow:0 2px 5px rgba(40,88,116,.05);transition:.15s}.aas-page:hover{border-color:#3994c3;background:#edf7fc;color:#1d719d}.aas-page.active{border-color:#318ac0;background:linear-gradient(135deg,#3b9bc9,#247dab);color:#fff;box-shadow:0 4px 10px rgba(47,137,185,.25)}.aas-page.disabled{pointer-events:none;background:#f1f5f7;color:#a7b5be;box-shadow:none}.aas-gap{color:#90a3af}@media(max-width:800px){.aas-kpis{grid-template-columns:1fr}.aas-pagination{align-items:flex-start;flex-direction:column}.aas-page-tools{width:100%;justify-content:space-between}}
.aas-kpi.band-low{border-left-color:#27ae60}.aas-kpi.band-middle{border-left-color:#f39c12}.aas-kpi.band-high{border-left-color:#e74c3c}.aas-kpi.band-low strong{color:#218c50}.aas-kpi.band-middle strong{color:#c8780c}.aas-kpi.band-high strong{color:#c0392b}.aas-kpi-link{display:block;color:inherit;text-decoration:none!important;transition:transform .15s,box-shadow .15s}.aas-kpi-link:hover{transform:translateY(-2px);box-shadow:0 8px 20px rgba(31,67,98,.16)}.aas-count-link{display:inline-block;padding:4px 8px;border-radius:12px;background:#f2f8fb;color:#2785b3;text-decoration:none!important}.aas-count-link:hover{background:#dff1fa;color:#176b94}
.aas-filter-box{overflow:visible}.aas-sort{display:inline-flex;align-items:center;gap:6px;color:inherit}.aas-sort.active{color:#1677ad}.aas-sort:hover{text-decoration:none;color:#1677ad}
</style>
<link rel="stylesheet" href="{{ asset('css/assistant-applovin-list-template.css') }}?v=20261124-2">
@endpush
@section('content')
<section class="content-header"><h1>运营账号统计 <small>统计运营人员当前已有的 AppLovin 账号</small></h1></section>
<section class="content applovin-list-template">
<div class="box aas-box aas-filter-box"><div class="box-body"><form class="aas-filter" method="get">
<input type="hidden" name="sort_by" value="{{ $filters['sort_by'] }}">
<input type="hidden" name="sort_direction" value="{{ $filters['sort_direction'] }}">
@include('portals.assistant.partials.operation-department-multi-filter',['departments'=>$departmentOptions,'selectedIds'=>$filters['department_ids'],'inputName'=>'department_ids','label'=>'运营团队'])
<div class="form-group"><label>运营名称</label><input class="form-control" name="operator" value="{{$filters['operator']}}" placeholder="输入运营姓名"></div>
<div class="form-group"><label>每页显示</label><select class="form-control" name="per_page" onchange="this.form.submit()">@foreach([20,50,100] as $size)<option value="{{$size}}" @selected($filters['per_page']===$size)>{{$size}} 条</option>@endforeach</select></div>
<button class="btn btn-primary"><i class="fa fa-search"></i> 查询</button><a class="btn btn-default" href="{{route($statisticsRoutes['index'])}}">重置</a>
</form></div></div>
@php($bandQuery=['department_ids'=>$filters['department_ids']?:null,'operator'=>$filters['operator']?:null])
<div class="aas-kpis"><div class="aas-kpi"><span>运营人数</span><strong>{{$operators->total()}}</strong></div><div class="aas-kpi"><span>当前页账号数</span><strong>{{$operators->getCollection()->sum('account_count')}} 户</strong></div><div class="aas-kpi"><span>当前页累计消耗</span><strong>${{number_format($operators->getCollection()->sum('total_spend'),2)}}</strong></div><a class="aas-kpi aas-kpi-link band-low" href="{{route($statisticsRoutes['spend_band'],[...$bandQuery,'spend_band'=>'under_5000'])}}"><span>历史总消耗小于 $5,000</span><strong>{{$spendBands['under_5000']}} 户 <i class="fa fa-angle-right pull-right"></i></strong></a><a class="aas-kpi aas-kpi-link band-middle" href="{{route($statisticsRoutes['spend_band'],[...$bandQuery,'spend_band'=>'between_5000_10000'])}}"><span>历史总消耗 $5,000–$10,000</span><strong>{{$spendBands['between_5000_10000']}} 户 <i class="fa fa-angle-right pull-right"></i></strong></a><a class="aas-kpi aas-kpi-link band-high" href="{{route($statisticsRoutes['spend_band'],[...$bandQuery,'spend_band'=>'over_10000'])}}"><span>历史总消耗大于 $10,000</span><strong>{{$spendBands['over_10000']}} 户 <i class="fa fa-angle-right pull-right"></i></strong></a></div>
<div class="box aas-box"><div class="table-responsive"><table class="table table-hover table-bordered aas-table applovin-data-table"><thead><tr>
@foreach (__('assistant.applovin_account_statistics.columns') as $column => $label)
    @if ($column === 'actions')
        <th>{{ $label }}</th>
    @else
        @php($active = $filters['sort_by'] === $column)
        @php($nextDirection = $active && $filters['sort_direction'] === 'desc' ? 'asc' : 'desc')
        @php($sortTitle = __('assistant.applovin_account_statistics.sort_'.$nextDirection, ['column' => $label]))
        <th aria-sort="{{ $active ? ($filters['sort_direction'] === 'asc' ? 'ascending' : 'descending') : 'none' }}"><a class="aas-sort {{ $active ? 'active' : '' }}" href="{{ request()->fullUrlWithQuery(['sort_by' => $column, 'sort_direction' => $nextDirection, 'page' => 1]) }}" title="{{ $sortTitle }}" aria-label="{{ $sortTitle }}">{{ $label }} <i class="fa {{ $active ? ($filters['sort_direction'] === 'asc' ? 'fa-sort-asc' : 'fa-sort-desc') : 'fa-sort' }}" aria-hidden="true"></i></a></th>
    @endif
@endforeach
</tr></thead><tbody>
@forelse($operators as $row)<tr><td>{{$row['department']}}</td><td><b>{{$row['operator_name']}}</b></td><td>{{ $row['hire_days'] === null ? __('assistant.applovin_account_statistics.empty') : __('assistant.applovin_account_statistics.days', ['count' => $row['hire_days']]) }}</td><td><a class="aas-count" href="{{route($statisticsRoutes['show'],$row['operator_user_id'])}}">{{$row['account_count']}} 户</a></td><td><a class="aas-count-link text-green" href="{{route($statisticsRoutes['show'],['operator'=>$row['operator_user_id'],'spend_band'=>'under_5000'])}}"><b>{{$row['under_5000_count']}}</b> 户</a></td><td><a class="aas-count-link text-yellow" href="{{route($statisticsRoutes['show'],['operator'=>$row['operator_user_id'],'spend_band'=>'between_5000_10000'])}}"><b>{{$row['between_5000_10000_count']}}</b> 户</a></td><td><a class="aas-count-link text-red" href="{{route($statisticsRoutes['show'],['operator'=>$row['operator_user_id'],'spend_band'=>'over_10000'])}}"><b>{{$row['over_10000_count']}}</b> 户</a></td><td class="aas-spend">{{number_format($row['total_spend'],2)}}</td><td><a class="btn btn-info btn-xs" href="{{route($statisticsRoutes['show'],$row['operator_user_id'])}}"><i class="fa fa-eye"></i> 查看详情</a></td></tr>
@empty<tr><td colspan="9" class="text-center text-muted applovin-empty">暂无 AppLovin 账号数据</td></tr>@endforelse
</tbody></table></div>
@include('portals.assistant.partials.advertising-template-pagination', ['paginator' => $operators, 'unit' => '名运营'])
</div>
</section>
@endsection

@include('portals.partials.report-responsive')
