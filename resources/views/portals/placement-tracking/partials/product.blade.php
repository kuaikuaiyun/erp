@php($imageRoute = $isAi ? 'aikaipin.product-library.images.show' : 'operation.ai-product-library.images.show')
<div class="placement-product">
    <div class="placement-product-thumb">
        @if($product['has_image'])
            <img src="{{ route($imageRoute, ['product'=>$product['id'], 'imageIndex'=>0, 'thumb'=>1]) }}" width="48" height="48" loading="lazy" decoding="async" alt="" onerror="this.hidden=true;this.nextElementSibling.hidden=false">
            <i class="fa fa-cube" hidden></i>
        @else
            <i class="fa fa-cube"></i>
        @endif
    </div>
    <div><strong>{{ $product['name'] }}</strong><div><code>{{ $product['code'] }}</code></div><small>{{ implode(' / ', $product['categories']) ?: '未分类' }}</small></div>
</div>
