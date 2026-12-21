@extends('portal.layout')
@section('page_title', 'shopline套餐续费和佣金支付处理')

@section('daily_filters')
    <div class="dr-field">
        <label>运营部门</label>
        <select class="form-control" name="operation_department_ids[]" multiple data-filter-multiselect data-placeholder="全部部门" data-search-placeholder="输入部门名称搜索" data-select-all-text="全选" data-clear-text="清空选择">
            @foreach($departments as $department)
                <option value="{{ $department->id }}" @selected(in_array((string)$department->id, array_map('strval', $filters['operation_department_ids'] ?? []), true))>{{ $department->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="dr-field">
        <label>所属项目</label>
        <select class="form-control" name="assistant_project_id"><option value="">全部项目</option>@foreach($projects as $project)<option value="{{ $project->id }}" @selected((string)($filters['assistant_project_id'] ?? '') === (string)$project->id)>{{ $project->name }}</option>@endforeach</select>
    </div>
    <div class="dr-field">
        <label>店铺 / 域名</label>
        <input class="form-control" name="store" value="{{ $filters['store'] ?? '' }}" placeholder="输入店铺或域名">
    </div>
    <div class="dr-field">
        <label>续费内容</label>
        <select class="form-control" name="item_name"><option value="">全部内容</option>@foreach($items as $name)<option value="{{ $name }}" @selected(($filters['item_name'] ?? '') === $name)>{{ $name }}</option>@endforeach</select>
    </div>
    <div class="dr-field">
        <label>运营人员</label>
        <input class="form-control" name="operator" value="{{ $filters['operator'] ?? '' }}" placeholder="输入姓名搜索">
    </div>
@endsection

@section('content')
    @include('portals.assistant.daily-submissions.partials.review-page', [
        'kind' => 'shopline',
        'icon' => 'credit-card',
        'subtitle' => '处理运营提交的shopline套餐续费和佣金支付需求',
        'reviewRoute' => 'assistant.daily-submissions.shopline-renewals',
        'emptyMessage' => '暂无shopline需求',
    ])
@endsection
