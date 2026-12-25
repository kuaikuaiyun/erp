@extends(($modalForm ?? false) ? 'portal.fragment' : 'portal.layout')

@section('page_title', $formMode === 'create' ? __('assistant.domain_stores.create_title') : __('assistant.domain_stores.edit_title'))

@php
    $portalOrigin = rtrim(request()->getSchemeAndHttpHost(), '/');
    $isModalForm = (bool) ($modalForm ?? false);
    $t = static fn (string $key, array $replace = []): string => __('assistant.domain_stores.'.$key, $replace);
    $isCreate = $formMode === 'create';
    $formAction = $isCreate ? route('assistant.domain-stores.store') : route('assistant.domain-stores.update', $store);
    $value = static fn (string $field, mixed $fallback = null): mixed => old($field, $store->getAttribute($field) ?? $fallback);
    $loginRequired = \App\Models\AssistantDomainStore::requiresLoginUrl($value('site_builder'));
    $dateValue = static fn (mixed $date): string => $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : (string) ($date ?? '');
    $emailBoundValue = $value('email_bound');
    $emailBoundChoice = $isCreate && ($emailBoundValue === null || $emailBoundValue === '')
        ? ''
        : ((bool) $emailBoundValue ? '1' : '0');
    $teamFallback = \App\Models\AssistantDomainStore::displayMultiValue($store->team) ?: $t('team_mapping.unassigned');
    $displayTeam = $ownerTeam ?? $teamFallback;
    $regionLabels = $regionLabels ?? \App\Models\AssistantDomainStore::regionLabels();
    $isManualRegion = $canSelectStoreRegion ?? false;
    $manualRegion = old('region', $storedManualRegion ?? null);
    $regionFallback = ($storedManualRegion ?? null) === null ? $store->region : null;
    $regionByTeam = collect($teamRegions ?? []);
    $displayRegion = $isManualRegion ? $manualRegion
        : $regionByTeam->get($displayTeam, $displayTeam === $teamFallback ? $regionFallback : null);
    $systemOptions = [
        'site_builder' => $siteBuilderOptions,
        'erp' => $erpOptions,
        'credit_card' => $creditCardOptions,
        'wallet' => $walletOptions,
        'paypal' => $paypalOptions,
        'other_payment' => $otherPaymentOptions,
    ];
    $quickOptionJavascriptConfig = [
        'url' => route('assistant.domain-stores.quick-options.store'),
        'deleteUrl' => route('assistant.domain-stores.quick-options.destroy'),
        'canManage' => $canManageQuickOptions,
        'translations' => [
            'search' => $t('form.picker_search', ['field' => ':field']),
            'quickSearch' => $t('form.picker_quick_search', ['field' => ':field']),
            'empty' => $t('form.picker_empty'),
            'clear' => $t('form.picker_clear'),
            'selectAll' => $t('form.picker_all'),
            'selected' => $t('form.picker_selected', ['count' => ':count']),
            'add' => $t('form.picker_add'),
            'confirmDelete' => $t('form.picker_delete_confirm', ['value' => ':value']),
            'failed' => $t('javascript.quick_option_failed'),
            'delete' => $t('form.delete_quick_option'),
            'deleteFailed' => $t('javascript.quick_option_delete_failed'),
        ],
    ];
    $storeValidationConfig = [
        'diagnostic' => $t('validation.diagnostic_reference', ['id' => ':id']),
        'diagnosticLogUnavailable' => $t('validation.diagnostic_log_unavailable'),
        'diagnosticSaved' => $t('validation.save_diagnostic_saved'),
        'diagnosticNotSaved' => $t('validation.save_diagnostic_not_saved'),
        'diagnosticUnconfirmed' => $t('validation.save_diagnostic_unconfirmed'),
        'title' => $t('validation.summary_title'),
        'required' => $t('validation.required_field', ['field' => ':field']),
        'invalid' => $t('validation.invalid_field', ['field' => ':field']),
        'session' => $t('validation.session_expired'),
        'permission' => $t('validation.permission_denied'),
        'network' => $t('validation.network_failed'),
        'timeout' => $t('validation.request_timeout'),
        'server' => $t('validation.server_failed'),
        'missing' => $t('validation.record_missing'),
        'conflict' => $t('validation.request_conflict'),
        'tooLarge' => $t('validation.request_too_large'),
        'tooMany' => $t('validation.too_many_requests'),
        'unexpected' => $t('validation.unexpected_response'),
    ];
    $ownerAssignmentJavascriptConfig = [
        'candidates' => $ownerCandidatesByDepartment ?? [],
        'selectedDepartmentId' => $ownerOperationDepartmentId ?? null,
        'selectedOwnerId' => $ownerUserId ?? null,
        'storedDepartmentId' => $storedOwnerDepartmentValue ?? null,
        'storedOwnerId' => $storedOwnerId ?? null,
        'storedOwnerOutsideScope' => $currentOwnerOutsideScope ?? null,
        'regionByTeam' => (object) $regionByTeam->all(),
        'regionFallback' => $regionFallback,
        'translations' => [
            'chooseOwner' => $t('form.owner_user_placeholder'),
            'empty' => $t('form.owner_candidates_empty'),
            'outsideScope' => $t('form.owner_outside_scope'),
            'disabled' => $t('form.owner_disabled'),
            'regionUnset' => $t('regions.unset'),
            'regionChoose' => $t('regions.choose'),
        ],
    ];
