<?php

namespace App\Portals\Operation;

use App\Models\AssistantDomainStore;
use Illuminate\Validation\ValidationException;

class XShoppyProductCsv
{
    private const HEADERS = [
        'Handle', 'Title', 'sub_title', 'body_html', 'status', 'is_use_stock', 'soldout_policy',
        'requires_shipping', 'tags', 'category', 'Option1 Name', 'Option1 Value', 'Option2 Name',
        'Option2 Value', 'Option3 Name', 'Option3 Value', 'price', 'compare_at_price', 'sku_code',
        'inventory_quantity', 'weight', 'weight_unit', 'barcode', 'Image Src', 'product_image_sorted',
        'Variant Image', 'oss_bucket',
    ];

    public static function importUrl(AssistantDomainStore $store): ?string
    {
        $url = trim((string) $store->shop_login_url);
        $host = strtolower((string) parse_url(str_contains($url, '://') ? $url : 'https://'.$url, PHP_URL_HOST));
        if (preg_match('/^[a-z0-9-]+\.uisksa\.com$/D', $host)) {
            return 'https://'.$host.'/admin/productList';
        }

        // Other configured XShoppy hosts may use a different product list path.
        return preg_match('/^[a-z0-9-]+\.(ojtlnsa|mttarxs)\.com$/D', $host)
            ? 'https://'.$host.'/admin/' : null;
    }

    public function generate(array $page, array $input): string
    {
        $variants = array_values($page['variants'] ?? []);
        $images = array_values($page['images'] ?? []);
        if (!$variants || blank($page['handle'] ?? null)) {
            throw ValidationException::withMessages(['product_page_id' => '请先在 AI 产品库导入完整的 XShoppy 商品 CSV。']);
        }

        $file = fopen('php://temp', 'w+b');
        try {
            fputcsv($file, self::HEADERS, escape: '', eol: "\r\n");
            $seen = [];
            for ($i = 0; $i < max(count($variants), count($images)); $i++) {
                $row = ['Handle' => $page['handle']];
                if ($i === 0) {
                    $row += [
                        'Title' => $input['title'], 'status' => $input['status'] === 'ACTIVE' ? 'Y' : 'N',
                        'body_html' => $page['description_html'] ?? '', 'category' => $page['product_type'] ?? '',
                        'sub_title' => $page['sub_title'] ?? '', 'tags' => $page['tags'] ?? '',
                        'oss_bucket' => $page['oss_bucket'] ?? '',
                    ];
                }
                if (isset($variants[$i])) {
                    $variant = $variants[$i];
                    $sku = trim((string) ($variant['sku'] ?? ''));
                    $price = $variant['price'] ?? null;
                    if ($sku === '' || isset($seen[mb_strtolower($sku)]) || !is_numeric($price) || $price < 0
                        || count($variant['options'] ?? []) > 3) {
                        throw ValidationException::withMessages(['sku' => __('aikaipin.xshoppy.invalid')]);
                    }
                    $seen[mb_strtolower($sku)] = true;
                    $row += [
                        'sku_code' => $sku, 'price' => number_format((float) $price, 2, '.', ''),
                        'is_use_stock' => filled($variant['inventory_tracker'] ?? null) ? '1' : '0',
                        'soldout_policy' => ($variant['inventory_policy'] ?? '') === 'continue' ? 'Y' : 'N',
                        'requires_shipping' => ($variant['requires_shipping'] ?? true) ? '1' : '0',
                        'inventory_quantity' => $variant['inventory_quantity'] ?? 0,
                        'Variant Image' => $variant['image_url'] ?? '',
                    ] + array_intersect_key($variant, array_flip(['weight', 'weight_unit', 'barcode', 'compare_at_price']));
                    foreach ($variant['options'] ?? [] as $index => $option) {
                        $prefix = 'Option'.($index + 1);
                        $row[$prefix.' Name'] = $option['name'];
                        $row[$prefix.' Value'] = $option['value'];
                    }
                }
                if (isset($images[$i])) {
                    $row['Image Src'] = $images[$i]['url'];
                    $row['product_image_sorted'] = $i + 1;
                }
                fputcsv($file, array_map(static fn ($key) => $row[$key] ?? '', self::HEADERS), escape: '', eol: "\r\n");
            }
            rewind($file);

            return stream_get_contents($file);
        } finally {
            fclose($file);
        }
    }
}
