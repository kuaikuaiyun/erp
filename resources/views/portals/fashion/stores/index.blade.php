@extends('portal.layout')
@php
    $operationRoute = ($operationProject['route'] ?? 'fashion').'.stores';
    $usesBaokuanStoreTemplate = in_array($operationProject['code'] ?? null, ['baokuan-general', 'danbao-general', 'fuzhuang', 'baokuan-fashion'], true);
    $storeCopy = 'store_management.baokuan_list.';
    $syncCopy = fn ($key) => __('store_management.order_sync.'.$key, [], 'zh-CN');
@endphp
@section('page_title', $usesBaokuanStoreTemplate ? __('store_management.page_title') : '店铺列表')
@push('styles')
<style>
.fashion-store-box{border:0;border-radius:12px;box-shadow:0 5px 20px rgba(28,64,91,.09);overflow:hidden}.store-filter{display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap}.store-filter .form-group{margin:0}.store-filter label{display:block;color:#526f84;font-size:12px;font-weight:700;margin-bottom:6px}.store-filter .form-control,.store-filter .btn{height:38px;border-radius:7px}.store-filter .form-control{min-width:160px;border-color:#d3e1ea;box-shadow:none}.store-filter .store-search{min-width:245px}.fashion-store-table{min-width:1050px;margin:0}.fashion-store-table th{background:#e8f2f8;color:#2d536e;text-align:center;white-space:nowrap;font-size:13px}.fashion-store-table td{vertical-align:middle!important;padding:15px 12px!important}.store-name{font-weight:700;color:#174c70;font-size:14px}.store-domain{margin-top:3px;color:#6d879a;font-size:12px}.builder-label{display:inline-block;padding:5px 10px;border-radius:12px;background:#e7f2fb;color:#2677a8;font-weight:700}.builder-label.shopline{background:#e7f7ef;color:#14815c}.credential-state{display:inline-block;padding:5px 10px;border-radius:12px;background:#e4f5ec;color:#18764f;font-weight:700}.credential-state.missing{background:#f1f1f1;color:#7f898f}.credential-form{display:flex;align-items:flex-start;gap:8px}.credential-form .form-control{min-width:190px}.credential-form textarea.form-control{height:58px;resize:vertical}.credential-locked{padding:9px;text-align:center;border-radius:6px;background:#f3f8f5;color:#24734f}.guide-button{margin-left:7px;border:0;border-radius:12px;padding:3px 9px;background:#2f91c5;color:#fff;font-size:12px}.pagination-wrap{display:flex;align-items:center;justify-content:space-between;gap:18px;padding:16px 20px;border-top:1px solid #dce8ef;background:linear-gradient(180deg,#fbfdfe,#f2f7fa)}.pagination-info{display:flex;align-items:center;gap:7px;color:#708696;font-size:13px;white-space:nowrap}.pagination-info strong{color:#205b7d;font-size:14px}.pagination-links{margin-left:auto;overflow-x:auto;padding:3px}.pagination-wrap .pagination{display:flex;gap:6px;margin:0;white-space:nowrap}.pagination-wrap .pagination>li{display:block}.pagination-wrap .pagination>li>a,.pagination-wrap .pagination>li>span{min-width:36px;height:36px;padding:8px 11px;border:1px solid #d5e3ec;border-radius:8px!important;background:#fff;color:#44718d;text-align:center;line-height:18px;box-shadow:0 2px 5px rgba(35,76,101,.07);transition:all .18s ease}.pagination-wrap .pagination>li>a:hover{border-color:#3b99c8;background:#edf8fe;color:#177daf;transform:translateY(-1px);box-shadow:0 4px 9px rgba(44,139,187,.18)}.pagination-wrap .pagination>.active>span,.pagination-wrap .pagination>.active>span:hover{border-color:#2788b8;background:linear-gradient(135deg,#3aa0d1,#247dad);color:#fff;box-shadow:0 4px 10px rgba(37,137,189,.27)}.pagination-wrap .pagination>.disabled>span{border-color:#e3eaee;background:#f1f4f6;color:#a7b4bc;box-shadow:none}.credential-guide .modal-dialog{width:min(930px,94vw)}.credential-guide .modal-content{border:0;border-radius:12px;overflow:hidden}.guide-shot{display:flex;min-height:350px;border:1px solid #d5e0e7;border-radius:8px;overflow:hidden;background:#f6f8fc}.guide-side{width:140px;padding:20px 12px;background:#354066;color:#e2e9ff}.guide-side div{padding:9px}.guide-side .active{background:#4d5c8d;border-radius:5px;font-weight:700}.guide-main{flex:1;padding:25px 32px}.guide-tabs{display:flex;gap:27px;border-bottom:1px solid #e0e5ea;color:#54657b}.guide-tabs span{padding:10px 0}.guide-tabs .active{color:#315ff5;border-bottom:2px solid #315ff5}.guide-card{position:relative;margin-top:17px;background:#fff;border:1px solid #dfe5ea;border-radius:7px;padding:20px 24px}.guide-field{margin-top:20px}.guide-field label{display:block;margin-bottom:8px}.guide-input{height:34px;border:1px solid #cfd9e2;border-radius:5px;background:#f1f4f8;padding:8px 12px;color:#7a8898}.guide-arrow{position:absolute;right:17px;top:108px;color:#ef5350;font-size:25px}.guide-steps{margin:15px 0 0;padding-left:22px;line-height:1.9;color:#526b7b}.guide-note{margin-top:12px;padding:11px 13px;border-radius:6px;background:#fff7df;color:#775b1a}@media(max-width:700px){.guide-side{display:none}.guide-main{padding:16px}.pagination-wrap{align-items:flex-start;flex-direction:column}.pagination-links{width:100%;margin-left:0}.store-filter .form-group,.store-filter .form-control,.store-filter .store-search{width:100%;min-width:0}}
</style>
<style>
.fashion-store-box{border:1px solid #e3edf3;box-shadow:0 8px 24px rgba(25,63,91,.08)}.store-filter{padding:3px 2px 1px}.filter-caption{width:100%;margin:0 0 12px;color:#315d77;font-size:14px;font-weight:700}.filter-caption i{margin-right:6px;color:#2d91c5}.filter-caption small{margin-left:8px;color:#91a4b1;font-size:12px;font-weight:400}.store-filter .form-control{background:#fbfdff;transition:border-color .18s,box-shadow .18s}.store-filter .form-control:focus{border-color:#45a1ca;box-shadow:0 0 0 3px rgba(53,151,196,.12)}.store-filter .btn-primary{padding:0 17px;font-weight:700;box-shadow:0 3px 7px rgba(43,137,185,.18)}.fashion-store-box .box-header{display:flex;align-items:center;min-height:52px;padding:0 12px 0 16px;background:linear-gradient(90deg,#fff,#f8fcfe);border-bottom:1px solid #dceaf1}.fashion-store-box .box-title{font-size:16px;color:#234f69}.fashion-store-box .box-title small{margin-left:6px;color:#8197a7;font-size:12px}.fashion-store-box .box-tools{margin-left:auto}.tutorial-button{height:32px!important;padding:0 11px!important;border:1px solid #bcddea!important;border-radius:6px!important;background:#eef8fc!important;color:#2677a2!important;font-weight:700}.tutorial-button:hover{border-color:#77bcda!important;background:#e1f3fa!important;color:#165f87!important}.fashion-store-table{border-collapse:separate;border-spacing:0}.fashion-store-table th{height:42px;background:#eaf5fa!important;color:#315d76!important;font-size:13px;font-weight:700}.fashion-store-table tbody tr{transition:background .16s,box-shadow .16s}.fashion-store-table tbody tr:nth-child(even){background:#fbfdfe}.fashion-store-table tbody tr:hover{background:#f1f9fd;box-shadow:inset 3px 0 #40a1cf}.fashion-store-table td{border-color:#e7eff4!important}.fashion-store-table td:first-child{padding-left:16px!important}.store-name{letter-spacing:.1px}.store-domain{word-break:break-all}.builder-label{min-width:72px;text-align:center}.credential-state{min-width:64px;text-align:center}.api-config-cell{padding:10px 12px!important;background:rgba(250,253,255,.58)}.credential-form{align-items:center;gap:9px}.credential-field{flex:1;min-width:145px}.credential-field label{display:block;margin:0 0 4px;color:#8298a7;font-size:11px;font-weight:700}.credential-form .form-control{width:100%;min-width:0;height:34px;border-color:#cfdfe8;background:#fff;box-shadow:none}.credential-form .form-control:focus{border-color:#3d9cca;box-shadow:0 0 0 3px rgba(51,150,198,.11)}.credential-form textarea.form-control{height:48px;padding-top:13px}.credential-save{height:34px;border-radius:6px;font-weight:700;white-space:nowrap}.credential-locked{display:flex;align-items:center;justify-content:center;gap:7px;min-height:40px;border:1px dashed #b9dbcb;background:#f6fbf8;color:#277351;font-size:13px}.credential-locked i{color:#359665}.credential-locked small{color:#7f9a8d}.credential-guide .modal-dialog{width:min(1120px,96vw)}.credential-guide .modal-body{max-height:72vh;overflow-y:auto;background:#f7fafc}.credential-guide .nav-tabs{background:#fff;border-bottom-color:#d7e3ea}.credential-guide .nav-tabs>li>a{font-weight:700;color:#527086}.credential-guide .nav-tabs>li.active>a{color:#237fae}.credential-guide-step{margin:16px 0 20px;padding:16px 18px;background:#fff;border:1px solid #d9e7ef;border-radius:9px;box-shadow:0 2px 5px rgba(36,75,99,.04)}.credential-guide-step:first-child{margin-top:0}.credential-guide-step h5{margin:0 0 7px;color:#214f6b;font-size:15px;font-weight:700}.credential-guide-step p{margin:0 0 12px;color:#60798a;line-height:1.75}.credential-guide-images{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.credential-guide-images.single{grid-template-columns:minmax(0,1fr)}.credential-guide-image{display:block;position:relative;overflow:hidden;border:1px solid #cfdee7;border-radius:7px;background:#fff;box-shadow:0 2px 7px rgba(32,73,97,.08)}.credential-guide-image img{display:block;width:100%;height:auto;transition:transform .2s ease}.credential-guide-image:hover img{transform:scale(1.015)}.credential-guide-image:after{content:'点击查看大图';position:absolute;right:8px;bottom:8px;padding:3px 8px;border-radius:10px;background:rgba(22,67,92,.78);color:#fff;font-size:11px}.credential-guide .guide-note{margin-bottom:0}@media(max-width:950px){.credential-form{min-width:430px}.api-config-cell{min-width:470px}}@media(max-width:700px){.store-filter .form-group,.store-filter .form-control,.store-filter .store-search{width:100%;min-width:0}.credential-guide-images{grid-template-columns:1fr}.credential-guide .modal-dialog{width:calc(100% - 20px)}}
</style>
<style>
.credential-image-preview .modal-dialog{width:min(1280px,96vw);margin:28px auto}.credential-image-preview .modal-content{border:0;border-radius:10px;overflow:hidden;box-shadow:0 16px 45px rgba(10,37,55,.32)}.credential-image-preview .modal-header{padding:13px 18px;border-bottom:1px solid #dbe7ee;background:#f7fbfd}.credential-image-preview .modal-title{color:#24556f;font-size:15px;font-weight:700}.credential-image-preview .modal-body{padding:16px;background:#edf4f8;text-align:center}.credential-image-preview img{display:inline-block;max-width:100%;max-height:calc(100vh - 165px);height:auto;border:1px solid #d2e0e8;background:#fff;box-shadow:0 5px 18px rgba(29,68,93,.16)}
</style>
<style>
.store-autocomplete{position:relative;min-width:245px}.store-autocomplete .store-search{width:100%;padding-right:34px}.store-autocomplete-toggle{position:absolute;right:1px;bottom:1px;width:32px;height:36px;border:0;border-radius:0 7px 7px 0;background:transparent;color:#6f8797}.store-autocomplete-toggle:hover{color:#227cab;background:#eef8fc}.store-autocomplete-menu{display:none;position:absolute;z-index:1050;top:calc(100% + 5px);left:0;width:100%;max-height:276px;overflow-y:auto;border:1px solid #b9d8e8;border-radius:8px;background:#fff;box-shadow:0 10px 24px rgba(27,69,95,.2)}.store-autocomplete-menu.is-open{display:block}.store-autocomplete-option{display:block;width:100%;padding:9px 12px;border:0;border-bottom:1px solid #edf3f6;background:#fff;color:#315c76;text-align:left}.store-autocomplete-option:last-child{border-bottom:0}.store-autocomplete-option:hover,.store-autocomplete-option.is-active{background:#eaf7fc;color:#1678a9}.store-autocomplete-option strong{display:block;font-size:13px}.store-autocomplete-option small{display:block;margin-top:2px;color:#7891a2;font-size:11px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.store-autocomplete-empty{padding:11px 12px;color:#8b9ca7;font-size:12px}.store-autocomplete-option mark{padding:0;background:#fff0b6;color:inherit}@media(max-width:700px){.store-autocomplete{width:100%;min-width:0}}
</style>
<style>
.credential-locked.credentials-visible{display:flex;align-items:flex-end;justify-content:flex-start;gap:9px;padding:9px;text-align:left}.credential-locked.credentials-visible .credential-field{flex:1;min-width:145px}.credential-locked.credentials-visible label{display:block;margin:0 0 4px;color:#648777;font-size:11px;font-weight:700}.credential-locked.credentials-visible .form-control[readonly]{width:100%;height:34px;border-color:#c8dfd3;background:#fff;color:#355f4d;box-shadow:none;cursor:default}.credential-locked.credentials-visible textarea.form-control[readonly]{height:48px;padding-top:8px;resize:none}.credential-lock-note{display:flex;align-items:center;gap:5px;height:34px;padding:0 9px;white-space:nowrap;color:#277351}.credential-lock-note i{color:#359665}@media(max-width:950px){.credential-locked.credentials-visible{min-width:430px}}
.store-departments{display:flex;flex-wrap:wrap;gap:5px;min-width:150px}.store-department-label{display:inline-flex;align-items:center;max-width:220px;border:1px solid #cfe1ec;border-radius:12px;padding:4px 9px;background:#eef7fc;color:#286d94;font-size:12px;font-weight:700;line-height:1.2}.store-department-empty{color:#9aaab4;font-size:12px}
.store-pagination{display:flex;align-items:center;justify-content:space-between;gap:18px;padding:15px 18px;border-top:1px solid #dbe7ee;background:linear-gradient(180deg,#fbfdff,#f1f7fa)}.store-pagination-summary{display:flex;align-items:center;gap:9px;color:#6b8192;font-size:13px;white-space:nowrap}.store-pagination-summary i{display:inline-flex;width:30px;height:30px;align-items:center;justify-content:center;border-radius:9px;background:#e2f1f9;color:#2783b4}.store-pagination-summary strong{color:#1e5b7f}.store-pagination-nav{display:flex;align-items:center;gap:5px}.store-page-link,.store-page-current,.store-page-disabled,.store-page-ellipsis{display:inline-flex;min-width:36px;height:36px;align-items:center;justify-content:center;padding:0 11px;border-radius:8px;font-size:13px}.store-page-link{border:1px solid #d2e1e9;background:#fff;color:#34799f;box-shadow:0 2px 6px rgba(34,82,112,.07);transition:all .18s ease}.store-page-link:hover,.store-page-link:focus{border-color:#3d94c4;background:#3d94c4;color:#fff;text-decoration:none;transform:translateY(-1px);box-shadow:0 5px 12px rgba(45,137,187,.22)}.store-page-current{border:1px solid #2c87b7;background:linear-gradient(135deg,#3b9bcb,#247aaa);color:#fff;font-weight:700;box-shadow:0 4px 10px rgba(43,135,183,.25)}.store-page-disabled{border:1px solid #e1e9ee;background:#f4f7f9;color:#a8b6c0}.store-page-ellipsis{min-width:24px;padding:0 3px;color:#8194a2}.store-page-direction{gap:6px;min-width:82px}@media(max-width:700px){.store-pagination{align-items:flex-start;flex-direction:column}.store-pagination-nav{width:100%;overflow-x:auto;padding-bottom:4px}.store-pagination-summary{white-space:normal}}
</style>
@if($usesBaokuanStoreTemplate)
    <link rel="stylesheet" href="{{ asset('css/frontend-list-template.css') }}?v=20261125-1">
    <link rel="stylesheet" href="{{ asset('css/baokuan-general-stores.css') }}?v=20261130-1">
@endif
@endpush
@section('content')
<section class="content-header"><h1>店铺列表 <small>{{ ($operationProject['code'] ?? 'fuzhuang') === 'fuzhuang' ? '查看绑定的 XShoppy、Shopline 店铺业绩并配置 API 信息' : '数据来源：助理系统域名和店铺信息管理 · '.($operationProject['name'] ?? '') }}</small></h1></section>
<section class="content{{ $usesBaokuanStoreTemplate ? ' flt baokuan-stores' : '' }}">
@if(session('success'))<div class="alert alert-success"><i class="fa fa-check-circle"></i> {{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger"><i class="fa fa-exclamation-circle"></i> {{ $errors->first() }}</div>@endif
@if($usesBaokuanStoreTemplate)
    @php
        $storeListQuery = array_filter($filters, static fn ($value) => $value !== null && $value !== '');
        $platformFilterOptions = ['' => __($storeCopy.'all_platforms')] + $platformOptions->mapWithKeys(fn ($platform) => [
            $platform => match($platform) {
                'xshoppy' => 'XShoppy', 'shopline' => 'Shopline', 'shopyy' => 'ShopYY', default => strtoupper($platform),
            },
        ])->all();
        $departmentFilterOptions = ['' => __($storeCopy.'all_departments')] + $departmentOptions->mapWithKeys(fn ($department) => [
            $department->id => ($department->parent ? $department->parent->name.' / ' : '').$department->name,
        ])->all();
    @endphp
    <form method="get" action="{{ route($operationRoute.'.index') }}" class="flt-card flt-filters" data-loading="region" data-loading-target="#baokuan-store-records">
        <input type="hidden" name="per_page" value="{{ $stores->perPage() }}">
        <div class="flt-filter-grid baokuan-store-filters">
            @include('portals.fashion.partials.baokuan-general-single-picker', [
                'name' => 'platform', 'label' => __($storeCopy.'platform'), 'options' => $platformFilterOptions,
                'selected' => $filters['platform'] ?? '',
            ])
            @include('portals.fashion.partials.baokuan-general-single-picker', [
                'name' => 'department_id', 'label' => __($storeCopy.'department'), 'options' => $departmentFilterOptions,
                'selected' => $filters['department_id'] ?? '', 'searchable' => true,
            ])
            <div class="store-autocomplete">
                <label class="flt-field-label" for="fashion-store-keyword">{{ __($storeCopy.'store_name') }}</label>
                <input id="fashion-store-keyword" class="store-search" name="keyword" value="{{ $filters['keyword'] ?? '' }}" maxlength="191" autocomplete="off" placeholder="{{ __($storeCopy.'keyword') }}">
                <button class="store-autocomplete-toggle" type="button" aria-label="{{ __($storeCopy.'expand_stores') }}"><i class="fa fa-angle-down" aria-hidden="true"></i></button>
                <div class="store-autocomplete-menu" id="fashion-store-options" role="listbox">
                    @foreach($storeOptions as $option)
                        <button class="store-autocomplete-option" type="button" role="option" data-value="{{ $option->shop_name }}" data-search="{{ mb_strtolower($option->shop_name.' '.$option->domain) }}">
                            <strong>{{ $option->shop_name }}</strong><small>{{ $option->domain ?: __($storeCopy.'no_domain') }}</small>
                        </button>
                    @endforeach
                    <div class="store-autocomplete-empty" hidden>{{ __($storeCopy.'no_match') }}</div>
                </div>
            </div>
            @if($user->isAdministrator())
                @include('portals.fashion.partials.baokuan-general-single-picker', [
                    'name' => 'operator_id', 'label' => __($storeCopy.'operator'),
                    'options' => ['' => __($storeCopy.'all_operators')] + $operators->mapWithKeys(fn ($operator) => [$operator->id => $operator->name ?: $operator->username])->all(),
                    'selected' => $filters['operator_id'] ?? '', 'searchable' => true,
                    'keywords' => $operators->pluck('username', 'id')->all(),
                ])
            @endif
        </div>
        <div class="flt-filter-actions">
            <button type="submit" class="flt-btn flt-primary"><i class="fa fa-search" aria-hidden="true"></i> {{ __('frontend_list_template.query') }}</button>
            <a class="flt-btn" href="{{ route($operationRoute.'.index') }}">{{ __('frontend_list_template.reset') }}</a>
        </div>
    </form>
@else
<div class="box fashion-store-box"><div class="box-body"><form method="get" class="store-filter"><div class="filter-caption"><i class="fa fa-filter"></i>筛选条件 <small>按平台、店铺或运营人员快速定位</small></div>
 <div class="form-group"><label>平台</label><select class="form-control" name="platform"><option value="">全部平台</option>@foreach($platformOptions as $platform)<option value="{{ $platform }}" @selected(($filters['platform']??'')===$platform)>{{ $platform === 'xshoppy' ? 'XShoppy' : ($platform === 'shopline' ? 'Shopline' : strtoupper($platform)) }}</option>@endforeach</select></div>
 <div class="form-group"><label>运营部门</label><select class="form-control" name="department_id"><option value="">全部部门</option>@foreach($departmentOptions as $department)<option value="{{ $department->id }}" @selected((string)($filters['department_id']??'')===(string)$department->id)>{{ $department->parent ? $department->parent->name.' / ' : '' }}{{ $department->name }}</option>@endforeach</select></div>
 <div class="form-group store-autocomplete"><label>店铺名称</label><input id="fashion-store-keyword" class="form-control store-search" name="keyword" value="{{ $filters['keyword']??'' }}" autocomplete="off" placeholder="输入店铺名称或域名搜索"><button class="store-autocomplete-toggle" type="button" aria-label="展开店铺候选"><i class="fa fa-caret-down"></i></button><div class="store-autocomplete-menu" id="fashion-store-options" role="listbox">@foreach($storeOptions as $option)<button class="store-autocomplete-option" type="button" role="option" data-value="{{ $option->shop_name }}" data-search="{{ mb_strtolower($option->shop_name.' '.$option->domain) }}"><strong>{{ $option->shop_name }}</strong><small>{{ $option->domain?:'未填写域名' }}</small></button>@endforeach<div class="store-autocomplete-empty" hidden>没有匹配店铺，仍可直接按当前输入内容查询。</div></div></div>
 @if($user->isAdministrator())<div class="form-group"><label>运营人员</label><select class="form-control" name="operator_id"><option value="">全部运营</option>@foreach($operators as $operator)<option value="{{ $operator->id }}" @selected((string)($filters['operator_id']??'')===(string)$operator->id)>{{ $operator->name?:$operator->username }}</option>@endforeach</select></div>@endif
 <div class="form-group"><label>每页</label><select class="form-control" name="per_page">@foreach([20,50,100] as $size)<option value="{{ $size }}" @selected($filters['per_page']===$size)>{{ $size }}</option>@endforeach</select></div>
 <button class="btn btn-primary"><i class="fa fa-search"></i> 查询</button><a class="btn btn-default" href="{{ route($operationRoute.'.index') }}">重置</a>
</form></div></div>
@endif
@if($usesBaokuanStoreTemplate)
    <div class="flt-card flt-records" id="baokuan-store-records">
        <div class="flt-toolbar">
            <div class="flt-selection">{{ __('frontend_list_template.records', ['count' => $stores->total()]) }}</div>
            <div class="flt-toolbar-actions">
                <button type="button" class="flt-btn" data-toggle="modal" data-target="#credentialGuideModal"><i class="fa fa-book" aria-hidden="true"></i> {{ __($storeCopy.'guide') }}</button>
            </div>
        </div>
        <div class="flt-table-scroll baokuan-store-scroll{{ $stores->isEmpty() ? ' is-empty' : '' }}" tabindex="0" role="region" aria-label="{{ __('store_management.page_title') }}">
@else
<div class="box fashion-store-box"><div class="box-header with-border"><h3 class="box-title">绑定店铺 <small>共 {{ $stores->total() }} 个</small></h3><div class="box-tools pull-right"><button type="button" class="btn btn-default btn-sm tutorial-button" data-toggle="modal" data-target="#credentialGuideModal"><i class="fa fa-book"></i> 密钥填写教程</button></div></div><div class="table-responsive">
@endif
@if($usesBaokuanStoreTemplate)
<table class="fashion-store-table baokuan-store-table" data-store-order-sync
    data-csrf="{{ csrf_token() }}"
    data-refresh="{{ $syncCopy('refresh') }}"
    data-queued="{{ $syncCopy('queued') }}"
    data-retry="{{ $syncCopy('retry') }}"
    data-forbidden="{{ $syncCopy('forbidden') }}"
    data-status-unavailable="{{ $syncCopy('status_unavailable') }}">
    <thead><tr>
        @foreach(['store', 'builder', 'operator', 'department', 'store_status', 'credential_status', 'credential'] as $column)
            <th scope="col" class="baokuan-store-col-{{ $column }}">{{ __($storeCopy.$column) }}</th>
        @endforeach
        <th scope="col" class="baokuan-store-col-actions">{{ $syncCopy('actions') }}</th>
    </tr></thead><tbody>
@else
<table class="table table-bordered table-hover fashion-store-table"><thead><tr><th>店铺名称 / 域名</th><th>建站系统</th><th>运营人员</th><th>运营部门</th><th>店铺状态</th><th>配置状态</th><th style="min-width:460px">API 配置</th></tr></thead><tbody>
@endif
@forelse($stores as $store)
 @php
  $builder = mb_strtolower(trim((string) $store->site_builder));
  $isShopline = $builder === 'shopline';
  $isXShoppy = in_array($builder, ['xshoppy', 'xshopy'], true);
  $isNbc = $builder === 'nbc';
  $isShopYY = $builder === 'shopyy';
  $isNbcFamily = $isNbc || $isShopYY;
  $supportsCredentials = $isShopline || $isXShoppy || $isNbcFamily;
  $nbcFamilyToken = $isShopYY ? ($store->shopyy_app_token ?: $store->nbc_app_token) : $store->nbc_app_token;
  $nbcFamilyField = $isShopYY ? 'shopyy_app_token' : 'nbc_app_token';
  $configured = $isShopline
   ? filled($store->shopline_app_token)
   : ($isXShoppy ? filled($store->xshoppy_api_key) && filled($store->xshoppy_password) : ($isNbcFamily && filled($nbcFamilyToken)));
  $builderLabel = $isShopline ? 'Shopline' : ($isXShoppy ? 'XShoppy' : ($isShopYY ? 'ShopYY' : ($isNbc ? 'NBC' : strtoupper($builder ?: '—'))));
  $storeOperator = $store->ownerUser ?: $operatorLookup->get(mb_strtolower(trim((string) $store->user_name)));
  $storeDepartments = $storeOperator?->departments ?? collect();
 @endphp
@if($usesBaokuanStoreTemplate)
 <tr><td class="flt-name"><strong>{{ $store->shop_name ?: __($storeCopy.'unnamed') }}</strong><small>{{ $store->domain ?: '—' }}</small></td>
 <td>{{ $builderLabel }}</td><td>{{ $store->user_name ?: $storeOperator?->name ?: $storeOperator?->username ?: '—' }}</td>
 <td><div class="baokuan-store-departments">@forelse($storeDepartments as $department)<span>{{ $department->name }}</span>@empty<small>{{ __($storeCopy.'no_department') }}</small>@endforelse</div></td>
 <td>
     @if(in_array($store->shop_status, ['in_use', 'abandoned', 'stopped'], true))
         <span class="flt-status" data-status="{{ $store->shop_status === 'in_use' ? 'active' : 'disabled' }}">{{ __($storeCopy.'statuses.'.$store->shop_status) }}</span>
     @else
         —
     @endif
 </td>
 <td>
     @if($supportsCredentials)<span class="flt-status" data-status="{{ $configured ? 'active' : 'pending' }}">{{ __($storeCopy.($configured ? 'configured' : 'unconfigured')) }}</span>
     @else—@endif
 </td>
 <td class="api-config-cell">
@else
 <tr><td><div class="store-name">{{ $store->shop_name?:'未命名店铺' }}</div><div class="store-domain">{{ $store->domain?:'—' }}</div></td>
 <td class="text-center"><span class="builder-label {{ $isShopline?'shopline':'' }}">{{ $builderLabel }}</span></td><td>{{ $store->user_name?:$storeOperator?->name?:$storeOperator?->username?:'—' }}</td><td><div class="store-departments">@forelse($storeDepartments as $department)<span class="store-department-label">{{ $department->name }}</span>@empty<span class="store-department-empty">未绑定部门</span>@endforelse</div></td><td>{{ $store->shop_status==='in_use'?'在用':($store->shop_status==='abandoned'?'已弃用':($store->shop_status==='stopped'?'已停用':'—')) }}</td>
 <td>@if($supportsCredentials)<span class="credential-state {{ $configured?'':'missing' }}">{{ $configured?'已配置':'未配置' }}</span>@else<span class="text-muted">—</span>@endif</td><td class="api-config-cell">
@endif
 @if(!$supportsCredentials)
  <span class="text-muted">该建站系统无需在此配置 API 信息</span>
 @elseif($isShopline)<form class="credential-form" method="post" action="{{ route($operationRoute.'.credentials.update',$store) }}">@csrf @method('PATCH')<div class="credential-field"><label>后台 API 访问令牌</label><textarea class="form-control input-sm" name="shopline_app_token" required autocomplete="off" placeholder="粘贴 Shopline 访问令牌">{{ $store->shopline_app_token }}</textarea></div><button class="btn btn-primary btn-sm credential-save" onclick="return confirm('确认保存该 Shopline 店铺的后台 API 访问令牌？')"><i class="fa fa-save"></i> {{ $configured ? '更新' : '保存' }}</button></form>
 @elseif($isNbcFamily)<form class="credential-form" method="post" action="{{ route($operationRoute.'.credentials.update',$store) }}">@csrf @method('PATCH')<div class="credential-field"><label>{{ $builderLabel }} API Token</label><textarea class="form-control input-sm" name="{{ $nbcFamilyField }}" required autocomplete="off" placeholder="粘贴 {{ $builderLabel }} API Token">{{ $nbcFamilyToken }}</textarea></div><button class="btn btn-primary btn-sm credential-save" onclick="return confirm('确认保存该 {{ $builderLabel }} 店铺的 API Token？')"><i class="fa fa-save"></i> {{ $configured ? '更新' : '保存' }}</button></form>
 @else<form class="credential-form" method="post" action="{{ route($operationRoute.'.credentials.update',$store) }}">@csrf @method('PATCH')<div class="credential-field"><label>API 密钥</label><input class="form-control input-sm" type="text" name="xshoppy_api_key" value="{{ $store->xshoppy_api_key }}" required autocomplete="off" placeholder="填写 API 密钥"></div><div class="credential-field"><label>密码</label><input class="form-control input-sm" type="text" name="xshoppy_password" value="{{ $store->xshoppy_password }}" required autocomplete="off" placeholder="填写密码"></div><button class="btn btn-primary btn-sm credential-save" onclick="return confirm('确认保存该店铺的 API 配置？')"><i class="fa fa-save"></i> {{ $configured ? '更新' : '保存' }}</button></form>@endif
 </td>
 @if($usesBaokuanStoreTemplate)
    <td class="baokuan-store-sync">
        @if($supportsCredentials)
            @php($sync = $orderSyncStatuses[$store->id])
            <button type="button" class="flt-btn" data-store-sync-button
                data-start-url="{{ route($operationRoute.'.order-sync.start', $store) }}"
                data-status-url="{{ route($operationRoute.'.order-sync.status', $store) }}"
                data-active="{{ (int) $sync['active'] }}" @disabled($sync['active'])>
                {{ $sync['active'] ? $sync['message'] : $syncCopy('refresh') }}
            </button>
            <span class="baokuan-store-sync-message" data-store-sync-message role="status"
                data-status="{{ $sync['status'] }}">{{ $sync['active'] ? '' : $sync['message'] }}</span>
        @else
            <span class="text-muted">{{ $syncCopy('unsupported') }}</span>
        @endif
    </td>
 @endif
 </tr>
@empty
    @unless($usesBaokuanStoreTemplate)<tr><td colspan="7" class="text-center text-muted" style="padding:45px">暂无符合筛选条件的店铺</td></tr>@endunless
@endforelse
</tbody></table>
@if($usesBaokuanStoreTemplate && $stores->isEmpty())
    <div class="flt-empty"><i class="fa fa-search" aria-hidden="true"></i><h4>{{ __('frontend_list_template.empty_title') }}</h4><p>{{ __('frontend_list_template.empty_hint') }}</p></div>
@endif
</div>
@if($usesBaokuanStoreTemplate)
    <nav class="flt-pagination baokuan-store-pagination" aria-label="{{ __('frontend_list_template.pagination') }}">
        <form method="get" action="{{ route($operationRoute.'.index') }}" data-loading="region" data-loading-target="#baokuan-store-records">
            @foreach(array_diff_key($storeListQuery, ['per_page' => true]) as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <label>{{ __('frontend_list_template.per_page') }}
                <select name="per_page" data-baokuan-list-page-size aria-label="{{ __('frontend_list_template.page_size') }}">
                    @foreach([20, 50, 100] as $size)<option value="{{ $size }}" @selected($stores->perPage() === $size)>{{ $size }}</option>@endforeach
                </select>
            </label>
        </form>
        @if($stores->onFirstPage())<button type="button" class="flt-btn" disabled>{{ __('frontend_list_template.previous') }}</button>
        @else<a class="flt-btn" href="{{ $stores->previousPageUrl() }}" rel="prev">{{ __('frontend_list_template.previous') }}</a>@endif
        <strong>{{ __('frontend_list_template.page_label', ['page' => $stores->currentPage(), 'pages' => $stores->lastPage()]) }}</strong>
        @if($stores->hasMorePages())<a class="flt-btn" href="{{ $stores->nextPageUrl() }}" rel="next">{{ __('frontend_list_template.next') }}</a>
        @else<button type="button" class="flt-btn" disabled>{{ __('frontend_list_template.next') }}</button>@endif
        <form method="get" action="{{ route($operationRoute.'.index') }}" class="baokuan-store-jump" data-loading="region" data-loading-target="#baokuan-store-records">
            @foreach($storeListQuery as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <label>{{ __('frontend_list_template.jump_to') }}
                <input type="number" name="{{ $stores->getPageName() }}" min="1" max="{{ $stores->lastPage() }}" step="1" required placeholder="{{ __('frontend_list_template.page_placeholder') }}">
            </label>
            <button type="submit" class="flt-btn flt-primary">{{ __('frontend_list_template.jump') }}</button>
        </form>
    </nav>
</div>
@else
<div class="store-pagination">
 <div class="store-pagination-summary"><i class="fa fa-list-ul"></i><span>显示 <strong>{{ $stores->firstItem() ?: 0 }}–{{ $stores->lastItem() ?: 0 }}</strong> 个，共 <strong>{{ $stores->total() }}</strong> 个店铺　·　第 <strong>{{ $stores->currentPage() }}</strong> / {{ $stores->lastPage() }} 页</span></div>
 @if($stores->hasPages())
  @php($pageStart=max(1,$stores->currentPage()-2)) @php($pageEnd=min($stores->lastPage(),$stores->currentPage()+2))
  <nav class="store-pagination-nav" aria-label="店铺列表分页">
   @if($stores->onFirstPage())<span class="store-page-disabled store-page-direction"><i class="fa fa-angle-left"></i> 上一页</span>@else<a class="store-page-link store-page-direction" href="{{ $stores->previousPageUrl() }}" rel="prev"><i class="fa fa-angle-left"></i> 上一页</a>@endif
   @if($pageStart>1)<a class="store-page-link" href="{{ $stores->url(1) }}">1</a>@if($pageStart>2)<span class="store-page-ellipsis">…</span>@endif @endif
   @for($page=$pageStart;$page<=$pageEnd;$page++) @if($page===$stores->currentPage())<span class="store-page-current" aria-current="page">{{ $page }}</span>@else<a class="store-page-link" href="{{ $stores->url($page) }}">{{ $page }}</a>@endif @endfor
   @if($pageEnd<$stores->lastPage()) @if($pageEnd<$stores->lastPage()-1)<span class="store-page-ellipsis">…</span>@endif<a class="store-page-link" href="{{ $stores->url($stores->lastPage()) }}">{{ $stores->lastPage() }}</a>@endif
   @if($stores->hasMorePages())<a class="store-page-link store-page-direction" href="{{ $stores->nextPageUrl() }}" rel="next">下一页 <i class="fa fa-angle-right"></i></a>@else<span class="store-page-disabled store-page-direction">下一页 <i class="fa fa-angle-right"></i></span>@endif
  </nav>
 @endif
</div></div>
@endif

<div class="modal fade credential-guide" id="shoplineGuide" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content"><div class="modal-header"><button class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">Shopline 后台 API 访问令牌获取示例</h4></div><div class="modal-body"><div class="guide-shot"><div class="guide-side"><div>应用列表</div><div class="active">已安装应用</div><div>应用设置</div></div><div class="guide-main"><h4>Shopline 应用后台</h4><div class="guide-tabs"><span>权限配置</span><span class="active">API凭据</span><span>应用设置</span><span>操作记录</span></div><div class="guide-card"><b>后台 API 访问令牌（3年有效期）</b><div class="guide-field"><label>使用您的访问令牌从后台API请求数据</label><div class="guide-input">••••••••••••••••••••••••••••</div></div><i class="fa fa-long-arrow-right guide-arrow"></i></div></div></div><ol class="guide-steps"><li>登录 Shopline 后台，进入已安装的应用。</li><li>打开对应应用，点击顶部“API凭据”。</li><li>在“后台 API 访问令牌”区域点击“复制”，粘贴到本系统。</li></ol><div class="guide-note"><i class="fa fa-shield"></i> 令牌属于敏感信息，配置成功后本系统不再允许修改或展示明文。</div></div><div class="modal-footer"><button class="btn btn-primary" data-dismiss="modal">我知道了</button></div></div></div></div>
<div class="modal fade credential-guide" id="xshoppyGuide" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><div class="modal-header"><button class="close" data-dismiss="modal">&times;</button><h4 class="modal-title">XShoppy API 密钥 / 密码获取示例</h4></div><div class="modal-body"><div class="guide-card"><b>XShoppy 后台 · 设置 · API接口</b><div class="guide-field"><label>API密钥</label><div class="guide-input">xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx</div></div><div class="guide-field"><label>密码</label><div class="guide-input">••••••••••••••••</div></div></div><ol class="guide-steps"><li>进入 XShoppy 后台“设置”。</li><li>找到“API接口”，复制“API密钥”和“密码”。</li><li>共享密钥无需填写。</li></ol></div><div class="modal-footer"><button class="btn btn-primary" data-dismiss="modal">我知道了</button></div></div></div></div>
<div class="modal fade credential-guide" id="credentialGuideModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><div class="modal-header"><button class="close" data-dismiss="modal">&times;</button><h4 class="modal-title"><i class="fa fa-book"></i> 密钥填写教程</h4></div><div class="modal-body"><ul class="nav nav-tabs"><li class="active"><a href="#shoplineCredentialGuide" data-toggle="tab">Shopline</a></li><li><a href="#xshoppyCredentialGuide" data-toggle="tab">XShoppy</a></li><li><a href="#shopyyNbcCredentialGuide" data-toggle="tab">{{ __('store_management.credential_guide.shopyy_nbc.tab') }}</a></li></ul><div class="tab-content" style="padding-top:16px"><div class="tab-pane active" id="shoplineCredentialGuide"><div class="credential-guide-step"><h5>步骤 1：创建开发应用</h5><p>在 Shopline 后台左侧菜单点击<strong>「应用」→「开发应用」</strong>，再点击<strong>「创建应用」</strong>。应用名称可自定义；开发者选择自己，邮箱会自动填写。</p><div class="credential-guide-images"><a class="credential-guide-image" href="{{ asset('assets/erp/credential-guide/shopline-01-open-development-apps.png') }}" target="_blank" rel="noopener"><img src="{{ asset('assets/erp/credential-guide/shopline-01-open-development-apps.png') }}" alt="Shopline 进入开发应用"></a><a class="credential-guide-image" href="{{ asset('assets/erp/credential-guide/shopline-02-create-app.png') }}" target="_blank" rel="noopener"><img src="{{ asset('assets/erp/credential-guide/shopline-02-create-app.png') }}" alt="Shopline 创建应用"></a></div></div><div class="credential-guide-step"><h5>步骤 2：配置集成后台 API 权限</h5><p>进入刚创建的开发应用，在<strong>「权限配置」</strong>中找到<strong>「集成后台 API」</strong>，点击右侧<strong>「配置」</strong>；进入后勾选<strong>全选</strong>，然后点击右上角<strong>「保存」</strong>。</p><div class="credential-guide-images"><a class="credential-guide-image" href="{{ asset('assets/erp/credential-guide/shopline-03-open-api-config.png') }}" target="_blank" rel="noopener"><img src="{{ asset('assets/erp/credential-guide/shopline-03-open-api-config.png') }}" alt="Shopline 配置后台 API"></a><a class="credential-guide-image" href="{{ asset('assets/erp/credential-guide/shopline-04-select-permissions.png') }}" target="_blank" rel="noopener"><img src="{{ asset('assets/erp/credential-guide/shopline-04-select-permissions.png') }}" alt="Shopline 全选权限并保存"></a></div></div><div class="credential-guide-step"><h5>步骤 3：复制当前店铺的访问令牌</h5><p>进入开发应用的<strong>「API 凭据」</strong>，在<strong>「后台 API 访问令牌」</strong>区域点击<strong>「复制」</strong>，将令牌填写到本系统对应店铺的<strong>「Shopline Access Token」</strong>后保存。</p><div class="credential-guide-images single"><a class="credential-guide-image" href="{{ asset('assets/erp/credential-guide/shopline-05-copy-token.png') }}" target="_blank" rel="noopener"><img src="{{ asset('assets/erp/credential-guide/shopline-05-copy-token.png') }}" alt="Shopline 复制后台 API 访问令牌"></a></div></div>
<div class="credential-guide-step">
    <h5>{{ __('store_management.credential_guide.shopline.step4_title') }}</h5>
    <p>{{ __('store_management.credential_guide.shopline.step4_body') }}</p>
    <div class="credential-guide-images single">
        <a class="credential-guide-image" href="{{ asset('assets/erp/credential-guide/shopline-06-ip-whitelist.png') }}" target="_blank" rel="noopener">
            <img src="{{ asset('assets/erp/credential-guide/shopline-06-ip-whitelist.png') }}" alt="{{ __('store_management.credential_guide.shopline.step4_alt') }}" loading="lazy">
        </a>
    </div>
</div>
<div class="guide-note"><i class="fa fa-shield"></i> 令牌属于敏感信息；保存后系统不会展示明文，也不允许再次修改。</div></div><div class="tab-pane" id="xshoppyCredentialGuide"><div class="credential-guide-step"><h5>步骤 1：进入设置</h5><p>登录 XShoppy 后台，在左侧菜单栏点击<strong>「设置」</strong>，然后进入<strong>「基础信息」</strong>。</p><div class="credential-guide-images single"><a class="credential-guide-image" href="{{ asset('assets/erp/credential-guide/xshoppy-01-settings.png') }}" target="_blank" rel="noopener"><img src="{{ asset('assets/erp/credential-guide/xshoppy-01-settings.png') }}" alt="XShoppy 设置与基础信息"></a></div></div><div class="credential-guide-step"><h5>步骤 2：找到 API 接口并填写凭据</h5><p>在<strong>「基础信息」</strong>页面向下滚动至底部，找到<strong>「API接口」</strong>。复制<strong>「API密钥」</strong>和<strong>「密码」</strong>，填写到本系统对应店铺后保存；<strong>共享密钥无需填写</strong>。</p><div class="credential-guide-images single"><a class="credential-guide-image" href="{{ asset('assets/erp/credential-guide/xshoppy-02-api-credentials.png') }}" target="_blank" rel="noopener"><img src="{{ asset('assets/erp/credential-guide/xshoppy-02-api-credentials.png') }}" alt="XShoppy API 接口凭据"></a></div></div><div class="guide-note"><i class="fa fa-shield"></i> 凭据保存后不可再次编辑，请先确认店铺对应关系。</div></div><div class="tab-pane" id="shopyyNbcCredentialGuide"><div class="credential-guide-step"><h5>{{ __('store_management.credential_guide.shopyy_nbc.step1_title') }}</h5><p>{{ __('store_management.credential_guide.shopyy_nbc.step1_body') }}</p><div class="credential-guide-images single"><a class="credential-guide-image" href="{{ asset('assets/erp/credential-guide/shopyy-nbc-01-developer.png') }}" target="_blank" rel="noopener"><img src="{{ asset('assets/erp/credential-guide/shopyy-nbc-01-developer.png') }}" alt="{{ __('store_management.credential_guide.shopyy_nbc.step1_alt') }}" loading="lazy"></a></div></div>
@php
    $shopyyWhitelistIp = __('store_management.credential_guide.shopyy_nbc.whitelist_ip');
    $shopyyWhitelistImage = asset('assets/erp/credential-guide/shopyy-nbc-02-whitelist.png').'?v=20261209-1';
@endphp
<div class="credential-guide-step">
    <h5>{{ __('store_management.credential_guide.shopyy_nbc.step2_title') }}</h5>
    <p>{{ __('store_management.credential_guide.shopyy_nbc.step2_body', ['ip' => $shopyyWhitelistIp]) }}</p>
    <p><code>{{ $shopyyWhitelistIp }}</code></p>
    <div class="credential-guide-images single">
        <a class="credential-guide-image" href="{{ $shopyyWhitelistImage }}" target="_blank" rel="noopener">
            <img src="{{ $shopyyWhitelistImage }}" alt="{{ __('store_management.credential_guide.shopyy_nbc.step2_alt') }}" loading="lazy">
        </a>
    </div>
</div>
<div class="credential-guide-step"><h5>{{ __('store_management.credential_guide.shopyy_nbc.step3_title') }}</h5><p>{{ __('store_management.credential_guide.shopyy_nbc.step3_body') }}</p><div class="credential-guide-images single"><a class="credential-guide-image" href="{{ asset('assets/erp/credential-guide/shopyy-nbc-03-token.png') }}" target="_blank" rel="noopener"><img src="{{ asset('assets/erp/credential-guide/shopyy-nbc-03-token.png') }}" alt="{{ __('store_management.credential_guide.shopyy_nbc.step3_alt') }}" loading="lazy"></a></div></div></div></div></div><div class="modal-footer"><button class="btn btn-default" data-dismiss="modal">关闭</button></div></div></div></div>
<div class="modal fade credential-image-preview" id="credentialImagePreviewModal" tabindex="-1" role="dialog" aria-labelledby="credentialImagePreviewTitle"><div class="modal-dialog" role="document"><div class="modal-content"><div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="关闭"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="credentialImagePreviewTitle">教程图片预览</h4></div><div class="modal-body"><img id="credentialImagePreview" src="" alt="教程图片预览"></div></div></div></div>
</section>
@endsection
@push('scripts')
@if($usesBaokuanStoreTemplate)
    <script src="{{ asset('js/baokuan-general-list-controls.js') }}?v=20261126-1" defer></script>
    <script src="{{ asset('js/fashion-store-order-sync.js') }}?v=20261130-1" defer></script>
@endif
<script>
(function(){
    var previewModal=$('#credentialImagePreviewModal'),previewImage=document.getElementById('credentialImagePreview'),previewTitle=document.getElementById('credentialImagePreviewTitle');
    $(document).on('click','.credential-guide-image',function(event){
        event.preventDefault();
        var image=this.querySelector('img');
        if(!image){return;}
        previewImage.src=this.href;
        previewImage.alt=image.alt||'教程图片预览';
        previewTitle.textContent=image.alt||'教程图片预览';
        previewModal.modal('show');
    });
    previewModal.on('hidden.bs.modal',function(){
        previewImage.src='';
        if($('#credentialGuideModal').hasClass('in')){$('body').addClass('modal-open');}
    });
})();
(function(){
    var wrap=document.querySelector('.store-autocomplete'),input=document.getElementById('fashion-store-keyword'),menu=document.getElementById('fashion-store-options');
    if(!wrap||!input||!menu){return;}
    var toggle=wrap.querySelector('.store-autocomplete-toggle'),empty=menu.querySelector('.store-autocomplete-empty'),activeIndex=-1;
    function options(){return Array.prototype.slice.call(menu.querySelectorAll('.store-autocomplete-option:not([hidden])'));}
    function setActive(index){
        var items=options();
        activeIndex=items.length?Math.max(0,Math.min(index,items.length-1)):-1;
        items.forEach(function(item,itemIndex){item.classList.toggle('is-active',itemIndex===activeIndex);});
        if(activeIndex>-1){items[activeIndex].scrollIntoView({block:'nearest'});}
    }
    function filter(open){
        var keyword=input.value.trim().toLowerCase(),matched=0;
        menu.querySelectorAll('.store-autocomplete-option').forEach(function(item){
            var visible=!keyword||item.dataset.search.indexOf(keyword)!==-1;
            item.hidden=!visible;
            if(visible){matched++;}
        });
        empty.hidden=matched>0;
        activeIndex=-1;
        if(open){menu.classList.add('is-open');}
    }
    function choose(item){
        input.value=item.dataset.value||'';
        menu.classList.remove('is-open');
        input.focus();
    }
    input.addEventListener('focus',function(){filter(true);});
    input.addEventListener('input',function(){filter(true);});
    input.addEventListener('keydown',function(event){
        var items=options();
        if(event.key==='ArrowDown'){event.preventDefault();if(!menu.classList.contains('is-open')){filter(true);}setActive(activeIndex+1);}
        else if(event.key==='ArrowUp'){event.preventDefault();if(!menu.classList.contains('is-open')){filter(true);}setActive(activeIndex-1);}
        else if(event.key==='Enter'&&activeIndex>-1&&items[activeIndex]){event.preventDefault();choose(items[activeIndex]);}
        else if(event.key==='Escape'){menu.classList.remove('is-open');}
    });
    toggle.addEventListener('click',function(){filter(!menu.classList.contains('is-open'));input.focus();});
    menu.addEventListener('click',function(event){
        var item=event.target.closest('.store-autocomplete-option');
        if(item){choose(item);}
    });
    document.addEventListener('click',function(event){if(!wrap.contains(event.target)){menu.classList.remove('is-open');}});
})();
</script>
@endpush
