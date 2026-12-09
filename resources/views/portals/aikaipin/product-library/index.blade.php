@extends('portal.layout')

@section('page_title', __('aikaipin.product_library.title'))

@php
    $portalOrigin = rtrim(request()->getSchemeAndHttpHost(), '/');
    $t = static fn (string $key, array $replace = []): string => __('aikaipin.'.$key, $replace);
    $clientConfig = [
        'comingSoonTitle' => $t('messages.coming_soon_title'),
        'comingSoonMessage' => $t('messages.coming_soon_message'),
        'noRecords' => $t('messages.no_records'),
        'clearFilters' => $t('filters.reset'),
        'selectedCount' => $t('visibility.selected_count', ['count' => ':count']),
        'selectedNone' => $t('visibility.selected_none'),
        'selectionRequiredTitle' => $t('messages.selection_required_title'),
        'selectionRequiredMessage' => $t('messages.selection_required_message'),
        'demoTitle' => $t('messages.visibility_demo_title'),
        'demoMessage' => $t('messages.visibility_demo_message', ['count' => ':count']),
        'enableVisibilityTitle' => $t('visibility.enable_title'),
        'cancelVisibilityTitle' => $t('visibility.cancel_title'),
        'enableVisibilityDescription' => $t('visibility.enable_description', ['count' => ':count']),
        'cancelVisibilityDescription' => $t('visibility.cancel_description', ['count' => ':count']),
        'enableVisibilityConfirm' => $t('visibility.enable_confirm'),
        'cancelVisibilityConfirm' => $t('visibility.cancel_confirm'),
        'skuEmptyTitle' => $t('messages.sku_empty_title'),
        'skuEmptyMessage' => $t('messages.sku_empty_message'),
        'imageLimitTitle' => $t('messages.image_limit_title'),
        'imageLimitMessage' => $t('messages.image_limit_message'),
        'imageTooLargeTitle' => $t('messages.image_too_large_title'),
        'imageTooLargeMessage' => $t('messages.image_too_large_message', ['name' => ':name']),
        'archiveInvalidTitle' => $t('messages.archive_invalid_title'),
        'archiveInvalidMessage' => $t('messages.archive_invalid_message'),
        'archiveTooLargeTitle' => $t('messages.archive_too_large_title'),
        'archiveTooLargeMessage' => $t('messages.archive_too_large_message'),
        'productNameRequiredTitle' => $t('messages.product_name_required_title'),
        'productNameRequiredMessage' => $t('messages.product_name_required_message'),
        'archiveRequiredTitle' => $t('messages.archive_required_title'),
        'archiveRequiredMessage' => $t('messages.archive_required_message'),
        'fileSelected' => $t('upload.file_selected', ['name' => ':name', 'size' => ':size']),
        'fileUnselected' => $t('upload.file_unselected'),
        'fileExisting' => $t('upload.file_existing', ['name' => ':name']),
        'serverFilters' => true,
        'filterResetUrl' => route('aikaipin.product-library.index'),
        'initialCategories' => $categories,
        'csrfToken' => csrf_token(),
        'productStoreUrl' => route('aikaipin.product-library.store'),
        'productEditUrlTemplate' => route('aikaipin.product-library.edit', ['product' => '__product__']),
        'productViewUrlTemplate' => route('aikaipin.product-library.view', ['product' => '__product__']),
        'productUpdateUrlTemplate' => route('aikaipin.product-library.update', ['product' => '__product__']),
        'productDeleteUrlTemplate' => route('aikaipin.product-library.destroy', ['product' => '__product__']),
        'shopifyImportPreviewUrlTemplate' => route('aikaipin.product-library.shopify-import.preview', ['product' => '__product__']),
        'shopifyImportStoreUrlTemplate' => route('aikaipin.product-library.shopify-import.store', ['product' => '__product__']),
        'productPageUpdateUrlTemplate' => route('aikaipin.product-library.product-pages.update', ['product' => '__product__', 'page' => '__page__']),
        'productPageDeleteUrlTemplate' => route('aikaipin.product-library.product-pages.destroy', ['product' => '__product__', 'page' => '__page__']),
        'packageUploadInitializeUrl' => route('aikaipin.product-library.package-uploads.initialize'),
        'packageUploadPartUrlTemplate' => route('aikaipin.product-library.package-uploads.parts.store', ['uploadToken' => '__token__', 'chunkIndex' => '__chunk__']),
        'packageUploadCompleteUrlTemplate' => route('aikaipin.product-library.package-uploads.complete', ['uploadToken' => '__token__']),
        'visibilityUpdateUrl' => route('aikaipin.product-library.visibility.update'),
        'productCreatedTitle' => $t('messages.product_created_title'),
        'productCreatedMessage' => $t('messages.product_created_message'),
        'productUpdatedTitle' => $t('messages.product_updated_title'),
        'productUpdatedMessage' => $t('messages.product_updated_message'),
        'productDeleteTitle' => $t('messages.product_delete_title'),
        'productDeleteMessage' => $t('messages.product_delete_message', ['code' => ':code', 'name' => ':name']),
        'productDeleteConfirm' => $t('messages.product_delete_confirm'),
        'productDeleteContinue' => $t('messages.product_delete_continue'),
        'productDeleteLinkedTitle' => $t('messages.product_delete_linked_title'),
        'productDeleteLinkedListLabel' => $t('messages.product_delete_linked_list_label'),
        'productDeletedTitle' => $t('messages.product_deleted_title'),
        'productDeletedMessage' => $t('messages.product_deleted_message'),
        'productDeleteFailedMessage' => $t('messages.product_delete_failed_message'),
        'productSaveFailedTitle' => $t('messages.product_save_failed_title'),
        'productSaveFailedMessage' => $t('messages.product_save_failed_message'),
        'packageUploadTitle' => $t('messages.package_upload_title'),
        'uploadingProductPackage' => $t('upload.uploading_package'),
        'savingProduct' => $t('upload.saving_product'),
        'uploadTitle' => $t('upload.title'),
        'editTitle' => $t('upload.edit_title'),
        'saveProductLabel' => $t('upload.save_product'),
        'saveChangesLabel' => $t('upload.save_changes'),
        'visibilityUpdatedTitle' => $t('messages.visibility_updated_title'),
        'categoryEmptyTitle' => $t('messages.category_empty_title'),
        'categoryEmptyMessage' => $t('messages.category_empty_message'),
        'categoryDuplicateTitle' => $t('messages.category_duplicate_title'),
        'categoryDuplicateMessage' => $t('messages.category_duplicate_message'),
        'categoryCreatedTitle' => $t('messages.category_created_title'),
        'categoryCreatedMessage' => $t('messages.category_created_message'),
        'categoryDeselectedTitle' => $t('messages.category_deselected_title'),
        'categoryDeselectedMessage' => $t('messages.category_deselected_message'),
        'removeCategoryAria' => $t('upload.remove_category', ['name' => ':name']),
        'imagePreviewTitle' => $t('image_preview.title', ['name' => ':name']),
        'imagePreviewPosition' => $t('image_preview.position', ['current' => ':current', 'total' => ':total']),
        'imagePreviewPlaceholder' => $t('image_preview.placeholder'),
        'imagePreviewThumbnail' => $t('image_preview.thumbnail', ['number' => ':number']),
        'imagePreviewImageAlt' => $t('image_preview.image_alt', ['number' => ':number']),
    ];
