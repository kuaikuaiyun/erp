<div class="box box-primary member-permissions" data-member-permissions>
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-user-shield" aria-hidden="true"></i> {{ $account->name }}（{{ $account->username }}）</h3>
        <a href="{{ admin_url('organization/accounts') }}" class="btn btn-default btn-sm pull-right">
            {{ __('organization.member_page_permissions.back') }}
        </a>
    </div>
    <form method="post" action="{{ admin_url('organization/accounts/'.$account->getKey().'/permissions') }}">
        @csrf
        @method('PUT')
        <div class="box-body">
            <p class="member-permissions-help">{{ __('organization.member_page_permissions.help') }}</p>
            @if ($pages !== [])
                <div class="member-permissions-filters">
                    <div class="form-group">
                        <label for="member-permissions-system">{{ __('organization.member_page_permissions.system') }}</label>
                        <select id="member-permissions-system" class="form-control" data-system-filter>
                            <option value="">{{ __('organization.member_page_permissions.all_systems') }}</option>
                            @foreach (array_column($pages, 'system', 'system_id') as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="member-permissions-search">{{ __('organization.member_page_permissions.keyword') }}</label>
                        <input type="search" id="member-permissions-search" class="form-control" data-permission-search
                               placeholder="{{ __('organization.member_page_permissions.search_placeholder') }}">
                    </div>
                    <button type="button" class="btn btn-default" data-reset-filters>{{ __('organization.member_page_permissions.reset') }}</button>
                </div>
                <p class="text-muted" role="status" data-visible-count data-label="{{ __('organization.member_page_permissions.total') }}">
                    {{ __('organization.member_page_permissions.total', ['count' => count($pages)]) }}
                </p>
                <div class="table-responsive">
                    <table class="table table-striped member-permissions-table" aria-label="{{ __('organization.member_page_permissions.title') }}">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('organization.member_page_permissions.page') }}</th>
                                <th scope="col">{{ __('organization.member_page_permissions.location') }}</th>
                                <th scope="col">{{ __('organization.member_page_permissions.department_permission') }}</th>
                                <th scope="col">{{ __('organization.member_page_permissions.member_permission') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php($departmentPermissionSet = array_fill_keys($departmentPermissionIds, true))
                            @foreach ($pages as $page)
                                @include('admin.organization.permissions.partials.user-node')
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="member-permissions-empty" data-empty-results hidden>{{ __('organization.member_page_permissions.no_results') }}</p>
            @else
                <p class="member-permissions-empty">{{ __('organization.member_page_permissions.no_pages') }}</p>
            @endif
        </div>
        @if ($pages !== [])
            <div class="box-footer member-permissions-footer">
                <span class="text-muted" role="status" data-pending-count data-label="{{ __('organization.member_page_permissions.pending') }}">
                    {{ __('organization.member_page_permissions.pending', ['count' => 0]) }}
                </span>
                <button type="submit" class="btn btn-primary"><i class="fa fa-save" aria-hidden="true"></i> {{ __('organization.member_page_permissions.save') }}</button>
            </div>
        @endif
    </form>
</div>
<style>
.member-permissions .box-body { padding: 14px 16px; }
.member-permissions-help { padding: 10px 12px; color: #3a5871; background: #f2f7fb; border-radius: 4px; }
.member-permissions-filters { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px; margin: 14px 0; }
.member-permissions-filters .form-group { flex: 1 1 180px; max-width: 340px; margin: 0; }
.member-permissions-table { min-width: 620px; margin-bottom: 0; }
.member-permissions-table thead { background: #f2f7fb; color: #23435a; }
.member-permissions-table.table > tbody > tr > * { vertical-align: middle; }
.member-permissions-table select { min-width: 120px; }
.member-permissions-status { display: inline-block; white-space: nowrap; padding: 3px 8px; border-radius: 4px; background: #eef1f4; color: #485968; }
.member-permissions-status.is-allowed { background: #e8f5ee; color: #216442; }
.member-permissions-empty { padding: 28px 12px; text-align: center; background: #f7f9fb; color: #485968; }
.member-permissions [hidden] { display: none !important; }
.member-permissions-footer { position: sticky; bottom: 0; z-index: 2; display: flex; align-items: center; justify-content: space-between; gap: 12px; }
</style>
<script>
(() => {
    const root = document.querySelector('[data-member-permissions]');
    if (!root || root.dataset.initialized || !root.querySelector('[data-system-filter]')) {
        return;
    }
    root.dataset.initialized = 'true';

    const form = root.querySelector('form');
    const system = root.querySelector('[data-system-filter]');
    const search = root.querySelector('[data-permission-search]');
    const rows = Array.from(root.querySelectorAll('[data-permission-row]'));
    const empty = root.querySelector('[data-empty-results]');
    const visibleCount = root.querySelector('[data-visible-count]');
    const pendingCount = root.querySelector('[data-pending-count]');
    const permissionFields = new Map();

    root.querySelectorAll('[data-member-effect]').forEach((field) => {
        if (!permissionFields.has(field.name)) {
            permissionFields.set(field.name, { initial: field.value, fields: [] });
        }
        permissionFields.get(field.name).fields.push(field);
    });

    function filterRows() {
        const keyword = search.value.trim().toLowerCase();
        let count = 0;
        rows.forEach((row) => {
            const matchesSystem = !system.value || system.value === row.dataset.system;
            const matchesKeyword = row.dataset.search.toLowerCase().includes(keyword);
            row.hidden = !(matchesSystem && matchesKeyword);
            count += Number(!row.hidden);
        });
        empty.hidden = count > 0;
        visibleCount.textContent = visibleCount.dataset.label.replace(':count', count);
    }

    function updatePendingCount() {
        let count = 0;
        permissionFields.forEach(({ initial, fields }) => {
            count += Number(fields[0].value !== initial);
        });
        pendingCount.textContent = pendingCount.dataset.label.replace(':count', count);
    }

    search.addEventListener('input', filterRows);
    search.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
        }
    });
    system.addEventListener('change', filterRows);
    root.querySelector('[data-reset-filters]').addEventListener('click', () => {
        search.value = '';
        system.value = '';
        filterRows();
    });
    form.addEventListener('change', (event) => {
        const field = event.target;
        if (!field.matches('[data-member-effect]')) {
            return;
        }
        permissionFields.get(field.name).fields.forEach((other) => {
            other.value = field.value;
        });
        updatePendingCount();
    });

    // The save endpoint replaces the complete set of overrides. Include all explicit
    // choices, even from hidden rows, and omit the inherited defaults.
    form.addEventListener('formdata', (event) => {
        permissionFields.forEach(({ fields }, name) => {
            const value = fields[0].value;
            if (value) {
                event.formData.set(name, value);
            } else {
                event.formData.delete(name);
            }
        });
    });

    filterRows();
    updatePendingCount();
})();
</script>
