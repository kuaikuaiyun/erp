@php
    $t = fn ($key, $values = []) => __('operation_aliexpress_product_library.'.$key, $values);
@endphp
<div data-editor>
    @if ($failure)
        <p class="ae-warning ae-section">{{ $failure }}</p>
    @endif
    <section class="ae-section">
        <div class="ae-bar">
            <h4>{{ $t('stores') }}</h4>
            <span class="ae-count" data-shop-count></span>
            <div class="ae-search">
                <i class="fa fa-search" aria-hidden="true"></i>
                <input type="search" data-store-filter placeholder="{{ $t('store_search') }}" aria-label="{{ $t('store_search') }}">
            </div>
        </div>
        <div class="ae-stores">
            @forelse ($stores as $store)
                @php
                    $result = $store['result'];
                @endphp
                <div data-store-row>
                    <label>
                        <i class="ae-shop-icon fa fa-shopping-bag" aria-hidden="true"></i>
                        <span>
                            <strong>{{ $store['name'] }}</strong>
                            @if ($store['domain'] !== $store['name'])<small>{{ $store['domain'] }}</small>@endif
                        </span>
                        <input type="checkbox" value="{{ $store['id'] }}" data-store
                               data-name="{{ $store['name'] }}" data-domain="{{ $store['domain'] }}"
                               @disabled(!$preview || ($result['locked'] ?? false))>
                    </label>
                    @if ($result)
                        <div class="ae-history">
                            <span>{{ $result['message'] }}</span>
                            @if ($result['url'])
                                <a href="{{ $result['url'] }}" rel="noopener noreferrer" target="_blank">{{ $t('ui.admin') }}</a>
                            @endif
                            @if ($result['resume'])
                                <button type="button" class="flt-row-action" data-resume="{{ json_encode($result, JSON_UNESCAPED_UNICODE) }}">{{ $t('ui.resume') }}</button>
                            @endif
                        </div>
                    @endif
                </div>
            @empty
                <span>{{ $t('no_store') }}</span>
            @endforelse
            <span data-no-matches hidden>{{ $t('no_matches') }}</span>
        </div>
        @if ($preview)
            <div class="ae-fields">
                <label>{{ $t('publish_mode') }}
                    <select form="ae-publish-form" data-mode>
                        <option value="DRAFT">{{ $t('ui.DRAFT') }}</option>
                        <option value="ACTIVE">{{ $t('ui.ACTIVE') }}</option>
                    </select>
                </label>
                <label>{{ $t('currency') }}
                    <input form="ae-publish-form" type="text" data-currency value="USD" maxlength="3" required pattern="[a-zA-Z]{3}" autocomplete="off">
                </label>
                <span class="ae-hint">{{ $t('currency_hint') }}</span>
            </div>
        @endif
    </section>
    @if ($preview)
        <form id="ae-publish-form" data-form data-loading="off" data-token="{{ $preview['token'] }}">
            <section class="ae-section">
                <div class="ae-bar">
                    <h4>{{ $t('product_section') }}</h4>
                    <button class="flt-row-action ae-end" data-restore type="button"><i class="fa fa-undo" aria-hidden="true"></i> {{ $t('restore') }}</button>
                </div>
                <label class="ae-field">{{ $t('shop_title') }}
                    <textarea data-title required maxlength="255" rows="2" aria-label="{{ $t('shop_title') }}">{{ $preview['title'] }}</textarea>
                </label>
                <div class="ae-bar ae-subhead">
                    <strong>{{ $t('gallery') }}</strong>
                    <span class="ae-count" data-photo-count></span>
                    <span class="ae-hint">{{ $t('gallery_hint') }}</span>
                </div>
                <div class="ae-gallery" data-gallery>
                    @forelse ($preview['gallery'] as $index => $image)
                        <div data-tile>
                            <button type="button" class="ae-photo" data-zoom aria-label="{{ $t('zoom') }}">
                                <img src="{{ $image }}" referrerpolicy="no-referrer" alt="" loading="lazy">
                            </button>
                            <span class="ae-cover" data-cover hidden>{{ $t('cover') }}</span>
                            <div class="ae-tile-tools">
                                <input type="checkbox" value="{{ $index }}" data-photo checked aria-label="{{ $t('image') }} {{ $index + 1 }}">
                                <button type="button" class="flt-row-action" data-left aria-label="{{ $t('left') }}"><i class="fa fa-angle-left" aria-hidden="true"></i></button>
                                <button type="button" class="flt-row-action" data-right aria-label="{{ $t('right') }}"><i class="fa fa-angle-right" aria-hidden="true"></i></button>
                            </div>
                        </div>
                    @empty
                        <span class="ae-warning">{{ $t('invalid_image') }}</span>
                    @endforelse
                </div>
                <div class="ae-bar ae-subhead">
                    <strong>{{ $t('shop_description') }}</strong>
                    <div class="ae-switch ae-end">
                        <button type="button" data-html-edit aria-pressed="true">{{ $t('edit_html') }}</button>
                        <button type="button" data-html-preview aria-pressed="false">{{ $t('preview_html') }}</button>
                    </div>
                </div>
                <textarea data-description required maxlength="200000" rows="5" aria-label="{{ $t('shop_description') }}">{{ $preview['description'] }}</textarea>
                <div data-html-output hidden>
                    <p class="ae-hint">{{ $t('preview_note') }}</p>
                    <div class="ae-rendered" data-local-preview></div>
                </div>
            </section>
            <section class="ae-section">
                <div class="ae-bar">
                    <h4>{{ $t('price_section') }}</h4>
                    <span class="ae-count">{{ count($preview['variants']) }}</span>
                    <div class="ae-batch ae-end">
                        <input type="number" min="0.01" max="99999999.99" step="0.01" data-batch placeholder="{{ $t('batch_price') }}" aria-label="{{ $t('batch_price') }}">
                        <button type="button" class="flt-btn" data-apply>{{ $t('apply_price') }}</button>
                    </div>
                </div>
                <div class="ae-price-settings">
                    <label>{{ $t('pricing.share') }}
                        <input type="number" data-cost-share min="0.01" max="100" step="0.01" required value="{{ $pricing['costShare'] }}"> %
                    </label>
                    <label>{{ $t('pricing.discount') }}
                        <input type="number" data-discount min="0" max="99.99" step="0.01" required value="{{ $pricing['discount'] }}"> %
                    </label>
                    <small>{{ $t('pricing.hint') }}</small>
                    <small class="ae-warning" data-rate-error hidden>{{ $t('pricing.invalid') }}</small>
                </div>
                <details class="ae-formula" open>
                    <summary>
                        <strong>{{ $t('formula.title') }}</strong>
                        <b>{{ $t('formula.rate', ['rate' => $rate]) }}</b>
                        {{ $t('formula.region') }}
                    </summary>
                    <label class="ae-calc-picker">{{ $t('formula.choose') }}
                        <select data-calc-picker>
                            @foreach ($preview['variants'] as $row)
                                <option value="{{ $row['id'] }}">{{ $row['sku'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    @foreach ($preview['variants'] as $row)
                        @php
                            $cost = $costs[$row['id']];
                            $check = $cost['check'];
                            $unit = $cost['currency'];
                            $blank = $t('not_quoted');
                        @endphp
                        <div data-calc="{{ $row['id'] }}" data-total="{{ $cost['total'] }}" data-unit="{{ $unit }}" @if (!$loop->first) hidden @endif>
                            <div class="ae-cost-wrap">
                                <table class="ae-table ae-ledger" aria-label="{{ $row['sku'] }}">
                                    <thead><tr>
                                        <th>{{ $t('formula.item') }}</th>
                                        <th>{{ $t('formula.basis') }}</th>
                                        <th>{{ $t('formula.amount', ['unit' => $unit]) }}</th>
                                    </tr></thead>
                                    <tbody>
                                        <tr>
                                            <td>{{ $t('formula.product') }}</td>
                                            <td>{{ $t('formula.source') }}</td>
                                            <td>{{ $cost['original'] ?? $blank }}</td>
                                        </tr>
                                        @if ($check)
                                            <tr class="ae-reference">
                                                <td>{{ $t($check['price'] < $cost['original'] ? 'formula.discount' : 'formula.base') }}</td>
                                                <td>{{ $t('formula.reference') }}</td>
                                                <td>{{ $check['price'] }}</td>
                                            </tr>
                                        @endif
                                        <tr>
                                            <td>{{ $t('unit_cost.shipping') }}</td>
                                            <td>{{ $t('formula.route') }}</td>
                                            <td>{{ $cost['shipping'] === '0.00' ? $t('formula.free') : ($cost['shipping'] ?? $blank) }}</td>
                                        </tr>
                                        <tr>
                                            <td>{{ $t('unit_cost.tax') }}</td>
                                            <td>
                                                @if ($check)
                                                    ({{ $check['price'] }} + {{ $cost['shipping'] }}) × {{ $rate }}% =
                                                    @if ($check['rounding']){{ $check['raw'] }} ≈ @endif
                                                    {{ $check['rounded'] }}
                                                    @if ($check['different'])<div class="ae-warning">{{ $t('formula.different') }}</div>@endif
                                                @else
                                                    {{ $t('formula.missing') }}
                                                @endif
                                            </td>
                                            <td>{{ $cost['tax'] ?? $blank }}</td>
                                        </tr>
                                        <tr class="ae-ledger-total">
                                            <td>{{ $t('formula.total') }}</td>
                                            <td>{{ $cost['original'] ?? '—' }} + {{ $cost['shipping'] ?? '—' }} + {{ $cost['tax'] ?? '—' }} = {{ $cost['total'] ?? $blank }}</td>
                                            <td>{{ $cost['total'] ?? $blank }}</td>
                                        </tr>
                                        <tr>
                                            <td>{{ $t('pricing.subscription') }}</td>
                                            <td>{{ $cost['total'] ?? '—' }} ÷ <span data-share-label>{{ $pricing['costShare'] }}</span>%</td>
                                            <td data-subscription>{{ $cost['subscription'] ?? '—' }}</td>
                                        </tr>
                                        <tr class="ae-ledger-total">
                                            <td>{{ $t('pricing.original') }}</td>
                                            <td><span data-subscription>{{ $cost['subscription'] ?? '—' }}</span> ÷ (1 − <span data-discount-label>{{ $pricing['discount'] }}</span>%)</td>
                                            <td data-original-price>{{ $cost['originalPrice'] ?? '—' }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div class="ae-prefill">
                                <strong>{{ $t('formula.prefill') }}</strong>
                                <span data-suggested @if (!$cost['prefill'] || $unit !== 'USD') hidden @endif>
                                    {{ $t('formula.manual') }} <strong data-suggested-value>{{ $cost['prefill'] }} {{ $unit }}</strong>
                                </span>
                                <span class="ae-warning" data-mismatch hidden>{{ $t('foreign_price') }}</span>
                                <span class="ae-warning" data-unpriced hidden>{{ $t('formula.unavailable') }}</span>
                            </div>
                        </div>
                    @endforeach
                    <details class="ae-rules">
                        <summary>{{ $t('formula.rules') }}</summary>
                        <div>{{ $t('formula.freight') }}</div>
                        <div>{{ $t('formula.example') }} MIN(1.99, 3.25, 5.60) = 1.99 USD</div>
                        <div>{{ $t('unit_cost.tax') }} = {{ $t('formula.rule', ['rate' => $rate]) }}</div>
                        <div>{{ $t('cost_formula') }}</div>
                        <div>{{ $t('pricing.rule') }}</div>
                        <div>{{ $t('cost_hint') }}</div>
                    </details>
                </details>
                <div class="ae-price-scroll">
                    <table class="ae-table ae-pricing">
                        <thead><tr>
                            <th><label><input type="checkbox" data-every aria-label="{{ $t('select_all') }}"><span>{{ $t('select_all') }}</span></label></th>
                            <th>{{ $t('variant_image') }}</th>
                            <th>{{ $t('sku') }} / {{ $t('variant') }}</th>
                            @foreach (['original', 'shipping', 'tax'] as $key)
                                <th class="ae-breakdown">{{ $t('unit_cost.'.$key) }}</th>
                            @endforeach
                            <th>{{ $t('stock') }}</th><th>{{ $t('quantity') }}</th>
                            <th>{{ $t('price') }} <span data-price-currency></span></th>
                        </tr></thead>
                        <tbody>
                        @foreach ($preview['variants'] as $row)
                            @php($cost = $costs[$row['id']])
                            <tr>
                                <td><input type="checkbox" data-sell value="{{ $row['id'] }}" data-sku="{{ $row['sku'] }}" data-image="{{ $row['image'] }}"
                                           @checked(!$row['reason']) @disabled($row['reason']) aria-label="{{ $row['sku'] }}"></td>
                                <td>
                                    @if ($row['image'])
                                        <button type="button" class="ae-photo" data-zoom aria-label="{{ $t('zoom') }}">
                                            <img alt="" src="{{ $row['image'] }}" loading="lazy" referrerpolicy="no-referrer">
                                        </button>
                                    @else
                                        <small>{{ $row['reason'] ? '—' : $t('use_cover') }}</small>
                                    @endif
                                </td>
                                <td>
                                    <div class="ae-sku-line">
                                        <span class="ae-code">{{ $row['sku'] }}</span>
                                        <button type="button" class="flt-row-action" data-copy="{{ $row['sku'] }}" aria-label="{{ $t('copy_sku', ['sku' => $row['sku']]) }}"><i class="fa fa-copy" aria-hidden="true"></i></button>
                                    </div>
                                    @foreach ($row['options'] as $name => $value)
                                        <small>{{ $name }} · {{ $value }}</small>
                                    @endforeach
                                    @if ($row['reason'])<span class="ae-warning">{{ $row['reason'] }}</span>@endif
                                    <div class="ae-equation">
                                        <span>{{ $cost['original'] ?? '—' }}<em>（{{ $t('formula.original') }}）</em></span>
                                        <span>+ {{ $cost['shipping'] ?? '—' }}<em>（{{ $t('unit_cost.shipping') }}）</em></span>
                                        <span>+ {{ $cost['tax'] ?? '—' }}<em>（{{ $t('unit_cost.tax') }}）</em></span>
                                        <span>= <strong>{{ $cost['total'] === null ? $t('not_quoted') : $cost['total'].' '.$cost['currency'] }}</strong><em>（{{ $t('formula.total') }}）</em></span>
                                    </div>
                                </td>
                                @foreach (['original', 'shipping', 'tax'] as $key)
                                    <td class="ae-breakdown">{{ $cost[$key] ?? '—' }}</td>
                                @endforeach
                                @if ($row['reason'])
                                    <td colspan="3">—</td>
                                @else
                                    <td data-caption="{{ $t('stock') }}">{{ $row['stock'] }}</td>
                                    <td data-caption="{{ $t('quantity') }}"><input data-quantity required type="number" min="1" max="{{ $row['stock'] }}" value="{{ $row['stock'] }}" aria-label="{{ $t('quantity') }}"></td>
                                    <td data-caption="{{ $t('price') }}">
                                        <input data-price required type="number" min="0.01" max="99999999.99" step="0.01" aria-label="{{ $t('price') }}"
                                               data-price-id="{{ $row['id'] }}" data-unit="{{ $cost['currency'] }}"
                                               value="{{ $cost['currency'] === 'USD' ? $cost['prefill'] : '' }}">
                                        <button type="button" class="flt-row-action" data-restore-price hidden title="{{ $t('pricing.override') }}">{{ $t('pricing.restore') }}</button>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </form>
    @endif
</div>
<div data-confirm hidden>
    <section class="ae-section ae-overview">
        <div class="ae-meta">
            <span class="ae-mode" data-final-mode></span>
            <span data-final-currency></span>
            <span data-final-shops></span>
            <span data-final-count></span>
        </div>
        <div class="ae-product">
            <div data-main-image></div>
            <div class="ae-product-info">
                <h4 data-final-title></h4>
                <div class="ae-thumbnails">
                    <div data-final-images></div>
                    <button type="button" data-more-images aria-expanded="false" aria-label="{{ $t('ui.show_images') }}" hidden></button>
                </div>
            </div>
        </div>
        <div class="ae-extra-images" data-extra-images hidden></div>
        <details class="ae-description" data-final-description>
            <summary>
                <strong>{{ $t('shop_description') }}</strong>
                <span class="ae-expand">{{ $t('expand_body') }}</span>
                <span class="ae-collapse">{{ $t('collapse_body') }}</span>
                <i class="fa fa-angle-down" aria-hidden="true"></i>
            </summary>
            <div class="ae-rendered" data-final-body></div>
        </details>
        <p class="ae-hint" data-recovery hidden>{{ $t('ui.recovery') }}</p>
    </section>
    <section class="ae-section">
        <div class="ae-bar"><h4>{{ $t('sku_section') }}</h4><span class="ae-count" data-row-total></span></div>
        <table class="ae-table ae-review-table">
            <thead><tr>
                <th>{{ $t('variant_image') }}</th>
                <th>{{ $t('sku') }}</th>
                <th>{{ $t('price') }} <span data-final-unit></span></th>
                <th>{{ $t('quantity') }}</th>
            </tr></thead>
            <tbody data-final-skus></tbody>
        </table>
    </section>
    <section class="ae-section">
        <div class="ae-bar"><h4>{{ $t('stores') }}</h4><span class="ae-count" data-shop-total></span></div>
        <div class="ae-chosen" data-final-stores></div>
    </section>
</div>
<div data-outcome hidden>
    <section class="ae-section ae-progress">
        <div class="ae-progress-head" role="status">
            <div>
                <h4 data-progress-title></h4>
                <span class="ae-hint" data-progress-summary></span>
            </div>
            <strong data-percentage></strong>
        </div>
        <progress data-progress max="100" value="0" aria-label="{{ $t('store_progress') }}"></progress>
        <div class="ae-metrics">
            <div><span>{{ $t('stores') }}</span><strong data-total></strong></div>
            <div><span>{{ $t('successful') }}</span><strong data-succeeded></strong></div>
            <div><span>{{ $t('unfinished') }}</span><strong data-running></strong></div>
            <div><span>{{ $t('unsuccessful') }}</span><strong data-failed></strong></div>
        </div>
    </section>
    <section class="ae-section">
        <div class="ae-bar"><h4>{{ $t('job_section') }}</h4><span class="ae-mode ae-end" data-result-mode></span></div>
        <div class="ae-result-head">
            <span>{{ $t('store_name') }}</span><span>{{ $t('store_status') }}</span><span>{{ __('frontend_list_template.columns.actions') }}</span>
        </div>
        <div data-results aria-live="polite"></div>
    </section>
</div>
