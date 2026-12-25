@php
    $t = static fn (string $key, array $replace = []): string => __('assistant.domain_stores.'.$key, $replace);
    $loginRequired = !in_array('site_builder', $selectedFields, true)
        && \App\Models\AssistantDomainStore::requiresLoginUrl($batchSiteBuilder ?? null);
    $quickOptionMap = is_array($quickOptions ?? null) ? $quickOptions : [];
    $normalizeOptionMap = static function (mixed $options): array {
        return is_array($options) ? $options : [];
    };
    $optionValues = static function (mixed $defaults, string $optionField) use ($quickOptionMap, $normalizeOptionMap): array {
        $defaultMap = $normalizeOptionMap($defaults);
        $customValues = $quickOptionMap[$optionField] ?? [];
        $customValues = is_array($customValues) ? $customValues : [];

        return array_values(array_unique([
            ...array_keys($defaultMap),
            ...array_values($customValues),
        ]));
    };
    $defaultOptions = [
        'site_builder' => $normalizeOptionMap($siteBuilderOptions ?? []),
        'erp' => $normalizeOptionMap($erpOptions ?? []),
        'credit_card' => $normalizeOptionMap($creditCardOptions ?? []),
        'wallet' => $normalizeOptionMap($walletOptions ?? []),
        'paypal' => $normalizeOptionMap($paypalOptions ?? []),
        'other_payment' => $normalizeOptionMap($otherPaymentOptions ?? []),
    ];
    $presetFields = ['site_builder', 'credit_card', 'wallet', 'paypal', 'other_payment'];
    $requiredFields = ['shop_name', 'domain', 'domain_check_status', 'email_bound', 'shop_status', 'team', 'project'];
    $fullWidthFields = ['team', 'erp', 'remark'];
    $textFields = [
        'shop_name' => ['type' => 'text', 'maxlength' => 100, 'required' => true],
        'domain' => ['type' => 'text', 'maxlength' => 191, 'required' => true],
        'shop_login_url' => ['type' => 'text', 'maxlength' => 2048],
        'email' => ['type' => 'email', 'maxlength' => 191],
        'project' => ['type' => 'text', 'maxlength' => 100],
        'payment_card' => ['type' => 'text', 'maxlength' => 255],
        'store_prefix' => ['type' => 'text', 'maxlength' => 100],
        'tongtu_prefix' => ['type' => 'text', 'maxlength' => 100],
        'shopify_client_id' => ['type' => 'text', 'maxlength' => 255, 'autocomplete' => 'off'],
        'shopify_client_secret' => ['type' => 'password', 'maxlength' => 255, 'autocomplete' => 'off'],
    ];
@endphp

