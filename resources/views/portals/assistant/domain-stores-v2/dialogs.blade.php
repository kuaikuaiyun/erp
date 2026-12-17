@php
    $d = $text['dialogs'];
    $legacy = __('assistant.domain_stores');
    $labels = $text['fields'] + $legacy['fields'] + [
        'owner_effective_at' => $legacy['form']['owner_effective_at'],
        'api_key' => $d['key'], 'password' => $d['password'], 'token' => $d['token'],
    ];
    $regions = array_map(fn ($code) => $legacy['regions'][$code], ['xiamen','shenzhen','zhengzhou','xian','yuguo','jiang']);
    $sections = [
        'shop_domain' => ['shop_name','domain','shop_login_url','email','email_bound','email_purchased','domain_expires_at','domain_check_status'],
        'team_usage' => ['team','project','user_name'],
        'system_payment' => ['site_builder','erp','credit_card','wallet','paypal','other_payment'],
        'account' => ['store_prefix','tongtu_prefix','shopify_client_id','shopify_client_secret','api_key','password','token'],
        'status_expiry' => ['shop_status','plan_expires_at','payment_card','remark'],
        'operation_owner' => ['owner_operation_department','owner_user','region','owner_effective_at'],
        'department_access' => ['authorized_departments'],
    ];
    $choices = $options;
    $choices['owner_operation_department'] = ['reserve' => $legacy['form']['owner_reserve'], 'brush' => $d['brush']];
    foreach ($regions as $index => $region) {
        $choices['owner_operation_department'][$index] = __('assistant.domain_stores_v2.dialogs.operations', ['region' => $region]);
    }
    $choices['region'] = array_combine($regions, $regions);
    $choices['owner_user'] = [];
    $types = ['email'=>'email','domain_expires_at'=>'date','plan_expires_at'=>'date','owner_effective_at'=>'datetime-local'];
    $required = ['shop_name','domain','domain_expires_at','email_bound','project','site_builder','shop_status','owner_operation_department'];
    $quickFields = ['project','site_builder','credit_card','wallet','paypal','other_payment'];
    $searchable = $quickFields;
    foreach ($searchable as $key) {
        $values = array_unique(array_filter(array_column($stores, $key), 'filled'));
        $choices[$key] = array_combine($values, $values);
    }
    $searchable[] = 'owner_operation_department';
    $searchable[] = 'owner_user';
    $importText = $text['import_preview'];
    $templateFields = [
        'site_builder','shop_name','domain','domain_expires_at','domain_check_status','email','email_bound',
        'team','project','user_name','owner_user_id','operation_department_id','erp','credit_card','wallet',
        'paypal','other_payment','shop_login_url','shop_status','plan_expires_at','payment_card','remark',
        'store_prefix','tongtu_prefix','shopify_client_id','shopify_client_secret','xshoppy_api_key',
        'xshoppy_password','shopline_app_token','nbc_app_token','shopyy_app_token',
    ];
    $templateRequired = ['site_builder','shop_name','domain','domain_expires_at','domain_check_status','email_bound','project','shop_status'];
    $exportLabels = $listLabels + array_intersect_key($labels, array_flip(['store_prefix','tongtu_prefix']));
    $accounts = explode('／', $d['reserve_accounts']);
    $templateLabels = collect($templateFields)->mapWithKeys(fn ($key) => [$key => $importText[$key] ?? $legacy['fields'][$key]]);
    $importData = [
        'text'=>$importText + array_intersect_key($legacy['import'],array_flip(['too_many_records','date_error'])),
        'empty'=>$text['operations']['empty'], 'fields'=>$templateLabels, 'required'=>$templateRequired,
        'headers'=>$templateLabels->map(fn ($label,$key)=>in_array($key,$templateRequired,true)
            ? __('assistant.domain_stores.import.required_header',['header'=>$label]) : $label),
        'aliases'=>$listLabels + ['owner_user_id'=>$text['assignment']['owner'],'operation_department_id'=>$text['assignment']['dept']],
        'oldStatus'=>$legacy['import']['legacy_headers']['domain_check_status'],
        'options'=>array_intersect_key($options,array_flip(['domain_check_status','email_bound','shop_status'])),
    ];
