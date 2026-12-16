@php
    $t = fn ($key, $values = []) => __('operation_aliexpress_product_library.'.$key, $values);
@endphp
<div data-product-dialog>
    @if ($publish)
        <div class="ae-publisher" data-publisher data-csrf="{{ csrf_token() }}"
             data-preview="{{ route('operation.aliexpress-product-library.preview', $product['id']) }}"
             data-review="{{ route('operation.aliexpress-product-library.review', $product['id']) }}"
             data-shopify="{{ route('operation.aliexpress-product-library.shopify', $product['id']) }}"
             data-i18n="{{ json_encode(__('operation_aliexpress_product_library.ui'), JSON_UNESCAPED_UNICODE) }}">
            <div class="ae-scroll" data-scroll>
                <div class="ae-source" data-source>
                    <span><i class="fa fa-info-circle" aria-hidden="true"></i> {{ $t('preview_hint') }}</span>
                    <button type="button" class="flt-row-action" data-refresh><i class="fa fa-refresh" aria-hidden="true"></i> {{ $t('refresh') }}</button>
                </div>
                <div data-workspace></div>
                <details class="ae-material ae-section" data-material>
                    <summary><i class="fa fa-copy" aria-hidden="true"></i> {{ $t('copy_material') }}</summary>
    @endif
    <div class="flt-dialog-content">
        <div class="ae-summary">
            @if ($product['image'])
                <button type="button" class="ae-photo" data-zoom aria-label="{{ $t('zoom') }}">
                    <img src="{{ $product['image'] }}" data-fallback="{{ $product['fallback'] }}" alt="{{ $product['name'] }}" referrerpolicy="no-referrer">
                </button>
            @else
                <span class="ae-photo ae-blank">{{ $t('no_image') }}</span>
            @endif
            <dl>
                @foreach (['name', 'number', 'url'] as $field)
                    <dt>{{ $t($field) }}</dt>
                    <dd>
                        <span>{{ $product[$field] ?? $t('unavailable') }}</span>
                        @if ($product[$field] !== null)
                            <button type="button" class="flt-row-action" data-copy="{{ $product[$field] }}">
                                <i class="fa fa-copy" aria-hidden="true"></i> {{ $t($field === 'url' ? 'copy_url' : 'copy') }}
                            </button>
                        @endif
                    </dd>
                @endforeach
                @unless ($publish)
                    <dt>{{ $t('created') }}</dt><dd>{{ $product['created'] }}</dd>
                    <dt>{{ $t('updated') }}</dt><dd>{{ $product['updated'] }}</dd>
                @endunless
            </dl>
        </div>
        <div class="ae-variant-heading">
            <strong>{{ $t('variants', ['count' => $product['variants']->count()]) }}</strong>
            @if ($publish)<span>{{ $t('publish_hint') }}</span>@endif
        </div>
        <div class="flt-table-scroll ae-variants ae-cost-detail">
            <table>
                <thead><tr>
                    @if ($publish)
                        <th scope="col" class="flt-check"><input type="checkbox" data-all-variants checked aria-label="{{ $t('select_all') }}"></th>
                    @endif
                    <th scope="col" class="ae-image-col">{{ $t('variant_image') }}</th>
                    <th scope="col">{{ $t('variant') }}</th>
                    <th scope="col">{{ $t('sku') }}</th>
                    @foreach ($t('unit_cost') as $label)
                        <th scope="col" class="ae-cost-col">{{ $label }}</th>
                    @endforeach
                    <th scope="col">{{ __('frontend_list_template.columns.actions') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($product['variants'] as $variant)
                    <tr>
                        @if ($publish)
                            <td><input type="checkbox" checked data-variant value="{{ $variant['sku'] }}"
                                data-line="{{ implode("\t", [$variant['sku'], $variant['attribute'], $variant['image']]) }}"
                                aria-label="{{ $variant['sku'] }}"></td>
                        @endif
                        <td>
                            @if ($variant['image'])
                                <button type="button" class="ae-photo" data-zoom aria-label="{{ $t('zoom') }}">
                                    <img src="{{ $variant['image'] }}" alt="{{ $variant['attribute'] }}" loading="lazy" referrerpolicy="no-referrer">
                                </button>
                            @else
                                <span class="ae-photo ae-blank">{{ $t('no_image') }}</span>
                            @endif
                        </td>
                        <td>{{ $variant['attribute'] }}</td>
                        <td class="ae-code">{{ $variant['sku'] }}</td>
                        @foreach ($t('unit_cost') as $key => $label)
                            <td class="{{ $key === 'total' ? 'ae-total' : '' }}">
                                {{ $variant['cost'][$key] ?? ($key === 'total' ? $t('not_quoted') : '—') }}
                                @if ($key === 'total')<small>{{ $variant['cost']['currency'] }}</small>@endif
                            </td>
                        @endforeach
                        <td><button type="button" class="flt-row-action" data-copy="{{ $variant['sku'] }}">{{ $t('copy') }}</button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
    <footer>
        @if ($publish)
            @include('portals.operation.aliexpress-product-library.partials.publish')
        @endif
        <button type="button" class="flt-btn" data-close>{{ __('frontend_list_template.close') }}</button>
    </footer>
    @if ($publish)
                </details>
            </div>
            <p class="ae-notice" data-notice role="status" hidden></p>
            <footer class="ae-controls">
                <div class="ae-context">
                    <span data-sell-count></span>
                    <button type="button" class="flt-row-action" data-back hidden><i class="fa fa-angle-left" aria-hidden="true"></i> {{ $t('back') }}</button>
                    <span data-finish-count hidden></span>
                </div>
                <button type="button" class="flt-btn" data-close data-exit>{{ __('frontend_list_template.close') }}</button>
                <button type="submit" class="flt-btn flt-primary" form="ae-publish-form" data-review-open hidden>{{ $t('review') }} <i class="fa fa-angle-right" aria-hidden="true"></i></button>
                <button type="button" class="flt-btn flt-primary" data-submit hidden></button>
                <button type="button" class="flt-btn flt-primary" data-again hidden><i class="fa fa-repeat" aria-hidden="true"></i> {{ $t('retry_failed') }}</button>
            </footer>
        </div>
    @endif
</div>
