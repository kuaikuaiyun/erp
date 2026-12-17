@php
    $op = $text['operations'];
    $old = __('assistant.domain_stores');
    $opLabels = $text['fields'] + $old['fields'];
    $groups = [
        'shop_domain' => ['shop_login_url','email','email_bound','domain_expires_at','domain_check_status'],
        'team_usage' => ['project','user_name'],
        'system_payment' => ['site_builder','erp','credit_card','wallet','paypal','other_payment','payment_card'],
        'status_expiry' => ['shop_status','plan_expires_at','remark'],
    ];
    $opData = ['copy'=>$op, 'labels'=>array_intersect_key($opLabels, array_flip(array_merge(...array_values($groups)))),
        'options'=>$options, 'tones'=>$tones];
@endphp
<dialog class="flt-dialog store-v2-dialog v2-op" data-batch data-config='@json($opData)' aria-labelledby="batch-title">
    <header><h3 id="batch-title">{{ $op['batch'] }}</h3>
        <button type="button" class="flt-icon-close" data-close aria-label="{{ $text['dialogs']['close'] }}">×</button>
    </header>
    <div class="flt-dialog-content">
        <p class="v2-notice">{{ $op['batch_note'] }}</p>
        <details class="v2-names"><summary></summary><p></p></details>
        <p data-limit hidden role="alert">{{ $op['limit'] }}</p>
        <div data-edit>
            <h4>{{ $op['fields'] }}</h4>
            @foreach ($groups as $section => $keys)
                <div class="v2-group">
                    <strong>{{ $old['sections'][$section] }}</strong>
                    <div class="v2-checks">
                        @foreach ($keys as $key)
                            <label><input type="checkbox" value="{{ $key }}" data-field><span>{{ $opLabels[$key] }}</span></label>
                        @endforeach
                    </div>
                </div>
            @endforeach
            <section class="v2-section" data-values hidden>
                <h4>{{ $op['values'] }}</h4>
                <div class="v2-fields"></div>
            </section>
            <p data-warning hidden role="alert"></p>
        </div>
        <div data-compare hidden>
            <p class="v2-summary"></p>
            <div class="v2-grid"></div>
            <details class="v2-same"><summary>{{ $op['same'] }}</summary><p></p></details>
        </div>
    </div>
    <footer>
        <button type="button" class="flt-btn" data-close>{{ $text['dialogs']['cancel'] }}</button>
        <button type="button" class="flt-btn" data-back hidden>{{ $op['back'] }}</button>
        <button type="button" class="flt-btn flt-primary" data-preview disabled>{{ $op['preview'] }}</button>
        <button type="button" class="flt-btn flt-primary" data-apply hidden></button>
    </footer>
</dialog>
<dialog class="flt-dialog store-v2-dialog v2-op" data-domain-check aria-labelledby="check-title">
    <header><h3 id="check-title">{{ $op['check'] }}</h3>
        <button type="button" class="flt-icon-close" data-close aria-label="{{ $text['dialogs']['close'] }}">×</button>
    </header>
    <div class="flt-dialog-content">
        <p class="v2-notice">{{ $op['notice'] }}</p>
        <div data-setup>
            <h4>{{ $op['scope'] }}</h4>
            @foreach (['selected','filtered'] as $scope)
                <label class="v2-line"><input type="radio" name="check-scope" value="{{ $scope }}">{{ $text['dialogs'][$scope] }}<strong></strong></label>
            @endforeach
            <h4>{{ $op['rules'] }}</h4>
            <div class="v2-rules">
                @foreach (['skip_stopped','skip_abandoned','only_new','recent'] as $rule)
                    <label><input type="checkbox" data-rule="{{ $rule }}" @checked($loop->index < 2)>{{ $op[$rule] }}</label>
                @endforeach
            </div>
            <p class="v2-summary" data-estimate></p>
        </div>
        <div data-report hidden>
            <p class="v2-summary" data-progress role="status"></p>
            <progress></progress>
            <p data-current></p>
            <div data-counts></div>
            <div class="v2-checks" data-result-filters>
                @foreach (['all','abnormal','review','failed','changed'] as $filter)
                    <label><input type="radio" name="result-filter" value="{{ $filter }}" @checked($loop->first)><span>{{ $options['domain_check_status'][$filter] ?? $op[$filter] }}</span></label>
                @endforeach
            </div>
            <div class="v2-grid"></div>
            <small>{{ $op['retry_hint'] }}</small>
            <p class="v2-notice" data-download-restricted hidden>{{ $text['settings']['checkDownload'] }}</p>
        </div>
    </div>
    <footer>
        <button type="button" class="flt-btn" data-cancel-check data-close>{{ $text['dialogs']['cancel'] }}</button>
        @foreach (['start','stop','retry','download','finish'] as $step)
            <button type="button" class="flt-btn @if(in_array($step,['start','finish'])) flt-primary @endif" data-step="{{ $step }}" hidden>{{ $op[$step] }}</button>
        @endforeach
    </footer>
</dialog>
