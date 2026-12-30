@extends('portal.layout')

@section('page_title', __('product_requests.link_skus.title'))

@php
    $portalOrigin = rtrim(request()->getSchemeAndHttpHost(), '/');
    $t = static fn (string $key, array $replace = []): string => __('product_requests.'.$key, $replace);
    $clientConfig = [
        'csrfToken' => csrf_token(), 'noticeTitle' => $t('link_skus.title'), 'loading' => $t('common.loading'),
        'loadFailed' => $t('common.modal_load_failed'), 'submitFailed' => $t('common.modal_submit_failed'),
        'invalidFile' => $t('uploads.invalid_file'), 'tooMany' => $t('uploads.too_many', ['count' => ':count']),
        'removeImage' => $t('uploads.remove_image'), 'reuse' => $t('common.reuse'), 'reuseEmpty' => $t('procurement.reuse_empty'),
        'reuseSelected' => $t('procurement.reuse_selected', ['report_no' => ':report_no']),
        'reuseRequired' => $t('procurement.reuse_check_hint'), 'reuseFailed' => $t('common.modal_load_failed'),
        'pasteHint' => $t('uploads.paste_hint'), 'submitProgress' => $t('common.submit_progress'),
        'imageUploading' => $t('editor.uploading'), 'imageUploadFailed' => $t('editor.upload_failed'),
        'deleteConfirm' => $t('link_skus.delete_confirm'), 'deleteFailed' => $t('common.delete_failed'),
    ];
@endphp
@push('styles')
<link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/product-requests.css?v=20261125-03">
<link rel="stylesheet" href="{{ $portalOrigin }}/css/frontend-list-template.css?v=20261125-1">
<link rel="stylesheet" href="{{ $portalOrigin }}/css/product-request-link-sku-template.css?v=20261229-1">
@endpush
@push('scripts')
    @include('portals.product-requests.partials.sku-cost-tooltip')

<script>window.ErpProductRequestConfig = @json($clientConfig);</script>
<script src="{{ $portalOrigin }}/assets/erp/product-requests.js?v=20261219-01"></script>
<script src="{{ $portalOrigin }}/js/assistant-filter-multiselect.js?v=20261124-2"></script>
<script>
    (function () {
        const images = document.querySelectorAll('img[data-sku-thumbnail]');
        if (!images.length) return;
        const load = image => { image.src = image.dataset.skuThumbnail; };
        if (!window.IntersectionObserver) {
            images.forEach(load);
            return;
        }
        const observer = new IntersectionObserver(entries => {
            for (const entry of entries) {
                if (!entry.isIntersecting) continue;
                observer.unobserve(entry.target);
                load(entry.target);
            }
        }, {rootMargin: '200px 0px'});
        images.forEach(image => observer.observe(image));
    })();
</script>
@endpush

