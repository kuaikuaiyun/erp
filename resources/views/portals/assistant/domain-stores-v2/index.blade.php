@extends('portal.layout')
@section('page_title', __('assistant.domain_stores_v2.title'))

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/frontend-list-template.css') }}?v=20261125-1">
    <link rel="stylesheet" href="{{ asset('css/assistant-domain-stores-v2.css') }}?v=20261217-9">
@endpush

@section('content')
@php
    $renewalDays = \App\Models\AssistantDomainStore::DOMAIN_RENEWAL_DAYS;
    $text = __('assistant.domain_stores_v2', ['window' => $renewalDays]);
    $options = $text['options'];
    $options['email_bound'] = $options['boolean'];
    $options['email_purchased'] = $options['boolean'] + array_intersect_key($text['records'], array_flip(['missing','unsynced']));
    $display = static fn ($key, $value) => $options[$key][$value] ?? $value;
    $filterText = $text['list_filters'];
    $allLabels = $filterText + $text['fields'] + $text['assignment'] + __('assistant.domain_stores.fields');
    $basic = [
        'keyword' => 'text', 'shop_name' => 'text', 'domain' => 'text', 'email' => 'text', 'shop_status' => 'select',
        'department' => 'search', 'access' => 'search', 'team' => 'multi', 'region' => 'select', 'project' => 'multi',
        'domain_check_status' => 'select', 'domain_renewal_status' => 'select', 'site_builder' => 'search',
        'owner_assignment' => 'select', 'order_alert' => 'select',
    ];
    $more = [
        'shop_login_url' => 'text', 'last_operator' => 'text', 'email_bound' => 'select',
        'email_purchased' => 'select', 'erp' => 'multi', 'credit_card' => 'multi',
        'wallet' => 'multi', 'paypal' => 'multi', 'other_payment' => 'multi',
        'payment_card' => 'text', 'remark' => 'text',
    ];
    $dateFields = ['created_at','domain_expires_at','plan_expires_at','updated_at'];
    $filterChoices = [
        'access' => array_unique(array_column($stores, 'department')),
        'domain_renewal_status' => ['expiring','exempt'],
        'region' => array_map(fn ($code) => __('assistant.domain_stores.regions.'.$code),
            ['xiamen','shenzhen','zhengzhou','xian','yuguo','jiang']),
    ];
    $columns = array_fill_keys([
        'shop_name','domain','domain_expires_at','email','shop_status','domain_check_status',
        'department','access','dept','owner','since','team','region','project','user_name',
        'owner_assignment','order_alert','site_builder','shop_login_url','erp','email_bound','email_purchased',
        'credit_card','wallet','paypal','other_payment','plan_expires_at','payment_card',
        'created_at','last_operator','updated_at',
    ], 'value');
    foreach (['access','dept','owner','since','region'] as $dynamicColumn) {
        $columns[$dynamicColumn] = 'display';
    }
    $listLabels = [];
    foreach (array_keys($columns + ['remark' => 'text']) as $key) {
        $listLabels[$key] = $allLabels[$key];
    }
    $toolbar = [
        ['create', 'import', 'export'],
        ['batch', 'batch_delete', 'check'],
        ['assign', 'authorize'],
        ['departments', 'permissions', 'companies'],
        ['sync'],
    ];
    $rowActions = ['logs', 'edit', 'no_renewal', 'delete'];
    $tones = [
        'in_use' => 'enabled', 'stopped' => 'disabled', 'abandoned' => 'disabled',
        'normal' => 'enabled', 'not_checked' => 'disabled', 'review' => 'pending', 'abnormal' => 'danger', 'failed' => 'danger',
    ];
@endphp
<section class="content-header">
    <h1>{{ $text['title'] }} <small>{{ $text['preview'] }}</small></h1>
