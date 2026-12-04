@php
    $actions = \App\Portals\Assistant\AssistantDomainStorePermissions::ACTIONS;
@endphp
<div class="modal fade" id="assistant-department-permissions-modal" tabindex="-1" role="dialog" aria-labelledby="assistant-department-permissions-title">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ $t('common.close') }}"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="assistant-department-permissions-title">{{ $t('operation_permissions.title') }}</h4>
            </div>
            <div class="modal-body">
                <div class="department-permissions-help" id="assistant-department-permissions-help">
                    <i class="fa fa-info-circle" aria-hidden="true"></i>
                    <div>
                        <p>{{ $t('operation_permissions.edit_hint') }}</p>
                        <p>{{ $t('operation_permissions.owner_hint') }}</p>
                    </div>
                </div>
                <div class="department-permissions-scroll" role="region" tabindex="0" aria-labelledby="assistant-department-permissions-title" aria-describedby="assistant-department-permissions-help">
                    <table class="table department-permissions-table">
                        <thead><tr>
                            <th scope="col">{{ $t('filters.department') }}</th>
                            @foreach ($actions as $action)
                                <th scope="col">{{ $t('operation_permissions.'.$action) }}</th>
                            @endforeach
                            <th scope="col">{{ $t('fields.action') }}</th>
                        </tr></thead>
                        <tbody>
                            @forelse ($assistantChildDepartments as $department)
                                @php
                                    $formId = 'assistant-department-permissions-'.$department->getKey();
                                    $permissionValues = $departmentOperationPermissions[$department->getKey()] ?? [];
                                    $editAllowed = $permissionValues['edit'] ?? true;
                                @endphp
                                <tr data-department-permissions-row>
                                    <th scope="row">{{ $department->name }}</th>
                                    @foreach ($actions as $action)
                                        @php
                                            $allowed = $permissionValues[$action] ?? true;
                                            $isOwner = $action === 'assign_owner';
                                            $linked = $isOwner && $editAllowed;
                                            $hintId = $formId.'-owner-hint';
                                        @endphp
                                        <td>
                                            <input type="hidden" name="permissions[{{ $action }}]" value="0" form="{{ $formId }}">
                                            <label class="department-permissions-toggle">
                                                <input type="checkbox" role="switch" name="permissions[{{ $action }}]" value="1" form="{{ $formId }}"
                                                    data-permission-action="{{ $action }}"
                                                    aria-label="{{ $department->name }} · {{ $t('operation_permissions.'.$action) }}"
                                                    @if ($isOwner) aria-describedby="{{ $hintId }}" @endif
                                                    @checked($allowed || $linked) @disabled($linked)>
                                                <span class="department-permissions-track" aria-hidden="true"></span>
                                                <span class="department-permissions-on" aria-hidden="true">{{ $t('operation_permissions.allowed') }}</span>
                                                <span class="department-permissions-off" aria-hidden="true">{{ $t('operation_permissions.disabled') }}</span>
                                            </label>
                                            @if ($isOwner)
                                                <span class="department-permissions-linked" data-owner-linked id="{{ $hintId }}" @if (!$linked) hidden @endif>
                                                    <i class="fa fa-lock" aria-hidden="true"></i> {{ $t('operation_permissions.owner_linked') }}
                                                </span>
                                            @endif
                                        </td>
                                    @endforeach
                                    <td>
                                        <form id="{{ $formId }}" method="post" action="{{ route('assistant.domain-stores.department-permissions.update', $department->getKey()) }}" data-loading="button">
                                            @csrf
                                            @method('PUT')
                                            <button type="submit" class="btn btn-primary btn-sm">{{ $t('operation_permissions.save') }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="{{ count($actions) + 2 }}" class="text-muted">{{ $t('form.no_child_departments') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.querySelectorAll('[data-department-permissions-row]').forEach(function (row) {
    const edit = row.querySelector('[data-permission-action="edit"]');
    const owner = row.querySelector('[data-permission-action="assign_owner"]');
    const hint = row.querySelector('[data-owner-linked]');

    edit.addEventListener('change', function () {
        if (edit.checked) {
            owner.checked = true;
        }
        owner.disabled = edit.checked;
        hint.hidden = !edit.checked;
    });
});
</script>
@endpush
