@php
    $pickerId = 'weekly-picker-'.preg_replace('/[^a-zA-Z0-9_-]/', '-', $name);
    $selectedValue = (string) $selected;
    $selectedLabel = $options[$selectedValue] ?? reset($options);
@endphp
<div class="weekly-single-field">
    <span class="flt-field-label" id="{{ $pickerId }}-label">{{ $label }}</span>
    <details class="flt-picker weekly-single-picker" data-weekly-single-picker @if($autoSubmit ?? false)data-auto-submit="1"@endif @if($departmentPicker ?? false)data-department-picker="1"@endif>
        <summary aria-labelledby="{{ $pickerId }}-label" data-picker-summary>{{ $selectedLabel }}</summary>
        <div class="flt-picker-panel">
            @if($searchable ?? false)
                <div class="weekly-picker-search-wrap">
                    <input type="search" class="weekly-picker-search" placeholder="{{ $searchPlaceholder ?? '搜索' }}" aria-label="{{ $searchPlaceholder ?? '搜索' }}" autocomplete="off" data-picker-search>
                </div>
            @endif
            <div class="flt-picker-options">
            @foreach($options as $optionValue => $optionLabel)
                <label data-picker-option><input type="radio" name="{{ $name }}" value="{{ $optionValue }}" @checked($selectedValue === (string)$optionValue)><span>{{ $optionLabel }}</span></label>
            @endforeach
                <div class="weekly-picker-empty" data-picker-empty hidden>没有找到匹配的运营人员</div>
            </div>
        </div>
    </details>
</div>