@endphp

@push('styles')
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/assistant-domain-stores-20261009-7.css?v=20261013-1">
    <link rel="stylesheet" href="{{ asset('css/assistant-domain-stores-template-controls.css') }}?v=20261207-2">
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/assistant-domain-stores-form-20261021-1.css?v=20261221-2">
@endpush

@section('content')
    @unless ($isModalForm)
        <section class="content-header">
            <h1>{{ $isCreate ? $t('create_title') : $t('edit_title') }} <small>{{ $t('subtitle') }}</small></h1>
        </section>
    @endunless

    <section class="{{ $isModalForm ? 'assistant-modal-form-content' : 'content' }} assistant-domain-stores-page">
        <form method="post" action="{{ $formAction }}" class="assistant-domain-store-form" novalidate @if ($isModalForm) data-modal-form @endif>
            <script type="application/json" data-store-validation-config>@json($storeValidationConfig)</script>
            <script type="application/json" data-store-picker-config>@json($quickOptionJavascriptConfig)</script>
            @if($errors->any())
                <div class="alert alert-danger" role="alert" data-store-validation-summary>
                    <strong>{{ $t('validation.summary_title') }}</strong>
                    <ul>@foreach(array_unique($errors->all()) as $errorMessage)<li>{{ $errorMessage }}</li>@endforeach</ul>
                </div>
            @endif
            @csrf
            @if (!empty($operationVersion))
                <input type="hidden" name="operation_version" value="{{ $operationVersion }}">
            @endif
            @if ($canAssignStoreOwner)
                <script type="application/json" data-owner-form-config>@json($ownerAssignmentJavascriptConfig)</script>
            @endif
            @unless ($isCreate)
                @method('PUT')
            @endunless
            @if ($isModalForm)
                <input type="hidden" name="modal" value="1">
            @endif

            <div class="box box-solid assistant-form-section assistant-form-shop-section">
                <div class="box-header with-border"><h3 class="box-title">{{ $t('sections.shop_domain') }}</h3></div>
                <div class="box-body row assistant-form-grid assistant-editor-grid">
                    <div class="form-group col-md-4 @error('shop_name') has-error @enderror">
                        <label for="shop_name">{{ $t('fields.shop_name') }} <span class="text-red">*</span></label>
                        <input id="shop_name" name="shop_name" class="form-control" value="{{ $value('shop_name') }}" maxlength="100" required>
                        @error('shop_name')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-group col-md-4 @error('domain') has-error @enderror">
                        <label for="domain">{{ $t('fields.domain') }} <span class="text-red">*</span></label>
                        <input id="domain" name="domain" class="form-control" value="{{ $value('domain') }}" maxlength="191" required>
                        @error('domain')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-group col-md-4 @error('shop_login_url') has-error @enderror"
                         data-login-builders="{{ implode(',', \App\Models\AssistantDomainStore::LOGIN_URL_REQUIRED_BUILDERS) }}"
                         data-store-required-message="{{ $t('validation.login_url_required') }}"
                         @if($loginRequired) data-store-required-field="shop_login_url" @endif>
                        <label for="shop_login_url">{{ $t('fields.shop_login_url') }} <span class="text-red" data-login-marker @unless($loginRequired) hidden @endunless>*</span></label>
                        <input id="shop_login_url" type="text" name="shop_login_url" class="form-control" value="{{ $value('shop_login_url') }}" maxlength="2048"
                               data-required-placeholder="{{ $t('form.login_url_required_placeholder') }}" data-optional-placeholder="{{ $t('form.login_url_placeholder') }}"
                               placeholder="{{ $t($loginRequired ? 'form.login_url_required_placeholder' : 'form.login_url_placeholder') }}" @required($loginRequired)>
                        @error('shop_login_url')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-group col-md-4 @error('email') has-error @enderror">
                        <label for="email">{{ $t('fields.email') }}</label>
                        <input id="email" type="email" name="email" class="form-control" value="{{ $value('email') }}" maxlength="191">
                        @error('email')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-group col-md-4 @error('domain_expires_at') has-error @enderror" @if($isCreate) data-store-required-field="domain_expires_at" data-store-required-message="{{ $t('validation.required_field', ['field' => $t('fields.domain_expires_at')]) }}" @endif>
                        <label for="domain_expires_at">{{ $t('fields.domain_expires_at') }} @if($isCreate)<span class="text-red">*</span>@endif</label>
                        <input id="domain_expires_at" type="date" name="domain_expires_at" class="form-control" value="{{ $dateValue($value('domain_expires_at')) }}" @required($isCreate)>
                        @error('domain_expires_at')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-group col-md-4 @error('email_bound') has-error @enderror" @if($isCreate) data-store-required-field="email_bound" data-store-required-message="{{ $t('validation.required_field', ['field' => $t('fields.email_bound')]) }}" @endif>
                        <label for="email_bound">{{ $t('fields.email_bound') }} <span class="text-red">*</span></label>
                        <div class="assistant-option-group" data-option-group data-required="true">
                            <input type="hidden" name="email_bound" value="{{ $emailBoundChoice }}">
                            <button type="button" class="btn btn-default btn-sm assistant-option-choice @if ($emailBoundChoice === '1') is-selected @endif" data-option-value="1">{{ $t('common.yes') }}</button>
                            <button type="button" class="btn btn-default btn-sm assistant-option-choice @if ($emailBoundChoice === '0') is-selected @endif" data-option-value="0">{{ $t('common.no') }}</button>
                        </div>
                        @error('email_bound')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>

            <div class="box box-solid assistant-form-section assistant-form-system-section">
                <div class="box-header with-border"><h3 class="box-title">{{ $t('sections.system_payment') }}</h3></div>
                <div class="box-body row assistant-form-grid assistant-editor-grid">
                    @foreach ($systemOptions as $field => $labels)
                        @include('portals.assistant.domain-stores.partials.editor-picker', ['field' => $field, 'labels' => $labels])
                    @endforeach
                </div>
            </div>

            <div id="assistant-shopify-app-section" class="box box-solid assistant-form-section assistant-form-shopify-section" @if ((string) $value('site_builder') !== 'shopify') hidden @endif>
                <div class="box-header with-border"><h3 class="box-title">{{ $t('sections.shopify_app') }}</h3> <button type="button" class="store-help" title="{{ $t('form.install_help') }}" aria-label="{{ $t('form.install_help') }}"><i class="fa fa-exclamation-circle" aria-hidden="true"></i></button></div>
                <div class="box-body row assistant-form-grid">
                    <div class="form-group col-md-3 @error('store_prefix') has-error @enderror">
                        <label for="store_prefix">{{ $t('fields.store_prefix') }}</label>
                        <input id="store_prefix" name="store_prefix" class="form-control" value="{{ $value('store_prefix') }}" maxlength="100">
                        @error('store_prefix')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-group col-md-3 @error('tongtu_prefix') has-error @enderror">
                        <label for="tongtu_prefix">{{ $t('fields.tongtu_prefix') }}</label>
                        <input id="tongtu_prefix" name="tongtu_prefix" class="form-control" value="{{ $value('tongtu_prefix') }}" maxlength="100">
                        @error('tongtu_prefix')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-group col-md-3 @error('shopify_client_id') has-error @enderror">
                        <label for="shopify_client_id">{{ $t('fields.shopify_client_id') }}</label>
                        <input id="shopify_client_id" name="shopify_client_id" class="form-control" value="{{ $value('shopify_client_id') }}" maxlength="255" autocomplete="off">
                        @error('shopify_client_id')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-group col-md-3 @error('shopify_client_secret') has-error @enderror">
                        <label for="shopify_client_secret">{{ $t('fields.shopify_client_secret') }}</label>
                        <div class="store-secret">
                            <input type="password" id="shopify_client_secret" name="shopify_client_secret" class="form-control" value="{{ $value('shopify_client_secret') }}" maxlength="255" autocomplete="new-password">
                            <button type="button" data-secret-toggle aria-controls="shopify_client_secret" aria-pressed="false" aria-label="{{ $t('form.reveal_secret') }}"><i class="fa fa-eye" aria-hidden="true"></i></button>
                        </div>
                        @error('shopify_client_secret')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>

            <div id="assistant-xshoppy-app-section" class="box box-solid assistant-form-section assistant-form-shopify-section" @if (!in_array(strtolower((string) $value('site_builder')), ['xshoppy', 'xshopy'], true)) hidden @endif>
                <div class="box-header with-border"><h3 class="box-title">{{ $t('form.xshoppy_app_title') }}</h3></div>
                <div class="box-body row assistant-form-grid">
                    <div class="form-group col-md-6 @error('xshoppy_api_key') has-error @enderror">
                        <label for="xshoppy_api_key">{{ $t('form.xshoppy_api_key') }}</label>
                        <input id="xshoppy_api_key" name="xshoppy_api_key" class="form-control" value="{{ $value('xshoppy_api_key') }}" maxlength="255" autocomplete="off">
                        @error('xshoppy_api_key')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-group col-md-6 @error('xshoppy_password') has-error @enderror">
                        <label for="xshoppy_password">{{ $t('form.xshoppy_password') }}</label>
                        <input id="xshoppy_password" name="xshoppy_password" type="password" class="form-control" value="{{ $value('xshoppy_password') }}" maxlength="255" autocomplete="new-password">
                        @error('xshoppy_password')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>

            <div id="assistant-nbc-app-section" class="box box-solid assistant-form-section assistant-form-shopify-section" @if (strtolower(trim((string) $value('site_builder'))) !== 'nbc') hidden @endif>
                <div class="box-header with-border"><h3 class="box-title">{{ $t('nbc_app.title') }}</h3></div>
                <div class="box-body row assistant-form-grid">
                    <div class="form-group col-md-6 @error('nbc_app_token') has-error @enderror">
                        <label for="nbc_app_token">{{ $t('nbc_app.token') }}</label>
                        <input id="nbc_app_token" name="nbc_app_token" type="password" class="form-control" value="{{ $value('nbc_app_token') }}" maxlength="65535" autocomplete="new-password">
                        @error('nbc_app_token')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>

            <div id="assistant-shopyy-app-section" class="box box-solid assistant-form-section assistant-form-shopify-section" @if (strtolower(trim((string) $value('site_builder'))) !== 'shopyy') hidden @endif>
                <div class="box-header with-border"><h3 class="box-title">{{ $t('shopyy_app.title') }}</h3></div>
                <div class="box-body row assistant-form-grid">
                    <div class="form-group col-md-6 @error('shopyy_app_token') has-error @enderror">
                        <label for="shopyy_app_token">{{ $t('shopyy_app.token') }}</label>
                        <input id="shopyy_app_token" name="shopyy_app_token" type="password" class="form-control" value="{{ $value('shopyy_app_token') }}" maxlength="65535" autocomplete="new-password">
                        @error('shopyy_app_token')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>

            <div id="assistant-shopline-app-section" class="box box-solid assistant-form-section assistant-form-shopify-section" @if (strtolower((string) $value('site_builder')) !== 'shopline') hidden @endif>
                <div class="box-header with-border"><h3 class="box-title">{{ $t('form.shopline_app_title') }}</h3></div>
                <div class="box-body row assistant-form-grid">
                    <div class="form-group col-md-6 @error('shopline_app_token') has-error @enderror">
                        <label for="shopline_app_token">{{ $t('form.shopline_app_token') }}</label>
                        <input id="shopline_app_token" name="shopline_app_token" type="password" class="form-control" value="{{ $value('shopline_app_token') }}" maxlength="65535" autocomplete="new-password">
                        @error('shopline_app_token')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>

            <div class="box box-solid assistant-form-section assistant-form-owner-section">
                <div class="box-header with-border"><h3 class="box-title">{{ $t('sections.operation_owner') }}</h3> <button type="button" class="store-help" title="{{ $t('form.owner_assignment_hint') }}" aria-label="{{ $t('form.owner_assignment_hint') }}"><i class="fa fa-exclamation-circle" aria-hidden="true"></i></button></div>
                <div class="box-body row assistant-form-grid assistant-editor-grid">
                    @if ($canAssignStoreOwner)
                    <div class="form-group assistant-owner-form-field @error('operation_department_id') has-error @enderror"
                        @unless(($legacyUnassigned ?? false) || !empty($storedOwnerId) && ($storedOwnerDepartmentValue ?? null) === null)
                            data-store-required-field="operation_department_id" data-store-required-message="{{ $t('javascript.owner_department_required') }}"
                        @endunless>
                        <label for="operation_department_id">{{ $t('fields.owner_operation_department') }} <span data-department-marker @if($ownerIsReserve ?? false) hidden @endif class="text-red">*</span></label>
                        <select id="operation_department_id" name="operation_department_id" class="form-control" data-owner-operation-department data-store-picker>
                            <option value="" @if($legacyUnassigned ?? false) data-manual-region data-unassigned @endif>{{ ($legacyUnassigned ?? false) ? $t('form.unassigned') : $t('form.owner_department_choose') }}</option>
                            @foreach ($ownerOperationDepartments as $department)
                                <option value="{{ $department->getKey() }}" @if(\App\Models\AssistantDomainStore::isManualRegionDepartment($department->name)) data-manual-region @endif
                                    @selected((int) $ownerOperationDepartmentId === (int) $department->getKey())>{{ str_repeat('-- ', (int) ($department->tree_depth ?? 0)) }}{{ $department->name }}</option>
                            @endforeach
                            @if (is_numeric($storedOwnerDepartmentValue ?? null) && !$ownerOperationDepartments->contains('id', $storedOwnerDepartmentValue))
                                <option value="{{ $storedOwnerDepartmentValue }}" @if(\App\Models\AssistantDomainStore::isManualRegionDepartment($storedOwnerDepartment?->name)) data-manual-region @endif
                                    @selected($ownerOperationDepartmentId == $storedOwnerDepartmentValue)>
                                    {{ $storedOwnerDepartment?->name ?? '#'.$storedOwnerDepartmentValue }}
                                </option>
                            @endif
                        </select>
                        @error('operation_department_id')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-group assistant-owner-form-field @error('owner_user_id') has-error @enderror" data-store-required-field="owner_user_id" data-store-required-message="{{ $t('javascript.owner_choose_required') }}">
                        <label for="owner_user_id">{{ $t('fields.owner_user') }} <span class="text-red" data-owner-required-marker @if($ownerIsReserve ?? false) hidden @endif>*</span></label>
                        <select id="owner_user_id" name="owner_user_id" class="form-control" data-owner-user data-store-picker @disabled($ownerOperationDepartmentId === null && empty($currentOwnerOutsideScope))>
                            <option value="">{{ ($ownerIsReserve ?? false) ? $t('form.unassigned') : $t('form.owner_user_placeholder') }}</option>
                            @if ($ownerOperationDepartmentId !== null)
                                @foreach (($ownerCandidatesByDepartment[$ownerOperationDepartmentId] ?? []) as $candidate)
                                    <option value="{{ $candidate['id'] }}" data-store-team="{{ $candidate['team'] }}" @selected((int) $ownerUserId === (int) $candidate['id'])>
                                        {{ $candidate['name'] }}@if ($candidate['is_disabled']) [{{ $t('form.owner_disabled') }}]@endif @if ($candidate['username']) ({{ $candidate['username'] }})@endif @if ($candidate['departments']) - {{ $candidate['departments'] }}@endif
                                    </option>
                                @endforeach
                            @endif
                            @if (!empty($currentOwnerOutsideScope) && !$ownerIsReserve && $ownerOperationDepartmentId == ($storedOwnerDepartmentValue ?? null))
                                <option value="{{ $currentOwnerOutsideScope['id'] }}" @selected((int) $ownerUserId === $currentOwnerOutsideScope['id'])>
                                    {{ $currentOwnerOutsideScope['name'] }}@if ($currentOwnerOutsideScope['is_disabled']) [{{ $t('form.owner_disabled') }}]@endif @if ($currentOwnerOutsideScope['username']) ({{ $currentOwnerOutsideScope['username'] }})@endif - {{ $t('form.owner_outside_scope') }}
                                </option>
                            @endif
                        </select>
                        @error('owner_user_id')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                    @endif
                    @include('portals.assistant.domain-stores.partials.editor-picker', ['field' => 'project', 'labels' => []])
                    <div class="form-group col-md-4">
                        <label for="team">{{ $t('fields.team') }}</label> <button type="button" class="store-help" title="{{ $t('team_mapping.form_hint') }}" aria-label="{{ $t('team_mapping.form_hint') }}"><i class="fa fa-exclamation-circle" aria-hidden="true"></i></button>
                        <input id="team" class="form-control" value="{{ $displayTeam }}" data-store-team-preview data-team-fallback="{{ $teamFallback }}" readonly>
                    </div>
                    <div class="form-group assistant-owner-form-field @error('region') has-error @enderror">
                        <label for="store-region">{{ $t('fields.region') }} <span class="text-red" data-required-region hidden>*</span></label>
                        <select id="store-region" class="form-control" name="region" data-store-region data-store-picker
                            data-brush="{{ $isManualRegion && !empty($storedOwnerDepartmentValue) ? 1 : 0 }}" data-manual-value="{{ $manualRegion }}" @disabled(!$isManualRegion)>
                            <option value="">{{ $t($isManualRegion ? 'regions.choose' : 'regions.unset') }}</option>
                            @foreach ($regionLabels as $code => $label)
                                <option value="{{ $code }}" @selected($displayRegion === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('region')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-group @error('user_name') has-error @enderror">
                        <label for="user_name">{{ $t('form.user_name_label') }}</label> <button type="button" class="store-help" title="{{ $t('form.user_name_hint') }}" aria-label="{{ $t('form.user_name_hint') }}"><i class="fa fa-exclamation-circle" aria-hidden="true"></i></button>
                        <input id="user_name" name="user_name" class="form-control" value="{{ $value('user_name') }}" maxlength="100" placeholder="{{ $t('form.user_name_placeholder') }}">
                        @error('user_name')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-group assistant-owner-form-field @error('owner_effective_at') has-error @enderror">
                        <label for="owner_effective_at">{{ __('assistant.operations.time') }}
                            @unless($isCreate)<span class="text-red" data-owner-time-required @unless($ownershipChanged ?? false) hidden @endunless>*</span>@endunless
                        </label> <button type="button" class="store-help" title="{{ __('assistant.operations.hint') }}" aria-label="{{ __('assistant.operations.hint') }}"><i class="fa fa-exclamation-circle" aria-hidden="true"></i></button>
                        <input id="owner_effective_at" name="{{ $canAssignStoreOwner ? 'owner_effective_at' : 'operation_effective_at' }}" step="1" type="datetime-local" class="form-control"
                            value="{{ $ownerEffectiveAt ?? old('owner_effective_at') }}" max="{{ now('Asia/Shanghai')->format('Y-m-d\\TH:i:s') }}"
                            @unless($isCreate)
                                data-stored-owner-effective-at="{{ $storedOwnerEffectiveAt ?? '' }}"
                                @readonly(!($ownershipChanged ?? false)) @required($ownershipChanged ?? false)
                            @endunless>
                        <small class="text-info" data-operation-changes hidden>{{ __('assistant.operations.changed') }} <span></span></small>
                        @error('owner_effective_at')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>

            <div class="box box-solid assistant-form-section assistant-form-status-section">
                <div class="box-header with-border"><h3 class="box-title">{{ $t('sections.status_expiry') }}</h3></div>
                <div class="box-body row assistant-form-grid">
                    <div class="form-group col-md-4 assistant-status-field @error('shop_status') has-error @enderror">
                        <label for="shop_status">{{ $t('fields.shop_status') }} <span class="text-red">*</span></label>
                        <div class="assistant-option-group" data-option-group data-required="true">
                            <input type="hidden" name="shop_status" value="{{ $value('shop_status') }}">
                            @foreach ($shopStatusLabels as $option => $label)
                                <button type="button" class="btn btn-default btn-sm assistant-option-choice @if ((string) $value('shop_status') === (string) $option) is-selected @endif" data-option-value="{{ $option }}">{{ $label }}</button>
                            @endforeach
                        </div>
                        @error('shop_status')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-group col-md-4 assistant-status-field @error('plan_expires_at') has-error @enderror">
                        <label for="plan_expires_at">{{ $t('fields.plan_expires_at') }}</label>
                        <input id="plan_expires_at" type="date" name="plan_expires_at" class="form-control" value="{{ $dateValue($value('plan_expires_at')) }}">
                        @error('plan_expires_at')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-group col-md-4 assistant-status-field @error('payment_card') has-error @enderror">
                        <label for="payment_card">{{ $t('fields.payment_card') }}</label>
                        <input id="payment_card" name="payment_card" class="form-control" value="{{ $value('payment_card') }}" maxlength="255">
                        @error('payment_card')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-group col-md-12 assistant-status-remark @error('remark') has-error @enderror">
                        <label for="remark">{{ $t('fields.remark') }}</label>
                        <textarea id="remark" name="remark" class="form-control" rows="2" maxlength="2000">{{ $value('remark') }}</textarea>
                        @error('remark')<span class="help-block">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>

            @if ($canManageDepartmentAccess)
                <div class="box box-solid assistant-form-section assistant-form-access-section">
                    <div class="box-header with-border"><h3 class="box-title">{{ $t('sections.department_access') }}</h3> <button type="button" class="store-help" title="{{ $t('form.authorized_departments_hint') }}" aria-label="{{ $t('form.authorized_departments_hint') }}"><i class="fa fa-exclamation-circle" aria-hidden="true"></i></button></div>
                    <div class="box-body row assistant-form-grid">
                        <div class="form-group assistant-status-department-access @error('authorized_department_ids') has-error @enderror">
                            <label>{{ $t('fields.authorized_departments') }}</label>
                            <div class="assistant-option-group assistant-multi-option-group" data-multi-option-group>
                                @forelse ($assistantChildDepartments as $department)
                                    @php($departmentId = (int) $department->getKey())
                                    <button type="button" class="btn btn-default btn-sm assistant-option-choice assistant-multi-option-choice @if (in_array($departmentId, $authorizedDepartmentIds, true)) is-selected @endif" data-option-value="{{ $departmentId }}" aria-pressed="{{ in_array($departmentId, $authorizedDepartmentIds, true) ? 'true' : 'false' }}">{{ $department->name }}</button>
                                    <input type="hidden" class="assistant-multi-option-input" name="authorized_department_ids[]" value="{{ $departmentId }}" @disabled(!in_array($departmentId, $authorizedDepartmentIds, true))>
                                @empty
                                    <span class="text-muted">{{ $t('form.no_child_departments') }}</span>
                                @endforelse
                            </div>
                            @error('authorized_department_ids')<span class="help-block">{{ $message }}</span>@enderror
                            @error('authorized_department_ids.*')<span class="help-block">{{ $message }}</span>@enderror
                        </div>
                    </div>
                </div>
            @endif

            <div class="assistant-form-actions">
                @if ($isModalForm)
                    <button type="button" class="btn btn-default assistant-modal-cancel">{{ $t('common.cancel') }}</button>
                @else
                    <a href="{{ route('assistant.domain-stores.index') }}" class="btn btn-default">{{ $t('common.cancel') }}</a>
                @endif
                <button type="submit" class="btn btn-success" data-modal-submit><i class="fa fa-save"></i> {{ $isCreate ? $t('common.confirm_add') : $t('common.save_changes') }}</button>
            </div>
        </form>
    </section>
@endsection

@push('scripts')
    <script src="{{ $portalOrigin }}/assets/erp/assistant-domain-store-required-fields.js?v=20261224-1"></script>
    <script src="{{ $portalOrigin }}/assets/erp/assistant-domain-store-tags-20261007-3.js"></script>
    <script src="{{ $portalOrigin }}/assets/erp/assistant-domain-store-form-20261008-1.js?v=20261117-1"></script>
    <script src="{{ $portalOrigin }}/assets/erp/assistant-domain-store-access-guide-20261009-1.js"></script>
    <script src="{{ $portalOrigin }}/assets/erp/assistant-domain-store-owner-form-20261020-1.js?v=20261221-2"></script>
    <script src="{{ asset('js/assistant-filter-multiselect.js') }}?v=20261207-3"></script>
    <script src="{{ asset('js/assistant-domain-store-editor.js') }}?v=20261221-3"></script>
@endpush
