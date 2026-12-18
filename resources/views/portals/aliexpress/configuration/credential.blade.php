<div class="ae-full-width">
    <label for="ac-{{ $field }}">{{ __('aliexpress.configuration.fields.'.$field) }}{{ $field === 'refresh_token' ? '（选填）' : '' }}</label>
    <div class="ac-secret">
        <input id="ac-{{ $field }}" type="password" name="{{ $field }}" value="{{ $value }}"
            autocomplete="new-password" maxlength="8192" spellcheck="false" @required($field !== 'refresh_token')>
        <button type="button" class="ac-link" data-secret-toggle aria-pressed="false">显示</button>
        <button type="button" class="ac-link" data-secret-copy>复制</button>
    </div>
</div>
