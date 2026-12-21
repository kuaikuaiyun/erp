<?php

namespace App\Portals\Operation;

use App\Models\AdminUser;
use App\Models\AikaipinProduct;
use App\Models\AikaipinProductPage;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ShopifyProductCsvImporter
{
    /** @return array<string, mixed> */
    public function parse(string $path, string $platform = 'shopify'): array
    {
        $platform = strtolower(trim($platform));
        if ($platform === 'shopline') {
            return $this->parseShopline($path);
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('无法读取 CSV 文件。');
        }

        try {
            $bom = fread($handle, 3);
            if ($bom !== "\xEF\xBB\xBF") {
                rewind($handle);
            }
            $escape = $platform === 'xshoppy' ? '' : '\\';
            $headers = fgetcsv($handle, escape: $escape);
            if (! is_array($headers)) {
                throw new RuntimeException('CSV 文件没有表头。');
            }

            $headers = array_map(static function (mixed $header): string {
                return trim(preg_replace('/^\x{FEFF}/u', '', (string) $header) ?? '');
            }, $headers);
            $nativeXShoppy = $platform === 'xshoppy' && in_array('sku_code', $headers, true);
            if ($nativeXShoppy) {
                $headers = array_map(static fn ($key) => match ($key) {
                    'sku_code' => 'Variant SKU',
                    'price' => 'Variant Price',
                    default => $key,
                }, $headers);
            }
            foreach (['Handle', 'Title', 'Variant SKU', 'Variant Price', 'Image Src'] as $required) {
                if (! in_array($required, $headers, true)) {
                    // Shopline 导出文件可能先写一行字段说明，再写实际表头。
                    if ($this->looksLikeShoplineExport($headers)
                        || $this->looksLikeShoplineExport(fgetcsv($handle, escape: '') ?: [])) {
                        $selected = $platform === 'xshoppy' ? 'XShoppy' : 'Shopify';
                        throw new RuntimeException("检测到 Shopline 商品 CSV，当前来源平台为 {$selected}。请将来源平台选为 Shopline，或上传与当前平台匹配的文件。");
                    }
                    throw new RuntimeException('CSV 缺少必要字段：'.$required.'。');
                }
            }

            $rows = [];
            while (($values = fgetcsv($handle, escape: $escape)) !== false) {
                if ($values === [null] || $values === []) {
                    continue;
                }
                $values = array_pad($values, count($headers), '');
                $rows[] = array_combine($headers, array_slice($values, 0, count($headers)));
            }
        } finally {
            fclose($handle);
        }

        if ($rows === []) {
            throw new RuntimeException('CSV 文件没有商品数据。');
        }

        if ($nativeXShoppy) {
            $rows = $this->normalizeXShoppyRows($rows);
        }
        $handles = collect($rows)->pluck('Handle')->map(fn ($value) => trim((string) $value))->filter()->unique()->values();
        if ($handles->count() !== 1) {
            throw new RuntimeException('一次只能导入一个商品，当前文件包含 '.$handles->count().' 个 Handle。');
        }

        $primary = collect($rows)->first(fn (array $row): bool => trim((string) ($row['Title'] ?? '')) !== '') ?? $rows[0];
        $optionNames = [];
        for ($index = 1; $index <= 3; $index++) {
            $name = collect($rows)->pluck('Option'.$index.' Name')->map(fn ($value) => trim((string) $value))->first() ?: '';
            if ($name !== '') {
                $optionNames[$index] = $name;
            }
        }

        $variants = collect($rows)
            ->filter(fn (array $row): bool => trim((string) ($row['Variant SKU'] ?? '')) !== '')
            ->map(function (array $row) use ($optionNames): array {
                $options = [];
                foreach ($optionNames as $index => $name) {
                    $value = trim((string) ($row['Option'.$index.' Value'] ?? ''));
                    if ($value !== '') {
                        $options[] = ['name' => $name, 'value' => $value];
                    }
                }

                return [
                    'sku' => trim((string) $row['Variant SKU']),
                    ...array_intersect_key($row, array_flip(['compare_at_price', 'weight', 'weight_unit', 'barcode'])),
                    'price' => round((float) ($row['Variant Price'] ?? 0), 2),
                    'inventory_quantity' => (int) ($row['Variant Inventory Qty'] ?? 0),
                    'inventory_tracker' => trim((string) ($row['Variant Inventory Tracker'] ?? '')),
                    'inventory_policy' => strtolower(trim((string) ($row['Variant Inventory Policy'] ?? 'deny'))),
                    'fulfillment_service' => trim((string) ($row['Variant Fulfillment Service'] ?? 'manual')),
                    'requires_shipping' => $this->toBoolean($row['Variant Requires Shipping'] ?? true),
                    'options' => $options,
                    'image_url' => trim((string) ($row['Variant Image'] ?? '')) ?: null,
                ];
            })
            ->unique(fn (array $variant): string => mb_strtolower($variant['sku']))
            ->values()
            ->all();

        if ($variants === []) {
            throw new RuntimeException('CSV 中没有填写 Variant SKU 的规格。');
        }

        $images = collect($rows)
            ->filter(fn (array $row): bool => trim((string) ($row['Image Src'] ?? '')) !== '')
            ->map(fn (array $row): array => [
                'url' => trim((string) $row['Image Src']),
                'position' => max(1, (int) ($row['Image Position'] ?? 0)),
                'alt' => trim((string) ($row['Image Alt Text'] ?? '')) ?: trim((string) ($primary['Title'] ?? '')),
            ])
            ->unique('url')
            ->sortBy('position')
            ->values()
            ->all();

        return [
            'schema_version' => 1,
            'source' => $platform === 'xshoppy' ? 'xshoppy_csv' : 'shopify_csv',
            ...($nativeXShoppy ? array_intersect_key($primary, array_flip(['sub_title', 'tags', 'oss_bucket'])) : []),
            'handle' => $handles->first(),
            'title' => trim((string) ($primary['Title'] ?? '')),
            'description_html' => (string) ($primary['Body (HTML)'] ?? ''),
            'vendor' => trim((string) ($primary['Vendor'] ?? '')),
            'product_type' => trim((string) ($primary['Type'] ?? '')),
            'status' => strtoupper(trim((string) ($primary['Status'] ?? 'DRAFT'))) ?: 'DRAFT',
            'published' => $this->toBoolean($primary['Published'] ?? false),
            'option_names' => array_values($optionNames),
            'variants' => $variants,
            'images' => $images,
        ];
    }

    /** @param list<array<string,string>> $rows */
    private function normalizeXShoppyRows(array $rows): array
    {
        $primary = collect($rows)->first(fn ($row) => filled($row['Title'])) ?? [];
        $seen = [];
        foreach ($rows as &$row) {
            $row['Body (HTML)'] = $row['body_html'] ?? '';
            $row['Image Position'] = $row['product_image_sorted'] ?? '';
            $row['Type'] = $row['category'] ?? '';
            $row['Status'] = strtoupper(trim($row['status'] ?? '')) === 'Y' ? 'ACTIVE' : 'DRAFT';
            $row['Published'] = $row['Status'] === 'ACTIVE';
            // Additional gallery rows share the handle but carry no SKU or price.
            $code = mb_strtolower(trim($row['Variant SKU']));
            if ($code === '' && blank($row['Variant Price'])) continue;
            if ($code === '' || isset($seen[$code]) || ! is_numeric($row['Variant Price']) || $row['Variant Price'] < 0) {
                throw new RuntimeException(__('aikaipin.xshoppy.invalid'));
            }
            $seen[$code] = true;
            $row['Variant Inventory Qty'] = $row['inventory_quantity'] ?? 0;
            $flags = [];
            foreach (['is_use_stock', 'soldout_policy', 'requires_shipping'] as $key) {
                $flag = filled($row[$key] ?? null) ? $row[$key] : ($primary[$key] ?? '');
                $flags[$key] = in_array(strtoupper(trim($flag)), ['1', 'Y', 'TRUE', 'YES'], true);
            }
            $row['Variant Inventory Tracker'] = $flags['is_use_stock'] ? 'xshoppy' : '';
            $row['Variant Inventory Policy'] = $flags['soldout_policy'] ? 'continue' : 'deny';
            $row['Variant Requires Shipping'] = $flags['requires_shipping'];
        }
        unset($row);

        return $rows;
    }

    /** @return array<string, mixed> */
    private function parseShopline(string $path): array
    {
        $input = fopen($path, 'rb');
        if ($input === false) {
            throw new RuntimeException('无法读取 CSV 文件。');
        }

        $temporary = tmpfile();
        if ($temporary === false) {
            fclose($input);
            throw new RuntimeException('无法创建 CSV 临时文件。');
        }

        try {
            $bom = fread($input, 3);
            if ($bom !== "\xEF\xBB\xBF") rewind($input);

            $firstRow = fgetcsv($input, escape: '');
            if (! is_array($firstRow)) throw new RuntimeException('CSV 文件没有表头。');
            $headers = $this->shoplineHeaders($firstRow);
            $firstValues = null;
            if (! $this->hasShoplineRequiredHeaders($headers)) {
                $secondRow = fgetcsv($input, escape: '');
                if (! is_array($secondRow)) throw new RuntimeException('CSV 文件没有有效表头。');
                $secondHeaders = $this->shoplineHeaders($secondRow);
                if (! $this->hasShoplineRequiredHeaders($secondHeaders)) {
                    $missing = $this->missingShoplineHeader($secondHeaders);
                    throw new RuntimeException('CSV 缺少必要字段：'.$missing.'。请使用 Shopline 后台导出的商品 CSV。');
                }
                $headers = $secondHeaders;
            } else {
                $secondRow = fgetcsv($input, escape: '');
                if (is_array($secondRow)) {
                    $secondHeaders = $this->shoplineHeaders($secondRow);
                    if ($this->hasShoplineRequiredHeaders($secondHeaders)) {
                        $headers = $secondHeaders;
                    } else {
                        $firstValues = $secondRow;
                    }
                }
            }

            $canonicalHeaders = [
                'Handle', 'Title', 'Body (HTML)', 'Vendor', 'Type', 'Published',
                'Option1 Name', 'Option1 Value', 'Option2 Name', 'Option2 Value',
                'Option3 Name', 'Option3 Value', 'Variant SKU', 'Variant Inventory Tracker',
                'Variant Inventory Qty', 'Variant Inventory Policy', 'Variant Fulfillment Service',
                'Variant Price', 'Variant Requires Shipping', 'Image Src', 'Image Position',
                'Image Alt Text', 'Status', 'Variant Image',
            ];
            fputcsv($temporary, $canonicalHeaders, escape: '');

            $write = function (array $values) use ($temporary, $canonicalHeaders, $headers): void {
                $row = [];
                foreach ($canonicalHeaders as $canonical) {
                    $index = $headers[$canonical] ?? null;
                    $row[] = $index === null ? '' : ($values[$index] ?? '');
                }
                fputcsv($temporary, $row, escape: '');
            };
            if (is_array($firstValues)) $write($firstValues);
            while (($values = fgetcsv($input, escape: '')) !== false) {
                if ($values !== [null] && $values !== []) $write($values);
            }

            $meta = stream_get_meta_data($temporary);
            $payload = $this->parse((string) $meta['uri'], 'shopify');
            $payload['source'] = 'shopline_csv';
            return $payload;
        } finally {
            fclose($input);
            fclose($temporary);
        }
    }

    /** @param list<mixed> $rawHeaders @return array<string, int> */
    private function shoplineHeaders(array $rawHeaders): array
    {
        $available = [];
        foreach ($rawHeaders as $index => $header) {
            $name = trim(preg_replace('/^\x{FEFF}/u', '', (string) $header) ?? '');
            // Shopline marks required export columns with a trailing asterisk (for example Title*).
            $name = trim(preg_replace('/\s*\*+\s*$/u', '', $name) ?? $name);
            $available[mb_strtolower($name)] = (int) $index;
        }
        $aliases = [
            'Handle' => ['Handle', '商品标识', '商品句柄'],
            'Title' => ['Title', '商品标题', '商品名称'],
            'Body (HTML)' => ['Product description html', 'Body (HTML)', '商品描述', '商品详情'],
            'Vendor' => ['Vendor', '供应商'], 'Type' => ['Product type', 'Type', '商品类型'],
            'Published' => ['Published', '是否发布'],
            'Variant SKU' => ['SKU', 'Variant SKU', '规格编码', '商品规格编码'],
            'Variant Price' => ['SKU price', 'Variant Price', '规格价格', '售价'],
            'Variant Inventory Qty' => ['SKU inventory quantity', 'Inventory quantity', 'Variant Inventory Qty', '规格库存数量', '库存数量'],
            'Variant Inventory Tracker' => ['Inventory tracker', 'Variant Inventory Tracker', '库存跟踪'],
            'Variant Inventory Policy' => ['Continue selling when out of stock', 'Variant Inventory Policy', '缺货时继续销售'],
            'Variant Fulfillment Service' => ['Variant Fulfillment Service'],
            'Variant Requires Shipping' => ['Requires shipping', 'Variant Requires Shipping'],
            'Image Src' => ['Master image', 'Image Src', '主图', '商品主图'],
            'Image Position' => ['Image position', 'Image Position', '图片位置'],
            'Image Alt Text' => ['Image alt text', 'Image Alt Text', '图片替代文本'],
            'Status' => ['Status', '商品状态', '状态'],
            'Variant Image' => ['Variant image', 'Variant Image', 'Image', '规格图片'],
        ];
        for ($index = 1; $index <= 5; $index++) {
            $aliases['Option'.$index.' Name'] = ['Option'.$index.' name', 'Option'.$index.' Name', '选项'.$index.'名称'];
            $aliases['Option'.$index.' Value'] = ['Option'.$index.' value', 'Option'.$index.' Value', '选项'.$index.'值'];
        }
        $headers = [];
        foreach ($aliases as $canonical => $names) {
            foreach ($names as $name) {
                $key = mb_strtolower($name);
                if (array_key_exists($key, $available)) {
                    $headers[$canonical] = $available[$key];
                    break;
                }
            }
        }
        return $headers;
    }

    /** @param array<string, int> $headers */
    private function hasShoplineRequiredHeaders(array $headers): bool
    {
        return $this->missingShoplineHeader($headers) === '';
    }

    private function looksLikeShoplineExport(array $row): bool
    {
        return (in_array('SKU price', $row, true) || in_array('Master image', $row, true))
            && $this->hasShoplineRequiredHeaders($this->shoplineHeaders($row));
    }

    /** @param array<string, int> $headers */
    private function missingShoplineHeader(array $headers): string
    {
        foreach (['Handle', 'Title', 'Variant SKU', 'Variant Price', 'Image Src'] as $header) {
            if (! array_key_exists($header, $headers)) {
                return match ($header) {
                    'Variant SKU' => 'SKU', 'Variant Price' => 'SKU price', 'Image Src' => 'Master image', default => $header,
                };
            }
        }
        return '';
    }

    /** @param array<string, mixed> $payload */
    public function supplement(
        AikaipinProduct $product,
        array $payload,
        string $sourceFile,
        ?string $sourceName = null,
        ?string $pageName = null,
        ?AdminUser $actor = null,
        ?string $landingPageUrl = null,
    ): AikaipinProduct
    {
        $existingSkus = $product->skuValues();
        $csvSkus = collect($payload['variants'] ?? [])->pluck('sku')->filter()->map(fn ($sku) => trim((string) $sku))->all();
        $skus = collect([...$existingSkus, ...$csvSkus])
            ->filter()
            ->unique(fn (string $sku): string => mb_strtolower($sku))
            ->values()
            ->all();

        $payload['source_file'] = basename($sourceName ?: $sourceFile);
        $payload['imported_at'] = now()->toIso8601String();

        DB::connection($product->getConnectionName())->transaction(function () use ($product, $payload, $skus, $pageName, $actor, $landingPageUrl): void {
            $product->productPages()->update(['is_default' => false]);
            AikaipinProductPage::query()->create([
                'aikaipin_product_id' => $product->getKey(),
                'name' => trim((string) $pageName) ?: trim((string) ($payload['title'] ?? '')) ?: basename((string) ($payload['source_file'] ?? 'products.csv')),
                'source_file' => basename((string) ($payload['source_file'] ?? 'products.csv')),
                'landing_page_url' => trim((string) $landingPageUrl) ?: null,
                'shopify_data' => $payload,
                'is_default' => true,
                'created_by' => $actor?->getKey(),
                'created_by_name' => $actor?->name ?: $actor?->username,
            ]);

            // Keep the legacy column synchronized with the default page so older
            // integrations and command-line imports continue to work unchanged.
            $product->forceFill([
                'sku' => implode(',', $skus),
                'shopify_data' => $payload,
            ])->save();
        });

        return $product->refresh()->load('productPages');
    }

    /** @param array<string, mixed> $payload */
    public function findProduct(array $payload, ?int $productId = null, ?string $productCode = null): AikaipinProduct
    {
        if ($productId !== null && $productId > 0) {
            return AikaipinProduct::query()->findOrFail($productId);
        }
        if (filled($productCode)) {
            return AikaipinProduct::query()->where('product_code', trim((string) $productCode))->firstOrFail();
        }

        $csvSkus = collect($payload['variants'] ?? [])->pluck('sku')->map(fn ($sku) => mb_strtolower(trim((string) $sku)))->filter()->flip();
        $matches = AikaipinProduct::query()->get()->map(function (AikaipinProduct $product) use ($csvSkus): array {
            $score = collect($product->skuValues())
                ->map(fn (string $sku): string => mb_strtolower($sku))
                ->filter(fn (string $sku): bool => $csvSkus->has($sku))
                ->count();

            return ['product' => $product, 'score' => $score];
        })->filter(fn (array $match): bool => $match['score'] > 0)->sortByDesc('score')->values();

        if ($matches->isEmpty()) {
            throw new RuntimeException('未找到与 CSV 规格 SKU 匹配的 AI 产品，请使用 --product-id 或 --product-code 指定。');
        }
        if ($matches->count() > 1 && $matches[0]['score'] === $matches[1]['score']) {
            throw new RuntimeException('存在多个同分匹配产品，请使用 --product-id 或 --product-code 指定。');
        }

        return $matches[0]['product'];
    }

    private function toBoolean(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
    }
}
