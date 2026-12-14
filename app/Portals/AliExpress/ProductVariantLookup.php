<?php

namespace App\Portals\AliExpress;

use App\Models\AliExpressSelectionSku;
use App\Models\AliExpressProcurementAccount;
use Illuminate\Validation\ValidationException;

class ProductVariantLookup
{
    public function __construct(private readonly DropshipApiClient $api)
    {
    }

    public function fetch(string $productId, string $country = 'US', ?AliExpressProcurementAccount $account = null, bool $includeStock = false): array
    {
        $payload = $this->api->call('aliexpress.ds.product.get', [
            'product_id' => $productId,
            'ship_to_country' => $country,
            'target_currency' => 'USD',
            'target_language' => 'EN',
        ], $account);

        $body = $payload['aliexpress_ds_product_get_response'] ?? $payload;
        $result = $body['result'] ?? null;
        if (!empty($payload['error_response']) || !is_array($result) || empty($result['ae_item_base_info_dto']['product_id'])) {
            throw ValidationException::withMessages(['supplier_url' => __('aliexpress.variant_import.rejected')]);
        }

        $productCurrency = $result['ae_item_base_info_dto']['currency_code'] ?? null;
        $variants = array_map(function (array $sku) use ($productCurrency, $includeStock): array {
            $labels = [];
            $image = AliExpressSelectionSku::supplierImageUrl($sku['sku_image'] ?? null);
            $properties = $this->rows($sku['ae_sku_property_dtos'] ?? null, 'ae_sku_property_d_t_o');
            foreach ($properties as $property) {
                $value = (string) ($property['sku_property_value'] ?? $property['property_value_definition_name'] ?? '');
                $label = (string) ($property['sku_property_name'] ?? '');
                if ($value !== '') {
                    $labels[] = $label === '' ? $value : $label.': '.$value;
                }
                $image ??= AliExpressSelectionSku::supplierImageUrl($property['sku_image'] ?? null);
            }
            $attribute = (string) ($sku['sku_attr'] ?? '');
            if ($attribute === '' && str_contains((string) ($sku['id'] ?? ''), ':')) {
                $attribute = (string) $sku['id'];
            }
            $price = $sku['offer_sale_price'] ?? null;
            if (!is_numeric($price)) {
                $price = $sku['sku_price'] ?? null;
            }

            return [
                'sku_id' => (string) ($sku['sku_id'] ?? ''), 'sku_attr' => $attribute,
                'label' => implode(' / ', $labels), 'image_url' => $image,
                'price' => is_numeric($price) ? (string) $price : null,
                'currency' => filled($sku['currency_code'] ?? null) ? $sku['currency_code'] : $productCurrency,
            ] + ($includeStock ? [
                'stock' => is_numeric($sku['sku_available_stock'] ?? null) ? (int) $sku['sku_available_stock'] : null,
            ] : []);
        }, $this->rows($result['ae_item_sku_info_dtos'] ?? null, 'ae_item_sku_info_d_t_o'));

        $images = $result['ae_multimedia_info_dto']['image_urls'] ?? [];
        $images = is_string($images) ? explode(';', $images) : (array) $images;
        $mainImage = null;
        foreach ($images as $candidate) {
            $mainImage = AliExpressSelectionSku::supplierImageUrl($candidate);
            if ($mainImage !== null) {
                break;
            }
        }

        return ['variants' => $variants, 'product_image_url' => $mainImage];
    }

    private function rows(mixed $value, string $wrapper): array
    {
        if (!is_array($value) || $value === []) {
            return [];
        }
        $items = array_key_exists($wrapper, $value) ? $value[$wrapper] : $value;
        if (!is_array($items) || $items === []) {
            return [];
        }

        return array_is_list($items) ? array_values(array_filter($items, 'is_array')) : [$items];
    }
}
