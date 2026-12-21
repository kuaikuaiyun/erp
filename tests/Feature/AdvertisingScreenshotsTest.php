<?php

namespace Tests\Feature;

use App\Support\AdvertisingScreenshots;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdvertisingScreenshotsTest extends TestCase
{
    public function test_batched_images_keep_non_contiguous_row_keys_through_validation_and_storage(): void
    {
        $disk = Storage::fake('local');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $bytes = $manifest = $rows = [];
        foreach (range(0, 34) as $i) {
            $key = 2 * $i;
            $rows[$key] = ['account_number' => 'a'.$i];
            $bytes[$key] = $png.$i;
            $manifest[intdiv($i, 20)][] = [$key, strlen($bytes[$key])];
        }
        $rows[7] = ['existing_screenshot' => 'old.png'];
        foreach (['advertising', 'ads', 'entries'] as $group) {
            $files = array_map(fn ($batch) => UploadedFile::fake()->createWithContent(
                'screenshots.bin', implode('', $batch)
            ), array_chunk($bytes, 20));
            $request = Request::create('/', 'POST', [
                $group => $rows, '_ad_shots' => json_encode($manifest),
            ], [], ['_ad_batches' => $files]);
            $request->all();
            $request = AdvertisingScreenshots::unpack($request, $group);
            $request->validate(["$group.*.screenshot" => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
            $this->assertSame('old.png', $request->input("$group.7.existing_screenshot"));
            foreach ($bytes as $key => $image) {
                $file = $request->file("$group.$key.screenshot");
                $this->assertSame('png', $file->extension());
                $path = AdvertisingScreenshots::store($file, 'shots', 'local');
                $this->assertSame($image, $disk->get($path));
            }
        }
    }

    public function test_incomplete_or_invalid_uploads_are_rejected_before_saving(): void
    {
        foreach (['pending', '35', '[[[0,4]]]', '[[[0,2],[0,1]]]', '[[[1,3]]]', '[[[0,2]]]'] as $marker) {
            $request = Request::create('/', 'POST', ['ads' => [['account_number' => 'a']], '_ad_shots' => $marker],
                [], ['_ad_batches' => [UploadedFile::fake()->createWithContent('shots.bin', 'abc')]]);
            try {
                AdvertisingScreenshots::unpack($request, 'ads');
                $this->fail('Accepted invalid upload '.$marker);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('screenshots', $e->errors());
            }
        }
    }

    public function test_failed_storage_does_not_silently_save_an_empty_path(): void
    {
        $file = $this->mock(UploadedFile::class);
        $file->shouldReceive('store')->once()->andReturn(false);
        $this->expectException(ValidationException::class);
        AdvertisingScreenshots::store($file, 'shots', 'local');
    }

    public function test_single_image_does_not_require_packing(): void
    {
        $request = Request::create('/', 'POST', ['_ad_shots' => '1'], [], [
            'ads' => [4 => ['screenshot' => UploadedFile::fake()->createWithContent('a.png', 'x')]],
        ]);
        $this->assertSame($request, AdvertisingScreenshots::unpack($request, 'ads'));
    }
}
