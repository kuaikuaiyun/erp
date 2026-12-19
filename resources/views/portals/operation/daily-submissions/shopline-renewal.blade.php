@extends('portal.layout')
@section('page_title', 'shopline套餐续费和佣金支付')
@include('portals.operation.daily-submissions.partials.template-assets')
@push('styles')
<style>
.sl-renewal-card{border:0;border-radius:12px;box-shadow:0 5px 18px rgba(31,67,98,.09);overflow:visible}.sl-renewal-form{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:14px;padding:18px}.sl-renewal-form .form-group{margin:0}.sl-renewal-form label{color:#526d82}.sl-renewal-form .form-control{min-height:38px;border-radius:6px}.sl-renewal-form .remark,.sl-renewal-actions{grid-column:1/-1}.sl-renewal-table{min-width:1050px;margin:0}.sl-renewal-table td{overflow-wrap:anywhere}.sl-renewal-table th{background:#eaf3f9;text-align:center}.status-pill{display:inline-block;padding:4px 10px;border-radius:14px;font-size:12px}.status-pill.pending{background:#fff0c2;color:#986700}.status-pill.processing{background:#dbeeff;color:#1769aa}.status-pill.processed{background:#dff5e9;color:#18784c}.status-pill.rejected{background:#fde2e2;color:#b42318}@media(max-width:900px){.sl-renewal-form{grid-template-columns:1fr}.sl-renewal-form .remark,.sl-renewal-actions{grid-column:auto}}
</style>
@endpush
@section('content')
<section class="content-header"><h1>shopline套餐续费和佣金支付 <small>提交店铺续费或佣金支付需求</small></h1></section>
<section class="content daily-submission-template-page">
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger"><strong>提交失败：</strong>{{ $errors->first() }}</div>@endif
<div class="box sl-renewal-card"><div class="box-header with-border"><h3 class="box-title">填写需求</h3></div>
<form method="post" action="{{ route('operation.daily-submissions.shopline-renewal.store') }}">@csrf
<div class="sl-renewal-form">
@if($isBoss)<div class="form-group"><label>提交运营账号 *</label><select class="form-control" id="sl-renewal-operator" name="operator_user_id" data-url="{{ route('operation.daily-submissions.index',['type'=>'shopline-renewal']) }}" required>@foreach($operatorOptions as $operator)<option value="{{ $operator->id }}" @selected((int)$selectedOperator->id===(int)$operator->id)>{{ $operator->name ?: $operator->username }}（{{ $operator->username }}）</option>@endforeach</select></div>@endif
<div class="form-group">
    <label for="shopline-item">续费内容 *</label>
    <select id="shopline-item" class="form-control" name="item_name" required>
        <option value="">请选择续费内容</option>
        @foreach($shoplineItems as $name)
            <option value="{{ $name }}" @selected(old('item_name') === $name)>{{ $name }}</option>
        @endforeach
    </select>
</div>
<div class="form-group">
    <label for="shopline-store">店铺 *</label>
    <select class="form-control" id="shopline-store" name="store_id" data-filter-multiselect
            data-placeholder="请选择店铺" data-search-placeholder="搜索店铺名称或域名" aria-required="true">
        <option value="">请选择店铺</option>
        @foreach($shoplineStores as $store)
            <option value="{{ $store->id }}" data-domain="{{ $store->domain }}" data-project="{{ trim((string) $store->project) }}"
                    @selected((string) old('store_id') === (string) $store->id)>{{ $store->shop_name }} · {{ $store->domain }}{{ $store->shop_status === 'stopped' ? '（停用）' : ($store->shop_status === 'abandoned' ? '（弃用）' : '') }}</option>
        @endforeach
    </select>
    @if($shoplineStores->isEmpty())
        <small class="text-muted">该账号暂无店铺名和域名完整的 shopline 店铺。</small>
    @endif
    <small id="shopline-error" class="text-danger" role="alert"></small>
</div>
<div class="form-group">
    <label for="shopline-domain">域名</label>
    <input id="shopline-domain" class="form-control" placeholder="选择店铺后自动带出" readonly>
</div>
<div class="form-group">
    <label for="shopline-project">所属项目 *</label>
    <select class="form-control" id="shopline-project" name="assistant_project_id" required>
        <option value="">请选择所属项目</option>
        @foreach($projects as $project)
            <option value="{{ $project->id }}" @selected((string) old('assistant_project_id') === (string) $project->id)>{{ $project->name }}</option>
        @endforeach
    </select>
</div>
<div class="form-group remark"><label>备注</label><textarea class="form-control" name="remark" rows="4" maxlength="2000" placeholder="可填写到期时间、套餐或付款说明">{{ old('remark') }}</textarea></div>
<div class="sl-renewal-actions"><button type="submit" class="btn btn-primary" disabled><i class="fa fa-send"></i> 提交需求</button></div>
</div></form></div>
<div class="box sl-renewal-card"><div class="box-header with-border"><h3 class="box-title">提交记录 <small>共 {{ $history->total() }} 条</small></h3></div><div class="table-responsive"><table class="table table-bordered table-hover sl-renewal-table"><thead><tr><th>提交时间</th><th>运营</th><th>所属项目</th><th>续费内容</th><th>店铺</th><th>域名</th><th>备注</th><th>状态</th><th>助理回复</th><th>处理人/时间</th></tr></thead><tbody>
@forelse($history as $item)<tr><td>{{ $item->created_at?->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i') }}</td><td>{{ $item->operator_name }}</td><td>{{ $item->project_name ?: '—' }}</td><td>{{ $item->item_name }}</td><td>{{ $item->store_name }}</td><td>{{ $item->domain }}</td><td style="white-space:pre-wrap">{{ $item->remark ?: '—' }}</td><td><span class="status-pill {{ $item->status }}">{{ $item->statusLabel() }}</span></td><td style="white-space:pre-wrap">{{ $item->response_text ?: '—' }}</td><td>{{ $item->processed_by_name ?: '—' }}@if($item->processed_at)<br><small>{{ $item->processed_at->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i') }}</small>@endif</td></tr>
@empty<tr><td colspan="10" class="text-center text-muted">暂无提交记录</td></tr>@endforelse
</tbody></table></div>@include('portals.assistant.partials.advertising-template-pagination',['paginator'=>$history,'unit'=>'条记录'])</div>
</section>
@endsection
@push('scripts')
<script>
(function () {
    const operator = document.getElementById('sl-renewal-operator');
    if (operator) operator.addEventListener('change', function () {
        location.href = this.dataset.url + '?operator_user_id=' + encodeURIComponent(this.value);
    });
    const store = document.getElementById('shopline-store');
    const project = document.getElementById('shopline-project');
    const domain = document.getElementById('shopline-domain');
    const error = document.getElementById('shopline-error');
    const submit = store.form.querySelector('button.btn-primary');
    function syncStore(reset) {
        const option = store.selectedOptions[0];
        const name = option?.dataset.project || '';
        domain.value = option?.dataset.domain || '';
        error.textContent = '';
        if (reset || name) {
            project.value = name ? Array.from(project.options).find(o => o.text.trim() === name)?.value || '' : '';
        }
        for (const option of project.options) {
            option.disabled = !!name && option.text.trim() !== name;
        }
        if (name && !project.value) error.textContent = '所属项目「' + name + '」不可用，请联系助理核对。';
        submit.disabled = !store.value || !!error.textContent;
    }
    store.addEventListener('change', () => syncStore(true));
    window.addEventListener('pageshow', () => syncStore(false));
    syncStore(false);
})();
</script>
@endpush
