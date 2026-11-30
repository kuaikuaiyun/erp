<?php

namespace App\Portals\Operation;

use App\Models\AdminUser;
use App\Models\AikaipinProduct;
use App\Models\AikaipinProductPage;
use App\Models\AssistantDomainStore;
use App\Portals\Logistics\ShopifyOrderSyncService;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;

class AiProductShopifyPublisher
{
    public function __construct(
        private readonly ShopifyOrderSyncService $shopify,
        private readonly ShopifyProductContentRewriter $contentRewriter,
    ) {}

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
        $grantedScopes = $this->grantedScopes($store, $actor);
        if (! $grantedScopes->contains('write_products')) {
            // The scope is fixed in Shopify Dev Dashboard, not in Laravel. Expire the
            // current read-only token and immediately retry once. This lets a newly
            // saved Shopify permission take effect without waiting for token expiry.
            $this->expireAccessToken($store, $grantedScopes->all());
            $grantedScopes = $this->grantedScopes($store, $actor);
        }
        if (! $grantedScopes->contains('write_products')) {
            $this->expireAccessToken($store, $grantedScopes->all());

            throw new RuntimeException(
                'Shopify 应用版本已声明 write_products，但店铺“'.($store->shop_name ?: $store->domain).'”当前安装尚未批准该权限。请在该店铺的 Shopify 后台打开并更新应用授权，批准 Products 写入权限；若没有出现授权提示，请从 Shopify Dev Dashboard 重新安装该应用。仅重新点击上架不会生效。'
            );
        }

        $shopifyData = $productPage?->shopifyData() ?? $product->shopifyData();
        if (collect($shopifyData['variants'] ?? [])->isNotEmpty()) {
            return $this->publishEnrichedProduct($product, $store, $actor, $title, $status, $shopifyData, $productPage);
        }

        $media = collect(array_keys($product->imageFiles()))
            ->take(10)
            ->map(fn (int $index): array => [
                'mediaContentType' => 'IMAGE',
                'originalSource' => URL::temporarySignedRoute(
                    'operation.ai-product-library.shopify-image',
                    now()->addHours(2),
                    ['product' => $product, 'imageIndex' => $index],
                ),
                'alt' => $title,
            ])
            ->values()
            ->all();

        $mutation = <<<'GRAPHQL'
mutation CreateAiProduct($product: ProductCreateInput!, $media: [CreateMediaInput!]) {
  productCreate(product: $product, media: $media) {
    product {
      id
      title
      handle
      status
      variants(first: 1) { nodes { id sku price } }
    }
    userErrors { field message }
  }
}
GRAPHQL;
        $variables = [
            'product' => [
                'title' => $title,
                'status' => $status,
                'vendor' => 'AI产品库',
                'productType' => $product->categoryValues()[0] ?? '',
                'tags' => array_values(array_unique(array_filter([
                    'AI产品库',
                    (string) $product->product_code,
                    ...$product->categoryValues(),
                ]))),
            ],
            'media' => $media,
        ];
        // A previous attempt might have created the product and then failed while
        // updating its default variant. Reuse that product to keep retries idempotent.
        $shopifyProduct = $this->findExistingProduct($product, $store, $actor, $title);
        $created = null;
        if (! is_array($shopifyProduct)) {
            $created = $this->shopify->graphqlForStore($store, $actor, $mutation, $variables);
            $errors = Arr::get($created, 'data.productCreate.userErrors', []);
            if ($errors !== []) {
                throw new RuntimeException($this->errorMessage($errors));
            }
            $shopifyProduct = Arr::get($created, 'data.productCreate.product');
        }
        $productId = (string) data_get($shopifyProduct, 'id');
        $variantId = (string) data_get($shopifyProduct, 'variants.nodes.0.id');
        if ($productId === '' || $variantId === '') {
            throw new RuntimeException('Shopify 已响应，但没有返回商品或规格 ID。');
        }

