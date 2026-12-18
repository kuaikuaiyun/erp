<?php

use App\Portals\AliExpress\Http\Controllers\ProcurementConfigurationController;
use App\Portals\AliExpress\Http\Controllers\ProcurementQueueController;
use App\Portals\AliExpress\Http\Controllers\PurchaseController;
use App\Portals\AliExpress\Http\Controllers\RelatedSkuOrdersController;
use App\Portals\AliExpress\Http\Controllers\SelectionPoolController;
use App\Portals\Operation\Http\Controllers\OperationAliExpressProductLibraryController;
use Illuminate\Support\Facades\Route;

Route::prefix('operation/overseas-catalog')->name('operation.aliexpress-product-library.')
    ->controller(OperationAliExpressProductLibraryController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('media/{token}', 'image')->where('token', '[A-Za-z0-9_-]+')->name('image');
        Route::get('{product}/{mode}', 'dialog')->whereNumber('product')->whereIn('mode', ['detail', 'publish'])->name('dialog');
        Route::post('{product}/preview', 'preview')->whereNumber('product')->name('preview');
        Route::post('{product}/review', 'review')->whereNumber('product')->name('review');
        Route::post('{product}/shopify', 'shopify')->whereNumber('product')->name('shopify');
    });

Route::prefix('aliexpress')->name('aliexpress.')->group(function (): void {
    Route::get('selection', [SelectionPoolController::class, 'browse'])->name('selection.browse');
    Route::get('selection/manage', [SelectionPoolController::class, 'index'])->name('selection.index');
    Route::get('selection/manage/lookup', [SelectionPoolController::class, 'lookup'])->name('selection.lookup');
    Route::get('selection/manage/variants', [SelectionPoolController::class, 'variants'])->name('selection.variants');
    Route::get('selection/manage/create', [SelectionPoolController::class, 'create'])->name('selection.create');
    Route::post('selection/manage', [SelectionPoolController::class, 'store'])->name('selection.store');
    Route::get('selection/manage/{product}/edit', [SelectionPoolController::class, 'edit'])->whereNumber('product')->name('selection.edit');
    Route::put('selection/manage/{product}', [SelectionPoolController::class, 'update'])->whereNumber('product')->name('selection.update');
    Route::delete('selection/manage/{product}', [SelectionPoolController::class, 'destroy'])->whereNumber('product')->name('selection.destroy');
    Route::get('procurement', [ProcurementQueueController::class, 'index'])->name('procurement.index');
    Route::get('procurement/pending-count', [ProcurementQueueController::class, 'pendingCount'])->name('procurement.pending-count');
    Route::get('procurement/statuses', [ProcurementQueueController::class, 'statuses'])->name('procurement.statuses');
    Route::post('procurement/{item}/preview', [PurchaseController::class, 'preview'])->whereNumber('item')->name('procurement.preview');
    Route::post('procurement/{item}/purchase', [PurchaseController::class, 'store'])->whereNumber('item')->name('procurement.purchase');
    Route::post('procurement/orders/{order}/items/{line}/preview', [PurchaseController::class, 'previewSource'])
        ->whereNumber(['order', 'line'])->name('procurement.source-preview');
    Route::post('procurement/orders/{order}/items/{line}/purchase', [PurchaseController::class, 'storeSource'])
        ->whereNumber(['order', 'line'])->name('procurement.source-purchase');
    Route::get('procurement/sku/{sku}/orders', [RelatedSkuOrdersController::class, 'index'])->whereNumber('sku')->name('procurement.sku-orders');

    Route::prefix('configuration')->name('configuration.')->controller(ProcurementConfigurationController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('application/edit', 'applicationForm')->name('application.edit');
        Route::put('application', 'saveApplication')->name('application.update');
        Route::get('accounts/create', 'accountForm')->name('accounts.create');
        Route::post('accounts', 'saveAccount')->name('accounts.store');
        Route::get('accounts/{account}/edit', 'accountForm')->whereNumber('account')->name('accounts.edit');
        Route::put('accounts/{account}', 'saveAccount')->whereNumber('account')->name('accounts.update');
    });
});
