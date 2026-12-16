<?php

namespace App\Portals\Operation;

use App\Models\AdminUser;
use App\Models\AliExpressSelectionProduct;
use App\Models\AssistantDomainStore;
use App\Models\OperationAliExpressPublication as Publication;
use App\Portals\Logistics\ShopifyOrderSyncService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AliExpressShopifyPublisher
{
    private const LANG = 'operation_aliexpress_product_library.';

    public function __construct(
        private readonly ShopifyOrderSyncService $shopify,
        private readonly AliExpressProductDetailService $details,
    ) {
    }

    private function stores(AdminUser $actor): Builder
    {
        $query = AssistantDomainStore::query()->whereRaw("LOWER(TRIM(site_builder)) = 'shopify'")
            ->where('shop_status', AssistantDomainStore::SHOP_STATUS_IN_USE);
        if (!$actor->isAdministrator()) {
            $query->where('owner_user_id', $actor->getKey());
        }

        return $query;
    }

    public function choices(AdminUser $actor, AliExpressSelectionProduct $product): array
    {
        $stores = $this->stores($actor)->orderBy('shop_name')->get(['id', 'shop_name', 'domain']);
        $history = Publication::where('supplier_product_id', $product->supplier_product_id)
            ->whereIn('assistant_domain_store_id', $stores->modelKeys())->get()->keyBy('assistant_domain_store_id');

        return $stores->map(function ($store) use ($history, $actor) {
            $record = $history->get($store->id);

            return [
                'id' => $store->id, 'name' => $store->shop_name ?: $store->domain, 'domain' => $store->domain,
                'result' => $record ? $this->result($record, $actor) : null,
            ];
        })->all();
    }

    public function checkStores(AdminUser $actor, array $ids): void
    {
        abort_unless($this->stores($actor)->whereKey($ids)->count() === count($ids), 403);
    }

    public function publish(AdminUser $actor, AliExpressSelectionProduct $product, int $storeId, ?string $ticket, ?int $resume): array
    {
        $store = $this->stores($actor)->find($storeId);
        abort_unless($store, 403);
        $draft = $resume ? null : $this->details->reviewed($product, $actor, (string) $ticket);
        abort_if($draft && !in_array($storeId, $draft['stores'], true), 403);

        $lock = Cache::lock('op-ae:publish:'.$product->supplier_product_id.':'.$storeId, 600);
        if (!$lock->get()) {
            $this->reject('busy');
        }
        try {
            $identity = ['supplier_product_id' => $product->supplier_product_id, 'assistant_domain_store_id' => $storeId];
            $record = Publication::where($identity)->first();
            if ($resume) {
                abort_unless($record && $record->id === $resume && $record->selection_product_id == $product->id
                    && ($record->published_by == $actor->id || $actor->isAdministrator()), 403);
                if ($record->status === 'success') {
                    return $this->result($record, $actor);
                }
                $draft = $record->checkpoint;
                if (!$draft) {
                    $this->reject('expired');
                }
                $this->details->assertCurrent($product, $draft);
            } else {
                if ($record && ($record->status === 'success' || $record->checkpoint)) {
                    return $this->result($record, $actor, true);
                }
                $record ??= new Publication($identity);
                $record->fill([
                    'selection_product_id' => $product->id, 'published_by' => $actor->id,
                    'published_by_name' => $actor->name ?: $actor->username,
                    'title' => $draft['title'], 'currency' => $draft['currency'], 'publish_status' => $draft['status'],
                    'status' => 'checking', 'error_message' => null, 'shop_domain' => null,
                    'variants' => array_map(fn ($v) => array_intersect_key($v, array_flip(['sku', 'price', 'quantity'])), $draft['variants']),
                ])->save();
            }

            try {
                $this->advance($store, $actor, $record, $draft);
            } catch (Throwable $failure) {
                // Never send raw transport errors, signed links, or API payloads to the operator.
                $record->status = 'failed';
                $record->error_message = $failure instanceof ValidationException
                    ? $failure->getMessage()
                    : __(self::LANG.($record->checkpoint && !$record->shopify_product_id ? 'uncertain' : 'shopify_failed'));
                $record->save();
            }

            return $this->result($record, $actor);
        } finally {
            $lock->release();
        }
    }

    private function result(Publication $record, AdminUser $actor, bool $duplicate = false): array
    {
        $message = match ($record->status) {
            'success' => $record->publish_status === 'ACTIVE' ? 'live' : 'saved_draft',
            'pending' => 'processing',
            default => 'interrupted',
        };
        $resumable = $record->checkpoint && ($record->published_by == $actor->id || $actor->isAdministrator());

        return [
            'status' => $duplicate ? 'duplicate' : $record->status,
            'message' => ($duplicate ? __(self::LANG.'duplicate').' ' : '').(AliExpressProductDetailService::catalogText((string) $record->error_message) ?: __(self::LANG.$message)),
            'url' => $record->shopify_admin_url, 'resume' => $resumable ? $record->id : null,
            'locked' => $record->status === 'success' || (bool) $record->checkpoint,
            'target' => $record->publish_status, 'title' => AliExpressProductDetailService::catalogText((string) $record->title),
            'currency' => $record->currency, 'variants' => $resumable ? $record->variants : [],
        ];
    }

    private function advance(AssistantDomainStore $store, AdminUser $actor, Publication $record, array $draft): void
    {
        $call = fn (string $query, array $variables = []) => $this->shopify->graphqlForStore($store, $actor, $query, $variables)['data'] ?? [];
        $active = $draft['status'] === 'ACTIVE';
        if (!$record->shopify_product_id) {
            $shop = $call(<<<'GQL'
                query SmtShop {
                  shop { myshopifyDomain currencyCode }
                  currentAppInstallation { accessScopes { handle } }
                  locations(first: 50) { nodes { id isActive fulfillsOnlineOrders } }
                }
                GQL);
            $domain = $shop['shop']['myshopifyDomain'] ?? '';
            if (!preg_match('/^[a-z0-9-]+\.myshopify\.com$/iD', $domain)
                || ($record->shop_domain && $domain !== $record->shop_domain)) {
                $this->reject('wrong_shop');
            }
            $currency = $shop['shop']['currencyCode'] ?? '';
            if (!preg_match('/^[A-Z]{3}$/D', $currency)) {
                $this->reject('shopify_failed');
            }
            if ($currency !== $draft['currency']) {
                $this->reject('currency_mismatch', compact('currency'));
            }
            $scopes = array_column($shop['currentAppInstallation']['accessScopes'] ?? [], 'handle');
            if (!in_array('write_products', $scopes, true)) {
                $this->reject('product_scope');
            }
            if ($active && !in_array('write_publications', $scopes, true)) {
                $this->reject('publication_scope');
            }
            $location = collect($shop['locations']['nodes'] ?? [])->first(fn ($node) => $node['isActive'] && $node['fulfillsOnlineOrders']);
            if (empty($location['id'])) {
                $this->reject('no_location');
            }
            $draft['channel'] = $active ? $this->onlineStore($call) : null;
            $tag = 'ERP-SMT-'.$draft['number'];
            $recovering = (bool) $record->checkpoint;
            $existing = $call(<<<'GQL'
                query SmtExisting($search: String!) {
                  products(first: 2, query: $search) { nodes { id tags } }
                }
                GQL, ['search' => 'tag:'.$tag]);
            $matches = $existing['products']['nodes'] ?? null;
            if (!is_array($matches)) {
                $this->reject('shopify_failed');
            }
            if ($recovering) {
                // A lost response is not proof that productSet failed. Only recover our exact attempt.
                if (count($matches) !== 1 || !in_array($draft['marker'], $matches[0]['tags'] ?? [], true)) {
                    $this->reject('uncertain');
                }
                $id = $matches[0]['id'];
            } else {
                if ($matches) {
                    $this->reject('remote_duplicate');
                }
                $this->checkExistingSkus($call, $draft['variants']);
                $draft['marker'] = 'ERP-'.Str::uuid();
                $record->update(['checkpoint' => $draft, 'shop_domain' => $domain, 'status' => 'creating']);
                $response = $call(<<<'GQL'
                    mutation SmtCreate($input: ProductSetInput!) {
                      productSet(input: $input, synchronous: true) {
                        product { id }
                        userErrors { field message }
                      }
                    }
                    GQL, ['input' => $this->input($draft, $tag, $location['id'])]);
                $id = $response['productSet']['product']['id'] ?? '';
                if (!$id && !empty($response['productSet']['userErrors'])) {
                    $record->checkpoint = null;
                    $this->reject('create_rejected');
                }
            }
            if (!preg_match('~^gid://shopify/Product/(\d+)$~D', $id, $m)) {
                $this->reject('uncertain');
            }
            $record->update([
                'shopify_product_id' => $id, 'shopify_admin_url' => "https://$domain/admin/products/".$m[1],
                'status' => 'pending', 'error_message' => null,
            ]);

            return;
        }

        $this->finish($call, $record, $draft);
    }

    private function onlineStore(callable $call): string
    {
        $data = $call(<<<'GQL'
            query SmtChannels {
              publications(first: 100, catalogType: APP) {
                nodes { id catalog { ... on AppCatalog { apps(first: 5) { nodes { title handle } } } } }
              }
            }
            GQL);
        $channels = collect($data['publications']['nodes'] ?? [])->filter(fn ($node) =>
            collect(data_get($node, 'catalog.apps.nodes', []))->contains(fn ($app) =>
                in_array(strtolower($app['handle'] ?? ''), ['online_store', 'online-store', 'online_store_channel'], true)
                || in_array(mb_strtolower($app['title'] ?? ''), ['online store', '在线商店', '線上商店'], true)
            ));
        if ($channels->count() !== 1) {
            $this->reject('no_channel');
        }

        return $channels->first()['id'];
    }

    private function checkExistingSkus(callable $call, array $variants): void
    {
        foreach (array_chunk(array_column($variants, 'sku'), 20) as $skus) {
            $search = implode(' OR ', array_map(fn ($sku) => 'sku:"'.addcslashes($sku, "\\\"():").'"', $skus));
            $data = $call(<<<'GQL'
                query SmtSkus($search: String!) {
                  productVariants(first: 100, query: $search) { nodes { sku } pageInfo { hasNextPage } }
                }
                GQL, compact('search'));
            $matches = $data['productVariants'] ?? [];
            if (!isset($matches['nodes']) || ($matches['pageInfo']['hasNextPage'] ?? true)
                || array_intersect($skus, array_column($matches['nodes'], 'sku'))) {
                $this->reject('remote_duplicate');
            }
        }
    }

    private function input(array $draft, string $tag, string $location): array
    {
        $files = $options = $variants = [];
        foreach ($draft['images'] as $index => $source) {
            $files[$source] = ['originalSource' => $source, 'contentType' => 'IMAGE', 'alt' => $this->alt($draft, $index)];
        }
        foreach ($draft['variants'] as $variant) {
            $values = [];
            foreach ($variant['options'] as $name => $value) {
                $options[$name][$value] = ['name' => $value];
                $values[] = ['optionName' => $name, 'name' => $value];
            }
            $variants[] = [
                'sku' => $variant['sku'], 'price' => $variant['price'], 'optionValues' => $values,
                'inventoryItem' => ['tracked' => true, 'requiresShipping' => true],
                'inventoryPolicy' => 'DENY', 'file' => $files[$variant['image']],
                'inventoryQuantities' => [['name' => 'available', 'locationId' => $location, 'quantity' => $variant['quantity']]],
            ];
        }
        $productOptions = [];
        foreach ($options as $name => $rows) {
            $productOptions[] = ['name' => $name, 'values' => array_values($rows)];
        }

        return [
            'title' => $draft['title'], 'status' => 'DRAFT', 'tags' => [$tag, $draft['marker']],
            'files' => array_values($files), 'productOptions' => $productOptions, 'variants' => $variants,
        ];
    }

    private function alt(array $draft, int $index): string
    {
        return mb_substr($draft['title'], 0, 240).' · '.($index + 1);
    }

    private function finish(callable $call, Publication $record, array $draft): void
    {
        $id = $record->shopify_product_id;
        $data = $call(<<<'GQL'
            query SmtMedia($id: ID!) {
              shop { myshopifyDomain currencyCode }
              product(id: $id) {
                id tags status
                variants(first: 250) { nodes { sku media(first: 1) { nodes { id } } } pageInfo { hasNextPage } }
                media(first: 250) { nodes { id alt status ... on MediaImage { image { url } } } }
              }
            }
            GQL, compact('id'));
        $product = $data['product'] ?? [];
        if (($data['shop']['myshopifyDomain'] ?? null) !== $record->shop_domain
            || ($data['shop']['currencyCode'] ?? null) !== $record->currency
            || ($product['id'] ?? null) !== $id || !in_array($draft['marker'], $product['tags'] ?? [], true)
            || !in_array($product['status'] ?? '', $draft['channel'] ? ['DRAFT', 'ACTIVE'] : ['DRAFT'], true)) {
            $this->reject('wrong_shop');
        }
        $variants = collect($product['variants']['nodes'] ?? [])->keyBy('sku');
        if (count($draft['variants']) !== $variants->count() || ($product['variants']['pageInfo']['hasNextPage'] ?? true)) {
            $this->reject('changed_remote');
        }
        $media = collect($product['media']['nodes'] ?? []);
        if ($media->contains('status', 'FAILED')) {
            $this->reject('image_failed');
        }
        $media = $media->keyBy('alt');
        $rewrite = $ids = [];
        foreach ($draft['images'] as $index => $source) {
            $item = $media->get($this->alt($draft, $index));
            if (($item['status'] ?? null) !== 'READY' || empty($item['image']['url'])) {
                $record->update(['status' => 'pending', 'error_message' => null]);

                return;
            }
            $url = $item['image']['url'];
            if (!filter_var($url, FILTER_VALIDATE_URL) || !str_starts_with($url, 'https://')) {
                $this->reject('image_failed');
            }
            $rewrite['src="'.e($source).'"'] = 'src="'.e($url).'"';
            $ids[$source] = $item['id'];
        }
        foreach ($draft['variants'] as $variant) {
            $remote = $variants->get($variant['sku']);
            if (!$remote) {
                $this->reject('changed_remote');
            }
            if (data_get($remote, 'media.nodes.0.id') !== $ids[$variant['image']]) {
                $this->reject('image_binding');
            }
        }

        $target = $record->publish_status;
        if (empty($draft['updated'])) {
            $response = $call(<<<'GQL'
                mutation SmtDetails($product: ProductUpdateInput!) {
                  productUpdate(product: $product) { product { id status } userErrors { field message } }
                }
                GQL, ['product' => [
                    'id' => $id, 'status' => $target, 'descriptionHtml' => strtr($draft['description'], $rewrite),
                ]]);
            $mutation = $response['productUpdate'] ?? [];
            if (!empty($mutation['userErrors']) || ($mutation['product']['id'] ?? null) !== $id
                || ($mutation['product']['status'] ?? null) !== $target) {
                $this->reject('update_failed');
            }
            $draft['updated'] = true;
            $record->update(['checkpoint' => $draft]);
        } elseif ($product['status'] !== $target) {
            $this->reject('changed_remote');
        }

        if ($draft['channel']) {
            $response = $call(<<<'GQL'
                mutation SmtPublish($id: ID!, $channel: ID!) {
                  publishablePublish(id: $id, input: [{publicationId: $channel}]) {
                    publishable { publishedOnPublication(publicationId: $channel) }
                    userErrors { field message }
                  }
                }
                GQL, ['id' => $id, 'channel' => $draft['channel']]);
            $mutation = $response['publishablePublish'] ?? [];
            if (!empty($mutation['userErrors']) || ($mutation['publishable']['publishedOnPublication'] ?? false) !== true) {
                $this->reject('publish_failed');
            }
        }
        $record->update(['status' => 'success', 'published_at' => now(), 'checkpoint' => null, 'error_message' => null]);
    }

    private function reject(string $key, array $values = []): never
    {
        throw ValidationException::withMessages(['store' => __(self::LANG.$key, $values)]);
    }
}
