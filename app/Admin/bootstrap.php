<?php

/**
 * Laravel-admin - admin builder based on Laravel.
 * @author leeqvip <https://github.com/leeqvip>
 *
 * Bootstraper for Admin.
 *
 * Here you can remove builtin form field:
 * Ladmin\Form::forget(['map', 'editor']);
 *
 * Or extend custom form field:
 * Ladmin\Form::extend('php', PHPEditor::class);
 *
 * Or require js and css assets:
 * Admin::css('/packages/prettydocs/css/styles.css');
 * Admin::js('/packages/prettydocs/js/main.js');
 *
 */

Ladmin\Form::forget(['map', 'editor']);

Ladmin\Admin::css('/assets/erp/sidebar-layout.css?v=20261127-1');
Ladmin\Admin::css('/assets/erp/system-font.css?v=20260928-1');
Ladmin\Admin::css('/assets/erp/admin-notifications.css?v=20260929-2');
Ladmin\Admin::css('/assets/erp/admin-navigation.css?v=20260929-1');
Ladmin\Admin::css('/assets/erp/configuration-workspace.css?v=20260928-4');
Ladmin\Admin::css('/assets/erp/organization-workspace.css?v=20261215-4');
Ladmin\Admin::css('/assets/erp/menu-configuration.css?v=20261215-1');
Ladmin\Admin::css('/assets/erp/portal-workspace.css?v=20261215-1');
Ladmin\Admin::css('/assets/erp/interaction-loading-20261011-1.css?v=20261011-3');
// Load scoped styles with the admin shell so PJAX navigation needs no head replacement.
Ladmin\Admin::css(asset('css/erp-account-labels.css').'?v=20261116-1');
Ladmin\Admin::css(asset('css/dingtalk-bindings.css').'?v=20261116-5');
Ladmin\Admin::css(asset('css/dingtalk-companies.css').'?v=20261126-3');
Ladmin\Admin::headerJs('/assets/erp/admin-notifications.js?v=20260929-2');
Ladmin\Admin::js('/assets/erp/organization-workspace.js?v=20261215-1');
Ladmin\Admin::js('/assets/erp/admin-navigation.js?v=20260929-1');
Ladmin\Admin::js('/assets/erp/portal-workspace.js?v=20261209-1');
Ladmin\Admin::js('/assets/erp/portal-home-folders-20261106-1.js?v=20261106-2');
Ladmin\Admin::js('/assets/erp/interaction-loading-20261011-1.js?v=20261012-1');
Ladmin\Admin::css('/assets/erp/session-status.css?v=2');
Ladmin\Admin::js('/assets/erp/session-status.js?v=2');
// Feature scripts live outside the PJAX fragment in the admin layout.
// Register once with the shell so the first sidebar visit can initialize them.
Ladmin\Admin::js(asset('js/erp-account-labels.js').'?v=20261116-2');
Ladmin\Admin::js(asset('js/dingtalk-directory.js').'?v=20261217-1');
Ladmin\Admin::js(asset('js/dingtalk-bindings.js').'?v=20261116-2');
Ladmin\Admin::js(asset('js/dingtalk-companies.js').'?v=20261217-1');
Ladmin\Admin::css(asset('css/account-company-assignment.css').'?v=20261119-1');
Ladmin\Admin::js(asset('js/account-company-assignment.js').'?v=20261119-1');
app(\App\Services\AdminWatermarkService::class)->registerForCurrentAdministrator();

Ladmin\Admin::css(asset('css/account-transfer.css').'?v=20261121-1');
Ladmin\Admin::js(asset('js/account-transfer.js').'?v=20261121-1');
Ladmin\Admin::css(asset('css/frontend-list-template.css').'?v=20261124-20');
Ladmin\Admin::js(asset('js/frontend-list-template.js').'?v=20261124-20');
