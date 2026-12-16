@php
    $heading = implode("\n", array_filter([
        $t('material_heading', ['name' => $product['name'], 'number' => $product['number']]),
        $product['url'] ? $t('material_url', ['url' => $product['url']]) : null,
        $product['image'] ? $t('material_image', ['image' => $product['image']]) : null,
        $t('material_variants'),
    ]));
@endphp
<span data-variant-count aria-live="polite"></span>
<button type="button" class="flt-btn" data-copy-variants>{{ $t('copy_skus') }}</button>
<button type="button" class="flt-btn flt-primary" data-copy-material="{{ $heading }}">
    <i class="fa fa-copy" aria-hidden="true"></i>{{ $t('copy_material') }}
</button>
