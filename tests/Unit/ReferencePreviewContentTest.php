<?php

namespace Tests\Unit;

use App\Support\ReferencePreviewContent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReferencePreviewContentTest extends TestCase
{
    public function test_light_preview_defers_large_zip_across_chunks_and_keeps_full_preview_separate(): void
    {
        $disk = Storage::fake('reference-preview-test');
        $file = ['disk' => 'reference-preview-test', 'path' => 'archive.html'];
        $zip = 'UEsDBBQ'.str_repeat('A', 4 * 1024 * 1024).'=';
        $before = str_repeat(' ', 1024 * 1024 - 25).'<script>const zip="';
        $after = '";</script><img src="data:image/png;base64,abcd"><p>END</p>';
        $disk->put('archive.html', $before.$zip.$after);
        $service = new ReferencePreviewContent();
        $light = $service->materialize($file, true);
        $content = $disk->get($light['path']);
        $this->assertStringStartsWith($before.$after, $content);
        $this->assertStringContainsString('erp-reference-archive-deferred', $content);
        $this->assertLessThan(strlen($before) + 2048, strlen($content));
        $full = $service->materialize($file);
        $this->assertSame($before.$zip.$after, $disk->get($full['path']));
        $this->assertSame($content, $disk->get($service->materialize($file, true)['path']));
    }

    public function test_revalidated_preview_does_not_stream_the_body_until_the_source_changes(): void
    {
        $disk = Storage::fake('reference-preview-test');
        $source = ['disk' => 'reference-preview-test', 'path' => 'test.html'];
        $disk->put('test.html', 'original');
        $service = new ReferencePreviewContent();
        $request = Request::create('/preview');
        $stream = fn () => response()->stream(function () {
            $this->fail('A 304 must not send the preview body.');
        });
        $first = $service->revalidate($request, $stream(), $source);
        $this->assertSame(200, $first->getStatusCode());
        $this->assertTrue($first->headers->hasCacheControlDirective('private'));
        $request->headers->set('If-None-Match', $first->getEtag());
        $cached = $service->revalidate($request, $stream(), $source);
        $this->assertSame(304, $cached->getStatusCode());
        $cached->sendContent();
        $disk->put('test.html', 'modified content');
        $this->assertSame(200, $service->revalidate($request, $stream(), $source)->getStatusCode());
    }

    public function test_large_inline_video_across_read_boundaries_does_not_hide_following_content(): void
    {
        $disk = Storage::fake('reference-preview-test');
        $prefix = '<video src="';
        $before = str_repeat('x', 1024 * 1024 - strlen($prefix) - 5);
        $html = $before.$prefix.'data:video/mp4;base64,'.str_repeat('A', 3 * 1024 * 1024).'"></video><p>END</p>';
        $disk->put('sample.html', $html);
        $preview = (new ReferencePreviewContent())->materialize(['disk' => 'reference-preview-test', 'path' => 'sample.html']);

        $this->assertSame($before.'<p>END</p>', $disk->get($preview['path']));
        $this->assertSame($html, $disk->get('sample.html'));
    }

    public function test_png_preview_preserves_dimensions_and_source(): void
    {
        if (!function_exists('imagewebp')) {
            $this->markTestSkipped('GD WebP support required.');
        }
        $disk = Storage::fake('reference-preview-test');
        $image = imagecreatetruecolor(320, 180);
        ob_start();
        imagepng($image, null, 0);
        $html = '<img src="data:image/png;base64,'.base64_encode(ob_get_clean()).'">';
        $disk->put('sample.html', $html);
        $preview = (new ReferencePreviewContent())->materialize(['disk' => 'reference-preview-test', 'path' => 'sample.html']);
        $result = $disk->get($preview['path']);
        $this->assertLessThan(strlen($html), strlen($result));
        $this->assertSame(1, preg_match('~data:image/webp;base64,([^"]+)~', $result, $matches));
        $this->assertSame([320, 180], array_slice(getimagesizefromstring(base64_decode($matches[1])), 0, 2));
        $this->assertSame($html, $disk->get('sample.html'));
    }

    public function test_it_reuses_sanitized_content_and_invalidates_it_when_source_changes(): void
    {
        Storage::fake('reference-preview-test');
        $disk = Storage::disk('reference-preview-test');
        $file = ['disk' => 'reference-preview-test', 'path' => 'sample.html'];
        $disk->put('sample.html', '<html><video src="old.mp4"></video><p>KEEP</p></html>');

        $service = $this->app->make(ReferencePreviewContent::class);
        $firstVersion = $service->version($file);
        $firstCache = $service->materialize($file);
        $secondCache = $service->materialize($file);

        $this->assertSame($firstCache, $secondCache);
        $this->assertStringNotContainsString('<video', $disk->get($firstCache['path']));
        $this->assertStringContainsString('KEEP', $disk->get($firstCache['path']));

        $disk->put('sample.html', '<html><p>UPDATED-CONTENT</p></html>');

        $this->assertNotSame($firstVersion, $service->version($file));
        $this->assertStringContainsString(
            'UPDATED-CONTENT',
            $disk->get($service->materialize($file)['path']),
        );
    }
}
