@extends('portal.layout')
@section('page_title', $period.'天 · 域名风控')

@section('body_class', 'uppay-risk-page')
@push('styles')
<link rel="stylesheet" href="{{ asset('assets/erp/uppay-domain-risk.css') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/uppay-domain-risk.css')), 0, 12) }}">
@endpush
@push('scripts')
<script defer src="{{ asset('assets/erp/uppay-domain-risk-filters.js') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/uppay-domain-risk-filters.js')), 0, 12) }}"></script>
<script defer src="{{ asset('assets/erp/risk-domain-detail-sort.js') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/risk-domain-detail-sort.js')), 0, 12) }}"></script>
@endpush

@section('content')
<section class="content-header"><h1>域名风控 · {{ $period }}天</h1></section>
<section class="content finance-content domain-risk" data-risk-page>
    @include('portals.uppay.risk-panel')
    <dialog class="risk-task-dialog" aria-labelledby="uppay-risk-detail-title" data-risk-dialog></dialog>
</section>
@endsection

@include('portals.partials.report-responsive')
