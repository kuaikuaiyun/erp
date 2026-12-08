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

    public function __construct(private readonly ShopifyProductContentRewriter $contentRewriter) {}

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
        $sourceImages = collect($data['images'] ?? [])
            ->filter(static fn (mixed $image): bool => is_array($image) && filled($image['url'] ?? null))
            ->map(static fn (array $image): array => [
                'alt' => Str::limit(trim((string) ($image['alt'] ?? $title)) ?: $title, 255, ''),
                'url' => trim((string) $image['url']),
            ])->values();
        if ($sourceImages->isEmpty()) {
            $sourceImages = collect($product->imageFiles())->take(10)->map(function (array $file, int $index) use ($product, $title): ?array {
                if (! Storage::disk((string) ($file['disk'] ?? 'local'))->exists((string) ($file['path'] ?? ''))) return null;
                return [
                    'alt' => $title,
                    'url' => URL::temporarySignedRoute(
                        'operation.ai-product-library.shopify-image', now()->addHours(2),
                        ['product' => $product->getKey(), 'imageIndex' => $index],
                    ),
                ];
            })->filter()->values();
        }

        $sourceDescriptionHtml = (string) ($data['description_html'] ?? '');
        $descriptionHtml = $sourceDescriptionHtml;
        $embeddedMedia = $this->contentRewriter->mediaSources($descriptionHtml);
        $imageSources = $sourceImages->pluck('url')
            ->concat($embeddedMedia['images'])
            ->concat($variants->pluck('image_url'))
            ->map(static fn (mixed $url): string => trim((string) $url))
            ->filter()->unique()->values();
        // The product API imports every media.original_source into the target
        // store. Sending all source URLs in this single request avoids the old
        // create-and-poll loop that caused gateway timeouts on image-heavy items.
        $imageMap = $imageSources->mapWithKeys(
            static fn (string $sourceUrl): array => [$sourceUrl => $sourceUrl],
        )->all();
        $videoMap = [];
        foreach (collect($embeddedMedia['videos'])->unique() as $sourceUrl) {
            // SHOPLINE's product API accepts an external video URL as
            // original_source and imports it into the current store product.
            // Letting SHOPLINE fetch the video avoids downloading and uploading
            // a large binary during this web request (which caused 504s).
            $videoMap[$sourceUrl] = $sourceUrl;
        }
        $resourceMap = [...$imageMap, ...$videoMap];
        $targetHandle = trim((string) ($data['handle'] ?? '')) ?: Str::slug($title);
        $descriptionHtml = $this->contentRewriter->rewrite(
            $descriptionHtml,
            "https://{$handle}.myshopline.com/products/".rawurlencode($targetHandle),
            $resourceMap,
            array_values($videoMap),
        );

        $variantPayloads = $variants->map(function (array $variant) use ($optionNames, $imageMap): array {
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
                $sourceUrl = trim((string) $variant['image_url']);
                $payload['image'] = ['src' => $imageMap[$sourceUrl] ?? $sourceUrl];
            }
            return $payload;
        })->all();

        $imageAlts = $sourceImages->mapWithKeys(
            static fn (array $image): array => [$image['url'] => $image['alt']],
        );
        $images = $imageSources
            ->map(static fn (string $url): array => [
                'alt' => (string) ($imageAlts[$url] ?? $title),
                'content_type' => 'IMAGE',
                'original_source' => $url,
            ])->values();
        $videos = collect($videoMap)->map(static fn (string $url): array => [
            'alt' => $title,
            'content_type' => 'VIDEO',
            'original_source' => $url,
        ])->values();

        $payload = ['product' => array_filter([
            'title' => $title,
            'status' => $status === 'ACTIVE' ? 'active' : 'draft',
            'body_html' => $descriptionHtml,
            'vendor' => trim((string) ($data['vendor'] ?? '')) ?: 'AI产品库',
            'product_category' => trim((string) ($data['product_type'] ?? '')) ?: ($product->categoryValues()[0] ?? ''),
            'tags' => array_values(array_unique(array_filter(['AI产品库', (string) $product->product_code, ...$product->categoryValues()]))),
            'options' => $options,
            'variants' => $variantPayloads,
            'media' => $images->concat($videos)->take(50)->values()->all(),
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

        $descriptionResponse = null;
        if ($embeddedMedia['images'] !== []) {
            [$published, $storeImageMap] = $this->waitForImportedImageUrls(
                $handle,
                $token,
                (string) $published['id'],
                $published,
                $imageSources->all(),
                $embeddedMedia['images'],
            );
            $storeDescriptionHtml = $this->contentRewriter->rewrite(
                $sourceDescriptionHtml,
                "https://{$handle}.myshopline.com/products/".rawurlencode($targetHandle),
                [...$storeImageMap, ...$videoMap],
                array_values($videoMap),
            );
            $descriptionResponse = $this->updateDescription(
                $handle,
                $token,
                (string) $published['id'],
                $storeDescriptionHtml,
            );
            $published = is_array($descriptionResponse['product'] ?? null)
                ? $descriptionResponse['product']
                : $published;
        }

        return [
            'product' => $published,
            'variant' => $published['variants'][0] ?? [],
            'request' => $payload,
            'responses' => array_filter(['create' => $body, 'description_update' => $descriptionResponse]),
            'admin_url' => "https://{$handle}.myshopline.com/admin/products/".$published['id'],
        ];
    }

    /**
     * @param  list<string>  $requestedImageUrls
     * @param  list<string>  $requiredDescriptionUrls
     * @return array{0:array<string,mixed>,1:array<string,string>}
     */
    private function waitForImportedImageUrls(
        string $handle,
        string $token,
        string $productId,
        array $product,
        array $requestedImageUrls,
        array $requiredDescriptionUrls,
    ): array {
        for ($attempt = 0; $attempt < 8; $attempt++) {
            if ($attempt > 0) {
                usleep(500000);
                $body = $this->productRequest($handle, $token, 'get', '/products/'.rawurlencode($productId).'.json');
                if (is_array($body['product'] ?? null)) $product = $body['product'];
            }

            $media = collect($product['media'] ?? [])
                ->filter(static fn (mixed $item): bool => is_array($item)
                    && strtoupper((string) ($item['content_type'] ?? '')) === 'IMAGE')
                ->values();
            $map = [];
            foreach ($media as $item) {
                $sourceUrl = trim((string) ($item['original_source'] ?? ''));
                $storeUrl = trim((string) ($item['src'] ?? $item['preview_image'] ?? ''));
                if ($sourceUrl !== '' && $storeUrl !== '' && in_array($sourceUrl, $requestedImageUrls, true)) {
                    $map[$sourceUrl] = $storeUrl;
                }
            }
            foreach ($requestedImageUrls as $index => $sourceUrl) {
                if (isset($map[$sourceUrl])) continue;
                $item = $media->get($index);
                $storeUrl = is_array($item) ? trim((string) ($item['src'] ?? $item['preview_image'] ?? '')) : '';
                if ($storeUrl !== '') $map[$sourceUrl] = $storeUrl;
            }
            if (collect($requiredDescriptionUrls)->every(fn (string $url): bool => filled($map[$url] ?? null))) {
                return [$product, $map];
            }
        }

        throw new RuntimeException('Shopline 商品已创建，但详情图片仍在处理中，暂时无法写入店铺独立链接。商品 ID：'.$productId);
    }

    /** @return array<string,mixed> */
    private function updateDescription(string $handle, string $token, string $productId, string $descriptionHtml): array
    {
        return $this->productRequest($handle, $token, 'put', '/products/'.rawurlencode($productId).'.json', [
            'product' => ['body_html' => $descriptionHtml],
        ]);
    }

    /** @return array<string,mixed> */
    private function productRequest(string $handle, string $token, string $method, string $path, array $payload = []): array
    {
        $plainToken = Str::startsWith(strtolower($token), 'bearer ') ? trim(Str::after($token, ' ')) : $token;
        try {
            $pending = Http::acceptJson()->withOptions(['force_ip_resolve' => 'v4'])
                ->withToken($plainToken)
                ->withHeaders(['Content-Type' => 'application/json; charset=utf-8'])
                ->connectTimeout(15)->timeout(90);
            $response = $method === 'get'
                ? $pending->get("https://{$handle}.myshopline.com/admin/openapi/".self::API_VERSION.$path)
                : $pending->{$method}("https://{$handle}.myshopline.com/admin/openapi/".self::API_VERSION.$path, $payload);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('无法连接 Shopline 商品接口：'.$exception->getMessage(), 0, $exception);
        }
        if ($response->status() === 429) throw new RuntimeException('Shopline 商品接口触发频率限制，请稍后重试。');
        if (! $response->successful()) {
            throw new RuntimeException('Shopline 商品接口返回 HTTP '.$response->status().'：'.Str::limit($response->body(), 800));
        }
        $data = $response->json();
        if (! is_array($data)) throw new RuntimeException('Shopline 商品接口返回格式异常。');

        return $data;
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
