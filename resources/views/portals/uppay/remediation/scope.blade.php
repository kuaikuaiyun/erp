@php
    $links = collect(json_decode($case->scope_links, true, flags: JSON_THROW_ON_ERROR));
    $scopeLabels = $links->map(fn ($link) => implode(' / ', array_filter([$link['region'], $link['team']])))->filter()->unique()->implode('、');
@endphp
@if($scopeLabels !== '')<small>{{ $scopeLabels }}</small>@endif
