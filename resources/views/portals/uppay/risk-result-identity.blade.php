@php($ownerNames = ($row->owner_names ?? '') ?: $row->owner)
<strong>{{ $row->domain }}</strong><small>{{ $row->project }}</small>
@if($row->dimension !== 'domain' && !empty($row->domain_names))<small>域名 · {{ $row->domain_names }}</small>@endif
@if($row->dimension !== 'owner' && $ownerNames)<small>运营 · {{ $ownerNames }}</small>@endif
@if($row->dimension !== 'department' && $row->team_name)<small>团队 · {{ $row->team_name }}</small>@endif
@if($row->dimension !== 'region' && $row->region_label)<small>地区 · {{ $row->region_label }}</small>@endif
