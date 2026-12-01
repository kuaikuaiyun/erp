<?php

namespace Tests\Unit;

use App\Portals\Operation\AiProductShopifyPublisher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use ReflectionClass;
use Tests\TestCase;

class AiProductShopifyPublisherImageDownloadTest extends TestCase
{
    public function test_it_retries_shopify_cdn_image_without_version_query(): void
    {
        $source = 'https://cdn.shopify.com/s/files/1/0824/7826/8654/files/nail-review-2.jpg?v=1795767653';
        $canonical = 'https://cdn.shopify.com/s/files/1/0824/7826/8654/files/nail-review-2.jpg';
        $jpeg = $this->jpegFixture();

        Http::fake(function (Request $request) use ($canonical, $jpeg) {
            if ($request->url() === $canonical) {
                return Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg']);
            }

            return Http::response('temporary failure', 503);
        });

        $reflection = new ReflectionClass(AiProductShopifyPublisher::class);
        $publisher = $reflection->newInstanceWithoutConstructor();
        $method = $reflection->getMethod('downloadShopifyImage');

        $result = $method->invoke($publisher, $source);

        $this->assertSame($jpeg, $result);
        Http::assertSent(fn (Request $request): bool => $request->url() === $canonical
            && str_starts_with((string) $request->header('Accept')[0], 'image/jpeg'));
    }

    private function jpegFixture(): string
    {
        $image = imagecreatetruecolor(1, 1);
        $this->assertNotFalse($image);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        imagedestroy($image);

        return $jpeg;
    }
}
