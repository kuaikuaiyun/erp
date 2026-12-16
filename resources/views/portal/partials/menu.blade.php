@php
    $configurationCodes = ['backend_management', 'menu_configuration'];
    $isConfigurationMenu = in_array($menu->code, $configurationCodes, true);
    $children = $menus
        ->where('parent_id', $menu->getKey())
        ->where('is_enabled', true)
        ->filter(fn ($child) => ($canManagePortalMenus || !in_array($child->code, $configurationCodes, true))
            && (($canManageOperationTasks ?? false) || !in_array($child->code, ['fashion_operation_task_reviews', 'fashion_operation_task_dashboard'], true)));
    $path = trim((string) $menu->path);
    if (!\Illuminate\Support\Str::startsWith($path, ['http://', 'https://', '#'])) {
        $path = app(\App\Portal\Services\PortalDomainService::class)->portalPath($portal, $path);
    }
    $href = \Illuminate\Support\Str::startsWith($path, ['http://', 'https://'])
        ? $path
        : $portalOrigin.'/'.ltrim($path, '/');
    $icon = $menu->icon ?: 'fa-circle-o';
    $currentPath = '/'.trim(request()->path(), '/');
    $currentQuery = request()->query();
    $matchesCurrentPath = static function (string $candidatePath) use ($currentPath, $currentQuery, $portal): bool {
        if (\Illuminate\Support\Str::startsWith($candidatePath, ['http://', 'https://', '#'])) {
            return false;
        }

        $candidatePath = app(\App\Portal\Services\PortalDomainService::class)->portalPath($portal, $candidatePath);
        $menuPath = '/'.trim(parse_url($candidatePath, PHP_URL_PATH) ?: $candidatePath, '/');
        parse_str((string) parse_url($candidatePath, PHP_URL_QUERY), $menuQuery);

        // Project report pages share the same route and are separated by project_code.
        // Match it explicitly so their two parent menus cannot be expanded together.
        if (array_key_exists('project_code', $menuQuery)
            && (string) request()->query('project_code', '') !== (string) $menuQuery['project_code']) {
            return false;
        }

        foreach ($menuQuery as $key => $value) {
            if (! array_key_exists($key, $currentQuery) || (string) $currentQuery[$key] !== (string) $value) {
                return false;
            }
        }

        if ($menuPath === '/' || $menuPath === app(\App\Portal\Services\PortalDomainService::class)->portalPath($portal)) {
            return $currentPath === '/' || $currentPath === $menuPath;
        }

        return $menuPath === $currentPath
            || \Illuminate\Support\Str::startsWith($currentPath, rtrim($menuPath, '/').'/');
    };
    $isCurrent = $matchesCurrentPath($path);
    $hasActiveChild = $children->contains(
        fn ($child): bool => $matchesCurrentPath(trim((string) $child->path))
    );
    $isDefaultExpanded = $portal->code === 'zhuli'
        && in_array($menu->code, ['assistant_advertising_expenses', 'assistant_daily_submissions'], true);
    $isExpanded = $hasActiveChild || $isDefaultExpanded;
    $label = $menu->title ?: __($menu->title_key);
    if ($menu->code === 'aliexpress_procurement_group') {
        $label = __('aliexpress.menus.aliexpress_procurement_group');
    }
    $canAccessProductRequestMenu = match ($menu->code) {
        'procurement_inspections' => app(\App\Portals\ProductRequests\ProductRequestAccessService::class)->canInspectProcurement($user),
        'placement_reviews' => app(\App\Portals\ProductRequests\ProductRequestAccessService::class)->canReviewPlacement($user),
        'link_sku_manager' => app(\App\Portals\ProductRequests\ProductRequestAccessService::class)->canManageLinkSkus($user),
        'existing_product_library' => app(\App\Portals\ProductRequests\ProductRequestAccessService::class)->canViewExistingProductLibrary($user),
        'operation_non_runnable_product_library' => app(\App\Portals\ProductRequests\ProductRequestAccessService::class)->canViewExistingProductLibrary($user),
        'operation_ai_product_library' => app(\App\Portals\ProductRequests\ProductRequestAccessService::class)->canViewOperationAiProductLibrary($user),
        'operation_ai_placement_evaluations' => app(\App\Portals\ProductRequests\ProductRequestAccessService::class)->canViewOperationAiProductLibrary($user),
        default => true,
    };
    $canAccessAssistantAnalyticsMenu = $menu->code !== 'assistant_shopify_analytics'
        || app(\App\Portals\Assistant\AssistantPortalAuthorizationService::class)->canViewShopifyAnalytics($user);
    $canAccessOperationTaskManagementMenu = ($canManageOperationTasks ?? false)
        || !in_array($menu->code, ['fashion_operation_task_reviews', 'fashion_operation_task_dashboard'], true);
    $canAccessDailyReportDepartmentSettings = $menu->code !== 'assistant_daily_report_department_settings'
        || app(\App\Portals\Assistant\DailyReportDepartmentScopeService::class)->canAccessSettings($user);
