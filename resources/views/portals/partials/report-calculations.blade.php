@push('styles')
    <link rel="stylesheet" href="{{ asset('css/report-calculations.css') }}?v=20261218-6">
@endpush
@push('scripts')
    @php
        unset($calculationConfig['formula']['exempt_region'], $calculationConfig['formula']['department_regions']);
    @endphp
    <script defer src="{{ asset('js/report-calculations.js') }}?v=20261222-3"
            data-report-config="{{ json_encode($calculationConfig, JSON_THROW_ON_ERROR) }}"></script>
@endpush

@include('portals.partials.report-responsive')
