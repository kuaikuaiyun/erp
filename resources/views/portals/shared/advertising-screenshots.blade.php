<input type="hidden" name="_ad_shots" value="pending"
       data-file-limit="{{ (int) ini_get('max_file_uploads') }}"
       data-byte-limit="{{ max(0, ini_parse_quantity(ini_get('upload_max_filesize'))) }}">
@push('scripts')
    <script src="{{ asset('js/advertising-screenshots.js') }}?v=1"></script>
@endpush
