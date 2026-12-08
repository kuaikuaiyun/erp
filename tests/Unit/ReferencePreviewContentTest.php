<?php

namespace Tests\Unit;

use App\Support\ReferencePreviewContent;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReferencePreviewContentTest extends TestCase
{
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