@section('content')
<section class="content flt product-request-page product-request-link-sku-template">
    <header class="content-header"><h1>{{ $t('link_skus.title') }}</h1><p>{{ $t('link_skus.subtitle') }}</p></header>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if(isset($errors) && $errors->has('import_file'))<div class="alert alert-danger">{{ $errors->first('import_file') }}</div>@endif
    <div class="box box-solid product-request-filter-box"><div class="box-header with-border"><h3 class="box-title"><i class="fa fa-filter"></i> {{ $t('filters.keyword') }}</h3></div><div class="box-body"><form class="product-request-filter-form" method="get" action="{{ route('product-requests.link-skus.index') }}" data-loading="region" data-loading-target=".product-request-table-box"><input type="hidden" name="per_page" value="{{ $filters['per_page'] }}"><div class="product-request-filter-grid"><div class="product-request-filter-field"><label>{{ $t('filters.keyword') }}</label><input class="form-control" name="keyword" value="{{ $filters['keyword'] }}" placeholder="{{ $t('link_skus.keyword_placeholder') }}"></div><div class="product-request-filter-field form-group"><label>{{ $t('link_skus.source') }}</label><select class="form-control" name="source" data-filter-multiselect data-placeholder="{{ $t('common.all') }}" data-search-placeholder="搜索数据来源"><option value="">{{ $t('common.all') }}</option>@foreach(['system', 'import'] as $sourceValue)<option value="{{ $sourceValue }}" @selected(($filters['source'] ?? '') === $sourceValue)>{{ $t('link_skus.source_'.$sourceValue) }}</option>@endforeach</select></div><div class="product-request-filter-field form-group"><label>{{ $t('link_skus.review_status') }}</label><select class="form-control" name="review_status" data-filter-multiselect data-placeholder="{{ $t('common.all') }}" data-search-placeholder="搜索审核状态"><option value="">{{ $t('common.all') }}</option><option value="pending" @selected(($filters['review_status'] ?? '') === 'pending')>{{ $t('link_skus.review_pending') }}</option><option value="done" @selected(($filters['review_status'] ?? '') === 'done')>{{ $t('link_skus.review_done') }}</option></select></div><div class="product-request-filter-field form-group"><label>是否可跑</label><select class="form-control" name="is_runnable" data-filter-multiselect data-placeholder="{{ $t('common.all') }}" data-search-placeholder="搜索可跑状态"><option value="">{{ $t('common.all') }}</option><option value="1" @selected(($filters['is_runnable'] ?? '') === '1')>可跑</option><option value="0" @selected(($filters['is_runnable'] ?? '') === '0')>不可跑</option></select></div><div class="product-request-filter-field form-group"><label>不可跑原因</label><select class="form-control" name="not_runnable_reason" data-filter-multiselect data-placeholder="{{ $t('common.all') }}" data-search-placeholder="搜索不可跑原因"><option value="">{{ $t('common.all') }}</option>@foreach(\App\Models\ProductRequestLinkSku::NOT_RUNNABLE_REASONS as $k => $label)<option value="{{ $k }}" @selected(($filters['not_runnable_reason'] ?? '') === $k)>{{ $label }}</option>@endforeach</select></div></div><div class="product-request-filter-actions"><button class="btn btn-primary" type="submit"><i class="fa fa-search"></i> {{ $t('common.search') }}</button><a class="btn btn-default" href="{{ route('product-requests.link-skus.index') }}">{{ $t('common.reset') }}</a></div></form></div></div>
    @php
        $salesSortDirection = (($filters['sort'] ?? '') === 'sales' && ($filters['direction'] ?? 'desc') === 'desc') ? 'asc' : 'desc';
        $salesSortUrl = request()->fullUrlWithQuery(['sort' => 'sales', 'direction' => $salesSortDirection, 'page' => 1]);
    @endphp
    <div class="box box-solid product-request-table-box"><div class="box-header with-border product-request-list-toolbar"><h3 class="box-title">{{ $t('link_skus.title') }}</h3><span class="product-request-toolbar-spacer"></span>@if($canImport ?? false)<button type="button" class="btn btn-info btn-sm" data-toggle="modal" data-target="#product-request-import-modal"><i class="fa fa-upload"></i> {{ $t('import.open_button') }}</button>@endif</div><div class="box-body table-responsive no-padding product-request-table-scroll"><table class="table table-hover product-request-table product-request-link-sku-table"><thead><tr><th class="product-request-sticky-left product-request-image-cell">{{ $t('table.product') }}</th><th class="product-request-image-cell-multi">实拍图</th><th>{{ $t('link_skus.product_name') }}</th><th>{{ $t('fields.pcl_product_no') }}</th><th class="product-request-sku-cell">{{ $t('table.skus') }}</th><th>投放链接</th><th><a href="{{ $salesSortUrl }}" class="product-request-sort-link">销量 @if(($filters['sort'] ?? '') === 'sales')<i class="fa fa-sort-{{ ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc' }}"></i>@else<i class="fa fa-sort"></i>@endif</a></th><th>提报运营</th><th>审核人员</th><th>提报时间</th><th>{{ $t('link_skus.source') }}</th><th>{{ $t('link_skus.review_status') }}</th><th>是否可跑</th><th>不可跑原因</th><th>{{ $t('table.supplier_url') }}</th><th>{{ $t('table.updated_at') }}</th><th class="product-request-sticky-right">{{ $t('common.operation') }}</th></tr></thead><tbody>
        @forelse($links as $link)
            @php
                $linkImages = array_values((array) ($link->images ?? []));
                $productName = trim((string) $link->product_name);
            @endphp
            <tr id="pr-row-{{ $link->id }}">
                <td class="product-request-sticky-left product-request-image-cell">
                    @php($imageUrl = route('product-requests.link-skus.product-image', $link).'?v='.$link->updated_at?->getTimestamp())
                    <img class="product-request-thumbnail" data-sku-thumbnail="{{ $imageUrl }}&amp;w=120"
                         width="46" height="46" loading="lazy" decoding="async" alt="{{ $t('link_skus.product_image_label') }}"
                         data-product-request-image-preview data-product-request-image-url="{{ $imageUrl }}"
                         data-product-request-image-alt="{{ $t('link_skus.product_image_label') }}">
                </td>
                <td class="product-request-image-cell-multi">
                    @forelse($linkImages as $imageIndex => $imagePath)
                        @php($imageUrl = route('product-requests.link-skus.image', [$link, $imageIndex]).'?v='.md5((string) $imagePath))
                        <img class="product-request-thumbnail" data-sku-thumbnail="{{ $imageUrl }}&amp;w=120"
                             width="46" height="46" loading="lazy" decoding="async" alt="实拍图 {{ $imageIndex + 1 }}"
                             data-product-request-image-preview data-product-request-image-url="{{ $imageUrl }}"
                             data-product-request-image-alt="实拍图 {{ $imageIndex + 1 }}">
                    @empty
                        <span class="text-muted">—</span>
                    @endforelse
                </td>
                <td class="product-request-name-cell" title="{{ $productName }}">{{ $productName !== '' ? $productName : $t('common.not_filled') }}</td>
                <td>{{ trim((string) $link->pcl_product_no) !== '' ? $link->pcl_product_no : $t('common.not_filled') }}</td>
                <td class="product-request-sku-cell">@include('portals.product-requests.partials.sku-tags', ['skus' => $link->skus, 'empty' => $t('common.not_available'), 'collapse' => true, 'collapseLimit' => 1])</td><td class="product-request-link-wrap">@forelse($link->placement_links ?? [] as $placementLink)<div><a href="{{ $placementLink }}" target="_blank" rel="noopener" title="{{ $placementLink }}">{{ $placementLink }}</a></div>@empty<span class="text-muted">{{ $t('common.not_filled') }}</span>@endforelse</td><td class="product-request-sales-cell">{{ number_format((float) ($link->sales_volume ?? 0), fmod((float) ($link->sales_volume ?? 0), 1.0) === 0.0 ? 0 : 2) }}</td><td class="product-request-multi-value-cell">@forelse($link->reporter_names ?? [] as $name)<div>{{ $name ?: '—' }}</div>@empty—@endforelse</td><td class="product-request-multi-value-cell">@forelse($link->reviewer_names ?? [] as $name)<div>{{ $name ?: '—' }}</div>@empty—@endforelse</td><td class="product-request-multi-value-cell">@forelse($link->reported_at_displays ?? [] as $date)<div>{{ $date ?: '—' }}</div>@empty—@endforelse</td><td><span class="flt-status" data-status="{{ ($link->source ?: 'system') === 'import' ? 'pending' : 'disabled' }}">{{ $t('link_skus.source_'.($link->source ?: 'system')) }}</span></td><td>@if($link->review_status === 'pending')<span class="flt-status" data-status="pending">{{ $t('link_skus.review_pending') }}</span><form class="product-request-inline-form" method="post" action="{{ route('product-requests.link-skus.review', $link) }}">@csrf<button type="submit" class="flt-row-action product-request-review-complete"><i class="fa fa-check"></i> {{ $t('link_skus.review_done_action') }}</button></form>@else<span class="flt-status" data-status="active">{{ $t('link_skus.review_done') }}</span>@endif</td><td>@if($link->is_runnable ?? true)<span class="flt-status" data-status="active">可跑</span>@else<span class="flt-status" data-status="rejected">不可跑</span>@endif</td><td>@if(!($link->is_runnable ?? true))<span class="flt-status product-request-reason-status" data-status="rejected">{{ $link->not_runnable_reason_label }}</span>@else<span class="text-muted">—</span>@endif</td><td class="product-request-link-wrap">@if($link->supplier_url)<a href="{{ $link->supplier_url }}" target="_blank" rel="noopener" title="{{ $link->supplier_url }}">{{ $link->supplier_url }}</a>@else{{ $t('common.not_filled') }}@endif</td><td>{{ optional($link->updated_at)->timezone('Asia/Shanghai')->format('Y-m-d H:i') }}</td><td class="product-request-sticky-right product-request-actions"><button type="button" class="btn btn-primary btn-xs product-request-action-button product-request-action-primary" data-product-request-modal-url="{{ route('product-requests.link-skus.edit', $link) }}"><i class="fa fa-edit"></i> {{ $t('common.edit') }}</button><button type="button" class="btn btn-danger btn-xs product-request-action-button" data-product-request-delete data-delete-url="{{ route('product-requests.link-skus.destroy', $link) }}" title="{{ $t('link_skus.delete_confirm') }}"><i class="fa fa-trash-o"></i> {{ $t('common.delete') }}</button></td></tr>
        @empty
            <tr><td colspan="17" class="product-request-empty">{{ $t('common.no_records') }}</td></tr>
        @endforelse
    </tbody></table></div>@include('portals.product-requests.link-skus.pagination', ['paginator' => $links])</div>
    @if($canImport ?? false)
    <div class="modal fade" id="product-request-import-modal" tabindex="-1" role="dialog" aria-labelledby="product-request-import-title">
        <div class="modal-dialog" role="document">
            <form method="post" action="{{ route('product-requests.link-skus.import') }}" enctype="multipart/form-data" class="modal-content">
                @csrf
                <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="{{ $t('common.close') }}"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="product-request-import-title"><i class="fa fa-upload"></i> {{ $t('import.title') }}</h4></div>
                <div class="modal-body">
                    <p class="text-muted">{{ $t('import.notice') }}</p>
                    <div class="product-request-import-header-rule"><i class="fa fa-list-alt"></i><span>{{ $t('import.headers') }}</span></div>
                    <label class="product-request-import-dropzone" for="product-request-import-file" data-file-selected-template="{{ $t('import.file_selected', ['name' => '__name__']) }}">
                        <input id="product-request-import-file" type="file" name="import_file" accept=".xls,.xlsx" required>
                        <i class="fa fa-cloud-upload"></i>
                        <strong>{{ $t('import.dropzone') }}</strong>
                        <span>{{ $t('import.file_hint') }}</span>
                        <em id="product-request-import-file-name"></em>
                    </label>
                    <div class="product-request-import-footer-note">
                        <span><i class="fa fa-info-circle"></i> {{ $t('import.rule_note') }}</span>
                        <a href="{{ route('product-requests.operation.import-template') }}" data-loading="download"><i class="fa fa-file-excel-o"></i> {{ $t('import.template_download') }}</a>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">{{ $t('common.cancel') }}</button><button type="submit" class="btn btn-success"><i class="fa fa-upload"></i> {{ $t('import.submit') }}</button></div>
            </form>
        </div>
    </div>
    <script>
        (function () {
            var zone = document.querySelector('.product-request-import-dropzone');
            var input = document.getElementById('product-request-import-file');
            var filename = document.getElementById('product-request-import-file-name');
            if (!zone || !input || !filename) return;
            var showFilename = function (file) {
                var template = zone.dataset.fileSelectedTemplate || '__name__';
                filename.textContent = file ? template.replace('__name__', file.name) : '';
                zone.classList.toggle('is-filled', Boolean(file));
            };
            input.addEventListener('change', function () {
                showFilename(this.files && this.files[0]);
            });
            ['dragenter', 'dragover'].forEach(function (eventName) {
                zone.addEventListener(eventName, function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    zone.classList.add('is-dragover');
                });
            });
            ['dragleave', 'drop'].forEach(function (eventName) {
                zone.addEventListener(eventName, function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    zone.classList.remove('is-dragover');
                });
            });
            zone.addEventListener('drop', function (event) {
                var file = event.dataTransfer && event.dataTransfer.files && event.dataTransfer.files[0];
                if (file) {
                    input.files = event.dataTransfer.files;
                    showFilename(file);
                }
            });
        })();
    </script>
    @endif
    @include('portals.product-requests.partials.modal')
</section>
@endsection
