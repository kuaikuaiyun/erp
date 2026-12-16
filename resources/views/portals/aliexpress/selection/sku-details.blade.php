<div data-ae-sku-details>
    <div class="flt-dialog-content">
        <div class="flt-table-scroll ae-sku-details-table {{ $manage ? 'is-manage' : '' }}" tabindex="0" aria-label="{{ __('aliexpress.actions.sku_details') }}">
            <table>
                <caption class="flt-sr-only">{{ __('aliexpress.actions.sku_details') }}</caption>
                <colgroup>
                    <col class="ae-details-code-column"><col>
                    @if ($manage)<col class="ae-details-supplier-column"><col class="ae-details-status-column">@endif
                    <col class="ae-details-actions-column">
                </colgroup>
                <thead><tr>
                    <th scope="col">{{ __('aliexpress.fields.sku') }}</th>
                    <th scope="col">{{ __('aliexpress.fields.attribute') }}</th>
                    @if ($manage)<th scope="col">{{ __('aliexpress.fields.supplier_sku') }}</th><th scope="col">{{ __('aliexpress.fields.status') }}</th>@endif
                    <th scope="col">{{ __('aliexpress.fields.actions') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($product->skus as $sku)
                    @php($variantImage = $manage ? \App\Models\AliExpressSelectionSku::supplierImageUrl($sku->supplier_image_url) : null)
                    <tr>
                        <td class="ae-sku-detail-code">
                            <div class="ae-selection-image-row">
                                @if ($variantImage)
                                    <a class="ae-selection-image" href="{{ $variantImage }}" target="_blank" rel="noopener noreferrer"
                                        aria-label="{{ __('aliexpress.variant_import.variant_image') }} · {{ $sku->sku }}">
                                        <img src="{{ $variantImage }}" alt="" width="48" height="48" loading="lazy" referrerpolicy="no-referrer">
                                    </a>
                                @endif
                                <div><code>{{ $sku->sku }}</code></div>
                            </div>
                            @if ($manage)
                                @include('portals.aliexpress.selection.sku-costs')
                            @endif
                        </td>
                        <td>{{ \App\Portals\Operation\AliExpressProductDetailService::catalogText($sku->attribute.(filled($sku->package_label) ? ' · '.$sku->package_label : '')) }}</td>
                        @if ($manage)
                            <td>{{ $sku->supplier_sku }}</td>
                            <td><span class="flt-status" data-status="{{ $sku->is_enabled ? 'active' : 'disabled' }}">{{ __('aliexpress.status.'.($sku->is_enabled ? 'enabled' : 'disabled')) }}</span></td>
                        @endif
                        <td>
                            @if ($sku->is_enabled)
                                <button type="button" class="flt-row-action" data-ae-copy="{{ $sku->sku }}">{{ __('aliexpress.actions.copy_sku') }}</button>
                            @endif
                            @if ($canViewOrders)
                                <button type="button" class="flt-row-action" data-ae-orders-url="{{ route('aliexpress.procurement.sku-orders', $sku) }}"
                                    data-ae-title="{{ __('aliexpress.related_orders.action') }}">{{ __('aliexpress.related_orders.action') }}</button>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <span role="status" data-ae-feedback></span>
    </div>
    <footer><button type="button" class="flt-btn" data-ae-close>{{ __('frontend_list_template.close') }}</button></footer>
</div>
