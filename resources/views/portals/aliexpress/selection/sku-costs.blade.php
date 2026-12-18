<dl class="ae-sku-costs">
    @foreach (['supplier_original_price', ...\App\Models\AliExpressSelectionSku::ESTIMATED_FEE_FIELDS] as $costField)
        @php($amount = $sku->{$costField})
        <div>
            <dt>{{ __('aliexpress.fields.'.$costField) }}</dt>
            <dd>{{ $amount === null ? __('aliexpress.hints.blank') : number_format((float) $amount, 2, '.', '').' '.($sku->supplier_currency ?: 'USD') }}</dd>
            @if ($costField === 'estimated_shipping_fee' && $sku->shipping_pending)
                <dd class="ae-freight-warning">待核实</dd>
            @endif
        </div>
    @endforeach
</dl>
