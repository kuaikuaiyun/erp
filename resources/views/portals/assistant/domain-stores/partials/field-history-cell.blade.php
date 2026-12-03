<td>
    <span class="assistant-owner-history-value">
        <span class="assistant-field-value assistant-truncate-value">{{ $value ?: $t('common.empty') }}</span>
        @if ($change = $latestFieldChanges[$store->id][$field] ?? null)
            @php
                $label = $t('fields.'.$field);
                $changeLabel = $t('history.transition', [
                    'before' => \App\Models\AssistantDomainStore::displayHistoryValue($field, $change['before'] ?? null),
                    'after' => \App\Models\AssistantDomainStore::displayHistoryValue($field, $change['after'] ?? null),
                ]);
            @endphp
            <button type="button" class="btn btn-link btn-xs assistant-history-trigger assistant-owner-history-trigger"
                data-toggle="modal" data-target="#assistant-history-modal"
                data-history-url="{{ route('assistant.domain-stores.history', ['domainStore' => $store, 'scope' => $field]) }}"
                data-history-title="{{ $t('history.field_modal_title', ['field' => $label, 'name' => $store->shop_name]) }}"
                title="{{ $changeLabel }}" aria-label="{{ $t('history.field_title', ['field' => $label]) }}">
                <i class="fa fa-history" aria-hidden="true"></i>
            </button>
        @endif
    </span>
</td>
