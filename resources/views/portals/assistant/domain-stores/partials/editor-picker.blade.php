@php
    $multiple = $field === 'erp';
    $required = $field === 'project' || ($field === 'site_builder' && $isCreate);
    $selected = $multiple
        ? \App\Models\AssistantDomainStore::normalizeMultiValue($value($field, []))
        : [(string) $value($field)];
    $presets = $quickOptions[$field] ?? [];
    // ERP has permanent built-ins. Other lists only expose configured presets and the saved value.
    $choices = $multiple
        ? array_unique([...$selected, ...array_keys($labels), ...$presets])
        : array_unique([...$presets, ...$selected]);
@endphp
<div class="form-group @error($field) has-error @enderror"
    @if($required) data-store-required-field="{{ $field }}" data-store-required-message="{{ $t('validation.required_field', ['field' => $t('fields.'.$field)]) }}" @endif>
    <label for="{{ $field }}">{{ $t('fields.'.$field) }} @if($required)<span class="text-red">*</span>@endif</label>
    <select id="{{ $field }}" name="{{ $multiple ? 'erp[]' : $field }}" class="form-control"
        data-store-picker data-store-quick="{{ $field }}" data-placeholder="{{ $t('form.picker_choose') }}"
        @if($multiple) multiple @endif @required($required)>
        @unless ($multiple)
            <option value="">{{ $t('form.picker_choose') }}</option>
        @endunless
        @foreach ($choices as $option)
            @continue($option === '')
            <option value="{{ $option }}" @selected(in_array($option, $selected, true))
                @if($canManageQuickOptions && in_array($option, $presets, true) && (!$multiple || !array_key_exists($option, $labels))) data-removable @endif>{{ $labels[$option] ?? $option }}</option>
        @endforeach
    </select>
    @error($field)<span class="help-block">{{ $message }}</span>@enderror
    @if ($multiple)
        @error('erp.*')<span class="help-block">{{ $message }}</span>@enderror
    @endif
</div>
