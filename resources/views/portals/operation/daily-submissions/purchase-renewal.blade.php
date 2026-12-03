@extends('portal.layout')
@section('page_title', '采购/续费')
@include('portals.operation.daily-submissions.partials.template-assets')
@push('styles')
<style>
.purchase-card{border:0;border-radius:12px;box-shadow:0 5px 18px rgba(31,67,98,.09);overflow:hidden}.purchase-form{display:grid;grid-template-columns:repeat(3,minmax(190px,1fr));gap:14px;padding:18px}.purchase-form .form-group{margin:0}.purchase-form label{color:#526d82}.purchase-form .form-control{min-height:38px;border-radius:6px}.purchase-form .remark,.purchase-actions{grid-column:1/-1}.purchase-table{min-width:1050px;margin:0}.purchase-table th{background:#eaf3f9;text-align:center}.status-pill{display:inline-block;padding:4px 10px;border-radius:14px;font-size:12px}.status-pill.pending{background:#fff0c2;color:#986700}.status-pill.processing{background:#dbeeff;color:#1769aa}.status-pill.processed{background:#dff5e9;color:#18784c}.status-pill.rejected{background:#fde2e2;color:#b42318}@media(max-width:900px){.purchase-form{grid-template-columns:1fr}.purchase-form .remark,.purchase-actions{grid-column:auto}}
</style>
@endpush
@section('content')
<section class="content-header"><h1>采购/续费 <small>提交采购或续费需求</small></h1></section>
<section class="content daily-submission-template-page">
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger"><strong>提交失败：</strong>{{ $errors->first() }}</div>@endif
<div class="box purchase-card"><div class="box-header with-border"><h3 class="box-title">新增采购/续费需求</h3></div>
<form method="post" action="{{ route('operation.daily-submissions.purchase-renewal.store') }}">@csrf
<div class="purchase-form">
@if($isBoss)<div class="form-group"><label>提交运营账号 *</label><select class="form-control" id="purchase-operator" name="operator_user_id" data-url="{{ route('operation.daily-submissions.index',['type'=>'purchase-renewal']) }}" required>@foreach($operatorOptions as $operator)<option value="{{ $operator->id }}" @selected((int)$selectedOperator->id===(int)$operator->id)>{{ $operator->name ?: $operator->username }}（{{ $operator->username }}）</option>@endforeach</select></div>@endif
<div class="form-group"><label>项目 *</label><select class="form-control" name="assistant_project_id" required><option value="">请选择项目</option>@foreach($projects as $project)<option value="{{ $project->id }}" @selected((string)old('assistant_project_id')===(string)$project->id)>{{ $project->name }}</option>@endforeach</select></div>
<div class="form-group"><label>类型 *</label><select class="form-control" id="purchase-type" name="request_type" required><option value="purchase" @selected(old('request_type','purchase')==='purchase')>采购</option><option value="renewal" @selected(old('request_type')==='renewal')>续费</option></select></div>
<div class="form-group"><label id="purchase-item-label">采购类型 *</label><select class="form-control" id="purchase-item" name="item_name" data-old="{{ old('item_name') }}" required></select></div>
<div class="form-group remark"><label>备注</label><textarea class="form-control" name="remark" rows="4" maxlength="2000" placeholder="填写数量、账号、到期时间或其他补充说明">{{ old('remark') }}</textarea></div>
<div class="purchase-actions"><button class="btn btn-primary"><i class="fa fa-send"></i> 提交需求</button></div>
</div></form></div>
<div class="box purchase-card"><div class="box-header with-border"><h3 class="box-title">提交记录 <small>共 {{ $history->total() }} 条</small></h3></div><div class="table-responsive"><table class="table table-bordered table-hover purchase-table"><thead><tr><th>提交时间</th><th>运营</th><th>项目</th><th>类型</th><th>采购/续费类型</th><th>备注</th><th>状态</th><th>助理回复</th><th>处理人/时间</th></tr></thead><tbody>
@forelse($history as $item)<tr><td>{{ $item->created_at?->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i') }}</td><td>{{ $item->operator_name }}</td><td>{{ $item->project_name ?: '—' }}</td><td>{{ $item->typeLabel() }}</td><td>{{ $item->item_name }}</td><td style="white-space:pre-wrap">{{ $item->remark ?: '—' }}</td><td><span class="status-pill {{ $item->status }}">{{ $item->statusLabel() }}</span></td><td style="white-space:pre-wrap">{{ $item->response_text ?: '—' }}</td><td>{{ $item->processed_by_name ?: '—' }}@if($item->processed_at)<br><small>{{ $item->processed_at->copy()->timezone('Asia/Shanghai')->format('Y-m-d H:i') }}</small>@endif</td></tr>
@empty<tr><td colspan="9" class="text-center text-muted">暂无采购/续费记录</td></tr>@endforelse
</tbody></table></div>@include('portals.assistant.partials.advertising-template-pagination',['paginator'=>$history,'unit'=>'条记录'])</div>
</section>
@endsection
@push('scripts')
<script>(function(){var groups={purchase:@json($purchaseItems),renewal:@json($renewalItems)},type=document.getElementById('purchase-type'),item=document.getElementById('purchase-item'),label=document.getElementById('purchase-item-label'),operator=document.getElementById('purchase-operator');function fill(){var selected=item.dataset.old||item.value;label.textContent=(type.value==='renewal'?'续费类型':'采购类型')+' *';item.innerHTML='';(groups[type.value]||[]).forEach(function(name){var option=document.createElement('option');option.value=name;option.textContent=name;option.selected=name===selected;item.appendChild(option)});item.dataset.old=''}type.addEventListener('change',fill);fill();if(operator)operator.addEventListener('change',function(){location.href=this.dataset.url+'?operator_user_id='+encodeURIComponent(this.value)})})();</script>
@endpush
