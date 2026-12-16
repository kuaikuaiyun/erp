<?php

namespace Tests\Unit;

use App\Models\AdminUser;
use App\Models\AikaipinProduct;
use App\Models\AssistantDomainStore;
use App\Portals\Operation\AiProductXShoppyPublisher;
use App\Portals\Operation\Http\Controllers\OperationAiProductLibraryController;
use App\Portals\Operation\ShopifyProductCsvImporter;
use App\Portals\Operation\XShoppyProductCsv;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use ReflectionClass;
use RuntimeException;
use Tests\TestCase;

class AiProductXShoppyPublisherTest extends TestCase
{
    private function publish(array $data, string $status = 'ACTIVE', string $builder = 'XShoppy'): array
    {
        Http::preventStrayRequests();
        $store = new AssistantDomainStore([
            'site_builder' => $builder, 'shop_login_url' => 'https://store.example.test/admin',
            'xshoppy_api_key' => 'test-key', 'xshoppy_password' => 'test-password',
        ]);
        $product = new AikaipinProduct(['source_platform' => 'xshoppy', 'shopify_data' => $data]);

        return (new AiProductXShoppyPublisher)->publish($product, $store, new AdminUser, 'Demo', 'A', 12, $status);
    }

    public function test_native_export_image_rows_are_not_variants(): void
    {
        $file = tmpfile();
        fwrite($file, <<<'CSV'
Handle,Title,sub_title,body_html,status,is_use_stock,soldout_policy,requires_shipping,tags,category,Option1 Name,Option1 Value,Option2 Name,Option2 Value,Option3 Name,Option3 Value,price,compare_at_price,sku_code,inventory_quantity,weight,weight_unit,barcode,Image Src,product_image_sorted,Variant Image,oss_bucket
demo,Demo,,"<p>First
Second</p>",N,1,N,0,,,,,,,,,57.66,169.99,A,999,0,g,,https://cdn.test/b.jpg,2,,
demo,,,,,,,,,,,,,,,,,,,,,,,https://cdn.test/a.jpg,1,,
CSV);
        $data = (new ShopifyProductCsvImporter)->parse(stream_get_meta_data($file)['uri'], 'xshoppy');
        fclose($file);
        $this->assertCount(1, $data['variants']);
        $this->assertSame('DRAFT', $data['status']);
        Http::fake(['store.example.test/*' => Http::response(['id' => 5, 'status' => 'draft'], 201)]);
        $result = $this->publish($data, $data['status']);
        $this->assertSame(5, $result['product']['id']);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://store.example.test/wp-json/wc/v3/products'
            && $request->method() === 'POST' && $request['status'] === 'draft'
            && $request['sku'] === 'A' && $request['stock_quantity'] === 999
            && $request['sale_price'] === '57.66' && $request['regular_price'] === '169.99'
            && count($request['images']) === 2 && $request['images'][0]['src'] === 'https://cdn.test/a.jpg'
            && str_contains($request['description'], 'Second'));
    }

    private function variants(): array
    {
        return ['variants' => [
            ['sku' => 'A', 'price' => 12, 'options' => [['name' => 'Color', 'value' => 'Red']]],
            ['sku' => 'B', 'price' => 13, 'options' => [['name' => 'Color', 'value' => 'Blue']]],
        ]];
    }

    public function test_activation_follows_successful_variations(): void
    {
        Http::fakeSequence()->push(['id' => 42, 'status' => 'draft'])
            ->push(['create' => [['id' => 43, 'sku' => 'A'], ['id' => 44, 'sku' => 'B']]])
            ->push(['id' => 42, 'status' => 'publish']);
        $result = $this->publish($this->variants());
        $this->assertSame(43, $result['variant']['id']);
        Http::assertSentInOrder([
            fn ($r) => $r['type'] === 'variable' && $r['status'] === 'draft',
            fn ($r) => str_ends_with($r->url(), '/products/42/variations/batch') && count($r['create']) === 2,
            fn ($r) => $r->method() === 'PUT' && $r['status'] === 'publish',
        ]);
    }

    public function test_partial_failure_does_not_activate_the_product(): void
    {
        Http::fakeSequence()->push(['id' => 42, 'status' => 'draft'])
            ->push(['create' => [['id' => 43, 'sku' => 'A'], ['error' => ['code' => 'invalid']]]]);
        try {
            $this->publish($this->variants());
            $this->fail('Partial failure must be reported.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('#42', $e->getMessage());
        }
        Http::assertSentCount(2);
    }

    public function test_shopline_store_cannot_receive_xshoppy_products(): void
    {
        Http::fake();
        try {
            $this->publish([], 'ACTIVE', 'shopline');
            $this->fail('Wrong platform.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('XShoppy', $e->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_danbao_form_posts_to_the_danbao_route_and_omits_secrets(): void
    {
        $product = new AikaipinProduct(['name' => 'Demo', 'source_platform' => 'xshoppy']);
        $product->id = 7;
        $store = new AssistantDomainStore([
            'site_builder' => 'xshoppy', 'shop_login_url' => 'store.example.test',
            'xshoppy_api_key' => 'test-key', 'xshoppy_password' => 'secret-value',
        ]);
        $store->setRelation('ownerUser', null);
        $html = view('portals.operation.ai-product-library.publish-form', [
            'libraryRoutePrefix' => 'danbao-general.ai-product-reference',
            'platform' => 'xshoppy', 'platformLabel' => 'XShoppy', 'product' => $product,
            'stores' => collect([$store]), 'skus' => ['A'], 'productPages' => collect(),
            'shopifyData' => ['variants' => [['sku' => 'A', 'price' => 12]]],
        ])->render();
        $this->assertStringContainsString(route('danbao-general.ai-product-reference.publish', $product), $html);
        $this->assertStringContainsString('data-publish-platform-label="XShoppy"', $html);
        $this->assertMatchesRegularExpression('/<form\b[^>]*data-loading="off"/', $html);
        $this->assertStringContainsString('name="download_csv" value="1"', $html);
        $this->assertStringContainsString('生成并下载 CSV', $html);
        $this->assertStringNotContainsString('确认上架', $html);
        $this->assertStringNotContainsString('secret-value', $html);
        $this->assertStringNotContainsString('test-key', $html);
    }

    public function test_uisksa_csv_round_trip_keeps_options_and_extra_gallery_rows(): void
    {
        $page = [
            'handle' => 'heater', 'description_html' => "<p>Demo, \"test\"</p>\n<p>详情</p>",
            'oss_bucket' => 'uisksa', 'tags' => 'home,heater', 'sub_title' => 'Winter',
            'variants' => array_map(fn ($plug) => [
                'sku' => 'BL03-'.$plug, 'price' => 49.99, 'inventory_quantity' => 5,
                'inventory_tracker' => 'xshoppy', 'inventory_policy' => 'continue',
                'options' => [['name' => 'Plug', 'value' => $plug]],
                'image_url' => "https://example.test/$plug.jpg",
            ], ['US', 'EU', 'UK']),
            'images' => array_map(fn ($n) => ['url' => "https://example.test/$n.jpg"], range(1, 7)),
        ];
        $file = tmpfile();
        fwrite($file, (new XShoppyProductCsv)->generate($page, ['title' => 'Heater', 'status' => 'ACTIVE']));
        $data = (new ShopifyProductCsvImporter)->parse(stream_get_meta_data($file)['uri'], 'xshoppy');
        fclose($file);
        $this->assertSame('ACTIVE', $data['status']);
        $this->assertSame('Heater', $data['title']);
        foreach (['description_html', 'oss_bucket', 'tags', 'sub_title'] as $key) {
            $this->assertSame($page[$key], $data[$key]);
        }
        $this->assertCount(3, $data['variants']);
        foreach ($page['variants'] as $index => $expected) {
            foreach ($expected as $field => $value) {
                $this->assertSame($value, $data['variants'][$index][$field]);
            }
        }
        $this->assertSame(array_column($page['images'], 'url'), array_column($data['images'], 'url'));
    }

    public function test_csv_import_url_is_limited_to_uisksa_shop_hosts(): void
    {
        $store = new AssistantDomainStore(['shop_login_url' => 'https://sharontay.uisksa.com/admin/']);
        $this->assertSame('https://sharontay.uisksa.com/admin/productList', XShoppyProductCsv::importUrl($store));
        $store->shop_login_url = 'demo.ojtlnsa.com/admin/';
        $this->assertSame('https://demo.ojtlnsa.com/admin/', XShoppyProductCsv::importUrl($store));
        $store->shop_login_url = 'https://shop.uisksa.com.example.org/admin/';
        $this->assertNull(XShoppyProductCsv::importUrl($store));
    }

    public function test_xshoppy_crosses_projects_but_keeps_store_access_and_status_checks(): void
    {
        config(['admin.database.connection' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        $db = DB::connection('sqlite');
        $db->statement('CREATE TABLE assistant_domain_stores (id INTEGER, shop_name TEXT, project TEXT, site_builder TEXT, shop_status TEXT, owner_user_id INTEGER, user_name TEXT)');
        $db->statement('CREATE TABLE admin_users (id INTEGER, name TEXT, username TEXT)');
        $base = ['project' => '单包百货项目', 'site_builder' => 'XShoppy', 'shop_status' => 'in_use', 'owner_user_id' => 7];
        foreach ([
            [],
            ['site_builder' => 'shopline'],
            ['project' => '单包服装项目', 'shop_name' => 'sharontay'],
            ['owner_user_id' => 8],
            ['shop_status' => 'disabled'],
            ['project' => null, 'owner_user_id' => 8, 'user_name' => 'Test'],
            ['site_builder' => 'shopline', 'project' => '单包服装项目'],
        ] as $id => $changes) {
            $db->table('assistant_domain_stores')->insert(['id' => $id + 1] + $changes + $base);
        }
        $user = new class extends AdminUser {
            public function isAdministrator(): bool { return false; }
        };
        $user->id = 7;
        $user->name = 'Test';
        $class = new ReflectionClass(OperationAiProductLibraryController::class);
        $controller = $class->newInstanceWithoutConstructor();
        $method = $class->getMethod('publishableStores');
        $stores = $method->invoke($controller, $user, 'xshoppy');
        $this->assertEqualsCanonicalizing([1, 3, 6], $stores->modelKeys());
        $this->assertSame([2], $method->invoke($controller, $user, 'shopline')->modelKeys());
    }
}
