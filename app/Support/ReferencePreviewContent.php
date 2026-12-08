<?php

namespace App\Support;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

class ReferencePreviewContent
{
    private const CACHE_VERSION = 'v3';

    /** @param array{disk:string,path:string} $file */
    public function version(array $file): string
    {
        return substr(hash('sha256', self::CACHE_VERSION.'|'.$this->sourceSignature($file)), 0, 16);
    }

    /** @param array{disk:string,path:string} $file
     *  @return array{disk:string,path:string}
     */
    public function materialize(array $file): array
    {
        $disk = Storage::disk($file['disk']);
        $signature = $this->sourceSignature($file);
        $cachedPath = $file['path'].'.erp-reference-only-'.self::CACHE_VERSION.'.html';
        $metaPath = $cachedPath.'.json';

        if ($this->cacheIsCurrent($disk, $cachedPath, $metaPath, $signature)) {
            return ['disk' => $file['disk'], 'path' => $cachedPath];
        }

        $html = $disk->get($file['path']);
        $disk->put($cachedPath, $this->withoutVideos($html));
        $disk->put($metaPath, json_encode([
            'source_signature' => $signature,
            'generated_at' => now()->toIso8601String(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return ['disk' => $file['disk'], 'path' => $cachedPath];
    }

    /** @param array{disk:string,path:string} $file */
    private function sourceSignature(array $file): string
    {
        $disk = Storage::disk($file['disk']);

        return implode('|', [
            $file['disk'],
            $file['path'],
            (string) $disk->size($file['path']),
            (string) $disk->lastModified($file['path']),
        ]);
    }

    private function cacheIsCurrent(
        FilesystemAdapter $disk,
        string $cachedPath,
        string $metaPath,
        string $signature,
    ): bool {
        if (! $disk->exists($cachedPath) || ! $disk->exists($metaPath)) {
            return false;
        }

        $meta = json_decode($disk->get($metaPath), true);

        return is_array($meta) && ($meta['source_signature'] ?? null) === $signature;
    }

    private function withoutVideos(string $html): string
    {
        $patterns = [
            '/<style\b[^>]*\bid\s*=\s*(["\'])erp-reference-(?:video|pointer-drag)-style\1[^>]*>.*?<\/style\s*>/is',
            '/<script\b[^>]*\bid\s*=\s*(["\'])erp-reference-video-script\1[^>]*>.*?<\/script\s*>/is',
            '/<video\b[^>]*>.*?<\/video\s*>/is',
            '/<video\b[^>]*\/\s*>/is',
            '/<(?:a|button|span|div)\b[^>]*\bclass\s*=\s*(["\'])[^"\']*\berp-(?:history-video-(?:download|name)|reference-video__(?:download|delete|foot|name|size))\b[^"\']*\1[^>]*>.*?<\/\s*(?:a|button|span|div)\s*>/is',
        ];

        return preg_replace($patterns, '', $html) ?? $html;
    }
}
