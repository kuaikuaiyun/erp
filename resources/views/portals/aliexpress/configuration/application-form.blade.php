<form method="post" action="{{ route('aliexpress.configuration.application.update') }}" data-loading="off"
    data-ae-editor data-ae-title="{{ __('aliexpress.configuration.'.($application ? 'edit_application' : 'create_application')) }}" autocomplete="off">
    @csrf
    @method('PUT')
    <div class="flt-dialog-content">
        <div class="alert alert-danger" role="alert" tabindex="-1" data-ae-form-errors hidden></div>
        <div class="flt-filter-grid">
            <label>{{ __('aliexpress.configuration.fields.app_key') }}
                <input type="text" name="app_key" value="{{ $application?->app_key }}" required maxlength="191" autofocus>
            </label>
            <label class="ae-full-width">{{ __('aliexpress.configuration.fields.app_secret') }}
                <input type="text" name="app_secret" value="{{ $application?->app_secret }}" required maxlength="8192" spellcheck="false">
            </label>
            <label>{{ __('aliexpress.configuration.fields.reference_tax_rate') }}
                <input type="number" name="reference_tax_rate" min="0" max="100" step="0.01" required
                    value="{{ $application?->reference_tax_rate ?? \App\Models\AliExpressProcurementApp::DEFAULT_REFERENCE_TAX_RATE }}">
            </label>
        </div>
    </div>
    <footer>
        <button type="button" class="flt-btn" data-ae-close>{{ __('frontend_list_template.cancel') }}</button>
        <button type="submit" class="flt-btn flt-primary">{{ __('aliexpress.actions.save') }}</button>
    </footer>
</form>
