@extends('portal.layout')
@section('page_title', '已有产品投放链接提报')
@section('content')
<div class="dg-link-page"><header class="content-header"><h1>已有产品投放链接提报</h1><p>选择已有产品并提交新的投放链接，审核通过后才能正式投放。</p></header>
<div class="flt-card dg-entry-card"><div class="dg-section-heading"><i class="fa fa-link"></i><strong>已有产品投放链接提报</strong></div><form method="post" action="{{ route('danbao-general.existing-product-link-submissions.store') }}">@csrf<div class="dg-modal-grid"><label>已有产品 <span class="text-red">*</span><select class="form-control" name="product_id" required><option value="">请选择已有产品</option>@foreach($products as $product)<option value="{{ $product->id }}">{{ $product->product_name }}（{{ $product->sku }}）</option>@endforeach</select></label><label>自己的投放链接 <span class="text-red">*</span><input class="form-control" type="url" name="own_placement_link" required placeholder="https://example.com/带斗篷密匙的链接"></label></div><div class="flt-filter-actions"><button class="flt-btn flt-primary" type="submit"><i class="fa fa-paper-plane"></i> 提交审核</button></div></form></div></div>
@endsection
