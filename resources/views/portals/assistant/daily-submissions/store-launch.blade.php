@extends('portal.layout')
@section('page_title', '下店需求处理')

@section('daily_filters')
    <div class="dr-field">
        <label for="launch-departments">运营部门</label>
        <select id="launch-departments" class="form-control" name="operation_department_ids[]" multiple
                data-filter-multiselect data-placeholder="全部部门" data-search-placeholder="输入部门名称搜索"
                data-select-all-text="全选" data-clear-text="清空选择">
            @foreach($departments as $department)
                <option value="{{ $department->id }}" @selected(in_array($department->id, $filters['operation_department_ids'] ?? []))>{{ $department->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="dr-field"><label>运营人员</label><input class="form-control" placeholder="输入姓名" name="operator" value="{{ $filters['operator'] ?? '' }}"></div>
@endsection

@section('content')
    @include('portals.assistant.daily-submissions.partials.review-page', [
        'kind' => 'launch',
        'icon' => 'shopping-bag',
        'subtitle' => '处理运营提交的建站需求并回复',
        'reviewRoute' => 'assistant.daily-submissions.store-launches',
        'emptyMessage' => '暂无下店需求',
    ])
@endsection
