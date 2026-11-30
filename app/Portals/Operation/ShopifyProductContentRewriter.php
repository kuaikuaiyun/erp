<?php

namespace App\Portals\Operation;

use DOMDocument;
use DOMElement;
use DOMXPath;

class ShopifyProductContentRewriter
{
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

        foreach ($xpath->query('//*[@src or @poster]') ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            if ($node->hasAttribute('poster')) {
                $this->appendHttpUrl($images, $node->getAttribute('poster'));
            }
            if (! $node->hasAttribute('src')) {
                continue;
            }

            $tag = strtolower($node->tagName);
            $isVideo = $tag === 'video'
                || ($tag === 'source' && strtolower((string) $node->parentNode?->nodeName) === 'video');
            $target = $isVideo ? $videos : $images;
            $this->appendHttpUrl($target, $node->getAttribute('src'));
            if ($isVideo) {
                $videos = $target;
            } else {
                $images = $target;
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
        foreach ($xpath->query('//a[@href]') ?: [] as $anchor) {
            if ($anchor instanceof DOMElement && $this->isProductUrl($anchor->getAttribute('href'))) {
                $anchor->setAttribute('href', $targetProductUrl);
            }
        }

        foreach ($xpath->query('//*[@src or @poster]') ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            foreach (['src', 'poster'] as $attribute) {
                if (! $node->hasAttribute($attribute)) {
                    continue;
                }
                $source = $this->normalizedUrl($node->getAttribute($attribute));
                if (isset($mediaUrlMap[$source])) {
                    $node->setAttribute($attribute, $mediaUrlMap[$source]);
                }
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

        return $this->innerHtml($document);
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
}
