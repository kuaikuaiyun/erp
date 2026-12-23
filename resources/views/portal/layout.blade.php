<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $portal->name }} | @yield('page_title', __('portal.menu.home'))</title>
    @php
        $portalOrigin = rtrim(request()->getSchemeAndHttpHost(), '/');
        $watermarkScript = app(\App\Services\AdminWatermarkService::class)->scriptForAdministrator($user);
    @endphp
    <link rel="stylesheet" href="{{ $portalOrigin }}/vendor/laravel-admin/AdminLTE/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="{{ $portalOrigin }}/vendor/laravel-admin/font-awesome/css/font-awesome.min.css">
    <link rel="stylesheet" href="{{ $portalOrigin }}/vendor/laravel-admin/laravel-admin/laravel-admin.css">
    <link rel="stylesheet" href="{{ $portalOrigin }}/vendor/laravel-admin/AdminLTE/dist/css/AdminLTE.min.css">
    <link rel="stylesheet" href="{{ $portalOrigin }}/vendor/laravel-admin/AdminLTE/dist/css/skins/{{ config('admin.skin', 'skin-blue-light') }}.min.css">
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/system-font.css?v=20260928-1">
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/sidebar-layout.css?v=20261219-2">
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/admin-notifications.css?v=20260929-2">
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/portal-shell.css?v=20261006-2">
    <style>
    </style>
    @if(($portal->code ?? null) === 'wuliu')
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/shopify-store-alerts.css?v=20261124-1">
    @endif
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/interaction-loading-20261011-1.css?v=20261011-3">
@if (($portal->code ?? null) === 'fuzhuang' || request()->routeIs('operation-tasks.*'))
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/operation-tasks.css?v=20261111-14">
@endif
    <script>window.ErpInteractionLoadingConfig = @json(__('loading'));</script>
    @stack('styles')
    <script src="{{ $portalOrigin }}/vendor/laravel-admin/AdminLTE/plugins/jQuery/jQuery-2.1.4.min.js"></script>
    <link rel="stylesheet" href="{{ $portalOrigin }}/assets/erp/session-status.css?v=2">
    <script defer src="{{ $portalOrigin }}/assets/erp/session-status.js?v=2"></script>
</head>
<body class="hold-transition {{ config('admin.skin', 'skin-blue-light') }} {{ implode(' ', config('admin.layout', [])) }} portal-admin-shell portal-{{ $portal->code }} @yield('body_class')">
@php
    $greetingHour = now('Asia/Shanghai')->hour;
    $greetingKey = $greetingHour < 12
        ? 'admin.greeting.morning'
        : ($greetingHour < 18 ? 'admin.greeting.afternoon' : 'admin.greeting.evening');
    $greeting = trans($greetingKey, ['name' => $user->name]);
    $footer = app(\App\Services\SystemSettingService::class)->footer();
    $shopifyStoreAlertCounts = $portal->code === 'wuliu'
        && $portal->menus->contains(fn ($menu) => $menu->code === 'logistics_shopify_stores' && $menu->is_enabled)
        ? app(\App\Portals\Logistics\ShopifyStoreAlertService::class)->counts()
        : [];
    $assistantDailyPendingCounts = $portal->code === 'zhuli'
        ? app(\App\Portals\Assistant\AssistantDailySubmissionPendingCountService::class)->forUser($user)
        : [];
    $assistantAdvertisingReviewPendingCounts = $portal->code === 'zhuli'
        ? app(\App\Portals\Assistant\AssistantAdvertisingReviewPendingCountService::class)->forUser($user)
        : [];
    $operationTaskReviewCounts = $portal->code === 'fuzhuang'
        ? app(\App\Services\OperationTaskPendingCountService::class)->forUser($user)
        : ['recaps' => 0, 'tests' => 0, 'rejected_recaps' => 0, 'rejected_tests' => 0];
    // Review and dashboard navigation is reserved for department managers; routes remain protected separately.
    $canManageOperationTasks = $user->isAdministrator()
        || app(\App\Services\DepartmentAuthorizationService::class)->managedDepartmentIds($user)->isNotEmpty();