        $variantMutation = <<<'GRAPHQL'
mutation UpdateAiProductVariant($productId: ID!, $variants: [ProductVariantsBulkInput!]!) {
  productVariantsBulkUpdate(productId: $productId, variants: $variants) {
    productVariants { id sku price }
    userErrors { field message }
  }
}
GRAPHQL;
        $updated = $this->shopify->graphqlForStore($store, $actor, $variantMutation, [
            'productId' => $productId,
            'variants' => [[
                'id' => $variantId,
                'inventoryItem' => ['sku' => $sku],
                'price' => number_format($price, 2, '.', ''),
            ]],
        ]);
        $variantErrors = Arr::get($updated, 'data.productVariantsBulkUpdate.userErrors', []);
        if ($variantErrors !== []) {
            throw new RuntimeException('商品已创建，但 SKU/价格写入失败：'.$this->errorMessage($variantErrors));
        }

        return [
            'product' => $shopifyProduct,
            'variant' => Arr::get($updated, 'data.productVariantsBulkUpdate.productVariants.0'),
            'request' => $variables,
            'responses' => ['create' => $created, 'variant' => $updated],
        ];
    }

    /** @return array<string, mixed> */
    private function publishEnrichedProduct(
        AikaipinProduct $product,
        AssistantDomainStore $store,
        AdminUser $actor,
        string $title,
        string $status,
        array $data,
        ?AikaipinProductPage $productPage,
    ): array {
        $variants = collect($data['variants'] ?? [])->filter(fn ($variant): bool => is_array($variant) && filled($variant['sku'] ?? null))->values();
        if ($variants->isEmpty()) {
            throw new RuntimeException('AI 产品库中的 Shopify 补充数据没有有效规格。');
        }

        $optionNames = collect($data['option_names'] ?? [])->map(fn ($name) => trim((string) $name))->filter()->values();
        $productOptions = $optionNames->map(function (string $optionName) use ($variants): array {
            $values = $variants->flatMap(fn (array $variant): array => collect($variant['options'] ?? [])
                ->filter(fn ($option): bool => is_array($option) && (string) ($option['name'] ?? '') === $optionName)
                ->pluck('value')
                ->all())
                ->map(fn ($value) => trim((string) $value))
                ->filter()
                ->unique(fn (string $value): string => mb_strtolower($value))
                ->map(fn (string $value): array => ['name' => $value])
                ->values()
                ->all();

            return ['name' => $optionName, 'values' => $values];
        })->filter(fn (array $option): bool => $option['values'] !== [])->values()->all();

        $descriptionHtml = (string) ($data['description_html'] ?? '');
        $embeddedMedia = $this->contentRewriter->mediaSources($descriptionHtml);
        $allImages = collect($data['images'] ?? [])
            ->filter(fn ($image): bool => is_array($image) && filled($image['url'] ?? null))
            ->map(fn (array $image): array => [
                'originalSource' => trim((string) $image['url']),
                'alt' => Str::limit(trim((string) ($image['alt'] ?? $title)) ?: $title, 512, ''),
                'contentType' => 'IMAGE',
            ])
            ->concat($variants->map(fn (array $variant): ?array => filled($variant['image_url'] ?? null) ? [
                'originalSource' => trim((string) $variant['image_url']),
                'alt' => Str::limit($title.' - '.collect($variant['options'] ?? [])->pluck('value')->filter()->implode(' / '), 512, ''),
                'contentType' => 'IMAGE',
            ] : null)->filter())
            ->concat(collect($embeddedMedia['images'])->map(fn (string $url): array => [
                'originalSource' => $url,
                'alt' => $title,
                'contentType' => 'IMAGE',
            ]))
            ->unique('originalSource')
            ->take(50)
            ->values();

        $imageProxyUrls = $this->shopifyImageProxyUrls($allImages->pluck('originalSource'));

        $videoUrlMap = collect($embeddedMedia['videos'])
            ->mapWithKeys(fn (string $url): array => [
                $url => $this->copyRemoteVideoToShopifyFiles($store, $actor, $url, $title),
            ])
            ->all();
        $allMedia = $allImages->values()->map(function (array $file) use ($imageProxyUrls): array {
            $sourceUrl = (string) $file['originalSource'];
            $displayAlt = (string) ($file['alt'] ?? '');
            $file['originalSource'] = $imageProxyUrls[$sourceUrl] ?? $sourceUrl;
            $file['alt'] = 'erp-source-'.sha1($sourceUrl);
            $file['_source_url'] = $sourceUrl;
            $file['_display_alt'] = $displayAlt;

            return $file;
        });

        $locationId = $this->primaryLocationId($store, $actor);
        $variantInputs = $variants->map(function (array $variant, int $index) use ($locationId, $imageProxyUrls): array {
            $input = [
                'sku' => trim((string) $variant['sku']),
                'price' => number_format((float) ($variant['price'] ?? 0), 2, '.', ''),
                'position' => $index + 1,
                'inventoryPolicy' => strtolower((string) ($variant['inventory_policy'] ?? 'deny')) === 'continue' ? 'CONTINUE' : 'DENY',
                'inventoryItem' => [
                    'requiresShipping' => (bool) ($variant['requires_shipping'] ?? true),
                    'tracked' => filled($variant['inventory_tracker'] ?? null),
                ],
                'optionValues' => collect($variant['options'] ?? [])
                    ->filter(fn ($option): bool => is_array($option) && filled($option['name'] ?? null) && filled($option['value'] ?? null))
                    ->map(fn (array $option): array => [
                        'optionName' => trim((string) $option['name']),
                        'name' => trim((string) $option['value']),
                    ])->values()->all(),
            ];
            if (filled($variant['image_url'] ?? null)) {
                $variantImageUrl = trim((string) $variant['image_url']);
                $input['file'] = [
                    'originalSource' => $imageProxyUrls[$variantImageUrl] ?? $variantImageUrl,
                    'alt' => Str::limit(collect($variant['options'] ?? [])->pluck('value')->filter()->implode(' / '), 512, ''),
                    'contentType' => 'IMAGE',
                ];
            }
            if ($locationId !== null && filled($variant['inventory_tracker'] ?? null)) {
                $input['inventoryQuantities'] = [[
                    'locationId' => $locationId,
                    'name' => 'available',
                    'quantity' => max(0, (int) ($variant['inventory_quantity'] ?? 0)),
                ]];
            }

            return $input;
        })->all();

        $pageTag = $productPage ? 'AI-PAGE-'.$productPage->getKey() : null;
        $existing = $this->findExistingProduct($product, $store, $actor, $title, false, $pageTag);
        $handle = filled(data_get($existing, 'handle'))
            ? (string) data_get($existing, 'handle')
            : $this->uniqueProductHandle($product, (string) ($data['handle'] ?? ''), $title, $productPage?->getKey());

        $input = array_filter([
            'title' => $title,
            'handle' => $handle,
            'descriptionHtml' => $this->contentRewriter->rewrite(
                $descriptionHtml,
                $this->storefrontProductUrl($store, $handle),
            ),
            'vendor' => trim((string) ($data['vendor'] ?? '')) ?: 'AI产品库',
            'productType' => trim((string) ($data['product_type'] ?? '')) ?: ($product->categoryValues()[0] ?? ''),
            'status' => $status,
            'tags' => array_values(array_unique(array_filter([
                'AI产品库',
                (string) $product->product_code,
                $pageTag,
                ...$product->categoryValues(),
            ]))),
            'productOptions' => $productOptions,
            'variants' => $variantInputs,
            'files' => $allMedia->map(fn (array $file): array => Arr::except($file, ['_source_url', '_display_alt', 'source_url']))->all(),
        ], static fn ($value): bool => $value !== null && $value !== '');

        $identifier = filled(data_get($existing, 'id')) ? ['id' => (string) data_get($existing, 'id')] : null;
        $mutation = <<<'GRAPHQL'
mutation SetAiProduct($input: ProductSetInput!, $identifier: ProductSetIdentifiers) {
  productSet(input: $input, identifier: $identifier, synchronous: true) {
    product {
      id
      title
      handle
      status
      variants(first: 100) { nodes { id sku price title } }
      media(first: 100) {
        nodes {
          id
          alt
          mediaContentType
          status
          ... on MediaImage { image { url } }
          ... on Video { sources { url mimeType format } }
        }
      }
    }
    userErrors { field message }
  }
}
GRAPHQL;
        $variables = ['input' => $input, 'identifier' => $identifier];
        $response = $this->shopify->graphqlForStore($store, $actor, $mutation, $variables);
        $errors = Arr::get($response, 'data.productSet.userErrors', []);
        if ($errors !== []) {
            throw new RuntimeException($this->errorMessage($errors));
        }
        $shopifyProduct = Arr::get($response, 'data.productSet.product');
        if (! is_array($shopifyProduct) || blank($shopifyProduct['id'] ?? null)) {
            throw new RuntimeException('Shopify 已响应，但没有返回已上架的商品。');
        }

        $rewriteResponse = $this->rewritePublishedDescription(
            $store,
            $actor,
            (string) $shopifyProduct['id'],
            (string) ($shopifyProduct['handle'] ?? $handle),
            $descriptionHtml,
            $allMedia,
            $videoUrlMap,
            (array) data_get($shopifyProduct, 'media.nodes', []),
        );

        return [
            'product' => $shopifyProduct,
            'variant' => Arr::get($shopifyProduct, 'variants.nodes.0'),
            'request' => $variables,
            'responses' => ['product_set' => $response, 'content_rewrite' => $rewriteResponse],
        ];
    }

    /**
     * @param  Collection<int,array<string,mixed>>  $mediaFiles
     * @param  array<string,string>  $videoUrlMap
     * @param  list<array<string,mixed>>  $initialNodes
     * @return array<string,mixed>
     */
    private function rewritePublishedDescription(
        AssistantDomainStore $store,
        AdminUser $actor,
        string $productId,
        string $handle,
        string $descriptionHtml,
        Collection $mediaFiles,
        array $videoUrlMap,
        array $initialNodes,
    ): array {
        $nodes = $initialNodes;
        $failedMediaIds = collect($nodes)
            ->filter(fn ($node): bool => is_array($node)
                && ($node['status'] ?? null) === 'FAILED'
                && filled($node['id'] ?? null))
            ->pluck('id')
            ->map(fn ($id): string => (string) $id)
            ->values()
            ->all();
        if ($failedMediaIds !== []) {
            $this->deleteFailedProductMedia($store, $actor, $productId, $failedMediaIds);
            $nodes = $this->productMedia($store, $actor, $productId);
        }
        for ($attempt = 0; $attempt < 6 && $this->hasProcessingImages($nodes); $attempt++) {
            usleep(250000);
            $nodes = $this->productMedia($store, $actor, $productId);
        }

        $filesByMarker = $mediaFiles->keyBy('alt');
        $urlMap = [];
        $restoredFiles = [];
        foreach ($nodes as $node) {
            if (! is_array($node) || blank($node['id'] ?? null)) {
                continue;
            }
            $marker = (string) ($node['alt'] ?? '');
            $source = $filesByMarker->get($marker);
            if (! is_array($source)) {
                continue;
            }
            if (($node['status'] ?? null) === 'READY') {
                $restoredFiles[] = [
                    'id' => (string) $node['id'],
                    'alt' => (string) ($source['_display_alt'] ?? ''),
                ];
            }
            $cdnUrl = (string) (data_get($node, 'image.url') ?: data_get($node, 'sources.0.url'));
            if ($cdnUrl !== '') {
                $urlMap[(string) $source['_source_url']] = $cdnUrl;
            }
        }

        $rewrittenHtml = $this->contentRewriter->rewrite(
            $descriptionHtml,
            $this->storefrontProductUrl($store, $handle),
            [...$urlMap, ...$videoUrlMap],
        );
        $mutation = <<<'GRAPHQL'
mutation RewriteAiProductContent($input: ProductSetInput!, $identifier: ProductSetIdentifiers) {
  productSet(input: $input, identifier: $identifier, synchronous: true) {
    product { id handle descriptionHtml }
    userErrors { field message }
  }
}
GRAPHQL;
        $response = $this->shopify->graphqlForStore($store, $actor, $mutation, [
            'identifier' => ['id' => $productId],
            'input' => ['descriptionHtml' => $rewrittenHtml],
        ]);
        $errors = Arr::get($response, 'data.productSet.userErrors', []);
        if ($errors !== []) {
            throw new RuntimeException('商品已创建，但店铺素材地址替换失败：'.$this->errorMessage($errors));
        }

        if ($restoredFiles !== []) {
            $this->restoreReadyMediaAltText($store, $actor, $restoredFiles);
        }

        return $response;
    }

    /** @param list<string> $mediaIds */
    private function deleteFailedProductMedia(
        AssistantDomainStore $store,
        AdminUser $actor,
        string $productId,
        array $mediaIds,
    ): void {
        $mutation = <<<'GRAPHQL'
mutation DeleteFailedAiProductMedia($productId: ID!, $mediaIds: [ID!]!) {
  productDeleteMedia(productId: $productId, mediaIds: $mediaIds) {
    deletedMediaIds
    mediaUserErrors { field message }
  }
}
GRAPHQL;

        // A FAILED media node cannot be displayed or recovered. Removing only
        // those nodes also clears Shopify's persistent "media upload failed"
        // warning when a previous publish attempt used a malformed source file.
        try {
            $this->shopify->graphqlForStore($store, $actor, $mutation, [
                'productId' => $productId,
                'mediaIds' => $mediaIds,
            ]);
        } catch (\Throwable) {
        }
    }

    /** @param list<array{id:string,alt:string}> $files */
    private function restoreReadyMediaAltText(
        AssistantDomainStore $store,
        AdminUser $actor,
        array $files,
    ): void {
        $mutation = <<<'GRAPHQL'
mutation RestoreAiProductMediaAltText($files: [FileUpdateInput!]!) {
  fileUpdate(files: $files) {
    files { id alt fileStatus }
    userErrors { field message }
  }
}
GRAPHQL;

        // Alt text restoration is best-effort and must never turn a successful
        // product publish into a failure. Only READY files are sent here.
        try {
            $this->shopify->graphqlForStore($store, $actor, $mutation, ['files' => $files]);
        } catch (\Throwable) {
        }
    }

    /** @return list<array<string,mixed>> */
    private function productMedia(AssistantDomainStore $store, AdminUser $actor, string $productId): array
    {
        $query = <<<'GRAPHQL'
query AiProductMediaForContentRewrite($id: ID!) {
  product(id: $id) {
    media(first: 100) {
      nodes {
        id
        alt
        mediaContentType
        status
        ... on MediaImage { image { url } }
        ... on Video { sources { url mimeType format } }
      }
    }
  }
}
GRAPHQL;

        return (array) data_get(
            $this->shopify->graphqlForStore($store, $actor, $query, ['id' => $productId]),
            'data.product.media.nodes',
            [],
        );
    }

    /** @param list<array<string,mixed>> $nodes */
    private function hasProcessingImages(array $nodes): bool
    {
        return collect($nodes)->contains(fn ($node): bool => is_array($node)
            && ($node['mediaContentType'] ?? null) === 'IMAGE'
            && blank(data_get($node, 'image.url'))
            && ($node['status'] ?? null) !== 'FAILED');
    }

    private function storefrontProductUrl(AssistantDomainStore $store, string $handle): string
    {
        $domainValue = trim((string) $store->domain);
        if ($domainValue === '') {
            $domainValue = trim((string) $store->shopifyConnection()->value('shop_domain'));
        }
        $domain = (string) parse_url(
            preg_match('~^https?://~i', $domainValue) ? $domainValue : 'https://'.$domainValue,
            PHP_URL_HOST,
        );
        if ($domain === '') {
            throw new RuntimeException('目标店铺没有可用的访问域名，无法替换商品详情链接。');
        }

        return 'https://'.$domain.'/products/'.rawurlencode($handle);
    }

    /**
     * Shopify validates an imported image's real binary format against the
     * filename extension. CSV sources frequently use misleading extensions,
     * so route them through our signed proxy with a format-correct filename.
     *
     * @param  Collection<int,mixed>  $sourceUrls
     * @return array<string,string>
     */
    private function shopifyImageProxyUrls(Collection $sourceUrls): array
    {
        $sources = $sourceUrls
            ->map(fn ($url): string => trim((string) $url))
            ->filter(fn (string $url): bool => filter_var($url, FILTER_VALIDATE_URL) !== false
                && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true))
            ->unique()
            ->values();
        $contentTypes = $sources->mapWithKeys(function (string $sourceUrl): array {
            $cached = Cache::get('shopify-image-content-type:'.sha1($sourceUrl));

            return is_string($cached) && $cached !== '' ? [$sourceUrl => $cached] : [];
        })->all();
        $unresolvedSources = $sources->reject(fn (string $sourceUrl): bool => isset($contentTypes[$sourceUrl]));

        foreach ($unresolvedSources->chunk(10) as $chunk) {
            try {
                $responses = Http::pool(function ($pool) use ($chunk): array {
                    $requests = [];
                    foreach ($chunk as $sourceUrl) {
                        $requests[] = $pool->as(sha1($sourceUrl))
                            ->connectTimeout(3)
                            ->timeout(8)
                            ->head($sourceUrl);
                    }

                    return $requests;
                });
                foreach ($chunk as $sourceUrl) {
                    $response = $responses[sha1($sourceUrl)] ?? null;
                    if ($response instanceof \Illuminate\Http\Client\Response && $response->successful()) {
                        $contentTypes[$sourceUrl] = (string) $response->header('Content-Type');
                        Cache::put(
                            'shopify-image-content-type:'.sha1($sourceUrl),
                            $contentTypes[$sourceUrl],
                            now()->addDay(),
                        );
                    }
                }
            } catch (\Throwable) {
                // The proxy performs a definitive binary MIME check when Shopify
                // downloads the file, so an upstream HEAD failure is harmless.
            }
        }

        return $sources->mapWithKeys(function (string $sourceUrl) use ($contentTypes): array {
            $extension = $this->imageExtension(
                (string) ($contentTypes[$sourceUrl] ?? ''),
                (string) pathinfo((string) parse_url($sourceUrl, PHP_URL_PATH), PATHINFO_EXTENSION),
            );
            $filename = 'ai-product-'.sha1($sourceUrl).'.'.$extension;

            return [$sourceUrl => URL::temporarySignedRoute(
                'operation.ai-product-library.shopify-remote-image',
                now()->addHours(6),
                ['filename' => $filename, 'source' => $sourceUrl],
            )];
        })->all();
    }

    private function imageExtension(string $contentType, string $fallback = ''): string
    {
        $mime = strtolower(trim((string) strtok($contentType, ';')));
        $fromMime = match ($mime) {
            'image/jpeg', 'image/jpg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'image/avif' => 'avif',
            default => null,
        };
        if ($fromMime !== null) {
            return $fromMime;
        }

        $fallback = strtolower(preg_replace('/[^a-z0-9]+/i', '', $fallback) ?: '');

        return in_array($fallback, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true)
            ? ($fallback === 'jpeg' ? 'jpg' : $fallback)
            : 'jpg';
    }

    private function copyRemoteVideoToShopifyFiles(
        AssistantDomainStore $store,
        AdminUser $actor,
        string $sourceUrl,
        string $title,
    ): string {
        $parts = parse_url($sourceUrl);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true) || blank($parts['host'] ?? null)) {
            throw new RuntimeException('CSV 商品详情中的视频地址不是有效的 HTTP/HTTPS 地址。');
        }

        $extension = preg_replace(
            '/[^a-z0-9]+/i',
            '',
            pathinfo((string) ($parts['path'] ?? ''), PATHINFO_EXTENSION),
        ) ?: 'mp4';
        $filename = 'ai-product-'.Str::uuid().'.'.$extension;
        $mutation = <<<'GRAPHQL'
