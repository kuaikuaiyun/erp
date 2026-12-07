@if (config('work_orders.enabled') && $workOrderUser instanceof \App\Models\AdminUser && (int) $workOrderUser->status === \App\Models\AdminUser::STATUS_ACTIVE)
    @php
        $workOrderTitle = __('work_orders.'.($workOrderUser->isAdministrator() ? 'all_title' : 'title'));
        $workOrderSearch = __('work_orders.'.($workOrderUser->isAdministrator() ? 'search_all' : 'search'));
    @endphp
    <link rel="stylesheet" href="/css/erp-work-orders.css?v=3">
    <dialog id="erp-work-orders-dialog" class="erp-wo-dialog" aria-labelledby="erp-wo-title"
        data-work-orders-base="{{ route('work-orders.index', [], false) }}">
        <div hidden data-wo-text>{{ json_encode(__('work_orders'), JSON_UNESCAPED_UNICODE) }}</div>
        <header class="erp-wo-header">
            <h2 id="erp-wo-title"><i class="fa fa-wrench" aria-hidden="true"></i> {{ $workOrderTitle }}</h2>
            <div class="erp-wo-header-actions">
                <button type="button" class="erp-wo-icon" data-wo-refresh aria-label="{{ __('work_orders.refresh') }}" title="{{ __('work_orders.refresh') }}">
                    <i class="fa fa-refresh" aria-hidden="true"></i>
                </button>
                <button type="button" class="erp-wo-icon" data-wo-close aria-label="{{ __('work_orders.close') }}" title="{{ __('work_orders.close') }}">
                    <i class="fa fa-times" aria-hidden="true"></i>
                </button>
            </div>
        </header>
        <div class="erp-wo-notice" data-wo-notice role="status" hidden></div>
        <div class="erp-wo-body">
            <section class="erp-wo-detail" data-wo-detail aria-label="{{ __('work_orders.timeline') }}">
                <p class="erp-wo-empty">{{ __('work_orders.start') }}</p>
            </section>
            <aside class="erp-wo-list" aria-label="{{ $workOrderTitle }}">
                <div class="erp-wo-list-header">
                    <form data-wo-search data-loading="off">
                        <input type="search" name="keyword" maxlength="100" aria-label="{{ $workOrderSearch }}" placeholder="{{ $workOrderSearch }}">
                        <button type="submit" class="erp-wo-icon" aria-label="{{ $workOrderSearch }}"><i class="fa fa-search" aria-hidden="true"></i></button>
                    </form>
                    <button type="button" class="erp-wo-button erp-wo-primary" data-wo-create><i class="fa fa-plus" aria-hidden="true"></i> {{ __('work_orders.new') }}</button>
                </div>
                <div data-wo-list class="erp-wo-list-items" aria-live="polite"></div>
                <nav class="erp-wo-pagination" aria-label="{{ $workOrderTitle }}">
                    <button type="button" class="erp-wo-button" data-wo-prev disabled>{{ __('work_orders.previous') }}</button>
                    <span data-wo-page></span>
                    <button type="button" class="erp-wo-button" data-wo-next disabled>{{ __('work_orders.next') }}</button>
                </nav>
            </aside>
        </div>
        <template data-wo-create-form>
            <form class="erp-wo-form" data-loading="off">
                <h3>{{ __('work_orders.new') }}</h3>
                <label>{{ __('work_orders.fields.title') }}<input name="title" required maxlength="160"></label>
                <div class="erp-wo-classification-fields">
                    <label>{{ __('work_orders.fields.priority') }}
                        <select name="priority" required>
                            @foreach (__('work_orders.priorities') as $value => $label)
                                <option value="{{ $value }}" @selected($value === 'low')>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>{{ __('work_orders.fields.ticket_type') }}
                        <select name="ticket_type" required>
                            <option value="">{{ __('work_orders.choose_ticket_type') }}</option>
                            @foreach (__('work_orders.ticket_types') as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <label>{{ __('work_orders.fields.description') }}<textarea name="description" required rows="6" maxlength="8000"></textarea></label>
                <label>{{ __('work_orders.fields.attachments') }}<input type="file" name="attachments[]" multiple accept="image/png,image/jpeg,image/webp">
                    <small>{{ __('work_orders.attachments_hint') }}</small>
                </label>
                <div class="erp-wo-form-actions">
                    <button type="button" class="erp-wo-button" data-wo-cancel>{{ __('work_orders.cancel') }}</button>
                    <button type="submit" class="erp-wo-button erp-wo-primary">{{ __('work_orders.create_submit') }}</button>
                </div>
            </form>
        </template>
        <template data-wo-review-form>
            <form class="erp-wo-form erp-wo-review" data-loading="off">
                <h3 data-wo-review-title></h3>
                <p>{{ __('work_orders.review_hint') }}</p>
                <div data-wo-return-fields>
                    <label>{{ __('work_orders.fields.reason_type') }}
                        <select name="reason_type">
                            <option value="rework">{{ __('work_orders.reason_types.rework') }}</option>
                            <option value="scopeChange">{{ __('work_orders.reason_types.scopeChange') }}</option>
                        </select>
                    </label>
                    <label>{{ __('work_orders.fields.reason') }}<textarea name="reason" rows="4" maxlength="8000"></textarea></label>
                </div>
                <label>{{ __('work_orders.fields.attachments') }}<input type="file" name="attachments[]" multiple accept="image/png,image/jpeg,image/webp">
                    <small>{{ __('work_orders.attachments_hint') }}</small>
                </label>
                <div class="erp-wo-form-actions">
                    <button type="button" class="erp-wo-button" data-wo-cancel>{{ __('work_orders.cancel') }}</button>
                    <button type="submit" class="erp-wo-button erp-wo-primary" data-wo-review-submit></button>
                </div>
            </form>
        </template>
    </dialog>
    <script defer src="/js/erp-work-orders.js?v=4"></script>
@endif
