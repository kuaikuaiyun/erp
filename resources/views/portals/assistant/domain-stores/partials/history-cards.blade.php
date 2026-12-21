@php
    $r = __('assistant.review');
    $op = __('assistant.operations');
    $owners = ($ownerHistories ?? collect())->values();
    $events = ['updated' => $r['update'], 'created' => $r['created'], 'imported' => $r['imported']];
    $reserve = __('assistant.domain_stores.form.owner_reserve');
    $display = [\App\Portals\Assistant\StoreBatchReview::class, 'display'];
    $label = [\App\Portals\Assistant\StoreBatchReview::class, 'label'];
@endphp
<div class="sr-logs">
    @if ($owners->isNotEmpty())
        <h5>{{ $r['owner_log'] }}</h5>
        <div class="sr-scroll">
            <table class="sr-table">
                <thead><tr>
                    @foreach (['event','before','after','effective','actor'] as $key)
                        <th>{{ $r[$key] }}</th>
                    @endforeach
                </tr></thead>
                <tbody>
                @foreach ($owners as $index => $entry)
                    @php
                        $previous = $owners->get($index + 1);
                        $event = match ($entry->event) {
                            'baseline' => 'initial', 'cleared' => 'cleared', 'assigned' => 'assigned', default => 'transferred'
                        };
                        $continuous = $previous && $previous->effective_to?->equalTo($entry->effective_from);
                    @endphp
                    <tr @class(['sr-active' => !$entry->effective_to && $entry->effective_from?->isPast()])>
                        <td>{{ $r[$event] }}</td>
                        <td class="sr-before">{{ $continuous ? ($previous->owner_name_snapshot ?: $reserve) : '—' }}</td>
                        <td class="sr-after">{{ $entry->owner_name_snapshot ?: $reserve }}</td>
                        <td>{{ $entry->effective_from?->timezone('Asia/Shanghai')->format('Y-m-d H:i:s') }}</td>
                        <td>{{ $entry->actor_name_snapshot ?: $r['system'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <h5>{{ $r['title'] }}</h5>
    <div class="sr-filters">
        <select class="form-control input-sm" aria-label="{{ $r['op'] }}">
            <option value="">{{ $r['all'] }}</option>
            @foreach ($events as $key => $name)
                <option value="{{ $key }}">{{ $name }}</option>
            @endforeach
        </select>
        @foreach (['filter','actor'] as $key)
            <input type="search" class="form-control input-sm" placeholder="{{ $r[$key] }}" aria-label="{{ $r[$key] }}">
        @endforeach
        <button type="button" class="btn btn-default btn-sm" data-expand-logs="1">{{ $r['expand'] }}</button>
        <button type="button" class="btn btn-default btn-sm" data-expand-logs="0">{{ $r['collapse'] }}</button>
    </div>
    @foreach ($logs as $log)
        @php
            $changes = collect($log->changes ?? [])->except(['owner_department']);
            $names = $changes->keys()->map(fn ($key) => $label($key))->join(' · ');
            $actor = $log->actor_name_snapshot ?: __('assistant.domain_stores.common.unknown_operator');
            $event = isset($events[$log->event]) ? $log->event : 'updated';
            $created = $event === 'created';
        @endphp
        <article data-log-type="{{ $event }}" data-fields="{{ $names }}" data-actor="{{ $actor }}">
            <details @if ($loop->index < 3) open @endif>
                <summary>
                    <strong>{{ $actor }}</strong>
                    <span class="sr-tag">{{ $events[$event] }}</span>
                    <time>{{ $r['time'] }} · {{ $log->created_at?->timezone('Asia/Shanghai')->format('Y-m-d H:i:s') }}</time>
                    <span class="sr-count">{{ $r['changed'] }} ({{ $changes->count() }})</span>
                    <small>{{ $names }}</small>
                </summary>
                @if ($changes->isNotEmpty())
                    <table class="sr-table">
                        <thead><tr>
                            <th>{{ $op['field'] }}</th>
                            @unless($created)<th>{{ $op['prior'] }}</th>@endunless
                            <th>{{ $created ? $r['details'] : $op['after'] }}</th>
                        </tr></thead>
                        <tbody>
                        @foreach ($changes as $key => $change)
                            <tr>
                                <td>{{ $label($key) }}</td>
                                @unless($created)<td class="sr-before">{{ $display($key, $change['before'] ?? null) }}</td>@endunless
                                <td class="sr-after">{{ $display($key, $change['after'] ?? null) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @else
                    <p>{{ __('assistant.domain_stores.history.no_field_changes') }}</p>
                @endif
            </details>
        </article>
    @endforeach
    <p class="sr-empty text-muted" @if(count($logs)) hidden @endif>{{ $r['empty'] }}</p>
</div>
