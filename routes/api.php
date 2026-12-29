<?php

use App\Portals\Logistics\Http\Controllers\TongtoolSkuReceiverController;
use App\Portals\Logistics\Http\Controllers\TrackingWebhookController;
use App\Portals\AliExpress\Http\Controllers\ProcurementWebhookController;
use App\Portals\Assistant\Http\Controllers\ReceiveStoreOrderAlertController;
use App\PaymentCollection\ReceiveSnapshotController;
use App\Portals\Uppay\ReceiveDisputesController;
use App\WorkOrders\WorkOrderCallbackController;
use App\Http\Controllers\OrderQueryController;
use App\Http\Middleware\AuthenticateOrderQuery;
use App\Http\Middleware\AuthenticateDingTalkApi;
use App\Http\Controllers\DingTalkApiAuthController;
use App\Portals\Assistant\Http\Controllers\FashionOperationReportController;
use Illuminate\Support\Facades\Route;

Route::post('/aliexpress/webhooks/procurement', ProcurementWebhookController::class)
    ->name('aliexpress.procurement.webhook');

Route::match(['get', 'post'], '/logistics/tongtool-sku', TongtoolSkuReceiverController::class)
    ->name('logistics.tongtool-sku');

Route::post('/logistics/51tracking/webhook', TrackingWebhookController::class)
    ->name('logistics.51tracking.webhook');

Route::post('/integrations/v1/ticket-events', WorkOrderCallbackController::class)
    ->middleware('throttle:120,1')->name('work-orders.callback');

Route::post('/integrations/v1/payment-collection', ReceiveSnapshotController::class)
    ->middleware('throttle:120,1')->name('payment-collection.receive');

Route::post('/integrations/v1/uppay/disputes', ReceiveDisputesController::class)
    ->middleware('throttle:120,1')->name('uppay.disputes.receive');

Route::post('/integrations/v1/assistant/store-order-alert', ReceiveStoreOrderAlertController::class)
    ->middleware('throttle:120,1')->name('assistant.store-order-alert.receive');

Route::get('/v1/order-query/orders', [OrderQueryController::class, 'orders'])
    ->middleware(AuthenticateOrderQuery::class)->name('order-query.orders');

// DingTalk applications exchange an authorization code for an ERP API token.
Route::post('/v1/auth/dingtalk/userid', [DingTalkApiAuthController::class, 'login'])
    ->middleware('throttle:10,1')->name('dingtalk-api.login');
Route::get('/v1/auth/dingtalk/oauth/authorize', [DingTalkApiAuthController::class, 'authorize'])
    ->middleware('throttle:30,1')->name('dingtalk-api.oauth.authorize');
Route::get('/v1/auth/dingtalk/oauth/callback', [DingTalkApiAuthController::class, 'callback'])
    ->middleware('throttle:30,1')->name('dingtalk-api.oauth.callback');
Route::post('/v1/auth/dingtalk/oauth/exchange', [DingTalkApiAuthController::class, 'exchange'])
    ->middleware('throttle:10,1')->name('dingtalk-api.oauth.exchange');
Route::get('/v1/auth/dingtalk/me', [DingTalkApiAuthController::class, 'me'])
    ->middleware(AuthenticateDingTalkApi::class)->name('dingtalk-api.me');

Route::get('/v1/assistant/department-summary', [FashionOperationReportController::class, 'apiDepartmentSummary'])
    ->middleware(AuthenticateDingTalkApi::class)->name('assistant-api.department-summary');
Route::get('/v1/assistant/department-summary/projects', [FashionOperationReportController::class, 'apiDepartmentSummaryProjects'])
    ->middleware(AuthenticateDingTalkApi::class)->name('assistant-api.department-summary.projects');
Route::get('/v1/assistant/department-summary/departments', [FashionOperationReportController::class, 'apiDepartmentSummaryDepartments'])
    ->middleware(AuthenticateDingTalkApi::class)->name('assistant-api.department-summary.departments');
