<?php

namespace App\Portals\Operation;

use App\Models\AdminUser;
use App\Models\AikaipinProduct;
use App\Models\AikaipinProductPage;
use App\Models\AssistantDomainStore;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use RuntimeException;

class AiProductXShoppyPublisher
{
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
        $url = trim((string) $store->shop_login_url);
        $host = parse_url(str_contains($url, '://') ? $url : 'https://'.$url, PHP_URL_HOST);
        if ($product->source_platform !== 'xshoppy'
            || ! in_array(strtolower(trim((string) $store->site_builder)), ['xshoppy', 'xshopy'], true)
            || ! $host || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || blank($store->xshoppy_api_key) || blank($store->xshoppy_password)) {
            throw new RuntimeException(__('aikaipin.xshoppy.missing'));
        }

        $client = Http::baseUrl('https://'.$host.'/wp-json/wc/v3')
            ->acceptJson()->withoutRedirecting()->connectTimeout(10)->timeout(90)
            ->withBasicAuth(trim($store->xshoppy_api_key), trim($store->xshoppy_password));

        $data = $productPage?->shopifyData() ?? $product->shopifyData();
        $variants = $data['variants'] ?? [];
        if (! $variants) {
            $variants = [['sku' => $sku, 'price' => $price]];
        }
        $images = [];
        foreach ($data['images'] ?? [] as $image) {
            if (filled($image['url'] ?? null)) {
                $images[] = ['src' => $image['url'], 'alt' => $image['alt'] ?? $title];
            }
        }
        if (! $images) {
            foreach (array_slice($product->imageFiles(), 0, 10) as $index => $file) {
                $path = URL::temporarySignedRoute('operation.ai-product-library.shopify-image', now()->addHours(2),
                    ['product' => $product->getKey(), 'imageIndex' => $index], absolute: false);
                $images[] = ['src' => url($path), 'alt' => $title];
            }
        }

        $multiple = count($variants) > 1;
        $payload = [
            'name' => $title,
            'description' => (string) ($data['description_html'] ?? ''),
            'images' => $images,
            'type' => $multiple ? 'variable' : 'simple',
            // Keep the parent offline until all variation batches have succeeded.
            'status' => ! $multiple && $status === 'ACTIVE' ? 'publish' : 'draft',
        ];
        $rows = [];
        $options = [];
        foreach ($variants as $variant) {
            $code = trim((string) ($variant['sku'] ?? ''));
            if ($code === '' || isset($rows[$code]) || ! is_numeric($variant['price'] ?? null) || $variant['price'] < 0) {
                throw new RuntimeException(__('aikaipin.xshoppy.invalid'));
            }
            $row = [
                'sku' => $code,
                'regular_price' => number_format((float) $variant['price'], 2, '.', ''),
                'manage_stock' => (bool) ($variant['inventory_tracker'] ?? false),
                'virtual' => ! ($variant['requires_shipping'] ?? true),
            ];
            if (is_numeric($variant['compare_at_price'] ?? null) && $variant['compare_at_price'] > $variant['price']) {
                $row['sale_price'] = $row['regular_price'];
                $row['regular_price'] = number_format((float) $variant['compare_at_price'], 2, '.', '');
            }
            if ($row['manage_stock']) {
                $row['stock_quantity'] = (int) ($variant['inventory_quantity'] ?? 0);
                $row['backorders'] = ($variant['inventory_policy'] ?? '') === 'continue' ? 'yes' : 'no';
            }
            if ($multiple) {
                foreach ($variant['options'] ?? [] as $option) {
                    $name = trim($option['name']);
                    $value = trim($option['value']);
                    $options[$name][] = $value;
                    $row['attributes'][] = ['name' => $name, 'option' => $value];
                }
                if (filled($variant['image_url'] ?? null)) {
                    $row['image'] = ['src' => $variant['image_url']];
                }
            }
            $rows[$code] = $row;
        }
        if (! isset($rows[$sku])) {
            throw new RuntimeException(__('aikaipin.xshoppy.invalid'));
        }
        if ($multiple) {
            $seen = [];
            foreach ($rows as $row) {
                $attributes = array_column($row['attributes'] ?? [], 'option', 'name');
                ksort($attributes);
                $key = serialize($attributes);
                if (! $attributes || count($attributes) !== count($options) || isset($seen[$key])) {
                    throw new RuntimeException(__('aikaipin.xshoppy.invalid'));
                }
                $seen[$key] = true;
            }
            foreach ($options as $name => $values) {
                $payload['attributes'][] = [
                    'name' => $name, 'visible' => true, 'variation' => true,
                    'options' => array_values(array_unique($values)),
                ];
            }
        } else {
            $payload += $rows[$sku];
        }

        $created = $this->send($client, 'post', 'products', $payload);
        $id = (int) ($created['id'] ?? 0);
        if ($id < 1 || ($created['status'] ?? null) !== $payload['status']) {
            throw new RuntimeException(__('aikaipin.xshoppy.failed'));
        }
        $ids = [];
        if ($multiple) {
            try {
                foreach (array_chunk(array_values($rows), 100) as $batch) {
                    $result = $this->send($client, 'post', "products/$id/variations/batch", ['create' => $batch]);
                    foreach ($batch as $index => $row) {
                        $item = $result['create'][$index] ?? [];
                        if (isset($item['error']) || (int) ($item['id'] ?? 0) < 1 || ($item['sku'] ?? '') !== $row['sku']) {
                            throw new RuntimeException(__('aikaipin.xshoppy.failed'));
                        }
                        $ids[$row['sku']] = $item['id'];
                    }
                }
                if ($status === 'ACTIVE') {
                    $created = $this->send($client, 'put', "products/$id", ['status' => 'publish']);
                    if ((int) ($created['id'] ?? 0) !== $id || ($created['status'] ?? null) !== 'publish') {
                        throw new RuntimeException(__('aikaipin.xshoppy.failed'));
                    }
                }
            } catch (RuntimeException $error) {
                throw new RuntimeException(__('aikaipin.xshoppy.partial', ['id' => $id]).' '.$error->getMessage());
            }
        }

        return [
            'product' => ['id' => $id],
            'variant' => ['id' => $ids[$sku] ?? null],
            'responses' => ['id' => $id, 'status' => $created['status'], 'variations' => $ids],
        ];
    }

    private function send(PendingRequest $client, string $method, string $path, array $payload): array
    {
        try {
            $response = $client->{$method}($path, $payload);
        } catch (ConnectionException) {
            throw new RuntimeException(__('aikaipin.xshoppy.failed'));
        }
        if (! $response->successful() || ! is_array($response->json())) {
            throw new RuntimeException(__('aikaipin.xshoppy.failed').' (HTTP '.$response->status().')');
        }

        return $response->json();
    }
}
