@extends('portal.layout')

@section('page_title', '投放链接审核')

@section('content')
<section class="content flt dg-link-page">
    <header class="content-header"><h1>投放链接审核</h1><p>提交单包百货投放链接，审核通过后才能正式投放。</p></header>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="flt-card flt-filters dg-entry-card">
        <div class="dg-section-heading"><i class="fa fa-paper-plane"></i><strong>提交投放链接</strong></div>
        <form method="post" action="{{ route('danbao-general.placement-link-submissions.store') }}" class="dg-link-form">
            @csrf
            <label>品名（中文名）<input name="product_name" value="{{ old('product_name') }}" maxlength="191" required placeholder="请输入产品中文名"></label>
            <label>自己的投放链接（带斗篷密匙）<input type="url" name="own_placement_link" value="{{ old('own_placement_link') }}" maxlength="2048" required placeholder="https://example.com/自己的链接"></label>
            <label>同行链接（可选）<input type="url" name="competitor_link" value="{{ old('competitor_link') }}" maxlength="2048" placeholder="https://example.com/同行链接"></label>
            <div class="dg-entry-actions"><button class="flt-btn flt-primary" type="submit"><i class="fa fa-paper-plane"></i> 提交审核</button><span>自己的链接请填写带斗篷密匙的完整地址。</span></div>
        </form>
    </div>

    <form method="get" class="flt-card flt-filters dg-filter-card">
        <div class="dg-filter-grid"><label>关键词<input type="search" name="keyword" value="{{ $filters['keyword'] }}" placeholder="编号、品名或链接"></label><label>记录状态<select name="status"><option value="">全部状态</option>@foreach($statusLabels as $value => $label)<option value="{{ $value }}" @selected($filters['status']===$value)>{{ $label }}</option>@endforeach</select></label></div>
        <div class="flt-filter-actions"><button class="flt-btn flt-primary" type="submit"><i class="fa fa-search"></i> 查询</button><a class="flt-btn" href="{{ route('danbao-general.placement-link-submissions.index') }}"><i class="fa fa-refresh"></i> 重置</a></div>
    </form>

    <div class="flt-card dg-records-card">
        <div class="flt-toolbar"><div class="flt-selection"><strong>我的提报记录</strong><span class="flt-toolbar-divider"></span><span>共 {{ $submissions->total() }} 条记录</span></div></div>
        <div class="flt-table-scroll"><table class="dg-table"><thead><tr><th>提报编号</th><th>品名（中文名）</th><th>自己的投放链接</th><th>同行链接</th><th>状态 / 驳回理由</th><th>审核人</th><th>提交时间</th><th>操作</th></tr></thead><tbody>
            @forelse($submissions as $row)
                @php($ownLink = $row->own_placement_link ?: $row->placement_link)
                <tr><td><strong>{{ $row->report_no }}</strong></td><td>{{ $row->product_name ?: '—' }}</td><td class="dg-url"><a href="{{ $ownLink }}" target="_blank" rel="noopener">{{ $ownLink }}</a></td><td class="dg-url">@if($row->competitor_link)<a href="{{ $row->competitor_link }}" target="_blank" rel="noopener">{{ $row->competitor_link }}</a>@else—@endif</td><td><span class="flt-status" data-status="{{ $row->status === 'approved' ? 'active' : ($row->status === 'rejected' ? 'rejected' : 'pending') }}">{{ $statusLabels[$row->status] ?? $row->status }}</span>@if($row->reject_reason)<div class="dg-remark">{{ AppModelsDanbaoGeneralPlacementLinkSubmission::rejectReasonLabels()[$row->reject_reason] ?? $row->reject_reason }}</div>@endif @if($row->review_remark)<div class="dg-remark">{{ $row->review_remark }}</div>@endif @if($row->review_image_path)<a class="dg-review-image-link" href="{{ route('danbao-general.placement-link-submissions.review-image', $row) }}" target="_blank" rel="noopener"><i class="fa fa-image"></i> 查看驳回图片</a>@endif</td><td>{{ $row->reviewer_name ?: '—' }}</td><td class="flt-time">{{ optional($row->created_at)->timezone('Asia/Shanghai')->format('Y-m-d H:i') }}</td><td>
                    @if($row->status === 'rejected')<form method="post" action="{{ route('danbao-general.placement-link-submissions.update', $row) }}" class="dg-resubmit-form">@csrf @method('PUT')<input name="product_name" value="{{ $row->product_name }}" required placeholder="品名"><input type="url" name="own_placement_link" value="{{ $ownLink }}" required placeholder="自己的链接"><input type="url" name="competitor_link" value="{{ $row->competitor_link }}" placeholder="同行链接"><button class="flt-btn flt-primary" type="submit">重新提交</button></form>@elseif($row->status === 'pending')<form method="post" action="{{ route('danbao-general.placement-link-submissions.destroy', $row) }}" onsubmit="return confirm('确认删除这条待审核链接？')">@csrf @method('DELETE')<button class="flt-row-action" data-action="delete" type="submit">删除</button></form>@else<span class="text-muted">已通过，可投放</span>@endif
                </td></tr>
            @empty<tr><td colspan="8" class="flt-empty"><i class="fa fa-inbox"></i><h4>暂无提报记录</h4><p>提交投放链接后会显示在这里。</p></td></tr>@endforelse
        </tbody></table></div>
        <div class="flt-pagination">{{ $submissions->withQueryString()->links() }}</div>
    </div>
