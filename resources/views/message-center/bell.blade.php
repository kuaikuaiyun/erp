@if ($messageUser instanceof \App\Models\AdminUser && (int) $messageUser->status === \App\Models\AdminUser::STATUS_ACTIVE)
    <link rel="stylesheet" href="/css/frontend-list-template.css?v=20261125-1">
    <link rel="stylesheet" href="/css/message-center.css?v=6">
    <li class="erp-message-bell" data-message-center
        data-feed="{{ route('message-center.feed', [], false) }}" data-center="{{ route('message-center.index', [], false) }}"
        data-recipients="{{ route('message-center.recipients', [], false) }}" data-send="{{ route('message-center.store', [], false) }}"
        data-csrf="{{ csrf_token() }}">
        <a href="{{ route('message-center.index', [], false) }}" data-mc-toggle aria-expanded="false" aria-controls="erp-message-panel" aria-label="{{ __('message_center.open', [], 'zh-CN') }}">
            <i class="fa fa-bell-o" aria-hidden="true"></i><span data-mc-badge class="erp-message-badge" hidden></span>
        </a>
        <section id="erp-message-panel" class="erp-message-panel" hidden aria-label="{{ __('message_center.open', [], 'zh-CN') }}">
            <header><strong>{{ __('message_center.open', [], 'zh-CN') }}</strong><button type="button" class="erp-message-button" data-mc-compose hidden>{{ __('message_center.new', [], 'zh-CN') }}</button></header>
            <nav aria-label="{{ __('message_center.status', [], 'zh-CN') }}">
                @foreach (['unread', 'read', 'pending', 'processed'] as $messageTab)
                    <button type="button" data-mc-tab="{{ $messageTab }}" aria-pressed="{{ $messageTab === 'unread' ? 'true' : 'false' }}">{{ __('message_center.tabs.'.$messageTab, [], 'zh-CN') }}</button>
                @endforeach
            </nav>
            <div class="erp-message-items" data-mc-items aria-live="polite">{{ __('message_center.loading', [], 'zh-CN') }}</div>
            <footer><a data-mc-all href="{{ route('message-center.index', ['tab' => 'unread'], false) }}">{{ __('message_center.view_all', [], 'zh-CN') }}</a></footer>
        </section>
        <dialog class="erp-message-dialog erp-message-history" data-mc-history aria-labelledby="erp-message-history-title">
            <header><h2 id="erp-message-history-title">{{ __('message_center.title', [], 'zh-CN') }}</h2><button class="erp-message-icon" type="button" data-mc-history-close aria-label="{{ __('message_center.close', [], 'zh-CN') }}">×</button></header>
            <div data-mc-history-body aria-busy="false"></div>
        </dialog>
        <dialog class="erp-message-dialog erp-message-editor" data-mc-editor aria-labelledby="erp-message-editor-title">
            <form data-loading="off" enctype="multipart/form-data">
                <header><h2 id="erp-message-editor-title">{{ __('message_center.new', [], 'zh-CN') }}</h2><button class="erp-message-icon" type="button" data-mc-cancel aria-label="{{ __('message_center.close', [], 'zh-CN') }}">×</button></header>
                <div class="erp-message-dialog-body erp-message-editor-grid">
                    <div class="erp-message-compose-fields">
                        <label>{{ __('message_center.subject', [], 'zh-CN') }}<input name="title" required maxlength="150" autofocus></label>
                        <label>{{ __('message_center.content', [], 'zh-CN') }}<textarea name="content" maxlength="10000" rows="5"></textarea></label>
                        <div class="erp-message-upload">
                            <span class="erp-message-field-title">{{ __('message_center.images', [], 'zh-CN') }}</span>
                            <input type="file" accept="image/jpeg,image/png,image/webp" multiple data-mc-files hidden>
                            <button class="erp-message-drop" type="button" data-mc-image-pick aria-describedby="mc-image-hint">
                                <i class="fa fa-picture-o" aria-hidden="true"></i><span>{{ __('message_center.image_pick', [], 'zh-CN') }}</span>
                            </button>
                            <small id="mc-image-hint">{{ __('message_center.image_hint', [], 'zh-CN') }}</small>
                            <p data-mc-image-error role="alert" hidden></p>
                            <ul class="erp-message-attachment-list" data-mc-picked-images></ul>
                        </div>
                        <fieldset class="erp-message-delivery">
                            <legend>{{ __('message_center.delivery', [], 'zh-CN') }}</legend>
                            <label>
                                <input type="radio" name="popup" value="0" checked>
                                <span class="erp-message-delivery-copy">{{ __('message_center.bell', [], 'zh-CN') }}</span>
                            </label>
                            <label>
                                <input type="radio" name="popup" value="1">
                                <span class="erp-message-delivery-copy">{{ __('message_center.popup', [], 'zh-CN') }}</span>
                            </label>
                        </fieldset>
                    </div>
                    <div class="erp-message-recipient-picker">
                        <label>{{ __('message_center.recipients', [], 'zh-CN') }}<input type="search" data-mc-search placeholder="{{ __('message_center.search_people', [], 'zh-CN') }}"></label>
                        <div class="erp-message-people" data-mc-people></div>
                        <p data-mc-selected aria-live="polite"></p>
                        <ul class="erp-message-recipient-chips" data-mc-chips></ul>
                    </div>
                    <p class="erp-message-send-error" data-mc-error role="alert" hidden></p>
                </div>
                <footer><button type="button" class="erp-message-button" data-mc-cancel>{{ __('message_center.close', [], 'zh-CN') }}</button><button type="submit" class="erp-message-button erp-message-primary" disabled><i class="fa fa-spinner fa-spin" data-mc-send-spinner hidden aria-hidden="true"></i> <span data-mc-send-label>{{ __('message_center.send', [], 'zh-CN') }}</span></button></footer>
            </form>
        </dialog>
        <dialog class="erp-message-dialog" data-mc-popup aria-labelledby="erp-message-popup-title">
            <header><h2 id="erp-message-popup-title" data-mc-title></h2><button class="erp-message-icon" type="button" data-mc-dismiss aria-label="{{ __('message_center.close', [], 'zh-CN') }}">×</button></header>
            <div class="erp-message-dialog-body">
                <p class="erp-message-meta" data-mc-meta></p><div class="erp-message-body" data-mc-content></div>
                <div class="erp-message-attachment-list" data-mc-popup-images></div>
                <p data-mc-popup-error role="alert" hidden></p>
            </div>
            <footer>
                <button type="button" class="erp-message-button" data-mc-prev>{{ __('frontend_list_template.previous', [], 'zh-CN') }}</button>
                <span data-mc-position aria-live="polite"></span>
                <button type="button" class="erp-message-button" data-mc-next>{{ __('frontend_list_template.next', [], 'zh-CN') }}</button>
                <button type="button" class="erp-message-button erp-message-primary" data-mc-ack>{{ __('message_center.acknowledge', [], 'zh-CN') }}</button>
            </footer>
        </dialog>
        <dialog class="erp-message-dialog erp-message-image-dialog" data-mc-image-dialog aria-labelledby="erp-message-image-title">
            <header><h2 id="erp-message-image-title">{{ __('message_center.image_preview', [], 'zh-CN') }}</h2><button class="erp-message-icon" type="button" data-mc-image-close aria-label="{{ __('message_center.close', [], 'zh-CN') }}">×</button></header>
            <div class="erp-message-image-stage"><img data-mc-full-image alt=""><p data-mc-image-load-error role="alert" hidden>{{ __('message_center.image_load_failed', [], 'zh-CN') }}</p></div>
        </dialog>
        <div class="erp-message-toast" data-mc-feedback role="status" hidden></div>
        <script type="application/json" data-mc-text>{!! json_encode(__('message_center', [], 'zh-CN'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
        <script src="/js/message-center.js?v=5" defer></script>
    </li>
@endif
