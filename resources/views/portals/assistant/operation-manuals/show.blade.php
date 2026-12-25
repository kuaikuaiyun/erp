@extends('portal.layout')

@section('page_title', $manual->title)

@push('styles')
<style>
.manual-detail-header{display:none}.manual-detail-page{width:100%;max-width:none!important;margin:0!important;padding:0!important}.manual-detail-hero,.manual-detail-bar{display:none}.manual-detail-body{padding:0;background:#fff;border-radius:0;box-shadow:none;overflow:hidden}.manual-detail-frame{display:block;width:100%;height:calc(100vh - 42px);min-height:calc(100vh - 42px);border:0;background:#fff}.manual-detail-body h1,.manual-detail-body h2,.manual-detail-body h3{color:#214a65;line-height:1.35;margin-top:1.4em}.manual-detail-body p{margin:0 0 1em}.manual-detail-body img{max-width:100%;height:auto}.manual-detail-body table{max-width:100%;border-collapse:collapse}.manual-detail-body th,.manual-detail-body td{border:1px solid #d8e2e9;padding:8px}.manual-detail-body pre,.manual-detail-body code{background:#f4f7fa;border-radius:4px;padding:2px 5px}.manual-detail-body pre{padding:12px;overflow:auto}@media(max-width:800px){.manual-detail-frame{height:calc(100vh - 42px);min-height:calc(100vh - 42px)}}
</style>
@endpush

@section('content')
<section class="content-header manual-detail-header"><h1>{{ $manualPortalTitle }} <small>{{ $manualPortalSubtitle }}</small></h1></section>
<section class="content manual-detail-page">
    <div class="manual-detail-hero"><div class="manual-detail-kicker">{{ $isSubscriptionPortal ? 'SUBSCRIPTION OPERATIONS KNOWLEDGE BASE' : ($isProcurementPortal ? 'PROCUREMENT REVIEW KNOWLEDGE BASE' : ($isWarehousePortal ? 'WAREHOUSE KNOWLEDGE BASE' : 'ASSISTANT KNOWLEDGE BASE')) }}</div><h1>{{ $manual->title }}</h1><p>{{ $manualPortalSubtitle }} · 教程详情</p></div>
    <div class="manual-detail-bar"><a href="{{ route($indexRoute) }}"><i class="fa fa-arrow-left"></i> 返回教程目录</a><span class="manual-detail-meta">发布人：{{ $manual->uploaded_by_name ?: '系统' }}　·　文件：{{ $manual->original_filename ?: 'HTML' }}</span></div>
    <article class="manual-detail-body"><iframe class="manual-detail-frame" title="{{ $manual->title }}" allow="fullscreen; clipboard-read; clipboard-write" srcdoc="{{ e($manual->display_html ?? $manual->html_content) }}"></iframe></article>
</section>
@endsection