@endphp

@push('styles')
    <link rel="stylesheet" href="{{ $portalOrigin }}/css/frontend-list-template.css?v=20261125-1">
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/aikaipin-product-library.css?v=20261208-2">
@endpush

@push('scripts')
    <script>window.ErpAikaipinProductLibraryConfig = @json($clientConfig);</script>
    <script src="{{ $portalOrigin }}/assets/erp/aikaipin-product-library.js?v=20261209-2"></script>
@endpush

@section('content')
<section class="content aikaipin-product-library-page flt">
    @if(session('success'))
        <div class="alert alert-success"><i class="fa fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    <form class="flt-card flt-filters aikaipin-filter-form" method="get" action="{{ route('aikaipin.product-library.index') }}"
        data-aikaipin-filter-form data-search-options="搜索选项" data-no-options="没有匹配选项" data-clear-choice="清除选择">
                <div class="flt-filter-grid aikaipin-filter-grid">
                    <div class="aikaipin-filter-field aikaipin-filter-keyword">
                        <label for="aikaipin-keyword" class="flt-field-label">{{ $t('filters.keyword') }}</label>
                        <input id="aikaipin-keyword" type="search" name="keyword" value="{{ $filters['keyword'] }}" autocomplete="off"
                            placeholder="{{ $t('filters.keyword_placeholder') }}" data-aikaipin-filter="keyword">
                    </div>
                    <div class="aikaipin-filter-field">
                        <label for="aikaipin-category" class="flt-field-label">{{ $t('filters.category') }}</label>
                        <select id="aikaipin-category" name="category" data-aikaipin-filter="category" data-filter-searchable>
                            <option value="">{{ $t('filters.all') }}</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category['value'] }}" @selected($filters['category'] === $category['value'])>{{ $category['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="aikaipin-filter-field">
                        <label for="aikaipin-source" class="flt-field-label">{{ $t('filters.source') }}</label>
                        <select id="aikaipin-source" name="source" data-aikaipin-filter="source" data-filter-searchable data-filter-include-empty>
                            <option value="">{{ $t('filters.all') }}</option>
                            @foreach (trans('aikaipin.upload.source_options') as $value => $label)
                                <option value="{{ $value }}" @selected($filters['source'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="aikaipin-filter-field">
                        <label for="aikaipin-type" class="flt-field-label">{{ $t('filters.type') }}</label>
                        <select id="aikaipin-type" name="type" data-aikaipin-filter="type" data-filter-searchable>
                            <option value="">{{ $t('filters.all') }}</option>
                            @foreach (trans('aikaipin.upload.type_options') as $value => $label)
                                <option value="{{ $value }}" @selected($filters['type'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="aikaipin-filter-field">
                        <label for="aikaipin-creator" class="flt-field-label">创建人</label>
                        <select id="aikaipin-creator" name="creator_id" data-filter-searchable>
                            <option value="">全部创建人</option>
                            @foreach ($creatorOptions as $creator)
                                <option value="{{ $creator['id'] }}" @selected($filters['creator_id'] === (string) $creator['id'])>{{ $creator['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="aikaipin-filter-field">
                        <label for="aikaipin-created-date" class="flt-field-label">创建日期</label>
                        <input id="aikaipin-created-date" type="date" name="created_date" value="{{ $filters['created_date'] }}">
                    </div>
                    <div class="aikaipin-filter-field">
                        <label for="aikaipin-created-month" class="flt-field-label">创建月份</label>
                        <input id="aikaipin-created-month" type="month" name="created_month" value="{{ $filters['created_month'] }}">
                    </div>
                    <div class="flt-filter-actions aikaipin-filter-actions">
                        <button class="flt-btn flt-primary" type="submit">
                            <i class="fa fa-search" aria-hidden="true"></i> {{ $t('filters.search') }}
                        </button>
                        <a class="flt-btn" href="{{ route('aikaipin.product-library.index') }}">
                            <i class="fa fa-undo" aria-hidden="true"></i> {{ $t('filters.reset') }}
                        </a>
                    </div>
                </div>
    </form>

    @php
        $creatorFilter = $filters['creator_id'] !== '' ? $filters['creator_id'] : null;
        $statCards = [
            ['type' => 'total_products', 'label' => '总上品数', 'period' => '全部', 'comparison' => '全部历史产品', 'metric' => $publicationStats['total_products']],
            ['type' => 'day_listings', 'label' => '日上架数量', 'period' => $publicationStats['day_label'], 'comparison' => '较昨日', 'metric' => $publicationStats['day_listings']],
            ['type' => 'day_products', 'label' => '日上品数', 'period' => $publicationStats['day_label'], 'comparison' => '较昨日', 'metric' => $publicationStats['day_products']],
            ['type' => 'month_listings', 'label' => '月上架数量', 'period' => $publicationStats['month_label'], 'comparison' => '较上月', 'metric' => $publicationStats['month_listings']],
            ['type' => 'month_products', 'label' => '月上品数', 'period' => $publicationStats['month_label'], 'comparison' => '较上月', 'metric' => $publicationStats['month_products']],
        ];
    @endphp
    <div class="aikaipin-stat-grid" aria-label="产品上架统计">
        @foreach ($statCards as $card)
            @php
                $metric = $card['metric'];
            @endphp
            @php
                $detailUrl = route('aikaipin.product-library.stat-details', array_filter([
                    'type' => $card['type'],
                    'period' => $card['period'],
                    'creator_id' => $creatorFilter,
                ], static fn ($value) => $value !== null && $value !== ''));
                $shopifyDetailUrl = route('aikaipin.product-library.stat-details', array_filter([
                    'type' => $card['type'],
                    'period' => $card['period'],
                    'creator_id' => $creatorFilter,
                    'platform' => 'shopify',
                ], static fn ($value) => $value !== null && $value !== ''));
                $shoplineDetailUrl = route('aikaipin.product-library.stat-details', array_filter([
                    'type' => $card['type'],
                    'period' => $card['period'],
                    'creator_id' => $creatorFilter,
                    'platform' => 'shopline',
                ], static fn ($value) => $value !== null && $value !== ''));
            @endphp
            <button class="aikaipin-stat-card is-{{ $metric['direction'] }}" type="button"
                data-aikaipin-stat-detail data-stat-detail-url="{{ $detailUrl }}"
                title="点击查看{{ $card['label'] }}明细">
                <div class="aikaipin-stat-heading">
                    <span>{{ $card['label'] }}</span>
                    <small>{{ $card['period'] }} <i class="fa fa-angle-right" aria-hidden="true"></i></small>
                </div>
                <strong class="aikaipin-stat-value">{{ number_format($metric['value']) }}</strong>
                <div class="aikaipin-stat-platforms" aria-label="平台统计">
                    <span class="is-shopify @if($filters['source'] === 'shopify') is-active @endif" role="button" tabindex="0"
                        data-aikaipin-platform-filter="shopify" data-stat-detail-url="{{ $shopifyDetailUrl }}" title="点击查看 Shopify 明细">
                        <i class="fa fa-shopping-bag" aria-hidden="true"></i> Shopify <b>{{ number_format($metric['platforms']['shopify']['value'] ?? 0) }}</b>
                    </span>
                    <span class="is-shopline @if($filters['source'] === 'shopline') is-active @endif" role="button" tabindex="0"
                        data-aikaipin-platform-filter="shopline" data-stat-detail-url="{{ $shoplineDetailUrl }}" title="点击查看 Shopline 明细">
                        <i class="fa fa-shopping-cart" aria-hidden="true"></i> Shopline <b>{{ number_format($metric['platforms']['shopline']['value'] ?? 0) }}</b>
                    </span>
                </div>
                <div class="aikaipin-stat-comparison">
                    @if ($card['type'] === 'total_products')
                        <span>{{ $card['comparison'] }}</span>
                        <b class="is-flat"><i class="fa fa-list-alt" aria-hidden="true"></i> 点击查看明细</b>
                    @else
                        <span>{{ $card['comparison'] }}</span>
                        @if ($metric['direction'] === 'up')
                            <b class="is-up"><i class="fa fa-arrow-up" aria-hidden="true"></i> 增长 {{ number_format($metric['percentage'], 1) }}%</b>
                        @elseif ($metric['direction'] === 'down')
                            <b class="is-down"><i class="fa fa-arrow-down" aria-hidden="true"></i> 减少 {{ number_format($metric['percentage'], 1) }}%</b>
                        @else
                            <b class="is-flat"><i class="fa fa-minus" aria-hidden="true"></i> 持平 0.0%</b>
                        @endif
                        <small>对比值 {{ number_format($metric['previous']) }}</small>
                    @endif
                </div>
            </button>
        @endforeach
    </div>

    <div class="flt-card flt-records aikaipin-table-box" id="aikaipin-product-list">
        <div class="flt-toolbar aikaipin-list-toolbar">
            <div class="flt-selection aikaipin-list-toolbar-summary">
                    <i class="fa fa-cubes" aria-hidden="true"></i>
                    <span>{{ trans_choice('aikaipin.product_library.record_count', $products->total(), ['count' => $products->total()]) }}</span>
                    @if ($canManageProductLibrary)<span class="flt-toolbar-divider" aria-hidden="true"></span><span class="aikaipin-selected-count" data-aikaipin-selected-count>{{ $t('visibility.selected_none') }}</span>@endif
            </div>
            <div class="flt-toolbar-actions aikaipin-list-toolbar-actions">
                @if ($canManageProductLibrary)
                    <button class="flt-btn" type="button" disabled data-aikaipin-batch-action="enable">
                        <i class="fa fa-eye" aria-hidden="true"></i> {{ $t('actions.enable_visibility') }}
                    </button>
                    <button class="flt-btn" type="button" disabled data-aikaipin-batch-action="cancel">
                        <i class="fa fa-eye-slash" aria-hidden="true"></i> {{ $t('actions.cancel_visibility') }}
                    </button>
                    <button class="flt-btn flt-primary" type="button" data-aikaipin-action="upload">
                        <i class="fa fa-upload" aria-hidden="true"></i> {{ $t('actions.upload_product') }}
                    </button>
                @endif
            </div>
        </div>
        <div class="flt-table-region">
            <div class="flt-table-scroll aikaipin-table-scroll">
                <table class="table table-hover aikaipin-product-table">
                    <thead>
                    <tr>
                        @if ($canManageProductLibrary)
                            <th class="aikaipin-select-column">
                                <label class="aikaipin-check-label">
                                    <input type="checkbox" aria-label="{{ $t('actions.select_all') }}" data-aikaipin-select-all>
                                    <span class="sr-only">{{ $t('actions.select_all') }}</span>
                                </label>
                            </th>
                        @endif
                        <th class="aikaipin-image-column">{{ $t('table.image') }}</th>
                        <th class="aikaipin-product-code-column">{{ $t('table.product_code') }}</th>
                        <th class="aikaipin-name-column">{{ $t('table.product_name_sku') }}</th>
                        <th class="aikaipin-category-column">{{ $t('table.category') }}</th>
                        <th class="aikaipin-source-column">{{ $t('table.source_type') }}</th>
                        <th class="aikaipin-creator-column">{{ $t('table.creator') }}</th>
                        <th class="aikaipin-updated-column">{{ $t('table.updated_at') }}</th>
                        <th style="width:82px;text-align:center;">上架状态</th>
                        <th class="aikaipin-operation-column">{{ $t('table.operation') }}</th>
                    </tr>
                    </thead>
                    <tbody data-aikaipin-product-list>
                    @foreach ($products as $product)
                        @php
                            $skus = $product->skuValues();
                            $skuCount = count($skus);
                            $allSkus = implode(', ', $skus);
                            $productName = (string) $product->name;
                            $imageFiles = $product->imageFiles();
                            $imageCount = count($imageFiles);
                            $previewImages = array_map(
                                static fn (array $image, int $index): array => [
                                    'url' => route('aikaipin.product-library.images.show', [
                                        'product' => $product,
                                        'imageIndex' => $index,
                                        'v' => $product->updated_at?->getTimestamp() ?? time(),
                                    ]),
                                    'thumbnail_url' => route('aikaipin.product-library.images.show', [
                                        'product' => $product,
                                        'imageIndex' => $index,
                                        'thumb' => 1,
                                        'v' => $product->updated_at?->getTimestamp() ?? time(),
                                    ]),
                                ],
                                $imageFiles,
                                array_keys($imageFiles),
                            );
                            $referenceFile = $product->referenceFilePayload();
                            $packageFile = $product->packageFilePayload();
                            $creatorName = trim((string) $product->created_by_name);
                            if ($creatorName === '' && (int) $product->created_by > 0) {
                                $creatorName = '用户 #'.(int) $product->created_by;
                            }
                            $updatedAt = $product->updated_at?->copy()->timezone('Asia/Shanghai');
                        @endphp
                        <tr data-aikaipin-product
                            data-keyword="{{ strtolower($product->product_code.' '.$productName.' '.$allSkus.' '.$creatorName) }}"
                            data-source="{{ $product->source_platform }}"
                            data-type="{{ $product->product_type }}">
                            @if ($canManageProductLibrary)
                                <td class="aikaipin-select-cell">
                                    <label class="aikaipin-check-label">
                                        <input type="checkbox" value="{{ $product->getKey() }}" aria-label="{{ $t('actions.select_product', ['code' => $product->product_code]) }}" data-aikaipin-product-select>
                                        <span class="sr-only">{{ $t('actions.select_product', ['code' => $product->product_code]) }}</span>
                                    </label>
                                </td>
                            @endif
                            <td class="aikaipin-image-cell">
                                <button class="aikaipin-product-image" type="button"
                                    title="{{ $t('image_preview.open', ['name' => $productName]) }}"
                                    aria-label="{{ $t('image_preview.open', ['name' => $productName]) }}"
                                    data-aikaipin-preview-image
                                    data-aikaipin-preview-title="{{ $productName }}"
                                    data-aikaipin-preview-images='@json($previewImages)'>
                                    @if ($imageCount > 0)
                                        <img src="{{ $previewImages[0]['thumbnail_url'] }}" alt="{{ $productName }}" loading="lazy" decoding="async" width="64" height="64">
                                    @else
                                        <i class="fa fa-picture-o" aria-hidden="true"></i>
                                    @endif
                                    @if ($imageCount > 1)
                                        <span class="aikaipin-product-image-count">{{ $imageCount }}</span>
                                    @endif
                                    <span class="sr-only">{{ $t('image_preview.open', ['name' => $productName]) }}</span>
                                </button>
                            </td>
                            <td class="aikaipin-product-code-cell"><span class="aikaipin-product-code">{{ $product->product_code }}</span></td>
                            <td class="aikaipin-name-cell">
                                <strong>{{ $productName }}</strong>
                                @if ($skuCount > 0)
                                    <span class="aikaipin-sku-line" title="{{ $allSkus }}">
                                        <span>{{ $skus[0] }}</span>
                                        @if ($skuCount > 1)
                                            <span class="aikaipin-sku-more">+{{ $skuCount - 1 }}</span>
                                        @endif
                                    </span>
                                @endif
                                @if($product->hasShopifyData())
                                    <span class="label label-success aikaipin-shopify-data-badge"><i class="fa fa-check-circle"></i> 产品页资料 {{ max(1, (int) ($product->product_pages_count ?? 0)) }} 份</span>
                                @endif
                                @if($product->productPages->isNotEmpty())
                                    <div class="aikaipin-product-page-links">
                                        @foreach($product->productPages->take(3) as $page)
                                            @if($page->landing_page_url)
                                                <a href="{{ $page->landing_page_url }}" target="_blank" rel="noopener noreferrer" title="{{ $page->name }}：{{ $page->landing_page_url }}">
                                                    <i class="fa fa-external-link"></i> {{ \Illuminate\Support\Str::limit($page->name, 18) }}
                                                    @if($page->is_default)<small>默认</small>@endif
                                                </a>
                                            @else
                                                <span title="{{ $page->name }}（未设置落地页）"><i class="fa fa-file-text-o"></i> {{ \Illuminate\Support\Str::limit($page->name, 18) }}</span>
                                            @endif
                                        @endforeach
                                        @if($product->productPages->count() > 3)<em>+{{ $product->productPages->count() - 3 }}</em>@endif
                                    </div>
                                @endif
                            </td>
                            <td class="aikaipin-category-cell">
                                @foreach ($product->categoryValues() as $category)
                                    <span class="label label-default">{{ $category }}</span>
                                @endforeach
                            </td>
                            <td class="aikaipin-source-cell">
                                <span class="aikaipin-source">{{ trans('aikaipin.upload.source_options.'.$product->source_platform) }}</span>
                                <span class="aikaipin-type">{{ trans('aikaipin.upload.type_options.'.$product->product_type) }}</span>
                            </td>
                            <td class="aikaipin-creator-cell">
                                @if ($creatorName !== '')
                                    <span class="aikaipin-creator-name" title="{{ $creatorName }}">{{ $creatorName }}</span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="aikaipin-updated-cell"><time datetime="{{ $updatedAt?->toAtomString() }}" title="北京时间">{{ $updatedAt?->format('Y-m-d H:i') }}</time></td>
                            <td class="aikaipin-publication-cell">
                                @if($product->is_published)
                                    <span class="flt-status" data-status="active">已上架</span>
                                @else
                                    <span class="flt-status" data-status="disabled">已下架</span>
                                @endif
                            </td>
                            <td class="aikaipin-operation-cell">
                                <div class="aikaipin-row-actions" role="group" aria-label="{{ $t('table.operation') }}">
                                    <button class="flt-row-action" type="button" data-aikaipin-action="view"
                                        data-aikaipin-product-id="{{ $product->getKey() }}" title="查看产品及素材视频" aria-label="查看产品及素材视频">
                                        <i class="fa fa-eye" aria-hidden="true"></i> 查看
                                    </button>
                                    @if ($product->landing_page_url)
                                        <a class="flt-row-action" href="{{ $product->landing_page_url }}" target="_blank" rel="noopener noreferrer"
                                            title="{{ $t('actions.open_landing_page') }}" aria-label="{{ $t('actions.open_landing_page') }}">
                                            <i class="fa fa-external-link" aria-hidden="true"></i> 落地页
                                        </a>
                                    @else
                                        <button class="flt-row-action" type="button" disabled
                                            title="{{ $t('actions.landing_page') }}" aria-label="{{ $t('actions.landing_page') }}">
                                            <i class="fa fa-external-link" aria-hidden="true"></i> 落地页
                                        </button>
                                    @endif
                                    @if ($referenceFile)
                                        <a class="flt-row-action" href="{{ route('aikaipin.product-library.reference-preview', ['product' => $product]) }}" target="_blank" rel="noopener noreferrer"
                                            title="{{ $t('actions.reference_page') }}" aria-label="{{ $t('actions.reference_page') }}">
                                            <i class="fa fa-file-text-o" aria-hidden="true"></i> 参考页
                                        </a>
                                    @else
                                        <button class="flt-row-action" type="button" disabled
                                            title="{{ $t('actions.reference_page') }}" aria-label="{{ $t('actions.reference_page') }}">
                                            <i class="fa fa-file-text-o" aria-hidden="true"></i> 参考页
                                        </button>
                                    @endif
                                    @if ($packageFile)
                                        <a class="flt-row-action" href="{{ route('aikaipin.product-library.files.show', ['product' => $product, 'kind' => 'package']) }}"
                                            title="{{ $t('actions.download') }}" aria-label="{{ $t('actions.download') }}">
                                            <i class="fa fa-download" aria-hidden="true"></i> 下载
                                        </a>
                                    @else
                                        <button class="flt-row-action" type="button" disabled
                                            title="{{ $t('actions.download') }}" aria-label="{{ $t('actions.download') }}">
                                            <i class="fa fa-download" aria-hidden="true"></i> 下载
                                        </button>
                                    @endif
                                    @if ($canManageProductLibrary)
                                        <form method="post" action="{{ route('aikaipin.product-library.publication.update', $product) }}" onsubmit="return confirm('{{ $product->is_published ? '确认下架该商品？下架后订阅运营系统将不再显示。' : '确认上架该商品？上架后订阅运营系统可以查看。' }}')">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="is_published" value="{{ $product->is_published ? 0 : 1 }}">
                                            <button class="flt-row-action" type="submit"
                                                title="{{ $product->is_published ? '下架商品' : '上架商品' }}" aria-label="{{ $product->is_published ? '下架商品' : '上架商品' }}">
                                                <i class="fa {{ $product->is_published ? 'fa-arrow-down' : 'fa-arrow-up' }}" aria-hidden="true"></i> {{ $product->is_published ? '下架' : '上架' }}
                                            </button>
                                        </form>
                                        <button class="flt-row-action" type="button" data-aikaipin-action="shopify-import"
                                            data-aikaipin-product-id="{{ $product->getKey() }}" data-aikaipin-product-code="{{ $product->product_code }}"
                                            data-aikaipin-source-platform="{{ $product->source_platform }}"
                                            data-aikaipin-product-name="{{ $productName }}" data-aikaipin-landing-page-url="{{ $product->landing_page_url }}"
                                            title="新增产品页资料" aria-label="新增产品页资料">
                                            <i class="fa fa-file-excel-o" aria-hidden="true"></i> 新增资料
                                        </button>
                                        <button class="flt-row-action" type="button" data-aikaipin-action="edit" data-aikaipin-product-id="{{ $product->getKey() }}"
                                            title="{{ $t('actions.edit') }}" aria-label="{{ $t('actions.edit') }}">
                                            <i class="fa fa-pencil" aria-hidden="true"></i> {{ $t('actions.edit') }}
                                        </button>
                                        <button class="flt-row-action" type="button" data-action="delete" data-aikaipin-action="delete"
                                            data-aikaipin-product-id="{{ $product->getKey() }}"
                                            data-aikaipin-product-code="{{ $product->product_code }}"
                                            data-aikaipin-product-name="{{ $productName }}"
                                            title="{{ $t('actions.delete') }}" aria-label="{{ $t('actions.delete') }}">
                                            <i class="fa fa-trash" aria-hidden="true"></i> {{ $t('actions.delete') }}
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    @if ($products->isEmpty())
                    <tr class="aikaipin-empty-row" data-aikaipin-empty-row>
                        <td colspan="{{ $canManageProductLibrary ? 9 : 8 }}">
                            <div class="aikaipin-empty-state">
                                <i class="fa fa-search" aria-hidden="true"></i>
                                <p data-aikaipin-empty-message>{{ $t('messages.no_records') }}</p>
                                <a class="flt-btn" href="{{ route('aikaipin.product-library.index') }}">{{ $t('filters.reset') }}</a>
                            </div>
                        </td>
                    </tr>
                    @endif
                    </tbody>
                </table>
            </div>
        </div>
        @if ($products->total() > 0)
            @include('portals.aikaipin.product-library.partials.pagination', ['products' => $products, 'perPage' => $perPage])
        @endif
    </div>
</section>

<div id="aikaipin-stat-detail-modal" class="modal fade" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg aikaipin-stat-detail-dialog" role="document">
        <div class="modal-content aikaipin-stat-detail-content">
            <div class="modal-header aikaipin-stat-detail-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="关闭"><span aria-hidden="true">&times;</span></button>
                <div class="aikaipin-stat-detail-heading">
                    <span class="aikaipin-stat-detail-icon" aria-hidden="true"><i class="fa fa-bar-chart"></i></span>
                    <div>
                        <h4 class="modal-title" data-aikaipin-stat-detail-title>统计明细</h4>
                        <p class="aikaipin-stat-detail-subtitle" data-aikaipin-stat-detail-summary></p>
                    </div>
                </div>
            </div>
            <div class="modal-body aikaipin-stat-detail-body">
                <div class="aikaipin-stat-detail-state" data-aikaipin-stat-detail-loading>
                    <i class="fa fa-spinner fa-spin" aria-hidden="true"></i> 正在加载明细...
                </div>
                <div class="alert alert-danger" hidden data-aikaipin-stat-detail-error></div>
                <div class="table-responsive aikaipin-stat-detail-table-wrap" hidden data-aikaipin-stat-detail-table>
                    <table class="table table-bordered table-hover aikaipin-stat-detail-table">
                        <thead data-aikaipin-stat-detail-head></thead>
                        <tbody data-aikaipin-stat-detail-body></tbody>
                    </table>
                </div>
                <div class="aikaipin-stat-detail-empty" hidden data-aikaipin-stat-detail-empty>
                    <i class="fa fa-inbox" aria-hidden="true"></i><span>当前统计范围暂无明细</span>
                </div>
            </div>
            <div class="modal-footer aikaipin-stat-detail-footer">
                <div class="aikaipin-stat-detail-pagination" data-aikaipin-stat-detail-pagination></div>
                <button type="button" class="btn btn-default aikaipin-stat-detail-close" data-dismiss="modal">关闭</button>
            </div>
        </div>
    </div>
</div>

<div id="aikaipin-image-preview-modal" class="modal fade" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ $t('image_preview.close') }}"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" data-aikaipin-image-preview-title></h4>
            </div>
            <div class="modal-body">
                <div class="aikaipin-image-preview-frame">
                    <button class="aikaipin-image-preview-nav aikaipin-image-preview-prev" type="button"
                        title="{{ $t('image_preview.previous') }}" aria-label="{{ $t('image_preview.previous') }}"
                        data-aikaipin-image-preview-prev>
                        <i class="fa fa-angle-left" aria-hidden="true"></i>
                    </button>
                    <div class="aikaipin-image-preview-stage" data-aikaipin-image-preview-stage></div>
                    <button class="aikaipin-image-preview-nav aikaipin-image-preview-next" type="button"
                        title="{{ $t('image_preview.next') }}" aria-label="{{ $t('image_preview.next') }}"
                        data-aikaipin-image-preview-next>
                        <i class="fa fa-angle-right" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="aikaipin-image-preview-position" data-aikaipin-image-preview-position></div>
                <div class="aikaipin-image-preview-thumbnails" role="tablist" aria-label="{{ $t('image_preview.thumbnails') }}"
                    data-aikaipin-image-preview-thumbnails></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">{{ $t('image_preview.close') }}</button>
            </div>
        </div>
    </div>
</div>

<div id="aikaipin-product-view-modal" class="modal fade" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="关闭"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" data-aikaipin-product-view-title>产品详情</h4>
            </div>
            <div class="modal-body">
                <div class="aikaipin-view-video-list" data-aikaipin-product-view-videos>
                    <div class="text-muted">正在加载素材视频...</div>
                </div>
            </div>
            <div class="modal-footer">
                <a class="btn btn-info" href="#" target="_blank" rel="noopener noreferrer" hidden data-aikaipin-product-view-reference><i class="fa fa-file-text-o"></i> 打开参考页</a>
                <button type="button" class="btn btn-default" data-dismiss="modal">关闭</button>
            </div>
        </div>
    </div>
</div>

<div id="aikaipin-material-video-preview-modal" class="modal fade aikaipin-material-video-preview-modal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="关闭"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" data-aikaipin-material-video-preview-title><i class="fa fa-play-circle"></i> 素材视频</h4>
            </div>
            <div class="modal-body">
                <div class="aikaipin-material-video-preview-stage">
                    <video controls playsinline preload="none" data-aikaipin-material-video-preview-player></video>
                    <iframe title="素材视频" loading="lazy" allow="fullscreen" data-aikaipin-material-video-preview-frame></iframe>
                </div>
                <div class="alert alert-danger aikaipin-material-video-preview-error" hidden data-aikaipin-material-video-preview-error>
                    <i class="fa fa-exclamation-triangle"></i> 当前视频无法在线解码播放，请下载后查看。
                </div>
            </div>
            <div class="modal-footer">
                <a class="btn btn-info" href="#" target="_blank" rel="noopener noreferrer" data-aikaipin-material-video-preview-open><i class="fa fa-external-link"></i> 新窗口打开</a>
                <button type="button" class="btn btn-default" data-dismiss="modal">关闭</button>
            </div>
        </div>
    </div>
</div>

@if ($canManageProductLibrary)
    <div id="aikaipin-product-delete-modal" class="modal fade" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog aikaipin-product-delete-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="{{ $t('upload.close') }}"><span aria-hidden="true">&times;</span></button>
                    <div class="aikaipin-product-delete-heading">
                        <span class="aikaipin-product-delete-icon" aria-hidden="true"><i class="fa fa-exclamation-triangle"></i></span>
                        <h4 class="modal-title" data-aikaipin-product-delete-title></h4>
                    </div>
                </div>
                <div class="modal-body">
                    <div class="aikaipin-product-delete-notice">
                        <i class="fa fa-info-circle" aria-hidden="true"></i>
                        <p data-aikaipin-product-delete-description></p>
                    </div>
                    <div class="alert alert-warning" hidden data-aikaipin-product-delete-linked-evaluations>
                        <strong data-aikaipin-product-delete-linked-label></strong>
                        <ul class="list-unstyled mb-0" data-aikaipin-product-delete-linked-list></ul>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">{{ $t('upload.cancel') }}</button>
                    <button type="button" class="btn btn-danger" data-aikaipin-product-delete-confirm></button>
                </div>
            </div>
        </div>
    </div>

    <div id="aikaipin-visibility-modal" class="modal fade" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-sm" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="{{ $t('visibility.close') }}"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" data-aikaipin-visibility-title></h4>
                </div>
                <div class="modal-body">
                    <p data-aikaipin-visibility-description></p>
                    <div class="aikaipin-visibility-source">
                        <span class="aikaipin-visibility-source-label">{{ $t('visibility.source_label') }}</span>
                        @if ($operationVisibilitySource['is_available'])
                            <strong>{{ $operationVisibilitySource['name'] }}</strong>
                            <code>{{ $operationVisibilitySource['code'] }}</code>
                        @else
                            <span>{{ $t('visibility.source_unavailable') }}</span>
                            <code>{{ $operationVisibilitySource['code'] }}</code>
                        @endif
                        <small>{{ $t('visibility.source_scope_hint') }}</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">{{ $t('visibility.cancel') }}</button>
                    <button type="button" class="btn btn-primary" data-aikaipin-visibility-confirm></button>
                </div>
            </div>
        </div>
    </div>

    <div id="aikaipin-upload-modal" class="modal fade" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <form class="modal-content aikaipin-upload-form" novalidate data-aikaipin-upload-form>
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="{{ $t('upload.close') }}"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" data-aikaipin-upload-title>{{ $t('upload.title') }}</h4>
                </div>
                <div class="modal-body">
                    <p class="aikaipin-upload-demo-note"><i class="fa fa-info-circle" aria-hidden="true"></i> {{ $t('upload.demo_notice') }}</p>
                    <section class="aikaipin-upload-section aikaipin-shopify-edit-section" hidden data-aikaipin-shopify-edit-section>
                        <header class="aikaipin-upload-section-heading">
                            <span class="aikaipin-upload-section-number"><i class="fa fa-shopping-bag"></i></span>
                            <h5 data-aikaipin-imported-product-heading>已导入的 Shopify 商品资料</h5>
                        </header>
                        <div class="aikaipin-upload-section-body" data-aikaipin-shopify-edit-content></div>
                    </section>
                    <section class="aikaipin-upload-section">
                        <header class="aikaipin-upload-section-heading">
                            <span class="aikaipin-upload-section-number">1</span>
                            <h5>{{ $t('upload.sections.basic_information') }}</h5>
                        </header>
                        <div class="aikaipin-upload-section-body">
                            <div class="row">
                                <div class="col-sm-6 form-group">
                                    <label>{{ $t('upload.source_platform') }}</label>
                                    <div class="btn-group aikaipin-choice-group" data-toggle="buttons">
                                        @foreach (trans('aikaipin.upload.source_options') as $value => $label)
                                            <label class="btn btn-default @if($value === 'shopify') active @endif">
                                                <input type="radio" name="source_platform" value="{{ $value }}" @checked($value === 'shopify')> {{ $label }}
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                                <div class="col-sm-6 form-group">
                                    <label>{{ $t('upload.product_type') }}</label>
                                    <div class="btn-group aikaipin-choice-group" data-toggle="buttons">
                                        @foreach (trans('aikaipin.upload.type_options') as $value => $label)
                                            <label class="btn btn-default @if($value === 'general') active @endif">
                                                <input type="radio" name="product_type" value="{{ $value }}" @checked($value === 'general')> {{ $label }}
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-sm-6 form-group">
                                    <label for="aikaipin-upload-name">{{ $t('upload.product_name') }}</label>
                                    <input id="aikaipin-upload-name" class="form-control" name="name" type="text" maxlength="255" autocomplete="off" data-aikaipin-upload-name>
                                </div>
                                <div class="col-sm-6 form-group" hidden data-aikaipin-main-landing-field>
                                    <label for="aikaipin-upload-landing-url">商品主落地页</label>
                                    <input id="aikaipin-upload-landing-url" class="form-control" name="landing_page_url" type="url" maxlength="2048" autocomplete="off" placeholder="https://example.com/products/..." data-aikaipin-upload-landing-url>
                                    <p class="help-block">编辑商品主链接；各 CSV 对应链接在产品页资料中独立保存。</p>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-sm-6 form-group">
                                    <label>上架状态</label>
                                    <div class="btn-group aikaipin-choice-group" data-toggle="buttons">
                                        <label class="btn btn-default active">
                                            <input type="radio" name="is_published" value="1" checked> 已上架
                                        </label>
                                        <label class="btn btn-default">
                                            <input type="radio" name="is_published" value="0"> 已下架
                                        </label>
                                    </div>
                                    <p class="help-block">下架后，订阅运营系统的 AI 产品库将不再显示该商品。</p>
                                </div>
                            </div>
                        </div>
                    </section>
                    <section class="aikaipin-upload-section">
                        <header class="aikaipin-upload-section-heading">
                            <span class="aikaipin-upload-section-number">2</span>
                            <h5>{{ $t('upload.sections.product_details') }}</h5>
                        </header>
                        <div class="aikaipin-upload-section-body">
                            <div class="form-group">
                                <label for="aikaipin-upload-sku">{{ $t('upload.skus') }}</label>
                                <div class="input-group">
                                    <input id="aikaipin-upload-sku" class="form-control" type="text" autocomplete="off" placeholder="{{ $t('upload.sku_placeholder') }}" data-aikaipin-sku-input>
                                    <span class="input-group-btn">
                                        <button class="btn btn-default" type="button" data-aikaipin-add-sku><i class="fa fa-plus" aria-hidden="true"></i> {{ $t('upload.add_sku') }}</button>
                                    </span>
                                </div>
                                <div class="aikaipin-sku-tags" data-aikaipin-sku-tags aria-live="polite"></div>
                                <p class="help-block">{{ $t('upload.sku_hint') }}</p>
                            </div>
                            <div class="form-group aikaipin-upload-section-last-field">
                                <label>{{ $t('upload.categories') }}</label>
                                <div class="input-group aikaipin-category-add-group">
                                    <input id="aikaipin-upload-category" class="form-control" type="text" maxlength="80" autocomplete="off"
                                        placeholder="{{ $t('upload.category_placeholder') }}" data-aikaipin-category-input>
                                    <span class="input-group-btn">
                                        <button class="btn btn-default" type="button" data-aikaipin-add-category>
                                            <i class="fa fa-plus" aria-hidden="true"></i> {{ $t('upload.add_category') }}
                                        </button>
                                    </span>
                                </div>
                                <div class="aikaipin-category-choices" data-aikaipin-category-choices aria-live="polite"></div>
                                <p class="help-block">{{ $t('upload.category_hint') }}</p>
                            </div>
                        </div>
                    </section>
                    <section class="aikaipin-upload-section">
                        <header class="aikaipin-upload-section-heading">
                            <span class="aikaipin-upload-section-number">3</span>
                            <h5>{{ $t('upload.sections.attachments') }}</h5>
                        </header>
                        <div class="aikaipin-upload-section-body">
                            <div class="aikaipin-attachment-grid">
                                <div class="aikaipin-attachment-card">
                                    <label for="aikaipin-upload-images">{{ $t('upload.product_images') }}</label>
                                    <input id="aikaipin-upload-images" class="aikaipin-visually-hidden" type="file" accept="image/*" multiple data-aikaipin-upload-images>
                                    <label class="aikaipin-upload-file-card" for="aikaipin-upload-images">
                                        <span class="aikaipin-upload-file-icon"><i class="fa fa-picture-o" aria-hidden="true"></i></span>
                                        <span class="aikaipin-upload-file-content">
                                            <strong>{{ $t('upload.select_images') }}</strong>
                                            <small>{{ $t('upload.images_hint') }}</small>
                                        </span>
                                        <i class="fa fa-angle-right" aria-hidden="true"></i>
                                    </label>
                                    <div class="aikaipin-image-previews" data-aikaipin-image-previews></div>
                                </div>
                                <div class="aikaipin-attachment-card">
                                    <label for="aikaipin-upload-reference-file">{{ $t('upload.reference_file') }}</label>
                                    <input id="aikaipin-upload-reference-file" class="aikaipin-visually-hidden" type="file" accept=".html,.htm,text/html,application/xhtml+xml" data-aikaipin-reference-file>
                                    <label class="aikaipin-upload-file-card" for="aikaipin-upload-reference-file">
                                        <span class="aikaipin-upload-file-icon"><i class="fa fa-file-o" aria-hidden="true"></i></span>
                                        <span class="aikaipin-upload-file-content">
                                            <strong>{{ $t('upload.select_reference_file') }}</strong>
                                            <small data-aikaipin-reference-file-name>{{ $t('upload.file_unselected') }}</small>
                                            <small>{{ $t('upload.reference_file_hint') }}</small>
                                        </span>
                                        <i class="fa fa-angle-right" aria-hidden="true"></i>
                                    </label>
                                </div>
                            </div>
                            <div class="aikaipin-material-video-panel">
                                <div class="aikaipin-material-video-heading">
                                    <div>
                                        <strong><i class="fa fa-film"></i> 素材视频</strong>
                                        <small>视频独立保存在产品资料中，仅在“查看”功能中展示：产品编号-flow/spy/mix-日期-序号</small>
                                    </div>
                                </div>
                                <div class="aikaipin-material-video-upload-grid">
                                    @foreach ([
                                        'flow' => ['Flow 素材', 'flow'],
                                        'traffic' => ['扒的素材', 'spy'],
                                        'remix' => ['混剪素材', 'mix'],
                                    ] as $videoType => [$videoLabel, $videoCode])
                                        <label class="aikaipin-material-video-upload">
                                            <span><i class="fa fa-plus-circle"></i> 上传{{ $videoLabel }}</span>
                                            <small data-aikaipin-material-video-name="{{ $videoType }}">可多选，单个最大 300MB（{{ $videoCode }}）</small>
                                            <input class="aikaipin-visually-hidden" type="file" name="material_videos[{{ $videoType }}][]" accept="video/mp4,video/quicktime,video/x-msvideo,video/webm,video/x-matroska,.m4v" multiple data-aikaipin-material-video="{{ $videoType }}">
                                        </label>
                                    @endforeach
                                </div>
                                <div class="aikaipin-material-video-list" data-aikaipin-material-video-list hidden></div>
                            </div>
                        </div>
                    </section>
                    <section class="aikaipin-upload-section aikaipin-upload-package-section">
                        <header class="aikaipin-upload-section-heading">
                            <span class="aikaipin-upload-section-number">4</span>
                            <h5>{{ $t('upload.sections.package') }}</h5>
                        </header>
                        <div class="aikaipin-upload-section-body">
                            <div data-aikaipin-create-shopify-csv>
                                <div class="aikaipin-csv-pair-heading">
                                    <div>
                                        <strong><i class="fa fa-file-excel-o"></i> 产品 CSV 与落地页</strong>
                                        <small>每行上传一个 CSV，并填写该文件对应的落地页链接。</small>
                                    </div>
                                    <button class="btn btn-primary btn-sm" type="button" data-aikaipin-add-csv-pair><i class="fa fa-plus"></i> 新增产品页</button>
                                </div>
                                <div class="aikaipin-csv-link-list" data-aikaipin-upload-shopify-csv-list></div>
                            </div>
                            <input id="aikaipin-upload-archive" class="aikaipin-visually-hidden" type="file" accept=".zip,.rar,.7z,.tar,.gz,.tgz,.bz2,.xz" data-aikaipin-package-file>
                            <label class="aikaipin-package-file-card" for="aikaipin-upload-archive">
                                <span class="aikaipin-package-file-icon"><i class="fa fa-file-archive-o" aria-hidden="true"></i></span>
                                <span class="aikaipin-upload-file-content">
                                    <strong>{{ $t('upload.select_package_archive') }}（选填）</strong>
                                    <small>{{ $t('upload.package_hint') }}</small>
                                    <small class="aikaipin-selected-file-name" data-aikaipin-package-file-name>{{ $t('upload.file_unselected') }}</small>
                                </span>
                                <span class="aikaipin-package-file-action">{{ $t('upload.select_file') }}</span>
                            </label>
                            <div class="progress progress-sm active aikaipin-upload-progress" hidden data-aikaipin-upload-progress>
                                <div class="progress-bar progress-bar-primary progress-bar-striped" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" style="width: 0%" data-aikaipin-upload-progress-bar></div>
                            </div>
                        </div>
                    </section>
                    <section class="aikaipin-upload-section aikaipin-upload-section-last">
                        <header class="aikaipin-upload-section-heading">
                            <span class="aikaipin-upload-section-number">5</span>
                            <h5>{{ $t('upload.sections.authorization') }}</h5>
                        </header>
                        <div class="aikaipin-upload-section-body">
                            <label>{{ $t('upload.quick_authorization') }}</label>
                            @if ($quickAuthorizationDepartments !== [])
                                <div class="aikaipin-department-choices" data-toggle="buttons">
                                    @foreach ($quickAuthorizationDepartments as $department)
                                        <label class="btn btn-default btn-sm active" title="{{ $department['code'] }}">
                                            <input type="checkbox" name="authorized_department_ids[]" value="{{ $department['id'] }}" checked> {{ $department['name'] }}
                                        </label>
                                    @endforeach
                                </div>
                                <p class="help-block">{{ $t('upload.authorization_hint') }}</p>
                            @else
                                <p class="help-block">{{ $t('upload.authorization_empty') }}</p>
                            @endif
                        </div>
                    </section>
                </div>
                <div class="aikaipin-product-save-progress" hidden data-aikaipin-product-save-progress>
                    <div class="aikaipin-product-save-progress-heading">
                        <span data-aikaipin-product-save-progress-label>正在上传文件，请勿关闭页面</span>
                        <strong data-aikaipin-product-save-progress-percent>0%</strong>
                    </div>
                    <div class="progress active">
                        <div class="progress-bar progress-bar-info progress-bar-striped" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" style="width: 0%" data-aikaipin-product-save-progress-bar></div>
                    </div>
                    <small data-aikaipin-product-save-progress-detail>准备上传...</small>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-default" type="button" data-dismiss="modal">{{ $t('upload.cancel') }}</button>
                    <button class="btn btn-primary" type="button" data-aikaipin-upload-submit>
                        <i class="fa fa-upload" aria-hidden="true"></i> {{ $t('upload.save_product') }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="aikaipin-shopify-import-modal" class="modal fade" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title"><i class="fa fa-file-excel-o"></i> 新增产品页资料</h4>
                </div>
                <div class="modal-body">
                    <div class="aikaipin-shopify-import-product" data-aikaipin-shopify-import-product></div>
                    <form data-aikaipin-shopify-import-form>
                        <div class="form-group">
                            <label>产品页名称 <span class="text-red">*</span></label>
                            <input class="form-control" type="text" maxlength="255" placeholder="例如：欧美版产品页、测试方案 B" data-aikaipin-shopify-page-name required>
                        </div>
                        <div class="form-group">
                            <label>落地页链接 <span class="text-red">*</span></label>
                            <input class="form-control" type="url" maxlength="2048" placeholder="https://example.com/products/..." data-aikaipin-shopify-landing-page-url required>
                            <p class="help-block">一个 CSV 文件对应一个落地页链接；每次导入新增一份独立产品页资料，不会覆盖已有数据。</p>
                        </div>
                        <label class="aikaipin-shopify-import-dropzone">
                            <input type="file" accept=".csv,text/csv" data-aikaipin-shopify-import-file>
                            <i class="fa fa-cloud-upload"></i>
                            <strong data-aikaipin-import-file-label>点击选择 Shopify 商品 CSV</strong>
                            <small data-aikaipin-import-file-hint>请选择从 Shopify 后台导出的商品 CSV；系统会先校验并预览，确认后保存为新的产品页；文件不超过 20 MB</small>
                        </label>
                        <div class="aikaipin-shopify-import-file-name" hidden data-aikaipin-shopify-import-file-name></div>
                        <div class="aikaipin-shopify-import-preview" data-aikaipin-shopify-import-preview></div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal">取消</button>
                    <button type="button" class="btn btn-primary" data-aikaipin-shopify-import-preview-button><i class="fa fa-search"></i> 校验并预览</button>
                    <button type="button" class="btn btn-success" hidden data-aikaipin-shopify-import-confirm><i class="fa fa-check"></i> 保存为新产品页</button>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection
