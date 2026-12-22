@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/report-responsive.css') }}?v=5">
    @endpush
    @push('scripts')
        <script defer src="{{ asset('js/report-phone-preview.js') }}?v=5"></script>
    @endpush
@endonce