@endphp
<div class="wrapper">
    <header class="main-header">
        <a href="{{ app(\App\Portal\Services\PortalDomainService::class)->mainAdminUrl() }}" class="logo">
            <span class="logo-mini"><i class="fa fa-cube"></i></span>
            <span class="logo-lg"><i class="fa fa-cube"></i> {{ $portal->name }}</span>
        </a>

        <nav class="navbar navbar-static-top" role="navigation">
            <a href="#" class="sidebar-toggle" data-toggle="offcanvas" role="button">
                <span class="sr-only">{{ __('admin.toggle_navigation') }}</span>
            </a>
            @if(($portal->code ?? null) === 'fuzhuang')
            <div class="fuzhuang-top-notice"><span><i class="fa fa-info-circle"></i> 温馨提示：每日复盘请每天 11:00 提交！测品任务请每天 18:30 前提交</span></div>
            @endif
            <div class="navbar-custom-menu">
                <ul class="nav navbar-nav">
                    <li>
                        <a href="{{ request()->fullUrl() }}" title="{{ __('admin.refresh') }}">
                            <i class="fa fa-refresh" aria-hidden="true"></i>
                            <span class="sr-only">{{ __('admin.refresh') }}</span>
                        </a>
                    </li>
                    @include('work-orders.trigger', ['workOrderUser' => $user])
                    @include('message-center.bell', ['messageUser' => $user])
                    <li class="portal-header-user" aria-label="{{ $greeting }}">
                        <span>
                            <span class="hidden-xs">{{ $greeting }}</span>
                        </span>
                    </li>
                </ul>
            </div>
        </nav>
    </header>

    <aside class="main-sidebar">
        <section class="sidebar">
            <ul class="sidebar-menu">
                @php
                    $sidebarMenus = $portal->menus->reject(fn ($menu) => $menu->isLegacyInternalMessageEntry());
                    $rootMenus = $sidebarMenus->where('parent_id', 0)->where('is_enabled', true);
                    $summaryAfter = null;
                    if (in_array($portal->code, ['zhuli', 'yunying-kanban'], true)
                        && \App\Portals\Assistant\DepartmentPerformanceSummary::projects($portal->code, $sidebarMenus, $user->isAdministrator())) {
                        $summaryAfter = $rootMenus->first(fn ($item) => $item->code === 'assistant_baokuan_general_reports'
                            || $item->path === '/operation-dashboard/fashion-operation-reports?project_code=baokuan-general')
                            ?? $rootMenus->last(fn ($item) => in_array($item->code, [
                                'assistant_shopify_operation_reports', 'assistant_fashion_reports',
                                'assistant_danbao_general_reports', 'assistant_baokuan_fashion_reports',
                                'dashboard_operation_reports',
                            ], true) || str_starts_with((string) $item->path, '/operation-dashboard/fashion-operation-reports'))
                            ?? $rootMenus->last();
                    }
                @endphp
                @foreach ($rootMenus as $menu)
                    @include('portal.partials.menu', [
                        'menu' => $menu,
                        'menus' => $sidebarMenus,
                        'portalOrigin' => $portalOrigin,
                        'canManagePortalMenus' => $user->isAdministrator(),
                        'canManageOperationTasks' => $canManageOperationTasks,
                        'operationTaskReviewCounts' => $operationTaskReviewCounts,
                        'assistantAdvertisingReviewPendingCounts' => $assistantAdvertisingReviewPendingCounts,
                    ])
                    @if($menu === $summaryAfter)
                        <li class="{{ request()->routeIs('*.department-summary') ? 'active' : '' }}">
                            <a href="{{ route($portal->code === 'zhuli' ? 'assistant.department-summary' : 'operation-dashboard.department-summary') }}"><i class="fa fa-sitemap"></i> <span class="portal-menu-label">全项目汇总</span></a>
                        </li>
                    @endif
                @endforeach
            </ul>
        </section>
    </aside>

    <div class="content-wrapper" id="pjax-container">
        @yield('content')
    </div>

    <footer class="main-footer admin-custom-footer">
        <strong>{{ $footer['copyright_text'] !== '' ? $footer['copyright_text'] : __('configuration.footer.default_copyright', ['name' => config('admin.name')]) }}</strong>
        @if($footer['contact_information'] !== '')
            <button type="button" class="admin-footer-contact" id="portal-footer-contact">{{ __('configuration.footer.contact_link') }}</button>
        @endif
    </footer>
</div>

<button id="totop" title="{{ __('admin.back') }}" style="display: none;"><i class="fa fa-chevron-up"></i></button>

