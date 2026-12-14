@extends('portal.layout')
@section('page_title', '广告账号授权处理')

@section('daily_filters')
    <div class="dr-field"><label>业务部门</label><select class="form-control" name="operation_department_id"><option value="">全部部门</option>@foreach($departments as $d)<option value="{{$d->id}}" @selected((string)($filters['operation_department_id']??'')===(string)$d->id)>{{$d->name}}</option>@endforeach</select></div>
    <div class="dr-field"><label>运营人员</label><input class="form-control" name="operator" value="{{$filters['operator']??''}}" placeholder="输入姓名"></div>
@endsection

@section('content')
    @include('portals.assistant.daily-submissions.partials.review-page', [
        'kind' => 'auth',
        'icon' => 'key',
        'subtitle' => '回复运营提交的账号邮箱授权需求',
        'reviewRoute' => 'assistant.daily-submissions.advertising-account-authorizations',
        'emptyMessage' => '暂无广告账号授权需求',
    ])
@endsection
