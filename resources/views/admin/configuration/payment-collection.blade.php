@php
    $list = __('frontend_list_template');
    if (! is_array($list)) {
        $list = __('frontend_list_template', [], 'zh-CN');
    }
    $copy = __('payment_collection');
    $endpoint = route(config('admin.route.prefix').'.configuration.payment-collection');
@endphp
<div class="flt payment-collection" data-payment-collection data-endpoint="{{ $endpoint }}">
    <div hidden data-payment-projects>{{ $projects->toJson() }}</div>
    <div hidden data-payment-copy>{{ json_encode($copy + ['check_page' => $list['check_page'], 'loading' => $list['loading']], JSON_UNESCAPED_UNICODE) }}</div>
    <form class="flt-card flt-filters">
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
            <label>{{ $copy['day'] }}<input type="date" name="day" value="{{ $day }}" max="{{ $today }}" required></label>
        </div>
        <div class="flt-filter-actions">
            <button type="submit" class="flt-btn flt-primary"><i class="fa fa-search" aria-hidden="true"></i> {{ $list['query'] }}</button>
            <button type="reset" class="flt-btn">{{ $list['reset'] }}</button>
        </div>
    </form>
    <section class="flt-stat-grid" aria-label="{{ $list['stats_title'] }}">
        @foreach (['all' => ['blue', 'list-alt'], 'fresh' => ['green', 'check-circle-o'], 'pending' => ['orange', 'clock-o'], 'selected' => ['cyan', 'check-square-o']] as $key => [$tone, $icon])
            <article class="flt-stat" data-stat-tone="{{ $tone }}">
                <div><h3>{{ $copy[$key.'_projects'] }}</h3><p><strong data-payment-stat="{{ $key }}">0</strong></p><small>{{ $copy[$key === 'selected' ? 'selection_scope' : 'filtered_scope'] }}</small></div>
                <span class="flt-stat-icon"><i class="fa fa-{{ $icon }}" aria-hidden="true"></i></span>
            </article>
        @endforeach
    </section>
    <section class="flt-card flt-records">
        <div class="flt-toolbar">
            <div class="flt-selection" aria-live="polite"><span data-payment-total></span><span class="flt-toolbar-divider" aria-hidden="true"></span><span data-payment-selected></span><button type="button" data-payment-clear>{{ $list['clear_selected'] }}</button></div>
        </div>
        <div class="flt-table-scroll">
            <table aria-label="{{ $copy['title'] }}">
                <thead><tr><th class="flt-check"><input type="checkbox" data-payment-all aria-label="{{ $list['check_page'] }}"></th>
                    @foreach (['project', 'total', 'success', 'rate', 'covered', 'received', 'status', 'actions'] as $column)
                        <th scope="col">{{ $copy['columns'][$column] }}</th>
                    @endforeach
                </tr></thead>
                <tbody data-payment-rows></tbody>
            </table>
            <div class="flt-empty-host" data-payment-empty hidden><div class="flt-empty"><i class="fa fa-search" aria-hidden="true"></i><p>{{ $copy['empty'] }}</p></div></div>
        </div>
        <nav class="flt-pagination" aria-label="{{ $list['pagination'] }}">
            <label>{{ $list['per_page'] }} <select data-payment-size aria-label="{{ $list['page_size'] }}"><option>20</option><option selected>50</option><option>100</option></select></label>
            <button type="button" class="flt-btn" data-payment-prev>{{ $list['previous'] }}</button><strong data-payment-page></strong><button type="button" class="flt-btn" data-payment-next>{{ $list['next'] }}</button>
            <form data-payment-jump><label>{{ $list['jump_to'] }} <input type="number" min="1" step="1" required aria-label="{{ $list['page_placeholder'] }}"></label><button type="submit" class="flt-btn flt-primary">{{ $list['jump'] }}</button></form>
        </nav>
    </section>
    <dialog class="flt-dialog payment-collection-detail" aria-labelledby="payment-collection-detail-title">
        <form method="dialog">
            <header><h3 id="payment-collection-detail-title"></h3><button type="submit" class="flt-icon-close" aria-label="{{ $list['close'] }}">×</button></header>
            <div class="flt-dialog-content" data-payment-detail></div>
            <footer><button type="submit" class="flt-btn">{{ $list['close'] }}</button></footer>
        </form>
    </dialog>
</div>
<link rel="stylesheet" href="{{ asset('css/payment-collection.css') }}?v=20261207-1">
<script src="{{ asset('js/payment-collection.js') }}?v=20261207-1"></script>
