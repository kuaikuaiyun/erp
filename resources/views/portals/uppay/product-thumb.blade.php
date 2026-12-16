@if(preg_match('~^https?://~i', $image ?? ''))
    <button type="button" class="uppay-product-thumb" data-product-image-preview aria-label="{{ __('uppay_products.preview_image') }}">
        <img src="{{ $image }}" alt="{{ $title }}" width="42" height="42" loading="lazy" referrerpolicy="no-referrer">
    </button>
@endif
