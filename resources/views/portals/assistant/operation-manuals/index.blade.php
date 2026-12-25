@extends('portal.layout')

@section('page_title', '操作手册')

@push('styles')
<style>
.manual-page{width:100%;max-width:none}.manual-card{border:0;border-radius:14px;box-shadow:0 8px 24px rgba(31,61,84,.08);overflow:hidden}.manual-library-card{background:#f5f8fc}.manual-hero{padding:54px clamp(28px,5vw,72px);background:linear-gradient(115deg,#152f5a,#2e61bd 72%,#4778cb);color:#fff}.manual-hero-kicker{font-size:12px;letter-spacing:4px;opacity:.78;margin-bottom:14px}.manual-hero h2{margin:0 0 12px;font-size:clamp(30px,3vw,42px);font-weight:700}.manual-hero p{margin:0;font-size:16px;opacity:.92}.manual-hero-stats{display:flex;gap:10px;flex-wrap:wrap;margin-top:26px}.manual-hero-stat{padding:8px 14px;border:1px solid rgba(255,255,255,.25);border-radius:999px;background:rgba(255,255,255,.1);font-size:13px}.manual-toolbar{display:flex;gap:16px;align-items:center;justify-content:space-between;padding:25px clamp(20px,4vw,54px) 14px;color:#173457}.manual-toolbar h3{margin:0;font-size:22px}.manual-toolbar-count{color:#7c8d9d;font-size:13px}.manual-search{display:flex;gap:8px;padding:0 clamp(20px,4vw,54px) 24px}.manual-search input{flex:1;min-width:0;border:1px solid #cfdce9;border-radius:9px;padding:11px 14px;font-size:14px}.manual-search button{border:0;border-radius:9px;background:#2277c5;color:#fff;padding:0 18px}.manual-directory{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:22px;margin:0;padding:0 clamp(20px,4vw,54px) 34px}.manual-item{display:flex;flex-direction:column;min-height:255px;padding:28px 28px 24px;color:#173457;background:#fff;border:1px solid #d8e3ef;border-radius:16px;box-shadow:0 8px 22px rgba(31,61,84,.06);transition:transform .15s ease,box-shadow .15s ease,border-color .15s ease}.manual-item:hover,.manual-item.active{color:#173457;text-decoration:none;border-color:#8cb5eb;box-shadow:0 14px 30px rgba(31,91,183,.15);transform:translateY(-3px)}.manual-item-index{color:#2865d5;font-size:13px;font-weight:700;letter-spacing:.02em;margin-bottom:15px}.manual-item-title{font-size:23px;font-weight:700;line-height:1.35;margin-bottom:12px}.manual-item-desc{font-size:14px;color:#6c7e93;line-height:1.7;min-height:48px;flex:1}.manual-item-badges{display:flex;gap:7px;flex-wrap:wrap;margin-top:16px}.manual-item-badge{font-size:12px;color:#4c6b87;background:#f0f5fa;border-radius:999px;padding:4px 9px}.manual-item-meta{color:#98a6b2;font-size:12px;margin-top:15px}.manual-item-link{font-size:14px;color:#1d62cf;font-weight:700;margin-top:18px}.manual-content{padding:38px clamp(20px,5vw,72px);background:#fff;min-width:0;border-top:1px solid #e3ebf3}.manual-body{max-width:1120px;margin:0 auto;color:#334d66;font-size:15px;line-height:1.85;overflow-wrap:anywhere}.manual-body h1,.manual-body h2,.manual-body h3{color:#214a65;line-height:1.35;margin-top:1.4em}.manual-body p{margin:0 0 1em}.manual-content img{max-width:100%;height:auto}.manual-content table{max-width:100%;border-collapse:collapse}.manual-content th,.manual-content td{border:1px solid #d8e2e9;padding:7px}.manual-upload{background:#f8fbfd;border:1px dashed #a9c9da;padding:18px;border-radius:8px;margin-bottom:18px}.manual-upload .form-group{margin-bottom:12px}.manual-empty{padding:80px 20px;text-align:center;color:#8798a5}.manual-meta{color:#91a0aa;font-size:12px}.manual-note{font-size:12px;color:#738794;margin-top:8px}.manual-no-results{grid-column:1/-1;text-align:center;padding:42px 20px;color:#8798a5;background:#fff;border:1px dashed #c9d8e6;border-radius:14px}@media(max-width:800px){.manual-hero{padding:34px 24px}.manual-hero h2{font-size:30px}.manual-toolbar{padding:22px 18px 12px;display:block}.manual-toolbar-count{display:block;margin-top:6px}.manual-search{padding:0 18px 20px}.manual-directory{grid-template-columns:1fr;gap:14px;padding:0 14px 24px}.manual-item{min-height:210px;padding:22px}.manual-content{padding:20px 16px}}
.manual-library-card{background:#f5f7fb;border-radius:0;box-shadow:none}.manual-hero{padding:64px max(5vw,28px) 60px;background:linear-gradient(115deg,#1b396c,#2d5db4);}.manual-hero-inner{max-width:1024px;margin:0 auto}.manual-hero-kicker{font-size:13px;letter-spacing:4px;color:#d6e6ff;opacity:1}.manual-hero h2{font-size:42px;line-height:1.2;margin:20px 0 16px}.manual-hero p{font-size:16px;color:#e8f1ff}.manual-hero-stats{display:none}.manual-toolbar{max-width:1024px;margin:0 auto;padding:38px 0 18px}.manual-toolbar h3{display:none}.manual-toolbar-count{font-size:14px;color:#66758c}.manual-search{max-width:1024px;margin:0 auto;padding:0 0 22px}.manual-directory{max-width:1024px;margin:0 auto;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;padding:0 0 42px}.manual-item{min-height:206px;padding:29px 26px 24px;border-color:#d8e1ee;border-radius:16px;box-shadow:0 4px 14px rgba(35,64,101,.04)}.manual-item:hover,.manual-item.active{transform:none;box-shadow:0 9px 22px rgba(31,91,183,.1)}.manual-item-index{margin-bottom:14px}.manual-item-title{font-size:23px;color:#111f36;margin-bottom:12px}.manual-item-desc{font-size:16px;line-height:1.65;color:#60718a;min-height:0}.manual-item-badges,.manual-item-meta{display:none}.manual-item-link{font-size:16px;margin-top:20px}.manual-content{max-width:1024px;margin:0 auto;padding:38px 0;background:#fff;border-top:1px solid #e3ebf3}.manual-no-results{grid-column:1/-1}@media(max-width:1080px){.manual-hero-inner,.manual-toolbar,.manual-search,.manual-directory,.manual-content{max-width:calc(100% - 48px)}}@media(max-width:800px){.manual-hero{padding:42px 24px}.manual-hero h2{font-size:32px}.manual-toolbar,.manual-search{padding-left:0;padding-right:0}.manual-directory{grid-template-columns:1fr;gap:16px}.manual-content{padding:20px 16px}}
.manual-toolbar,.manual-search{display:none}.manual-directory{padding-top:38px;max-width:1400px}.manual-directory .manual-item{min-width:0}.manual-embed{background:#fff;overflow:hidden}.manual-embed-frame{display:block;width:100%;min-height:1100px;border:0;background:#fff}.manual-actions{display:flex;gap:14px;align-items:center;margin-top:12px}.manual-delete{margin-top:0}.manual-delete button,.manual-edit{border:0;background:transparent;padding:0;font-size:13px;cursor:pointer}.manual-delete button{color:#c0392b}.manual-edit{color:#1d62cf}.manual-edit-modal[hidden]{display:none}.manual-edit-modal{position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(15,35,55,.55)}.manual-edit-dialog{width:min(560px,100%);background:#fff;border-radius:12px;box-shadow:0 18px 50px rgba(0,0,0,.25);padding:24px}.manual-edit-dialog h3{margin:0 0 18px;color:#173457}.manual-edit-dialog .form-group{margin-bottom:14px}.manual-edit-dialog .manual-edit-buttons{display:flex;justify-content:flex-end;gap:10px;margin-top:18px}</style>
@if($isSubscriptionPortal)
<style>
.subscription-manual-page{background:#f6f8fc;padding:0 0 64px!important}.subscription-manual-page .manual-library-card{background:transparent}.subscription-manual-page .manual-hero{padding:72px 48px 78px;background:linear-gradient(120deg,#1d3f7a,#2b5db5);border-radius:0}.subscription-manual-page .manual-hero-inner{max-width:1120px}.subscription-manual-page .manual-hero-kicker{font-size:13px;letter-spacing:4px;color:#dce9ff}.subscription-manual-page .manual-hero h2{font-size:clamp(38px,5vw,64px);letter-spacing:-.035em;margin:20px 0 16px}.subscription-manual-page .manual-hero p{font-size:18px;color:#e7efff}.subscription-manual-page .manual-directory{max-width:1120px;padding:38px 0 0;gap:20px}.subscription-manual-page .manual-item{min-height:250px;padding:30px;border-radius:22px;background:rgba(255,255,255,.92);box-shadow:0 14px 38px rgba(15,23,42,.06);border-color:#e4e7ec}.subscription-manual-page .manual-item:hover,.subscription-manual-page .manual-item.active{transform:translateY(-4px);border-color:#b9d0ff;box-shadow:0 20px 46px rgba(15,23,42,.1)}.subscription-manual-page .manual-item-index{color:#2563eb;letter-spacing:.12em}.subscription-manual-page .manual-item-title{font-size:27px;color:#172033}.subscription-manual-page .manual-item-desc{font-size:16px;color:#667085}.subscription-manual-page .manual-item-link{font-size:16px;color:#1d4ed8}.subscription-manual-page .manual-upload{max-width:1120px;margin:28px auto 0;background:#fff;border:1px solid #dbe5f5;border-radius:18px;padding:24px}.subscription-manual-page .manual-toolbar,.subscription-manual-page .manual-search{display:none}@media(max-width:800px){.subscription-manual-page .manual-hero{padding:48px 24px 54px}.subscription-manual-page .manual-directory{padding:24px 14px 0;grid-template-columns:1fr}.subscription-manual-page .manual-upload{margin:18px 14px 0}}
 .subscription-manual-layout{display:grid;grid-template-columns:220px minmax(0,1fr);gap:36px;max-width:1120px;margin:0 auto;padding:34px 0 70px}.subscription-manual-categories{align-self:start;position:sticky;top:20px;padding:18px 12px;border:1px solid #e0e7f0;border-radius:18px;background:#fff;box-shadow:0 8px 24px rgba(15,23,42,.04)}.subscription-category-heading{padding:0 10px 14px;color:#667085;font-size:13px;font-weight:700}.subscription-manual-categories a{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:11px 10px;border-radius:10px;color:#344054;text-decoration:none;font-size:14px;line-height:1.4}.subscription-manual-categories a:hover{color:#1d4ed8;background:#eff6ff}.subscription-manual-categories a b{color:#667085;font-size:12px;font-weight:500}.subscription-category-note{margin:12px 10px 0;padding-top:14px;border-top:1px solid #e4e7ec;color:#667085;font-size:12px;line-height:1.5}.subscription-category-empty{padding:10px;color:#98a2b3;font-size:13px}.subscription-manual-group{scroll-margin-top:20px;margin-bottom:42px}.subscription-group-heading{display:flex;align-items:end;justify-content:space-between;gap:16px;margin-bottom:18px}.subscription-group-heading h3{margin:0;color:#172033;font-size:24px;line-height:1.3}.subscription-group-heading span{color:#667085;font-size:13px}.subscription-manual-cards{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}.subscription-manual-cards .manual-item{min-height:220px}.subscription-manual-empty{padding:60px 20px;text-align:center;color:#667085;border:1px dashed #cbd5e1;border-radius:18px;background:#fff}@media(max-width:960px){.subscription-manual-layout{grid-template-columns:180px minmax(0,1fr);gap:20px;padding-left:18px;padding-right:18px}}@media(max-width:720px){.subscription-manual-layout{display:block;padding:20px 14px 48px}.subscription-manual-categories{position:static;margin-bottom:24px;display:flex;flex-wrap:wrap;gap:5px;padding:12px}.subscription-category-heading{width:100%;padding:4px 8px 8px}.subscription-manual-categories a{padding:8px 9px}.subscription-category-note{display:none}.subscription-manual-cards{grid-template-columns:1fr}.subscription-group-heading h3{font-size:21px}}
</style>
@endif
@endpush

@section('content')
<section class="content-header"><h1>{{ $manualPortalTitle }} <small>{{ $manualPortalSubtitle }}</small></h1></section>
<section class="content manual-page {{ $isSubscriptionPortal ? 'subscription-manual-page' : '' }}">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    @if($canManageManuals)
        <div class="box manual-card manual-upload">
            <h3 style="margin-top:0"><i class="fa fa-upload"></i> 上传操作手册</h3>
            <form method="post" action="{{ route($storeRoute) }}" enctype="multipart/form-data" class="row">
                @csrf
                <div class="col-md-4 form-group"><label>手册标题 <span class="text-red">*</span></label><input class="form-control" name="title" value="{{ old('title') }}" maxlength="191" placeholder="例如：广告费填写操作手册" required></div>
                @if($isSubscriptionPortal)<div class="col-md-3 form-group"><label>内容分类 <span class="text-red">*</span></label><select id="manual-upload-category" class="form-control" name="category" required onchange="selectManualCategory(this)"><option value="">请选择分类</option>@foreach($subscriptionCategories as $category)<option value="{{ $category }}" @selected(old('category') === $category)>{{ $category }}</option>@endforeach<option value="__custom__">＋新增分类</option></select><div class="manual-note">需要新分类时选择“新增分类”，输入分类名称即可。</div></div>@endif
                <div class="col-md-5 form-group"><label>HTML 文件 <span class="text-red">*</span></label><input class="form-control" type="file" name="manual_file" accept=".html,.htm,text/html" required><div class="manual-note">仅支持 .html 或 .htm 文件，单个文件不超过 20MB，上传后会自动清理脚本和危险链接。</div></div>
                <div class="col-md-3 form-group" style="padding-top:25px"><button class="btn btn-primary"><i class="fa fa-upload"></i> 上传并发布</button></div>
            </form>
        </div>
    @endif
    <div class="box manual-card manual-library-card">
        @if($manualTotal === 0)
            <div class="manual-empty"><i class="fa fa-book fa-3x"></i><h3>暂未上传操作手册</h3><p>{{ $isSubscriptionPortal || $isProcurementPortal || $isWarehousePortal ? '请联系 BOSS 上传操作手册。' : '请联系助理系统主管或副主管上传。' }}</p></div>
        @else
            <div class="manual-hero"><div class="manual-hero-inner"><div class="manual-hero-kicker">{{ $isSubscriptionPortal ? 'SUBSCRIPTION OPERATIONS KNOWLEDGE BASE' : ($isProcurementPortal ? 'PROCUREMENT REVIEW KNOWLEDGE BASE' : ($isWarehousePortal ? 'WAREHOUSE KNOWLEDGE BASE' : 'ASSISTANT KNOWLEDGE BASE')) }}</div><h2>{{ $isSubscriptionPortal ? '订阅运营教程' : ($isProcurementPortal ? '录入审核教程' : ($isWarehousePortal ? '仓库教程' : '助理工作知识库')) }}</h2><p>{{ $isSubscriptionPortal ? '选品审核、AI 开品、运营录入、Shopify 店铺、运营广告和常用工具' : ($isProcurementPortal ? '录入审核部门业务流程和操作规范汇总' : ($isWarehousePortal ? '仓库系统业务流程和操作规范汇总' : '店铺创建、下店操作、支付配置与域名系统教程汇总')) }}</p></div></div>
            @if($isSubscriptionPortal)
            <div class="subscription-manual-layout">
                <aside class="subscription-manual-categories" aria-label="内容分类">
                    <div class="subscription-category-heading">内容分类</div>
                    @foreach($manualCategories as $category => $categoryItems)
                        <a href="#subscription-category-{{ \Illuminate\Support\Str::slug($category) }}"><span>{{ $category }}</span><b>{{ $categoryItems->count() }}</b></a>
                    @endforeach
                    @if($manualCategories->isEmpty())<div class="subscription-category-empty">暂无分类内容</div>@endif
                    <div class="subscription-category-note">订阅运营系统教程独立管理</div>
                </aside>
                <main class="subscription-manual-groups">
                    @forelse($manualCategories as $category => $categoryItems)
                        <section class="subscription-manual-group" id="subscription-category-{{ \Illuminate\Support\Str::slug($category) }}">
                            <div class="subscription-group-heading"><h3>{{ $category }}</h3><span>共 {{ $categoryItems->count() }} 篇</span></div>
                            <div class="subscription-manual-cards">
                            @foreach($categoryItems as $item)
                                <a class="manual-item" href="{{ route($showRoute, $item) }}">
                                    <span class="manual-item-index">GUIDE {{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                    <span class="manual-item-title">{{ $item->title }}</span>
                                    <span class="manual-item-desc">{{ $item->summary ?: '订阅运营系统操作教程，点击进入查看完整内容。' }}</span>
                                    <span class="manual-item-meta">更新：{{ optional($item->updated_at)->timezone(config('app.timezone'))->format('Y-m-d') }}　·　{{ $item->original_filename ?: 'HTML' }}</span>
                                    <span class="manual-item-link">查看教程 <i class="fa fa-arrow-right"></i></span>
                                    @if($canManageManuals)
                                        <span class="manual-actions"><button type="button" class="manual-edit" data-edit-url="{{ route($updateRoute, $item) }}" data-edit-title="{{ $item->title }}" data-edit-category="{{ $item->category }}" onclick="event.preventDefault();event.stopPropagation();openManualEdit(this)"><i class="fa fa-pencil"></i> 编辑并替换</button><span class="manual-delete"><button type="button" onclick="event.preventDefault();event.stopPropagation();if(confirm('确定删除这篇操作手册吗？删除后无法恢复。')){document.getElementById('delete-manual-{{ $item->id }}').submit();}"><i class="fa fa-trash"></i> 删除教程</button></span></span>
                                    @endif
                                </a>
                                @if($canManageManuals)<form id="delete-manual-{{ $item->id }}" method="post" action="{{ route($destroyRoute, $item) }}" style="display:none">@csrf @method('delete')</form>@endif
                            @endforeach
                            </div>
                        </section>
                    @empty
                        <div class="subscription-manual-empty">暂无订阅运营教程，请由 BOSS 上传第一篇教程。</div>
                    @endforelse
                </main>
            </div>
            @else
            <div class="manual-toolbar"><h3>教程目录</h3><span class="manual-toolbar-count">{{ $manualKeyword !== '' ? '搜索到 ' . $manuals->count() . ' 篇 · ' : '' }}共 {{ $manualTotal }} 篇</span></div>
            <form method="get" action="{{ route($indexRoute) }}" class="manual-search">
                <input type="search" name="q" value="{{ $manualKeyword }}" placeholder="搜索教程名称或 HTML 文件名">
                <button type="submit"><i class="fa fa-search"></i> 搜索</button>
                @if($manualKeyword !== '')<a class="btn btn-default" href="{{ route($indexRoute) }}">重置</a>@endif
            </form>
            <div class="manual-directory">
                @forelse($manuals as $item)
                    <a class="manual-item {{ $manual && $manual->id === $item->id ? 'active' : '' }}" href="{{ route($showRoute, $item) }}">
                        <span class="manual-item-index">教程 {{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        <span class="manual-item-title">{{ $item->title }}</span>
                        <span class="manual-item-desc">{{ $item->summary ?: '助理系统业务操作说明，点击进入查看完整内容。' }}</span>
                        <span class="manual-item-badges"><span class="manual-item-badge"><i class="fa fa-list"></i> {{ $item->chapter_count }} 个章节</span><span class="manual-item-badge"><i class="fa fa-image"></i> {{ $item->image_count }} 张图片</span></span>
                        <span class="manual-item-meta">更新：{{ optional($item->updated_at)->timezone(config('app.timezone'))->format('Y-m-d') }}　·　{{ $item->uploaded_by_name ?: '系统' }}　·　{{ $item->original_filename ?: 'HTML' }}</span>
                        <span class="manual-item-link">查看教程 <i class="fa fa-arrow-right"></i></span>
                        @if($canManageManuals)
                            <span class="manual-actions">
                                <button type="button" class="manual-edit" data-edit-url="{{ route($updateRoute, $item) }}" data-edit-title="{{ $item->title }}" onclick="event.preventDefault();event.stopPropagation();openManualEdit(this)"><i class="fa fa-pencil"></i> 编辑并替换</button>
                                <span class="manual-delete"><button type="button" onclick="event.preventDefault();event.stopPropagation();if(confirm('确定删除这篇操作手册吗？删除后无法恢复。')){document.getElementById('delete-manual-{{ $item->id }}').submit();}"><i class="fa fa-trash"></i> 删除教程</button></span>
                            </span>
                        @endif
                    </a>
                    @if($canManageManuals)
                        <form id="delete-manual-{{ $item->id }}" method="post" action="{{ route($destroyRoute, $item) }}" style="display:none">@csrf @method('delete')</form>
                    @endif
                @empty
                    <div class="manual-no-results"><i class="fa fa-search fa-2x"></i><h3>没有找到匹配的教程</h3><p>请更换关键词后重新搜索。</p></div>
                @endforelse
            </div>
            @endif
        @endif
    </div>
</section>
@if($canManageManuals)
<div id="manual-edit-modal" class="manual-edit-modal" hidden>
    <form id="manual-edit-form" class="manual-edit-dialog" method="post" enctype="multipart/form-data">
        @csrf @method('put')
        <h3><i class="fa fa-pencil"></i> 编辑并替换操作手册</h3>
        <div class="form-group"><label>手册标题 <span class="text-red">*</span></label><input id="manual-edit-title" class="form-control" name="title" maxlength="191" required></div>
        @if($isSubscriptionPortal)<div class="form-group"><label>内容分类 <span class="text-red">*</span></label><select id="manual-edit-category" class="form-control" name="category" required>@foreach($subscriptionCategories as $category)<option value="{{ $category }}">{{ $category }}</option>@endforeach</select></div>@endif
        <div class="form-group"><label>新的 HTML 文件 <span class="text-red">*</span></label><input class="form-control" type="file" name="manual_file" accept=".html,.htm,text/html" required><div class="manual-note">上传后会覆盖当前手册内容，教程排序和记录编号保持不变。仅支持 HTML 文件，单个文件不超过 20MB。</div></div>
        <div class="manual-edit-buttons"><button type="button" class="btn btn-default" onclick="closeManualEdit()">取消</button><button type="submit" class="btn btn-primary"><i class="fa fa-upload"></i> 上传并覆盖</button></div>
    </form>
</div>
<script>
function openManualEdit(button){const modal=document.getElementById('manual-edit-modal');document.getElementById('manual-edit-form').action=button.dataset.editUrl;document.getElementById('manual-edit-title').value=button.dataset.editTitle||'';const category=document.getElementById('manual-edit-category');if(category&&button.dataset.editCategory){category.value=button.dataset.editCategory}modal.hidden=false;document.body.style.overflow='hidden'}
function selectManualCategory(select){if(select.value!=='__custom__')return;const value=window.prompt('请输入新的分类名称');if(value&&value.trim()){const name=value.trim();const option=Array.from(select.options).find(item=>item.value===name);if(!option){const newOption=new Option(name,name);select.insertBefore(newOption,select.options[select.options.length-1])}select.value=name}else{select.value=''}}
function closeManualEdit(){document.getElementById('manual-edit-modal').hidden=true;document.body.style.overflow=''}
document.getElementById('manual-edit-modal')?.addEventListener('click',function(event){if(event.target===this)closeManualEdit()});
</script>
@endif

@endsection