@endphp
@foreach (['create','import','export'] as $mode)
    <dialog class="flt-dialog store-v2-dialog" data-store-dialog="{{ $mode }}"
        @if ($mode === 'create') data-groups='@json($text["samples"]["groups"])' data-accounts='@json($accounts)' data-brush="{{ $d['brush_team'] }}" @endif
        @if ($mode === 'import') data-invalid="{{ $d['invalid'] }}" data-template-name="{{ $d['template_name'] }}" data-import-config='@json($importData)' @endif
        @if ($mode === 'export') data-export-name="{{ $d['export_name'] }}" data-fields='@json($exportLabels)' @endif aria-labelledby="v2-title-{{ $mode }}">
        <form method="dialog" data-loading="off" autocomplete="off">
            <header>
                <h3 id="v2-title-{{ $mode }}">{{ $d[$mode] }}</h3>
                <button type="button" class="flt-icon-close" data-dismiss-preview aria-label="{{ $d['close'] }}">×</button>
            </header>
            <div class="flt-dialog-content">
                @if ($mode === 'create')
                    <p class="v2-notice">{{ $d['preview'] }}</p>
                    @foreach ($sections as $section => $keys)
                        <section class="v2-section" data-section="{{ $section }}">
                            <h4>{{ $legacy['sections'][$section] ?? $d[$section] }}</h4>
                            <div class="v2-fields">
                                @foreach ($keys as $key)
                                    @php
                                        $must = in_array($key, $required, true);
                                        $secret = in_array($key, ['password','api_key','token','shopify_client_secret'], true);
                                    @endphp
                                    <div data-entry="{{ $key }}">
                                        @if ($key === 'authorized_departments' || $key === 'erp')
                                            @if ($key === 'erp')<span>{{ $labels[$key] }}</span>@endif
                                            <div class="v2-checks" role="group" aria-label="{{ $labels[$key] }}">
                                                @foreach (array_unique(array_filter(array_column($stores, $key === 'erp' ? 'erp' : 'department'), 'filled')) as $value)
                                                    <label><input type="checkbox" name="{{ $key }}[]" value="{{ $value }}"><span>{{ $value }}</span></label>
                                                @endforeach
                                                @if ($key === 'erp')
                                                    <button type="button" class="flt-btn" data-add-erp>{{ $text['js']['erp_add'] }}</button>
                                                @endif
                                            </div>
                                            @if ($key === 'erp')
                                                <div class="v2-quick-row" data-erp-editor hidden>
                                                    <input type="text" maxlength="100" placeholder="{{ $text['js']['erp_name'] }}" aria-label="{{ $text['js']['erp_name'] }}">
                                                    <button type="button" class="flt-btn flt-primary" data-save-erp disabled>{{ $text['js']['quick_add'] }}</button>
                                                    <button type="button" class="flt-btn" data-cancel-erp>{{ $d['cancel'] }}</button>
                                                </div>
                                            @endif
                                        @else
                                            <label id="label-entry-{{ $key }}" for="entry-{{ $key }}">{{ $labels[$key] }}
                                                @if ($must || $key === 'owner_user')<b>*</b>@endif
                                            </label>
                                            @if ($key === 'email_purchased')
                                                <input id="entry-email_purchased" readonly value="{{ $choices[$key]['no'] }}">
                                            @elseif (isset($choices[$key]))
                                                <select id="entry-{{ $key }}" name="{{ $key }}" @required($must) @disabled(in_array($key, ['owner_user','region']))
                                                    @if (in_array($key, $quickFields, true)) data-quick-label="{{ $labels[$key] }}" @endif
                                                    data-entry-picker data-searchable="{{ in_array($key, $searchable) ? '1' : '0' }}"
                                                    data-placeholder="{{ $d['choose'] }}" data-no-results="{{ $text['none'] }}"
                                                    data-clear-text="{{ $text['clear'] }}" data-search-placeholder="{{ __('assistant.domain_stores_v2.search', ['field' => $labels[$key]]) }}">
                                                    @if ($key !== 'domain_check_status')
                                                        <option value="">{{ $d['choose'] }}</option>
                                                    @endif
                                                    @foreach ($choices[$key] as $code => $caption)
                                                        <option value="{{ $code }}">{{ $caption }}</option>
                                                    @endforeach
                                                </select>
                                                <small id="error-entry-{{ $key }}" role="alert" hidden>{{ __('assistant.domain_stores.validation.required_field', ['field' => $labels[$key]]) }}</small>
                                            @elseif ($key === 'remark')
                                                <textarea id="entry-remark" name="remark" maxlength="2000"></textarea>
                                            @else
                                                <input id="entry-{{ $key }}" name="{{ $key }}" type="{{ $secret ? 'password' : ($types[$key] ?? 'text') }}"
                                                    @required($must) @if ($must) pattern=".*\S.*" @endif
                                                    @if ($key === 'team') readonly placeholder="{{ $d['manual'] }}" @endif
                                                    @if ($secret) autocomplete="new-password" placeholder="{{ $d['test_only'] }}" @endif
                                                    maxlength="{{ ['shop_login_url'=>2048,'domain'=>191,'email'=>191,'shop_name'=>100,'user_name'=>100,'store_prefix'=>100,'tongtu_prefix'=>100][$key] ?? 255 }}">
                                            @endif
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                            @if ($section === 'operation_owner')<small>{{ $legacy['form']['owner_effective_at_hint'] }}</small>@endif
                        </section>
                    @endforeach
                @elseif ($mode === 'import')
                    <div class="v2-import-info">
                        <p>{{ $d['import_help'] }}</p>
                        <button type="button" class="flt-btn" data-template>{{ $d['template'] }}</button>
                    </div>
                    <p class="v2-notice">{{ $importText['instructions'] }} {{ $legacy['import']['too_many_records'] }}</p>
                    <label class="v2-drop">{{ $d['choose_file'] }}<input type="file" accept=".csv,.xls,.xlsx"></label>
                    <p role="status" data-import-status></p>
                    <section data-sample hidden>
                        <h4>{{ $d['sample'] }}</h4>
                        <div class="rec-tabs" data-import-tabs></div>
                        <div class="v2-grid" data-import-grid></div>
                    </section>
                @else
                    <p class="v2-notice">{{ $d['export_help'] }}</p>
                    @foreach (['selected','filtered'] as $scope)
                        <label class="v2-line"><input type="radio" name="scope" value="{{ $scope }}" required>{{ $d[$scope] }}<strong></strong></label>
                    @endforeach
                    <p data-empty-export hidden>{{ $d['empty'] }}</p>
                @endif
            </div>
            <footer>
                <button type="button" class="flt-btn" data-dismiss-preview>{{ $d['cancel'] }}</button>
                <button type="submit" class="flt-btn flt-primary">{{ $d[$mode.'_submit'] }}</button>
            </footer>
        </form>
    </dialog>
