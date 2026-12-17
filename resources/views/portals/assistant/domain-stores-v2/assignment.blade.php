@php
    $a = $text['assignment'];
    $assignmentConfig = [
        'actor' => $text['records']['actor'],
        'labels' => $a, 'fields' => $text['fields'], 'states' => $options['owner_assignment'],
        'reserve' => __('assistant.domain_stores.form.owner_reserve'),
        'inactive' => $text['no_alert'],
        'choose' => $text['dialogs']['choose'], 'empty' => $text['operations']['empty'],
    ];
@endphp
@foreach (['assign','authorize'] as $mode)
    <dialog class="flt-dialog store-v2-dialog v2-op v2-assignment" data-assignment="{{ $mode }}" data-count="{{ $text['operations']['stores'] }}"
            @if ($mode === 'assign') data-settings='@json($assignmentConfig)' @endif aria-labelledby="title-{{ $mode }}">
        <header>
            <h3 id="title-{{ $mode }}">{{ $text['buttons'][$mode] }}</h3>
            <button class="flt-icon-close" type="button" data-dismiss aria-label="{{ $text['dialogs']['close'] }}">×</button>
        </header>
        <div class="flt-dialog-content">
            <p class="v2-notice">{{ $a['demo'] }}</p>
            <details class="v2-names"><summary></summary><div class="v2-grid"></div></details>
            <div data-configure>
                @if ($mode === 'assign')
                    <h4>{{ $a['overview'] }}</h4>
                    <div class="v2-totals"></div>
                    <section class="v2-section">
                        <h4>{{ $a['setup'] }}</h4>
                        <div class="v2-fields">
                            @foreach (['dept','owner','team','region'] as $name)
                                @php($caption = $a[$name] ?? $text['fields'][$name])
                                <div data-entry="assign-{{ $name }}">
                                    <label id="caption-assign-{{ $name }}" for="assign-{{ $name }}">{{ $caption }}
                                        @if (in_array($name,['dept','owner']))<b>*</b>@endif
                                    </label>
                                    @if ($name === 'team')
                                        <input id="assign-team" readonly placeholder="{{ $a['auto'] }}">
                                    @else
                                        <select id="assign-{{ $name }}" data-choice="{{ $name }}" data-placeholder="{{ $text['dialogs']['choose'] }}"
                                            data-search-placeholder="{{ __('assistant.domain_stores_v2.search', ['field'=>$caption]) }}"
                                            data-no-results="{{ $text['none'] }}" data-clear-text="{{ $text['clear'] }}"></select>
                                    @endif
                                </div>
                            @endforeach
                            <div data-entry="assign-time">
                                <label for="assign-time">{{ $a['since'] }} <b>*</b></label>
                                <div class="v2-quick-row">
                                    <input type="datetime-local" id="assign-time" required>
                                    <button type="button" class="flt-btn" data-now>{{ $a['now'] }}</button>
                                </div>
                                <small data-hint>{{ $a['time_hint'] }}</small>
                            </div>
                        </div>
                    </section>
                    <p class="v2-ownership-note">{{ $a['owner_note'] }}</p>
                @else
                    <h4>{{ $a['mode'] }}</h4>
                    <div class="v2-checks">
                        @foreach (['grant','revoke'] as $action)
                            <label><input name="access-action" type="radio" value="{{ $action }}" @checked($loop->first)><span>{{ $a[$action] }}</span></label>
                        @endforeach
                    </div>
                    <section class="v2-section">
                        <h4>{{ $a['departments'] }}</h4>
                        <div class="v2-dept-body">
                            <small>{{ $a['ratio'] }}</small>
                            <div class="v2-checks" data-departments></div>
                            <div class="v2-dept-actions">
                                <strong data-affected></strong>
                                <button type="button" data-all>{{ $text['select_all'] }}</button>
                                <button type="button" data-none>{{ $text['clear'] }}</button>
                            </div>
                        </div>
                    </section>
                    <p class="v2-ownership-note"></p>
                @endif
            </div>
            <div data-review hidden>
                <p class="v2-summary"></p>
                <div class="v2-grid" data-diff></div>
                <div data-caution hidden>
                    <p></p>
                    <label><input type="checkbox" data-ack>{{ $mode === 'assign' ? $a['history_ok'] : $a['ack'] }}</label>
                </div>
            </div>
            <p data-error role="alert" hidden></p>
        </div>
        <footer>
            <button type="button" class="flt-btn" data-dismiss>{{ $text['dialogs']['cancel'] }}</button>
            <button type="button" class="flt-btn" data-return hidden>{{ $text['operations']['back'] }}</button>
            <button type="button" class="flt-btn flt-primary" data-review-button>{{ $text['operations']['preview'] }}</button>
            <button type="button" class="flt-btn flt-primary" data-commit hidden></button>
        </footer>
    </dialog>
@endforeach
<dialog class="flt-dialog store-v2-dialog v2-op v2-assignment" data-owner-timeline aria-labelledby="title-timeline">
    <header>
        <h3 id="title-timeline"></h3>
        <button class="flt-icon-close" type="button" data-dismiss aria-label="{{ $text['dialogs']['close'] }}">×</button>
    </header>
    <div class="flt-dialog-content">
        <p class="v2-notice">{{ $a['until'] }}</p>
        <div data-history-body></div>
    </div>
    <footer><button type="button" class="flt-btn" data-dismiss>{{ $text['dialogs']['close'] }}</button></footer>
</dialog>

<dialog class="flt-dialog store-v2-dialog v2-op" data-owner-time aria-labelledby="title-owner-time">
    <header>
        <h3 id="title-owner-time"></h3>
        <button type="button" class="flt-icon-close" data-dismiss aria-label="{{ $text['dialogs']['close'] }}">×</button>
    </header>
    <div class="flt-dialog-content">
        <p class="v2-notice">{{ $a['demoTime'] }}</p>
        <div class="owner-time-fields">
            <div>{{ $a['owner'] }}<strong data-time-owner></strong></div>
            <div>{{ $a['oldTime'] }}<strong data-original-time></strong></div>
            <label>{{ $a['newTime'] }}<input type="datetime-local" required step="60" aria-describedby="owner-time-message"></label>
        </div>
        <p id="owner-time-message" role="status"></p>
        <div data-time-preview hidden>
            <p class="cfg-warn" data-owner-change hidden></p>
            <h4>{{ $a['affectedIntervals'] }}</h4>
            <div class="v2-grid" data-time-impact></div>
            <h4>{{ $a['compare'] }}</h4>
            <div class="v2-grid" data-time-comparison></div>
        </div>
    </div>
    <footer>
        <label><input type="checkbox" disabled> {{ $a['acknowledge'] }}</label>
        <button type="button" class="flt-btn" data-dismiss>{{ $text['dialogs']['cancel'] }}</button>
        <button type="button" class="flt-btn flt-primary" data-save-time disabled>{{ $a['confirmTime'] }}</button>
    </footer>
</dialog>
