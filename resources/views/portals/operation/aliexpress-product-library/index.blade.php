@extends('portal.layout')

@php
    $t = fn ($key, $values = []) => __('operation_aliexpress_product_library.'.$key, $values);
    $title = $t('title');
    $action = route('operation.aliexpress-product-library.index');
@endphp
@section('page_title', $title)

@push('styles')
    <link rel="stylesheet" href="/css/frontend-list-template.css?v=20261125-1">
    <link rel="stylesheet" href="/css/operation-aliexpress-product-library.css?v=20261218-2">
@endpush

@section('content')
<section class="content-header"><h1>{{ $title }} <small>{{ $t('description') }}</small></h1></section>
<section class="content flt ae-library" data-ae-library data-layout="compact" data-user-id="{{ $user->getKey() }}"
         data-copied="{{ $t('copied') }}" data-copy-failed="{{ $t('copy_failed') }}"
         data-selected-text="{{ __('frontend_list_template.selected_records', ['count' => '__COUNT__']) }}">
    @if (session('library_error'))
        <div class="alert alert-danger" role="alert">{{ session('library_error') }}</div>
    @endif
    <section class="ae-placement-notice" aria-labelledby="ae-placement-notice-title">
        <h2 id="ae-placement-notice-title">{{ $t('placement_notice.title') }}</h2>
        <p>{{ $t('placement_notice.description') }}</p>
        <ul class="ae-placement-regions">
            @foreach ($t('placement_notice.regions') as $code => $region)
                <li>
                    <strong>{{ $region['name'] }}</strong>
                    <span lang="en">{{ $region['english'] }}</span>
                    <span class="ae-placement-region-code">{{ $code }}</span>
                </li>
            @endforeach
        </ul>
    </section>
    <form class="flt-card flt-filters" method="get" action="{{ $action }}" data-loading="region" data-loading-target="#ae-records">
        <input type="hidden" name="per_page" value="{{ $perPage }}">
        <div class="flt-filter-grid">
            <label>{{ __('frontend_list_template.keyword') }}
                <input type="search" name="keyword" value="{{ $filters['keyword'] }}" maxlength="191" placeholder="{{ $t('keyword_hint') }}">
            </label>
            <div role="group" aria-labelledby="ae-updated">
                <div class="flt-field-label" id="ae-updated">{{ $t('updated') }}</div>
                <div class="flt-time-range">
                    <input type="date" name="from" value="{{ $filters['from'] }}" aria-label="{{ __('frontend_list_template.start') }}">
                    <input type="date" name="to" value="{{ $filters['to'] }}" aria-label="{{ __('frontend_list_template.end') }}">
                </div>
            </div>
        </div>
        <div class="flt-filter-actions">
            <button class="flt-btn flt-primary" type="submit"><i class="fa fa-search" aria-hidden="true"></i>{{ __('frontend_list_template.query') }}</button>
            <a class="flt-btn" href="{{ $action }}" data-reset data-loading="region" data-loading-target="#ae-records">{{ __('frontend_list_template.reset') }}</a>
        </div>
    </form>
    <section class="flt-card flt-records" id="ae-records">
        <div class="flt-toolbar">
            <div class="flt-selection">
                <label><input type="checkbox" data-check-page @disabled($products->isEmpty())> {{ __('frontend_list_template.check_page') }}</label>
                <span>{{ __('frontend_list_template.records', ['count' => $products->total()]) }}</span>
                <span class="flt-toolbar-divider"></span>
                <span data-selected-count aria-live="polite">{{ __('frontend_list_template.selected_records', ['count' => 0]) }}</span>
                <button type="button" data-clear-selection disabled>{{ __('frontend_list_template.clear_selected') }}</button>
            </div>
        </div>
        <div class="flt-table-region">
            <div class="ae-results {{ $products->isEmpty() ? 'is-empty' : '' }}" tabindex="0" aria-label="{{ $title }}">
                @foreach ($products as $product)
                    @php
                        $detailUrl = route('operation.aliexpress-product-library.dialog', [$product['id'], 'detail']);
                        $publishUrl = route('operation.aliexpress-product-library.dialog', [$product['id'], 'publish']);
                        $count = $product['variants']->count();
                    @endphp
                    <article class="ae-group" data-group>
                        <div class="ae-group-head">
                            <input type="checkbox" data-product-id="{{ $product['id'] }}" aria-label="{{ __('frontend_list_template.check_record', ['id' => $product['name']]) }}">
                            @if ($product['image'])
                                <button type="button" class="ae-photo" data-zoom aria-label="{{ $t('zoom') }}">
                                    <img src="{{ $product['image'] }}" data-fallback="{{ $product['fallback'] }}" alt="{{ $product['name'] }}" loading="lazy" referrerpolicy="no-referrer">
                                </button>
                            @else
                                <span class="ae-photo ae-blank">{{ $t('no_image') }}</span>
                            @endif
                            <div class="ae-identity">
                                <div class="ae-name-line">
                                    <strong title="{{ $product['name'] }}">{{ $product['name'] }}</strong>
                                    <button type="button" class="ae-icon" data-copy="{{ $product['name'] }}" aria-label="{{ $t('copy_name') }}" title="{{ $t('copy_name') }}"><i class="fa fa-copy" aria-hidden="true"></i></button>
                                </div>
                                <div class="ae-facts">
                                    <button type="button" data-copy="{{ $product['number'] }}" title="{{ $t('copy_id') }}">{{ $t('item_id') }} {{ $product['number'] }} <i class="fa fa-copy" aria-hidden="true"></i></button>
                                    <span>{{ $t('sku_count', ['count' => $count]) }}</span>
                                    <span>{{ $t('updated') }} {{ $product['updated'] }}</span>
                                </div>
                            </div>
                            <div class="ae-range" title="{{ $t('range_hint') }}">
                                <span class="ae-state" data-quote="{{ $product['quote'] }}">{{ $t('quote_tabs.'.$product['quote']) }}</span>
                                @foreach ($product['ranges'] as $currency => $range)
                                    <strong>{{ $currency }} {{ $range }}</strong>
                                @endforeach
                            </div>
                            <div class="ae-group-actions">
                                <button type="button" class="flt-btn flt-primary" data-dialog-url="{{ $publishUrl }}" data-title="{{ $t('publish_title') }}" aria-haspopup="dialog"><i class="fa fa-upload" aria-hidden="true"></i>{{ $t('publish') }}</button>
                                <button type="button" class="flt-row-action" data-dialog-url="{{ $detailUrl }}" data-title="{{ $t('detail_title') }}" aria-haspopup="dialog">{{ $t('detail') }}</button>
                            </div>
                        </div>
                        <div class="ae-group-grid" hidden id="ae-grid-{{ $product['id'] }}">
                            <table>
                                <caption class="flt-sr-only">{{ $product['name'] }}</caption>
                                <thead><tr>
                                    <th scope="col">{{ $t('sku') }} / {{ $t('variant') }}</th>
                                    @foreach ($t('unit_cost') as $label)<th scope="col">{{ $label }}</th>@endforeach
                                </tr></thead>
                                <tbody>
                                @foreach ($product['variants'] as $variant)
                                    @php
                                        $cost = $variant['cost'];
                                        $missing = [];
                                        foreach (['original', 'shipping', 'tax'] as $key) {
                                            if ($cost[$key] === null) $missing[] = $t('unit_cost.'.$key);
                                        }
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="ae-sku-info">
                                                @if ($variant['image'])
                                                    <button type="button" class="ae-photo" data-zoom aria-label="{{ $t('zoom') }}">
                                                        <img src="{{ $variant['image'] }}" alt="{{ $variant['attribute'] }}" loading="lazy" referrerpolicy="no-referrer">
                                                    </button>
                                                @else
                                                    <span class="ae-photo ae-blank">{{ $t('no_image') }}</span>
                                                @endif
                                                <div>
                                                    <button type="button" class="ae-code" data-copy="{{ $variant['sku'] }}" title="{{ $t('copy_sku', ['sku' => $variant['sku']]) }}"><span>{{ $variant['sku'] }}</span><i class="fa fa-copy" aria-hidden="true"></i></button>
                                                    <small>{{ $variant['attribute'] }}</small>
                                                </div>
                                            </div>
                                        </td>
                                        <td data-label="{{ $t('unit_cost.original') }}">{{ $cost['original'] ?? '—' }}</td>
                                        <td data-label="{{ $t('unit_cost.shipping') }}">{{ $cost['shipping_pending'] ? '0.00（待核实）' : ($cost['shipping'] === '0.00' ? $t('free_shipping') : ($cost['shipping'] ?? '—')) }}</td>
                                        <td data-label="{{ $t('unit_cost.tax') }}">{{ $cost['tax'] ?? '—' }}</td>
                                        <td data-label="{{ $t('unit_cost.total') }}">
                                            @if ($missing)
                                                <span class="ae-state" tabindex="0" title="{{ $t('missing_costs', ['fields' => implode('、', $missing)]) }}">{{ $t('not_quoted') }}</span>
                                            @else
                                                <span class="ae-total" tabindex="0" title="{{ $t('cost_tip', $cost) }}">{{ $cost['total'] }} <small>{{ $cost['currency'] }}</small></span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="ae-group-tools">
                            <button type="button" class="flt-row-action" data-copy-group><i class="fa fa-copy" aria-hidden="true"></i> {{ $t('copy_all') }}</button>
                            <button type="button" class="flt-row-action" data-toggle-rows aria-controls="ae-grid-{{ $product['id'] }}"
                                data-expand="{{ $t('expand_rows') }}" data-collapse="{{ $t('collapse_rows') }}" aria-expanded="false">
                                {{ $t('expand_rows') }}
                            </button>
                        </div>
                    </article>
                @endforeach
            </div>
            @if ($products->isEmpty())
                <div class="flt-empty-host"><div class="flt-empty"><i class="fa fa-inbox" aria-hidden="true"></i>
                    <h4>{{ __('frontend_list_template.empty_title') }}</h4><p>{{ __('frontend_list_template.empty_hint') }}</p>
                </div></div>
            @endif
        </div>
        @include('portals.operation.aliexpress-product-library.partials.pagination')
    </section>

    <dialog class="flt-dialog ae-dialog" aria-labelledby="ae-title" data-dialog data-missing="{{ $t('missing') }}" data-failure="{{ __('frontend_list_template.record_load_failed') }}">
        <header>
            <h3 id="ae-title"></h3>
            <ol class="ae-steps" data-steps>
                @foreach (['edit_step', 'review_step', 'result_step'] as $key)
                    <li><span>{{ $loop->iteration }}</span>{{ $t($key) }}</li>
                @endforeach
            </ol>
            <button type="button" class="flt-icon-close" data-close aria-label="{{ __('frontend_list_template.close') }}">×</button>
        </header>
        <div class="flt-dialog-loading" role="status" data-loading-state><span class="flt-spinner"></span>{{ __('frontend_list_template.loading') }}</div>
        <div class="flt-dialog-load-error" role="alert" data-error hidden>
            <p></p><button type="button" class="flt-btn" data-retry>{{ __('frontend_list_template.reload_record') }}</button>
        </div>
        <div data-content></div>
        <div class="ae-feedback" role="status" hidden></div>
    </dialog>
    <dialog class="flt-dialog ae-viewer" aria-label="{{ $t('zoom') }}" data-viewer>
        <button type="button" class="flt-icon-close" data-close aria-label="{{ __('frontend_list_template.close') }}">×</button>
        <img alt="" referrerpolicy="no-referrer">
    </dialog>
    <div class="ae-feedback" role="status" hidden></div>
    <template data-image-missing><span class="ae-photo ae-blank">{{ $t('no_image') }}</span></template>
</section>
@endsection

@push('scripts')
    <script src="/js/operation-aliexpress-product-library.js?v=20261218-2"></script>
@endpush