@endforeach

<dialog class="flt-dialog store-v2-dialog v2-remove-dialog" aria-labelledby="v2-remove-title">
    <header><h3 id="v2-remove-title">{{ $text['js']['quick_title'] }}</h3></header>
    <p class="flt-dialog-content"></p>
    <footer>
        <button type="button" class="flt-btn" data-cancel-remove autofocus>{{ $d['cancel'] }}</button>
        <button type="button" class="flt-btn" data-confirm-remove>{{ $text['js']['quick_delete'] }}</button>
    </footer>
</dialog>

    @php
        $recordData = [
            'inactive'=>$text['no_alert'], 'copy'=>$text['records'], 'actions'=>$text['buttons'], 'timeline'=>$text['assignment'],
            'labels'=>$listLabels + array_intersect_key($labels, array_flip(array_merge(...array_values($sections)))),
            'cancel'=>$d['cancel'], 'close'=>$d['close'], 'none'=>$text['operations']['empty'],
        ];
    @endphp
    <dialog class="flt-dialog store-v2-dialog v2-op v2-record" data-records='@json($recordData)' aria-labelledby="v2-record-title">
        <header><h3 id="v2-record-title"></h3>
            <button type="button" class="flt-icon-close" aria-label="{{ $d['close'] }}">×</button>
        </header>
        <div class="flt-dialog-content"></div>
        <footer></footer>
    </dialog>
