@foreach ($fields as $field)
    @php
        [$label, $value] = $field;
        $value = filled($value) ? $value : $blank;
    @endphp
    <div class="{{ $group }}-line">
        <span class="{{ $group }}-label">{{ __($label) }}</span>
        <span class="{{ $group }}-value {{ $field[2] ?? '' }}" title="{{ $value }}">{{ $value }}</span>
    </div>
@endforeach
