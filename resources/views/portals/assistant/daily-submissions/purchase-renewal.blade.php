@extends('portal.layout')
@section('page_title', '采购/续费处理')

@section('daily_filters')
    <div class="dr-field">
        <label>业务部门</label>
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
        <label>需求类型</label>
        <select class="form-control" name="request_type"><option value="">全部类型</option><option value="purchase" @selected(($filters['request_type'] ?? '') === 'purchase')>采购</option><option value="renewal" @selected(($filters['request_type'] ?? '') === 'renewal')>续费</option></select>
    </div>
    <div class="dr-field">
        <label>采购/续费内容</label>
        <select class="form-control" name="item_name"><option value="">全部内容</option>@foreach($items as $name)<option value="{{ $name }}" @selected(($filters['item_name'] ?? '') === $name)>{{ $name }}</option>@endforeach</select>
    </div>
    <div class="dr-field">
        <label>运营人员</label>
        <input class="form-control" name="operator" value="{{ $filters['operator'] ?? '' }}" placeholder="输入姓名搜索">
    </div>
@endsection

@section('content')
    @include('portals.assistant.daily-submissions.partials.review-page', [
        'kind' => 'purchase',
        'icon' => 'shopping-cart',
        'subtitle' => '处理运营提交的采购和续费需求',
        'reviewRoute' => 'assistant.daily-submissions.purchase-renewals',
        'emptyMessage' => '暂无采购/续费需求',
    ])
@endsection
