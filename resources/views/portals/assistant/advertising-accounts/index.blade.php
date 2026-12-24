@extends('portal.layout')
@section('page_title', '广告账号')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/frontend-list-template.css') }}?v=20261204-2">
<link rel="stylesheet" href="{{ asset('vendor/laravel-admin/AdminLTE/plugins/select2/select2.min.css') }}">
<style>
.advertising-account-page{padding:15px}.account-card{border:1px solid #dce8f0;border-radius:9px;background:#fff;box-shadow:0 3px 12px rgba(41,86,116,.06)}.account-filter{padding:18px 20px;margin-bottom:15px}.account-filter-grid{display:grid;grid-template-columns:repeat(4,minmax(190px,1fr));gap:14px 18px}.account-filter label,.account-form label{display:block;color:#35566d;font-size:13px;font-weight:600}.account-filter .form-control:not(.select2-hidden-accessible),.account-filter .select2-selection,.account-form .form-control:not(.select2-hidden-accessible),.account-form .select2-selection{height:38px!important;border-color:#c9dce8!important;border-radius:6px!important}.select2-selection__rendered{line-height:36px!important}.select2-selection__arrow{height:36px!important}.account-actions,.account-toolbar-actions{display:flex;justify-content:flex-end;gap:9px;margin-top:14px}.account-toolbar{display:flex;justify-content:space-between;align-items:center;padding:13px 18px;border-bottom:1px solid #e2edf3}.account-toolbar-actions{margin:0}.account-scroll{overflow:auto}.account-table{width:100%;min-width:1280px;margin:0;border-collapse:separate;border-spacing:0}.account-table th{white-space:nowrap;background:#eaf4fa;color:#345c75;text-align:center;padding:11px 12px;border-right:1px solid #dce8ef}.account-table td{padding:12px;vertical-align:middle;border-right:1px solid #e7eef3;border-bottom:1px solid #e7eef3;text-align:center}.account-table tbody tr:nth-child(even) td{background:#f5faff}.account-table tbody tr:hover td{background:#eaf6fc}.account-table .operator{min-width:145px;font-weight:600;color:#275d80}.account-table .department{min-width:210px;white-space:normal;line-height:1.6}.account-table .wide{min-width:190px}.account-table .timezone{white-space:nowrap;color:#287da9;font-weight:600}.account-table .muted{color:#9aabb7}.account-pagination{padding:0 18px;border-top:1px solid #e5edf3}.modal-account .modal-content{border-radius:9px;overflow:hidden}.modal-account .modal-header{padding:16px 20px;border-bottom:1px solid #e5edf3}.modal-account .modal-body{padding:20px}.account-form-grid{display:grid;grid-template-columns:1fr 1fr;gap:15px 18px}.account-form-grid .full{grid-column:1/-1}.field-help{display:block;margin-top:5px;color:#8a9ca9;font-size:12px}.account-import-dropzone{position:relative;display:flex;min-height:176px;align-items:center;justify-content:center;gap:7px;padding:22px;border:1px dashed #aebfcb;border-radius:5px;background:#fafcfd;color:#567188;cursor:pointer;flex-direction:column;text-align:center;transition:.15s ease}.account-import-dropzone:hover,.account-import-dropzone.is-dragover{border-color:#3992c7;background:#f2f9fd;color:#267aab}.account-import-dropzone.is-filled{border-style:solid;border-color:#7dbd9b;background:#f5fbf7}.account-import-dropzone input{position:absolute;width:1px;height:1px;opacity:0;overflow:hidden}.account-import-dropzone>.fa{font-size:28px}.account-import-dropzone strong{color:#38556d}.account-import-dropzone span{font-size:12px}.account-import-dropzone em{min-height:18px;color:#23704b;font-style:normal;font-weight:600}.account-import-template{display:inline-block;margin-top:12px;color:#337ab7}.import-warnings{max-height:180px;overflow:auto;margin-top:10px}@media(max-width:1000px){.account-filter-grid{grid-template-columns:repeat(2,1fr)}}@media(max-width:650px){.account-filter-grid,.account-form-grid{grid-template-columns:1fr}.account-form-grid .full{grid-column:auto}.account-toolbar{align-items:flex-start;gap:10px;flex-direction:column}.account-toolbar-actions{width:100%}}

.account-similar {display:block;color:#975900;font-size:12px;line-height:1.6;overflow-wrap:anywhere;white-space:normal}
.account-table .account-similar {margin-top:4px}
.account-similar-bar {display:flex;gap:12px;align-items:center;flex-wrap:wrap;padding:10px 16px;background:#fff7e6;color:#875200}
.account-similar-bar a {font-weight:600}
.account-table .account-delete {background:#fff;color:#ba3434;border-color:#efcece;margin-left:5px}
.account-table .account-delete:hover {background:#fff0f0}
.account-table .account-controls {white-space:nowrap;min-width:130px}
#deleteAccountModal strong {display:block;overflow-wrap:anywhere;margin-bottom:10px}
.account-review {width:min(880px,94vw);padding:20px;color:#25445a;border:0;border-radius:12px;max-height:85vh;overflow:auto}
.account-review::backdrop {background:rgba(13,36,56,.48)}
.account-review h4 {margin:0 0 12px;font-weight:600}
.account-review p,.account-review td {overflow-wrap:anywhere}
.account-review .review-summary-line {padding:12px;background:#eef6fc;border-radius:6px}
.account-review .review-buttons {display:flex;justify-content:flex-end;gap:10px;margin-top:16px}
.account-review table {min-width:640px}
.account-review th {background:#eff5fa}
.account-review td:nth-child(2) {max-width:240px}
</style>
<style>@media(min-width:1200px){.account-filter-grid{grid-template-columns:repeat(5,minmax(165px,1fr))}}.account-table{min-width:1460px}</style>
<style>
.account-select-field{min-width:0;font-weight:600}
.account-table .account-check-cell{width:48px;min-width:48px;padding-left:8px;padding-right:8px}.account-table .account-check-cell input{width:16px;height:16px;vertical-align:middle;cursor:pointer}.account-batch-delete{display:none}.account-batch-delete.is-visible{display:inline-block}
.account-select-field>label{margin-bottom:0}
.account-select-field select.select2-hidden-accessible{pointer-events:none}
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
<section class="content-header"><h1>广告账号 <small>统一维护账号资料和时区，不关联运营人员</small></h1></section>
<div class="modal fade" id="deleteAccountModal" tabindex="-1" role="dialog" aria-labelledby="deleteAccountTitle">
    <div class="modal-dialog"><form class="modal-content" method="post">
        @csrf
        @method('DELETE')
        <input type="hidden" name="assistant_department_id" value="{{ $selectedAssistantDepartment->id }}">
        <input type="hidden" name="account_number">
        <div class="modal-header"><h4 id="deleteAccountTitle" class="modal-title">{{ __('advertising.delete_confirm') }}</h4></div>
        <div class="modal-body"><strong></strong>{{ __('advertising.delete_body') }}</div>
        <div class="modal-footer">
            <button class="btn btn-default" type="button" data-dismiss="modal">{{ __('advertising.cancel') }}</button>
            <button class="btn btn-danger" type="submit">{{ __('advertising.delete') }}</button>
        </div>
    </form></div>
</div>
<section class="content advertising-account-page">
    @if(session('success'))<div class="alert alert-success"><i class="fa fa-check-circle"></i> {{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><i class="fa fa-exclamation-circle"></i> {{ $errors->first() }}</div>@endif
    @if(session('import_warnings'))<div class="alert alert-warning import-warnings"><strong>部分数据未导入：</strong><br>@foreach(session('import_warnings') as $warning){{ $warning }}<br>@endforeach</div>@endif

    <form method="get" action="{{ route('assistant.advertising-accounts.index') }}" class="account-card account-filter">
        @if($exceptionsOnly)<input type="hidden" name="exceptions" value="1">@endif
        @if($similarOnly)<input type="hidden" name="similar" value="1">@endif
        <div class="account-filter-grid">
            @if($user->isAdministrator() || $assistantDepartments->count() > 1)
                <div class="account-select-field">
                    <label for="accountDepartmentFilter">助理部门</label>
                    <select id="accountDepartmentFilter" class="form-control js-select" name="assistant_department_id">@foreach($assistantDepartments as $department)<option value="{{ $department->id }}" @selected($department->id===$selectedAssistantDepartment->id)>{{ $department->name }}</option>@endforeach</select>
                </div>
            @else
                <input type="hidden" name="assistant_department_id" value="{{ $selectedAssistantDepartment->id }}">
            @endif
            <div class="account-select-field">
                <label for="accountAgencyFilter">代理</label>
                <select class="form-control js-select" id="accountAgencyFilter" name="agency"><option value="">全部代理</option>@foreach($agencies->pluck('name')->filter()->unique()->sort()->values() as $agencyName)<option value="{{ $agencyName }}" @selected($agencyFilter===$agencyName)>{{ $agencyName }}</option>@endforeach</select>
            </div>
            <div class="account-select-field">
                <label for="accountMediaFilter">社媒</label>
                <select class="form-control js-select" id="accountMediaFilter" name="media"><option value="">全部社媒</option>@foreach($mediaOptions->pluck('name')->filter()->unique()->sort()->values() as $mediaName)<option value="{{ $mediaName }}" @selected($mediaFilter===$mediaName)>{{ $mediaName }}</option>@endforeach</select>
            </div>
            <label>账号搜索<input class="form-control" name="keyword" value="{{ $keyword }}" placeholder="账号名称或账号编号"></label>
        </div>
        <div class="account-actions"><button class="btn btn-primary" type="submit"><i class="fa fa-search"></i> 查询</button><a class="btn btn-default" href="{{ route('assistant.advertising-accounts.index', ['assistant_department_id'=>$selectedAssistantDepartment->id]) }}"><i class="fa fa-refresh"></i> 重置</a></div>
    </form>

    <div class="account-card">
    <form id="batchDeleteAccountsForm" method="post" action="{{ route('assistant.advertising-accounts.destroy-batch') }}">
        @csrf
        @method('DELETE')
        <input type="hidden" name="assistant_department_id" value="{{ $selectedAssistantDepartment->id }}">
        <div class="account-toolbar"><div><strong>广告账号列表</strong><span class="text-muted">　共 {{ $accounts->total() }} 条记录</span></div><div class="account-toolbar-actions">
            <a class="btn btn-default" href="{{ route('assistant.advertising-accounts.index', ['assistant_department_id' => $selectedAssistantDepartment->id, 'exceptions' => (int)!$exceptionsOnly]) }}">
                <i class="fa fa-exclamation-circle"></i> {{ __('advertising.review_'.($exceptionsOnly ? 'unfilter' : 'exceptions')) }}
            </a>
            @unless($checkHistory)
                <a class="btn btn-default" href="{{ request()->fullUrlWithQuery(['check_history' => 1]) }}"><i class="fa fa-search"></i> {{ __('advertising.check_history') }}</a>
            @endunless
            <button type="submit" class="btn btn-danger account-batch-delete" disabled><i class="fa fa-trash-o"></i> 批量删除 <span class="account-batch-count">0</span></button><a class="btn btn-default" href="{{ route('assistant.advertising-accounts.export', ['assistant_department_id'=>$selectedAssistantDepartment->id,'agency'=>$agencyFilter,'media'=>$mediaFilter,'keyword'=>$keyword,'similar'=>(int)$similarOnly,'exceptions'=>(int)$exceptionsOnly]) }}"><i class="fa fa-download"></i> 导出账号</a><button class="btn btn-primary" type="button" data-toggle="modal" data-target="#addAccountModal"><i class="fa fa-plus"></i> 添加账号</button><button class="btn btn-success" type="button" data-toggle="modal" data-target="#importAccountModal"><i class="fa fa-upload"></i> 导入账号</button></div></div>
        @if($similarCount || $similarOnly)
            <div class="account-similar-bar">
                <span><i class="fa fa-clone"></i> {{ __('advertising.similar_count', ['count' => $similarCount]) }}</span>
                <a href="{{ route('assistant.advertising-accounts.index', ['assistant_department_id' => $selectedAssistantDepartment->id, 'similar' => (int)!$similarOnly]) }}">
                    {{ $similarOnly ? __('advertising.all_accounts') : __('advertising.similar_only') }}
                </a>
            </div>
        @endif
        <div class="account-scroll"><table class="account-table"><thead><tr><th class="account-check-cell"><input type="checkbox" id="selectAllAccounts" aria-label="全选当前页广告账号"></th><th>代理</th><th>社媒</th><th>账号名称</th><th>账号编号</th><th>时区</th>
            @if($checkHistory)<th>{{ __('advertising.approved_history') }}</th>@endif
            <th>操作</th></tr></thead><tbody>
        @forelse($accounts as $account)
            <tr><td class="account-check-cell"><input type="checkbox" class="account-row-check" name="account_ids[]" value="{{ $account->id }}" aria-label="选择 {{ $account->account_name }}"></td><td>{{ $account->agency }}</td><td>{{ $account->media }}</td><td class="wide">{{ $account->account_name }}</td><td class="wide">{{ $account->account_number }}
                @isset($similarNumbers[$account->id])
                    <a class="account-similar" href="{{ route('assistant.advertising-accounts.index', ['assistant_department_id' => $selectedAssistantDepartment->id, 'keyword' => $account->account_number, 'similar' => 1]) }}">
                        <i class="fa fa-exclamation-triangle"></i> {{ __('advertising.similar') }} · {{ $similarNumbers[$account->id] }}
                    </a>
                @endisset
            </td><td class="timezone">{{ $account->timezone ? 'UTC'.$account->timezone : '—' }}</td>
            @if($checkHistory)
                @php($review = $reviews[$account->id] ?? null)
                @php($history = $review['history'] ?? null)
                <td>
                    @if($history)
                        <a href="{{ route('assistant.advertising-spend-summary.index', ['date_from' => $history['latest'], 'date_to' => $history['latest'], 'account_number' => trim($account->account_number), 'exact_account' => 1]) }}">
                            {{ $history['latest'] }} <i class="fa fa-angle-right"></i>
                        </a>
                    @endif
                    @if(!empty($review['reason']))
                        <div class="account-similar">{{ __('advertising.review_'.$review['reason']) }}</div>
                        <button type="button" class="btn btn-xs btn-warning" data-review-dialog="account-review-{{ $account->id }}">
                            <i class="fa fa-search"></i> {{ __('advertising.review_open') }}
                        </button>
                    @endif
                </td>
            @endif
            <td class="account-controls"><button id="account-edit-{{ $account->id }}" type="button" class="btn btn-xs btn-primary account-edit" data-toggle="modal" data-target="#editAccountModal" data-action="{{ route('assistant.advertising-accounts.update',$account) }}" data-assistant-department-id="{{ $account->assistant_department_id }}" data-agency-id="{{ $account->advertising_agency_id }}" data-media-id="{{ $account->advertising_media_id }}" data-name="{{ $account->account_name }}" data-number="{{ $account->account_number }}" data-timezone="{{ $account->timezone }}"><i class="fa fa-pencil"></i> 编辑</button>
                <button type="button" class="btn btn-xs account-delete" data-toggle="modal" data-target="#deleteAccountModal"
                    data-action="{{ route('assistant.advertising-accounts.destroy', $account) }}" data-number="{{ $account->account_number }}"
                    data-name="{{ $account->account_name }}" data-media="{{ $account->media }}">
                    <i class="fa fa-trash-o"></i> {{ __('advertising.delete') }}
                </button>
            </td></tr>
        @empty<tr><td colspan="{{ $checkHistory ? 8 : 7 }}" class="muted" style="padding:45px">没有符合筛选条件的广告账号</td></tr>@endforelse
        </tbody></table></div>
    </form>
        <div class="account-pagination">@include('portals.assistant.partials.advertising-template-pagination', ['paginator'=>$accounts,'unit'=>'条账号','perPageOptions'=>[20,50,100]])</div>
    </div>
    @if($checkHistory)
        @foreach($accounts as $account)
            @if(!empty($reviews[$account->id]['reason']))
                @include('portals.assistant.partials.advertising-account-review', ['review' => $reviews[$account->id]])
            @endif
        @endforeach
    @endif
</section>

<div class="modal fade modal-account" id="addAccountModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" action="{{ route('assistant.advertising-accounts.store') }}" class="modal-content">@csrf<input type="hidden" name="assistant_department_id" value="{{ $selectedAssistantDepartment->id }}"><div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title"><i class="fa fa-plus-circle text-primary"></i> 添加广告账号</h4></div><div class="modal-body"><div class="account-form account-form-grid">
    <div class="account-select-field">
        <label for="addAccountAgency">代理 *</label>
        <select id="addAccountAgency" name="advertising_agency_id" class="form-control js-modal-select js-agency" required><option value="">请选择代理</option>@foreach($agencies->unique('name') as $agency)<option value="{{ $agency->id }}">{{ $agency->name }}</option>@endforeach</select><small class="field-help">来源：助理系统代理配置</small>
    </div>
    <div class="account-select-field">
        <label for="addAccountMedia">社媒 *</label>
        <select id="addAccountMedia" name="advertising_media_id" class="form-control js-modal-select js-media" required><option value="">请选择社媒</option>@foreach($mediaOptions as $media)<option value="{{ $media->id }}">{{ $media->name }}</option>@endforeach</select><small class="field-help">来源：助理系统社媒配置</small>
    </div>
    <label>账号名称 *<input class="form-control" name="account_name" maxlength="191" required></label><label>账号编号 *<input class="form-control" name="account_number" maxlength="191" required></label>
    <div class="account-select-field">
        <label for="addAccountTimezone">时区（可不填）</label>
        <select id="addAccountTimezone" name="timezone" class="form-control js-modal-select"><option value="">暂不填写</option>@foreach($timezones as $timezone)<option value="{{ $timezone }}">UTC{{ $timezone }}</option>@endforeach</select><small class="field-help">未填写时列表不显示时区。</small>
    </div>
    </div></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">取消</button><button class="btn btn-primary" type="submit"><i class="fa fa-save"></i> 保存账号</button></div></form></div></div>

<div class="modal fade modal-account" id="editAccountModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" class="modal-content" id="editAccountForm">@csrf @method('PUT')<input type="hidden" name="assistant_department_id" value="{{ $selectedAssistantDepartment->id }}"><div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title"><i class="fa fa-pencil text-primary"></i> 编辑广告账号</h4></div><div class="modal-body"><div class="account-form account-form-grid">
    <div class="account-select-field">
        <label for="editAccountAgency">代理 *</label>
        <select name="advertising_agency_id" id="editAccountAgency" class="form-control js-edit-select" required><option value="">请选择代理</option>@foreach($editAgencies as $agency)<option value="{{ $agency->id }}" data-assistant-department="{{ $agency->assistant_department_id }}">{{ $agency->name }}</option>@endforeach</select>
    </div>
    <div class="account-select-field">
        <label for="editAccountMedia">社媒 *</label>
        <select name="advertising_media_id" id="editAccountMedia" class="form-control js-edit-select" required><option value="">请选择社媒</option>@foreach($editMediaOptions as $media)<option value="{{ $media->id }}" data-assistant-department="{{ $media->assistant_department_id }}">{{ $media->name }}</option>@endforeach</select>
    </div>
    <label>账号名称 *<input class="form-control" id="editAccountName" name="account_name" maxlength="191" required></label>
    <label>账号编号 *<input class="form-control" id="editAccountNumber" name="account_number" maxlength="191" required></label>
    <div class="account-select-field">
        <label for="editAccountTimezone">时区（可不填）</label>
        <select name="timezone" id="editAccountTimezone" class="form-control js-edit-select"><option value="">暂不填写</option>@foreach($timezones as $timezone)<option value="{{ $timezone }}">UTC{{ $timezone }}</option>@endforeach</select><small class="field-help">修改后，运营端下次填写该账号时会自动带出新时区。</small>
    </div>
    </div></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">取消</button><button class="btn btn-primary" type="submit"><i class="fa fa-save"></i> 保存修改</button></div></form></div></div>

<div class="modal fade modal-account" id="importAccountModal" tabindex="-1"><div class="modal-dialog"><form method="post" enctype="multipart/form-data" action="{{ route('assistant.advertising-accounts.import') }}" class="modal-content">@csrf<input type="hidden" name="assistant_department_id" value="{{ $selectedAssistantDepartment->id }}"><div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title"><i class="fa fa-upload text-success"></i> 导入广告账号</h4></div><div class="modal-body"><p class="text-muted">广告账号不关联运营人员；时区可留空，相同账号编号再次导入会更新现有账号。</p><label class="account-import-dropzone" for="accountImportFile"><input id="accountImportFile" type="file" name="import_file" accept=".xlsx,.xls" required><i class="fa fa-cloud-upload"></i><strong>点击选择或拖拽 Excel 文件到这里</strong><span>支持 XLSX、XLS 格式，文件最大 20MB</span><em id="accountImportFileName"></em></label><a class="account-import-template" href="{{ route('assistant.advertising-accounts.import-template') }}"><i class="fa fa-file-excel-o"></i> 下载导入模板（XLSX）</a></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">取消</button><button class="btn btn-success" type="submit"><i class="fa fa-upload"></i> 确认导入</button></div></form></div></div>
@endsection

@push('scripts')
<script src="{{ asset('vendor/laravel-admin/AdminLTE/plugins/select2/select2.full.min.js') }}"></script>
<script>
$(function(){
    $('[data-review-dialog]').on('click', function(){
        document.getElementById(this.dataset.reviewDialog).showModal();
    });
    $('.account-review [data-edit-id]').on('click', function(){
        this.closest('dialog').close();
        document.getElementById(this.dataset.editId).click();
    });
    $('#deleteAccountModal').on('show.bs.modal', function(event){
        var data = event.relatedTarget.dataset;
        $(this).find('form').attr('action', data.action);
        $(this).find('[name="account_number"]').val(data.number);
        $(this).find('strong').text([data.name, data.media, data.number].join(' · '));
    });

    var $batchForm=$('#batchDeleteAccountsForm'), $accountChecks=$batchForm.find('.account-row-check'), $selectAll=$('#selectAllAccounts'), $batchButton=$batchForm.find('.account-batch-delete');
    function syncBatchDelete(){
        var selected=$accountChecks.filter(':checked').length;
        $batchButton.prop('disabled', selected===0).toggleClass('is-visible', selected>0).find('.account-batch-count').text(selected);
        $selectAll.prop('checked', $accountChecks.length>0 && selected===$accountChecks.length).prop('indeterminate', selected>0 && selected<$accountChecks.length);
    }
    $selectAll.on('change', function(){ $accountChecks.prop('checked', this.checked); syncBatchDelete(); });
    $accountChecks.on('change', syncBatchDelete);
    $batchForm.on('submit', function(event){
        var selected=$accountChecks.filter(':checked').length;
        if (!selected || !window.confirm('确定要停用选中的 '+selected+' 个广告账号吗？历史提报记录会保留。')) event.preventDefault();
    });
    syncBatchDelete();

    var numberGroups = @json($numberGroups);
    $('#addAccountModal, #editAccountModal').each(function(){
        var input = $(this).find('[name="account_number"]');
        var hint = $('<small class="account-similar" aria-live="polite"></small>').insertAfter(input);
        function checkNumber(){
            var value = input.val().trim();
            var digits = value.replace(/[\s\-‐‑–—−－]+/g, '');
            var group = numberGroups['n' + digits] || [];
            var others = group.filter(function(number){ return number !== value && number !== input.attr('data-original'); });
            if (!input.attr('data-original') && group.indexOf(value) !== -1) {
                hint.text(@json(__('advertising.exists_update')));
            } else {
                hint.text(others.length ? @json(__('advertising.similar')) + ' · ' + others.join('、') : '');
            }
        }
        input.on('input', checkNumber);
        $(this).on('shown.bs.modal', checkNumber);
    });
    var selectLanguage={noResults:function(){return '没有匹配选项';}};
    $('.js-select').select2({width:'100%',dropdownCssClass:'advertising-account-select-dropdown',language:selectLanguage});
    $('.js-modal-select').select2({width:'100%',dropdownParent:$('#addAccountModal'),dropdownCssClass:'advertising-account-select-dropdown',language:selectLanguage});
    $('.js-edit-select').select2({width:'100%',dropdownParent:$('#editAccountModal'),dropdownCssClass:'advertising-account-select-dropdown',language:selectLanguage});
    $('.account-select-field > label').on('click', function(event){
        var field = this.control;
        if (field && $(field).data('select2')) {
            event.preventDefault();
            $(field).select2('open');
        }
    });
    var $importFile=$('#accountImportFile'),$importZone=$('.account-import-dropzone'),$importName=$('#accountImportFileName');
    $importFile.on('change',function(){var name=this.files&&this.files[0]?this.files[0].name:'';$importName.text(name ? '已选择：'+name : '');$importZone.toggleClass('is-filled',!!name);});
    $importZone.on('dragenter dragover',function(event){event.preventDefault();$importZone.addClass('is-dragover');}).on('dragleave',function(event){event.preventDefault();$importZone.removeClass('is-dragover');}).on('drop',function(event){event.preventDefault();$importZone.removeClass('is-dragover');var files=event.originalEvent.dataTransfer.files;if(files&&files.length){$importFile[0].files=files;$importFile.trigger('change');}});
    $('#importAccountModal').on('hidden.bs.modal',function(){$importFile.val('').trigger('change');});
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
    var $editAgency=$('#editAccountAgency'),$editMedia=$('#editAccountMedia'),editAgencies=$editAgency.find('option[data-assistant-department]').clone(),editMedia=$editMedia.find('option[data-assistant-department]').clone();
    $('.account-edit').on('click',function(){
        var button=$(this),assistantDepartment=String(button.data('assistant-department-id')||'');
        $('#editAccountForm').attr('action',button.data('action'));
        $editAgency.find('option[data-assistant-department]').remove();
        editAgencies.filter(function(){return String($(this).data('assistant-department'))===assistantDepartment;}).clone().appendTo($editAgency);
        $editMedia.find('option[data-assistant-department]').remove();
        editMedia.filter(function(){return String($(this).data('assistant-department'))===assistantDepartment;}).clone().appendTo($editMedia);
        $editAgency.val(String(button.data('agency-id')||'')).trigger('change.select2');
        $editMedia.val(String(button.data('media-id')||'')).trigger('change.select2');
        $('#editAccountName').val(button.data('name')||'');
        $('#editAccountNumber').attr('data-original',this.dataset.number).val(this.dataset.number).trigger('input');
        $('#editAccountTimezone').val(String(button.data('timezone')||'')).trigger('change.select2');
    });
});
</script>
@endpush
