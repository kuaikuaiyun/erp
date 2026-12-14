@extends('portal.layout')
@section('page_title', '账号/店铺弃用转让处理')

@section('daily_filters')
    <div class="dr-field"><label>业务部门</label><select class="form-control" name="operation_department_id"><option value="">全部</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected((string)($filters['operation_department_id'] ?? '') === (string)$d->id)>{{ $d->name }}</option>@endforeach</select></div>
    <div class="dr-field"><label>对象</label><select class="form-control" name="target_type"><option value="">全部</option><option value="account" @selected(($filters['target_type'] ?? '') === 'account')>账号</option><option value="store" @selected(($filters['target_type'] ?? '') === 'store')>店铺</option></select></div>
    <div class="dr-field"><label>方式</label><select class="form-control" name="action_type"><option value="">全部</option><option value="discard" @selected(($filters['action_type'] ?? '') === 'discard')>弃用</option><option value="transfer" @selected(($filters['action_type'] ?? '') === 'transfer')>转让</option><option value="reset_appeal" @selected(($filters['action_type'] ?? '') === 'reset_appeal')>清零申诉</option></select></div>
    <div class="dr-field"><label>运营人员</label><input class="form-control" placeholder="输入姓名" name="operator" value="{{ $filters['operator'] ?? '' }}"></div>
@endsection

@section('content')
    @include('portals.assistant.daily-submissions.partials.review-page', [
        'kind' => 'transfer',
        'icon' => 'exchange',
        'subtitle' => '处理运营提交的弃用或转让需求',
        'reviewRoute' => 'assistant.daily-submissions.account-store-transfers',
        'emptyMessage' => '暂无弃用/转让需求',
    ])
@endsection
