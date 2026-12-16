<div class="organization-form-section">
    <div class="organization-form-section-divider">
        <span>{{ __('organization.departments.child_departments') }}</span>
        @if($canCreateChild)<a href="{{ admin_url('organization/departments/create?parent_id='.$department->getKey()) }}" class="btn btn-default btn-xs pull-right"><i class="fa fa-plus"></i> {{ __('organization.departments.create_child') }}</a>@endif
    </div>
    <div class="department-child-list">
        @forelse ($department->children as $child)
            <span><i class="fa fa-building-o" aria-hidden="true"></i> {{ $child->name }}</span>
        @empty
            <small class="text-muted">{{ __('organization.departments.no_child_department') }}</small>
        @endforelse
    </div>
</div>


