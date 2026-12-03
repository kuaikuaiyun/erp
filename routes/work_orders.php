<?php

use App\WorkOrders\WorkOrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('work-orders')->name('work-orders.')->controller(WorkOrderController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('/badge', 'badge')->name('badge');
    Route::post('/', 'store')->name('store');
    Route::get('/{order}', 'show')->whereNumber('order')->name('show');
    Route::post('/{order}/reviews', 'review')->whereNumber('order')->name('review');
    Route::post('/{order}/deliveries/{event}/retry', 'retry')->whereNumber(['order', 'event'])->name('retry');
    Route::get('/{order}/events/{event}/attachments/{file}', 'image')
        ->whereNumber(['order', 'event'])->whereUuid('file')->name('image');
});
