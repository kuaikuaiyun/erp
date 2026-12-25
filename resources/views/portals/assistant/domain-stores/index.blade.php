@extends('portal.layout')

@section('page_title', __('assistant.domain_stores.title'))

@php
    $renewalDays = \App\Models\AssistantDomainStore::DOMAIN_RENEWAL_DAYS;
    $renewalStart = now('Asia/Shanghai')->startOfDay();
    $renewalEnd = $renewalStart->copy()->addDays($renewalDays)->endOfDay();
    $portalOrigin = rtrim(request()->getSchemeAndHttpHost(), '/');
    $t = static fn (string $key, array $replace = []): string => __('assistant.domain_stores.'.$key, $replace);
    $isWebLink = static fn (?string $value): bool => str_starts_with(strtolower(trim((string) $value)), 'http://')
        || str_starts_with(strtolower(trim((string) $value)), 'https://');
    $hasFilters = collect($filters)
        ->except(['per_page'])
        ->contains(static fn (mixed $value): bool => is_array($value) ? $value !== [] : $value !== '');
    $unmatchedFilterValue = '__unmatched__';
    $canSelectStores = $storeActions['edit'] || $storeActions['delete'] || $storeActions['export'];
    $javascriptTranslations = [
        'clickToCopy' => $t('javascript.click_to_copy'),
        'copied' => $t('javascript.copied'),
        'copyFailed' => $t('javascript.copy_failed'),
        'select' => $t('common.select'),
        'selected' => $t('common.selected'),
        'selectPage' => $t('selection.select_page'),
        'unselectPage' => $t('selection.unselect_page'),
        'selectionCount' => $t('selection.count', ['count' => '__count__']),
        'selectedCount' => $t('export.selected_count', ['count' => '__count__']),
        'batchDeleteCount' => $t('selection.batch_delete_count', ['count' => '__count__']),
        'batchCheckCount' => $t('selection.batch_check_count', ['count' => '__count__']),
        'selectBeforeDelete' => $t('javascript.select_before_delete'),
        'batchDeleteConfirm' => $t('javascript.batch_delete_confirm', ['count' => '__count__']),
        'batchCheckConfirm' => $t('javascript.batch_check_confirm', ['count' => '__count__']),
        'batchCheckInProgress' => $t('javascript.batch_check_in_progress', ['count' => '__count__']),
        'batchAccessSelectionCount' => $t('javascript.batch_access_selection_count', ['count' => '__count__']),
        'batchCheckMaxRecords' => $t('domain_check.max_records'),
        'selectBeforeExport' => $t('javascript.select_before_export'),
        'historyModalTitle' => __('assistant.review.modal', ['name' => '__name__']),
        'historyLoading' => $t('javascript.history_loading'),
        'historyEmpty' => $t('javascript.history_empty'),
        'historyLoadFailed' => $t('javascript.history_load_failed'),
        'expand' => $t('history.expand'),
        'collapse' => $t('history.collapse'),
        'deleteConfirm' => $t('javascript.delete_confirm', ['name' => '__name__']),
        'selectedFile' => $t('import.selected_file', ['name' => '__name__']),
    ];
    $tagJavascriptTranslations = [
        'remove' => $t('javascript.remove'),
        'removeTag' => $t('javascript.remove_tag', ['name' => '__name__']),
    ];
    $quickOptionJavascriptConfig = [
        'url' => route('assistant.domain-stores.quick-options.store'),
        'deleteUrl' => route('assistant.domain-stores.quick-options.destroy'),
        'translations' => [
            'empty' => $t('javascript.quick_option_empty'),
            'added' => $t('javascript.quick_option_added'),
            'failed' => $t('javascript.quick_option_failed'),
            'delete' => $t('form.delete_quick_option'),
            'deleteFailed' => $t('javascript.quick_option_delete_failed'),
        ],
    ];
    $modalJavascriptTranslations = [
        'loading' => $t('javascript.modal_loading'),
        'loadFailed' => $t('javascript.modal_load_failed'),
        'saveFailed' => $t('javascript.modal_save_failed'),
        'discardChanges' => $t('javascript.modal_discard_changes'),
        'saving' => $t('javascript.modal_saving'),
        'successTitle' => $t('messages.success_title'),
        'errorTitle' => $t('messages.error_title'),
    ];
    $batchUpdateJavascriptTranslations = [
        'selectionCount' => $t('javascript.batch_update_selection_count', ['count' => '__count__']),
        'selectBeforeUpdate' => $t('javascript.select_before_batch_update'),
        'maxRecords' => $t('batch_update.max_records', ['count' => 20]),
        'chooseFields' => $t('batch_update.choose_fields'),
        'chooseFieldsNotice' => $t('batch_update.choose_fields_notice'),
        'continueToEdit' => $t('batch_update.continue_to_edit'),
        'selectedFields' => $t('batch_update.selected_fields', ['count' => '__count__']),
        'backToFields' => $t('batch_update.back_to_fields'),
        'loading' => $t('javascript.modal_loading'),
        'loadFailed' => $t('javascript.modal_load_failed'),
        'saveFailed' => $t('javascript.modal_save_failed'),
        'saving' => $t('javascript.modal_saving'),
        'discardChanges' => $t('javascript.modal_discard_changes'),
        'saveAll' => __('assistant.review.preview'),
        'cancel' => $t('common.cancel'),
        'successTitle' => $t('messages.success_title'),
        'errorTitle' => $t('messages.error_title'),
    ];
    $ownershipJavascriptConfig = [
        'optionsUrl' => route('assistant.domain-stores.owners.options'),
        'translations' => [
            'selectionCount' => $t('javascript.owner_selection_count', ['count' => '__count__']),
            'loading' => $t('javascript.owner_candidates_loading'),
            'loadFailed' => $t('javascript.owner_candidates_failed'),
            'empty' => $t('javascript.owner_candidates_empty'),
            'disabled' => $t('form.owner_disabled'),
            'chooseOwner' => $t('javascript.owner_choose_required'),
            'chooseDepartmentFirst' => $t('javascript.owner_department_required'),
            'clearConfirm' => $t('javascript.owner_reserve_confirm', ['count' => '__count__']),
            'regionUnset' => $t('regions.unset'),
            'regionVaries' => $t('regions.by_store'),
            'keepManualRegion' => $t('regions.keep_existing'),
            'scopeSaving' => $t('javascript.owner_scope_saving'),
        ],
    ];
    $batchUpdateFieldGroups = [
        [
            'label' => $t('sections.shop_domain'),
            'fields' => [
                ['key' => 'shop_name', 'label' => $t('fields.shop_name')],
                ['key' => 'domain', 'label' => $t('fields.domain')],
                ['key' => 'shop_login_url', 'label' => $t('fields.shop_login_url')],
                ['key' => 'email', 'label' => $t('fields.email')],
                ['key' => 'domain_expires_at', 'label' => $t('fields.domain_expires_at')],
                ['key' => 'email_bound', 'label' => $t('fields.email_bound')],
            ],
        ],
        [
            'label' => __('assistant.review.owner_change'),
            'fields' => [
                ['key' => 'project', 'label' => $t('fields.project')],
                ['key' => 'user_name', 'label' => $t('form.user_name_label')],
            ],
        ],
        [
            'label' => $t('sections.system_payment'),
            'fields' => [
                ['key' => 'site_builder', 'label' => $t('fields.site_builder')],
                ['key' => 'erp', 'label' => $t('fields.erp')],
                ['key' => 'credit_card', 'label' => $t('fields.credit_card')],
                ['key' => 'wallet', 'label' => $t('fields.wallet')],
                ['key' => 'paypal', 'label' => $t('fields.paypal')],
                ['key' => 'other_payment', 'label' => $t('fields.other_payment')],
                ['key' => 'payment_card', 'label' => $t('fields.payment_card')],
            ],
        ],
        [
            'label' => $t('sections.shopify_app'),
            'fields' => [
                ['key' => 'store_prefix', 'label' => $t('fields.store_prefix')],
                ['key' => 'tongtu_prefix', 'label' => $t('fields.tongtu_prefix')],
                ['key' => 'shopify_client_id', 'label' => $t('fields.shopify_client_id')],
                ['key' => 'shopify_client_secret', 'label' => $t('fields.shopify_client_secret')],
            ],
        ],
        [
            'label' => $t('sections.status_expiry'),
            'fields' => [
                ['key' => 'shop_status', 'label' => $t('fields.shop_status')],
                ['key' => 'plan_expires_at', 'label' => $t('fields.plan_expires_at')],
                ['key' => 'remark', 'label' => $t('fields.remark')],
            ],
        ],
    ];