<script src="{{ $portalOrigin }}/vendor/laravel-admin/AdminLTE/bootstrap/js/bootstrap.min.js"></script>
<script src="{{ $portalOrigin }}/vendor/laravel-admin/AdminLTE/plugins/slimScroll/jquery.slimscroll.min.js"></script>
<script src="{{ $portalOrigin }}/vendor/laravel-admin/AdminLTE/dist/js/app.min.js"></script>
<script src="{{ $portalOrigin }}/assets/erp/admin-notifications.js?v=20260929-2"></script>
<script src="{{ $portalOrigin }}/assets/erp/admin-navigation.js?v=20261119-01"></script>
<script src="{{ $portalOrigin }}/assets/erp/interaction-loading-20261011-1.js?v=20261012-1"></script>
<script>$(function(){ $('[data-toggle="tooltip"]').tooltip({container:'body',placement:'top'}); });</script>
@if(in_array($portal->code, ['yunying', 'caigou', 'cangku'], true))
<script src="{{ $portalOrigin }}/assets/erp/procurement-pending-watcher.js?v=20261026-1"></script>
@endif
<script>
(function($){
    function updateAbnormalOrderBadge(){
        var badge=$('#operation-abnormal-order-badge');if(!badge.length)return;
        $.get(@json(route('operation.abnormal-orders.pending-count'))).done(function(response){badge.text(response.count||0);});
    }
    function updateAppLovinGiftBadge(initialCount){
        var fashionBadges=$('.fashion-applovin-gift-badge'),operationBadges=$('.operation-applovin-gift-badge');
        var badges=fashionBadges.length?fashionBadges:operationBadges;if(!badges.length)return;
        var pendingUrl=fashionBadges.length
            ? @json(route('fashion.applovin-spends.pending-count'))
            : @json(route('operation.applovin-spends.pending-count'));
        function renderCount(value){
            var count=parseInt(value,10)||0;
            badges.text(count).show().toggleClass('bg-yellow',count>0).toggleClass('bg-gray',count===0);
        }
        if(typeof initialCount === 'number'){
            renderCount(initialCount);
            return;
        }
        $.get(pendingUrl).done(function(response){renderCount(response.count);});
    }
    var aeBadge = $('#ae-procurement-pending-badge');
    if (aeBadge.length) {
        var updateAeBadge = function () {
            $.getJSON(aeBadge.data('count-url')).done(function (response) {
                var count = response.count;
                aeBadge.text(count).toggleClass('bg-yellow', count > 0).toggleClass('bg-gray', count === 0).show();
            });
        };
        updateAeBadge();
        setInterval(updateAeBadge, 60000);
    }
    updateAbnormalOrderBadge();updateAppLovinGiftBadge(@json($initialAppLovinGiftCount ?? null));
    setInterval(function(){updateAbnormalOrderBadge();updateAppLovinGiftBadge();},60000);
})(jQuery);
</script>
@stack('scripts')
@if ($watermarkScript !== null)
    <script>{!! $watermarkScript !!}</script>
@endif
@if($footer['contact_information'] !== '')
    <script>
        (function () {
            var contactButton = document.getElementById('portal-footer-contact');

            if (!contactButton) { return; }

            contactButton.addEventListener('click', function () {
                if (!window.ErpAdminNotifier) { return; }

                window.ErpAdminNotifier.notify({
                    type: 'info',
                    title: @json(__('configuration.footer.contact_toast_title')),
                    message: @json($footer['contact_information'])
                });
            });
        })();
    </script>
@endif

{{-- 全局图片放大 overlay：所有 portal 页面的 .erp-zoomable 图片点击放大都用这一个。零依赖、零影响（默认 display:none）。 --}}
<div id="erp-image-zoom" role="dialog" aria-modal="true" aria-label="图片放大预览"
     style="position:fixed;inset:0;z-index:9999;display:none;background:rgba(0,0,0,0.88);cursor:default;overflow:hidden;"
     tabindex="-1">
    <div id="erp-image-zoom-hint" style="position:absolute;top:18px;left:50%;z-index:2;transform:translateX(-50%);padding:6px 13px;border-radius:16px;background:rgba(0,0,0,.58);color:#fff;font-size:12px;pointer-events:none;">滚轮或按钮缩放，放大后可拖动</div>
    <div id="erp-image-zoom-controls" style="position:absolute;left:50%;bottom:20px;z-index:3;display:flex;align-items:center;gap:8px;transform:translateX(-50%);padding:7px 10px;border-radius:22px;background:rgba(0,0,0,.68);">
        <button type="button" data-erp-zoom="out" aria-label="缩小" style="width:32px;height:32px;border:0;border-radius:16px;background:#fff;color:#273f50;font-size:22px;line-height:28px;cursor:pointer;">−</button>
        <span id="erp-image-zoom-level" style="min-width:52px;color:#fff;text-align:center;font-size:13px;">100%</span>
        <button type="button" data-erp-zoom="in" aria-label="放大" style="width:32px;height:32px;border:0;border-radius:16px;background:#fff;color:#273f50;font-size:20px;line-height:28px;cursor:pointer;">+</button>
        <button type="button" data-erp-zoom="reset" style="height:32px;padding:0 11px;border:0;border-radius:16px;background:#e7f2f8;color:#265d7b;cursor:pointer;">还原</button>
    </div>
    <button type="button" id="erp-image-zoom-close" aria-label="关闭"
            style="position:absolute;top:16px;right:20px;background:none;border:none;color:#fff;font-size:28px;line-height:1;cursor:pointer;padding:4px 10px;opacity:0.7;">×</button>
    <img id="erp-image-zoom-img" alt=""
         style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%) translate(0,0) scale(1);max-width:92vw;max-height:86vh;object-fit:contain;border-radius:4px;box-shadow:0 8px 40px rgba(0,0,0,0.6);cursor:zoom-in;transform-origin:center center;user-select:none;-webkit-user-drag:none;">
