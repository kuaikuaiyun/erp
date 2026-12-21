<?php

namespace Tests\Unit;

use App\Portals\Operation\ShopifyProductCsvImporter;
use PHPUnit\Framework\TestCase;

class ShopifyProductCsvImporterTest extends TestCase
{
    public function test_it_parses_shopline_csv_with_chinese_headers(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'shopline-product-');
        $csv = <<<'CSV'
"商品标识","商品标题","规格编码","规格价格","主图","选项1名称","选项1值","商品描述","供应商","商品状态"
"storage-bag","收纳袋","bag-blue","12.90","https://cdn.example.com/bag.jpg","颜色","蓝色","<p>Bag</p>","Vendor","active"
CSV;
        file_put_contents($path, "\xEF\xBB\xBF".$csv);

        try {
            $payload = (new ShopifyProductCsvImporter)->parse($path, 'shopline');
        } finally {
            @unlink($path);
        }

        $this->assertSame('shopline_csv', $payload['source']);
        $this->assertSame('收纳袋', $payload['title']);
        $this->assertSame('bag-blue', $payload['variants'][0]['sku']);
    }

    public function test_shopline_export_under_wrong_platform_reports_platform_instead_of_missing_handle(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'shopline-product-');
        file_put_contents($path, "Product id,Variant id,Unique identifier,Required title\nProduct id,Variant id,Handle,Title*,SKU,SKU price,Master image\n");
        try {
            foreach (['shopify' => 'Shopify', 'xshoppy' => 'XShoppy'] as $platform => $label) {
                try {
                    (new ShopifyProductCsvImporter)->parse($path, $platform);
                    $this->fail('Expected a platform mismatch');
                } catch (\RuntimeException $e) {
                    $this->assertStringContainsString('Shopline', $e->getMessage());
                    $this->assertStringContainsString($label, $e->getMessage());
                }
            }
        } finally {
            @unlink($path);
        }
    }

    public function test_it_parses_shopline_csv_with_description_and_field_header_rows(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'shopline-product-');
        $csv = <<<'CSV'
"商品标识","商品标题","规格编码","规格价格","主图"
"Handle","Title*","SKU","SKU price","Master image","Option1 name","Option1 value","Product description html","Vendor","Status"
"storage-bag","Storage Bag","bag-blue","12.90","https://cdn.example.com/bag.jpg","Color","Blue","<p>Bag</p>","Vendor","active"
CSV;
        file_put_contents($path, "\xEF\xBB\xBF".$csv);

        try {
            $payload = (new ShopifyProductCsvImporter)->parse($path, 'shopline');
        } finally {
            @unlink($path);
        }

        $this->assertSame('shopline_csv', $payload['source']);
        $this->assertSame('storage-bag', $payload['handle']);
        $this->assertSame('bag-blue', $payload['variants'][0]['sku']);
        $this->assertSame(12.9, $payload['variants'][0]['price']);
        $this->assertSame('https://cdn.example.com/bag.jpg', $payload['images'][0]['url']);
    }

    public function test_it_parses_shopify_csv_product_variants_images_and_multiline_html(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'shopify-product-');
        $csv = <<<'CSV'
"Handle","Title","Body (HTML)","Vendor","Type","Published","Option1 Name","Option1 Value","Variant SKU","Variant Inventory Tracker","Variant Inventory Qty","Variant Inventory Policy","Variant Fulfillment Service","Variant Price","Variant Requires Shipping","Image Src","Image Position","Image Alt Text","Status","Variant Image"
"animal-socks","Animal Socks","<p>Line one
Line two</p>","Vendor","Socks","TRUE","Style","Panda","sku-panda","shopify","12","deny","manual","19.9","TRUE","https://cdn.example.com/main.jpg","1","Main","active","https://cdn.example.com/panda.jpg"
"animal-socks","","","","","","Style","Koala","sku-koala","shopify","8","continue","manual","20.5","TRUE","https://cdn.example.com/second.jpg","2","Second","","https://cdn.example.com/koala.jpg"
CSV;
        file_put_contents($path, "\xEF\xBB\xBF".$csv);

        try {
            $payload = (new ShopifyProductCsvImporter)->parse($path);
        } finally {
            @unlink($path);
        }

        $this->assertSame('animal-socks', $payload['handle']);
        $this->assertSame("<p>Line one\nLine two</p>", $payload['description_html']);
        $this->assertSame(['Style'], $payload['option_names']);
        $this->assertCount(2, $payload['variants']);
        $this->assertSame('sku-koala', $payload['variants'][1]['sku']);
        $this->assertSame(8, $payload['variants'][1]['inventory_quantity']);
        $this->assertCount(2, $payload['images']);
        $this->assertSame('ACTIVE', $payload['status']);
    }
}
