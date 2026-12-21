<?php

namespace Tests\Feature;

use App\Models\ProductRequest;
use App\Models\ProductRequestLinkSku;
use App\Portals\ProductRequests\ProductImageFallback;
use Illuminate\Support\Facades\Storage;
use App\Portals\ProductRequests\Http\Controllers\ProductRequestController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;
use Tests\TestCase;

class ProductRequestPclScopeTest extends TestCase
{
    private $migration;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.database.connection' => 'pcl_test', 'database.connections.pcl_test' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        $db = DB::connection('pcl_test');
        $db->getSchemaBuilder()->create('product_request_link_skus', function (Blueprint $table) {
            $table->id();
            $table->string('supplier_url_hash')->unique();
            foreach (['supplier_url', 'pcl_product_no', 'product_name', 'product_image', 'skus', 'sku_values', 'source', 'review_status'] as $field) {
                $table->string($field)->nullable();
            }
            $table->boolean('is_runnable')->default(true);
            $table->timestamps();
        });
        $db->statement('CREATE TABLE product_requests (id INTEGER PRIMARY KEY, report_no TEXT, supplier_url_hash TEXT,
            pcl_product_no TEXT, standard_chinese_name TEXT, inspected_at TEXT, procurement_skus TEXT,
            procurement_sku_values TEXT, skus TEXT, updated_at TEXT)');
        $db->statement('CREATE TABLE product_request_attachments (id INTEGER PRIMARY KEY, product_request_id INTEGER, stage TEXT, sort INTEGER, path TEXT, disk TEXT, created_at TEXT, updated_at TEXT)');
        foreach (['brush' => '除毛刷', 'glove' => '除毛手套'] as $code => $name) {
            $db->table('product_requests')->insert([
                'supplier_url_hash' => 'shared', 'pcl_product_no' => $code, 'report_no' => $code,
                'standard_chinese_name' => $name, 'inspected_at' => '2026-11-25',
                'procurement_skus' => $code.'-1', 'procurement_sku_values' => json_encode([$code.'-1' => ['price' => '1']]),
            ]);
        }
        ProductRequestLinkSku::create([
            'supplier_url_hash' => 'shared', 'pcl_product_no' => 'glove', 'product_name' => '除毛手套',
            'source' => 'system', 'skus' => 'brush-1,glove-1',
            'sku_values' => ['brush-1' => ['weight' => '200'], 'glove-1' => ['weight' => '50']],
        ]);
        $this->migration = require database_path('migrations/2026_12_21_000002_scope_link_skus_by_pcl.php');
        $this->migration->up();
    }

    public function test_preview_split_lookup_and_reuse_are_isolated_by_pcl(): void
    {
        $this->artisan('pcl:split-skus brush')->assertSuccessful();
        $this->assertSame('brush-1,glove-1', ProductRequestLinkSku::first()->skus);
        $this->artisan('pcl:split-skus brush --apply')->assertSuccessful();
        $this->artisan('pcl:split-skus brush --apply')->assertFailed();
        $controller = app(ProductRequestController::class);
        $matches = (new ReflectionMethod($controller, 'linkSkuNameMatches'))->invoke($controller, '除毛');
        $this->assertCount(2, $matches);
        foreach ($matches as $row) {
            $code = $row->pcl_product_no;
            $payload = (new ReflectionMethod($controller, 'linkSkuReusePayload'))->invoke($controller, $row);
            $this->assertSame($row->product_name, $payload['standard_chinese_name']);
            $this->assertSame([$code.'-1'], $payload['skus']);
            $this->assertSame($code.'-1', (new ReflectionMethod($controller, 'linkSkuSet'))->invoke($controller, 'shared', $code));
            $values = (new ReflectionMethod($controller, 'linkSkuValues'))->invoke($controller, 'shared', $code);
            $this->assertSame([$code.'-1'], array_keys($values));
            $this->assertSame($code === 'brush' ? '200' : '50', $values[$code.'-1']['weight']);
        }
        $page = (new ReflectionMethod($controller, 'paginateLinkSkus'))->invoke(
            $controller, request(), ProductRequestLinkSku::query(), '除毛刷', 20, ['id', 'pcl_product_no']
        );
        $this->assertSame(['brush'], $page->pluck('pcl_product_no')->all());
        $this->expectException(ValidationException::class);
        (new ReflectionMethod($controller, 'validateSystemSkus'))->invoke($controller, 'shared', 'glove', ['brush-1']);
    }

    public function test_edit_modal_renders_sku_values_with_and_without_original_cover(): void
    {
        $disk = Storage::fake('local');
        $link = ProductRequestLinkSku::firstOrFail();
        $link->product_image = 'covers/glove.gif';
        $data = [
            'errors' => new \Illuminate\Support\ViewErrorBag(),
            'linkSku' => $link, 'pcl' => $link->pcl_product_no, 'productName' => $link->product_name,
            'skus' => ['glove-1'], 'skuValues' => $link->sku_values,
        ];
        $this->view('portals.product-requests.link-skus.form', $data)
            ->assertSee('name="sku_values[glove-1][weight]" value="50"', false)
            ->assertSee('原主图不可用')
            ->assertDontSee('name="remove_product_image"', false);

        $disk->put($link->product_image, base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw=='));
        $this->view('portals.product-requests.link-skus.form', $data)
            ->assertDontSee('原主图不可用')
            ->assertSee('name="remove_product_image"', false);
    }

    public function test_missing_cover_uses_only_matching_images_without_rewriting_the_original(): void
    {
        $disk = Storage::fake('local');
        $pixel = base64_decode('R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==');
        $disk->put('brush.gif', $pixel);
        $disk->put('glove.gif', $pixel);
        $disk->put('bad.gif', 'broken');
        $link = ProductRequestLinkSku::first();
        $link->product_image = 'missing.gif';
        $glove = ProductRequest::where('report_no', 'glove')->firstOrFail();
        $glove->attachments()->create(['disk' => 'local', 'stage' => 'operation', 'path' => 'bad.gif']);
        ProductRequest::where('report_no', 'brush')->firstOrFail()->attachments()
            ->create(['disk' => 'local', 'stage' => 'procurement', 'path' => 'brush.gif']);
        $this->assertNull(ProductImageFallback::forLink($link));
        $this->assertNull(ProductImageFallback::forRequest($glove));
        $glove->attachments()->create(['disk' => 'local', 'stage' => 'procurement', 'path' => 'glove.gif']);
        $this->assertSame('glove.gif', ProductImageFallback::forLink($link));
        $this->assertSame('glove.gif', ProductImageFallback::forRequest($glove));
        $this->assertSame('missing.gif', $link->product_image);
        $controller = app(ProductRequestController::class);
        $fallback = new ReflectionMethod($controller, 'fallbackImageResponse');
        $preview = $fallback->invoke($controller, request(), 'glove.gif');
        $this->assertSame(realpath($disk->path('glove.gif')), $preview->getFile()->getRealPath());
        $this->assertTrue($preview->headers->hasCacheControlDirective('no-cache'));
        $this->assertStringContainsString('暂无图片', $fallback->invoke($controller, request(), null)->getContent());
        $disk->put('bad.gif', $pixel);
        $this->assertSame('bad.gif', ProductImageFallback::forLink($link));
    }

    public function test_ambiguous_sku_prevents_split_and_original_index_can_be_restored(): void
    {
        DB::connection('pcl_test')->table('product_requests')->where('report_no', 'glove')->update(['procurement_skus' => 'glove-1,brush-1']);
        $this->artisan('pcl:split-skus brush --apply')->assertFailed();
        $this->assertSame('brush-1,glove-1', ProductRequestLinkSku::first()->skus);
        $this->migration->down();
        $this->assertTrue(DB::connection('pcl_test')->getSchemaBuilder()->hasIndex('product_request_link_skus', ['supplier_url_hash'], 'unique'));
    }
}
