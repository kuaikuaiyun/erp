@extends('portal.layout')

@section('page_title', '操作手册')

@push('styles')
<style>
.manual-page{width:100%;max-width:none}.manual-card{border:0;border-radius:10px;box-shadow:0 4px 18px rgba(31,61,84,.08);overflow:hidden}.manual-library-card{background:#f5f8fc}.manual-hero{padding:42px 48px;background:linear-gradient(115deg,#18345f,#2e61bd);color:#fff;margin-bottom:0}.manual-hero-kicker{font-size:12px;letter-spacing:4px;opacity:.78;margin-bottom:12px}.manual-hero h2{margin:0 0 12px;font-size:34px;font-weight:700}.manual-hero p{margin:0;font-size:15px;opacity:.9}.manual-section-head{display:flex;align-items:center;justify-content:space-between;padding:28px 36px 16px;color:#173457}.manual-section-head h3{margin:0;font-size:21px}.manual-section-head span{color:#7c8d9d;font-size:13px}.manual-directory{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;margin:0 0 24px;padding:0 36px}.manual-item{display:flex;flex-direction:column;min-height:205px;padding:28px 26px 24px;color:#173457;background:#fff;border:1px solid #d8e3ef;border-radius:16px;box-shadow:0 8px 22px rgba(31,61,84,.06);transition:transform .15s ease,box-shadow .15s ease,border-color .15s ease}.manual-item:hover,.manual-item.active{color:#173457;text-decoration:none;border-color:#a9c7ef;box-shadow:0 12px 28px rgba(31,91,183,.14);transform:translateY(-2px)}.manual-item-index{color:#2865d5;font-size:13px;font-weight:600;margin-bottom:14px}.manual-item-title{font-size:22px;font-weight:700;line-height:1.35;margin-bottom:12px}.manual-item-desc{font-size:14px;color:#6c7e93;line-height:1.6;flex:1}.manual-item-meta{color:#98a6b2;font-size:12px;margin-top:12px}.manual-item-link{font-size:14px;color:#1d62cf;font-weight:600;margin-top:18px}.manual-content{padding:38px 56px;background:#fff;min-width:0;border-top:1px solid #e3ebf3}.manual-body{max-width:1120px;margin:0 auto;color:#334d66;font-size:15px;line-height:1.85;overflow-wrap:anywhere}.manual-body h1,.manual-body h2,.manual-body h3{color:#214a65;line-height:1.35;margin-top:1.4em}.manual-body p{margin:0 0 1em}.manual-content img{max-width:100%;height:auto}.manual-content table{max-width:100%;border-collapse:collapse}.manual-content th,.manual-content td{border:1px solid #d8e2e9;padding:7px}.manual-upload{background:#f8fbfd;border:1px dashed #a9c9da;padding:18px;border-radius:8px;margin-bottom:18px}.manual-upload .form-group{margin-bottom:12px}.manual-empty{padding:80px 20px;text-align:center;color:#8798a5}.manual-meta{color:#91a0aa;font-size:12px}.manual-note{font-size:12px;color:#738794;margin-top:8px}@media(max-width:800px){.manual-hero{padding:28px 24px}.manual-hero h2{font-size:28px}.manual-section-head{padding:22px 18px 14px}.manual-directory{grid-template-columns:1fr;gap:14px;padding:0 14px}.manual-item{min-height:160px;padding:22px}.manual-content{padding:20px 16px}}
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
                <div class="col-md-5 form-group"><label>HTML 文件 <span class="text-red">*</span></label><input class="form-control" type="file" name="manual_file" accept=".html,.htm,text/html" required><div class="manual-note">仅支持 .html 或 .htm 文件，单个文件不超过 5MB，上传后会自动清理脚本和危险链接。</div></div>
                <div class="col-md-3 form-group" style="padding-top:25px"><button class="btn btn-primary"><i class="fa fa-upload"></i> 上传并发布</button></div>
            </form>
        </div>
    @endif
    <div class="box manual-card manual-library-card">
        @if($manuals->isEmpty())
            <div class="manual-empty"><i class="fa fa-book fa-3x"></i><h3>暂未上传操作手册</h3><p>请联系助理系统主管或副主管上传。</p></div>
        @else
            <div class="manual-hero"><div class="manual-hero-kicker">ASSISTANT KNOWLEDGE BASE</div><h2>助理系统操作手册</h2><p>店铺创建、下店操作、支付配置与域名系统操作手册汇总</p></div>
            <div class="manual-section-head"><h3>助理系统操作手册</h3><span>共 {{ $manuals->count() }} 篇</span></div>
            <div class="manual-directory">
                @foreach($manuals as $item)<a class="manual-item {{ $manual && $manual->id === $item->id ? 'active' : '' }}" href="{{ route('assistant.operation-manuals.index', ['manual' => $item->id]) }}"><span class="manual-item-index">手册 {{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span><span class="manual-item-title">{{ $item->title }}</span><span class="manual-item-desc">助理系统业务操作说明，点击进入查看完整内容。</span><span class="manual-item-meta">更新时间：{{ optional($item->updated_at)->timezone(config('app.timezone'))->format('Y-m-d') }}</span><span class="manual-item-link">查看手册 →</span></a>@endforeach
            </div>
            <article class="manual-content">
                    <h2 style="margin-top:0">{{ $manual->title }}</h2>
                    <div class="manual-meta">发布人：{{ $manual->uploaded_by_name ?: '系统' }}　·　文件：{{ $manual->original_filename ?: 'HTML' }}</div>
                    @if($canManageManuals)
                        <details style="margin-top:16px"><summary class="btn btn-default btn-sm"><i class="fa fa-pencil"></i> 编辑当前手册</summary>
                            <form method="post" action="{{ route('assistant.operation-manuals.update', $manual) }}" enctype="multipart/form-data" class="manual-upload" style="margin-top:12px">
                                @csrf @method('put')
                                <div class="form-group"><label>手册标题 <span class="text-red">*</span></label><input class="form-control" name="title" value="{{ $manual->title }}" maxlength="191" required></div>
                                <div class="form-group"><label>替换 HTML 文件 <small class="text-muted">不选择则只修改标题</small></label><input class="form-control" type="file" name="manual_file" accept=".html,.htm,text/html"></div>
                                <button class="btn btn-primary"><i class="fa fa-save"></i> 保存修改</button>
                            </form>
                        </details>
                    @endif
                    <hr>
                    <div class="manual-body">{!! $manual->html_content !!}</div>
            </article>
        @endif
    </div>
</section>
@endsection

