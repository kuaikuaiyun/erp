<?php

use App\Portals\Uppay\RiskExchangeController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/uppay/ye-risk')->controller(RiskExchangeController::class)->group(function (): void {
    Route::get('batches', 'head');
    Route::post('batches/{period}', 'publish')->whereIn('period', ['10', '20', '30', '60', '90']);
    Route::get('display', 'displayHead');
    Route::post('display/orders', 'publishOrders')->name('uppay.risk.orders.store');
    Route::post('display/{period}', 'publishDisplay')->whereIn('period', ['10', '20', '30', '60', '90']);
});
