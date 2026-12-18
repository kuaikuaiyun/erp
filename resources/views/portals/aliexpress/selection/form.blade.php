@php
    $title = $product->exists ? __('aliexpress.actions.edit') : __('aliexpress.actions.create');
    $action = $product->exists ? route('aliexpress.selection.update', $product) : route('aliexpress.selection.store');
    $existing = $product->skus->keyBy('id');
    $rows = $product->skus->map(fn ($sku) => $sku->only([
        'id', 'supplier_sku', 'supplier_sku_attr', 'is_enabled', 'supplier_original_price', ...\App\Models\AliExpressSelectionSku::ESTIMATED_FEE_FIELDS,
    ]))->all() ?: [['is_enabled' => '1']];
@endphp

<form class="ae-editor" method="post" action="{{ $action }}" data-loading="off" data-tax-rate="{{ $taxRate }}"
    data-ae-editor data-ae-title="{{ $title }}" data-prefix="{{ $prefix }}" data-preview-empty="{{ __('aliexpress.hints.preview') }}"
    data-lookup-url="{{ route('aliexpress.selection.lookup') }}" data-product-id="{{ $product->id }}" data-supplier-product-id="{{ $product->supplier_product_id }}"
    data-lookup-checking="{{ __('aliexpress.messages.checking') }}" data-lookup-found="{{ __('aliexpress.messages.lookup_found') }}"
    data-lookup-clear="{{ __('aliexpress.messages.lookup_clear') }}" data-lookup-current="{{ __('aliexpress.messages.lookup_current') }}"
    data-lookup-failed="{{ __('aliexpress.messages.lookup_failed') }}" data-max-rows="{{ __('aliexpress.messages.max_rows') }}"
    data-link-domain-invalid="{{ __('aliexpress.messages.link_domain_invalid') }}" data-link-invalid="{{ __('aliexpress.messages.link_invalid') }}"
    data-variants-url="{{ route('aliexpress.selection.variants') }}" data-variant-texts="{{ json_encode(__('aliexpress.variant_import'), JSON_UNESCAPED_UNICODE) }}">
    @csrf
    @if ($product->exists) @method('PUT') @endif
    <div class="flt-dialog-content">
        <div class="alert alert-danger" role="alert" tabindex="-1" data-ae-form-errors hidden></div>
        <div class="flt-filter-grid ae-product-fields">
            <label>{{ __('aliexpress.fields.name') }}<input type="text" name="name" value="{{ $displayName }}" required maxlength="191"></label>
            <div class="ae-product-link">
                <label for="ae-supplier-url">{{ __('aliexpress.fields.supplier_url') }}</label>
                <div class="ae-link-actions ae-product-link-controls">
                    <input type="hidden" name="supplier_url" value="{{ $product->supplier_url }}">
                    <input type="text" id="ae-supplier-url" value="{{ $product->supplier_product_id }}" required maxlength="2048" autocomplete="off"
                        aria-describedby="ae-supplier-link-error" placeholder="{{ __('aliexpress.hints.link') }}">
                    <button type="button" class="flt-btn" data-ae-lookup><i class="fa fa-search" aria-hidden="true"></i> {{ __('aliexpress.actions.lookup') }}</button>
                    <button type="button" class="flt-btn" data-ae-fetch-variants><i class="fa fa-download" aria-hidden="true"></i> {{ __('aliexpress.variant_import.fetch') }}</button>
                </div>
                <small id="ae-supplier-link-error" class="ae-field-error ae-link-error" role="status" data-ae-link-error></small>
                <div class="ae-link-actions ae-link-feedback">
                    <span role="status" aria-live="polite" data-ae-lookup-status></span>
                    <button type="button" class="flt-btn" data-ae-existing data-ae-title="{{ __('aliexpress.actions.edit') }}" hidden>{{ __('aliexpress.actions.open_existing') }}</button>
                </div>
                @if ($product->exists)<small class="ae-field-note">{{ __('aliexpress.hints.change_source') }}</small>@endif
            </div>
            <label class="ae-product-remark">{{ __('aliexpress.fields.remark') }}<textarea name="remark" rows="3" maxlength="2000">{{ $displayRemark }}</textarea></label>
        </div>
        <p class="ae-field-note" role="status" data-ae-variant-status></p>
        <section class="ae-specification ae-variant-picker" data-ae-variant-picker hidden aria-label="{{ __('aliexpress.variant_import.title') }}">
            <p>{{ __('aliexpress.variant_import.hint') }}</p>
            <div class="flt-table-scroll ae-variant-options-scroll" tabindex="0" aria-label="{{ __('aliexpress.variant_import.title') }}">
                <table>
                    <caption class="flt-sr-only">{{ __('aliexpress.variant_import.title') }}</caption>
                    <colgroup>
                        <col class="ae-variant-check-column"><col class="ae-variant-image-column"><col>
                        <col class="ae-variant-id-column"><col class="ae-variant-price-column"><col class="ae-variant-currency-column">
                        <col class="ae-variant-shipping-column">
                        <col class="ae-variant-tax-column">
                    </colgroup>
                    <thead><tr>
                        <th scope="col">
                            <input type="checkbox" data-ae-select-all-variants disabled
                                aria-label="{{ __('aliexpress.variant_import.select_all') }}" title="{{ __('aliexpress.variant_import.select_all') }}">
                        </th>
                        <th scope="col">{{ __('aliexpress.variant_import.image') }}</th>
                        <th scope="col">{{ __('aliexpress.fields.attribute') }}</th>
                        <th scope="col">{{ __('aliexpress.variant_import.sku_id') }}</th>
                        <th scope="col">{{ __('aliexpress.variant_import.price') }}</th>
                        <th scope="col">{{ __('aliexpress.variant_import.currency') }}</th>
                        <th scope="col">{{ __('aliexpress.variant_import.shipping') }}</th>
                        <th scope="col">{{ __('aliexpress.variant_import.tax') }}</th>
                    </tr></thead>
                    <tbody data-ae-variant-options></tbody>
                </table>
            </div>
            <div class="ae-link-actions">
                <button type="button" class="flt-btn flt-primary" data-ae-add-variants disabled>{{ __('aliexpress.variant_import.add') }}</button>
                <span data-ae-variant-count>{{ __('aliexpress.variant_import.selected_count', ['count' => 0]) }}</span>
            </div>
            <p class="ae-field-note ae-variant-action-status" role="status" data-ae-variant-action-status></p>
        </section>
        <p class="ae-field-note">{{ __('aliexpress.hints.specification') }}</p>
        <p class="ae-field-note">{{ __('aliexpress.fields.selection_cost_hint') }}</p>

        <div class="flt-table-scroll ae-sku-editor-table" tabindex="0" aria-label="{{ __('aliexpress.hints.sku_editor') }}">
            <table>
                <caption class="flt-sr-only">{{ __('aliexpress.hints.sku_editor') }}</caption>
                <colgroup>
                    <col class="ae-sku-preview-column"><col class="ae-sku-pinyin-column"><col class="ae-sku-attribute-column">
                    <col class="ae-sku-supplier-column"><col class="ae-sku-order-column">
                    <col class="ae-sku-cost-column"><col class="ae-sku-money-column"><col class="ae-sku-money-column">
                    <col class="ae-sku-status-column"><col class="ae-sku-action-column">
                </colgroup>
                <thead><tr>
                    @foreach (['sku', 'pinyin', 'attribute', 'supplier_sku'] as $column)
                        <th scope="col">{{ __('aliexpress.fields.'.$column) }}</th>
                    @endforeach
                    <th scope="col">{{ __('aliexpress.variant_import.sku_attr') }}</th>
                    <th scope="col" class="ae-sku-cost-heading">{{ __('aliexpress.fields.supplier_original_price') }}</th>
                    @foreach (\App\Models\AliExpressSelectionSku::ESTIMATED_FEE_FIELDS as $costField)
                        <th scope="col">{{ __('aliexpress.fields.'.$costField) }}</th>
                    @endforeach
                    <th scope="col">{{ __('aliexpress.fields.status') }}</th>
                    <th scope="col">{{ __('aliexpress.fields.actions') }}</th>
                </tr></thead>
                <tbody data-ae-rows>
            @foreach (array_values($rows) + ['__index__' => []] as $index => $row)
                @php
                    $prototype = $index === '__index__';
                    $row = is_array($row) ? $row : [];
                    $stored = $existing->get($row['id'] ?? null);
                    $field = 'rows['.$index.']';
                @endphp
                @if ($prototype)<template data-ae-template>@endif
                <tr data-ae-row data-tax-price="{{ $stored?->supplier_price ?? $stored?->supplier_original_price }}">
                    <td>
                        <span class="ae-preview" @unless($stored) data-ae-preview @endunless>{{ $stored?->sku ?? __('aliexpress.hints.preview') }}</span>
                        @if ($stored)
                            <input type="hidden" name="{{ $field }}[id]" value="{{ $stored->id }}">
                        @endif
                        <input type="hidden" name="{{ $field }}[supplier_variant_product_id]" data-ae-variant-product>
                        @foreach (\App\Models\AliExpressSelectionSku::DETAIL_FIELDS as $detailField)
                            @continue($detailField === 'supplier_original_price')
                            <input type="hidden" name="{{ $field }}[{{ $detailField }}]" data-ae-sku-detail="{{ $detailField }}"
                                value="{{ $detailField === 'supplier_currency' ? $stored?->supplier_currency : '' }}">
                        @endforeach
                    </td>
                    @foreach (['pinyin', 'attribute'] as $segment)
                        <td>
                            @if ($stored)
                                {{ $stored->{$segment} }}
                            @else
                                <input type="text" data-ae-part="{{ $segment }}" name="{{ $field }}[{{ $segment }}]" maxlength="48" required
                                    aria-label="{{ __('aliexpress.fields.'.$segment) }}" value="{{ $row[$segment] ?? '' }}">
                            @endif
                        </td>
                    @endforeach
                    <td><input type="text" name="{{ $field }}[supplier_sku]" data-ae-supplier-sku maxlength="191" required
                        aria-label="{{ __('aliexpress.fields.supplier_sku') }}" value="{{ $row['supplier_sku'] ?? '' }}"></td>
                    <td><input type="text" name="{{ $field }}[supplier_sku_attr]" data-ae-supplier-attr maxlength="2000"
                        aria-label="{{ __('aliexpress.variant_import.sku_attr') }}" value="{{ $row['supplier_sku_attr'] ?? '' }}"></td>
                    <td>
                        <div class="ae-sku-cost">
                            <input type="text" name="{{ $field }}[supplier_original_price]" data-ae-sku-detail="supplier_original_price"
                                readonly placeholder="{{ __('aliexpress.hints.blank') }}" aria-label="{{ __('aliexpress.fields.supplier_original_price') }}" value="{{ $row['supplier_original_price'] ?? '' }}">
                            <small class="ae-sku-currency" data-ae-cost-currency>{{ $stored?->supplier_currency ?: 'USD' }}</small>
                        </div>
                    </td>
                    @foreach (\App\Models\AliExpressSelectionSku::ESTIMATED_FEE_FIELDS as $feeField)
                        @php
                            $feeValue = $row[$feeField] ?? '';
                            if (is_numeric($feeValue)) {
                                $feeValue = number_format((float) $feeValue, 2, '.', '');
                            }
                        @endphp
                        <td><input type="text" inputmode="decimal" maxlength="19" pattern="[0-9]{1,14}(\.[0-9]{1,4})?" name="{{ $field }}[{{ $feeField }}]"
                            data-ae-estimated-fee="{{ $feeField }}" @if ($feeField === 'estimated_tax_fee')readonly title="按商品价、运费和参考税率自动计算"@endif
                            aria-label="{{ __('aliexpress.fields.'.$feeField) }}" value="{{ $feeValue }}">
                            @if ($feeField === 'estimated_shipping_fee')
                                <input type="hidden" name="{{ $field }}[shipping_pending]" data-shipping-pending value="{{ $stored?->shipping_pending ? '1' : '' }}">
                                <span data-shipping-warning @unless($stored?->shipping_pending) hidden @endunless>
                                    <small class="ae-freight-warning">待核实</small>
                                    <button type="button" class="flt-row-action" data-confirm-free>确认包邮</button>
                                </span>
                            @endif
                        </td>
                    @endforeach
                    <td>
                        <select name="{{ $field }}[is_enabled]" aria-label="{{ __('aliexpress.fields.status') }}">
                            <option value="1" @selected((bool) ($row['is_enabled'] ?? true))>{{ __('aliexpress.status.enabled') }}</option>
                            <option value="0" @selected(!(bool) ($row['is_enabled'] ?? true))>{{ __('aliexpress.status.disabled') }}</option>
                        </select>
                    </td>
                    <td>
                        @if ($stored)
                            {{ __('aliexpress.hints.blank') }}
                        @else
                            <button type="button" class="flt-row-action" data-ae-remove>{{ __('aliexpress.actions.remove_row') }}</button>
                        @endif
                    </td>
                </tr>
                @if ($prototype)</template>@endif
            @endforeach
                </tbody>
            </table>
        </div>
        <button type="button" class="flt-btn" data-ae-add><i class="fa fa-plus" aria-hidden="true"></i> {{ __('aliexpress.actions.add_row') }}</button>
        <span class="ae-field-error" role="status" data-ae-row-status></span>

    </div>
    <footer>
        <button type="button" class="flt-btn" data-ae-close>{{ __('frontend_list_template.cancel') }}</button>
        <button type="submit" class="flt-btn flt-primary"><i class="fa fa-check" aria-hidden="true"></i> {{ __('aliexpress.actions.save') }}</button>
    </footer>
</form>
