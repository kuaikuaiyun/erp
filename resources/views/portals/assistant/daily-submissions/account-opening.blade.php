@extends('portal.layout')
@section('page_title', '开户需求处理')

@section('daily_filters')
    <div class="dr-field"><label>运营部门</label><select class="form-control" name="operation_department_id"><option value="">全部部门</option>@foreach($departments as $department)<option value="{{ $department->id }}" @selected((string)($filters['operation_department_id'] ?? '') === (string)$department->id)>{{ $department->name }}</option>@endforeach</select></div>
    <div class="dr-field"><label>项目</label><select class="form-control" name="project_id"><option value="">全部项目</option>@foreach($projectOptions as $project)<option value="{{ $project->project_id }}" @selected((string)($filters['project_id'] ?? '') === (string)$project->project_id)>{{ $project->project_name }}</option>@endforeach</select></div>
    <div class="dr-field"><label>广告代理</label><select class="form-control" name="agency"><option value="">全部代理</option>@foreach($agencyOptions as $agency)<option value="{{ $agency }}" @selected(($filters['agency'] ?? '') === $agency)>{{ $agency }}</option>@endforeach</select></div>
    <div class="dr-field"><label>社媒</label><select class="form-control" name="media"><option value="">全部社媒</option>@foreach($mediaOptions as $media)<option value="{{ $media }}" @selected(($filters['media'] ?? '') === $media)>{{ $media }}</option>@endforeach</select></div>
    <div class="dr-field"><label>运营人员</label><input class="form-control" placeholder="输入姓名" name="operator" value="{{ $filters['operator'] ?? '' }}"></div>
@endsection

@section('content')
    @include('portals.assistant.daily-submissions.partials.review-page', [
        'kind' => 'opening',
        'icon' => 'user-plus',
        'subtitle' => '处理运营提交的广告平台开户需求',
        'reviewRoute' => 'assistant.daily-submissions.account-openings',
        'emptyMessage' => '暂无开户需求',
    ])
@endsection
