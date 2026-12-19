<?php

namespace App\Support;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReferencePreviewContent
{
    private const CACHE_VERSION = 'v5';

    public function revalidate(Request $request, StreamedResponse $response, array $source): StreamedResponse
    {
        // Called only after portal access, product visibility and source checks.
        $response->headers->set('Cache-Control', 'private, no-cache, must-revalidate');
        $response->setEtag($this->version($source).($request->boolean('light') ? '-light' : ''), true);
        $response->isNotModified($request);

        return $response;
    }

    /** @param array{disk:string,path:string} $file */
    public function version(array $file): string
    {
        return substr(hash('sha256', self::CACHE_VERSION.'|'.$this->sourceSignature($file)), 0, 16);
    }

    /** @param array{disk:string,path:string} $file
     *  @return array{disk:string,path:string}
     */
    public function materialize(array $file, bool $light = false): array
    {
        $disk = Storage::disk($file['disk']);
        $signature = $this->sourceSignature($file);
        $cachedPath = $file['path'].'.erp-reference-only-'.self::CACHE_VERSION.($light ? '-light' : '').'.html';
        $metaPath = $cachedPath.'.json';

        if ($this->cacheIsCurrent($disk, $cachedPath, $metaPath, $signature)) {
            return ['disk' => $file['disk'], 'path' => $cachedPath];
        }

        $html = $this->withoutVideos($this->readPreview($disk, $file['path'], $light));
        if (!$disk->put($cachedPath, $this->compressScreenshots($html))) {
            throw new \RuntimeException('Unable to cache reference preview.');
        }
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
            $file['sha256'] ?? '',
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

    // Discard inline video payloads before the HTML regexes see multi-MB attributes.
    private function readPreview(FilesystemAdapter $disk, string $path, bool $light): string
    {
        $stream = $disk->readStream($path);
        abort_unless(is_resource($stream), 404);
        $html = $tail = '';
        $skipping = false;
        // Some exports store a ZIP in a JS string or a data URL, outside video tags.
        $pattern = $light
            ? '~(?i:data:video/[\w.+-]{1,40};base64,)|(?<=["\x27\x60,])UEsDB[A-D](?=[a-zA-Z0-9+/]{8192})~'
            : '~data:video/[\w.+-]{1,40};base64,~i';
        $overlap = $light ? 8256 : 64;
        $omitted = false;
        try {
            while (!feof($stream)) {
                $chunk = fread($stream, 1024 * 1024);
                if ($chunk === false) {
                    throw new \RuntimeException('Unable to read reference preview.');
                }
                $chunk = $tail.$chunk;
                $tail = '';
                $offset = 0;
                while ($offset < strlen($chunk)) {
                    if ($skipping) {
                        if (!preg_match('~[^a-zA-Z0-9+/=\s]~', $chunk, $delimiter, PREG_OFFSET_CAPTURE, $offset)) {
                            break;
                        }
                        $offset = $delimiter[0][1];
                        $skipping = false;
                    }
                    if (!preg_match($pattern, $chunk, $match, PREG_OFFSET_CAPTURE, $offset)) {
                        // Keep enough bytes for a data URI header split across reads.
                        $end = max($offset, strlen($chunk) - $overlap);
                        $html .= substr($chunk, $offset, $end - $offset);
                        $tail = substr($chunk, $end);
                        break;
                    }
                    $html .= substr($chunk, $offset, $match[0][1] - $offset);
                    if (str_starts_with($match[0][0], 'UEsDB')) {
                        $omitted = true;
                    }
                    $offset = $match[0][1] + strlen($match[0][0]);
                    $skipping = true;
                }
            }
        } finally {
            fclose($stream);
        }

        $html .= $tail;
        if ($omitted) {
            $html .= <<<'HTML'
<script>
window.parent.postMessage('erp-reference-archive-deferred', '*');
document.addEventListener('click', function (event) {
    const link = event.target.closest('a');
    if (!link || !/\.zip\b/i.test(link.textContent + ' ' + link.download)) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    window.parent.postMessage('erp-reference-load-archive', '*');
}, true);
</script>
HTML;
        }

        return $html;
    }

    private function compressScreenshots(string $html): string
    {
        $limit = ini_parse_quantity(ini_get('memory_limit'));
        $required = 2 * strlen($html) + 96 * 1024 * 1024;
        if (!function_exists('imagewebp') || strlen($html) > 48 * 1024 * 1024
            || ($limit > 0 && $limit - memory_get_usage(true) < $required)) {
            return $html;
        }

        // Bound first-view encoding time on screenshot-heavy pages.
        $deadline = microtime(true) + 2;
        return preg_replace_callback('~\bsrc=(["\x27])data:image/png;base64,([a-zA-Z0-9+/=]++)\1~i', static function (array $match) use ($deadline): string {
            if (microtime(true) >= $deadline || strlen($match[2]) < 65536 || strlen($match[2]) > 12 * 1024 * 1024) {
                return $match[0];
            }
            $bytes = base64_decode($match[2], true);
            $size = $bytes ? @getimagesizefromstring($bytes) : false;
            if (!$size || $size[2] !== IMAGETYPE_PNG || $size[0] * $size[1] > 6000000 || str_contains($bytes, 'acTL')) {
                return $match[0];
            }
            $image = @imagecreatefromstring($bytes);
            if (!$image || !imageistruecolor($image)) {
                return $match[0];
            }
            ob_start();
            try {
                $encoded = @imagewebp($image, null, 90) ? ob_get_contents() : false;
            } finally {
                ob_end_clean();
            }
            if (!$encoded || strlen($encoded) >= strlen($bytes)) {
                return $match[0];
            }

            return 'src='.$match[1].'data:image/webp;base64,'.base64_encode($encoded).$match[1];
        }, $html) ?? $html;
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
