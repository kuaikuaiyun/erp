@php
    $list = __('frontend_list_template');
    if (! is_array($list)) {
        $list = __('frontend_list_template', [], 'zh-CN');
    }
    $copy = __('payment_collection');
@endphp
<div class="flt payment-collection" data-payment-collection data-endpoint="{{ $endpoint }}"
    data-payment-range-start="{{ $range['start'] }}" data-payment-range-end="{{ $range['end'] }}">
    <div hidden data-payment-projects>{{ $projects->toJson() }}</div>
    @isset($bindingEndpoint)
    <div hidden data-payment-companies>{{ $companies->toJson() }}</div>
    @endisset
    <div hidden data-payment-copy>{{ json_encode($copy + ['check_page' => $list['check_page'], 'loading' => $list['loading']], JSON_UNESCAPED_UNICODE) }}</div>
    @if ($showFilters ?? true)
    <form class="flt-card flt-filters" data-loading="off">
        <div class="flt-filter-grid">
            <div>
                <span class="flt-field-label" id="payment-collection-channel">{{ $copy['channels'] }}</span>
                <details class="flt-picker" aria-labelledby="payment-collection-channel">
                    <summary>{{ $list['all'] }}</summary>
                    <div class="flt-picker-panel"><div class="flt-picker-options">
                        @foreach ($channels as $channel)
                            <label><input type="checkbox" name="channel" value="{{ $channel }}"> {{ $channel }}</label>
                        @endforeach
                    </div></div>
                </details>
            </div>
            <div>
                <span class="flt-field-label" id="payment-collection-status">{{ $copy['status_filter'] }}</span>
                <details class="flt-picker" aria-labelledby="payment-collection-status">
                    <summary>{{ $list['all'] }}</summary>
                    <div class="flt-picker-panel"><div class="flt-picker-options">
                        <label><input type="radio" name="status" value="" checked> {{ $list['all'] }}</label>
                        @foreach ($copy['statuses'] as $value => $label)
                            <label><input type="radio" name="status" value="{{ $value }}"> {{ $label }}</label>
                        @endforeach
                    </div></div>
                </details>
            </div>
            <label>{{ $copy['keyword'] }}<input type="search" name="keyword" maxlength="100" placeholder="{{ $copy['keyword_placeholder'] }}"></label>
        </div>
        <div class="flt-filter-actions">
            <button type="submit" class="flt-btn flt-primary"><i class="fa fa-search" aria-hidden="true"></i> {{ $list['query'] }}</button>
            <button type="reset" class="flt-btn">{{ $list['reset'] }}</button>
        </div>
        <div class="payment-period-shortcuts" role="group" aria-label="{{ $copy['period_shortcuts'] }}">
            <span>{{ $copy['period_shortcuts'] }}</span>
            <button type="button" class="flt-btn" data-payment-shortcut="today">{{ $copy['periods']['today'] }}</button>
            <button type="button" class="flt-btn" data-payment-shortcut="yesterday">{{ $copy['periods']['yesterday'] }}</button>
            <button type="button" class="flt-btn flt-primary" data-payment-shortcut="week">{{ $copy['periods']['week'] }}</button>
            <button type="button" class="flt-btn" data-payment-shortcut="month">{{ $copy['periods']['month'] }}</button>
        </div>
    </form>
    @endif
    <section class="payment-summary" aria-labelledby="payment-summary-heading">
        <div class="payment-heading"><h3 id="payment-summary-heading">{{ $copy['overview'] }}</h3><span>{{ $copy['day'] }}</span></div>
        <div class="payment-day-grid">
            @foreach ($days as $period => $date)
                <article class="flt-card payment-day-card" data-payment-summary="{{ $period }}">
                    <div class="payment-heading"><h3>{{ $copy['periods'][$period] }}</h3><time datetime="{{ $date }}">{{ $date }}</time></div>
                    <dl class="payment-metrics">
                        @foreach (['total', 'success', 'denominator', 'rate'] as $metric)
                            <div><dt>{{ $copy['columns'][$metric] }}</dt><dd data-metric="{{ $metric }}">—</dd></div>
                        @endforeach
                    </dl>
                    <div class="payment-summary-scope" data-metric="scope" aria-live="polite"></div>
                </article>
            @endforeach
            <article class="flt-card payment-day-card" data-payment-range-summary>
                <div class="payment-heading"><h3>{{ $copy['periods']['week'] }}</h3><time>{{ $days['yesterday'] }} 至 {{ $days['today'] }}</time></div>
                <dl class="payment-metrics">
                    @foreach (['total', 'success', 'denominator', 'rate'] as $metric)
                        <div><dt>{{ $copy['columns'][$metric] }}</dt><dd data-metric="range-{{ $metric }}">—</dd></div>
                    @endforeach
                </dl>
            </article>
        </div>
    </section>
    <section class="flt-card flt-records">
        <div class="flt-toolbar">
            <div class="flt-selection" aria-live="polite"><span data-payment-total></span><span class="flt-toolbar-divider" aria-hidden="true"></span><span data-payment-selected></span><button type="button" data-payment-clear>{{ $list['clear_selected'] }}</button></div>
            @isset($bindingEndpoint)
            <div class="flt-toolbar-actions">
                <button type="button" class="flt-btn" data-payment-bind-open>{{ $copy['company_binding']['title'] }}</button>
            </div>
            @endisset
        </div>
        <div class="flt-table-scroll">
            <table aria-label="{{ $dashboardTitle }}">
                <thead><tr><th class="flt-check"><input type="checkbox" data-payment-all aria-label="{{ $list['check_page'] }}"></th>
                    <th scope="col">{{ $copy['columns']['project'] }}</th>
                    @foreach ($days as $period => $date)
                        <th scope="col">{{ $copy['periods'][$period] }} <time datetime="{{ $date }}">{{ $date }}</time></th>
                    @endforeach
                    <th scope="col" data-payment-filter-head>{{ $copy['filter_result'] }} · {{ $copy['periods']['week'] }} <time data-payment-filter-head-time>{{ $range['start'] }} 至 {{ $range['end'] }}</time></th>
                    <th scope="col">{{ $copy['columns']['actions'] }}</th>
                </tr></thead>
                <tbody data-payment-rows></tbody>
            </table>
            <div class="flt-empty-host" data-payment-empty hidden><div class="flt-empty"><i class="fa fa-search" aria-hidden="true"></i><p>{{ $projects->isEmpty() ? ($emptyMessage ?? $copy['empty']) : $copy['empty'] }}</p></div></div>
        </div>
        <nav class="flt-pagination" aria-label="{{ $list['pagination'] }}">
            <label>{{ $list['per_page'] }} <select data-payment-size aria-label="{{ $list['page_size'] }}"><option>20</option><option selected>50</option><option>100</option></select></label>
            <button type="button" class="flt-btn" data-payment-prev>{{ $list['previous'] }}</button><strong data-payment-page></strong><button type="button" class="flt-btn" data-payment-next>{{ $list['next'] }}</button>
            <form data-payment-jump data-loading="off"><label>{{ $list['jump_to'] }} <input type="number" min="1" step="1" required aria-label="{{ $list['page_placeholder'] }}"></label><button type="submit" class="flt-btn flt-primary">{{ $list['jump'] }}</button></form>
        </nav>
    </section>
    <dialog class="flt-dialog payment-collection-detail" aria-labelledby="payment-collection-detail-title">
        <form method="dialog" data-loading="off">
            <header><h3 id="payment-collection-detail-title"></h3><button type="submit" class="flt-icon-close" aria-label="{{ $list['close'] }}">×</button></header>
            <div class="flt-dialog-content">
                <div class="payment-period-controls" role="group" aria-label="{{ $copy['day'] }}">
                    @foreach ($days as $period => $date)
                        <button type="button" class="flt-btn" data-payment-period="{{ $period }}" aria-pressed="false">{{ $copy['periods'][$period] }} {{ $date }}</button>
                    @endforeach
                    <button type="button" class="flt-btn" data-payment-period="filter" aria-pressed="false">
                        {{ $copy['filter_result'] }} <span data-payment-filter-period-label>{{ $copy['periods']['week'] }} {{ $range['start'] }} 至 {{ $range['end'] }}</span>
                    </button>
                </div>
                <div data-payment-detail></div>
            </div>
            <footer><button type="submit" class="flt-btn">{{ $list['close'] }}</button></footer>
        </form>
    </dialog>
    @isset($bindingEndpoint)
    <dialog class="flt-dialog payment-binding-dialog" aria-labelledby="payment-binding-title" data-payment-bind-dialog>
        <form action="{{ $bindingEndpoint }}" method="post" data-loading="off">
            @csrf
            <header>
                <h3 id="payment-binding-title">{{ $copy['company_binding']['title'] }}</h3>
                <button type="button" class="flt-icon-close" data-payment-bind-close aria-label="{{ $list['close'] }}">×</button>
            </header>
            <div class="flt-dialog-content">
                <fieldset class="payment-binding-fields">
                    <div class="payment-binding-controls">
                        <label>{{ $copy['company_binding']['company'] }}
                            <select name="company_id" autofocus required>
                                <option value="">{{ $copy['company_binding']['choose_company'] }}</option>
                                @foreach ($companies->where('assignable', true) as $company)
                                    <option value="{{ $company['id'] }}">{{ $company['name'] }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>{{ $copy['company_binding']['project_search'] }}
                            <input type="search" name="project_search" maxlength="100" placeholder="{{ $copy['company_binding']['search'] }}" disabled>
                        </label>
                        <label>{{ $copy['company_binding']['project'] }}
                            <select name="project_key" required disabled>
                                <option value="">{{ $copy['company_binding']['choose_project'] }}</option>
                            </select>
                        </label>
                    </div>
                    <fieldset class="payment-binding-systems" data-payment-bind-systems hidden disabled>
                        <legend>{{ $copy['company_binding']['system'] }}</legend>
                        @foreach (\App\PaymentCollection\DashboardData::PORTAL_CODES as $portalCode)
                            <label class="payment-binding-system">
                                <input type="checkbox" name="portal_codes[]" value="{{ $portalCode }}">
                                <span>{{ $copy['portal']['systems'][$portalCode] }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                </fieldset>
                <div class="payment-binding-meta">
                    <span data-payment-bind-summary></span>
                    <span data-payment-bind-status role="status"></span>
                </div>
            </div>
            <footer>
                <button type="button" class="flt-btn" data-payment-bind-close>{{ $list['cancel'] }}</button>
                <button type="submit" class="flt-btn flt-primary" disabled>{{ $copy['company_binding']['save_current'] }}</button>
            </footer>
        </form>
    </dialog>
    @endisset
</div>
<link rel="stylesheet" href="{{ asset('css/payment-collection.css') }}?v=20261228-6">
<script src="{{ asset('js/payment-collection.js') }}?v=20261228-6"></script>
