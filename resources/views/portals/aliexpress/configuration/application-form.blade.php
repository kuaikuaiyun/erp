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
            <label>{{ __('aliexpress.configuration.fields.reference_tax_rate') }}
                <input type="number" name="reference_tax_rate" min="0" max="100" step="0.01" required
                    value="{{ $application?->reference_tax_rate ?? \App\Models\AliExpressProcurementApp::DEFAULT_REFERENCE_TAX_RATE }}">
            </label>
            @include('portals.aliexpress.configuration.credential', ['field' => 'app_secret', 'value' => $application?->app_secret])
            <div class="ac-memo-heading ae-full-width">
                <label for="ac-memo-mode">{{ __('aliexpress.configuration.fields.order_memo_enabled') }}</label>
                <select id="ac-memo-mode" name="order_memo_enabled">
                    <option value="1" @selected($application?->order_memo_enabled ?? true)>{{ __('aliexpress.configuration.enabled') }}</option>
                    <option value="0" @selected($application?->order_memo_enabled === false)>{{ __('aliexpress.configuration.disabled') }}</option>
                </select>
            </div>
            <label class="ae-full-width">{{ __('aliexpress.configuration.fields.order_memo_en') }}
                <textarea name="order_memo_en" lang="en" rows="4" maxlength="8192">{{ $application?->order_memo_en ?? \App\Models\AliExpressProcurementApp::DEFAULT_MEMO_EN }}</textarea>
            </label>
            <label class="ae-full-width">{{ __('aliexpress.configuration.fields.order_memo_zh') }}
                <textarea name="order_memo_zh" lang="zh-CN" rows="3" maxlength="8192">{{ $application?->order_memo_zh ?? \App\Models\AliExpressProcurementApp::DEFAULT_MEMO_ZH }}</textarea>
            </label>
            <small class="ae-full-width" data-memo-stats="{{ __('aliexpress.configuration.memo_stats') }}" aria-live="polite"></small>
            <details class="ae-full-width" data-memo-live><summary>预览发送内容</summary><div class="ac-preview"></div></details>
        </div>
    </div>
    <footer>
        <button type="button" class="flt-btn" data-ae-close>{{ __('frontend_list_template.cancel') }}</button>
        <button type="submit" class="flt-btn flt-primary">{{ __('aliexpress.actions.save') }}</button>
    </footer>
</form>