<form method="post" action="{{ route('assistant.domain-stores.update-batch') }}" id="assistant-batch-edit-form" class="assistant-batch-edit-form" data-batch-edit-form data-loading="off" novalidate>
    @csrf
    <input type="hidden" name="return_to" value="">
    @foreach ($selectedIds as $storeId)
        <input type="hidden" name="selected_ids[]" value="{{ $storeId }}">
    @endforeach
    @foreach ($selectedFields as $selectedField)
        <input type="hidden" name="fields[]" value="{{ $selectedField }}">
    @endforeach

    <div class="assistant-batch-editor-intro">
        {{ __('assistant.review.hint') }}
        {{ $t('batch_update.selection_count', ['count' => $selectedCount]) }}
    </div>

    <div class="assistant-batch-editor-layout">
        <div class="assistant-batch-record-panels">
            <section class="box box-solid assistant-form-section assistant-batch-unified-value">
                <div class="box-header with-border">
                    <h3 class="box-title">{{ $t('batch_update.new_values') }}</h3>
                </div>
                <div class="box-body row assistant-form-grid assistant-domain-stores-page">
                    @foreach ($selectedFields as $field)
                        @php
                            $label = $field === 'user_name' ? $t('form.user_name_label') : $t('fields.'.$field);
                            $columnClass = in_array($field, $fullWidthFields, true) ? 'col-md-12' : 'col-md-6';
                        @endphp
                        <div class="form-group {{ $columnClass }}" data-batch-field="{{ $field }}"
                             @if($field === 'shop_login_url')
                                 data-login-builders="{{ implode(',', \App\Models\AssistantDomainStore::LOGIN_URL_REQUIRED_BUILDERS) }}"
                                 data-store-required-message="{{ $t('validation.login_url_required') }}"
                                 @if($loginRequired) data-store-required-field="shop_login_url" @endif
                             @endif
                             @if (in_array($field, ['team', 'project'], true)) data-store-required-field="{{ $field }}" data-store-required-message="{{ $t('validation.required_field', ['field' => $label]) }}" @endif>
                            <label for="assistant-batch-value-{{ $field }}">
                                {{ $label }}
                                @if ($field === 'shop_login_url')
                                    <span class="text-red" data-login-marker @unless($loginRequired) hidden @endunless>*</span>
                                @elseif (in_array($field, $requiredFields, true))
                                    <span class="text-red">*</span>
                                @endif
                            </label>

                            @unless(in_array($field, $requiredFields, true) || ($field === 'shop_login_url' && $loginRequired))
                                <label class="review-clear"><input type="checkbox" name="clear[]" value="{{ $field }}"> {{ __('assistant.review.clear') }}</label>
                            @endunless
                            @if(in_array($field, [...$presetFields, 'erp', 'project'], true))
                                @php $defaults = $defaultOptions[$field] ?? []; @endphp
                                <select class="form-control" id="assistant-batch-value-{{ $field }}" data-filter-multiselect
                                    name="values[{{ $field }}]{{ $field === 'erp' ? '[]' : '' }}" @if($field === 'erp') multiple @endif
                                    @if($batchCanAdd ?? false) data-add-choice="{{ $t('form.picker_add') }}" @endif
                                    data-placeholder="{{ $t('form.picker_choose') }}" data-search-placeholder="{{ $t('form.picker_search', ['field' => $label]) }}"
                                    data-no-results="{{ $t('form.picker_empty') }}" data-select-all-text="{{ $t('form.picker_all') }}"
                                    data-clear-text="{{ $t('form.picker_clear') }}" data-selected-text="{{ $t('form.picker_selected') }}">
                                    @if($field !== 'erp') <option value="">{{ $t('form.picker_choose') }}</option> @endif
                                    @foreach($optionValues($defaults, $field) as $choice)
                                        <option value="{{ $choice }}">{{ $defaults[$choice] ?? $choice }}</option>
                                    @endforeach
                                </select>
                            @elseif(array_key_exists($field, $textFields))
                                @php
                                    $config = $textFields[$field];
                                @endphp
                                <input
                                    id="assistant-batch-value-{{ $field }}"
                                    type="{{ $config['type'] }}"
                                    name="values[{{ $field }}]"
                                    class="form-control"
                                    maxlength="{{ $config['maxlength'] }}"
                                    placeholder="{{ $t('batch_update.new_value') }}"
                                    @required(!empty($config['required']) || ($field === 'shop_login_url' && $loginRequired))
                                    @if (!empty($config['autocomplete'])) autocomplete="{{ $config['autocomplete'] }}" @endif
                                >
                            @elseif (in_array($field, ['domain_expires_at', 'plan_expires_at'], true))
                                <input id="assistant-batch-value-{{ $field }}" type="date" name="values[{{ $field }}]" class="form-control">
                            @elseif (in_array($field, ['email_bound', 'shop_status'], true))
                                <select name="values[{{ $field }}]" id="assistant-batch-value-{{ $field }}" class="form-control" required
                                    data-filter-multiselect data-placeholder="{{ $t('form.picker_choose') }}"
                                    data-search-placeholder="{{ $t('form.picker_search', ['field' => $label]) }}"
                                    data-no-results="{{ $t('form.picker_empty') }}" data-clear-text="{{ $t('form.picker_clear') }}">
                                    <option value="">{{ $t('form.picker_choose') }}</option>
                                    @foreach (($field === 'shop_status' ? $shopStatusLabels : [1 => $t('common.yes'), 0 => $t('common.no')]) as $key => $name)
                                        <option value="{{ $key }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                            @elseif ($field === 'remark')
                                <textarea id="assistant-batch-value-remark" name="values[remark]" class="form-control" rows="4" maxlength="2000" placeholder="{{ $t('batch_update.new_value') }}"></textarea>
                            @else
                                <input id="assistant-batch-value-{{ $field }}" name="values[{{ $field }}]" class="form-control" placeholder="{{ $t('batch_update.new_value') }}">
                            @endif
                        </div>
                    @endforeach
                    @if (array_intersect($selectedFields, ['shop_name', 'domain', 'project', 'region', 'team']))
                        <div class="form-group col-md-6">
                            <label for="batch-operation-time">{{ __('assistant.operations.time') }}</label>
                            <input class="form-control" id="batch-operation-time" type="datetime-local" step="1" name="operation_effective_at">
                            <small>{{ __('assistant.review.apply') }}</small>
                        </div>
                    @endif
                </div>
            </section>
        </div>
    </div>
</form>
