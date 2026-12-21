@forelse (($ownerHistories ?? collect()) as $ownerHistory)
    <article class="assistant-history-card">
        <header class="assistant-history-card-header">
            <div>
                <strong>{{ __('assistant.review.'.match ($ownerHistory->event) { 'baseline' => 'initial', 'cleared' => 'cleared', 'assigned' => 'assigned', default => 'transferred' }) }}</strong>
                <span class="text-muted">{{ $ownerHistory->effective_from?->timezone('Asia/Shanghai')->format('Y-m-d H:i:s') }}</span>
            </div>
        </header>
        <div class="assistant-history-change-list">
            <div class="assistant-history-change">
                <span class="assistant-history-change-name">{{ __('assistant.domain_stores.fields.owner_user') }}{{ __('assistant.domain_stores.list_headers.separator') }}</span>
                <span class="assistant-history-change-after">{{ $ownerHistory->owner_name_snapshot ?: __('assistant.domain_stores.form.owner_reserve') }}</span>
            </div>
            <div class="assistant-history-change">
                <span class="assistant-history-change-name">{{ __('assistant.review.actor') }}{{ __('assistant.domain_stores.list_headers.separator') }}</span>
                <span class="assistant-history-change-after">{{ $ownerHistory->actor_name_snapshot ?: __('assistant.review.system') }}</span>
            </div>
        </div>
    </article>
@empty
    <p class="text-muted assistant-history-empty">{{ __('assistant.domain_stores.operation_permissions.empty_owner_history') }}</p>
@endforelse
