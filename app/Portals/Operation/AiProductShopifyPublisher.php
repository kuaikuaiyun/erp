<?php

namespace App\Portals\Operation;

use App\Models\AdminUser;
use App\Models\AikaipinProduct;
use App\Models\AikaipinProductPage;
use App\Models\AssistantDomainStore;
use App\Portals\Logistics\ShopifyOrderSyncService;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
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

        $localImages = collect($product->imageFiles())
            ->take(10)
            ->map(function (array $file, int $index) use ($product): ?array {
                $disk = (string) ($file['disk'] ?? 'local');
                $path = (string) ($file['path'] ?? '');
                if ($path === '' || ! Storage::disk($disk)->exists($path)) {
                    return null;
                }

                return [
                    'source' => 'local:'.$product->getKey().':'.$index,
                    'filename' => 'ai-product-'.$product->getKey().'-'.$index.'.jpg',
                    'body' => $this->normalizeImageToJpeg(Storage::disk($disk)->get($path)),
                ];
            })
            ->filter()
            ->values()
            ->all();
        $stagedLocalImages = $this->uploadPreparedImagesToShopify($store, $actor, $localImages);
        $media = collect($stagedLocalImages)
            ->map(fn (string $stagedUrl): array => [
                'mediaContentType' => 'IMAGE',
                'originalSource' => $stagedUrl,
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
        $descriptionImages = collect($embeddedMedia['images'])
            ->map(fn (string $url): array => [
                'originalSource' => $url,
                'alt' => $title,
                'contentType' => 'IMAGE',
            ])
            ->unique('originalSource')
            ->take(50)
            ->values();
        $galleryImages = collect($data['images'] ?? [])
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
            ->unique('originalSource')
            // Reserve media slots for all images used by the HTML description.
            ->take(max(0, 50 - $descriptionImages->count()))
            ->values();
        $allImages = $galleryImages
            ->concat($descriptionImages)
            ->unique('originalSource')
            ->values();

        $imageProxyUrls = $this->stageShopifyImages($store, $actor, $allImages->pluck('originalSource'));

        $videoUrlMap = collect($embeddedMedia['videos'])
            ->mapWithKeys(fn (string $url): array => [
                $url => $this->copyRemoteVideoToShopifyFiles($store, $actor, $url, $title),
            ])
            ->all();
        $scriptUrlMap = $this->copyDescriptionScriptsToShopifyFiles(
            $store,
            $actor,
            $this->contentRewriter->scriptSources($descriptionHtml),
            $title,
        );
        $allMedia = $allImages
            ->filter(fn (array $file): bool => isset($imageProxyUrls[(string) $file['originalSource']]))
            ->values()
            ->map(function (array $file) use ($imageProxyUrls): array {
            $sourceUrl = (string) $file['originalSource'];
            $displayAlt = (string) ($file['alt'] ?? '');
            $file['originalSource'] = $imageProxyUrls[$sourceUrl];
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
            if (filled($variant['image_url'] ?? null)
                && isset($imageProxyUrls[trim((string) $variant['image_url'])])) {
                $variantImageUrl = trim((string) $variant['image_url']);
                $input['file'] = [
                    'originalSource' => $imageProxyUrls[$variantImageUrl],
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
            $scriptUrlMap,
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
     * @param  array<string,string>  $scriptUrlMap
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
        array $scriptUrlMap,
    ): array {
        // Always query the product again after productSet. The mutation only
        // returns its first media page and can omit newly appended files on an
        // existing product that has been published multiple times.
        $nodes = $this->productMedia($store, $actor, $productId);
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
        // A description can contain dozens of images. Shopify may need well
        // over 30 seconds to finalize the last staged image even though the
        // productSet mutation has already completed. Wait up to two minutes so
        // a slow final image does not leave the description on the source shop.
        // Wait until the current shop's final CDN URLs are all queryable before
        // rewriting the description.
        for ($attempt = 0; $attempt < 240 && (
            $this->hasProcessingImages($nodes)
            || $this->hasUnresolvedDescriptionImages($nodes, $mediaFiles)
        ); $attempt++) {
            usleep(500000);
            $nodes = $this->productMedia($store, $actor, $productId);
        }

        // Media processing is asynchronous even when productSet itself is
        // synchronous. Remove any file that eventually fails so Shopify does
        // not leave a permanent "media upload failed" warning on the product.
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
                $source = $this->descriptionImageSourceFromCdnUrl($mediaFiles, (string) data_get($node, 'image.url'));
            }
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
            [...$urlMap, ...$videoUrlMap, ...$scriptUrlMap],
        );
        $originalMedia = $this->contentRewriter->mediaSources($descriptionHtml);
        $rewrittenMedia = $this->contentRewriter->mediaSources($rewrittenHtml);
        $remainingSourceUrls = array_values(array_intersect(
            [...$originalMedia['images'], ...$originalMedia['videos']],
            [...$rewrittenMedia['images'], ...$rewrittenMedia['videos']],
        ));
        if ($remainingSourceUrls !== []) {
            throw new RuntimeException(
                '商品已创建，但描述媒体未能全部复制到当前店铺：'.Str::limit($remainingSourceUrls[0], 180),
            );
        }
        $remainingScriptUrls = array_values(array_intersect(
            $this->contentRewriter->scriptSources($descriptionHtml),
            $this->contentRewriter->scriptSources($rewrittenHtml),
        ));
        if ($remainingScriptUrls !== []) {
            throw new RuntimeException(
                '商品已创建，但描述加载器未能复制到当前店铺：'.Str::limit($remainingScriptUrls[0], 180),
            );
        }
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
query AiProductMediaForContentRewrite($id: ID!, $after: String) {
  product(id: $id) {
    media(first: 100, after: $after) {
      nodes {
        id
        alt
        mediaContentType
        status
        ... on MediaImage { image { url } }
        ... on Video { sources { url mimeType format } }
      }
      pageInfo { hasNextPage endCursor }
    }
  }
}
GRAPHQL;
        $nodes = [];
        $after = null;
        for ($page = 0; $page < 10; $page++) {
            $response = $this->shopify->graphqlForStore($store, $actor, $query, [
                'id' => $productId,
                'after' => $after,
            ]);
            $connection = (array) data_get($response, 'data.product.media', []);
            $nodes = [...$nodes, ...(array) ($connection['nodes'] ?? [])];
            $pageInfo = (array) ($connection['pageInfo'] ?? []);
            if (! ($pageInfo['hasNextPage'] ?? false) || blank($pageInfo['endCursor'] ?? null)) {
                break;
            }
            $after = (string) $pageInfo['endCursor'];
        }

        return $nodes;
    }

    /** @param list<array<string,mixed>> $nodes */
    private function hasProcessingImages(array $nodes): bool
    {
        return collect($nodes)->contains(fn ($node): bool => is_array($node)
            && ($node['mediaContentType'] ?? null) === 'IMAGE'
            && blank(data_get($node, 'image.url'))
            && ($node['status'] ?? null) !== 'FAILED');
    }

    /**
     * Shopify can briefly return a complete product without returning the newly
     * attached media nodes. Wait for every staged description image to become
     * queryable instead of treating that eventual-consistency window as a
     * permanent copy failure.
     *
     * @param  list<array<string,mixed>>  $nodes
     * @param  Collection<int,array<string,mixed>>  $mediaFiles
     */
    private function hasUnresolvedDescriptionImages(array $nodes, Collection $mediaFiles): bool
    {
        $resolvedSources = collect($nodes)
            ->filter(fn ($node): bool => is_array($node)
                && ($node['status'] ?? null) === 'READY'
                && filled(data_get($node, 'image.url')))
            ->map(function (array $node) use ($mediaFiles): ?string {
                $marker = (string) ($node['alt'] ?? '');
                $source = $mediaFiles->first(
                    fn (array $file): bool => (string) ($file['alt'] ?? '') === $marker,
                );
                if (! is_array($source)) {
                    $source = $this->descriptionImageSourceFromCdnUrl(
                        $mediaFiles,
                        (string) data_get($node, 'image.url'),
                    );
                }

                return is_array($source) ? (string) ($source['_source_url'] ?? '') : null;
            })
            ->filter()
            ->unique()
            ->all();

        return $mediaFiles
            ->pluck('_source_url')
            ->filter()
            ->unique()
            ->diff($resolvedSources)
            ->isNotEmpty();
    }

    /**
     * Shopify normally preserves the temporary marker in `alt`, but some
     * existing products lose that value while media is being reconciled. The
     * staged filename contains a deterministic SHA-1 of the source URL, so the
     * final CDN filename gives us a safe secondary match without relying on
     * media order.
     *
     * @param  Collection<int,array<string,mixed>>  $mediaFiles
     * @return array<string,mixed>|null
     */
    private function descriptionImageSourceFromCdnUrl(Collection $mediaFiles, string $cdnUrl): ?array
    {
        if ($cdnUrl === '') {
            return null;
        }

        return $mediaFiles->first(function (array $file) use ($cdnUrl): bool {
            $sourceUrl = (string) ($file['_source_url'] ?? '');

            return $sourceUrl !== '' && str_contains($cdnUrl, sha1($sourceUrl));
        });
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
     * Download and normalize source images on our server, then upload their
     * bytes directly to Shopify's staged storage. Shopify therefore never has
     * to fetch a signed ERP URL, which avoids WAF, redirect, signature and
     * asynchronous source-expiry failures.
     *
     * @param  Collection<int,mixed>  $sourceUrls
     * @return array<string,string>
     */
    private function stageShopifyImages(
        AssistantDomainStore $store,
        AdminUser $actor,
        Collection $sourceUrls,
    ): array {
        $sources = $sourceUrls
            ->map(fn ($url): string => trim((string) $url))
            ->filter(fn (string $url): bool => filter_var($url, FILTER_VALIDATE_URL) !== false
                && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true))
            ->unique()
            ->values();

        $stagedUrls = [];
        $downloadErrors = [];
        // A single transient CDN timeout must not silently remove one image
        // from a large description. Retry only the missing sources in another
        // round, while preserving images already uploaded successfully.
        for ($round = 0; $round < 3; $round++) {
            $pendingSources = $sources
                ->reject(fn (string $sourceUrl): bool => isset($stagedUrls[$sourceUrl]))
                ->values();
            if ($pendingSources->isEmpty()) {
                break;
            }
            if ($round > 0) {
                usleep($round * 500000);
            }

            foreach ($pendingSources->chunk(10) as $sourceChunk) {
                $images = [];
                foreach ($sourceChunk as $sourceUrl) {
                    try {
                        $images[] = [
                            'source' => $sourceUrl,
                            'filename' => 'ai-product-'.sha1($sourceUrl).'.jpg',
                            'body' => $this->downloadShopifyImage($sourceUrl),
                        ];
                        unset($downloadErrors[$sourceUrl]);
                    } catch (\Throwable $exception) {
                        report($exception);
                        $downloadErrors[$sourceUrl] = $exception->getMessage();
                    }
                }
                if ($images === []) {
                    continue;
                }

                $stagedUrls = [
                    ...$stagedUrls,
                    ...$this->uploadPreparedImagesToShopify($store, $actor, $images),
                ];
            }
        }

        $missingSources = $sources
            ->reject(fn (string $sourceUrl): bool => isset($stagedUrls[$sourceUrl]))
            ->values();
        if ($missingSources->isNotEmpty()) {
            $firstMissing = (string) $missingSources->first();
            throw new RuntimeException(
                '商品描述中有 '.count($missingSources).' 张图片在多次重试后仍无法读取，未创建不完整商品。首张：'.
                Str::limit($firstMissing, 180).
                (isset($downloadErrors[$firstMissing]) ? '；原因：'.Str::limit($downloadErrors[$firstMissing], 180) : ''),
            );
        }

        return $stagedUrls;
    }

    /**
     * @param  list<array{source:string,filename:string,body:string}>  $images
     * @return array<string,string>
     */
    private function uploadPreparedImagesToShopify(
        AssistantDomainStore $store,
        AdminUser $actor,
        array $images,
    ): array {
        if ($images === []) {
            return [];
        }

        $mutation = <<<'GRAPHQL'
mutation StageAiProductImages($input: [StagedUploadInput!]!) {
  stagedUploadsCreate(input: $input) {
    stagedTargets {
      url
      resourceUrl
      parameters { name value }
    }
    userErrors { field message }
  }
}
GRAPHQL;
        $response = $this->shopify->graphqlForStore($store, $actor, $mutation, [
            'input' => collect($images)->map(fn (array $image): array => [
                'filename' => $image['filename'],
                'mimeType' => 'image/jpeg',
                'httpMethod' => 'POST',
                'resource' => 'PRODUCT_IMAGE',
            ])->all(),
        ]);
        $errors = Arr::get($response, 'data.stagedUploadsCreate.userErrors', []);
        if ($errors !== []) {
            throw new RuntimeException('Shopify 图片临时上传地址创建失败：'.$this->errorMessage($errors));
        }
        $targets = collect(Arr::get($response, 'data.stagedUploadsCreate.stagedTargets', []))->values();
        if ($targets->count() !== count($images)) {
            throw new RuntimeException('Shopify 返回的图片临时上传地址数量不完整，请稍后重试。');
        }

        $stagedUrls = [];
        foreach ($images as $index => $image) {
            $target = (array) $targets->get($index);
            $uploadUrl = (string) ($target['url'] ?? '');
            $resourceUrl = (string) ($target['resourceUrl'] ?? '');
            if ($uploadUrl === '' || $resourceUrl === '') {
                throw new RuntimeException('Shopify 返回了无效的图片临时上传地址。');
            }
            $parameters = collect($target['parameters'] ?? [])
                ->filter(fn ($parameter): bool => is_array($parameter) && filled($parameter['name'] ?? null))
                ->mapWithKeys(fn (array $parameter): array => [
                    (string) $parameter['name'] => (string) ($parameter['value'] ?? ''),
                ])->all();
            $upload = Http::connectTimeout(10)
                ->timeout(120)
                ->retry(2, 300)
                ->attach('file', $image['body'], $image['filename'], ['Content-Type' => 'image/jpeg'])
                ->post($uploadUrl, $parameters);
            if (! $upload->successful()) {
                throw new RuntimeException(
                    '图片上传到 Shopify 临时存储失败（HTTP '.$upload->status().'）：'.Str::limit($upload->body(), 300),
                );
            }
            $stagedUrls[$image['source']] = $resourceUrl;
        }

        return $stagedUrls;
    }

    private function downloadShopifyImage(string $sourceUrl): string
    {
        $sourceUrl = html_entity_decode(trim($sourceUrl), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $candidates = collect([
            $sourceUrl,
            $this->shopifyCdnUrlWithoutVersion($sourceUrl),
        ])->filter()->unique()->values();
        $lastException = null;

        // Some production hosts intermittently negotiate an unusable HTTP/2
        // connection to Shopify's CDN. Prefer IPv4 + HTTP/1.1 and retry the
        // canonical URL without the cache-version query before treating a
        // perfectly valid source image as missing.
        $curlOptions = [];
        if (defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')) {
            $curlOptions[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
        }
        if (defined('CURLOPT_HTTP_VERSION') && defined('CURL_HTTP_VERSION_1_1')) {
            $curlOptions[CURLOPT_HTTP_VERSION] = CURL_HTTP_VERSION_1_1;
        }

        foreach ($candidates as $candidate) {
            for ($attempt = 0; $attempt < 3; $attempt++) {
                try {
                    $options = [
                        'allow_redirects' => ['max' => 5, 'strict' => true, 'referer' => true],
                    ];
                    if ($curlOptions !== []) {
                        $options['curl'] = $curlOptions;
                    }
                    $response = Http::withHeaders([
                        // Prefer formats that GD can decode consistently on
                        // every server. Shopify CDN otherwise may negotiate
                        // AVIF/WebP even when the source filename is .jpg.
                        'Accept' => 'image/jpeg,image/png,image/gif;q=0.9,*/*;q=0.5',
                        'Accept-Encoding' => 'identity',
                        'Referer' => 'https://cdn.shopify.com/',
                        'User-Agent' => 'Mozilla/5.0 (compatible; ERP-Shopify-Media/1.0)',
                    ])->withOptions($options)
                        ->connectTimeout(15)
                        ->timeout(90)
                        ->get($candidate);
                    if (! $response->successful()) {
                        throw new RuntimeException('HTTP '.$response->status());
                    }

                    $body = $response->body();
                    if ($body === '' || strlen($body) > 30 * 1024 * 1024) {
                        throw new RuntimeException('源图片为空或超过 30MB');
                    }

                    return $this->normalizeImageToJpeg($body);
                } catch (\Throwable $exception) {
                    $lastException = $exception;
                    if ($attempt < 2) {
                        usleep(($attempt + 1) * 500000);
                    }
                }
            }
        }

        // Keep the default transport as a final fallback. This also covers
        // environments where cURL-specific options are unavailable.
        try {
            return $this->downloadShopifyImageLegacy($sourceUrl);
        } catch (\Throwable $exception) {
            $lastException = $exception;
        }

        throw new RuntimeException(
            '源图片下载失败'.($lastException ? '：'.$lastException->getMessage() : ''),
            previous: $lastException,
        );
    }

    private function shopifyCdnUrlWithoutVersion(string $sourceUrl): ?string
    {
        $parts = parse_url($sourceUrl);
        if (! is_array($parts)
            || strtolower((string) ($parts['host'] ?? '')) !== 'cdn.shopify.com'
            || ! str_starts_with((string) ($parts['path'] ?? ''), '/s/files/')) {
            return null;
        }

        return 'https://cdn.shopify.com'.(string) $parts['path'];
    }

    private function downloadShopifyImageLegacy(string $sourceUrl): string
    {
        $response = Http::withHeaders([
            'Accept' => 'image/avif,image/webp,image/apng,image/*,*/*;q=0.8',
            'User-Agent' => 'Mozilla/5.0 (compatible; ERP-Shopify-Media/1.0)',
        ])->connectTimeout(8)->timeout(60)->retry(2, 300)->get($sourceUrl);
        if (! $response->successful()) {
            throw new RuntimeException('源图片下载失败（HTTP '.$response->status().'）');
        }

        $body = $response->body();
        if ($body === '' || strlen($body) > 30 * 1024 * 1024) {
            throw new RuntimeException('源图片为空或超过 30MB');
        }

        return $this->normalizeImageToJpeg($body);
    }

    private function normalizeImageToJpeg(string $body): string
    {
        $mime = strtolower((string) ((new \finfo(FILEINFO_MIME_TYPE))->buffer($body) ?: ''));
        if (! in_array($mime, ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp', 'image/avif'], true)) {
            throw new RuntimeException('源文件不是支持的图片格式（'.$mime.'）');
        }
        $imageInfo = @getimagesizefromstring($body);
        $width = (int) ($imageInfo[0] ?? 0);
        $height = (int) ($imageInfo[1] ?? 0);
        if (! is_array($imageInfo) || $width < 1 || $height < 1 || ($width * $height) > 40_000_000) {
            throw new RuntimeException('源图片无法解码或尺寸超过限制');
        }
        if (in_array($mime, ['image/jpeg', 'image/jpg'], true)) {
            return $body;
        }

        $sourceImage = @imagecreatefromstring($body);
        if (! $sourceImage instanceof \GdImage) {
            throw new RuntimeException('服务器无法解码该图片格式');
        }
        $canvas = imagecreatetruecolor($width, $height);
        if (! $canvas instanceof \GdImage) {
            imagedestroy($sourceImage);
            throw new RuntimeException('服务器无法创建图片画布');
        }
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagealphablending($canvas, true);
        imagecopy($canvas, $sourceImage, 0, 0, 0, 0, $width, $height);
        ob_start();
        $written = imagejpeg($canvas, null, 92);
        $jpeg = (string) ob_get_clean();
        imagedestroy($canvas);
        imagedestroy($sourceImage);
        if (! $written || $jpeg === '') {
            throw new RuntimeException('服务器无法把源图片转换为 JPEG');
        }

        return $jpeg;
    }

    /**
     * Shopify downloads media asynchronously and must receive a URL that does
     * not change scheme before signature validation. Sign only the relative
     * path, then expose it on the current portal's HTTPS origin.
     *
     * @param  array<string,mixed>  $parameters
     */
    private function temporarySecureSignedRoute(string $name, \DateTimeInterface $expiration, array $parameters): string
    {
        $relativeUrl = URL::temporarySignedRoute($name, $expiration, $parameters, absolute: false);
        $configuredHost = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        $host = app()->bound('request') ? request()->getHost() : $configuredHost;
        if ($host === '') {
            throw new RuntimeException('无法生成 Shopify 媒体访问地址：应用域名未配置。');
        }

        return 'https://'.$host.'/'.ltrim($relativeUrl, '/');
    }

    /**
     * Copy external description loaders and every Shopify CDN dependency they
     * reference into the target shop. Rewriting only the `/s/files/1/.../`
     * account segment is unsafe because the file does not exist in that shop;
     * each byte payload must be uploaded before its URL can be replaced.
     *
     * @param  list<string>  $scriptUrls
     * @return array<string,string>
     */
    private function copyDescriptionScriptsToShopifyFiles(
        AssistantDomainStore $store,
        AdminUser $actor,
        array $scriptUrls,
        string $title,
    ): array {
        if ($scriptUrls === []) {
            return [];
        }

        if (! $this->grantedScopes($store, $actor)->contains('write_files')) {
            throw new RuntimeException(
                '商品描述包含外部详情加载器，复制到当前店铺需要 Shopify 应用的 write_files 权限。请更新该店铺的应用授权后重试。',
            );
        }

        $scriptMap = [];
        $assetMap = [];
        foreach (array_values(array_unique($scriptUrls)) as $scriptUrl) {
            $scriptBody = $this->downloadRemoteAsset($scriptUrl, 15 * 1024 * 1024);
            $assetUrls = $this->shopifyCdnUrlsFromText($scriptBody);
            foreach ($assetUrls as $assetUrl) {
                if (! isset($assetMap[$assetUrl])) {
                    $assetMap[$assetUrl] = $this->copyRemoteAssetToShopifyFiles(
                        $store,
                        $actor,
                        $assetUrl,
                        $title,
                    );
                }
            }

            $rewrittenScript = $this->replaceMappedAssetUrls($scriptBody, $assetMap);
            $scriptFilename = 'ai-product-loader-'.sha1($rewrittenScript).'.js';
            $scriptMap[$scriptUrl] = $this->copyBytesToShopifyFiles(
                $store,
                $actor,
                $scriptFilename,
                'application/javascript',
                $rewrittenScript,
                Str::limit($title.' - detail loader', 512, ''),
            );
        }

        return $scriptMap;
    }

    private function copyRemoteAssetToShopifyFiles(
        AssistantDomainStore $store,
        AdminUser $actor,
        string $sourceUrl,
        string $title,
    ): string {
        $path = (string) parse_url($sourceUrl, PHP_URL_PATH);
        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        $extension = preg_replace('/[^a-z0-9]+/', '', $extension) ?: 'bin';
        $filename = 'ai-product-asset-'.sha1($sourceUrl).'.'.$extension;

        return $this->copyBytesToShopifyFiles(
            $store,
            $actor,
            $filename,
            $this->assetMimeType($extension),
            $this->downloadRemoteAsset($sourceUrl, 100 * 1024 * 1024),
            Str::limit($title.' - description asset', 512, ''),
        );
    }

    private function copyBytesToShopifyFiles(
        AssistantDomainStore $store,
        AdminUser $actor,
        string $filename,
        string $mimeType,
        string $body,
        string $alt,
    ): string {
        $existingUrl = $this->existingGenericFileUrl($store, $actor, $filename);
        if ($existingUrl !== null) {
            return $existingUrl;
        }

        $stagedSource = $this->stageShopifyFile($store, $actor, $filename, $mimeType, $body);
        $mutation = <<<'GRAPHQL'
mutation CopyAiProductDescriptionAsset($files: [FileCreateInput!]!) {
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
            'alt' => $alt,
            'contentType' => 'FILE',
            'originalSource' => $stagedSource,
        ]]]);
        $errors = Arr::get($response, 'data.fileCreate.userErrors', []);
        if ($errors !== []) {
            throw new RuntimeException('描述资源复制到 Shopify 文件库失败：'.$this->errorMessage($errors));
        }
        $file = Arr::get($response, 'data.fileCreate.files.0');
        if (! is_array($file) || blank($file['id'] ?? null)) {
            throw new RuntimeException('Shopify 未返回已复制的描述资源文件。');
        }

        for ($attempt = 0; $attempt < 60; $attempt++) {
            $url = (string) ($file['url'] ?? '');
            if ($url !== '') {
                return $url;
            }
            if (($file['fileStatus'] ?? null) === 'FAILED') {
                $fileErrors = collect($file['fileErrors'] ?? [])->pluck('message')->filter()->implode('；');
                throw new RuntimeException('Shopify 处理描述资源失败'.($fileErrors !== '' ? '：'.$fileErrors : '。'));
            }

            usleep(500000);
            $file = $this->genericFile($store, $actor, (string) $file['id']);
        }

        throw new RuntimeException('描述资源已提交到 Shopify 文件库，但等待处理超时，请稍后重试。');
    }

    private function existingGenericFileUrl(
        AssistantDomainStore $store,
        AdminUser $actor,
        string $filename,
    ): ?string {
        $query = <<<'GRAPHQL'
query ExistingAiProductDescriptionAsset($query: String!) {
  files(first: 20, query: $query) {
    nodes {
      id
      fileStatus
      ... on GenericFile { url }
    }
  }
}
GRAPHQL;
        try {
            $response = $this->shopify->graphqlForStore($store, $actor, $query, [
                'query' => 'filename:"'.str_replace('"', '\\"', $filename).'"',
            ]);
        } catch (\Throwable) {
            return null;
        }

        $files = collect(Arr::get($response, 'data.files.nodes', []))
            ->filter(fn ($file): bool => is_array($file));
        $readyUrl = $files
            ->first(fn (array $file): bool => ($file['fileStatus'] ?? null) === 'READY' && filled($file['url'] ?? null));
        if (is_array($readyUrl)) {
            return (string) $readyUrl['url'];
        }

        $processing = $files->first(fn (array $file): bool => filled($file['id'] ?? null)
            && ($file['fileStatus'] ?? null) !== 'FAILED');
        if (! is_array($processing)) {
            return null;
        }
        for ($attempt = 0; $attempt < 20; $attempt++) {
            usleep(500000);
            $processing = $this->genericFile($store, $actor, (string) $processing['id']);
            if (filled($processing['url'] ?? null)) {
                return (string) $processing['url'];
            }
            if (($processing['fileStatus'] ?? null) === 'FAILED') {
                return null;
            }
        }

        return null;
    }

    /** @return list<string> */
    private function shopifyCdnUrlsFromText(string $value): array
    {
        $decoded = str_replace('\\/', '/', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        preg_match_all('~https?://cdn\.shopify\.com/s/files/[^\s<>"\'\\\\]+~i', $decoded, $matches);

        return collect($matches[0] ?? [])
            ->map(fn (string $url): string => rtrim($url, "),;]}"))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /** @param array<string,string> $urlMap */
    private function replaceMappedAssetUrls(string $value, array $urlMap): string
    {
        foreach ($urlMap as $source => $target) {
            $value = str_replace([$source, str_replace('/', '\\/', $source)], $target, $value);
        }

        return $value;
    }

    private function downloadRemoteAsset(string $sourceUrl, int $maximumBytes): string
    {
        $response = Http::withHeaders([
            'Accept' => '*/*',
            'User-Agent' => 'Mozilla/5.0 (compatible; ERP-Shopify-Asset-Migration/1.0)',
        ])->connectTimeout(10)->timeout(240)->retry(2, 500)->get($sourceUrl);
        if (! $response->successful()) {
            throw new RuntimeException('描述资源下载失败（HTTP '.$response->status().'）：'.Str::limit($sourceUrl, 180));
        }

        $body = $response->body();
        if ($body === '' || strlen($body) > $maximumBytes) {
            throw new RuntimeException('描述资源为空或超过允许大小：'.Str::limit($sourceUrl, 180));
        }

        return $body;
    }

    private function assetMimeType(string $extension): string
    {
        return match ($extension) {
            'js' => 'application/javascript',
            'css' => 'text/css',
            'woff' => 'font/woff',
            'woff2' => 'font/woff2',
            'ttf' => 'font/ttf',
            'otf' => 'font/otf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
            'svg' => 'image/svg+xml',
            'mp4', 'm4v' => 'video/mp4',
            'webm' => 'video/webm',
            'mov' => 'video/quicktime',
            default => 'application/octet-stream',
        };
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

        $extension = strtolower((string) preg_replace(
            '/[^a-z0-9]+/i',
            '',
            pathinfo((string) ($parts['path'] ?? ''), PATHINFO_EXTENSION),
        )) ?: 'mp4';
        $mimeType = match ($extension) {
            'webm' => 'video/webm',
            'mov' => 'video/quicktime',
            'm4v' => 'video/x-m4v',
            'ogv', 'ogg' => 'video/ogg',
            default => 'video/mp4',
        };
        $filename = 'ai-product-'.Str::uuid().'.'.$extension;
        $stagedSource = $this->stageShopifyFile(
            $store,
            $actor,
            $filename,
            $mimeType,
            $this->downloadRemoteVideo($sourceUrl),
        );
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
            // Always create from bytes staged for the current shop. Passing
            // the old CDN URL can cause Shopify to keep its /s/files/ path.
            'originalSource' => $stagedSource,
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

    private function downloadRemoteVideo(string $sourceUrl): string
    {
        $response = Http::withHeaders([
            'Accept' => 'video/*,application/octet-stream;q=0.8,*/*;q=0.5',
            'User-Agent' => 'Mozilla/5.0 (compatible; ERP-Shopify-Media/1.0)',
        ])->connectTimeout(10)->timeout(180)->retry(2, 500)->get($sourceUrl);
        if (! $response->successful()) {
            throw new RuntimeException('源视频下载失败（HTTP '.$response->status().'）');
        }

        $body = $response->body();
        if ($body === '' || strlen($body) > 100 * 1024 * 1024) {
            throw new RuntimeException('源视频为空或超过 100MB');
        }

        return $body;
    }

    private function stageShopifyFile(
        AssistantDomainStore $store,
        AdminUser $actor,
        string $filename,
        string $mimeType,
        string $body,
    ): string {
        $mutation = <<<'GRAPHQL'
mutation StageAiProductDescriptionFile($input: [StagedUploadInput!]!) {
  stagedUploadsCreate(input: $input) {
    stagedTargets {
      url
      resourceUrl
      parameters { name value }
    }
    userErrors { field message }
  }
}
GRAPHQL;
        $response = $this->shopify->graphqlForStore($store, $actor, $mutation, ['input' => [[
            'filename' => $filename,
            'mimeType' => $mimeType,
            'httpMethod' => 'POST',
            'resource' => 'FILE',
        ]]]);
        $errors = Arr::get($response, 'data.stagedUploadsCreate.userErrors', []);
        if ($errors !== []) {
            throw new RuntimeException('Shopify 视频临时上传地址创建失败：'.$this->errorMessage($errors));
        }
        $target = (array) Arr::get($response, 'data.stagedUploadsCreate.stagedTargets.0', []);
        $uploadUrl = (string) ($target['url'] ?? '');
        $resourceUrl = (string) ($target['resourceUrl'] ?? '');
        if ($uploadUrl === '' || $resourceUrl === '') {
            throw new RuntimeException('Shopify 返回了无效的视频临时上传地址。');
        }
        $parameters = collect($target['parameters'] ?? [])
            ->filter(fn ($parameter): bool => is_array($parameter) && filled($parameter['name'] ?? null))
            ->mapWithKeys(fn (array $parameter): array => [
                (string) $parameter['name'] => (string) ($parameter['value'] ?? ''),
            ])->all();
        $upload = Http::connectTimeout(10)
            ->timeout(240)
            ->retry(2, 500)
            ->attach('file', $body, $filename, ['Content-Type' => $mimeType])
            ->post($uploadUrl, $parameters);
        if (! $upload->successful()) {
            throw new RuntimeException(
                '视频上传到 Shopify 临时存储失败（HTTP '.$upload->status().'）：'.Str::limit($upload->body(), 300),
            );
        }

        return $resourceUrl;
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
