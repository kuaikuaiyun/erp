<?php

namespace Tests\Unit;

use App\Portals\Operation\ShopifyProductContentRewriter;
use PHPUnit\Framework\TestCase;

class ShopifyProductContentRewriterTest extends TestCase
{
    public function test_it_extracts_embedded_images_and_videos(): void
    {
        $media = (new ShopifyProductContentRewriter)->mediaSources(<<<'HTML'
<p><img src="https://source.example/a.jpg"></p>
<video poster="https://source.example/poster.jpg"><source src="https://source.example/demo.mp4"></video>
HTML);

        $this->assertSame([
            'https://source.example/a.jpg',
            'https://source.example/poster.jpg',
        ], $media['images']);
        $this->assertSame(['https://source.example/demo.mp4'], $media['videos']);
    }

    public function test_it_rewrites_product_and_cdn_urls_and_removes_migrated_video_embed(): void
    {
        $rewritten = (new ShopifyProductContentRewriter)->rewrite(
            '<a href="https://old.example/products/old">Buy</a><img src="https://old.example/a.jpg"><video><source src="https://old.example/demo.mp4"></video>',
            'https://new.example/products/new-product',
            ['https://old.example/a.jpg' => 'https://cdn.shopify.com/a.jpg'],
            ['https://old.example/demo.mp4'],
        );

        $this->assertStringContainsString('href="https://new.example/products/new-product"', $rewritten);
        $this->assertStringContainsString('src="https://cdn.shopify.com/a.jpg"', $rewritten);
        $this->assertStringNotContainsString('old.example', $rewritten);
        $this->assertStringNotContainsString('<video', $rewritten);
    }

    public function test_it_keeps_video_embed_when_rewritten_to_a_shopify_file_url(): void
    {
        $rewritten = (new ShopifyProductContentRewriter)->rewrite(
            '<video controls><source src="https://old.example/demo.mp4"></video>',
            'https://new.example/products/new-product',
            ['https://old.example/demo.mp4' => 'https://cdn.shopify.com/files/demo.mp4'],
        );

        $this->assertStringContainsString('<video controls>', $rewritten);
        $this->assertStringContainsString('src="https://cdn.shopify.com/files/demo.mp4"', $rewritten);
        $this->assertStringNotContainsString('old.example', $rewritten);
    }

    public function test_it_rewrites_lazy_responsive_and_css_media_urls_and_old_store_links(): void
    {
        $rewritten = (new ShopifyProductContentRewriter)->rewrite(
            '<a href="https://old.example/pages/contact">Contact</a><a href="https://old.example/">Home</a><img data-src="https://old.example/lazy.webp" srcset="https://old.example/small.jpg 320w, https://old.example/large.jpg 900w"><div style="background-image:url(\'https://old.example/bg.png\')"></div>',
            'https://new.example/products/new-product',
            [
                'https://old.example/lazy.webp' => 'https://cdn.shopify.com/lazy.webp',
                'https://old.example/small.jpg' => 'https://cdn.shopify.com/small.jpg',
                'https://old.example/large.jpg' => 'https://cdn.shopify.com/large.jpg',
                'https://old.example/bg.png' => 'https://cdn.shopify.com/bg.png',
            ],
        );

        $this->assertStringContainsString('href="https://new.example/pages/contact"', $rewritten);
        $this->assertStringContainsString('href="https://new.example/"', $rewritten);
        $this->assertStringContainsString('data-src="https://cdn.shopify.com/lazy.webp"', $rewritten);
        $this->assertStringContainsString('https://cdn.shopify.com/small.jpg 320w', $rewritten);
        $this->assertStringContainsString('https://cdn.shopify.com/large.jpg 900w', $rewritten);
        $this->assertStringContainsString('https://cdn.shopify.com/bg.png', $rewritten);
        $this->assertStringNotContainsString('old.example', $rewritten);
    }

    public function test_it_preserves_store_paths_and_does_not_rewrite_external_links(): void
    {
        $rewritten = (new ShopifyProductContentRewriter)->rewrite(
            '<a href="https://old-store.example/products/old-product?variant=1">Product</a><a href="https://old-store.example/collections/sale?sort=best#items">Sale</a><a href="https://www.youtube.com/watch?v=123">Video</a>',
            'https://current-store.example/products/current-product',
        );

        $this->assertStringContainsString('href="https://current-store.example/products/current-product"', $rewritten);
        $this->assertStringContainsString('href="https://current-store.example/collections/sale?sort=best#items"', $rewritten);
        $this->assertStringContainsString('href="https://www.youtube.com/watch?v=123"', $rewritten);
        $this->assertStringNotContainsString('old-store.example', $rewritten);
    }
}
