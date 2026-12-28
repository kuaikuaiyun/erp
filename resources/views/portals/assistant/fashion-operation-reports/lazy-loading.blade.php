@extends('portal.layout')

@section('page_title', ($reportProjectLabel ?? '运营报表').'运营报表')

@push('styles')
<style>
.fashion-report-loading{min-height:calc(100vh - 120px);display:flex;align-items:center;justify-content:center;padding:30px}
.fashion-report-loading-card{width:min(720px,92vw);padding:42px 36px;border:0;border-radius:14px;background:#fff;box-shadow:0 8px 28px rgba(27,62,91,.12);text-align:center}
.fashion-report-loading-icon{width:58px;height:58px;margin:0 auto 20px;border:5px solid #dcecf6;border-top-color:#2587bd;border-radius:50%;animation:fashion-report-spin .85s linear infinite}
.fashion-report-loading-card h3{margin:0 0 9px;color:#173d5f;font-weight:600}.fashion-report-loading-card p{margin:0;color:#708699}
.fashion-report-loading-progress{height:6px;margin-top:24px;border-radius:4px;background:#eaf2f7;overflow:hidden}.fashion-report-loading-progress span{display:block;width:38%;height:100%;border-radius:4px;background:linear-gradient(90deg,#2587bd,#66b9df);animation:fashion-report-progress 1.3s ease-in-out infinite}
.fashion-report-loading-error{display:none;margin-top:20px;color:#c0392b}.fashion-report-loading-error .btn{margin-top:12px}
@keyframes fashion-report-spin{to{transform:rotate(360deg)}}@keyframes fashion-report-progress{0%{transform:translateX(-110%)}100%{transform:translateX(280%)}}
</style>
@endpush

@section('content')
<section class="content-header"><h1>{{ $reportProjectLabel }}运营报表 <small>正在准备报表数据</small></h1></section>
<section class="content fashion-report-loading">
    <div class="fashion-report-loading-card">
        <div class="fashion-report-loading-icon" aria-hidden="true"></div>
        <h3>报表页面已打开</h3>
        <p>正在后台统计订单、广告费及个人业绩，请稍候……</p>
        <div class="fashion-report-loading-progress"><span></span></div>
        <div class="fashion-report-loading-error" id="fashion-report-loading-error">
            <div><i class="fa fa-exclamation-circle"></i> 报表加载失败，请重新加载。</div>
            <button type="button" class="btn btn-primary" onclick="window.location.reload()"><i class="fa fa-refresh"></i> 重新加载</button>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
(function(){
    var url=@json($reportLoadUrl),errorBox=document.getElementById('fashion-report-loading-error');
    fetch(url,{credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}})
        .then(function(response){if(!response.ok)throw new Error('HTTP '+response.status);return response.text();})
        .then(function(html){document.open();document.write(html);document.close();})
        .catch(function(){
            document.querySelector('.fashion-report-loading-icon').style.animation='none';
            document.querySelector('.fashion-report-loading-progress').style.display='none';
            errorBox.style.display='block';
        });
})();
</script>
@endpush