@endphp

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/assistant-store-review.css') }}?v=20261221-2">
    <link rel="stylesheet" href="{{ asset('css/assistant-store-operations.css') }}?v=20261223-1">
    @if ($canManageDepartmentAccess)
        <link rel="stylesheet" href="{{ asset('css/assistant-domain-store-permissions.css') }}?v=20261204-1">
        <link rel="stylesheet" href="{{ asset('css/frontend-list-template.css') }}?v=20261125-1">
    @endif
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/assistant-domain-stores-20261008-5.css">
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/assistant-domain-stores-index-20261009-1.css">
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/assistant-domain-stores-20261010-2.css?v=20261011-1">
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/assistant-domain-stores-batch-editor-20261010-1.css?v=20261021-2">
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/assistant-domain-stores-batch-field-select-20261010-1.css">
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/assistant-domain-stores-batch-expanded-20261010-1.css?v=20261010-2">
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/assistant-domain-stores-modal-20261009-1.css">
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/assistant-domain-stores-ownership-20261020-1.css?v=20261102-1">
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/assistant-domain-stores-form-20261021-1.css?v=20261221-2">
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/assistant-team-picker-20261023-1.css?v=20261023-1">
    <link rel="stylesheet" href="{{ asset('css/assistant-domain-stores-template-controls.css') }}?v=20261207-2">
    <link rel="stylesheet" href="{{ asset('css/assistant-store-columns.css') }}?v=20261221-4">
    <style>
        .assistant-domain-stores-table tbody tr.assistant-shop-status-stopped > td {
            background-color: #f8d7da !important;
            border-color: #efb8bd !important;
        }
        .assistant-domain-stores-table tbody tr.assistant-shop-status-abandoned > td {
            background-color: #fff3cd !important;
            border-color: #eadca8 !important;
        }
        .assistant-domain-stores-table.table-hover tbody tr.assistant-shop-status-stopped:hover > td {
            background-color: #f3c6ca !important;
        }
        .assistant-domain-stores-table.table-hover tbody tr.assistant-shop-status-abandoned:hover > td {
            background-color: #f9e7ad !important;
        }
        .assistant-domain-renewal-box { background:#fff8e5; border:1px solid #f2cf79; border-left:4px solid #e6a51f; border-radius:7px; color:#74520d; margin-bottom:14px; padding:11px 14px; }
        .assistant-domain-renewal-box summary { align-items:center; cursor:pointer; display:flex; gap:10px; list-style:none; }
        .assistant-domain-renewal-box summary::-webkit-details-marker { display:none; }
        .assistant-domain-renewal-box summary strong { font-size:15px; }
        .assistant-domain-renewal-box summary .fa-angle-down { margin-left:auto; transition:transform .2s; }
        .assistant-domain-renewal-box[open] summary .fa-angle-down { transform:rotate(180deg); }
        .assistant-domain-renewal-table-wrap { background:#fff; border:1px solid #efdda9; border-radius:6px; margin-top:11px; max-height:360px; overflow:auto; }
        .assistant-domain-renewal-table { margin-bottom: 0; }
        .assistant-domain-renewal-table th { background:#fffaf0; color:#725514; position:sticky; top:0; z-index:1; }
        .assistant-domain-renewal-table th, .assistant-domain-renewal-table td { padding:8px 10px !important; vertical-align:middle !important; white-space:nowrap; }
        .assistant-domain-renewal-days { color: #d35400; font-weight: 600; }
        .assistant-domain-renewal-form { display: inline-block; margin: 0; }
        .assistant-domain-expiry-meta { display: block; margin-top: 4px; }
    </style>
@endpush

@section('content')
    <section class="content-header">
        <h1>{{ $t('title') }} <small>{{ $t('subtitle') }}</small></h1>
    </section>

    <section class="content assistant-domain-stores-page">
        @if ($errors->has('import_file') || $errors->has('scope') || $errors->has('department_ids') || $errors->has('selected_ids') || $errors->has('operation_department_id') || $errors->has('owner_user_id') || $errors->has('owner_effective_at') || $errors->has('scopes') || $errors->batchUpdate->any())
            <div class="alert alert-danger {{ $errors->has('import_file') ? 'assistant-import-errors' : ($errors->has('department_ids') ? 'assistant-batch-access-errors' : ($errors->batchUpdate->any() ? 'assistant-batch-update-errors' : 'assistant-export-errors')) }}" role="alert">
                {{ $errors->first('import_file') ?: $errors->first('department_ids') ?: $errors->first('selected_ids') ?: $errors->first('operation_department_id') ?: $errors->first('owner_user_id') ?: $errors->first('owner_effective_at') ?: $errors->first('scopes') ?: $errors->batchUpdate->first() ?: $errors->first('scope') }}
            </div>
        @endif

        @if (session('import_errors'))
            @php
                $importErrors = collect(session('import_errors'));
            @endphp
            <div class="alert alert-warning" role="alert">
                <strong>{{ $t('import.errors_title', ['count' => $importErrors->count()]) }}</strong>
                <div class="assistant-import-error-list" role="list">
                    @foreach ($importErrors->take(20) as $error)
                        <div class="assistant-import-error-card" role="listitem">
                            <div class="assistant-import-error-row">{{ $t('import.row', ['row' => $error['row']]) }}</div>
                            @foreach (($error['issues'] ?? [['field' => $t('import.data_field'), 'value' => $t('common.empty'), 'reason' => $error['message'] ?? $t('validation.invalid'), 'hint' => null]]) as $issue)
                                <div class="assistant-import-error-issue">
                                    <strong>{{ $issue['field'] }}</strong>
                                    <span class="assistant-import-error-value">{{ $t('import.value', ['value' => $issue['value']]) }}</span>
                                    <span class="assistant-import-error-reason">{{ $t('import.reason', ['reason' => $issue['reason']]) }}</span>
                                    @if (!empty($issue['hint']))
                                        <span class="assistant-import-error-hint">{{ $issue['hint'] }}</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
                @if ($importErrors->count() > 20)
                    <span>{{ $t('import.remaining_errors', ['count' => $importErrors->count() - 20]) }}</span>
                @endif
            </div>
        @endif

        <div class="box box-solid assistant-domain-stores-filter">
            <div class="box-body">
                <form method="get" action="{{ route('assistant.domain-stores.index') }}" class="form-inline" data-loading="region" data-loading-target=".assistant-domain-stores-list">
                    <input type="hidden" name="per_page" value="{{ $filters['per_page'] }}">
                    <div class="form-group">
                        <label class="sr-only" for="assistant-store-keyword">{{ $t('common.search') }}</label>
                        <input id="assistant-store-keyword" class="form-control" type="search" name="keyword" value="{{ $filters['keyword'] }}" placeholder="{{ $t('filters.keyword_placeholder') }}">
                    </div>
                    <button type="submit" class="btn btn-default"><i class="fa fa-search"></i> {{ $t('common.search') }}</button>
                    <input id="assistant-advanced-filters-toggle" class="assistant-advanced-filters-toggle" type="checkbox" checked>
                    <label for="assistant-advanced-filters-toggle" class="btn btn-default assistant-advanced-filters-toggle-button"><i class="fa fa-sliders"></i> {{ $t('common.more_filters') }}</label>
                    @if ($hasFilters)
                        <a href="{{ route('assistant.domain-stores.index', ['per_page' => $filters['per_page']]) }}" class="btn btn-link" data-loading="region" data-loading-target=".assistant-domain-stores-list">{{ $t('common.clear_filters') }}</a>
                    @endif
                    @if ($canSyncEmailPurchases || $storeActions['export'] || $storeActions['import'] || $storeActions['create'] || $canManageDepartmentAccess)
                        <div class="assistant-batch-actions pull-right">
                            @if ($canSyncEmailPurchases)
                                <button type="submit" form="assistant-email-purchase-sync-form" class="btn btn-info"><i class="fa fa-envelope"></i> {{ $t('common.sync_email_purchases') }}</button>
                            @endif
                            @if ($canManageDepartmentAccess)
                                <button type="button" class="btn btn-default" data-toggle="modal" data-target="#assistant-department-permissions-modal"><i class="fa fa-lock" aria-hidden="true"></i> {{ $t('operation_permissions.title') }}</button>
                                <button type="button" class="btn btn-default" data-toggle="modal" data-target="#assistant-team-mapping-modal"><i class="fa fa-sitemap" aria-hidden="true"></i> {{ $t('team_mapping.title') }}</button>
                            @endif
                            @if ($storeActions['export'])
                                <button type="button" class="btn btn-default" data-toggle="modal" data-target="#assistant-export-modal"><i class="fa fa-download"></i> {{ $t('common.export') }}</button>
                            @endif
                            @if ($storeActions['import'])
                                <button type="button" class="btn btn-default" data-toggle="modal" data-target="#assistant-import-modal"><i class="fa fa-upload"></i> {{ $t('common.import') }}</button>
                            @endif
                            @if ($storeActions['create'])
                                <a href="{{ route('assistant.domain-stores.create') }}" class="btn btn-success assistant-editor-trigger" data-loading="off" data-editor-title="{{ $t('create_title') }}"><i class="fa fa-plus"></i> {{ $t('common.add') }}</a>
                            @endif
                        </div>
                    @endif
                    <div class="assistant-advanced-filters">
                        <div class="assistant-advanced-filter-grid">
                            <div class="assistant-advanced-filter-field assistant-advanced-filter-date-range">
                                <label>{{ $t('fields.date') }}</label>
                                <div><input type="date" class="form-control" name="created_from" value="{{ $filters['created_from'] }}" aria-label="{{ $t('filters.range_start', ['field' => $t('fields.date')]) }}"><span>{{ $t('common.from') }}</span><input type="date" class="form-control" name="created_to" value="{{ $filters['created_to'] }}" aria-label="{{ $t('filters.range_end', ['field' => $t('fields.date')]) }}"></div>
                            </div>
                            <div class="assistant-advanced-filter-field form-group"><label for="filter-shop-status">{{ $t('fields.shop_status') }}</label><select id="filter-shop-status" class="form-control" name="shop_status" data-filter-multiselect data-placeholder="{{ $t('common.all') }}" data-search-placeholder="搜索{{ $t('fields.shop_status') }}"><option value="">{{ $t('common.all') }}</option>@foreach ($shopStatusLabels as $value => $label)<option value="{{ $value }}" @selected($filters['shop_status'] === $value)>{{ $label }}</option>@endforeach</select></div>
                            <div class="assistant-advanced-filter-field form-group"><label for="filter-domain-check">{{ $t('fields.domain_check') }}</label><select id="filter-domain-check" class="form-control" name="domain_check_status" data-filter-multiselect data-placeholder="{{ $t('common.all') }}" data-search-placeholder="搜索{{ $t('fields.domain_check') }}"><option value="">{{ $t('common.all') }}</option>@foreach ($domainCheckLabels as $value => $label)<option value="{{ $value }}" @selected($filters['domain_check_status'] === $value)>{{ $label }}</option>@endforeach</select></div>
                            @if ($canManageDepartmentAccess)
                                <div class="assistant-advanced-filter-field form-group"><label for="filter-department">{{ $t('filters.department') }}</label><select id="filter-department" class="form-control" name="department_id" data-filter-multiselect data-placeholder="{{ $t('filters.all_departments') }}" data-search-placeholder="搜索{{ $t('filters.department') }}"><option value="">{{ $t('filters.all_departments') }}</option>@foreach ($assistantChildDepartments as $department)<option value="{{ $department->getKey() }}" @selected($filters['department_id'] === (string) $department->getKey())>{{ $department->name }}</option>@endforeach</select></div>
                            @endif
                            <div class="assistant-advanced-filter-field form-group"><label id="filter-site-builder-label">{{ $t('fields.site_builder') }}</label><select class="form-control" name="site_builder[]" multiple data-filter-multiselect data-placeholder="{{ $t('filters.all_values', ['field' => $t('fields.site_builder')]) }}" data-search-placeholder="{{ $t('filters.search_values', ['field' => $t('fields.site_builder')]) }}" data-no-results="{{ $t('filters.no_matching_values') }}" data-clear-text="{{ $t('filters.clear_values') }}" data-select-all-text="{{ $t('filters.select_all_values') }}"><option value="{{ $unmatchedFilterValue }}" @selected(in_array($unmatchedFilterValue, $filters['site_builder'], true))>{{ $t('filters.unmatched_value') }}</option>@foreach ($filterChoices['site_builder'] as $value)<option value="{{ $value }}" @selected(in_array($value, $filters['site_builder'], true))>{{ $siteBuilderOptions[$value] ?? $value }}</option>@endforeach</select></div>
                            <div class="assistant-advanced-filter-field"><label for="filter-shop-name">{{ $t('fields.shop_name') }}</label><input id="filter-shop-name" class="form-control" name="shop_name" value="{{ $filters['shop_name'] }}"></div>
                            <div class="assistant-advanced-filter-field"><label for="filter-domain">{{ $t('fields.domain') }}</label><input id="filter-domain" class="form-control" name="domain" value="{{ $filters['domain'] }}"></div>
                            <div class="assistant-advanced-filter-field assistant-advanced-filter-date-range">
                                <label>{{ $t('fields.domain_expires_at') }}</label>
                                <div><input type="date" class="form-control" name="domain_expires_from" value="{{ $filters['domain_expires_from'] }}" aria-label="{{ $t('filters.range_start', ['field' => $t('fields.domain_expires_at')]) }}"><span>{{ $t('common.from') }}</span><input type="date" class="form-control" name="domain_expires_to" value="{{ $filters['domain_expires_to'] }}" aria-label="{{ $t('filters.range_end', ['field' => $t('fields.domain_expires_at')]) }}"></div>
                            </div>
                            <div class="assistant-advanced-filter-field form-group">
                                <label for="filter-domain-renewal-status">域名续费提醒</label>
                                <select id="filter-domain-renewal-status" class="form-control" name="domain_renewal_status" data-filter-multiselect data-placeholder="全部" data-search-placeholder="搜索域名续费状态">
                                    <option value="">全部</option>
                                    <option value="expiring" @selected($filters['domain_renewal_status'] === 'expiring')>{{ $renewalDays }}天内到期（需要续费）</option>
                                    <option value="exempt" @selected($filters['domain_renewal_status'] === 'exempt')>已设置无需续费</option>
                                </select>
                            </div>
                            <div class="assistant-advanced-filter-field"><label for="filter-email">{{ $t('fields.email') }}</label><input id="filter-email" class="form-control" name="email" value="{{ $filters['email'] }}"></div>
                            <div class="assistant-advanced-filter-field form-group"><label for="filter-email-bound">{{ $t('fields.email_binding') }}</label><select id="filter-email-bound" class="form-control" name="email_bound" data-filter-multiselect data-placeholder="{{ $t('common.all') }}" data-search-placeholder="搜索{{ $t('fields.email_binding') }}"><option value="">{{ $t('common.all') }}</option><option value="1" @selected($filters['email_bound'] === '1')>{{ $t('common.yes') }}</option><option value="0" @selected($filters['email_bound'] === '0')>{{ $t('common.no') }}</option></select></div>
                            <div class="assistant-advanced-filter-field form-group"><label for="filter-email-purchased">{{ $t('fields.email_purchase') }}</label><select id="filter-email-purchased" class="form-control" name="email_purchased" data-filter-multiselect data-placeholder="{{ $t('common.all') }}" data-search-placeholder="搜索{{ $t('fields.email_purchase') }}"><option value="">{{ $t('common.all') }}</option><option value="1" @selected($filters['email_purchased'] === '1')>{{ $t('common.yes') }}</option><option value="0" @selected($filters['email_purchased'] === '0')>{{ $t('common.no') }}</option></select></div>
                            <div class="assistant-advanced-filter-field form-group">
                                <label id="filter-team-label">{{ $t('fields.team') }}</label>
                                <select class="form-control" name="team[]" multiple data-filter-multiselect data-placeholder="{{ $t('filters.all_values', ['field' => $t('fields.team')]) }}" data-search-placeholder="{{ $t('filters.search_values', ['field' => $t('fields.team')]) }}" data-no-results="{{ $t('filters.no_matching_values') }}" data-clear-text="{{ $t('filters.clear_values') }}" data-select-all-text="{{ $t('filters.select_all_values') }}">
                                    <option value="{{ $unmatchedFilterValue }}" @selected(in_array($unmatchedFilterValue, $filters['team'], true))>{{ $t('filters.unmatched_value') }}</option>
                                    @foreach ($filterChoices['team'] as $value)
                                        <option value="{{ $value }}" @selected(in_array($value, $filters['team'], true))>{{ $value }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="assistant-advanced-filter-field form-group"><label id="filter-project-label">{{ $t('fields.project') }}</label><select class="form-control" name="project[]" multiple data-filter-multiselect data-placeholder="{{ $t('filters.all_values', ['field' => $t('fields.project')]) }}" data-search-placeholder="{{ $t('filters.search_values', ['field' => $t('fields.project')]) }}" data-no-results="{{ $t('filters.no_matching_values') }}" data-clear-text="{{ $t('filters.clear_values') }}" data-select-all-text="{{ $t('filters.select_all_values') }}"><option value="{{ $unmatchedFilterValue }}" @selected(in_array($unmatchedFilterValue, $filters['project'], true))>{{ $t('filters.unmatched_value') }}</option>@foreach ($filterChoices['project'] as $value)<option value="{{ $value }}" @selected(in_array($value, $filters['project'], true))>{{ $value }}</option>@endforeach</select></div>
                            <div class="assistant-advanced-filter-field form-group">
                                <label for="filter-region">{{ $t('fields.region') }}</label>
                                <select id="filter-region" class="form-control" name="region" data-filter-multiselect
                                    data-placeholder="{{ $t('common.all') }}" data-search-placeholder="{{ $t('filters.search_values', ['field' => $t('fields.region')]) }}"
                                    data-no-results="{{ $t('filters.no_matching_values') }}">
                                    <option value="">{{ $t('common.all') }}</option>
                                    <option value="{{ $unmatchedFilterValue }}" @selected($filters['region'] === $unmatchedFilterValue)>{{ $t('regions.unset') }}</option>
                                    @foreach (array_intersect_key($regionLabels, array_flip($filterChoices['region'])) as $code => $label)
                                        <option value="{{ $code }}" @selected($filters['region'] === $code)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="assistant-advanced-filter-field form-group"><label for="filter-owner-assignment">{{ $t('filters.owner_assignment') }}</label><select id="filter-owner-assignment" class="form-control" name="owner_assignment" data-filter-multiselect data-placeholder="{{ $t('common.all') }}" data-search-placeholder="搜索{{ $t('filters.owner_assignment') }}"><option value="">{{ $t('common.all') }}</option><option value="assigned" @selected($filters['owner_assignment'] === 'assigned')>{{ $t('filters.owner_assigned') }}</option><option value="unassigned" @selected($filters['owner_assignment'] === 'unassigned')>{{ $t('filters.owner_unassigned') }}</option></select></div>
                            @if ($canSeeOrderAlerts ?? false)
                                <div class="assistant-advanced-filter-field form-group">
                                    <label for="filter-order-alert">{{ $t('order_alert.label') }}</label>
                                    <select id="filter-order-alert" class="form-control" name="order_alert" data-filter-multiselect
                                        data-placeholder="{{ $t('common.all') }}"
                                        data-search-placeholder="{{ $t('filters.search_values', ['field' => $t('order_alert.label')]) }}"
                                        data-no-results="{{ $t('filters.no_matching_values') }}">
                                        <option value="">{{ $t('common.all') }}</option>
                                        <option value="1" @selected($filters['order_alert'] === '1')>{{ $t('order_alert.pending') }}</option>
                                        <option value="0" @selected($filters['order_alert'] === '0')>{{ $t('order_alert.inactive') }}</option>
                                    </select>
                                </div>
                            @endif
                            <div class="assistant-advanced-filter-field form-group"><label id="filter-erp-label">{{ $t('fields.erp') }}</label><select class="form-control" name="erp[]" multiple data-filter-multiselect data-placeholder="{{ $t('filters.all_values', ['field' => $t('fields.erp')]) }}" data-search-placeholder="{{ $t('filters.search_values', ['field' => $t('fields.erp')]) }}" data-no-results="{{ $t('filters.no_matching_values') }}" data-clear-text="{{ $t('filters.clear_values') }}" data-select-all-text="{{ $t('filters.select_all_values') }}"><option value="{{ $unmatchedFilterValue }}" @selected(in_array($unmatchedFilterValue, $filters['erp'], true))>{{ $t('filters.unmatched_value') }}</option>@foreach ($filterChoices['erp'] as $value)<option value="{{ $value }}" @selected(in_array($value, $filters['erp'], true))>{{ $erpOptions[$value] ?? $value }}</option>@endforeach</select></div>
                            <div class="assistant-advanced-filter-field form-group"><label id="filter-credit-card-label">{{ $t('fields.credit_card') }}</label><select class="form-control" name="credit_card[]" multiple data-filter-multiselect data-placeholder="{{ $t('filters.all_values', ['field' => $t('fields.credit_card')]) }}" data-search-placeholder="{{ $t('filters.search_values', ['field' => $t('fields.credit_card')]) }}" data-no-results="{{ $t('filters.no_matching_values') }}" data-clear-text="{{ $t('filters.clear_values') }}" data-select-all-text="{{ $t('filters.select_all_values') }}">@foreach ($filterChoices['credit_card'] as $value)<option value="{{ $value }}" @selected(in_array($value, $filters['credit_card'], true))>{{ $creditCardOptions[$value] ?? $value }}</option>@endforeach</select></div>
                            <div class="assistant-advanced-filter-field form-group"><label id="filter-wallet-label">{{ $t('fields.wallet') }}</label><select class="form-control" name="wallet[]" multiple data-filter-multiselect data-placeholder="{{ $t('filters.all_values', ['field' => $t('fields.wallet')]) }}" data-search-placeholder="{{ $t('filters.search_values', ['field' => $t('fields.wallet')]) }}" data-no-results="{{ $t('filters.no_matching_values') }}" data-clear-text="{{ $t('filters.clear_values') }}" data-select-all-text="{{ $t('filters.select_all_values') }}">@foreach ($filterChoices['wallet'] as $value)<option value="{{ $value }}" @selected(in_array($value, $filters['wallet'], true))>{{ $walletOptions[$value] ?? $value }}</option>@endforeach</select></div>
                            <div class="assistant-advanced-filter-field form-group"><label id="filter-paypal-label">{{ $t('fields.paypal') }}</label><select class="form-control" name="paypal[]" multiple data-filter-multiselect data-placeholder="{{ $t('filters.all_values', ['field' => $t('fields.paypal')]) }}" data-search-placeholder="{{ $t('filters.search_values', ['field' => $t('fields.paypal')]) }}" data-no-results="{{ $t('filters.no_matching_values') }}" data-clear-text="{{ $t('filters.clear_values') }}" data-select-all-text="{{ $t('filters.select_all_values') }}">@foreach ($filterChoices['paypal'] as $value)<option value="{{ $value }}" @selected(in_array($value, $filters['paypal'], true))>{{ $paypalOptions[$value] ?? $value }}</option>@endforeach</select></div>
                            <div class="assistant-advanced-filter-field form-group"><label id="filter-other-payment-label">{{ $t('fields.other_payment') }}</label><select class="form-control" name="other_payment[]" multiple data-filter-multiselect data-placeholder="{{ $t('filters.all_values', ['field' => $t('fields.other_payment')]) }}" data-search-placeholder="{{ $t('filters.search_values', ['field' => $t('fields.other_payment')]) }}" data-no-results="{{ $t('filters.no_matching_values') }}" data-clear-text="{{ $t('filters.clear_values') }}" data-select-all-text="{{ $t('filters.select_all_values') }}">@foreach ($filterChoices['other_payment'] as $value)<option value="{{ $value }}" @selected(in_array($value, $filters['other_payment'], true))>{{ $otherPaymentOptions[$value] ?? $value }}</option>@endforeach</select></div>
                            <div class="assistant-advanced-filter-field"><label for="filter-login-url">{{ $t('fields.shop_login_url') }}</label><input id="filter-login-url" class="form-control" name="shop_login_url" value="{{ $filters['shop_login_url'] }}"></div>
                            <div class="assistant-advanced-filter-field assistant-advanced-filter-date-range">
                                <label>{{ $t('fields.plan_expires_at') }}</label>
                                <div><input type="date" class="form-control" name="plan_expires_from" value="{{ $filters['plan_expires_from'] }}" aria-label="{{ $t('filters.range_start', ['field' => $t('fields.plan_expires_at')]) }}"><span>{{ $t('common.from') }}</span><input type="date" class="form-control" name="plan_expires_to" value="{{ $filters['plan_expires_to'] }}" aria-label="{{ $t('filters.range_end', ['field' => $t('fields.plan_expires_at')]) }}"></div>
                            </div>
                            <div class="assistant-advanced-filter-field"><label for="filter-payment-card">{{ $t('fields.payment_card_short') }}</label><input id="filter-payment-card" class="form-control" name="payment_card" value="{{ $filters['payment_card'] }}"></div>
                            <div class="assistant-advanced-filter-field"><label for="filter-last-operator">{{ $t('fields.last_operator') }}</label><input id="filter-last-operator" class="form-control" name="last_operator_name" value="{{ $filters['last_operator_name'] }}"></div>
                            <div class="assistant-advanced-filter-field assistant-advanced-filter-date-range">
                                <label>{{ $t('fields.operation_time') }}</label>
                                <div><input type="date" class="form-control" name="updated_from" value="{{ $filters['updated_from'] }}" aria-label="{{ $t('filters.range_start', ['field' => $t('fields.operation_time')]) }}"><span>{{ $t('common.from') }}</span><input type="date" class="form-control" name="updated_to" value="{{ $filters['updated_to'] }}" aria-label="{{ $t('filters.range_end', ['field' => $t('fields.operation_time')]) }}"></div>
                            </div>
                            <div class="assistant-advanced-filter-field assistant-advanced-filter-wide"><label for="filter-remark">{{ $t('fields.remark') }}</label><input id="filter-remark" class="form-control" name="remark" value="{{ $filters['remark'] }}"></div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        @if ($domainRenewalReminderStores->isNotEmpty())
            <details class="assistant-domain-renewal-box">
                <summary>
                    <i class="fa fa-bell-o fa-lg"></i>
                    <div><strong>{{ number_format($domainRenewalReminderStores->count()) }} 家店铺域名将在{{ $renewalDays }}天内到期</strong><div>点击查看具体店铺；确认无需续费的店铺可直接关闭提醒。</div></div>
                    <i class="fa fa-angle-down"></i>
                </summary>
                <div class="assistant-domain-renewal-table-wrap table-responsive">
                    <table class="table table-hover assistant-domain-renewal-table">
                        <thead><tr><th>店铺</th><th>域名</th><th>域名到期日</th><th>剩余天数</th><th>归属人</th>@if ($storeActions['edit'])<th>{{ $t('fields.action') }}</th>@endif</tr></thead>
                        <tbody>
                        @foreach ($domainRenewalReminderStores as $reminderStore)
                            @php
                                $remainingDays = (int) now('Asia/Shanghai')->startOfDay()->diffInDays($reminderStore->domain_expires_at->copy()->startOfDay(), false);
                            @endphp
                            <tr>
                                <td>{{ $reminderStore->shop_name ?: '—' }}</td>
                                <td>{{ $reminderStore->domain ?: '—' }}</td>
                                <td>{{ $reminderStore->domain_expires_at?->format('Y-m-d') ?: '—' }}</td>
                                <td><span class="assistant-domain-renewal-days">{{ $remainingDays }} 天</span></td>
                                <td>
                                    @include('portals.assistant.domain-stores.renewal-owner', ['store' => $reminderStore])
                                </td>
                                @if ($storeActions['edit'])
                                    <td>
                                        <form method="post" action="{{ route('assistant.domain-stores.domain-renewal-reminder.update', $reminderStore) }}" class="assistant-domain-renewal-form" data-domain-renewal-form data-domain="{{ $reminderStore->domain ?: $reminderStore->shop_name }}" data-exempt="1">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="exempt" value="1">
                                            <input type="hidden" name="reason" value="">
                                            <button type="submit" class="btn btn-warning btn-xs"><i class="fa fa-bell-slash"></i> 无需续费</button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif

        @if ($canSyncEmailPurchases)
            <form id="assistant-email-purchase-sync-form" method="post" action="{{ route('assistant.domain-stores.email-purchases.sync') }}" data-loading="button">
                @csrf
                <input type="hidden" name="return_to" value="{{ request()->fullUrl() }}">
            </form>
        @endif

        <div class="assistant-list-utility-bar">
            <div class="assistant-selection-summary">
                @if ($canSelectStores)
                    <span id="assistant-current-selection-count" data-count-template="{{ $t('selection.count', ['count' => '__count__']) }}">{{ $t('selection.count', ['count' => 0]) }}</span>
                    @if ($storeActions['edit'])
                        <button type="button" class="btn btn-primary btn-sm" id="assistant-batch-update-trigger" data-toggle="modal" data-target="#assistant-batch-update-modal" data-batch-editor-url="{{ route('assistant.domain-stores.batch-edit') }}" hidden><i class="fa fa-pencil-square-o"></i> {{ $t('selection.batch_update') }}</button>
                        <form method="post" action="{{ route('assistant.domain-stores.check-batch') }}" class="assistant-batch-check-form" id="assistant-batch-check-form" hidden>
                            @csrf
                            <span id="assistant-batch-check-inputs"></span>
                            <button type="submit" class="btn btn-info btn-sm" id="assistant-batch-check-button"><i class="fa fa-refresh"></i> {{ $t('selection.batch_check') }}</button>
                        </form>
                    @endif
                    @if ($storeActions['delete'])
                        <form method="post" action="{{ route('assistant.domain-stores.destroy-batch') }}" class="assistant-batch-delete-form" id="assistant-batch-delete-form" hidden>
                            @csrf
                            @method('DELETE')
                            <span id="assistant-batch-delete-inputs"></span>
                            <button type="submit" class="btn btn-danger btn-sm" id="assistant-batch-delete-button"><i class="fa fa-trash"></i> {{ $t('selection.batch_delete') }}</button>
                        </form>
                    @endif
                    @if ($canManageDepartmentAccess)
                        <button type="button" class="btn btn-primary btn-sm assistant-batch-access-trigger" id="assistant-batch-access-trigger" data-toggle="modal" data-target="#assistant-batch-access-modal" hidden><i class="fa fa-share-alt"></i> {{ $t('selection.batch_manage_access') }}</button>
                    @endif
                    @if ($canManageStoreOwnership)
                        <button type="button" class="btn btn-success btn-sm" id="assistant-batch-owner-trigger" data-toggle="modal" data-target="#assistant-batch-owner-modal" hidden><i class="fa fa-user"></i> {{ $t('selection.batch_manage_owner') }}</button>
                    @endif
                    @if ($canConfigureStoreOwnership)
                        <button type="button" class="btn btn-default btn-sm" data-toggle="modal" data-target="#assistant-owner-scope-modal"><i class="fa fa-sitemap"></i> {{ $t('selection.configure_owner_scopes') }}</button>
                    @endif
                @elseif (!in_array(true, $storeActions, true))
                    <span class="text-muted"><i class="fa fa-eye"></i> {{ $t('selection.readonly') }}</span>
                @endif
            </div>
            <div class="assistant-list-top-pagination">
                @include('portals.assistant.domain-stores.partials.pagination', ['stores' => $stores, 'filters' => $filters])
            </div>
        </div>

        <div class="box box-solid assistant-domain-stores-list">
            <div class="box-body no-padding table-responsive">
                <table class="table table-hover assistant-domain-stores-table">
                    <colgroup>
                        <col class="assistant-selection-column" data-column-key="selection">
                        <col data-column-key="base">
                        <col data-column-key="ownership">
                        <col data-column-key="payment">
                        <col data-column-key="terms">
                        <col data-column-key="audit">
                        <col class="assistant-action-column" data-column-key="actions">
                    </colgroup>
                    <thead>
                    <tr>
                        <th scope="col" class="assistant-selection-column" data-column-key="selection">
                            @if ($canSelectStores)
                                <button type="button" class="btn btn-default btn-xs assistant-select-all assistant-table-select-all" aria-pressed="false" aria-label="{{ $t('selection.select_page') }}">{{ $t('selection.select_page') }}</button>
                            @endif
                        </th>
                        <th scope="col" data-column-key="base">{{ $t('list_headers.base') }}</th>
                        <th scope="col" data-column-key="ownership">{{ $t('list_headers.ownership') }}</th>
                        <th scope="col" data-column-key="payment">{{ $t('list_headers.payment') }}</th>
                        <th scope="col" data-column-key="terms">{{ $t('list_headers.terms') }}</th>
                        <th scope="col" data-column-key="audit">{{ $t('list_headers.audit') }}</th>
                        <th scope="col" class="assistant-action-column" data-column-key="actions"><span>{{ $t('fields.action') }}</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($stores as $store)
                        <tr class="assistant-store-row @if($store->shop_status === \App\Models\AssistantDomainStore::SHOP_STATUS_STOPPED) assistant-shop-status-stopped @elseif($store->shop_status === \App\Models\AssistantDomainStore::SHOP_STATUS_ABANDONED) assistant-shop-status-abandoned @endif">
                            <td class="assistant-selection-column assistant-record-selection-cell" rowspan="2">
                                @if ($canSelectStores)
                                    <button type="button" class="btn btn-default btn-xs assistant-row-selector" data-store-id="{{ $store->getKey() }}" aria-pressed="false" aria-label="{{ $t('selection.select_record', ['name' => $store->shop_name]) }}">{{ $t('common.select') }}</button>
                                @endif
                            </td>
                            @php($emailPurchaseStatus = $store->email_purchase_sync_status ?? ($store->email_purchased ? 'current' : 'never'))
                            <td class="store-module">
                                <dl>
                                    <dt>{{ $t('list_headers.shop_name') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd>
                                        <span class="assistant-field-value assistant-field-strong">{{ $store->shop_name }}</span>
                                        @if (filled($store->original_shop_name) && $store->original_shop_name !== trim((string) $store->shop_name))
                                            <span class="text-muted" title="{{ $t('list_headers.original_shop_name') }}">
                                                <i class="fa fa-long-arrow-left assistant-field-history-arrow" aria-hidden="true"></i>&nbsp;<span class="sr-only">{{ $t('list_headers.original_shop_name') }}{{ $t('list_headers.separator') }}</span>{{ $store->original_shop_name }}
                                            </span>
                                        @endif
                                        @if (($canSeeOrderAlerts ?? false) && $store->order_alert)
                                            <span class="label label-warning">{{ $t('order_alert.pending') }}</span>
                                        @endif
                                    </dd>
                                    <dt>{{ $t('fields.shop_status') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd><span class="assistant-field-value"><span class="label {{ $store->shop_status === 'in_use' ? 'label-success' : ($store->shop_status === 'stopped' ? 'label-danger' : 'label-default') }}">{{ $shopStatusLabels[$store->shop_status] ?? $store->shop_status }}</span></span></dd>
                                    <dt>{{ $t('fields.site_builder') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd><span class="assistant-field-value">{{ $store->site_builder ? ($siteBuilderOptions[$store->site_builder] ?? $store->site_builder) : $t('common.empty') }}</span></dd>
                                    <dt>{{ $t('fields.domain') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd>
                                        @include('portals.assistant.domain-stores.partials.field-history-cell', ['field' => 'domain', 'value' => $store->domain])
                                    </dd>
                                    <dt>{{ $t('fields.login_url_short') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd>
                                        <span class="assistant-field-value assistant-url-value assistant-truncate-value">
                                            @if ($store->shop_login_url)
                                                @if ($isWebLink($store->shop_login_url))
                                                    <a href="{{ $store->shop_login_url }}" target="_blank" rel="noopener noreferrer">{{ $store->shop_login_url }}</a>
                                                @else
                                                    {{ $store->shop_login_url }}
                                                @endif
                                            @else
                                                {{ $t('common.empty') }}
                                            @endif
                                        </span>
                                    </dd>
                                    <dt>{{ $t('fields.email') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd><span class="assistant-field-value">{{ $store->email ?: $t('common.empty') }}</span></dd>
                                </dl>
                            </td>
                            <td class="store-module">
                                <dl>
                                    <dt>{{ $t('fields.region') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd><span class="assistant-field-value">{{ $regionLabels[$store->region] ?? $t('regions.unset') }}</span></dd>
                                    <dt>{{ $t('fields.team') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd>
                                        @include('portals.assistant.domain-stores.partials.field-history-cell', ['field' => 'team', 'value' => \App\Models\AssistantDomainStore::displayMultiValue($store->team) ?: $t('team_mapping.unassigned')])
                                    </dd>
                                    <dt>{{ $t('fields.project') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd>
                                        @include('portals.assistant.domain-stores.partials.field-history-cell', ['field' => 'project', 'value' => $store->project, 'showPreviousValue' => false])
                                    </dd>
                                    <dt>{{ $t('list_headers.owner_operation_department') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd><span class="assistant-field-value">{{ $store->ownerOperationDepartment?->name ?: $t('common.empty') }}</span></dd>
                                    <dt>{{ $t('fields.owner_user') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd>
                                        <span class="assistant-field-value">{{ $store->owner_user_id === null ? $t('form.owner_reserve') : ($store->ownerUser?->name ?: $store->ownerUser?->username ?: $t('common.empty')) }}</span>
                                    </dd>
                                    <dt>{{ $t('list_headers.owner_effective_at') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd><span class="assistant-field-value">{{ $store->getAttribute('list_owner_effective_at') ?: $t('common.empty') }}</span></dd>
                                    <dt>{{ $t('list_headers.legacy_user_name') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd><span class="assistant-field-value">{{ $store->user_name ?: $t('common.empty') }}</span></dd>
                                </dl>
                            </td>
                            <td class="store-module">
                                <dl>
                                    <dt>{{ $t('fields.erp') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd><span class="assistant-field-value">{{ \App\Models\AssistantDomainStore::displayMultiValue($store->erp) ?: $t('common.empty') }}</span></dd>
                                    <dt>{{ $t('fields.credit_card') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd>
                                        @include('portals.assistant.domain-stores.partials.field-history-cell', ['field' => 'credit_card', 'value' => $creditCardOptions[$store->credit_card] ?? $store->credit_card])
                                    </dd>
                                    <dt>{{ $t('fields.wallet') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd>
                                        @include('portals.assistant.domain-stores.partials.field-history-cell', ['field' => 'wallet', 'value' => $walletOptions[$store->wallet] ?? $store->wallet])
                                    </dd>
                                    <dt>{{ $t('fields.paypal') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd>
                                        @include('portals.assistant.domain-stores.partials.field-history-cell', ['field' => 'paypal', 'value' => $paypalOptions[$store->paypal] ?? $store->paypal])
                                    </dd>
                                    <dt>{{ $t('fields.other_payment') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd>
                                        @include('portals.assistant.domain-stores.partials.field-history-cell', ['field' => 'other_payment', 'value' => $otherPaymentOptions[$store->other_payment] ?? $store->other_payment])
                                    </dd>
                                </dl>
                            </td>
                            <td class="store-module">
                                <dl>
                                    <dt>{{ $t('fields.domain_check') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd><span class="assistant-field-value"><span class="label {{ \App\Models\AssistantDomainStore::domainCheckStatusClass($store->domain_check_status) }}">{{ $domainCheckLabels[$store->domain_check_status] ?? $store->domain_check_status }}</span></span></dd>
                                    <dt>{{ $t('fields.domain_expires_at') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd class="store-expiry">
                                        <span class="assistant-field-value">{{ $store->domain_expires_at?->format('Y-m-d') ?: $t('common.empty') }}</span>
                                        @if ($store->domain_renewal_reminder_exempt)
                                            <span class="assistant-domain-expiry-meta label label-default">{{ $t('common.no_renewal_needed') }}</span>
                                        @elseif ($store->domain_expires_at && $store->domain_expires_at->betweenIncluded($renewalStart, $renewalEnd))
                                            <span class="assistant-domain-expiry-meta label label-warning">{{ $t('list_headers.expiring') }}</span>
                                        @endif
                                    </dd>
                                    <dt>{{ $t('fields.email_binding') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd><span class="assistant-field-value"><span class="label {{ $store->email_bound ? 'label-success' : 'label-default' }}">{{ $store->email_bound ? $t('common.yes') : $t('common.no') }}</span></span></dd>
                                    <dt>{{ $t('fields.email_purchase') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd>
                                        <span class="assistant-field-value">
                                            <span class="label {{ $emailPurchaseStatus === 'current' ? 'label-info' : ($emailPurchaseStatus === 'missing' ? 'label-warning' : 'label-default') }}">
                                                {{ $t('email_purchase_status.'.($emailPurchaseStatus === 'missing' ? 'missing_short' : $emailPurchaseStatus)) }}
                                            </span>
                                        </span>
                                    </dd>
                                    <dt>{{ $t('list_headers.plan_expires_at') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd><span class="assistant-field-value">{{ $store->plan_expires_at?->format('Y-m-d') ?: $t('common.empty') }}</span></dd>
                                    <dt>{{ $t('fields.payment_card_short') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd><span class="assistant-field-value">{{ $store->payment_card ?: $t('common.empty') }}</span></dd>
                                </dl>
                            </td>
                            <td class="store-module">
                                <dl>
                                    <dt>{{ $t('list_headers.created_at') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd><span class="assistant-field-value">{{ $store->created_at?->timezone('Asia/Shanghai')->format('Y-m-d') }}</span></dd>
                                    <dt>{{ $t('fields.last_operator') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd><span class="assistant-field-value">{{ $store->last_operator_name ?: $t('common.empty') }}</span></dd>
                                    <dt>{{ $t('list_headers.updated_at') }}{{ $t('list_headers.separator') }}</dt>
                                    <dd><span class="assistant-field-value">{{ $store->updated_at?->timezone('Asia/Shanghai')->format('Y-m-d H:i') }}</span></dd>
                                </dl>
                            </td>
                            <td class="assistant-actions">
                                <div class="assistant-row-actions">
                                    <div class="assistant-row-action-group">
                                        <button type="button" class="btn btn-default btn-xs" data-operations-url="{{ route('assistant.domain-stores.operations', $store) }}">{{ __('assistant.operations.title') }}</button>
                                        <button type="button" class="btn btn-default btn-xs assistant-history-trigger" data-toggle="modal" data-target="#assistant-history-modal" data-history-url="{{ route('assistant.domain-stores.history', $store) }}" data-shop-name="{{ $store->shop_name }}"><i class="fa fa-history"></i> {{ __('assistant.review.log') }}</button>
                                        @if ($storeActions['edit'])
                                            <a href="{{ route('assistant.domain-stores.edit', $store) }}" class="btn btn-primary btn-xs assistant-editor-trigger" data-loading="off" data-editor-title="{{ $t('edit_title') }} · {{ $store->shop_name }}"><i class="fa fa-pencil"></i> {{ $t('common.edit') }}</a>
                                        @endif
                                    </div>
                                    @if (($storeActions['edit'] && $store->domain_expires_at) || $storeActions['delete'])
                                        <div class="assistant-row-action-group">
                                            @if ($storeActions['edit'] && $store->domain_expires_at)
                                                <form method="post" action="{{ route('assistant.domain-stores.domain-renewal-reminder.update', $store) }}" class="assistant-domain-renewal-form" data-domain-renewal-form data-domain="{{ $store->domain ?: $store->shop_name }}" data-exempt="{{ $store->domain_renewal_reminder_exempt ? '0' : '1' }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="exempt" value="{{ $store->domain_renewal_reminder_exempt ? '0' : '1' }}">
                                                    <input type="hidden" name="reason" value="">
                                                    <button type="submit" class="btn {{ $store->domain_renewal_reminder_exempt ? 'btn-default' : 'btn-warning' }} btn-xs">
                                                        <i class="fa {{ $store->domain_renewal_reminder_exempt ? 'fa-bell' : 'fa-bell-slash' }}"></i>
                                                        {{ $t($store->domain_renewal_reminder_exempt ? 'common.restore_renewal_reminder' : 'common.no_renewal_needed') }}
                                                    </button>
                                                </form>
                                            @endif
                                            @if ($storeActions['delete'])
                                                <form method="post" action="{{ route('assistant.domain-stores.destroy', $store) }}" class="assistant-delete-form">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-danger btn-xs" data-shop-name="{{ $store->shop_name }}"><i class="fa fa-trash"></i> {{ $t('common.delete') }}</button>
                                                </form>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        <tr class="assistant-store-note-row @if($store->shop_status === \App\Models\AssistantDomainStore::SHOP_STATUS_STOPPED) assistant-shop-status-stopped @elseif($store->shop_status === \App\Models\AssistantDomainStore::SHOP_STATUS_ABANDONED) assistant-shop-status-abandoned @endif">
                            <td colspan="6"><span class="assistant-note-label">{{ $t('fields.remark') }}{{ $t('list_headers.separator') }}</span><span class="assistant-note-value">{{ $store->remark ?: $t('common.empty') }}</span></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="assistant-empty-state">{{ $canManage ? $t('common.no_records') : $t('empty.readonly') }}</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="box-footer clearfix">
                @include('portals.assistant.domain-stores.partials.pagination', ['stores' => $stores, 'filters' => $filters])
            </div>
        </div>
    </section>

    <div class="modal fade" id="assistant-history-modal" tabindex="-1" role="dialog" aria-labelledby="assistant-history-title">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="{{ $t('common.close') }}"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="assistant-history-title">{{ $t('history.title') }}</h4>
                </div>
                <div class="modal-body" id="assistant-history-content"><p class="text-muted">{{ $t('common.loading') }}</p></div>
            </div>
        </div>
    </div>

    @if ($storeActions['create'] || $storeActions['edit'])
        <div class="modal fade assistant-domain-store-workbench-modal" id="assistant-domain-store-editor-modal" tabindex="-1" role="dialog" aria-labelledby="assistant-domain-store-editor-title" data-backdrop="static" data-keyboard="false">
            <div class="modal-dialog assistant-workbench-modal-dialog" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <button type="button" class="close assistant-editor-close" aria-label="{{ $t('common.close') }}"><span aria-hidden="true">&times;</span></button>
                        <h4 class="modal-title" id="assistant-domain-store-editor-title"></h4>
                    </div>
                    <div class="modal-body" id="assistant-domain-store-editor-body" aria-live="polite"></div>
                </div>
            </div>
        </div>
    @endif

    @if ($storeActions['export'])
        <div class="modal fade" id="assistant-export-modal" tabindex="-1" role="dialog" aria-labelledby="assistant-export-title">
            <div class="modal-dialog" role="document">
                <form method="post" action="{{ route('assistant.domain-stores.export') }}" class="modal-content" id="assistant-export-form" data-loading="download">
                    @csrf
                    @foreach ($filters as $filterName => $filterValue)
                        @if (is_array($filterValue))
                            @foreach ($filterValue as $item)
                                <input type="hidden" name="{{ $filterName }}[]" value="{{ $item }}">
                            @endforeach
                        @else
                            <input type="hidden" name="{{ $filterName }}" value="{{ $filterValue }}">
                        @endif
                    @endforeach
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal" aria-label="{{ $t('common.close') }}"><span aria-hidden="true">&times;</span></button>
                        <h4 class="modal-title" id="assistant-export-title"><i class="fa fa-download"></i> {{ $t('export.title') }}</h4>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-info assistant-export-notice"><i class="fa fa-info-circle"></i> {{ $t('export.notice') }}</div>
                        <p class="assistant-modal-section-title">{{ $t('export.scope') }}</p>
                        <label class="assistant-export-scope">
                            <input type="radio" name="scope" value="selected" checked>
                            <span><strong>{{ $t('export.selected_title') }}</strong><small id="assistant-selected-count">{{ $t('export.selected_count', ['count' => 0]) }}</small></span>
                        </label>
                        <label class="assistant-export-scope">
                            <input type="radio" name="scope" value="filtered">
                            <span><strong>{{ $t('export.filtered_title') }}</strong><small>{{ $t('export.filtered_count', ['count' => $stores->total()]) }}</small></span>
                        </label>
                        <div id="assistant-export-selected-inputs"></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal">{{ $t('common.cancel') }}</button>
                        <button type="submit" class="btn btn-primary" id="assistant-export-submit"><i class="fa fa-download"></i> {{ $t('export.confirm') }}</button>
                    </div>
                </form>
            </div>
        </div>

    @endif

    @if ($storeActions['import'])
        <div class="modal fade" id="assistant-import-modal" tabindex="-1" role="dialog" aria-labelledby="assistant-import-title">
            <div class="modal-dialog" role="document">
                <form method="post" action="{{ route('assistant.domain-stores.import') }}" enctype="multipart/form-data" class="modal-content" id="assistant-import-form" data-loading="button">
                    @csrf
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal" aria-label="{{ $t('common.close') }}"><span aria-hidden="true">&times;</span></button>
                        <h4 class="modal-title" id="assistant-import-title"><i class="fa fa-upload"></i> {{ $t('import.title') }}</h4>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted">{{ $t('import.notice') }}</p>
                        @if ($canManageDepartmentAccess)
                            <p class="text-muted">{{ $t('import.root_manager_access_hint') }}</p>
                        @endif
                        <label class="assistant-import-dropzone" for="assistant-import-file">
                            <input id="assistant-import-file" type="file" name="import_file" accept=".csv,.xls,.xlsx" required>
                            <i class="fa fa-cloud-upload"></i>
                            <strong>{{ $t('import.dropzone_title') }}</strong>
                            <span>{{ $t('import.dropzone_hint') }}</span>
                            <em id="assistant-import-file-name"></em>
                        </label>
                        <p class="text-muted assistant-import-tag-hint">{{ $t('import.multi_value_hint') }}</p>
                        <p class="text-muted">{{ $t('team_mapping.import_hint') }}</p>
                        <a href="{{ route('assistant.domain-stores.import-template') }}" class="assistant-template-download" data-loading="download"><i class="fa fa-file-excel-o"></i> {{ $t('import.template') }}</a>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal">{{ $t('common.cancel') }}</button>
                        <button type="submit" class="btn btn-success"><i class="fa fa-upload"></i> {{ $t('import.confirm') }}</button>
                    </div>
                </form>
            </div>
        </div>

    @endif

    @if ($storeActions['edit'])
        @include('portals.assistant.domain-stores.partials.batch-update-modal')
    @endif

    @if ($canManageDepartmentAccess)
        @include('portals.assistant.domain-stores.partials.department-permissions-modal')
        <div id="assistant-team-mapping-modal" class="modal fade assistant-domain-stores-page" tabindex="-1" role="dialog" aria-labelledby="assistant-team-mapping-title"
            data-team-mapping-url="{{ route('assistant.domain-stores.teams') }}" data-team-mapping-loading="{{ __('frontend_list_template.loading') }}"
            data-team-mapping-error="{{ $t('team_mapping.request_failed') }}" data-team-mapping-autoload="{{ request()->has('configure_team') ? '1' : '0' }}"
            data-team-mapping-initial="{{ is_string(request('configure_team')) ? request('configure_team') : '' }}">
            <div class="modal-dialog modal-lg" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <button type="button" class="close" data-dismiss="modal" aria-label="{{ $t('common.close') }}"><span aria-hidden="true">&times;</span></button>
                        <h4 class="modal-title" id="assistant-team-mapping-title">{{ $t('team_mapping.title') }}</h4>
                    </div>
                    <div class="modal-body">
                        <p data-team-mapping-status role="status" hidden></p>
                        <div data-team-mapping-feedback class="alert alert-danger" role="alert" hidden></div>
                        <div class="flt" data-team-mapping-body></div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($canManageDepartmentAccess)
            <div class="modal fade" id="assistant-batch-access-modal" tabindex="-1" role="dialog" aria-labelledby="assistant-batch-access-title">
                <div class="modal-dialog" role="document">
                    <form method="post" action="{{ route('assistant.domain-stores.access.grant-batch') }}" class="modal-content assistant-batch-access-form" data-grant-url="{{ route('assistant.domain-stores.access.grant-batch') }}" data-revoke-url="{{ route('assistant.domain-stores.access.revoke-batch') }}" data-grant-label="{{ $t('selection.confirm_grant_access') }}" data-revoke-label="{{ $t('selection.confirm_revoke_access') }}">
                        @csrf
                        <input type="hidden" name="_method" value="DELETE" data-access-method disabled>
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-label="{{ $t('common.close') }}"><span aria-hidden="true">&times;</span></button>
                            <h4 class="modal-title" id="assistant-batch-access-title"><i class="fa fa-share-alt"></i> {{ $t('selection.batch_manage_access') }}</h4>
                        </div>
                        <div class="modal-body">
                            <div class="btn-group assistant-batch-action-switch" role="group" aria-label="{{ $t('selection.batch_manage_access') }}">
                                <button type="button" class="btn btn-primary is-selected" data-access-mode-choice="grant" aria-pressed="true"><i class="fa fa-share"></i> {{ $t('selection.grant_access_action') }}</button>
                                <button type="button" class="btn btn-default" data-access-mode-choice="revoke" aria-pressed="false"><i class="fa fa-ban"></i> {{ $t('selection.revoke_access_action') }}</button>
                            </div>
                            <p class="text-muted assistant-batch-access-summary" data-selection-summary></p>
                            <p class="assistant-modal-section-title">{{ $t('selection.choose_departments') }}</p>
                            <div class="assistant-batch-access-options" data-batch-access-options>
                                @forelse ($assistantChildDepartments as $department)
                                    <button type="button" class="btn btn-default btn-sm assistant-batch-access-choice" data-department-id="{{ $department->getKey() }}" aria-pressed="false">{{ $department->name }}</button>
                                @empty
                                    <span class="text-muted">{{ $t('form.no_child_departments') }}</span>
                                @endforelse
                            </div>
                            <span data-selected-record-inputs></span>
                            <span data-selected-department-inputs></span>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal">{{ $t('common.cancel') }}</button>
                            <button type="submit" class="btn btn-primary" data-submit-button><i class="fa fa-share" data-submit-icon></i> <span data-submit-text>{{ $t('selection.confirm_grant_access') }}</span></button>
                        </div>
                    </form>
                </div>
            </div>
    @endif

    @if ($canManageStoreOwnership)
        <div class="modal fade" id="assistant-batch-owner-modal" tabindex="-1" role="dialog" aria-labelledby="assistant-batch-owner-title">
                <div class="modal-dialog" role="document">
                    <form method="post" action="{{ route('assistant.domain-stores.owners.assign') }}" class="modal-content" id="assistant-batch-owner-form" data-loading="off" data-assign-label="{{ __('assistant.review.preview') }}" data-reserve-label="{{ __('assistant.review.preview') }}">
                        @csrf
                        <input type="hidden" name="return_to" value="{{ request()->fullUrl() }}">
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-label="{{ $t('common.close') }}"><span aria-hidden="true">&times;</span></button>
                            <h4 class="modal-title" id="assistant-batch-owner-title"><i class="fa fa-user"></i> {{ $t('selection.batch_manage_owner') }}</h4>
                        </div>
                        <div class="modal-body">
                            <p class="text-muted" data-owner-selection-summary></p>
                            <div class="form-group">
                                    <label for="assistant-owner-operation-department-select">{{ $t('selection.choose_operation_department') }}</label>
                                    <select class="form-control" id="assistant-owner-operation-department-select" name="operation_department_id" required>
                                        <option value="">{{ $t('selection.choose_operation_department_placeholder') }}</option>
                                        <option value="reserve" data-manual-region>{{ $t('form.owner_reserve') }}</option>
                                        @foreach ($ownerAssignableOperationDepartments as $department)
                                            <option value="{{ $department->getKey() }}" @if(\App\Models\AssistantDomainStore::isManualRegionDepartment($department->name)) data-manual-region @endif>
                                                {{ str_repeat('-- ', (int) ($department->tree_depth ?? 0)) }}{{ $department->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <span class="help-block">{{ $t('selection.operation_department_assignment_notice') }}</span>
                            </div>
                            <div class="form-group" data-owner-user-field>
                                    <label for="assistant-owner-user-select">{{ $t('selection.choose_owner') }}</label>
                                    <select class="form-control" id="assistant-owner-user-select" name="owner_user_id" required disabled>
                                        <option value="">{{ $t('javascript.owner_department_required') }}</option>
                                    </select>
                            </div>
                            <div class="row">
                                <div class="form-group col-sm-6">
                                    <label for="assistant-owner-effective-at">{{ $t('form.owner_effective_at') }} <span class="text-red">*</span></label>
                                    <input id="assistant-owner-effective-at" name="owner_effective_at" type="datetime-local" class="form-control" max="{{ now('Asia/Shanghai')->format('Y-m-d\\TH:i') }}" required>
                                    <span class="help-block">{{ $t('form.owner_effective_at_batch_hint') }}</span>
                                </div>
                                <div class="form-group col-sm-6">
                                    <label for="assistant-batch-owner-region">{{ $t('fields.region') }}</label>
                                    <select id="assistant-batch-owner-region" name="region" class="form-control" disabled>
                                        <option value="">{{ $t('regions.unset') }}</option>
                                        @foreach ($regionLabels as $code => $label)
                                            <option value="{{ $code }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <p class="text-muted assistant-owner-help">{{ $t('selection.owner_assignment_only_notice') }}</p>
                            <span data-owner-selected-inputs></span>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal">{{ $t('common.cancel') }}</button>
                            <button type="submit" class="btn btn-success" data-owner-submit disabled><i class="fa fa-check" data-owner-submit-icon></i> <span data-owner-submit-text>{{ __('assistant.review.preview') }}</span></button>
                        </div>
                    </form>
                </div>
        </div>
    @endif

    @if ($canConfigureStoreOwnership)
        <div class="modal fade" id="assistant-owner-scope-modal" tabindex="-1" role="dialog" aria-labelledby="assistant-owner-scope-title">
                <div class="modal-dialog modal-lg" role="document">
                    <form method="post" action="{{ route('assistant.domain-stores.owner-scopes.update') }}" class="modal-content" data-owner-scope-form>
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="return_to" value="{{ request()->fullUrl() }}">
                        <div class="modal-header">
                            <button type="button" class="close" data-dismiss="modal" aria-label="{{ $t('common.close') }}"><span aria-hidden="true">&times;</span></button>
                            <h4 class="modal-title" id="assistant-owner-scope-title"><i class="fa fa-sitemap"></i> {{ $t('selection.owner_scope_title') }}</h4>
                        </div>
                        <div class="modal-body">
                            <div class="alert alert-info"><i class="fa fa-info-circle"></i> {{ $t('selection.owner_scope_help') }}</div>
                            <div class="assistant-owner-scope-grid">
                                @forelse ($assistantChildDepartments as $assistantDepartment)
                                    <section class="assistant-owner-scope-card">
                                        <h5>{{ $assistantDepartment->name }}</h5>
                                        <p class="text-muted">{{ $t('selection.choose_operation_departments') }}</p>
                                        <div class="assistant-owner-scope-options">
                                            @forelse ($operationDepartments as $operationDepartment)
                                                @php($isSelectableOperationDepartment = in_array((int) $operationDepartment->getKey(), $selectableOperationDepartmentIds, true))
                                                <label style="--owner-scope-depth: {{ (int) ($operationDepartment->tree_depth ?? 0) }}">
                                                    <input type="checkbox" @if ($isSelectableOperationDepartment) name="scopes[{{ $assistantDepartment->getKey() }}][]" @endif value="{{ $operationDepartment->getKey() }}" data-owner-scope-checkbox data-department-id="{{ $operationDepartment->getKey() }}" data-parent-id="{{ $operationDepartment->parent_id ?: '' }}" @checked($isSelectableOperationDepartment && in_array((int) $operationDepartment->getKey(), $operationScopeMap[$assistantDepartment->getKey()] ?? [], true))>
                                                    <span>{{ $operationDepartment->name }}</span>
                                                </label>
                                            @empty
                                                <span class="text-muted">{{ $t('selection.no_operation_departments') }}</span>
                                            @endforelse
                                        </div>
                                    </section>
                                @empty
                                    <p class="text-muted">{{ $t('form.no_child_departments') }}</p>
                                @endforelse
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-default" data-dismiss="modal">{{ $t('common.cancel') }}</button>
                            <button type="submit" class="btn btn-primary" data-owner-scope-submit><i class="fa fa-save"></i> <span data-owner-scope-submit-text>{{ $t('common.save') }}</span></button>
                        </div>
                    </form>
                </div>
        </div>
    @endif
    @include('portals.assistant.domain-stores.partials.operations')
@endsection

@push('scripts')
    <script>
        window.ErpAssistantDomainStoreTranslations = @json($javascriptTranslations);
        window.ErpAssistantDomainStoreTagTranslations = @json($tagJavascriptTranslations);
        window.ErpAssistantDomainStoreQuickOptionConfig = @json($quickOptionJavascriptConfig);
        window.ErpAssistantDomainStoreModalTranslations = @json($modalJavascriptTranslations);
        window.ErpAssistantDomainStoreBatchUpdateTranslations = @json($batchUpdateJavascriptTranslations);
        window.StoreReviewLabels = @json(__('assistant.review'));
        window.StoreReviewFields = @json(__('assistant.operations'));
        window.ErpAssistantDomainStoreBatchUpdateFieldGroups = @json($batchUpdateFieldGroups);
        window.ErpAssistantDomainStoreOwnership = @json($ownershipJavascriptConfig);

        document.querySelectorAll('[data-domain-renewal-form]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                var domain = form.getAttribute('data-domain') || '该域名';
                var exempt = form.getAttribute('data-exempt') === '1';
                if (!exempt) {
                    if (!window.confirm('确认恢复“' + domain + '”的域名续费提醒吗？')) {
                        event.preventDefault();
                    }
                    return;
                }

                var reason = window.prompt('确认将“' + domain + '”设置为无需续费吗？\n可填写原因（选填）：', '');
                if (reason === null) {
                    event.preventDefault();
                    return;
                }
                form.querySelector('input[name="reason"]').value = reason.trim();
            });
        });
    </script>
    <script src="{{ $portalOrigin }}/assets/erp/assistant-domain-store-required-fields.js?v=20261224-1"></script>
    <script src="{{ $portalOrigin }}/assets/erp/assistant-domain-stores-20261007-2.js?v=20261221-2"></script>
    <script src="{{ $portalOrigin }}/assets/erp/assistant-domain-stores-batch-access-20261020-2.js"></script>
    <script src="{{ $portalOrigin }}/assets/erp/assistant-domain-stores-batch-editor-20261010-2.js?v=20261221-1"></script>
    <script src="{{ $portalOrigin }}/assets/erp/assistant-domain-stores-check-20261007-3.js"></script>
    <script src="{{ $portalOrigin }}/assets/erp/assistant-domain-store-access-guide-20261009-1.js"></script>
    <script src="{{ $portalOrigin }}/assets/erp/assistant-domain-store-quick-options-20261008-2.js"></script>
    <script src="{{ $portalOrigin }}/assets/erp/assistant-domain-store-team-project-options-20261009-1.js?v=20261118-1"></script>
    <script src="{{ $portalOrigin }}/assets/erp/assistant-domain-store-owner-form-20261020-1.js?v=20261221-2"></script>
    <script src="{{ $portalOrigin }}/assets/erp/assistant-domain-stores-modal-20261009-1.js?v=20261221-1"></script>
    <script src="{{ $portalOrigin }}/assets/erp/assistant-domain-stores-ownership-20261020-3.js?v=20261210-2"></script>
    <script src="{{ $portalOrigin }}/assets/erp/assistant-team-picker-20261023-1.js?v=20261023-1"></script>
    <script src="{{ asset('js/assistant-filter-multiselect.js') }}?v=20261207-3"></script>
    <script src="{{ asset('js/assistant-domain-store-editor.js') }}?v=20261221-3"></script>
    <script src="{{ asset('js/assistant-store-operations.js') }}?v=20261224-1"></script>
    <script src="{{ asset('js/assistant-store-review.js') }}?v=20261221-2"></script>
    @if ($canManageDepartmentAccess)
        <script src="{{ asset('js/assistant-store-team-mapping.js') }}?v=20261210-1"></script>
    @endif
    @if (session('success'))
        <script>
            window.ErpAdminNotifier.notify({
                type: 'success',
                title: @json($t('messages.success_title')),
                message: @json(session('success'))
            });
        </script>
    @endif
    @if (session('error'))
        <script>
            window.ErpAdminNotifier.notify({
                type: 'error',
                title: @json($t('messages.error_title')),
                message: @json(session('error'))
            });
        </script>
    @endif
@endpush
