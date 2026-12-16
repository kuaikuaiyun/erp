@php
    $owner = $store->ownerUser;
    $ownerName = trim((string) $owner?->name);
    $placeholders = ['离职', '已离职'];
    $pendingAssignment = in_array($ownerName, $placeholders, true);
@endphp
@if ($pendingAssignment || !$owner)
    @php
        $previousName = collect([$store->ownerHistories->first()?->owner_name_snapshot, $store->user_name])
            ->map(fn ($name) => trim((string) $name))
            ->first(fn ($name) => $name !== '' && !in_array($name, $placeholders, true));
    @endphp
    @if ($pendingAssignment)
        <span class="label label-warning">待重新分配</span>
    @else
        —
    @endif
    @if ($previousName)
        <small class="text-muted">原记录：{{ $previousName }}</small>
    @endif
@else
    {{ $ownerName ?: ($owner->username ?: '—') }}
    @if ($owner->employment_status === 'resigned')
        <span class="label label-default">已离职</span>
    @endif
@endif
