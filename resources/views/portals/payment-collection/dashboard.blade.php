@extends('portal.layout')

@section('page_title', __('payment_collection.portal.title'))

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/frontend-list-template.css') }}?v=20261208-1">
@endpush

@section('content')
    <section class="content-header"><h1>{{ __('payment_collection.portal.title') }}</h1></section>
    <section class="content">
        @include('payment-collection.dashboard', [
            'dashboardTitle' => __('payment_collection.portal.title'),
            'showFilters' => false,
        ])
    </section>
@endsection

@include('portals.partials.report-responsive')
