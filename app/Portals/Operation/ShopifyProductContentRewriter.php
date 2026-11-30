<?php

namespace App\Portals\Operation;

use DOMDocument;
use DOMElement;
use DOMXPath;

class ShopifyProductContentRewriter
{
    /** @var list<string> */
    private const MEDIA_URL_ATTRIBUTES = [
        'src',
        'poster',
        'data-src',
        'data-original',
        'data-lazy-src',
        'data-video-src',
    ];

    /** @return list<string> */
    public function scriptSources(string $html): array
    {
        $document = $this->document($html);
        if ($document === null) {
            return [];
        }

        $scripts = [];
        foreach ((new DOMXPath($document))->query('//script[@src]') ?: [] as $node) {
            if ($node instanceof DOMElement) {
                $this->appendHttpUrl($scripts, $node->getAttribute('src'));
            }
        }

        return array_values(array_unique($scripts));
    }

    /** @return array{images:list<string>,videos:list<string>} */
    public function mediaSources(string $html): array
    {
        $document = $this->document($html);
        if ($document === null) {
            return ['images' => [], 'videos' => []];
        }

        $xpath = new DOMXPath($document);
        $images = [];
        $videos = [];

        foreach ($xpath->query('//*[@src or @poster or @data-src or @data-original or @data-lazy-src or @data-video-src or @srcset or @data-srcset or @style]') ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($node->tagName);
            foreach (self::MEDIA_URL_ATTRIBUTES as $attribute) {
                if (! $node->hasAttribute($attribute)) {
                    continue;
                }
                // A product description can load a JavaScript detail-page
                // bundle through <script src="...">. It is an executable
                // dependency, not an image. Treating every `src` attribute as
                // an image makes the publisher download JavaScript and try to
                // decode it as JPEG, which then produces a false "description
                // media was not fully copied" failure.
                if ($tag === 'script' && $attribute === 'src') {
                    continue;
                }
                $isVideo = $attribute !== 'poster' && ($tag === 'video'
                    || ($tag === 'source' && strtolower((string) $node->parentNode?->nodeName) === 'video')
                    || str_contains($attribute, 'video'));
                $target = $isVideo ? $videos : $images;
                $this->appendHttpUrl($target, $node->getAttribute($attribute));
                if ($isVideo) {
                    $videos = $target;
                } else {
                    $images = $target;
                }
            }
            foreach (['srcset', 'data-srcset'] as $attribute) {
                if ($node->hasAttribute($attribute)) {
                    foreach ($this->urlsFromSrcset($node->getAttribute($attribute)) as $url) {
                        $this->appendHttpUrl($images, $url);
                    }
                }
            }
            if ($node->hasAttribute('style')) {
                foreach ($this->urlsFromCss($node->getAttribute('style')) as $url) {
                    $this->appendHttpUrl($images, $url);
                }
            }
        }

        // CSV descriptions often keep Shopify CDN media in href/custom data
        // attributes, <style> blocks or JSON escaped strings. Scan the full
        // HTML as a fallback so every copied asset is included in the mapping.
        foreach ($this->urlsFromText($html) as $url) {
            if ($this->isVideoUrl($url)) {
                $this->appendHttpUrl($videos, $url);
            } elseif ($this->isImageUrl($url)) {
                $this->appendHttpUrl($images, $url);
            }
        }

        return [
            'images' => array_values(array_unique($images)),
            'videos' => array_values(array_unique($videos)),
        ];
    }

