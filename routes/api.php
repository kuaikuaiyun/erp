<?php

use App\Portals\Logistics\Http\Controllers\TongtoolSkuReceiverController;
use App\PaymentCollection\ReceiveSnapshotController;
use App\WorkOrders\WorkOrderCallbackController;
use Illuminate\Support\Facades\Route;

Route::match(['get', 'post'], '/logistics/tongtool-sku', TongtoolSkuReceiverController::class)
    ->name('logistics.tongtool-sku');

Route::post('/integrations/v1/ticket-events', WorkOrderCallbackController::class)
    ->middleware('throttle:120,1')->name('work-orders.callback');

Route::post('/integrations/v1/payment-collection', ReceiveSnapshotController::class)
    ->middleware('throttle:120,1')->name('payment-collection.receive');
