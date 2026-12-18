{{ __('product_requests.link_skus.sku_total_cost') }}
<button type="button" class="link-sku-cost-info" aria-label="{{ __('product_requests.link_skus.sku_total_cost') }}" aria-describedby="link-sku-cost-formula"><i class="fa fa-info-circle" aria-hidden="true"></i></button>
<span role="tooltip" id="link-sku-cost-formula">{{ __('product_requests.link_skus.sku_total_cost_formula') }}</span>
<style>
    .link-sku-value-head .link-sku-cost { position: relative; white-space: nowrap; }
    .link-sku-cost-info { padding: 0 2px; border: 0; background: transparent; color: #298bc2; vertical-align: middle; line-height: 18px; }
    #link-sku-cost-formula { display: none; position: absolute; top: 100%; right: 0; z-index: 2; padding: 7px 10px; border-radius: 5px; color: white; background: #16344a; font-size: 12px; pointer-events: none; }
    .link-sku-cost-info:is(:hover, :focus-visible) + #link-sku-cost-formula { display: block; }
</style>
