<?php

namespace App\Portals\AliExpress;

use App\Models\AliExpressProcurementAccount;
use App\Models\AliExpressProcurementApp;
use App\Models\AliExpressSelectionSku;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductVariantLookup
{
    public function __construct(private readonly DropshipApiClient $api)
    {
    }

    public function fetch(string $productId, string $country = 'US', ?AliExpressProcurementAccount $account = null, bool $includeStock = false, bool $includeFreight = false): array
    {
        $account ??= $this->api->account();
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
        $variants = array_map(function (array $sku) use ($productCurrency, $includeStock, $includeFreight): array {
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
            $originalPrice = $sku['sku_price'] ?? null;
            if (!is_numeric($originalPrice) || !preg_match('/\A[0-9]{1,14}(?:\.[0-9]{1,4})?\z/', (string) $originalPrice)) {
                $originalPrice = null;
            }
            $originalPrice = $originalPrice === null ? null : (string) $originalPrice;

            return [
                'sku_id' => (string) ($sku['sku_id'] ?? ''), 'sku_attr' => $attribute,
                'label' => implode(' / ', $labels), 'image_url' => $image,
                'price' => $originalPrice,
                'original_price' => $originalPrice,
                'currency' => filled($sku['currency_code'] ?? null) ? $sku['currency_code'] : $productCurrency,
            ] + ($includeFreight ? ['ship_from' => $this->shippingOrigin($properties)] : []) + ($includeStock ? [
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

        return [
            'variants' => $includeFreight ? $this->withFreight($variants, $productId, $country, $account) : $variants,
            'product_image_url' => $mainImage,
        ];
    }

    private function shippingOrigin(array $properties): ?string
    {
        foreach ($properties as $property) {
            $name = strtolower(trim((string) ($property['sku_property_name'] ?? '')));
            if ((string) ($property['sku_property_id'] ?? '') !== '200007763' && $name !== 'ships from') {
                continue;
            }

            $value = strtoupper(trim((string) ($property['sku_property_value'] ?? '')));
            if ($value === '') {
                $value = strtoupper(trim((string) ($property['property_value_definition_name'] ?? '')));
            }

            return match ($value) {
                'UNITED STATES', 'UNITED STATES OF AMERICA', 'USA', '美国' => 'US',
                'CHINA', 'MAINLAND CHINA', 'CHINA MAINLAND', '中国' => 'CN',
                default => preg_match('/^[A-Z]{2}$/', $value) ? $value : null,
            };
        }

        // Retain the previous default only for SKUs without a warehouse attribute.
        return 'CN';
    }

    private function withFreight(array $variants, string $productId, string $country, AliExpressProcurementAccount $account): array
    {
        $arguments = [];
        foreach ($variants as $variant) {
            $skuId = $variant['sku_id'];
            if (ctype_digit($skuId) && $variant['ship_from'] !== null) {
                $arguments[$skuId] = [
                    'param_aeop_freight_calculate_for_buyer_d_t_o' => json_encode([
                        'country_code' => $country,
                        'product_id' => (string) (int) $productId === $productId ? (int) $productId : $productId,
                        'sku_id' => (string) (int) $skuId === $skuId ? (int) $skuId : $skuId,
                        'product_num' => 1,
                        'send_goods_country_code' => $variant['ship_from'],
                    ], JSON_THROW_ON_ERROR),
                ];
            }
        }

        $replies = $this->api->callMany('aliexpress.logistics.buyer.freight.calculate', $arguments, $account);
        $taxRate = self::referenceTaxRate();

        return array_map(function (array $variant) use ($replies, $taxRate): array {
            $freight = $this->freightEstimate($variant, $replies[$variant['sku_id']] ?? null);
            unset($variant['ship_from']);

            return $variant + $freight + [
                'estimated_tax_fee' => self::taxEstimate($variant['original_price'], $freight['estimated_shipping_fee'], $taxRate),
            ];
        }, $variants);
    }

    public static function referenceTaxRate(): string
    {
        return AliExpressProcurementApp::query()->find(AliExpressProcurementApp::CONFIGURATION_ID, ['reference_tax_rate'])?->reference_tax_rate
            ?? AliExpressProcurementApp::DEFAULT_REFERENCE_TAX_RATE;
    }

    public static function taxEstimate(?string $price, ?string $freight, string $rate): ?string
    {
        if ($price === null || $freight === null || (float) $price < 0 || (float) $price >= 1e14) {
            return null;
        }

        $estimate = BigDecimal::of(trim($price))->plus($freight)->multipliedBy($rate)->dividedBy(100, 2, RoundingMode::HALF_UP);

        return $estimate->isLessThan('100000000000000') ? (string) $estimate : null;
    }

    private function freightEstimate(array $variant, ?array $reply): array
    {
        $result = data_get($reply, 'aliexpress_logistics_buyer_freight_calculate_response.result');
        $services = $this->rows(data_get($result, 'aeop_freight_calculate_result_for_buyer_d_t_o_list'), 'aeop_freight_calculate_result_for_buyer_dto');
        $currency = strtoupper(trim((string) ($variant['currency'] ?? ''))) ?: 'USD';
        $amounts = [];
        $otherCurrency = false;
        if (filter_var(data_get($result, 'success'), FILTER_VALIDATE_BOOLEAN)) {
            foreach ($services as $service) {
                $amount = data_get($service, 'freight.amount');
                $quoteCurrency = strtoupper(trim((string) data_get($service, 'freight.currency_code')));
                if ((string) ($service['error_code'] ?? 0) !== '0' || !is_numeric($amount)
                    || (float) $amount < 0 || (float) $amount >= 1e14 || $quoteCurrency === '') {
                    continue;
                }
                if ($quoteCurrency === $currency || (float) $amount === 0.0) {
                    $amounts[] = (float) $amount;
                } else {
                    $otherCurrency = true;
                }
            }
        }

        if ($amounts !== []) {
            return ['estimated_shipping_fee' => number_format(min($amounts), 2, '.', ''), 'shipping_error' => null];
        }
        if ($otherCurrency) {
            $error = __('aliexpress.variant_import.shipping_currency_mismatch');
        } elseif (!ctype_digit($variant['sku_id'])) {
            $error = __('aliexpress.variant_import.missing_id');
        } else {
            $error = data_get($result, 'error_desc') ?: data_get($reply, 'error_response.sub_msg') ?: data_get($reply, 'error_response.message') ?: data_get($reply, 'error_response.msg');
            $error = is_string($error) && trim($error) !== '' ? Str::limit(trim($error), 180) : __('aliexpress.variant_import.shipping_unavailable');
        }

        return ['estimated_shipping_fee' => '0.00', 'shipping_error' => $error];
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
