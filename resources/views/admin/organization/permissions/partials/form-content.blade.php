<div class="organization-permission-form" data-permission-form>
    <div class="organization-permission-tip">
        <strong><i class="fa fa-sitemap" aria-hidden="true"></i> {{ $department->name }}</strong>
        <b data-permission-total aria-live="polite"></b>
        <span class="permission-pending" data-permission-pending hidden>有修改待提交</span>
        <span><i class="fa fa-info-circle" aria-hidden="true"></i> {{ __('organization.page_permissions.scope_help') }}</span>
    </div>
    <div class="permission-tabs" role="group" aria-label="按授权状态筛选">
        @foreach (['all' => '全部页面', 'direct' => '直接授权', 'inherited' => '继承上级', 'none' => '未授权'] as $key => $label)
            <button type="button" data-permission-filter="{{ $key }}" aria-pressed="{{ $key === 'all' ? 'true' : 'false' }}">{{ $label }} <b></b></button>
        @endforeach
    </div>
    <div class="organization-permission-tools">
        <input class="form-control input-sm" type="search" placeholder="{{ __('organization.page_permissions.search_placeholder') }}" data-permission-search>
        <button type="button" class="btn btn-default btn-sm" data-expand-all>{{ __('organization.page_permissions.expand_all') }}</button>
        <button type="button" class="btn btn-default btn-sm" data-collapse-all>{{ __('organization.page_permissions.collapse_all') }}</button>
        <button type="button" class="btn btn-default btn-sm" data-select-all>{{ __('organization.page_permissions.select_all') }}</button>
        <button type="button" class="btn btn-warning btn-sm" data-invert-all>{{ __('organization.page_permissions.invert_all') }}</button>
        <button type="button" class="btn btn-default btn-sm" data-clear-all>{{ __('organization.page_permissions.clear_all') }}</button>
    </div>
    <p class="permission-filter-note" data-filter-note hidden>当前仅筛选显示。批量操作仍作用于全部或整组可配置页面，包含隐藏项。</p>
    <div class="organization-permission-tree" data-page-tree>
        <div class="permission-columns"><span>菜单 / 页面名称</span><span>授权状态</span><span>授权范围</span><span>分组操作</span></div>
        <p class="text-center text-muted organization-form-empty" data-permission-empty hidden>没有符合条件的页面</p>
        @forelse($pageTree as $node)
            @include('admin.organization.permissions.partials.node', ['node' => $node, 'directPermissions' => $directPermissions, 'inheritedPermissionIds' => $inheritedPermissionIds, 'depth' => 1])
        @empty
            <p class="text-center text-muted organization-form-empty">{{ __('organization.page_permissions.no_assignable_pages') }}</p>
        @endforelse
    </div>
    <p class="help-block"><i class="fa fa-info-circle"></i> {{ __('organization.page_permissions.system_permissions_hidden') }}</p>
    @error('permissions')<span class="help-block text-danger">{{ $message }}</span>@enderror
</div>

