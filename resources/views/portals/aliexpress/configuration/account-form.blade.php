@php($action = $account->exists ? route('aliexpress.configuration.accounts.update', $account) : route('aliexpress.configuration.accounts.store'))
<form method="post" action="{{ $action }}" data-loading="off"
    data-ae-editor data-ae-title="{{ __('aliexpress.configuration.'.($account->exists ? 'edit_account' : 'create_account')) }}" autocomplete="off">
    @csrf
    @if ($account->exists) @method('PUT') @endif
    <div class="flt-dialog-content">
        <div class="alert alert-danger" role="alert" tabindex="-1" data-ae-form-errors hidden></div>
        <div class="flt-filter-grid">
            @foreach (['name', 'buyer_identifier'] as $field)
                <label>{{ __('aliexpress.configuration.fields.'.$field) }}
                    <input type="text" name="{{ $field }}" value="{{ $account->{$field} }}" required maxlength="191">
                </label>
            @endforeach
            @foreach (['access_token', 'refresh_token'] as $field)
                <label class="ae-full-width">{{ __('aliexpress.configuration.fields.'.$field) }}
                    <textarea name="{{ $field }}" rows="2" maxlength="8192" spellcheck="false" @required($field === 'access_token')>{{ $account->{$field} }}</textarea>
                </label>
            @endforeach
            @foreach ($expiryFields as $field)
                <label>{{ __('aliexpress.configuration.fields.'.$field) }}
                    <input type="datetime-local" name="{{ $field }}" value="{{ $account->{$field}?->timezone($timezone)->format($dateFormat) }}">
                </label>
            @endforeach
            <small class="ae-full-width">{{ __('aliexpress.configuration.expiry_timezone') }}</small>
            <div>
                <label class="flt-field-label" for="ae-account-enabled">{{ __('aliexpress.configuration.fields.is_enabled') }}</label>
                <select id="ae-account-enabled" name="is_enabled" required>
                    <option value="1" @selected($account->is_enabled)>{{ __('aliexpress.configuration.enabled') }}</option>
                    <option value="0" @selected(!$account->is_enabled)>{{ __('aliexpress.configuration.disabled') }}</option>
                </select>
            </div>
        </div>
    </div>
    <footer>
        <button type="button" class="flt-btn" data-ae-close>{{ __('frontend_list_template.cancel') }}</button>
        <button type="submit" class="flt-btn flt-primary">{{ __('aliexpress.actions.save') }}</button>
    </footer>
</form>
