@extends('portal.layout')

@section('page_title', $manual->title)

@push('styles')
<style>
.manual-detail-page{max-width:1320px;margin:0 auto;padding:0 20px 40px}.manual-detail-hero{padding:36px 44px;background:linear-gradient(115deg,#18345f,#2e61bd);color:#fff;border-radius:14px 14px 0 0}.manual-detail-kicker{font-size:12px;letter-spacing:4px;opacity:.78;margin-bottom:12px}.manual-detail-hero h1{margin:0 0 10px;font-size:34px}.manual-detail-hero p{margin:0;opacity:.9}.manual-detail-bar{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 24px;background:#fff;border-bottom:1px solid #e2ebf2}.manual-detail-bar a{color:#1d62cf}.manual-detail-meta{color:#91a0aa;font-size:12px}.manual-detail-body{padding:0;background:#fff;border-radius:0 0 14px 14px;box-shadow:0 5px 20px rgba(31,61,84,.08);overflow:hidden}.manual-detail-frame{display:block;width:100%;min-height:1500px;border:0;background:#fff}.manual-detail-body h1,.manual-detail-body h2,.manual-detail-body h3{color:#214a65;line-height:1.35;margin-top:1.4em}.manual-detail-body p{margin:0 0 1em}.manual-detail-body img{max-width:100%;height:auto}.manual-detail-body table{max-width:100%;border-collapse:collapse}.manual-detail-body th,.manual-detail-body td{border:1px solid #d8e2e9;padding:8px}.manual-detail-body pre,.manual-detail-body code{background:#f4f7fa;border-radius:4px;padding:2px 5px}.manual-detail-body pre{padding:12px;overflow:auto}@media(max-width:800px){.manual-detail-page{padding:0 10px 24px}.manual-detail-hero{padding:28px 22px}.manual-detail-hero h1{font-size:28px}.manual-detail-body{padding:24px 20px}}
</style>
@endpush

@section('content')
<section class="content-header"><h1>操作手册 <small>助理系统业务操作说明</small></h1></section>
<section class="content manual-detail-page">
    <div class="manual-detail-hero"><div class="manual-detail-kicker">ASSISTANT KNOWLEDGE BASE</div><h1>{{ $manual->title }}</h1><p>助理系统操作手册 · 教程详情</p></div>
    <div class="manual-detail-bar"><a href="{{ route('assistant.operation-manuals.index') }}"><i class="fa fa-arrow-left"></i> 返回教程目录</a><span class="manual-detail-meta">发布人：{{ $manual->uploaded_by_name ?: '系统' }}　·　文件：{{ $manual->original_filename ?: 'HTML' }}</span></div>
    <article class="manual-detail-body"><iframe class="manual-detail-frame" title="{{ $manual->title }}" sandbox="allow-same-origin" srcdoc="{{ e($manual->html_content) }}"></iframe></article>
</section>
@endsection
