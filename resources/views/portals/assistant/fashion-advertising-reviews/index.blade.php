@extends('portal.layout')

@php
$reviewProjectDisplayName = match ($reviewProject['code'] ?? '') {
    'fuzhuang' => '单包服装',
    'baokuan-fashion' => '爆款服装',
    'baokuan-general' => '爆款百货',
    'danbao-general' => '单包百货',
    default => $reviewProject['name'],
};
@endphp

@section('page_title', $reviewProjectDisplayName.'广告费审核')

@push('styles')
<style>
.fashion-import-progress{display:none;margin-top:18px;padding:14px 15px;border:1px solid #d8e8f1;border-radius:8px;background:#f8fbfd}.fashion-import-progress.is-visible{display:block}.fashion-import-progress-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;color:#44677d;font-size:13px}.fashion-import-progress-head strong{color:#245c7d}.fashion-import-progress .progress{height:13px;margin:0;border-radius:8px;background:#dfeaf0;box-shadow:none;overflow:hidden}.fashion-import-progress .progress-bar{min-width:0;line-height:13px;transition:width .2s ease}.fashion-import-progress.is-processing .progress-bar{background-image:linear-gradient(45deg,rgba(255,255,255,.18) 25%,transparent 25%,transparent 50%,rgba(255,255,255,.18) 50%,rgba(255,255,255,.18) 75%,transparent 75%,transparent);background-size:24px 24px;animation:fashion-import-stripes .8s linear infinite}.fashion-import-error{display:none;margin-top:10px;padding:9px 11px;border-left:3px solid #dd4b39;background:#fff1ef;color:#a7382c;font-size:12px}.fashion-import-error.is-visible{display:block}@keyframes fashion-import-stripes{from{background-position:24px 0}to{background-position:0 0}}
.fashion-import-modal .modal-content{border:0;border-radius:12px;overflow:hidden}.fashion-import-modal .modal-header{padding:17px 20px;background:#edf7fc}.fashion-import-modal .modal-body{padding:22px}.fashion-import-guide{margin-bottom:16px;padding:12px 14px;border-left:4px solid #3498db;background:#f5fafd;color:#557184}.fashion-import-file{display:block;padding:25px;border:2px dashed #b8d2e3;border-radius:9px;background:#fbfdff;text-align:center;cursor:pointer}.fashion-import-file i{display:block;margin-bottom:9px;color:#27935d;font-size:34px}.fashion-import-file input{display:block;margin:13px auto 0;max-width:360px}
</style>
<link rel="stylesheet" href="{{ asset('css/assistant-advertising-review-list.css') }}?v=20261124-3">
<link rel="stylesheet" href="{{ asset('css/assistant-advertising-review-delete.css') }}?v=20261124-1">
<link rel="stylesheet" href="{{ asset('css/assistant-advertising-audit.css') }}?v=20261214">
@endpush

@section('content')
@php
    $fashion = true;
    $auditRoute = 'assistant.fashion-advertising-reviews';
    $auditProject = ['project_code' => $reviewProject['code']];
@endphp
<section class="content fashion-review-page report-review-page assistant-review-template ad-audit">
    @if(session('success'))<div class="alert alert-success"><i class="fa fa-check-circle"></i> {{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><i class="fa fa-warning"></i> {{ $errors->first() }}</div>@endif
    @include('portals.assistant.partials.advertising-audit-header')
    @if($invalidDepartmentFilter)
        <div class="alert alert-warning" role="alert">所选运营部门不在当前项目的可见范围内，请重新选择部门或重置筛选。</div>
    @endif
    <div class="box assistant-review-filter-card"><div class="box-body"><form method="get" class="review-filters review-filter"><input type="hidden" name="project_code" value="{{ $reviewProject['code'] }}">
        <div class="form-group"><label>审核状态</label><select name="status" class="form-control"><option value="">全部</option><option value="pending" @selected($filters['status']==='pending')>待审核</option><option value="approved" @selected($filters['status']==='approved')>审核通过</option><option value="rejected" @selected($filters['status']==='rejected')>审核不通过</option><option value="deleted" @selected($filters['status']==='deleted')>已删除</option></select></div>
        <div class="form-group"><label>开始日期</label><input type="date" class="form-control" name="from" value="{{ $filters['from'] }}"></div><div class="form-group"><label>结束日期</label><input type="date" class="form-control" name="to" value="{{ $filters['to'] }}"></div>
        <div class="form-group fashion-department-filter"><label>运营部门</label><select name="department_ids[]" class="form-control js-fashion-departments" multiple data-filter-multiselect data-placeholder="全部部门" data-search-placeholder="搜索运营部门" data-no-results="没有找到部门">@foreach($departments as $department)<option value="{{ $department->id }}" @selected(in_array((int)$department->id, $filters['department_ids'], true))>{{ $department->name }}</option>@endforeach</select><div class="fashion-department-filter-hint" id="fashion-department-filter-hint">支持多选和搜索，未选择时查询全部部门</div></div>
        <div class="form-group"><label>运营人员</label><select name="submitter_id" class="form-control"><option value="">全部人员</option>@foreach($submitters as $submitter)<option value="{{ $submitter->id }}" @selected($filters['submitter_id']===$submitter->id)>{{ $submitter->name ?: $submitter->username }}</option>@endforeach</select></div>
        <div class="form-group"><label>广告社媒</label><input type="text" name="media" class="form-control" value="{{ $filters['media'] }}" placeholder="输入社媒名称"></div>
        <div class="form-group"><label>账户编号</label><input type="text" name="account_number" class="form-control" value="{{ $filters['account_number'] }}" placeholder="输入账户编号"></div>
        <div class="review-filter-actions"><button class="btn btn-primary"><i class="fa fa-search"></i> 查询</button><a class="btn btn-default" href="{{ route('assistant.fashion-advertising-reviews.index', ['project_code' => $reviewProject['code']]) }}"><i class="fa fa-refresh"></i> 重置</a></div>
    </form></div></div>
    @include('portals.assistant.partials.advertising-audit-records')
    <form id="delete-report-form" method="post" style="display:none">@csrf @method('delete')</form>
@include('portals.fashion.partials.misc-fee-help-modal')
</section>
@include('portals.assistant.partials.advertising-review-delete-dialog')

<div class="modal fade fashion-import-modal" id="fashion-import-modal" tabindex="-1"><div class="modal-dialog"><form class="modal-content" method="post" enctype="multipart/form-data" action="{{route('assistant.fashion-advertising-reviews.import')}}">@csrf<input type="hidden" name="project_code" value="{{ $reviewProject['code'] }}"><div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title"><i class="fa fa-file-excel-o text-green"></i> 批量导入{{ $reviewProjectDisplayName }}广告费</h4></div><div class="modal-body"><div class="fashion-import-guide">请先下载当前项目模板，按“运营人员可选代理社媒”填写数据，并将广告截图粘贴到对应行最后一列。导入后默认审核通过；同日同运营的当前项目数据会整份覆盖。AppLovin 账号需提前绑定当前项目的运营店铺。</div><label class="fashion-import-file"><i class="fa fa-file-excel-o"></i><b>选择填写完成的 Excel 文件</b><div class="text-muted">支持 XLSX、XLS、CSV，最大 100MB</div><input type="file" name="import_file" accept=".xlsx,.xls,.csv" required></label></div><div class="modal-footer"><a class="btn btn-default pull-left" href="{{route('assistant.fashion-advertising-reviews.import-template', ['project_code' => $reviewProject['code']])}}"><i class="fa fa-download"></i> 下载模版</a><button type="button" class="btn btn-default" data-dismiss="modal">取消</button><button class="btn btn-primary"><i class="fa fa-upload"></i> 导入并默认通过</button></div></form></div></div>
@endsection

@push('scripts')
<script src="{{ asset('js/assistant-advertising-audit.js') }}?v=20261217-1"></script>
<script src="{{ asset('js/assistant-filter-multiselect.js') }}?v=20261124-1"></script>
<script src="{{ asset('js/assistant-advertising-review-delete.js') }}?v=20261124-1"></script>
<script>
(function(){var select=document.querySelector('.js-fashion-departments'),hint=document.getElementById('fashion-department-filter-hint');if(!select||!hint)return;function refresh(){var count=Array.prototype.filter.call(select.options,function(option){return option.selected;}).length;hint.innerHTML=count?('已选择 <b>'+count+'</b> 个部门'):'支持多选和搜索，未选择时查询全部部门';}select.addEventListener('change',refresh);refresh();})();
/* 批量导入：显示真实上传进度，并在上传完成后提示服务器正在解析和提审。 */
(function(){
 var modal=document.getElementById('fashion-import-modal');if(!modal)return;
 var form=modal.querySelector('form'),fileInput=form&&form.querySelector('input[name="import_file"]'),submit=form&&form.querySelector('button[type="submit"],button:not([type])');if(!form||!fileInput||!submit)return;
 var fileBox=form.querySelector('.fashion-import-file'),panel=document.createElement('div');
 panel.className='fashion-import-progress';panel.innerHTML='<div class="fashion-import-progress-head"><strong data-import-status>准备上传</strong><span data-import-percent>0%</span></div><div class="progress"><div class="progress-bar progress-bar-primary" role="progressbar" style="width:0%"></div></div><div class="fashion-import-error" data-import-error></div>';
 if(fileBox)fileBox.insertAdjacentElement('afterend',panel);
 var bar=panel.querySelector('.progress-bar'),status=panel.querySelector('[data-import-status]'),percent=panel.querySelector('[data-import-percent]'),error=panel.querySelector('[data-import-error]'),original=submit.innerHTML;
 function update(value,label){value=Math.max(0,Math.min(100,Math.round(value)));bar.style.width=value+'%';bar.setAttribute('aria-valuenow',String(value));percent.textContent=value+'%';if(label)status.textContent=label;}
 function fail(message){panel.classList.remove('is-processing');error.textContent=message||'导入失败，请检查文件后重试。';error.classList.add('is-visible');status.textContent='导入失败';bar.className='progress-bar progress-bar-danger';submit.disabled=false;submit.innerHTML=original;fileInput.disabled=false;}
 form.addEventListener('submit',function(event){
  event.preventDefault();if(!fileInput.files||!fileInput.files[0]){fileInput.focus();return;}
  panel.classList.add('is-visible');panel.classList.remove('is-processing');error.classList.remove('is-visible');bar.className='progress-bar progress-bar-primary';update(0,'正在上传文件');submit.disabled=true;fileInput.disabled=false;submit.innerHTML='<i class="fa fa-spinner fa-spin"></i> 正在导入';
  var request=new XMLHttpRequest();request.open('POST',form.action,true);request.setRequestHeader('Accept','application/json');request.setRequestHeader('X-Requested-With','XMLHttpRequest');
  request.upload.addEventListener('progress',function(e){if(e.lengthComputable)update(Math.min(90,e.loaded/e.total*90),'正在上传文件');});
  request.upload.addEventListener('load',function(){panel.classList.add('is-processing');update(92,'文件已上传，正在解析并提审');});
  request.addEventListener('load',function(){var data={};try{data=JSON.parse(request.responseText||'{}');}catch(ignore){}if(request.status>=200&&request.status<300&&data.ok){panel.classList.remove('is-processing');bar.className='progress-bar progress-bar-success';update(100,'导入并提审完成');submit.innerHTML='<i class="fa fa-check"></i> 已完成';window.setTimeout(function(){window.location.href=data.redirect_url||window.location.href;},500);return;}var message=data.message;if(data.errors&&data.errors.import_file)message=data.errors.import_file[0];fail(message||('导入请求失败（HTTP '+request.status+'）'));});
  request.addEventListener('error',function(){fail('网络连接中断，文件未能完成导入。');});request.addEventListener('timeout',function(){fail('导入处理超时，请稍后重试。');});request.timeout=600000;request.send(new FormData(form));
 });
 if(window.jQuery)jQuery(modal).on('hidden.bs.modal',function(){if(submit.disabled)return;panel.classList.remove('is-visible','is-processing');error.classList.remove('is-visible');bar.className='progress-bar progress-bar-primary';update(0,'准备上传');});
})();
</script>
@endpush
