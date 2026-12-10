@extends('portal.layout')
@section('page_title', '域名风控 · 整改台账')
@section('body_class', 'uppay-risk-page')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/erp/uppay-domain-risk.css') }}?v={{ substr(hash_file('sha256', public_path('assets/erp/uppay-domain-risk.css')), 0, 12) }}">
@endpush

@section('content')
<section class="content-header"><h1>域名风控 · 整改台账</h1></section>
<section class="content finance-content domain-risk risk-remediation">
    @yield('remediation_content')
</section>
@endsection
