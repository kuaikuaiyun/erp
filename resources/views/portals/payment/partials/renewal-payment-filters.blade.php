@php
    $methods = $filters[$module.'_methods'] ?? [];
    $merchants = $filters[$module.'_merchants'] ?? [];
@endphp
<div class="payment-renewal-methods">
    <label class="flt-field-label" for="{{ $module }}-payment-methods">{{ __('payment-renewal.methods') }}</label>
    <select id="{{ $module }}-payment-methods" name="{{ $module }}_methods[]" multiple data-renewal-methods>
        <option value="" disabled>{{ __('payment-renewal.all_methods') }}</option>
        @foreach (\App\Portals\Payment\PaymentRenewalAnalysisService::METHODS as $method)
            <option value="{{ $method }}" data-paypal-method="{{ \App\Portals\Payment\PaymentRenewalAnalysisService::scopeMethods([$method], true)[0] ?? '' }}"
                    @selected(in_array($method, $methods, true))>{{ $text('method_names.'.$method) }}</option>
        @endforeach
    </select>
</div>
<div class="payment-renewal-merchants">
    <label class="flt-field-label" for="{{ $module }}-payment-merchants">{{ __('payment-renewal.merchants') }}</label>
    <select id="{{ $module }}-payment-merchants" name="{{ $module }}_merchants[]" multiple data-renewal-merchants
            data-filter-searchable data-search-label="{{ __('payment-renewal.merchant_search') }}">
        <option value="" disabled>{{ __('payment-renewal.all_merchants') }}</option>
        @foreach ($merchantOptions ?? [] as $id => $merchant)
            <option value="{{ $id }}" data-methods="{{ implode(',', $merchant['methods']) }}"
                @selected(in_array((string) $id, $merchants, true))>{{ $merchant['label'] }}{{ $merchant['enabled'] ? '' : __('payment-renewal.merchant_disabled') }}</option>
        @endforeach
        <option value="unmatched" @selected(in_array('unmatched', $merchants, true))>{{ __('payment-renewal.merchant_unmatched') }}</option>
    </select>
    <span data-renewal-no-paypal hidden>{{ __('payment-renewal.no_paypal') }}</span>
</div>
