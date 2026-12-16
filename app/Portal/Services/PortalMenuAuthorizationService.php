<?php

namespace App\Portal\Services;

use App\Models\AdminUser;
use App\Models\Portal;
use App\Models\PortalMenu;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Services\DepartmentAuthorizationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class PortalMenuAuthorizationService
{
    private const BOSS_ONLY_MENU_CODES = ['dashboard_department_scopes'];

    public function __construct(private readonly DepartmentAuthorizationService $authorization)
    {
    }

    public function canAccess(AdminUser $user, PortalMenu $menu, ?Portal $portal = null): bool
    {
        if ($this->procurementConfigurationRestricted($user, $menu) || $this->catalogRestricted($user, $menu, $portal)) {
            return false;
        }

        if ($this->isStorePreview($menu)) {
            return AssistantPortalAuthorizationService::canPreviewDomainStores($user)
                && ($portal ?? $menu->portal)?->code === AssistantPortalAuthorizationService::PORTAL_CODE;
        }

        if ($this->isAdministratorOnlyMenu($menu)) return $user->isAdministrator();
        if ($this->isBossOnlyMenu($menu)) {
            return $this->isBoss($user);
        }

        if ($user->isAdministrator() || !$menu->permission_slug) {
            return true;
        }

        $portal ??= $menu->relationLoaded('portal')
            ? $menu->getRelation('portal')
            : $menu->portal()->first();

        return $portal
            ? $this->authorization->hasPermissionForPortal($user, $portal, $menu->permission_slug)
            : $this->authorization->hasPermission($user, $menu->permission_slug);
    }

    public function visibleMenus(Portal $portal, AdminUser $user): Collection
    {
        $menus = $portal->menus->reject(fn (PortalMenu $menu) => $this->procurementConfigurationRestricted($user, $menu))->values();
        if ($portal->code === 'yunying') {
            $menus = $menus->reject(fn (PortalMenu $menu) => $this->catalogRestricted($user, $menu, $portal))->values();
        }
        if ($portal->code !== AssistantPortalAuthorizationService::PORTAL_CODE
            || !AssistantPortalAuthorizationService::canPreviewDomainStores($user)) {
            $menus = $menus->reject(fn (PortalMenu $menu) => $this->isStorePreview($menu))->values();
        }
        if ($user->isAdministrator()) {
            return $this->isBoss($user)
                ? $menus
                : $menus->reject(fn (PortalMenu $menu): bool => $this->isBossOnlyMenu($menu))->values();
        }

        $byParent = $menus->groupBy(fn (PortalMenu $menu) => (int) ($menu->parent_id ?: 0));
        $visibleIds = collect();
        $permissionSlugs = null;
        $walk = function (PortalMenu $menu) use (&$walk, $byParent, $portal, $user, $visibleIds, &$permissionSlugs): bool {
            if ($this->isBossOnlyMenu($menu) || $this->isAdministratorOnlyMenu($menu)) {
                return false;
            }

            $children = $byParent->get((int) $menu->getKey(), collect());
            $hasVisibleChild = false;
            foreach ($children as $child) {
                $hasVisibleChild = $walk($child) || $hasVisibleChild;
            }
            $visible = $this->isStorePreview($menu) || ($children->isNotEmpty()
                ? $hasVisibleChild
                : (!$menu->permission_slug || $this->authorization->hasPermission(
                    $user,
                    $menu->permission_slug,
                    $permissionSlugs ??= $this->authorization->permissionsForPortal($user, $portal)->pluck('slug'),
                )));
            if ($visible) {
                $visibleIds->push((int) $menu->getKey());
            }
            return $visible;
        };

        foreach ($byParent->get(0, collect()) as $root) {
            $walk($root);
        }

        return $menus->whereIn('id', $visibleIds->unique()->all())->values();
    }

    private function catalogRestricted(AdminUser $user, PortalMenu $menu, ?Portal $portal): bool
    {
        // Temporary rollout, checked before the administrator shortcut.
        return $menu->code === 'operation_aliexpress_product_library'
            && ($portal ?? $menu->portal)?->code === 'yunying'
            && (int) $user->getKey() !== 1;
    }

    private function isStorePreview(PortalMenu $menu): bool
    {
        return $menu->code === 'assistant_domain_stores_v2' || $menu->path === '/domain-stores-v2';
    }

    private function procurementConfigurationRestricted(AdminUser $user, PortalMenu $menu): bool
    {
        return (int) $user->getKey() !== 1
            && ($menu->code === 'aliexpress_procurement_configuration' || $menu->path === '/aliexpress/configuration');
    }

    private function isAdministratorOnlyMenu(PortalMenu $menu): bool
    {
        return in_array($menu->code, ['uppay_risk_permissions', 'aliexpress_procurement_configuration'], true)
            || in_array($menu->path, ['/uppay/risk-permissions', '/aliexpress/configuration'], true);
    }

    private function isBossOnlyMenu(PortalMenu $menu): bool
    {
        return in_array((string) $menu->code, self::BOSS_ONLY_MENU_CODES, true);
    }

    private function isBoss(AdminUser $user): bool
    {
        return strcasecmp((string) $user->username, 'kky_boss') === 0;
    }

    /**
     * Resolve the most specific menu for the current request.
     *
     * Some dashboard pages share one route and use a query parameter to select
     * the project. A menu that declares query parameters must only match when
     * those parameters are present; otherwise it could borrow another menu's
     * permission merely because both pages have the same URL path.
     *
     * @param array<string, mixed> $requestQuery
     */
    public function menuForRequest(Portal $portal, string $requestPath, array $requestQuery = []): ?PortalMenu
    {
        $currentPath = '/'.trim($requestPath, '/');

        return $portal->menus
            ->where('is_enabled', true)
            ->filter(function (PortalMenu $menu) use ($currentPath, $requestQuery): bool {
                $path = trim((string) $menu->path);
                if ($path === '' || $path === '#' || Str::startsWith($path, ['http://', 'https://'])) {
                    return false;
                }
                $menuPath = '/'.trim(parse_url($path, PHP_URL_PATH) ?: $path, '/');
                if ($menuPath === '/'
                    || ($currentPath !== $menuPath && !Str::startsWith($currentPath, rtrim($menuPath, '/').'/'))) {
                    return false;
                }

                parse_str((string) parse_url($path, PHP_URL_QUERY), $requiredQuery);
                foreach ($requiredQuery as $key => $requiredValue) {
                    $actualValue = $requestQuery[$key] ?? null;
                    if (is_array($actualValue) || (string) $actualValue !== (string) $requiredValue) {
                        return false;
                    }
                }

                return true;
            })
            ->sortByDesc(function (PortalMenu $menu): string {
                parse_str((string) parse_url((string) $menu->path, PHP_URL_QUERY), $requiredQuery);

                return sprintf('%05d:%05d', count($requiredQuery), strlen((string) $menu->path));
            })
            ->first();
    }
}