    /**
     * @param  array<string,string>  $mediaUrlMap  Original URL => Shopify CDN URL.
     * @param  list<string>  $migratedVideoUrls  Videos copied into the Shopify product gallery.
     */
    public function rewrite(
        string $html,
        string $targetProductUrl,
        array $mediaUrlMap = [],
        array $migratedVideoUrls = [],
    ): string {
        $document = $this->document($html);
        if ($document === null) {
            return $html;
        }

        $xpath = new DOMXPath($document);
        $sourceStoreHosts = [];
        foreach ($xpath->query('//a[@href]') ?: [] as $anchor) {
            if (! $anchor instanceof DOMElement || ! $this->isStorefrontUrl($anchor->getAttribute('href'))) {
                continue;
            }
            $host = $this->urlHost($anchor->getAttribute('href'));
            if ($host !== '') {
                $sourceStoreHosts[$host] = true;
            }
        }
        foreach ($xpath->query('//a[@href]') ?: [] as $anchor) {
            if (! $anchor instanceof DOMElement) {
                continue;
            }
            $href = $anchor->getAttribute('href');
            if ($this->isStorefrontUrl($href) || isset($sourceStoreHosts[$this->urlHost($href)])) {
                $anchor->setAttribute('href', $this->targetStoreUrl($href, $targetProductUrl));
            }
        }

        foreach ($xpath->query('//*[@src or @poster or @data-src or @data-original or @data-lazy-src or @data-video-src or @srcset or @data-srcset or @style]') ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            foreach (self::MEDIA_URL_ATTRIBUTES as $attribute) {
                if (! $node->hasAttribute($attribute)) {
                    continue;
                }
                $source = $this->normalizedUrl($node->getAttribute($attribute));
                if (isset($mediaUrlMap[$source])) {
                    $node->setAttribute($attribute, $mediaUrlMap[$source]);
                }
            }
            foreach (['srcset', 'data-srcset'] as $attribute) {
                if ($node->hasAttribute($attribute)) {
                    $node->setAttribute($attribute, $this->replaceMappedUrls($node->getAttribute($attribute), $mediaUrlMap));
                }
            }
            if ($node->hasAttribute('style')) {
                $node->setAttribute('style', $this->replaceMappedUrls($node->getAttribute('style'), $mediaUrlMap));
            }
        }

        $migrated = array_fill_keys($migratedVideoUrls, true);
        foreach ($xpath->query('//video') ?: [] as $video) {
            if (! $video instanceof DOMElement || ! $this->nodeUsesAnyUrl($video, $migrated)) {
                continue;
            }
            // The copied video is displayed by Shopify's native product-media
            // gallery. Removing the old embed prevents the source shop from
            // remaining a runtime dependency.
            $video->parentNode?->removeChild($video);
        }

        // Also replace URLs inside <style>, scripts, JSON and custom attributes
        // that aren't represented by the common DOM media attributes above.
        return $this->replaceMappedUrls($this->innerHtml($document), $mediaUrlMap);
    }

