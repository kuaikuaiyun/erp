@extends('portal.layout')
@section('page_title', 'AppLovin账号消耗')
@include('portals.operation.daily-submissions.partials.template-assets')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/applovin-account-spend.css') }}?v=20261214-3">
@endpush

@section('content')
<section class="content-header"><h1>AppLovin账号消耗 <small>汇总单包服装运营系统已提交的 AppLovin 广告费用</small></h1></section>
<section class="content daily-submission-template-page al-spend">
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<div class="al-layout">
    <form method="get" class="al-filters">
        <div class="form-group"><label>运营部门</label><select class="form-control" name="department_id"><option value="">全部部门</option>@foreach($departments as $id => $name)<option value="{{ $id }}" @selected($departmentId===$id)>{{ $name }}</option>@endforeach</select></div>
        <div class="form-group"><label>运营人员</label><select class="form-control" name="operator_id"><option value="">全部人员</option>@foreach($operators as $id => $name)<option value="{{ $id }}" @selected($operatorId===$id)>{{ $name }}</option>@endforeach</select></div>
        <div class="form-group"><label>代理</label><select class="form-control" name="agency"><option value="">全部代理</option>@foreach($agencyOptions as $agencyOption)<option value="{{ $agencyOption }}" @selected($agency===$agencyOption)>{{ $agencyOption }}</option>@endforeach</select></div>
        <div class="form-group"><label>广告账号</label><input class="form-control" name="account_name" value="{{ $accountName }}" placeholder="输入广告账号"></div>
        <div class="form-group"><label>账号编号</label><input class="form-control" name="account_number" value="{{ $accountNumber }}" placeholder="输入账号编号"></div>
        <div class="form-group"><label>累计消耗范围($)</label><div class="spend-range-inputs"><input class="form-control" type="number" min="0" step="0.01" name="min_spend" value="{{ $minSpend }}" placeholder="最低金额"><span>至</span><input class="form-control" type="number" min="0" step="0.01" name="max_spend" value="{{ $maxSpend }}" placeholder="最高金额"></div></div>
        <div class="form-group"><label>账户限额/风控等因素</label><select class="form-control" name="risk_status"><option value="">全部</option><option value="filled" @selected($riskStatus==='filled')>已填写</option><option value="empty" @selected($riskStatus==='empty')>未填写</option></select></div>
        <div class="form-group"><label>是否挂户</label><select class="form-control" name="attachment_status[]" multiple data-filter-multiselect data-placeholder="全部状态" data-search-placeholder="搜索挂户状态" data-select-all-text="全选" data-clear-text="清空选择"><option value="1" @selected(in_array('1',$attachmentStatuses,true))>是</option><option value="0" @selected(in_array('0',$attachmentStatuses,true))>否</option><option value="unset" @selected(in_array('unset',$attachmentStatuses,true))>未设置</option></select></div>
        <div class="al-actions">
            <button class="btn btn-primary"><i class="fa fa-search"></i> 筛选</button>
            <a class="btn btn-default" href="{{ route('fashion.applovin-spends.index') }}">重置</a>
        </div>
    </form>

    @include('portals.partials.applovin-account-list', [
        'review' => false, 'routePrefix' => 'fashion',
        'screenshotRoute' => 'fashion.applovin-spends.screenshot',
        'emptyMessage' => '暂无服装 AppLovin 广告费用数据'
    ])
    @if($accounts->hasPages())<div class="pager-wrap">@if($accounts->onFirstPage())<span class="disabled">‹</span>@else<a href="{{ $accounts->previousPageUrl() }}">‹</a>@endif @for($p=max(1,$accounts->currentPage()-2);$p<=min($accounts->lastPage(),$accounts->currentPage()+2);$p++) @if($p===$accounts->currentPage())<span class="active">{{ $p }}</span>@else<a href="{{ $accounts->url($p) }}">{{ $p }}</a>@endif @endfor @if($accounts->hasMorePages())<a href="{{ $accounts->nextPageUrl() }}">›</a>@else<span class="disabled">›</span>@endif</div>@endif
</div>
<div class="modal fade" id="spend-upload-modal" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><form method="post" enctype="multipart/form-data" action="{{ route('fashion.applovin-spends.screenshot.upload') }}">@csrf<input type="hidden" name="account_key" id="upload-account-key"><div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">上传是否有礼金图</h4></div><div class="modal-body"><label class="upload-drop" id="upload-drop" tabindex="0"><i class="fa fa-cloud-upload"></i><div>拖拽图片到这里、粘贴图片，或点击选择文件</div><button type="button" class="upload-paste-btn" id="upload-paste-btn"><i class="fa fa-clipboard"></i> 粘贴图片 <kbd>Ctrl+V</kbd></button><input id="upload-file" type="file" name="screenshot" accept="image/jpeg,image/png,image/webp" required><div class="upload-file-name" id="upload-file-name"></div></label><div class="upload-help">仅支持 JPG、PNG、WEBP，单张最大 5 MB。</div></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">取消</button><button class="btn btn-primary"><i class="fa fa-check"></i> 确认使用</button></div></form></div></div></div>
<div class="modal fade gift-example-modal" id="gift-example-modal" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content"><div class="modal-header"><button type="button" class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">上传图片示例</h4></div><div class="modal-body"><p><i class="fa fa-info-circle"></i> 请上传能清晰显示礼金（Ad credit / Promo ad credit）及金额的完整截图。</p><img class="gift-example-image" src="{{ asset('assets/erp/images/applovin-gift-upload-example.jpg') }}" alt="AppLovin 礼金图片上传示例"></div></div></div></div>
</section>
@endsection
@push('scripts')
<script>(function(){var modal=document.getElementById('spend-upload-modal'),key=document.getElementById('upload-account-key'),input=document.getElementById('upload-file'),drop=document.getElementById('upload-drop'),paste=document.getElementById('upload-paste-btn'),name=document.getElementById('upload-file-name');document.addEventListener('click',function(e){var b=e.target.closest('.js-upload-open');if(!b)return;key.value=b.dataset.key;input.value='';name.textContent='';});function show(){name.textContent=input.files.length?input.files[0].name:'';}input.addEventListener('change',show);drop.addEventListener('click',function(e){if(e.target.closest('#upload-paste-btn')||e.target===input)return;e.preventDefault();input.click();});paste.addEventListener('click',function(e){e.preventDefault();e.stopPropagation();drop.focus();});['dragenter','dragover'].forEach(function(x){drop.addEventListener(x,function(e){e.preventDefault();drop.classList.add('drag');});});['dragleave','drop'].forEach(function(x){drop.addEventListener(x,function(e){e.preventDefault();drop.classList.remove('drag');});});drop.addEventListener('drop',function(e){if(e.dataTransfer.files.length){input.files=e.dataTransfer.files;show();}});document.addEventListener('paste',function(e){if(!modal.classList.contains('in'))return;var items=e.clipboardData&&e.clipboardData.items;for(var i=0;items&&i<items.length;i++)if(items[i].type.indexOf('image/')===0){var dt=new DataTransfer();dt.items.add(items[i].getAsFile());input.files=dt.files;show();break;}});})();</script>
@endpush
