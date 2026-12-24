@extends('portal.layout')

@section('page_title', '操作手册')

@push('styles')
<style>
.manual-page{width:100%;max-width:none}.manual-card{border:0;border-radius:10px;box-shadow:0 4px 18px rgba(31,61,84,.08);overflow:hidden}.manual-layout{display:grid;grid-template-columns:280px minmax(0,1fr);min-height:540px}.manual-list{background:#f5f9fc;border-right:1px solid #e2ebf2;padding:18px}.manual-list-title{font-weight:600;color:#31536b;margin:0 0 12px}.manual-item{display:block;border-radius:7px;padding:11px 12px;color:#416276;margin-bottom:6px;background:#fff;border:1px solid transparent}.manual-item:hover,.manual-item.active{background:#e5f3fb;border-color:#8cc9e8;color:#126f9c;text-decoration:none}.manual-item small{display:block;color:#8a9aa6;margin-top:4px}.manual-content{padding:32px 44px;background:#fff;min-width:0}.manual-content h1,.manual-content h2,.manual-content h3{color:#214a65}.manual-content img{max-width:100%;height:auto}.manual-content table{max-width:100%;border-collapse:collapse}.manual-content th,.manual-content td{border:1px solid #d8e2e9;padding:7px}.manual-upload{background:#f8fbfd;border:1px dashed #a9c9da;padding:18px;border-radius:8px;margin-bottom:18px}.manual-upload .form-group{margin-bottom:12px}.manual-empty{padding:80px 20px;text-align:center;color:#8798a5}.manual-meta{color:#91a0aa;font-size:12px}.manual-note{font-size:12px;color:#738794;margin-top:8px}@media(max-width:800px){.manual-layout{display:block}.manual-list{border-right:0;border-bottom:1px solid #e2ebf2}.manual-content{padding:20px 16px}}
</style>
@endpush

@section('content')
<section class="content-header"><h1>操作手册 <small>助理系统业务操作说明</small></h1></section>
<section class="content manual-page">
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    @if($canManageManuals)
        <div class="box manual-card manual-upload">
            <h3 style="margin-top:0"><i class="fa fa-upload"></i> 上传操作手册</h3>
            <form method="post" action="{{ route('assistant.operation-manuals.store') }}" enctype="multipart/form-data" class="row">
                @csrf
                <div class="col-md-4 form-group"><label>手册标题 <span class="text-red">*</span></label><input class="form-control" name="title" value="{{ old('title') }}" maxlength="191" placeholder="例如：广告费填写操作手册" required></div>
                <div class="col-md-5 form-group"><label>HTML 文件 <span class="text-red">*</span></label><input class="form-control" type="file" name="manual_file" accept=".html,.htm,.txt,text/html" required><div class="manual-note">仅支持 HTML 文件，单个文件不超过 5MB，上传后会自动清理脚本和危险链接。</div></div>
                <div class="col-md-3 form-group" style="padding-top:25px"><button class="btn btn-primary"><i class="fa fa-upload"></i> 上传并发布</button></div>
            </form>
        </div>
    @endif
    <div class="box manual-card">
        @if($manuals->isEmpty())
            <div class="manual-empty"><i class="fa fa-book fa-3x"></i><h3>暂未上传操作手册</h3><p>请联系助理系统主管或副主管上传。</p></div>
        @else
            <div class="manual-layout">
                <aside class="manual-list"><h4 class="manual-list-title"><i class="fa fa-book"></i> 手册目录</h4>
                    @foreach($manuals as $item)<a class="manual-item {{ $manual && $manual->id === $item->id ? 'active' : '' }}" href="{{ route('assistant.operation-manuals.index', ['manual' => $item->id]) }}">{{ $item->title }}<small>{{ $item->created_at?->format('Y-m-d H:i') }}</small></a>@endforeach
                </aside>
                <article class="manual-content">
                    <h2 style="margin-top:0">{{ $manual->title }}</h2>
                    <div class="manual-meta">发布人：{{ $manual->uploaded_by_name ?: '系统' }}　·　文件：{{ $manual->original_filename ?: 'HTML' }}</div>
                    @if($canManageManuals)
                        <details style="margin-top:16px"><summary class="btn btn-default btn-sm"><i class="fa fa-pencil"></i> 编辑当前手册</summary>
                            <form method="post" action="{{ route('assistant.operation-manuals.update', $manual) }}" enctype="multipart/form-data" class="manual-upload" style="margin-top:12px">
                                @csrf @method('put')
                                <div class="form-group"><label>手册标题 <span class="text-red">*</span></label><input class="form-control" name="title" value="{{ $manual->title }}" maxlength="191" required></div>
                                <div class="form-group"><label>替换 HTML 文件 <small class="text-muted">不选择则只修改标题</small></label><input class="form-control" type="file" name="manual_file" accept=".html,.htm,.txt,text/html"></div>
                                <button class="btn btn-primary"><i class="fa fa-save"></i> 保存修改</button>
                            </form>
                        </details>
                    @endif
                    <hr>
                    <div>{!! $manual->html_content !!}</div>
                </article>
            </div>
        @endif
    </div>
</section>
@endsection

