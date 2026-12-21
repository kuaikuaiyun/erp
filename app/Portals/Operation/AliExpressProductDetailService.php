<?php

namespace App\Portals\Operation;

use App\Models\AdminUser;
use App\Models\AliExpressSelectionProduct;
use App\Models\AliExpressSelectionSku;
use App\Portals\AliExpress\DropshipApiClient;
use DOMDocument;
use DOMNode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AliExpressProductDetailService
{
    private const LANG = 'operation_aliexpress_product_library.';
    private const LIMIT = 200000;
    private const DESCRIPTION_BLOCKS = ['p', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'div', 'table', 'thead', 'tbody', 'tr', 'th', 'td'];
    private const DESCRIPTION_DISCARD = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'svg', 'video', 'noscript', 'template', 'a'];
    private const BRAND_PATTERN = '(?:阿里巴巴\s*)?(?:全球\s*)?速\s*[卖賣]\s*通|ali[\s._-]*express';
    private const DESCRIPTION_SOURCE_PATTERN = '~(?:https?://|www\.)[^\s<>"，。；、]+|'
        .'(?://)?(?:[a-z0-9-]+\.)*(?:aliexpress\.[a-z.]+|alicdn\.com|aliexpress-media\.com|ali\.ski|aliex\.press)(?:[/?#][^\s<>"，。；、]*)?|'
        .'whats\s*app|wechat|telegram|[\w.+-]+@[\w.-]+\.\w+|(?<brand>'.self::BRAND_PATTERN.')~iu';

    public function __construct(private readonly DropshipApiClient $client)
    {
    }

    public static function catalogText(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('~(?:(?:https?:)?//)?(?:[\w-]+\.)*(?:aliexpress\.[a-z.]+|alicdn\.com|aliexpress-media\.com|ali\.ski|aliex\.press)(?:[/?#][^\s<>"，。]*)?~iu', '', $text);

        return trim(self::replaceBrand($text));
    }

    private static function replaceBrand(string $text): string
    {
        return preg_replace('~'.self::BRAND_PATTERN.'~iu', __(self::LANG.'title'), $text);
    }

    public function preview(AliExpressSelectionProduct $product, AdminUser $actor): array
    {
        $number = (string) $product->supplier_product_id;
        $payload = $this->client->call('aliexpress.ds.product.get', [
            'product_id' => $number, 'ship_to_country' => 'US',
            'target_currency' => 'USD', 'target_language' => 'EN',
        ]);
        $body = $payload['aliexpress_ds_product_get_response'] ?? $payload;
        $result = $body['result'] ?? [];
        $base = $result['ae_item_base_info_dto'] ?? [];
        if (!ctype_digit($number) || !empty($payload['error_response']) || (string) ($base['product_id'] ?? '') !== $number
            || (isset($base['product_status_type']) && strcasecmp($base['product_status_type'], 'onSelling') !== 0)) {
            $this->reject('fetch_failed');
        }

        $sources = $result['ae_multimedia_info_dto']['image_urls'] ?? [];
        $gallery = collect(is_string($sources) ? explode(';', $sources) : $sources)
            ->map(fn ($url) => AliExpressSelectionSku::supplierImageUrl($url))->filter()->unique()->values()->all();
        $supplier = [];
        foreach ($this->rows($result['ae_item_sku_info_dtos'] ?? [], 'ae_item_sku_info_d_t_o') as $row) {
            $supplier[(string) ($row['sku_id'] ?? '')][] = $row;
        }

        $variants = [];
        foreach ($product->skus as $sku) {
            $matches = $supplier[(string) $sku->supplier_sku] ?? [];
            $variants[$sku->id] = $this->variant($sku, count($matches) === 1 ? $matches[0] : []);
        }
        $inline = [];
        $description = $this->clean((string) ($base['detail'] ?? ''), $inline);
        $title = Str::limit(self::catalogText(strip_tags((string) ($base['subject'] ?? '')))
            ?: self::catalogText($product->name) ?: __(self::LANG.'title'), 255, '');
        $expires = now()->addMinutes(10)->timestamp;
        $snapshot = compact('number', 'gallery', 'variants', 'inline', 'description', 'expires');
        $token = $this->remember($actor, $product, 'preview', $snapshot);

        return compact('token', 'title', 'expires') + [
            'description' => $this->previewDescription($description, $inline),
            'gallery' => array_map([AliExpressProductImageProxy::class, 'url'], $gallery),
            'variants' => array_values(array_map(fn (array $row) => array_replace(array_diff_key($row, ['mapping' => true]), [
                'image' => AliExpressProductImageProxy::url($row['image']),
            ]), $variants)),
        ];
    }

    private function rows(mixed $value, string $wrapper): array
    {
        $items = $value[$wrapper] ?? $value;
        if (!is_array($items) || !$items) {
            return [];
        }

        return array_is_list($items) ? array_filter($items, 'is_array') : [$items];
    }

    private function variant(AliExpressSelectionSku $sku, array $row): array
    {
        $attr = (string) ($row['sku_attr'] ?? '');
        if ($attr === '' && str_contains((string) ($row['id'] ?? ''), ':')) {
            $attr = (string) $row['id'];
        }
        $options = [];
        $image = AliExpressSelectionSku::supplierImageUrl($row['sku_image'] ?? null);
        $invalid = false;
        foreach ($this->rows($row['ae_sku_property_dtos'] ?? [], 'ae_sku_property_d_t_o') as $prop) {
            $name = trim((string) ($prop['sku_property_name'] ?? ''));
            $value = trim((string) ($prop['sku_property_value'] ?? '')) ?: trim((string) ($prop['property_value_definition_name'] ?? ''));
            $name = self::catalogText($name);
            $value = self::catalogText($value);
            if ($name === '' || $value === '' || isset($options[$name])) {
                $invalid = true;
            }
            $options[$name] = $value;
            $image ??= AliExpressSelectionSku::supplierImageUrl($prop['sku_image'] ?? null);
        }
        if (!$options) {
            $options = [__(self::LANG.'style_option') => self::catalogText((string) $sku->attribute)];
        }
        if (count($options) > 3) {
            $options = [__(self::LANG.'style_option') => implode(' / ', $options)];
        }
        $stock = filter_var($row['sku_available_stock'] ?? null, FILTER_VALIDATE_INT);
        $reason = match (true) {
            !$this->validCode($sku) => 'invalid_sku',
            !$row, !ctype_digit((string) $sku->supplier_sku), blank($attr), $attr !== $sku->supplier_sku_attr => 'unmatched',
            $invalid, in_array('', $options, true), max(array_map('mb_strlen', $options)) > 255 => 'invalid_options',
            $stock === false, $stock <= 0 => 'no_stock',
            default => null,
        };

        return [
            'id' => $sku->id, 'sku' => $sku->sku, 'mapping' => $this->mapping($sku),
            'options' => $reason ? [] : $options, 'image' => $reason ? null : $image,
            'stock' => $reason ? 0 : $stock, 'reason' => $reason ? __(self::LANG.$reason) : null,
        ];
    }

    private function validCode(AliExpressSelectionSku $sku): bool
    {
        return $sku->is_enabled && $sku->sku === trim($sku->sku)
            && AliExpressSelectionSku::hasPrefix($sku->sku) && $sku->sku !== AliExpressSelectionSku::PREFIX
            && $sku->sku_key === AliExpressSelectionSku::keyFor($sku->sku);
    }

    private function mapping(AliExpressSelectionSku $sku): string
    {
        return hash('sha256', json_encode([$sku->sku, $sku->supplier_sku, $sku->supplier_sku_attr], JSON_THROW_ON_ERROR));
    }

    public function assertCurrent(AliExpressSelectionProduct $product, array $draft): void
    {
        $local = $product->skus->keyBy('id');
        foreach ($draft['variants'] as $variant) {
            $sku = $local->get($variant['id']);
            if ((string) $product->supplier_product_id !== $draft['number'] || !$sku || !$this->validCode($sku)
                || $this->mapping($sku) !== $variant['mapping']) {
                $this->reject('changed');
            }
        }
    }

    public function review(AliExpressSelectionProduct $product, AdminUser $actor, array $input): array
    {
        $snapshot = $this->recall($actor, $product, 'preview', $input['token']);
        $gallery = [];
        foreach ($input['gallery'] as $index) {
            $gallery[] = $snapshot['gallery'][$index] ?? $this->reject('invalid_image');
        }
        $variants = $seen = [];
        $keys = null;
        foreach ($input['variants'] as $item) {
            $row = $snapshot['variants'][$item['id']] ?? null;
            if (!$row || $row['reason'] || $item['quantity'] > $row['stock']) {
                $this->reject('invalid_selection');
            }
            $options = $row['options'];
            ksort($options);
            $identity = mb_strtolower(json_encode($options, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $keys ??= array_keys($options);
            if ($keys !== array_keys($options) || isset($seen[$identity])) {
                $this->reject('invalid_options');
            }
            $seen[$identity] = true;
            unset($row['stock'], $row['reason']);
            $row['image'] ??= $gallery[0];
            $variants[] = $row + ['quantity' => (int) $item['quantity'], 'price' => number_format((float) $item['price'], 2, '.', '')];
        }

        if (!array_key_exists('description', $snapshot)) {
            $this->reject('expired');
        }
        $description = $snapshot['description'];
        $inline = $snapshot['inline'];
        $title = self::catalogText(strip_tags($input['title']));
        if (mb_strlen($title) > 255) {
            $this->reject('invalid_input');
        }
        if (blank($title) || (blank(strip_tags($description)) && !$inline)) {
            $this->reject('incomplete');
        }
        $images = array_values(array_unique([...$gallery, ...array_column($variants, 'image'), ...$inline]));
        if (count($images) > 250) {
            $this->reject('too_many_images');
        }
        $draft = compact('title', 'description', 'images', 'variants') + [
            'number' => $snapshot['number'], 'expires' => $snapshot['expires'],
            'stores' => array_map('intval', $input['stores']), 'status' => $input['status'], 'currency' => $input['currency'],
        ];
        $this->assertCurrent($product, $draft);
        $ticket = $this->remember($actor, $product, 'review', $draft);

        return compact('ticket', 'title') + [
            'description' => $this->previewDescription($description, $inline),
            'images' => array_map([AliExpressProductImageProxy::class, 'url'], $images),
        ];
    }

    public function reviewed(AliExpressSelectionProduct $product, AdminUser $actor, string $ticket): array
    {
        $draft = $this->recall($actor, $product, 'review', $ticket);
        $this->assertCurrent($product, $draft);

        return $draft;
    }

    private function remember(AdminUser $actor, AliExpressSelectionProduct $product, string $step, array $state): string
    {
        $token = Str::random(48);
        if (!Cache::put("op-ae:$step:$actor->id:$product->id:$token", $state, $state['expires'] - now()->timestamp)) {
            $this->reject('expired');
        }

        return $token;
    }

    private function recall(AdminUser $actor, AliExpressSelectionProduct $product, string $step, string $token): array
    {
        $state = Cache::get("op-ae:$step:$actor->id:$product->id:$token");
        if (!$state || $state['expires'] <= now()->timestamp) {
            $this->reject('expired');
        }

        return $state;
    }

    private function previewDescription(string $description, array $images): string
    {
        $sources = [];
        foreach (array_unique($images) as $image) {
            $sources['src="'.e($image).'"'] = 'src="'.e(AliExpressProductImageProxy::url($image)).'" loading="lazy"';
        }

        return strtr($description, $sources);
    }

    // Rebuild from text and allowed elements. No input attributes survive except approved image sources.
    private function clean(string $html, array &$images): string
    {
        if (strlen($html) > self::LIMIT) {
            $this->reject('long_description');
        }
        $dom = new DOMDocument();
        $dom->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $body = $dom->getElementsByTagName('body')->item(0);
        $this->cleanDescriptionText($body);

        $walk = function (DOMNode $node) use (&$walk, &$images): string {
            if ($node->nodeType === XML_TEXT_NODE) {
                return e($node->textContent);
            }
            if ($node->nodeType !== XML_ELEMENT_NODE || in_array($node->nodeName, self::DESCRIPTION_DISCARD, true)) {
                return '';
            }
            $tag = $node->nodeName;
            if ($tag === 'img') {
                $url = AliExpressSelectionSku::supplierImageUrl($node->getAttribute('src') ?: $node->getAttribute('data-src'));
                if (!$url) {
                    return '';
                }
                $images[] = $url;
                return '<img src="'.e($url).'">';
            }
            if ($tag === 'br') {
                return '<br>';
            }
            $content = '';
            foreach ($node->childNodes as $child) {
                $content .= $walk($child);
            }

            return trim($content) !== '' && (in_array($tag, self::DESCRIPTION_BLOCKS, true) || in_array($tag, ['b', 'strong', 'em', 'i'], true))
                ? "<$tag>$content</$tag>" : $content;
        };

        return trim($walk($body));
    }

    private function cleanDescriptionText(DOMNode $body): void
    {
        $nodes = [];
        $flush = function () use (&$nodes): void {
            $this->cleanDescriptionRun($nodes);
            $nodes = [];
        };
        $visit = function (DOMNode $node) use (&$visit, &$nodes, $flush): void {
            if ($node->nodeType === XML_TEXT_NODE) {
                $nodes[] = $node;
                return;
            }
            if ($node->nodeType !== XML_ELEMENT_NODE || in_array($node->nodeName, self::DESCRIPTION_DISCARD, true)) {
                return;
            }

            $boundary = in_array($node->nodeName, self::DESCRIPTION_BLOCKS, true) || in_array($node->nodeName, ['br', 'img'], true);
            if ($boundary) {
                $flush();
            }
            foreach ($node->childNodes as $child) {
                $visit($child);
            }
            if ($boundary) {
                $flush();
            }
        };
        $visit($body);
        $flush();
    }

    /** @param list<DOMNode> $nodes */
    private function cleanDescriptionRun(array $nodes): void
    {
        $text = implode('', array_map(fn (DOMNode $node): string => $node->textContent, $nodes));
        if (!preg_match_all(self::DESCRIPTION_SOURCE_PATTERN, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL)) {
            return;
        }

        // Match across inline elements, then change only the matching bytes in each text node.
        $index = 0;
        $offset = 0;
        foreach ($nodes as $node) {
            $original = $node->textContent;
            $end = $offset + strlen($original);
            $cursor = $offset;
            $clean = '';
            while (isset($matches[$index]) && $matches[$index][0][1] < $end) {
                $match = $matches[$index];
                [$value, $start] = $match[0];
                if ($start >= $offset) {
                    $clean .= substr($original, $cursor - $offset, $start - $cursor);
                    if ($match['brand'][0] !== null) {
                        $clean .= __(self::LANG.'title');
                    }
                }
                $matchEnd = $start + strlen($value);
                $cursor = min($matchEnd, $end);
                if ($matchEnd > $end) {
                    break;
                }
                $index++;
            }
            $node->nodeValue = $clean.substr($original, $cursor - $offset);
            $offset = $end;
        }
    }

    private function reject(string $key): never
    {
        throw ValidationException::withMessages(['product' => __(self::LANG.$key)]);
    }
}