    private function document(string $html): ?DOMDocument
    {
        if (trim($html) === '') {
            return null;
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8"><div id="erp-shopify-description-root">'.$html.'</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $loaded ? $document : null;
    }

    private function innerHtml(DOMDocument $document): string
    {
        $root = (new DOMXPath($document))->query('//*[@id="erp-shopify-description-root"]')?->item(0);
        if (! $root instanceof DOMElement) {
            return '';
        }

        $html = '';
        foreach ($root->childNodes as $child) {
            $html .= $document->saveHTML($child);
        }

        return $html;
    }

    /** @param list<string> $urls */
    private function appendHttpUrl(array &$urls, string $value): void
    {
        $url = $this->normalizedUrl($value);
        if (filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            $urls[] = $url;
        }
    }

    private function isProductUrl(string $value): bool
    {
        $path = (string) parse_url($this->normalizedUrl($value), PHP_URL_PATH);

        return $path !== '' && preg_match('~(?:^|/)products/[^/]+~i', $path) === 1;
    }

    private function isStorefrontUrl(string $value): bool
    {
        if ($this->isProductUrl($value)) {
            return true;
        }
        $url = $this->normalizedUrl($value);
        $host = (string) parse_url($url, PHP_URL_HOST);
        $path = (string) parse_url($url, PHP_URL_PATH);

        return $host !== ''
            && preg_match('~(?:^/)(?:collections|pages|blogs|policies|cart|search)(?:/|$)~i', $path) === 1;
    }

    private function targetStoreUrl(string $sourceUrl, string $targetProductUrl): string
    {
        if ($this->isProductUrl($sourceUrl)) {
            return $targetProductUrl;
        }

        $target = parse_url($this->normalizedUrl($targetProductUrl));
        if (! is_array($target) || empty($target['host'])) {
            return $targetProductUrl;
        }

        $source = parse_url($this->normalizedUrl($sourceUrl));
        $path = is_array($source) ? (string) ($source['path'] ?? '/') : '/';
        $path = $path === '' ? '/' : '/'.ltrim($path, '/');
        $query = is_array($source) && filled($source['query'] ?? null) ? '?'.$source['query'] : '';
        $fragment = is_array($source) && filled($source['fragment'] ?? null) ? '#'.$source['fragment'] : '';
        $port = filled($target['port'] ?? null) ? ':'.$target['port'] : '';

        return strtolower((string) ($target['scheme'] ?? 'https')).'://'.$target['host'].$port.$path.$query.$fragment;
    }

    /** @param array<string,bool> $urls */
    private function nodeUsesAnyUrl(DOMElement $node, array $urls): bool
    {
        if ($urls === []) {
            return false;
        }
        if ($node->hasAttribute('src') && isset($urls[$this->normalizedUrl($node->getAttribute('src'))])) {
            return true;
        }
        foreach ($node->getElementsByTagName('source') as $source) {
            if ($source instanceof DOMElement
                && isset($urls[$this->normalizedUrl($source->getAttribute('src'))])) {
                return true;
            }
        }

        return false;
    }

    private function normalizedUrl(string $value): string
    {
        $url = html_entity_decode(trim($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return str_starts_with($url, '//') ? 'https:'.$url : $url;
    }

    private function urlHost(string $value): string
    {
        return strtolower((string) parse_url($this->normalizedUrl($value), PHP_URL_HOST));
    }

    /** @return list<string> */
    private function urlsFromSrcset(string $value): array
    {
        return collect(explode(',', $value))
            ->map(fn (string $candidate): string => trim((string) preg_split('/\s+/', trim($candidate), 2)[0]))
            ->filter()
            ->values()
            ->all();
    }

    /** @return list<string> */
    private function urlsFromCss(string $value): array
    {
        preg_match_all('~url\(\s*[\'\"]?([^\'\")]+)~i', $value, $matches);

        return array_values(array_filter(array_map('trim', $matches[1] ?? [])));
    }

    /** @return list<string> */
    private function urlsFromText(string $value): array
    {
        $decoded = str_replace('\\/', '/', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        preg_match_all('~(?:https?:)?//[^\s<>"\']+~i', $decoded, $matches);

        return collect($matches[0] ?? [])
            ->map(fn (string $url): string => rtrim($url, "\\t\\n\\r\\0\\x0B),;]}"))
            ->filter()
            ->map(fn (string $url): string => $this->normalizedUrl($url))
            ->unique()
            ->values()
            ->all();
    }

    private function isImageUrl(string $url): bool
    {
        return preg_match('~\.(?:jpe?g|png|gif|webp|avif|bmp|svg)(?:$|[?#])~i', $url) === 1;
    }

    private function isVideoUrl(string $url): bool
    {
        return preg_match('~\.(?:mp4|m4v|mov|webm|ogv|ogg)(?:$|[?#])~i', $url) === 1;
    }

    /** @param array<string,string> $urlMap */
    private function replaceMappedUrls(string $value, array $urlMap): string
    {
        foreach ($urlMap as $source => $target) {
            $escapedSource = str_replace('/', '\\/', $source);
            $value = str_replace([
                $source,
                htmlspecialchars($source, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                $escapedSource,
                htmlspecialchars($escapedSource, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            ], $target, $value);
        }

        return $value;
    }
}
