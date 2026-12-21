<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class AdvertisingScreenshots
{
    // Restore before Laravel's normal image, MIME and size checks. No client filenames or paths are used.
    public static function unpack(Request $request, string $group): Request
    {
        $marker = $request->input('_ad_shots');
        $rows = $request->input($group, []);
        $files = $request->file($group, []);
        if (!is_array($files)) self::fail();
        $received = collect($files)->filter(fn ($row) => isset($row['screenshot']))->count();

        if ($marker === null) {
            // An old tab may still submit individual files without a manifest.
            $limit = (int) ini_get('max_file_uploads');
            if (is_array($rows) && count($rows) > $limit && $received >= $limit) {
                self::fail('截图数量已达到单次上传上限，请刷新页面后重新提交。');
            }
            return $request;
        }

        $manifest = is_string($marker) ? json_decode($marker, true, 5) : null;
        if (is_int($manifest) && $manifest === $received && !$request->file('_ad_batches')) {
            return $request;
        }

        $batches = $request->file('_ad_batches', []);
        if ($received || !is_array($rows) || !is_array($manifest) || !$manifest || !is_array($batches)
            || count($batches) !== count($manifest)) {
            self::fail();
        }

        $streams = [];
        foreach ($manifest as $key => $entries) {
            $batch = $batches[$key] ?? null;
            if (!$batch instanceof UploadedFile || !$batch->isValid() || !is_array($entries) || !$entries) {
                self::fail();
            }
            $source = fopen($batch->getRealPath(), 'rb');
            if (!$source) self::fail();
            try {
                foreach ($entries as $entry) {
                    if (!is_array($entry) || !is_int($entry[0] ?? null) || !is_int($entry[1] ?? null)) {
                        self::fail();
                    }
                    [$index, $size] = $entry;
                    if (!is_array($rows[$index] ?? null) || isset($streams[$index]) || $size < 1) self::fail();
                    if ($size > 5 * 1024 * 1024) self::fail('每张广告截图不能超过 5MB。');
                    $tmp = tmpfile();
                    if (!$tmp || stream_copy_to_stream($source, $tmp, $size) !== $size || !fflush($tmp)) {
                        self::fail();
                    }
                    $streams[$index] = $tmp;
                    $files[$index]['screenshot'] = new UploadedFile(
                        stream_get_meta_data($tmp)['uri'], 'screenshot', null, UPLOAD_ERR_OK, true
                    );
                }
                if (ftell($source) !== $batch->getSize()) self::fail();
            } finally {
                fclose($source);
            }
        }

        // A fresh request avoids Laravel's previously cached convertedFiles.
        $restored = Request::createFrom($request);
        $restored->files->remove('_ad_batches');
        $restored->files->set($group, $files);
        // Keep tmpfile handles alive until validation and storage finish.
        $restored->attributes->set('_ad_shot_streams', $streams);
        return $restored;
    }

    public static function store(UploadedFile $file, string $directory, string $disk): string
    {
        $path = $file->store($directory, $disk);
        if (!$path) self::fail('广告截图写入失败，报表未保存，请稍后重试。');

        return $path;
    }

    private static function fail(string $message = '广告截图未完整上传，报表未保存。请检查截图大小并重新提交。'): never
    {
        throw ValidationException::withMessages(['screenshots' => $message]);
    }
}
