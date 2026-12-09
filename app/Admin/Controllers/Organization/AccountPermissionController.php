<?php

namespace App\Admin\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Services\DepartmentAuthorizationService;
use App\Services\DepartmentOrganizationService;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AccountPermissionController extends Controller
{
    public function __construct(
        private readonly DepartmentOrganizationService $organization,
        private readonly DepartmentAuthorizationService $authorization,
    ) {
    }

    public function edit(AdminUser $account, Content $content): Content
    {
        abort_if($account->isAdministrator(), 404);

        return $content
            ->title(__('organization.member_page_permissions.title'))
            ->description($account->name)
            ->body(view('admin.organization.permissions.user', [
                'account' => $account,
                'pages' => iterator_to_array($this->permissionRows(
                    $this->organization->pagePermissionTree(),
                    'admin',
                    __('organization.member_page_permissions.main_system'),
                ), false),
                'overrides' => $this->organization->assignedUserPageOverrides($account),
                'departmentPermissionIds' => $this->authorization->departmentPermissionIdsFor($account)->all(),
            ])->render());
    }

    public function update(Request $request, AdminUser $account): RedirectResponse
    {
        abort_if($account->isAdministrator(), 404);
        /** @var AdminUser $actor */
        $actor = Admin::user();
        $this->organization->saveUserPageOverrides($account, (array) $request->input('permissions', []), $actor);
        admin_success(
            __('organization.member_page_permissions.title'),
            __('organization.member_page_permissions.saved'),
        );

        return redirect(admin_url('organization/accounts'));
    }

    private function permissionRows(array $nodes, string $systemId, string $system, array $groups = []): \Generator
    {
        foreach ($nodes as $node) {
            if (str_starts_with((string) $node['id'], 'portal-root-')) {
                yield from $this->permissionRows($node['children'], $node['id'], $node['title']);
                continue;
            }

            if ($node['permission_id']) {
                yield [
                    'permission_id' => (int) $node['permission_id'],
                    'title' => $node['title'],
                    'system_id' => $systemId,
                    'system' => $system,
                    'groups' => $groups,
                ];
            }

            yield from $this->permissionRows($node['children'], $systemId, $system, [...$groups, $node['title']]);
        }
    }
}
