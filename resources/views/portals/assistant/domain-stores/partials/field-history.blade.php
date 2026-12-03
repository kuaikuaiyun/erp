@php
    $t = static fn (string $key, array $replace = []): string => __('assistant.domain_stores.'.$key, $replace);
@endphp

@forelse ($logs as $log)
    @php($change = $log->changes[$field])
    <article class="assistant-history-card">
        <header class="assistant-history-card-header">
            <div>
                <strong>{{ $log->actor_name_snapshot ?: $t('common.unknown_operator') }}</strong>
                <time class="text-muted" datetime="{{ $log->created_at?->toIso8601String() }}">{{ $log->created_at?->timezone('Asia/Shanghai')->format('Y-m-d H:i:s') }}</time>
            </div>
        </header>
        <div class="assistant-history-change-list">
            <div class="assistant-history-change">
                <span class="assistant-history-change-before">{{ \App\Models\AssistantDomainStore::displayHistoryValue($field, $change['before'] ?? null) }}</span>
                <i class="fa fa-long-arrow-right" aria-hidden="true"></i>
                <span class="assistant-history-change-after">{{ \App\Models\AssistantDomainStore::displayHistoryValue($field, $change['after'] ?? null) }}</span>
            </div>
        </div>
    </article>
@empty
    <p class="text-muted assistant-history-empty">{{ $t('history.field_empty', ['field' => $t('fields.'.$field)]) }}</p>
@endforelse
