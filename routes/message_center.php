<?php

use App\Portal\Http\Controllers\MessageCenterController;
use Illuminate\Support\Facades\Route;

Route::prefix('message-center')->name('message-center.')->controller(MessageCenterController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('/feed', 'feed')->name('feed');
    Route::get('/recipients', 'recipients')->name('recipients');
    Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
    Route::post('/store-order-alerts/read', 'readStoreOrderAlerts')->name('store-order-alerts.read');
    Route::post('/{message}/read', 'read')->whereNumber('message')->name('read');
    Route::post('/{message}/process', 'process')->whereNumber('message')->name('process');
    Route::post('/{message}/assign', 'assign')->whereNumber('message')->middleware('throttle:10,1')->name('assign');
    Route::get('/{message}/images/{image}', 'image')->whereNumber(['message', 'image'])->name('image');
});
