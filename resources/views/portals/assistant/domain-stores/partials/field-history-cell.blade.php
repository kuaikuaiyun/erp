@php
    $change = $latestFieldChanges[$store->id][$field] ?? null;
    $previousRawValue = $change['before'] ?? null;
    $showPreview = ($showPreviousValue ?? true) && filled($previousRawValue);
    if ($change) {
        $label = $t('fields.'.$field);
        $previousValue = \App\Models\AssistantDomainStore::displayHistoryValue($field, $previousRawValue);
        $changeLabel = $t('history.transition', [
            'before' => $previousValue,
            'after' => \App\Models\AssistantDomainStore::displayHistoryValue($field, $change['after'] ?? null),
        ]);
    }
@endphp
<td>
    <span @class(['assistant-field-history-preview' => $showPreview])>
        <span class="assistant-owner-history-value">
            <span class="assistant-field-value assistant-truncate-value">{{ $value ?: $t('common.empty') }}</span>
            @if ($change)
                <button type="button" class="btn btn-link btn-xs assistant-history-trigger assistant-owner-history-trigger"
                    data-toggle="modal" data-target="#assistant-history-modal"
                    data-history-url="{{ route('assistant.domain-stores.history', ['domainStore' => $store, 'scope' => $field]) }}"
                    data-history-title="{{ $t('history.field_modal_title', ['field' => $label, 'name' => $store->shop_name]) }}"
                    title="{{ $changeLabel }}" aria-label="{{ $t('history.field_title', ['field' => $label]) }}">
                    <i class="fa fa-history" aria-hidden="true"></i>
                </button>
            @endif
        </span>
        @if ($showPreview)
            <i class="fa fa-long-arrow-up assistant-field-history-arrow text-muted" aria-hidden="true"></i>
            <span class="assistant-field-history-previous text-muted" title="{{ $previousValue }}">{{ $previousValue }}</span>
        @endif
    </span>
</td>
