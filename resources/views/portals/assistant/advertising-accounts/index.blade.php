@extends('portal.layout')
@section('page_title', '广告账号')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/frontend-list-template.css') }}?v=20261204-2">
<link rel="stylesheet" href="{{ asset('vendor/laravel-admin/AdminLTE/plugins/select2/select2.min.css') }}">
<style>
.advertising-account-page{padding:15px}.account-card{border:1px solid #dce8f0;border-radius:9px;background:#fff;box-shadow:0 3px 12px rgba(41,86,116,.06)}.account-filter{padding:18px 20px;margin-bottom:15px}.account-filter-grid{display:grid;grid-template-columns:repeat(4,minmax(190px,1fr));gap:14px 18px}.account-filter label,.account-form label{display:block;color:#35566d;font-size:13px;font-weight:600}.account-filter .form-control,.account-filter .select2-selection,.account-form .form-control,.account-form .select2-selection{height:38px!important;border-color:#c9dce8!important;border-radius:6px!important}.select2-selection__rendered{line-height:36px!important}.select2-selection__arrow{height:36px!important}.account-actions,.account-toolbar-actions{display:flex;justify-content:flex-end;gap:9px;margin-top:14px}.account-toolbar{display:flex;justify-content:space-between;align-items:center;padding:13px 18px;border-bottom:1px solid #e2edf3}.account-toolbar-actions{margin:0}.account-scroll{overflow:auto}.account-table{width:100%;min-width:1280px;margin:0;border-collapse:separate;border-spacing:0}.account-table th{white-space:nowrap;background:#eaf4fa;color:#345c75;text-align:center;padding:11px 12px;border-right:1px solid #dce8ef}.account-table td{padding:12px;vertical-align:middle;border-right:1px solid #e7eef3;border-bottom:1px solid #e7eef3;text-align:center}.account-table tbody tr:nth-child(even) td{background:#f5faff}.account-table tbody tr:hover td{background:#eaf6fc}.account-table .operator{min-width:145px;font-weight:600;color:#275d80}.account-table .department{min-width:210px;white-space:normal;line-height:1.6}.account-table .wide{min-width:190px}.account-table .timezone{white-space:nowrap;color:#287da9;font-weight:600}.account-table .muted{color:#9aabb7}.account-pagination{padding:0 18px;border-top:1px solid #e5edf3}.modal-account .modal-content{border-radius:9px;overflow:hidden}.modal-account .modal-header{padding:16px 20px;border-bottom:1px solid #e5edf3}.modal-account .modal-body{padding:20px}.account-form-grid{display:grid;grid-template-columns:1fr 1fr;gap:15px 18px}.account-form-grid .full{grid-column:1/-1}.field-help{display:block;margin-top:5px;color:#8a9ca9;font-size:12px}.import-drop{padding:28px 15px;border:1px dashed #9fc1d5;border-radius:7px;background:#f8fcff;text-align:center}.import-drop input{display:inline-block}.import-warnings{max-height:180px;overflow:auto;margin-top:10px}@media(max-width:1000px){.account-filter-grid{grid-template-columns:repeat(2,1fr)}}@media(max-width:650px){.account-filter-grid,.account-form-grid{grid-template-columns:1fr}.account-form-grid .full{grid-column:auto}.account-toolbar{align-items:flex-start;gap:10px;flex-direction:column}.account-toolbar-actions{width:100%}}
</style>
<style>@media(min-width:1200px){.account-filter-grid{grid-template-columns:repeat(5,minmax(165px,1fr))}}.account-table{min-width:1460px}</style>
<style>
.advertising-account-select-dropdown.select2-dropdown{overflow:hidden;border-color:#9fc5dc;border-radius:6px;background:#fff;box-shadow:0 8px 22px rgba(30,73,101,.16)}
.advertising-account-select-dropdown .select2-search--dropdown{display:block;width:100%;padding:7px;box-sizing:border-box}
.advertising-account-select-dropdown .select2-search__field{display:block;width:100%!important;height:34px;padding:6px 9px;box-sizing:border-box;border:1px solid #b8cfdd!important;border-radius:4px;outline:0}
.advertising-account-select-dropdown .select2-results,.advertising-account-select-dropdown .select2-results__options{display:block!important;width:100%!important;min-width:100%!important;margin:0!important;padding:0!important;box-sizing:border-box!important;float:none!important;column-count:auto!important;columns:auto!important}
.advertising-account-select-dropdown .select2-results>.select2-results__options{max-height:260px;overflow-x:hidden;overflow-y:auto}
.advertising-account-select-dropdown .select2-results__option{display:block!important;width:100%!important;min-width:0!important;margin:0!important;padding:7px 10px!important;box-sizing:border-box!important;float:none!important;white-space:normal;line-height:20px}
.advertising-account-select-dropdown .select2-results__option--highlighted[aria-selected]{background:#3c8dbc;color:#fff}
</style>
@endpush

@section('content')
<section class="content-header"><h1>广告账号 <small>查看账号、运营归属、绑定店铺和已填写时区</small></h1></section>
<section class="content advertising-account-page">
    @if(session('success'))<div class="alert alert-success"><i class="fa fa-check-circle"></i> {{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><i class="fa fa-exclamation-circle"></i> {{ $errors->first() }}</div>@endif
    @if(session('import_warnings'))<div class="alert alert-warning import-warnings"><strong>部分数据未导入：</strong><br>@foreach(session('import_warnings') as $warning){{ $warning }}<br>@endforeach</div>@endif

    <form method="get" action="{{ route('assistant.advertising-accounts.index') }}" class="account-card account-filter">
        <div class="account-filter-grid">
            @if($user->isAdministrator() || $assistantDepartments->count() > 1)
                <label>助理部门<select class="form-control js-select" name="assistant_department_id">@foreach($assistantDepartments as $department)<option value="{{ $department->id }}" @selected($department->id===$selectedAssistantDepartment->id)>{{ $department->name }}</option>@endforeach</select></label>
            @else
                <input type="hidden" name="assistant_department_id" value="{{ $selectedAssistantDepartment->id }}">
            @endif
            <label>所属部门<select class="form-control js-select" name="operation_department_id"><option value="">全部部门</option>@foreach($departmentOptions as $department)<option value="{{ $department->id }}" @selected((int)$operationDepartmentId===(int)$department->id)>{{ $department->name }}</option>@endforeach</select></label>
            <label>运营人员<select class="form-control js-select" name="operator_user_id"><option value="">全部运营人员</option>@foreach($operatorOptions as $operator)<option value="{{ $operator->id }}" @selected((int)$operatorId===(int)$operator->id)>{{ $operator->name ?: $operator->username }}（{{ $operator->username }}）</option>@endforeach</select></label>
            <label>代理<select class="form-control js-select" id="accountAgencyFilter" name="agency"><option value="">全部代理</option>@foreach($agencies->pluck('name')->filter()->unique()->sort()->values() as $agencyName)<option value="{{ $agencyName }}" @selected($agencyFilter===$agencyName)>{{ $agencyName }}</option>@endforeach</select></label>
            <label>社媒<select class="form-control js-select" id="accountMediaFilter" name="media"><option value="">全部社媒</option>@foreach($mediaOptions->pluck('name')->filter()->unique()->sort()->values() as $mediaName)<option value="{{ $mediaName }}" @selected($mediaFilter===$mediaName)>{{ $mediaName }}</option>@endforeach</select></label>
            <label>账号搜索<input class="form-control" name="keyword" value="{{ $keyword }}" placeholder="账号名称、编号、店铺域名或运营人员"></label>
        </div>
        <div class="account-actions"><button class="btn btn-primary" type="submit"><i class="fa fa-search"></i> 查询</button><a class="btn btn-default" href="{{ route('assistant.advertising-accounts.index', ['assistant_department_id'=>$selectedAssistantDepartment->id]) }}"><i class="fa fa-refresh"></i> 重置</a></div>
    </form>

    <div class="account-card">
        <div class="account-toolbar"><div><strong>广告账号列表</strong><span class="text-muted">　共 {{ $accounts->total() }} 条记录</span></div><div class="account-toolbar-actions"><button class="btn btn-primary" data-toggle="modal" data-target="#addAccountModal"><i class="fa fa-plus"></i> 添加账号</button><button class="btn btn-success" data-toggle="modal" data-target="#importAccountModal"><i class="fa fa-upload"></i> 导入账号</button></div></div>
        <div class="account-scroll"><table class="account-table"><thead><tr><th>所属部门</th><th>运营人员</th><th>代理</th><th>社媒</th><th>账号名称</th><th>账号编号</th><th>绑定店铺</th><th>时区</th><th>操作</th></tr></thead><tbody>
        @forelse($accounts as $account)
            @php($owner=$account->operator)
            @php($ownerDepartmentNames=$account->operationDepartment
                ? collect([$account->operationDepartment->name])
                : ($owner?->departments?->pluck('name')->filter()->unique()->values() ?? collect()))
            <tr><td class="department">{{ $ownerDepartmentNames->isNotEmpty() ? $ownerDepartmentNames->join('、') : '未匹配' }}</td><td class="operator">{{ $owner?->name ?: $owner?->username ?: '未匹配' }}</td><td>{{ $account->agency }}</td><td>{{ $account->media }}</td><td class="wide">{{ $account->account_name }}</td><td class="wide">{{ $account->account_number }}</td><td class="wide">{{ $account->store_domain ?: '—' }}</td><td class="timezone">{{ $account->timezone ? 'UTC'.$account->timezone : '—' }}</td><td><button type="button" class="btn btn-xs btn-primary account-edit" data-toggle="modal" data-target="#editAccountModal" data-action="{{ route('assistant.advertising-accounts.update',$account) }}" data-assistant-department-id="{{ $account->assistant_department_id }}" data-owner-id="{{ $account->operator_user_id }}" data-agency-id="{{ $account->advertising_agency_id }}" data-media-id="{{ $account->advertising_media_id }}" data-name="{{ $account->account_name }}" data-number="{{ $account->account_number }}" data-store-id="{{ $account->assistant_domain_store_id }}" data-timezone="{{ $account->timezone }}"><i class="fa fa-pencil"></i> 编辑</button></td></tr>
        @empty<tr><td colspan="9" class="muted" style="padding:45px">没有符合筛选条件的广告账号</td></tr>@endforelse
        </tbody></table></div>
        <div class="account-pagination">@include('portals.assistant.partials.advertising-template-pagination', ['paginator'=>$accounts,'unit'=>'条账号','perPageOptions'=>[20,50,100]])</div>
    </div>
</section>

<div class="modal fade modal-account" id="addAccountModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" action="{{ route('assistant.advertising-accounts.store') }}" class="modal-content">@csrf<input type="hidden" name="assistant_department_id" value="{{ $selectedAssistantDepartment->id }}"><div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title"><i class="fa fa-plus-circle text-primary"></i> 添加广告账号</h4></div><div class="modal-body"><div class="account-form account-form-grid">
    <label>所属部门 *<select name="operation_department_id" class="form-control js-modal-select js-department" required><option value="">请选择所属部门</option>@foreach($departmentOptions as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach</select><small class="field-help">仅显示当前助理部门已授权的业务部门。</small></label>
    <label>运营人员 *<select name="operator_user_id" class="form-control js-modal-select js-owner" required disabled><option value="">请选择运营人员</option>@foreach($eligibleOperators as $operator)<option value="{{ $operator->id }}" data-departments="{{ $operator->departments->pluck('id')->implode(',') }}">{{ $operator->name ?: $operator->username }}（{{ $operator->username }}）</option>@endforeach</select><small class="field-help">选择部门后，仅显示该部门人员。</small></label>
    <label>代理 *<select name="advertising_agency_id" class="form-control js-modal-select js-agency" required><option value="">请选择代理</option>@foreach($agencies->unique('name') as $agency)<option value="{{ $agency->id }}">{{ $agency->name }}</option>@endforeach</select><small class="field-help">来源：助理系统代理配置</small></label>
    <label>社媒 *<select name="advertising_media_id" class="form-control js-modal-select js-media" required><option value="">请选择社媒</option>@foreach($mediaOptions as $media)<option value="{{ $media->id }}">{{ $media->name }}</option>@endforeach</select><small class="field-help">来源：助理系统社媒配置</small></label>
    <label>账号名称 *<input class="form-control" name="account_name" maxlength="191" required></label><label>账号编号 *<input class="form-control" name="account_number" maxlength="191" required></label>
    <label>绑定店铺（可不填）<select name="assistant_domain_store_id" class="form-control js-modal-select js-store"><option value="">不绑定店铺</option>@foreach($stores as $store)<option value="{{ $store->id }}" data-owner="{{ $store->owner_user_id }}">{{ $store->domain }}{{ $store->shop_name ? '（'.$store->shop_name.'）' : '' }}</option>@endforeach</select><small class="field-help">选择运营人员后，只显示该人员名下店铺。</small></label>
    <label>时区（可不填）<select name="timezone" class="form-control js-modal-select"><option value="">暂不填写</option>@foreach($timezones as $timezone)<option value="{{ $timezone }}">UTC{{ $timezone }}</option>@endforeach</select><small class="field-help">未填写时列表不显示时区。</small></label>
    </div></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">取消</button><button class="btn btn-primary" type="submit"><i class="fa fa-save"></i> 保存账号</button></div></form></div></div>

<div class="modal fade modal-account" id="editAccountModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" class="modal-content" id="editAccountForm">@csrf @method('PUT')<input type="hidden" name="assistant_department_id" value="{{ $selectedAssistantDepartment->id }}"><div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title"><i class="fa fa-pencil text-primary"></i> 编辑广告账号</h4></div><div class="modal-body"><div class="account-form account-form-grid">
    <label>代理 *<select name="advertising_agency_id" id="editAccountAgency" class="form-control js-edit-select" required><option value="">请选择代理</option>@foreach($editAgencies as $agency)<option value="{{ $agency->id }}" data-assistant-department="{{ $agency->assistant_department_id }}">{{ $agency->name }}</option>@endforeach</select></label>
    <label>社媒 *<select name="advertising_media_id" id="editAccountMedia" class="form-control js-edit-select" required><option value="">请选择社媒</option>@foreach($editMediaOptions as $media)<option value="{{ $media->id }}" data-assistant-department="{{ $media->assistant_department_id }}">{{ $media->name }}</option>@endforeach</select></label>
    <label>账号名称 *<input class="form-control" id="editAccountName" name="account_name" maxlength="191" required></label>
    <label>账号编号 *<input class="form-control" id="editAccountNumber" name="account_number" maxlength="191" required></label>
    <label>绑定店铺（可不填）<select name="assistant_domain_store_id" id="editAccountStore" class="form-control js-edit-select"><option value="">不绑定店铺</option>@foreach($stores as $store)<option value="{{ $store->id }}" data-owner="{{ $store->owner_user_id }}">{{ $store->domain }}{{ $store->shop_name ? '（'.$store->shop_name.'）' : '' }}</option>@endforeach</select></label>
    <label>时区（可不填）<select name="timezone" id="editAccountTimezone" class="form-control js-edit-select"><option value="">暂不填写</option>@foreach($timezones as $timezone)<option value="{{ $timezone }}">UTC{{ $timezone }}</option>@endforeach</select><small class="field-help">修改后，运营端下次填写该账号时会自动带出新时区。</small></label>
    </div></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">取消</button><button class="btn btn-primary" type="submit"><i class="fa fa-save"></i> 保存修改</button></div></form></div></div>

<div class="modal fade modal-account" id="importAccountModal" tabindex="-1"><div class="modal-dialog"><form method="post" enctype="multipart/form-data" action="{{ route('assistant.advertising-accounts.import') }}" class="modal-content">@csrf<input type="hidden" name="assistant_department_id" value="{{ $selectedAssistantDepartment->id }}"><div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title"><i class="fa fa-upload text-success"></i> 导入广告账号</h4></div><div class="modal-body"><p class="text-muted">绑定店铺和时区都可留空；相同账号编号再次导入会更新现有账号。</p><div class="import-drop"><i class="fa fa-cloud-upload fa-3x text-primary"></i><h4>选择 Excel 文件</h4><input type="file" name="import_file" accept=".xlsx,.xls" required></div><p style="margin-top:15px"><a href="{{ route('assistant.advertising-accounts.import-template') }}"><i class="fa fa-file-excel-o"></i> 下载导入模板（XLSX）</a></p></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">取消</button><button class="btn btn-success" type="submit"><i class="fa fa-upload"></i> 确认导入</button></div></form></div></div>
@endsection

@push('scripts')
<script src="{{ asset('vendor/laravel-admin/AdminLTE/plugins/select2/select2.full.min.js') }}"></script>
<script>
$(function(){
    var selectLanguage={noResults:function(){return '没有匹配选项';}};
    $('.js-select').select2({width:'100%',dropdownCssClass:'advertising-account-select-dropdown',language:selectLanguage});
    $('.js-modal-select').select2({width:'100%',dropdownParent:$('#addAccountModal'),dropdownCssClass:'advertising-account-select-dropdown',language:selectLanguage});
    $('.js-edit-select').select2({width:'100%',dropdownParent:$('#editAccountModal'),dropdownCssClass:'advertising-account-select-dropdown',language:selectLanguage});
    var $agencyFilter=$('#accountAgencyFilter'),$mediaFilter=$('#accountMediaFilter'),agencyMediaMap=@json($agencyMediaMap),allFilterMedia=$mediaFilter.find('option[value]').clone();
    function refreshMediaFilter(keepValue){
        var agency=String($agencyFilter.val()||''),allowed=agency ? (agencyMediaMap[agency]||[]).map(String) : null,current=keepValue ? String($mediaFilter.val()||'') : '';
        $mediaFilter.find('option[value]').remove();
        allFilterMedia.filter(function(){return allowed===null || allowed.indexOf(String(this.value))!==-1;}).clone().appendTo($mediaFilter);
        var currentExists=current && $mediaFilter.find('option[value]').filter(function(){return String(this.value)===current;}).length>0;
        $mediaFilter.val(currentExists ? current : '').trigger('change.select2');
    }
    refreshMediaFilter(true);
    $agencyFilter.on('change',function(){refreshMediaFilter(false);});
    var $department=$('.js-department'),$owner=$('.js-owner'),$store=$('.js-store'),allOwners=$owner.find('option[data-departments]').clone(),allOptions=$store.find('option[data-owner]').clone();
    $department.on('change',function(){var department=String(this.value||'');$owner.find('option[data-departments]').remove();allOwners.filter(function(){return String($(this).data('departments')||'').split(',').indexOf(department)!==-1;}).clone().appendTo($owner);$owner.prop('disabled',!department).val('').trigger('change');});
    $('.js-owner').on('change',function(){var owner=String(this.value||'');$store.find('option[data-owner]').remove();allOptions.filter(function(){return String($(this).data('owner'))===owner;}).clone().appendTo($store);$store.val('').trigger('change');});
    var $editStore=$('#editAccountStore'),$editAgency=$('#editAccountAgency'),$editMedia=$('#editAccountMedia'),editStores=$editStore.find('option[data-owner]').clone(),editAgencies=$editAgency.find('option[data-assistant-department]').clone(),editMedia=$editMedia.find('option[data-assistant-department]').clone();
    function fillEditStores(owner,selected){
        $editStore.find('option[data-owner]').remove();
        editStores.filter(function(){return String($(this).data('owner'))===String(owner);}).clone().appendTo($editStore);
        $editStore.val(selected||'').trigger('change.select2');
    }
    $('.account-edit').on('click',function(){
        var button=$(this),owner=String(button.data('owner-id')||''),assistantDepartment=String(button.data('assistant-department-id')||'');
        $('#editAccountForm').attr('action',button.data('action'));
        fillEditStores(owner,String(button.data('store-id')||''));
        $editAgency.find('option[data-assistant-department]').remove();
        editAgencies.filter(function(){return String($(this).data('assistant-department'))===assistantDepartment;}).clone().appendTo($editAgency);
        $editMedia.find('option[data-assistant-department]').remove();
        editMedia.filter(function(){return String($(this).data('assistant-department'))===assistantDepartment;}).clone().appendTo($editMedia);
        $editAgency.val(String(button.data('agency-id')||'')).trigger('change.select2');
        $editMedia.val(String(button.data('media-id')||'')).trigger('change.select2');
        $('#editAccountName').val(button.data('name')||'');
        $('#editAccountNumber').val(button.data('number')||'');
        $('#editAccountTimezone').val(String(button.data('timezone')||'')).trigger('change.select2');
    });
});
</script>
@endpush