</div>
<script>
(function(){
    var overlay = document.getElementById('erp-image-zoom');
    if (!overlay) return;
    var img = document.getElementById('erp-image-zoom-img');
    var closeBtn = document.getElementById('erp-image-zoom-close');
    var hint = document.getElementById('erp-image-zoom-hint');
    var level = document.getElementById('erp-image-zoom-level');
    var scale = 1, offsetX = 0, offsetY = 0, dragging = false, moved = false, startX = 0, startY = 0;

    function renderZoom() {
        img.style.transform = 'translate(-50%,-50%) translate(' + offsetX + 'px,' + offsetY + 'px) scale(' + scale + ')';
        img.style.cursor = scale > 1 ? (dragging ? 'grabbing' : 'grab') : 'zoom-in';
        if (level) level.textContent = Math.round(scale * 100) + '%';
    }
    function setScale(value) {
        scale = Math.max(.5, Math.min(4, Math.round(value * 4) / 4));
        if (scale <= 1) offsetX = offsetY = 0;
        renderZoom();
    }
    function resetZoom() {
        scale = 1; offsetX = offsetY = 0; dragging = false; moved = false;
        renderZoom();
    }

    function open(src) {
        if (!src) return;
        img.src = src;
        resetZoom();
        overlay.style.display = 'block';
        document.body.style.overflow = 'hidden';
        overlay.focus();
    }
    function close() {
        overlay.style.display = 'none';
        document.body.style.overflow = '';
        img.src = '';
        resetZoom();
    }

    // 暴露到 window，供内联 onclick="window.erpZoomOpen(this.src)" 直接调用
    window.erpZoomOpen = open;
    window.erpZoomClose = close;

    // 事件委托兜底：点击任意 .erp-zoomable 图片也能放大
    document.addEventListener('click', function(ev){
        var target = ev.target;
        if (!target || !target.tagName) return;
        // 放大后点 overlay 本体或 × 关闭
        if (overlay.style.display === 'block') {
            if (target === overlay || target === closeBtn) { close(); ev.stopPropagation(); return; }
            var control = target.closest && target.closest('[data-erp-zoom]');
            if (control) { var action=control.getAttribute('data-erp-zoom');if(action==='in')setScale(scale+.25);else if(action==='out')setScale(scale-.25);else resetZoom();ev.preventDefault();ev.stopPropagation();return; }
            if (target === img) { if(!moved)setScale(scale===1?2:1);moved=false;ev.preventDefault();ev.stopPropagation();return; }
        }
        // 拦截 .erp-zoomable 图片点击
        if (target.tagName === 'IMG' && target.classList.contains('erp-zoomable')) {
            var src = target.getAttribute('data-full-src') || target.src;
            if (src) { open(src); ev.preventDefault(); ev.stopPropagation(); }
        }
    }, false); // false = 冒泡阶段

    overlay.addEventListener('wheel', function(ev){
        if (overlay.style.display !== 'block') return;
        setScale(scale + (ev.deltaY < 0 ? .25 : -.25));
        ev.preventDefault();
    }, {passive:false});
    img.addEventListener('mousedown', function(ev){
        if(scale<=1)return;dragging=true;moved=false;startX=ev.clientX-offsetX;startY=ev.clientY-offsetY;renderZoom();ev.preventDefault();
    });
    document.addEventListener('mousemove', function(ev){
        if(!dragging)return;var nextX=ev.clientX-startX,nextY=ev.clientY-startY;if(Math.abs(nextX-offsetX)>2||Math.abs(nextY-offsetY)>2)moved=true;offsetX=nextX;offsetY=nextY;renderZoom();
    });
    document.addEventListener('mouseup', function(){if(!dragging)return;dragging=false;renderZoom();});

    // ESC 关闭
    document.addEventListener('keydown', function(ev){
        if (ev.key === 'Escape' && overlay.style.display === 'block') close();
    });
})();
</script>
@include('work-orders.panel', ['workOrderUser' => $user])
</body>
</html>
