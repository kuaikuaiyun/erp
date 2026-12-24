@extends('portal.layout')

@section('page_title', '投放链接审核')

@section('content')
<section class="content flt dg-link-page">
    <div class="content-header"><h1>投放链接审核</h1><p>提交单包百货投放链接，审核通过后才能正式投放。</p></div>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="flt-card dg-link-card">
        <div class="flt-toolbar"><div class="flt-selection"><strong>提交投放链接</strong></div></div>
        <div class="dg-list-body">
            <form method="post" action="{{ route('danbao-general.placement-link-submissions.store') }}" class="dg-link-form">
                @csrf
                <label>品名（中文名）<input class="form-control" name="product_name" value="{{ old('product_name') }}" maxlength="191" required placeholder="请输入产品中文名"></label>
                <label>自己的投放链接（带斗篷密匙）<input class="form-control" type="url" name="own_placement_link" value="{{ old('own_placement_link') }}" maxlength="2048" required placeholder="https://example.com/自己的链接"></label>
                <label>同行链接（可选）<input class="form-control" type="url" name="competitor_link" value="{{ old('competitor_link') }}" maxlength="2048" placeholder="https://example.com/同行链接"></label>
                <button class="flt-btn flt-primary" type="submit"><i class="fa fa-paper-plane"></i> 提交审核</button>
                <span class="help-block">审核通过后才能正式投放，自己的链接请填写带斗篷密匙的完整地址。</span>
            </form>
        </div>
    </div>

    <div class="flt-card dg-link-card">
        <div class="flt-toolbar"><div class="flt-selection"><strong>我的提报记录</strong><span class="flt-toolbar-divider"></span><span>共 {{ $submissions->total() }} 条记录</span></div></div>
        <div class="dg-list-body">
            <form method="get" class="flt-filter-actions dg-filter"><input class="form-control" name="keyword" value="{{ $filters['keyword'] }}" placeholder="编号、品名或链接"><select class="form-control" name="status"><option value="">全部状态</option>@foreach($statusLabels as $value => $label)<option value="{{ $value }}" @selected($filters['status']===$value)>{{ $label }}</option>@endforeach</select><button class="flt-btn" type="submit">查询</button></form>
            <div class="table-responsive"><table class="table table-hover dg-table"><thead><tr><th>提报编号</th><th>品名（中文名）</th><th>自己的投放链接</th><th>同行链接</th><th>状态 / 驳回理由</th><th>审核人</th><th>提交时间</th><th>操作</th></tr></thead><tbody>
                @forelse($submissions as $row)
                    @php($ownLink = $row->own_placement_link ?: $row->placement_link)
                    <tr><td><strong>{{ $row->report_no }}</strong></td><td>{{ $row->product_name ?: '—' }}</td><td class="dg-url"><a href="{{ $ownLink }}" target="_blank" rel="noopener">{{ $ownLink }}</a></td><td class="dg-url">@if($row->competitor_link)<a href="{{ $row->competitor_link }}" target="_blank" rel="noopener">{{ $row->competitor_link }}</a>@else—@endif</td><td><span class="flt-status" data-status="{{ $row->status === 'approved' ? 'active' : ($row->status === 'rejected' ? 'rejected' : 'pending') }}">{{ $statusLabels[$row->status] ?? $row->status }}</span>@if($row->reject_reason)<div class="dg-remark">{{ \App\Models\DanbaoGeneralPlacementLinkSubmission::rejectReasonLabels()[$row->reject_reason] ?? $row->reject_reason }}</div>@endif @if($row->review_remark)<div class="dg-remark">{{ $row->review_remark }}</div>@endif @if($row->review_image_path)<a class="dg-review-image-link" href="{{ route('danbao-general.placement-link-submissions.review-image', $row) }}" target="_blank" rel="noopener"><i class="fa fa-image"></i> 查看驳回图片</a>@endif</td><td>{{ $row->reviewer_name ?: '—' }}</td><td>{{ optional($row->created_at)->timezone('Asia/Shanghai')->format('Y-m-d H:i') }}</td><td>
                        @if($row->status === 'rejected')<form method="post" action="{{ route('danbao-general.placement-link-submissions.update', $row) }}" class="dg-resubmit-form">@csrf @method('PUT')<input name="product_name" value="{{ $row->product_name }}" required placeholder="品名"><input type="url" name="own_placement_link" value="{{ $ownLink }}" required placeholder="自己的链接"><input type="url" name="competitor_link" value="{{ $row->competitor_link }}" placeholder="同行链接"><button class="flt-btn flt-primary" type="submit">重新提交</button></form>@elseif($row->status === 'pending')<form method="post" action="{{ route('danbao-general.placement-link-submissions.destroy', $row) }}" onsubmit="return confirm('确认删除这条待审核链接？')">@csrf @method('DELETE')<button class="flt-btn flt-danger-outline" type="submit">删除</button></form>@else<span class="text-muted">已通过，可投放</span>@endif
                    </td></tr>
                @empty<tr><td colspan="8" class="text-center text-muted">暂无提报记录</td></tr>@endforelse
            </tbody></table></div>
        </div>
        <div class="flt-pagination">{{ $submissions->withQueryString()->links() }}</div>
    </div>
</section>

@push('styles')
<link rel="stylesheet" href="{{ asset('css/frontend-list-template.css') }}?v=20261224-1">
<style>
.dg-link-page{padding:15px}.dg-link-page .content-header{padding:0 0 15px}.dg-link-page .content-header h1{margin:0}.dg-link-page .content-header p{color:#718697}.dg-link-card{border:0;border-radius:10px;box-shadow:0 3px 14px rgba(32,76,105,.08);overflow:hidden}.dg-link-form{display:grid;grid-template-columns:minmax(180px,1fr) minmax(280px,2fr) minmax(240px,1.5fr) auto;gap:12px;align-items:end}.dg-link-form label{margin:0;color:#496579;font-size:13px;font-weight:600}.dg-link-form .form-control{display:block;margin-top:6px;width:100%}.dg-link-form .help-block{grid-column:1/-1;margin:0;color:#708696}.dg-count{float:right;color:#718697}.dg-filter{display:flex;gap:9px;padding:14px;border-bottom:1px solid #e5edf2}.dg-filter .form-control{max-width:260px}.dg-table th{background:#eaf4fa;color:#345c75;white-space:nowrap}.dg-table td{vertical-align:middle!important}.dg-url{max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.dg-remark{margin-top:5px;color:#b64c3f;font-size:12px}.dg-review-image-link{display:block;margin-top:6px;color:#2a83b5;font-size:12px}.dg-resubmit-form{display:grid;grid-template-columns:130px 220px 180px auto;gap:5px;align-items:center}.dg-resubmit-form input{min-width:0;padding:4px;border:1px solid #d5e2ea;border-radius:4px}.dg-resubmit-form .btn{white-space:nowrap}@media(max-width:1000px){.dg-link-form{grid-template-columns:1fr 1fr}.dg-link-form button{justify-self:start}.dg-resubmit-form{grid-template-columns:1fr}.dg-url{max-width:220px}}@media(max-width:700px){.dg-filter{flex-wrap:wrap}.dg-filter .form-control{max-width:none;width:100%}.dg-link-form{grid-template-columns:1fr}}
</style>@endpush
@endsection