mutation CopyAiProductVideoToFiles($files: [FileCreateInput!]!) {
  fileCreate(files: $files) {
    files {
      id
      fileStatus
      fileErrors { message }
      ... on GenericFile { url }
    }
    userErrors { field message }
  }
}
GRAPHQL;
        $response = $this->shopify->graphqlForStore($store, $actor, $mutation, ['files' => [[
            'alt' => Str::limit($title, 512, ''),
            'contentType' => 'FILE',
            'filename' => $filename,
            'originalSource' => $sourceUrl,
        ]]]);
        $errors = Arr::get($response, 'data.fileCreate.userErrors', []);
        if ($errors !== []) {
            throw new RuntimeException('商品视频复制到 Shopify 文件失败：'.$this->errorMessage($errors));
        }
        $file = Arr::get($response, 'data.fileCreate.files.0');
        if (! is_array($file) || blank($file['id'] ?? null)) {
            throw new RuntimeException('Shopify 未返回已复制的视频文件。');
        }

        for ($attempt = 0; $attempt < 12; $attempt++) {
            $url = (string) ($file['url'] ?? '');
            if ($url !== '') {
                return $url;
            }
            if (($file['fileStatus'] ?? null) === 'FAILED') {
                $fileErrors = collect($file['fileErrors'] ?? [])->pluck('message')->filter()->implode('；');
                throw new RuntimeException('Shopify 处理商品视频文件失败'.($fileErrors !== '' ? '：'.$fileErrors : '。'));
            }

            usleep(500000);
            $file = $this->genericFile($store, $actor, (string) $file['id']);
        }

        throw new RuntimeException('商品视频已提交到 Shopify 文件，但等待处理超时，请稍后重新上架。');
    }

    /** @return array<string,mixed> */
    private function genericFile(AssistantDomainStore $store, AdminUser $actor, string $fileId): array
    {
        $query = <<<'GRAPHQL'
query AiProductGenericVideoFile($id: ID!) {
  node(id: $id) {
    ... on GenericFile {
      id
      fileStatus
      fileErrors { message }
      url
    }
  }
}
GRAPHQL;

        return (array) data_get(
            $this->shopify->graphqlForStore($store, $actor, $query, ['id' => $fileId]),
            'data.node',
            [],
        );
    }

    private function primaryLocationId(AssistantDomainStore $store, AdminUser $actor): ?string
    {
        try {
            $response = $this->shopify->graphqlForStore(
                $store,
                $actor,
                'query AiProductPrimaryLocation { locations(first: 10) { nodes { id isActive } } }',
            );

            $location = collect(Arr::get($response, 'data.locations.nodes', []))
                ->first(fn ($candidate): bool => is_array($candidate) && (bool) ($candidate['isActive'] ?? false));

            return is_array($location) && filled($location['id'] ?? null) ? (string) $location['id'] : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function uniqueProductHandle(AikaipinProduct $product, string $importedHandle, string $title, ?int $productPageId = null): string
    {
        $base = Str::slug(trim($importedHandle)) ?: Str::slug($title) ?: 'ai-product';
        $suffix = '-ai-'.$product->getKey().($productPageId ? '-page-'.$productPageId : '');

        return Str::limit($base, 255 - strlen($suffix), '').$suffix;
    }

    /** @return array<string, mixed>|null */
    private function findExistingProduct(
        AikaipinProduct $product,
        AssistantDomainStore $store,
        AdminUser $actor,
        string $title,
        bool $requireSameTitle = true,
        ?string $pageTag = null,
    ): ?array {
        $productCode = trim((string) $product->product_code);
        $identityTag = trim((string) ($pageTag ?: $productCode));
        if ($identityTag === '') {
            return null;
        }

        $query = <<<'GRAPHQL'
query FindAiProductForRetry($search: String!) {
  products(first: 10, query: $search, sortKey: CREATED_AT, reverse: true) {
    nodes {
      id
      title
      handle
      tags
      variants(first: 100) { nodes { id sku price } }
    }
  }
}
GRAPHQL;
        $escapedCode = str_replace(['\\', '"'], ['\\\\', '\\"'], $identityTag);
        $response = $this->shopify->graphqlForStore($store, $actor, $query, [
            'search' => 'tag:"'.$escapedCode.'"',
        ]);

        return collect(Arr::get($response, 'data.products.nodes', []))
            ->first(static fn (mixed $candidate): bool => is_array($candidate)
                && (! $requireSameTitle || (string) ($candidate['title'] ?? '') === $title)
                && in_array($identityTag, (array) ($candidate['tags'] ?? []), true));
    }

    private function errorMessage(array $errors): string
    {
        return collect($errors)->pluck('message')->filter()->implode('；') ?: 'Shopify 返回未知错误。';
    }

    /** @return Collection<int, string> */
    private function grantedScopes(AssistantDomainStore $store, AdminUser $actor): Collection
    {
        $response = $this->shopify->graphqlForStore(
            $store,
            $actor,
            'query AiProductPublishScopes { currentAppInstallation { accessScopes { handle } } }',
        );

        return collect(Arr::get($response, 'data.currentAppInstallation.accessScopes', []))
            ->pluck('handle')
            ->filter()
            ->values();
    }

    /** @param list<string> $scopes */
    private function expireAccessToken(AssistantDomainStore $store, array $scopes): void
    {
        $store->shopifyConnection()->update([
            'access_token' => null,
            'granted_scopes' => implode(',', $scopes),
            'status' => 'failed',
            'token_expires_at' => now(),
        ]);
    }
}