</section>
<section class="content flt store-v2" data-text='@json($text["js"])' aria-label="{{ $text['title'] }}">
    <aside class="v2-view-as" hidden>
        <div><strong></strong><small>{{ $text['settings']['simHelp'] }}</small></div>
        <button type="button" class="flt-btn" data-view-permissions>{{ $text['settings']['permissionsList'] }}</button>
        <button type="button" class="flt-btn flt-primary" data-exit-view>{{ $text['settings']['exit'] }}</button>
        <div data-view-details hidden></div>
    </aside>
    <form class="flt-card flt-filters" autocomplete="off" data-loading="off" role="search" data-invalid-range="{{ $filterText['invalid_range'] }}">
        @foreach (['basic' => $basic, 'more' => $more] as $group => $fields)
            <div class="flt-filter-grid" id="store-v2-{{ $group }}" @if($group === 'more') hidden @endif>
                @foreach ($fields as $key => $type)
                    @php($label = $allLabels[$key])
                    <div class="form-group store-v2-field @if($key === 'remark') store-v2-remark @endif">
                        <label id="label-v2-{{ $key }}" for="v2-{{ $key }}">{{ $label }}</label>
                        @if ($type === 'text')
                            <input type="search" id="v2-{{ $key }}" name="{{ $key }}" data-filter
                                   placeholder="{{ $key === 'keyword' ? $filterText['keyword_hint'] : __('assistant.domain_stores_v2.enter', ['field' => $label]) }}" maxlength="{{ $key === 'keyword' ? 2000 : 150 }}">
                        @else
                            <select id="v2-{{ $key }}" name="{{ $key }}" data-filter
                                    data-filter-multiselect data-placeholder="{{ $text['all'] }}"
                                    data-searchable="{{ $type === 'select' ? '0' : '1' }}"
                                    data-search-placeholder="{{ __('assistant.domain_stores_v2.search', ['field' => $label]) }}"
                                    data-no-results="{{ $text['none'] }}" data-clear-text="{{ $text['clear'] }}"
                                    data-select-all-text="{{ $text['select_all'] }}" data-selected-text="{{ $text['selected'] }}"
                                    data-separator="{{ $text['separator'] }}"
                                    @if ($type === 'multi') multiple @endif>
                                @if ($type !== 'multi')
                                    <option value="">{{ $text['all'] }}</option>
                                @endif
                                @if (in_array($key, ['team','project','site_builder','erp','region'], true))
                                    <option value="__unmatched__">{{ $key === 'region' ? $text['assignment']['no_region'] : __('assistant.domain_stores.filters.unmatched_value') }}</option>
                                @endif
                                @foreach ($filterChoices[$key] ?? (isset($options[$key]) ? array_keys($options[$key]) : array_unique(array_filter(array_column($stores, $key), 'filled'))) as $option)
                                    <option value="{{ $option }}">{{ $key === 'domain_renewal_status' ? $filterText[$option] : $display($key, $option) }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>
                @endforeach
                @if ($group === 'more')
                    <div class="store-v2-dates">
                        @foreach ($dateFields as $key)
                            <div class="store-v2-field">
                                <label for="v2-{{ $key }}-from">{{ $allLabels[$key] }}</label>
                                <div class="store-v2-range" data-range-key="{{ $key }}">
                                    @foreach (['from'=>'range_start','to'=>'range_end'] as $side=>$caption)
                                        @if (!$loop->first)<span>{{ $filterText['to'] }}</span>@endif
                                        <input type="date" id="v2-{{ $key }}-{{ $side }}" name="{{ $key }}_{{ $side }}"
                                               aria-label="{{ __('assistant.domain_stores.filters.'.$caption, ['field'=>$allLabels[$key]]) }}">
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
        <div class="flt-filter-actions">
            <button type="button" class="flt-btn store-v2-toggle" aria-expanded="false" aria-controls="store-v2-more">
                <span>{{ $text['js']['more'] }}</span><i class="fa fa-angle-down" aria-hidden="true"></i>
            </button>
            <button type="submit" class="flt-btn flt-primary"><i class="fa fa-search" aria-hidden="true"></i> {{ $text['query'] }}</button>
            <button type="reset" class="flt-btn"><i class="fa fa-refresh" aria-hidden="true"></i> {{ $text['reset'] }}</button>
        </div>
    </form>

    <details class="v2-renewal" data-renewal-days="{{ $renewalDays }}" data-renewal='@json($text["renewal"])' hidden>
        <summary>
            <i class="fa fa-bell-o" aria-hidden="true"></i>
            <strong data-renewal-count aria-live="polite"></strong>
            <span class="renewal-expand">{{ $text['renewal']['expand'] }}</span>
            <span class="renewal-collapse">{{ $text['renewal']['collapse'] }}</span>
            <i class="fa fa-angle-down" aria-hidden="true"></i>
        </summary>
        <p>{{ $text['renewal']['scope'] }}</p>
        <div class="renewal-scroll" tabindex="0" role="region" aria-label="{{ $text['renewal']['title'] }}">
            <table>
                <thead>
                    <tr>
                        <th scope="col">{{ $listLabels['shop_name'] }}</th>
                        <th scope="col">{{ $listLabels['domain'] }}</th>
                        <th scope="col">{{ $listLabels['domain_expires_at'] }}</th>
                        <th scope="col">{{ $text['renewal']['remaining'] }}</th>
                        <th scope="col">{{ $listLabels['owner'] }}</th>
                        <th scope="col" data-renewal-action>{{ $text['action'] }}</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </details>

    <section class="flt-card flt-records" aria-label="{{ $text['list'] }}">
        <div class="flt-toolbar">
            <h3>{{ $text['list'] }}</h3>
            <span class="store-v2-total" role="status">{{ __('assistant.domain_stores_v2.js.total', ['count' => count($stores)]) }}</span>
            <span data-selection role="status"></span>
            <button type="button" data-clear-selection hidden>{{ $text['clear_selection'] }}</button>
            <div class="store-v2-tools">
                @foreach ($toolbar as $group)
                    <div class="store-v2-tool-group">
                        @foreach ($group as $key)
                            <button type="button" class="flt-btn store-v2-button" data-tone="{{ $key === 'batch_delete' ? 'delete' : $key }}"
                                    @if (in_array($key, ['create','import','export'], true)) data-open-store-dialog="{{ $key }}" aria-haspopup="dialog"
                                    @elseif (in_array($key, ['batch','batch_delete','check','assign','authorize'], true)) data-operation="{{ $key }}" aria-haspopup="dialog" @disabled($key !== 'check')
                                    @elseif (in_array($key, ['departments','permissions','companies'], true)) data-settings-open="{{ $key }}" aria-haspopup="dialog"
                                    @elseif ($key === 'sync') aria-haspopup="dialog" @else disabled @endif>
                                {{ $text['buttons'][$key] }}
                            </button>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
        <div class="flt-table-scroll" tabindex="0" role="region" aria-label="{{ $text['list'] }}">
            <table>
                <thead>
                    <tr>
                        <th scope="col" class="store-v2-check">
                            <label><input type="checkbox" data-select-page aria-label="{{ $text['select_page'] }}"></label>
                        </th>
                        @foreach ($columns as $key => $type)
                            <th scope="col" data-resize-label="{{ __('assistant.domain_stores_v2.records.resizeColumn', ['field' => $listLabels[$key]]) }}">{{ $listLabels[$key] }}</th>
                        @endforeach
                        <th scope="col">{{ $text['action'] }}</th>
                    </tr>
                </thead>
                @foreach ($stores as $store)
                    <tbody data-store='@json($store)' @if ($loop->index >= 20) hidden @endif>
                        <tr class="store-v2-main">
                            <td class="store-v2-check">
                                <label><input type="checkbox" data-select-store aria-label="{{ __('assistant.domain_stores_v2.select_store', ['name' => $store['shop_name']]) }}"></label>
                            </td>
                            @foreach ($columns as $key => $type)
                                <td data-column="{{ $key }}">
                                    @if ($type === 'display')
                                        {{ $text['operations']['empty'] }}
                                    @elseif (in_array($key, ['shop_status', 'domain_check_status'], true))
                                        <span class="flt-status" data-status="{{ $tones[$store[$key]] }}">{{ filled($store[$key]) ? $display($key, $store[$key]) : $text['operations']['empty'] }}</span>
                                    @elseif ($key === 'order_alert')
                                        @if ($store[$key] === 'pending')
                                            <span class="store-v2-alert"><i class="fa fa-bell-o" aria-hidden="true"></i> {{ $text['options']['order_alert']['pending'] }}</span>
                                        @else
                                            <span class="store-v2-muted">{{ $text['no_alert'] }}</span>
                                        @endif
                                    @else
                                        {{ $display($key, $store[$key]) }}
                                    @endif
                                </td>
                            @endforeach
                            <td>
                                <div class="store-v2-actions">
                                    @foreach ($rowActions as $key)
                                        <button type="button" class="flt-btn store-v2-button" data-tone="{{ $key }}" aria-haspopup="dialog">
                                            {{ $text['buttons'][$key] }}
                                        </button>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                        <tr class="store-v2-note">
                            <td colspan="{{ count($columns) + 2 }}">
                                <div class="store-v2-note-content">
                                    <span>{{ $text['remark_prefix'] }}</span><span>{{ filled($store['remark'] ?? null) ? $store['remark'] : __('assistant.domain_stores.common.empty') }}</span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                @endforeach
            </table>
            <div class="store-v2-empty" hidden>{{ $text['empty'] }}</div>
        </div>
        <nav class="flt-pagination" aria-label="{{ $text['pagination'] }}">
            <span data-range></span>
            <label>{{ $text['per_page'] }} <select data-size><option>20</option><option>50</option><option>100</option></select> {{ $text['unit'] }}</label>
            <button type="button" class="flt-btn" data-prev>{{ $text['prev'] }}</button>
            <strong data-page></strong>
            <button type="button" class="flt-btn" data-next>{{ $text['next'] }}</button>
        </nav>
    </section>
    @include('portals.assistant.domain-stores-v2.dialogs')
    @include('portals.assistant.domain-stores-v2.operations')
    @include('portals.assistant.domain-stores-v2.assignment')
    @php($settingsText = $text['settings'] + ['actions' => $text['buttons']])
    <dialog class="flt-dialog store-v2-dialog v2-op v2-settings" data-copy='@json($settingsText)' aria-labelledby="v2-settings-title">
        <header><h3 id="v2-settings-title"></h3>
            <button type="button" class="flt-icon-close" aria-label="{{ $text['settings']['close'] }}">×</button>
        </header>
        <div class="flt-dialog-content"></div>
        <footer></footer>
    </dialog>
    <dialog class="flt-dialog store-v2-dialog v2-remove-dialog" data-discard-settings>
        <p class="flt-dialog-content">{{ $text['settings']['discard'] }}</p>
        <footer>
            <button type="button" class="flt-btn" data-stay autofocus>{{ $text['settings']['stay'] }}</button>
            <button type="button" class="flt-btn" data-confirm-remove>{{ $text['settings']['drop'] }}</button>
        </footer>
    </dialog>
</section>
@endsection

@push('scripts')
    <script src="{{ asset('js/assistant-filter-multiselect.js') }}?v=20261215-3"></script>
    <script src="{{ asset('vendor/sheetjs-0.20.3/xlsx.full.min.js') }}"></script>
    <script src="{{ asset('js/assistant-domain-stores-v2-import.js') }}?v=20261217-10"></script>
    <script src="{{ asset('js/assistant-domain-stores-v2-xlsx.js') }}?v=20261217-9"></script>
    <script src="{{ asset('js/assistant-domain-stores-v2-operations.js') }}?v=20261217-10"></script>
    <script src="{{ asset('js/assistant-domain-stores-v2-assignment.js') }}?v=20261217-10"></script>
    <script src="{{ asset('js/assistant-domain-stores-v2-settings.js') }}?v=20261217-10"></script>
    <script src="{{ asset('js/assistant-domain-stores-v2-records.js') }}?v=20261222-1"></script>
    <script src="{{ asset('js/assistant-domain-stores-v2.js') }}?v=20261217-10"></script>
@endpush
