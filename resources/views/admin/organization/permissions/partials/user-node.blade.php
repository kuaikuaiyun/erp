@php
    $permissionId = $page['permission_id'];
    $effect = $overrides->get($permissionId)?->effect ?? '';
    $inherited = isset($departmentPermissionSet[$permissionId]);
    $location = implode(' / ', [$page['system'], ...$page['groups']]);
@endphp
<tr data-permission-row data-system="{{ $page['system_id'] }}" data-search="{{ implode(' ', [$page['system'], ...$page['groups'], $page['title']]) }}">
    <th scope="row">{{ $page['title'] }}</th>
    <td>{{ $location }}</td>
    <td>
        <span class="member-permissions-status{{ $inherited ? ' is-allowed' : '' }}">
            {{ __($inherited ? 'organization.member_page_permissions.allowed' : 'organization.member_page_permissions.not_allowed') }}
        </span>
    </td>
    <td>
        <select class="form-control input-sm" name="permissions[{{ $permissionId }}]" data-member-effect
                aria-label="{{ __('organization.member_page_permissions.permission_for', ['location' => $location, 'page' => $page['title']]) }}">
            <option value="" @selected($effect === '')>{{ __('organization.member_page_permissions.inherit') }}</option>
            <option value="allow" @selected($effect === 'allow')>{{ __('organization.member_page_permissions.allow') }}</option>
            <option value="deny" @selected($effect === 'deny')>{{ __('organization.member_page_permissions.deny') }}</option>
        </select>
    </td>
</tr>
