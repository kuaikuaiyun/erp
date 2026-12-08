<?php

namespace Tests\Unit;

use App\Models\AdminUser;
use App\Models\AikaipinProduct;
use App\Models\AssistantDomainStore;
use App\Portals\Operation\AiProductShoplinePublisher;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class AiProductShoplinePublisherTest extends TestCase
{
    public function test_it_creates_a_shopline_product_with_variants_and_media(): void
    {
        Http::fake([
            'demo-store.myshopline.com/*' => Http::response([
                'product' => [
                    'id' => '16001',
                    'title' => 'Test product',
                    'variants' => [['id' => '18001', 'sku' => 'SKU-RED']],
                ],
            ], 200),
        ]);

        $product = new AikaipinProduct([
            'id' => 9,
            'product_code' => 'AI-9',
            'name' => 'Test product',
            'source_platform' => 'shopline',
            'categories' => ['Clothing'],
            'shopify_data' => [
                'description_html' => '<p>Description</p>',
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
                && ($payload['media'][0]['original_source'] ?? null) === 'https://cdn.example.test/red.jpg';
        });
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
