<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AliExpressSelectionSku extends Model
{
    public const PREFIX = 'HP-';
    public const LEGACY_PREFIX = 'SMT-';
    public const PREFIXES = [self::PREFIX, self::LEGACY_PREFIX];
    public const DETAIL_FIELDS = ['supplier_price', 'supplier_currency', 'supplier_image_url', 'supplier_product_image_url', 'supplier_original_price'];
    public const ESTIMATED_FEE_FIELDS = ['estimated_shipping_fee', 'estimated_tax_fee'];

    protected $table = 'aliexpress_selection_skus';

    protected $fillable = ['sku', 'sku_key', 'pinyin', 'attribute', 'package_label', 'supplier_sku', 'supplier_sku_attr', 'is_enabled', 'shipping_pending', ...self::DETAIL_FIELDS, ...self::ESTIMATED_FEE_FIELDS];

    protected $casts = [
        'is_enabled' => 'boolean',
        'shipping_pending' => 'boolean',
        'supplier_original_price' => 'decimal:4',
        'estimated_shipping_fee' => 'decimal:4',
        'estimated_tax_fee' => 'decimal:4',
    ];

    public function getConnectionName()
    {
        return parent::getConnectionName() ?? (config('admin.database.connection') ?: config('database.default'));
    }

    public static function hasPrefix(string $sku): bool
    {
        $sku = trim($sku);
        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($sku, $prefix) && $sku !== $prefix) {
                return true;
            }
        }

        return false;
    }

    public static function keyFor(string $sku): string
    {
        return hash('sha256', $sku);
    }

    public static function supplierImageUrl(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $url = trim($value);
        if (str_starts_with($url, '//')) {
            $url = 'https:'.$url;
        }
        $url = preg_replace('#^http://#i', 'https://', $url);
        if (!filter_var($url, FILTER_VALIDATE_URL) || strlen($url) > 2048) {
            return null;
        }
        $parts = parse_url($url);
        if (strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || !preg_match('/\A(?:[a-z0-9-]+\.)*(?:alicdn\.com|aliexpress-media\.com|aliexpress\.(?:com|us|ru))\z/i', $parts['host'] ?? '')) {
            return null;
        }

        return $url;
    }
}
