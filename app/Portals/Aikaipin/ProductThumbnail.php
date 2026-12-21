<?php

namespace App\Portals\Aikaipin;

use App\Models\AikaipinProduct;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Throwable;

final class ProductThumbnail
{
    public static function version(AikaipinProduct $product, array $file): string
    {
        return preg_match('/^[a-f0-9]{64}$/iD', $file['sha256'] ?? '')
            ? $file['sha256']
            : sha1($file['path'].'|'.$file['size'].'|'.($product->updated_at?->getTimestamp() ?? 0));
    }

    public static function response(AikaipinProduct $product, int $index, array $file): ?Response
    {
        try {
            $key = self::version($product, $file);
            $path = 'aikaipin/product-thumbnails/'.$product->getKey().'/'.$index.'-'.$key.'.webp';
            $disk = Storage::disk('local');
            $bytes = $disk->exists($path) ? $disk->get($path) : null;
            if (!$bytes) {
                $source = Storage::disk($file['disk'])->get($file['path']);
                if (!$source) {
                    return null;
                }
                $image = (new ImageManager(new Driver()))->read($source);
                $image->scaleDown(width: 180, height: 180);
                $bytes = (string) $image->toWebp(78);
                $disk->put($path, $bytes);
            }

            return response($bytes, 200, [
                'Content-Type' => 'image/webp',
                'Cache-Control' => 'private, max-age=604800, immutable',
                'ETag' => '"'.$key.'"',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
