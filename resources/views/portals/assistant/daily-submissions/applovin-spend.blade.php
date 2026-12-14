@extends('portal.layout')
@include('portals.assistant.daily-submissions.partials.template-assets')
@section('page_title', 'AppLovin账号消耗')
@push('styles')
<link rel="stylesheet" href="{{ asset('vendor/laravel-admin/AdminLTE/plugins/select2/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/applovin-account-spend.css') }}?v=20261214-3">
@endpush

@section('content')
<section class="content-header"><h1>AppLovin账号消耗 <small>自动汇总已审核通过的运营广告费用</small></h1></section>
<section class="content daily-submission-template-page al-spend">
@if(session('success'))<div class="alert alert-success"><i class="fa fa-check-circle"></i> {{ session('success') }}</div>@endif
<div class="al-layout">
    <form method="get" class="al-filters">
        @include('portals.assistant.partials.operation-department-multi-filter',['departments'=>$departmentOptions,'selectedIds'=>$selectedDepartmentIds,'inputName'=>'department_ids','label'=>'运营部门'])
        <div class="form-group"><label>代理</label><select class="form-control" name="agency"><option value="">全部代理</option>@foreach($agencyOptions as $agencyOption)<option value="{{ $agencyOption }}" @selected($agency===$agencyOption)>{{ $agencyOption }}</option>@endforeach</select></div>
        <div class="form-group"><label>累计消耗范围($)</label><div class="spend-range-inputs"><input class="form-control" type="number" min="0" step="0.01" name="min_spend" value="{{ $minSpend }}" placeholder="最低金额"><span>至</span><input class="form-control" type="number" min="0" step="0.01" name="max_spend" value="{{ $maxSpend }}" placeholder="最高金额"></div></div>
        <div class="form-group"><label>运营人员</label><input class="form-control" name="operator" value="{{ $operator }}" placeholder="输入人名搜索" autocomplete="off"></div>
        <div class="form-group"><label>账号编号</label><input class="form-control" name="account_number" value="{{ $accountNumber }}" placeholder="输入账号编号"></div>
        <div class="form-group"><label>店铺域名绑定状态</label><select class="form-control" name="binding_status"><option value="">全部</option><option value="bound" @selected($bindingStatus==='bound')>已绑定</option><option value="unbound" @selected($bindingStatus==='unbound')>未绑定</option></select></div>
        @if($canViewBillingStatus)<div class="form-group"><label>账单情况</label><select class="form-control" name="billing_status"><option value="">全部</option><option value="filled" @selected($billingStatus==='filled')>已填写</option><option value="empty" @selected($billingStatus==='empty')>未填写</option></select></div>@endif
        <div class="form-group"><label>账户限额/风控等因素</label><select class="form-control" name="risk_status"><option value="">全部</option><option value="filled" @selected($riskStatus==='filled')>已填写</option><option value="empty" @selected($riskStatus==='empty')>未填写</option></select></div>
        <div class="form-group"><label>是否挂户</label><select class="form-control" name="attachment_status[]" multiple data-filter-multiselect data-placeholder="全部状态" data-search-placeholder="搜索挂户状态" data-select-all-text="全选" data-clear-text="清空选择"><option value="1" @selected(in_array('1',$attachmentStatuses,true))>是</option><option value="0" @selected(in_array('0',$attachmentStatuses,true))>否</option><option value="unset" @selected(in_array('unset',$attachmentStatuses,true))>未设置</option></select></div>
        <div class="al-actions">
            <button class="btn btn-primary"><i class="fa fa-search"></i> 查询</button>
            <a class="btn btn-default" href="{{ $appLovinIndexUrl }}">重置</a>
        </div>
    </form>

    @include('portals.partials.applovin-account-list', [
        'review' => true,
        'screenshotRoute' => $appLovinScreenshotRoute,
        'emptyMessage' => '暂无已审核通过的 AppLovin 数据'
    ])
    @include('portals.assistant.partials.advertising-template-pagination', ['paginator' => $accounts, 'unit' => '个账号'])
</div>
@if($canEditAccountDetails)<div class="modal fade account-status-modal" id="account-status-modal" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><form method="post" action="{{ route('assistant.applovin-spends.account-details.save') }}">@csrf<input type="hidden" name="account_number" id="account-status-number"><div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title"><i class="fa fa-info-circle"></i> 编辑账单情况</h4></div><div class="modal-body"><div class="form-group"><label>账号</label><div class="form-control-static" id="account-status-account"></div></div><div class="form-group"><label for="account-status-note">账单情况</label><textarea class="form-control" id="account-status-note" name="account_status_note" maxlength="2000" placeholder="填写账号账单情况、备注等信息"></textarea><p class="help-block">最多填写 2000 个字符。</p></div></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">取消</button><button class="btn btn-primary" type="submit"><i class="fa fa-save"></i> 保存</button></div></form></div></div></div>@endif
</section>
@endsection
@push('scripts')
<script src="{{ asset('vendor/laravel-admin/AdminLTE/plugins/select2/select2.full.min.js') }}"></script>
<script>$(function(){$('.js-store-binding').select2({width:'100%',allowClear:true,placeholder:'输入域名或店铺名搜索',language:{noResults:function(){return '没有找到对应运营的店铺'},searching:function(){return '搜索中…'}}});$(document).on('click','.js-account-status-edit',function(){var button=$(this);$('#account-status-number').val(button.data('account-number')||'');$('#account-status-account').text((button.data('account-name')||'—')+'（'+(button.data('account-number')||'—')+'）');$('#account-status-note').val(button.attr('data-account-status-note')||'');});});</script>
@endpush
