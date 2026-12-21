@push('styles')
    <link rel="stylesheet" href="{{ asset('css/report-calculations.css') }}?v=20261218-5">
@endpush
@push('scripts')
    <script defer src="{{ asset('js/report-calculations.js') }}?v=20261218-5"
            data-report-config="{{ json_encode($calculationConfig, JSON_THROW_ON_ERROR) }}"></script>
@endpush

@include('portals.partials.report-responsive')
