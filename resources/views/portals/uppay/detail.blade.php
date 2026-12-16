@extends('portal.layout')
@section('page_title', '预警详情')
@section('body_class', 'uppay-risk-page')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/erp/uppay-domain-risk.css') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/uppay-domain-risk.css')), 0, 12) }}">
@endpush

@push('scripts')
<script defer src="{{ asset('assets/erp/risk-domain-detail-sort.js') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/risk-domain-detail-sort.js')), 0, 12) }}"></script>
@endpush

@section('content')
<section class="content-header"><h1>域名风控 · {{ $period }}天 · 预警详情</h1></section>
<section class="content finance-content domain-risk">
    <section class="risk-panel" aria-labelledby="uppay-risk-detail-title">
        @include('portals.uppay.risk-detail-content')
    </section>
    <a class="btn btn-default" href="{{ route('uppay.risk.index', ['period' => $period, 'account' => $row->account, 'dimension' => $row->dimension] + ($dateQuery ?? [])) }}">返回检查结果</a>
</section>
@endsection