</section>

@push('styles')
<link rel="stylesheet" href="{{ asset('css/frontend-list-template.css') }}?v=20261224-1">
<style>
.dg-link-page{padding:15px}.dg-entry-card,.dg-filter-card{margin-bottom:20px}.dg-section-heading{display:flex;align-items:center;gap:8px;margin-bottom:18px;color:#294f69;font-size:16px}.dg-section-heading i{color:#2188be}.dg-link-form{display:grid;grid-template-columns:minmax(180px,1fr) minmax(300px,2fr) minmax(240px,1.5fr);gap:18px 22px}.dg-link-form label,.dg-filter-grid label{display:block;margin:0;font-weight:500}.dg-link-form input,.dg-filter-grid input,.dg-filter-grid select{display:block;margin-top:8px}.dg-entry-actions{grid-column:1/-1;display:flex;align-items:center;gap:12px;color:#7c90a0;font-size:12px}.dg-filter-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px 24px}.dg-filter-card{padding-bottom:15px}.dg-table{width:100%;min-width:1560px;border-collapse:separate;border-spacing:0;table-layout:fixed}.dg-table th{width:auto;text-align:center;font-weight:600;background:#f8fafc;color:#577184;padding:14px 10px;border-bottom:1px solid #dfe9f1;white-space:nowrap;font-size:12px}.dg-table td{padding:15px 10px;border-bottom:1px solid #eef2f6;text-align:center;vertical-align:middle;word-break:break-word}.dg-table tbody tr:nth-child(even){background:#fcfdff}.dg-table tbody tr:hover{background:#f3f9fd}.dg-url{max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.dg-remark{margin-top:5px;color:#b64c4d;font-size:12px}.dg-review-image-link{display:block;margin-top:6px;color:#2188be;font-size:12px}.dg-resubmit-form{display:grid;grid-template-columns:130px 220px 180px auto;gap:5px;align-items:center}.dg-resubmit-form input{min-width:0;padding:6px 8px;border:1px solid #ccdae6;border-radius:5px}.dg-resubmit-form .flt-btn{min-height:31px;padding:5px 9px}.dg-records-card{overflow:hidden}@media(max-width:1000px){.dg-link-form{grid-template-columns:1fr 1fr}.dg-resubmit-form{grid-template-columns:1fr}.dg-filter-grid{grid-template-columns:1fr}}@media(max-width:700px){.dg-link-form{grid-template-columns:1fr}.dg-entry-actions{align-items:flex-start;flex-direction:column}}
</style>@endpush
@endsection
