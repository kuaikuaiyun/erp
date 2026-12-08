<?php

namespace App\Portals\Operation;

use App\Models\AdminUser;
use App\Models\AikaipinProduct;
use App\Models\AikaipinProductPage;
use App\Models\AssistantDomainStore;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;

class AiProductShoplinePublisher
{
    private const API_VERSION = 'v20260901';

    /** @return array<string, mixed> */
    public function publish(
        AikaipinProduct $product,
        AssistantDomainStore $store,
        AdminUser $actor,
        string $title,
        string $sku,
        float $price,
        string $status,
        ?AikaipinProductPage $productPage = null,
    ): array {
        $handle = $this->storeHandle($store);
        $token = trim((string) $store->shopline_app_token);
        if (strtolower(trim((string) $store->site_builder)) !== 'shopline') {
            throw new RuntimeException('该店铺不是 Shopline 建站系统。');
        }
        if ($handle === '') {
            throw new RuntimeException('店铺未填写有效的 Shopline 店铺 Handle。');
        }
        if ($token === '') {
            throw new RuntimeException('店铺未配置 Shopline App Token。');
        }

        $data = $productPage?->shopifyData() ?? $product->shopifyData();
        $variants = collect($data['variants'] ?? [])->filter(
            static fn (mixed $variant): bool => is_array($variant) && filled($variant['sku'] ?? null),
        )->values();
        if ($variants->isEmpty()) {
            $variants = collect([[
                'sku' => $sku,
                'price' => $price,
                'inventory_quantity' => 0,
                'inventory_policy' => 'deny',
                'requires_shipping' => true,
                'options' => [],
            ]]);
        }

        $optionNames = collect($data['option_names'] ?? [])
            ->map(static fn (mixed $name): string => trim((string) $name))
            ->filter()->take(5)->values();
        $options = $optionNames->map(static fn (string $name): array => ['name' => $name])->all();
        $variantPayloads = $variants->map(function (array $variant) use ($optionNames): array {
            $values = collect($variant['options'] ?? [])->mapWithKeys(static function (mixed $option): array {
                if (! is_array($option)) return [];
                return [trim((string) ($option['name'] ?? '')) => trim((string) ($option['value'] ?? ''))];
            });
            $payload = [
                'sku' => trim((string) $variant['sku']),
                'price' => number_format((float) ($variant['price'] ?? 0), 2, '.', ''),
                'required_shipping' => (bool) ($variant['requires_shipping'] ?? true),
                'taxable' => (bool) ($variant['taxable'] ?? false),
                'inventory_tracker' => (bool) ($variant['inventory_tracker'] ?? false),
                'inventory_policy' => strtolower((string) ($variant['inventory_policy'] ?? 'deny')) === 'continue' ? 'continue' : 'deny',
            ];
            foreach ($optionNames as $index => $name) {
                $payload['option'.($index + 1)] = (string) ($values[$name] ?? '');
            }
            if (filled($variant['compare_at_price'] ?? null)) {
                $payload['compare_at_price'] = number_format((float) $variant['compare_at_price'], 2, '.', '');
            }
            if (filled($variant['barcode'] ?? null)) $payload['barcode'] = trim((string) $variant['barcode']);
            if (filled($variant['weight'] ?? null)) {
                $payload['weight'] = (string) $variant['weight'];
                $payload['weight_unit'] = strtolower((string) ($variant['weight_unit'] ?? 'kg'));
            }
            if (filled($variant['image_url'] ?? null)) {
                $payload['image'] = ['src' => trim((string) $variant['image_url'])];
            }
            return $payload;
        })->all();

        $images = collect($data['images'] ?? [])
            ->filter(static fn (mixed $image): bool => is_array($image) && filled($image['url'] ?? null))
            ->map(static fn (array $image): array => [
                'alt' => Str::limit(trim((string) ($image['alt'] ?? $title)) ?: $title, 255, ''),
                'content_type' => 'IMAGE',
                'original_source' => trim((string) $image['url']),
            ])->values();
        if ($images->isEmpty()) {
            $images = collect($product->imageFiles())->take(10)->map(function (array $file, int $index) use ($product, $title): ?array {
                if (! Storage::disk((string) ($file['disk'] ?? 'local'))->exists((string) ($file['path'] ?? ''))) return null;
                return [
                    'alt' => $title,
                    'content_type' => 'IMAGE',
                    'original_source' => URL::temporarySignedRoute(
                        'operation.ai-product-library.shopify-image', now()->addHours(2),
                        ['product' => $product->getKey(), 'imageIndex' => $index],
                    ),
                ];
            })->filter()->values();
        }

        $payload = ['product' => array_filter([
            'title' => $title,
            'status' => $status === 'ACTIVE' ? 'active' : 'draft',
            'body_html' => (string) ($data['description_html'] ?? ''),
            'vendor' => trim((string) ($data['vendor'] ?? '')) ?: 'AI产品库',
            'product_category' => trim((string) ($data['product_type'] ?? '')) ?: ($product->categoryValues()[0] ?? ''),
            'tags' => array_values(array_unique(array_filter(['AI产品库', (string) $product->product_code, ...$product->categoryValues()]))),
            'options' => $options,
            'variants' => $variantPayloads,
            'media' => $images->all(),
        ], static fn (mixed $value): bool => $value !== '' && $value !== [] && $value !== null)];

        try {
            $response = Http::acceptJson()
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->withToken(Str::startsWith(strtolower($token), 'bearer ') ? trim(Str::after($token, ' ')) : $token)
                ->withHeaders(['Content-Type' => 'application/json; charset=utf-8'])
                ->connectTimeout(15)->timeout(90)
                ->post("https://{$handle}.myshopline.com/admin/openapi/".self::API_VERSION.'/products/products.json', $payload);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('无法连接 Shopline 商品接口：'.$exception->getMessage(), 0, $exception);
        }
        if ($response->status() === 429) {
            throw new RuntimeException('Shopline 商品接口触发频率限制，请稍后重试。');
        }
        if (! $response->successful()) {
            throw new RuntimeException('Shopline 商品接口返回 HTTP '.$response->status().'：'.Str::limit($response->body(), 800));
        }
        $body = $response->json();
        $published = is_array($body) ? ($body['product'] ?? null) : null;
        if (! is_array($published) || blank($published['id'] ?? null)) {
            throw new RuntimeException('Shopline 已响应，但没有返回商品 ID。');
        }

        return [
            'product' => $published,
            'variant' => $published['variants'][0] ?? [],
            'request' => $payload,
            'responses' => ['create' => $body],
            'admin_url' => "https://{$handle}.myshopline.com/admin/products/".$published['id'],
        ];
    }

    public function storeHandle(AssistantDomainStore $store): string
    {
        $candidates = [(string) $store->shop_name, (string) $store->domain];
        foreach ($candidates as $candidate) {
            $host = strtolower(trim((string) parse_url(Str::startsWith($candidate, ['http://', 'https://']) ? $candidate : 'https://'.$candidate, PHP_URL_HOST)));
            $handle = Str::endsWith($host, '.myshopline.com') ? Str::before($host, '.myshopline.com') : strtolower(trim($candidate));
            if (preg_match('/^[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?$/', $handle)) return $handle;
        }
        return '';
    }
}
