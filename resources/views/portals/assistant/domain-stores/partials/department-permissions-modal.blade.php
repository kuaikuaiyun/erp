@php($actions = \App\Portals\Assistant\AssistantDomainStorePermissions::ACTIONS)
<div class="modal fade" id="assistant-department-permissions-modal" tabindex="-1" role="dialog" aria-labelledby="assistant-department-permissions-title">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ $t('common.close') }}"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="assistant-department-permissions-title">{{ $t('operation_permissions.title') }}</h4>
            </div>
            <div class="modal-body">
                <p class="text-muted">{{ $t('operation_permissions.edit_hint') }}</p>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover">
                        <thead><tr>
                            <th scope="col">{{ $t('filters.department') }}</th>
                            @foreach ($actions as $action)
                                <th scope="col">{{ $t('operation_permissions.'.$action) }}</th>
                            @endforeach
                            <th scope="col">{{ $t('fields.action') }}</th>
                        </tr></thead>
                        <tbody>
                            @forelse ($assistantChildDepartments as $department)
                                @php($formId = 'assistant-department-permissions-'.$department->getKey())
                                <tr>
                                    <th scope="row">{{ $department->name }}</th>
                                    @foreach ($actions as $action)
                                        @php($allowed = $departmentOperationPermissions[$department->getKey()][$action] ?? true)
                                        <td>
                                            <select class="form-control input-sm" name="permissions[{{ $action }}]" form="{{ $formId }}" aria-label="{{ $department->name }} · {{ $t('operation_permissions.'.$action) }}">
                                                <option value="1" @selected($allowed)>{{ $t('operation_permissions.allowed') }}</option>
                                                <option value="0" @selected(!$allowed)>{{ $t('operation_permissions.disabled') }}</option>
                                            </select>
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
                                <tr><td colspan="7" class="text-muted">{{ $t('form.no_child_departments') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
