@extends('portal.layout')

@section('page_title', '订阅项目报表')

@push('styles')
<style>
.subscription-report-loading{min-height:calc(100vh - 120px);display:flex;align-items:center;justify-content:center;padding:30px}
.subscription-report-loading-card{width:min(720px,92vw);padding:42px 36px;border:0;border-radius:14px;background:#fff;box-shadow:0 8px 28px rgba(27,62,91,.12);text-align:center}
.subscription-report-loading-icon{position:relative;width:58px;height:58px;margin:0 auto 20px;border:5px solid #dcecf6;border-top-color:#2587bd;border-radius:50%;animation:subscription-report-spin .85s linear infinite}
.subscription-report-loading-card h3{margin:0 0 9px;color:#173d5f;font-weight:600}.subscription-report-loading-card p{margin:0;color:#708699}
.subscription-report-loading-progress{height:6px;margin-top:24px;border-radius:4px;background:#eaf2f7;overflow:hidden}.subscription-report-loading-progress span{display:block;width:38%;height:100%;border-radius:4px;background:linear-gradient(90deg,#2587bd,#66b9df);animation:subscription-report-progress 1.3s ease-in-out infinite}
.subscription-report-loading-error{display:none;margin-top:20px;color:#c0392b}.subscription-report-loading-error .btn{margin-top:12px}
@keyframes subscription-report-spin{to{transform:rotate(360deg)}}@keyframes subscription-report-progress{0%{transform:translateX(-110%)}100%{transform:translateX(280%)}}
</style>
@endpush

@section('content')
<section class="content-header"><h1>订阅项目报表 <small>正在准备报表数据</small></h1></section>
<section class="content subscription-report-loading">
    <div class="subscription-report-loading-card">
        <div class="subscription-report-loading-icon" aria-hidden="true"></div>
        <h3>报表页面已打开</h3>
        <p>正在后台统计订单、广告费及个人业绩，请稍候……</p>
        <div class="subscription-report-loading-progress"><span></span></div>
        <div class="subscription-report-loading-error" id="subscription-report-loading-error">
            <div><i class="fa fa-exclamation-circle"></i> <span data-loading-error-message>报表加载失败，请重新加载。</span></div>
            <button type="button" class="btn btn-primary" onclick="window.location.reload()"><i class="fa fa-refresh"></i> 重新加载</button>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
(function(){
    var url=@json($reportLoadUrl),errorBox=document.getElementById('subscription-report-loading-error'),maxAttempts=3;
    function delay(milliseconds){return new Promise(function(resolve){window.setTimeout(resolve,milliseconds);});}
    function loadReport(attempt){
        return fetch(url,{credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest','Accept':'text/html'}})
            .then(function(response){
                if(response.ok)return response.text();
                var error=new Error('HTTP '+response.status);
                error.status=response.status;
                throw error;
            })
            .catch(function(error){
                var retryable=!error.status||error.status===429||error.status>=500;
                if(retryable&&attempt<maxAttempts)return delay(1200*attempt).then(function(){return loadReport(attempt+1);});
                throw error;
            });
    }
    loadReport(1)
        .then(function(html){
            if(!html||!html.trim())throw new Error('EMPTY_RESPONSE');
            document.open();
            document.write(html);
            document.close();
        })
        .catch(function(error){
            document.querySelector('.subscription-report-loading-icon').style.animation='none';
            document.querySelector('.subscription-report-loading-progress').style.display='none';
            var message=errorBox.querySelector('[data-loading-error-message]');
            message.textContent=error&&error.status
                ? '报表加载失败（HTTP '+error.status+'），请重新加载。'
                : '网络波动或统计超时，请重新加载。';
            errorBox.style.display='block';
        });
})();
</script>
@endpush
