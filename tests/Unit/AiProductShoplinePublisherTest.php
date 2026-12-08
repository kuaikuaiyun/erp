<?php

namespace Tests\Unit;

use App\Models\AdminUser;
use App\Models\AikaipinProduct;
use App\Models\AssistantDomainStore;
use App\Portals\Operation\AiProductShoplinePublisher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class AiProductShoplinePublisherTest extends TestCase
{
    public function test_it_creates_a_shopline_product_with_variants_and_media(): void
    {
        Http::fake(fn (Request $request) => Http::response([
                'product' => [
                    'id' => '16001',
                    'title' => 'Test product',
                    'variants' => [['id' => '18001', 'sku' => 'SKU-RED']],
                ],
            ], 200));

        $product = new AikaipinProduct([
            'id' => 9,
            'product_code' => 'AI-9',
            'name' => 'Test product',
            'source_platform' => 'shopline',
            'categories' => ['Clothing'],
            'shopify_data' => [
                'description_html' => '<p>Description</p><video controls src="https://cdn.example.test/demo.mp4"></video>',
                'vendor' => 'Brand',
                'option_names' => ['Color'],
                'variants' => [[
                    'sku' => 'SKU-RED', 'price' => '19.90',
                    'options' => [['name' => 'Color', 'value' => 'Red']],
                ]],
                'images' => [['url' => 'https://cdn.example.test/red.jpg', 'alt' => 'Red']],
            ],
        ]);
        $product->exists = true;
        $store = new AssistantDomainStore([
            'site_builder' => 'shopline',
            'shop_name' => 'demo-store',
            'shopline_app_token' => 'secret-token',
        ]);

        $result = app(AiProductShoplinePublisher::class)->publish(
            $product, $store, new AdminUser(['id' => 3]), 'Test product', 'SKU-RED', 19.90, 'ACTIVE',
        );

        $this->assertSame('16001', $result['product']['id']);
        $this->assertSame('18001', $result['variant']['id']);
        $this->assertSame('https://demo-store.myshopline.com/admin/products/16001', $result['admin_url']);
        Http::assertSent(function ($request): bool {
            $payload = $request->data()['product'] ?? [];
            return $request->url() === 'https://demo-store.myshopline.com/admin/openapi/v20260901/products/products.json'
                && $request->hasHeader('Authorization', 'Bearer secret-token')
                && ($payload['status'] ?? null) === 'active'
                && ($payload['variants'][0]['option1'] ?? null) === 'Red'
                && ($payload['media'][0]['original_source'] ?? null) === 'https://cdn.example.test/red.jpg'
                && ($payload['media'][1]['content_type'] ?? null) === 'VIDEO'
                && ($payload['media'][1]['original_source'] ?? null) === 'https://cdn.example.test/demo.mp4'
                && ! str_contains((string) ($payload['body_html'] ?? ''), '<video');
        });
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/files/'));
    }

    public function test_it_imports_all_images_in_the_single_product_request(): void
    {
        Http::fake(function (Request $request) {
            if ($request->method() === 'PUT') {
                return Http::response(['product' => ['id' => '16002', 'variants' => [['id' => '18002']]]], 200);
            }

            return Http::response(['product' => [
                'id' => '16002',
                'variants' => [['id' => '18002']],
                'media' => [
                    ['content_type' => 'IMAGE', 'src' => 'https://img.myshopline.com/demo/gallery.jpg'],
                    ['content_type' => 'IMAGE', 'src' => 'https://img.myshopline.com/demo/detail.jpg'],
                ],
            ]], 200);
        });

        $product = new AikaipinProduct([
            'source_platform' => 'shopline',
            'shopify_data' => [
                'variants' => [['sku' => 'SKU-1', 'price' => '10.00']],
                'description_html' => '<p><img src="https://cdn.example.test/detail.jpg"></p>',
                'images' => [['url' => 'https://cdn.example.test/gallery.jpg']],
            ],
        ]);
        $product->exists = true;

        app(AiProductShoplinePublisher::class)->publish(
            $product,
            new AssistantDomainStore(['site_builder' => 'shopline', 'shop_name' => 'demo-store', 'shopline_app_token' => 'token']),
            new AdminUser(),
            'Eventual file', 'SKU-1', 10, 'ACTIVE',
        );

        Http::assertSent(function (Request $request): bool {
            return collect($request->data()['product']['media'] ?? [])
                ->pluck('original_source')
                ->all() === [
                    'https://cdn.example.test/gallery.jpg',
                    'https://cdn.example.test/detail.jpg',
                ];
        });
        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'PUT'
                && str_ends_with($request->url(), '/products/16002.json')
                && str_contains(
                    (string) ($request->data()['product']['body_html'] ?? ''),
                    'https://img.myshopline.com/demo/detail.jpg',
                )
                && ! str_contains(
                    (string) ($request->data()['product']['body_html'] ?? ''),
                    'https://cdn.example.test/detail.jpg',
                );
        });
        Http::assertSentCount(2);
    }

    public function test_it_rejects_a_non_shopline_store(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('不是 Shopline');

        app(AiProductShoplinePublisher::class)->publish(
            new AikaipinProduct(),
            new AssistantDomainStore(['site_builder' => 'shopify']),
            new AdminUser(),
            'Title', 'SKU', 10, 'DRAFT',
        );
    }
}