@endphp

@if ((!$isConfigurationMenu || $canManagePortalMenus) && $canAccessProductRequestMenu && $canAccessAssistantAnalyticsMenu && $canAccessOperationTaskManagementMenu && $canAccessDailyReportDepartmentSettings)
    @if ($children->isEmpty())
    <li class="{{ $isCurrent ? 'active' : '' }}">
        <a href="{{ $href }}">
            <i class="fa {{ $icon }}"></i>
            <span>{{ $label }}</span>
            @if($portal->code === 'wuliu' && $menu->code === 'logistics_shopify_stores' && (($shopifyStoreAlertCounts['not_registered'] ?? 0) > 0 || ($shopifyStoreAlertCounts['abnormal'] ?? 0) > 0))
            <span class="shopify-store-menu-alerts" title="{{ __('logistics.shopify_store_alerts.hint') }}">
                @if(($shopifyStoreAlertCounts['not_registered'] ?? 0) > 0)<span class="shopify-store-menu-alert shopify-store-menu-alert-warning">{{ __('logistics.shopify_store_alerts.not_registered', ['count'=>$shopifyStoreAlertCounts['not_registered']]) }}</span>@endif
                @if(($shopifyStoreAlertCounts['abnormal'] ?? 0) > 0)<span class="shopify-store-menu-alert shopify-store-menu-alert-danger">{{ __('logistics.shopify_store_alerts.abnormal', ['count'=>$shopifyStoreAlertCounts['abnormal']]) }}</span>@endif
            </span>
            @endif
            @if($portal->code === 'fuzhuang' && $menu->code === 'fashion_operation_task_recaps' && ($operationTaskReviewCounts['rejected_recaps'] ?? 0) > 0)
            <span class="operation-rejected-count" title="复盘被驳回待修改">驳回 {{ $operationTaskReviewCounts['rejected_recaps'] }}</span>
            @endif
            @if($portal->code === 'fuzhuang' && $menu->code === 'fashion_operation_task_tests' && ($operationTaskReviewCounts['rejected_tests'] ?? 0) > 0)
            <span class="operation-rejected-count" title="测品任务被驳回待修改">驳回 {{ $operationTaskReviewCounts['rejected_tests'] }}</span>
            @endif
            @if($portal->code === 'fuzhuang' && $menu->code === 'fashion_operation_task_reviews' && (($operationTaskReviewCounts['recaps'] ?? 0) > 0 || ($operationTaskReviewCounts['tests'] ?? 0) > 0))
            <span class="operation-review-counts" title="待审核：每日复盘 / 测品任务">
                <span class="operation-review-count operation-review-count-recap">复 {{ $operationTaskReviewCounts['recaps'] ?? 0 }}</span>
                <span class="operation-review-count operation-review-count-test">测 {{ $operationTaskReviewCounts['tests'] ?? 0 }}</span>
            </span>
            @endif
            @if(array_key_exists($menu->code, $assistantDailyPendingCounts ?? []))
            <span class="badge {{ $assistantDailyPendingCounts[$menu->code] > 0 ? 'bg-yellow' : 'bg-gray' }} pull-right" title="待处理任务数">{{ $assistantDailyPendingCounts[$menu->code] }}</span>
            @endif
            @if(array_key_exists($menu->code, $assistantAdvertisingReviewPendingCounts ?? []))
            <span class="badge {{ $assistantAdvertisingReviewPendingCounts[$menu->code] > 0 ? 'bg-yellow' : 'bg-gray' }} pull-right" title="待审核数量">{{ $assistantAdvertisingReviewPendingCounts[$menu->code] }}</span>
            @endif
            @if($menu->code === 'ai_product_requests')
            <i class="fa fa-question-circle" style="margin-left:4px;color:#f39c12;font-size:14px;cursor:pointer;" data-toggle="tooltip" data-placement="right" title="{{ __('ai_products.menus.request_hint') }}"></i>
            @endif
            @if($menu->code === 'product_requests')
            <span id="operation-pending-badge" class="badge bg-yellow" style="margin-left:6px;">0</span>
            @elseif($menu->code === 'procurement_inspections')
            <span id="procurement-pending-badge" class="badge bg-yellow" style="margin-left:6px;">0</span>
            @elseif($menu->code === 'aliexpress_procurement')
            <span id="ae-procurement-pending-badge" class="badge pull-right" style="display:none" title="待采购商品行数"
                  data-count-url="{{ route('aliexpress.procurement.pending-count', absolute: false) }}"></span>
            @elseif($menu->code === 'placement_reviews')
            <span id="placement-review-pending-badge" class="badge bg-yellow" style="margin-left:6px;">0</span>
            @elseif($menu->code === 'warehouse_acceptances')
            <span id="warehouse-pending-badge" class="badge bg-yellow" style="margin-left:6px;">0</span>
            @elseif($menu->code === 'caigou_warehouse_weight_exceptions')
            <span id="warehouse-weight-exception-badge" class="badge bg-yellow" style="margin-left:6px;">0</span>
            @elseif($menu->code === 'operation_abnormal_orders')
            <span id="operation-abnormal-order-badge" class="badge bg-yellow" style="margin-left:6px;">0</span>
            @elseif($menu->code === 'operation_daily_applovin_spends')
            <span class="badge bg-gray operation-applovin-gift-badge" style="margin-left:6px;" title="待上传礼金图数量">0</span>
            @elseif($menu->code === 'fashion_applovin_spends')
            <span class="badge bg-gray fashion-applovin-gift-badge" style="margin-left:6px;" title="待上传礼金图数量">0</span>
            @endif
        </a>
    </li>
    @else
    <li class="treeview {{ $hasActiveChild ? 'active' : '' }} {{ $isExpanded ? 'menu-open' : '' }}">
        <a href="#">
            <i class="fa {{ $icon }}"></i>
            <span>{{ $label }}</span>
            @if($menu->code === 'operation_applovin_data')
            <span class="badge bg-gray pull-right operation-applovin-gift-badge" style="margin-right:18px" title="待上传礼金图数量">0</span>
            @elseif($menu->code === 'fashion_applovin_data')
            <span class="badge bg-gray pull-right fashion-applovin-gift-badge" style="margin-right:18px" title="待上传礼金图数量">0</span>
            @endif
            @if(array_key_exists($menu->code, $assistantAdvertisingReviewPendingCounts ?? []))
            <span class="badge {{ $assistantAdvertisingReviewPendingCounts[$menu->code] > 0 ? 'bg-yellow' : 'bg-gray' }} pull-right" style="margin-right:18px" title="待审核数量">{{ $assistantAdvertisingReviewPendingCounts[$menu->code] }}</span>
            @endif
            @if(array_key_exists($menu->code, $assistantDailyPendingCounts ?? []))
            <span class="badge {{ $assistantDailyPendingCounts[$menu->code] > 0 ? 'bg-yellow' : 'bg-gray' }} pull-right" style="margin-right:18px" title="待处理任务总数">{{ $assistantDailyPendingCounts[$menu->code] }}</span>
            @endif
            @if($portal->code === 'fuzhuang' && $menu->code === 'fashion_operation_tasks')
                @if((($operationTaskReviewCounts['rejected_recaps'] ?? 0) + ($operationTaskReviewCounts['rejected_tests'] ?? 0)) > 0)
                    <span class="operation-rejected-count">驳回 {{ ($operationTaskReviewCounts['rejected_recaps'] ?? 0) + ($operationTaskReviewCounts['rejected_tests'] ?? 0) }}</span>
                @endif
            @endif
            <i class="fa fa-angle-left pull-right"></i>
        </a>
        <ul class="treeview-menu" @if($isExpanded) style="display:block" @endif>
            @foreach ($children as $child)
                @include('portal.partials.menu', [
                    'menu' => $child,
                    'menus' => $menus,
                    'portalOrigin' => $portalOrigin,
                    'canManagePortalMenus' => $canManagePortalMenus,
                    'canManageOperationTasks' => $canManageOperationTasks,
                    'operationTaskReviewCounts' => $operationTaskReviewCounts ?? ['recaps' => 0, 'tests' => 0, 'rejected_recaps' => 0, 'rejected_tests' => 0],
                    'assistantDailyPendingCounts' => $assistantDailyPendingCounts ?? [],
                    'assistantAdvertisingReviewPendingCounts' => $assistantAdvertisingReviewPendingCounts ?? [],
                ])
            @endforeach
        </ul>
    </li>
    @endif
@endif
