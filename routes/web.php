<?php

use App\Http\Middleware\MonitorPaymentPerformance;
use App\Http\Controllers\AiProductPlacementTrackingController;
use App\PaymentCollection\PortalDashboardController;
use App\Portal\Http\Controllers\AbnormalOrderController;
use App\Portal\Http\Controllers\InternalMessageController;
use App\Portal\Http\Controllers\InternalMessagePreviewController;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portal\Http\Controllers\PortalMenuConfigurationController;
use App\Portals\Aikaipin\Http\Controllers\ProductLibraryController;
use App\Portals\Aikaipin\Http\Controllers\ProductOrderStatisticsController;
use App\Portals\AiProducts\Http\Controllers\AiProductController;
use App\Portals\Assistant\Http\Controllers\AccountOpeningReviewController;
use App\Portals\Assistant\Http\Controllers\AccountStoreTransferReviewController;
use App\Portals\Assistant\Http\Controllers\AdvertisingAccountAuthorizationReviewController;
use App\Portals\Assistant\Http\Controllers\AdvertisingAgencyController;
use App\Portals\Assistant\Http\Controllers\AdvertisingAccountController;
use App\Portals\Assistant\Http\Controllers\AdvertisingMediaController;
use App\Portals\Assistant\Http\Controllers\AdvertisingRechargeReviewController;
use App\Portals\Assistant\Http\Controllers\AdvertisingSpendAnalysisController;
use App\Portals\Assistant\Http\Controllers\AdvertisingSpendSummaryController;
use App\Portals\Assistant\Http\Controllers\AppLovinAccountStatisticsController;
use App\Portals\Assistant\Http\Controllers\AppLovinPerformanceReportController;
use App\Portals\Assistant\Http\Controllers\AppLovinSpendReviewController;
use App\Portals\Assistant\Http\Controllers\AssistantProjectController;
use App\Portals\Assistant\Http\Controllers\AssistantWebsiteSystemController;
use App\Portals\Assistant\Http\Controllers\DailyReportDepartmentSettingController;
use App\Portals\Assistant\Http\Controllers\DomainStoreController;
use App\Portals\Assistant\Http\Controllers\DomainStoreV2Controller;
use App\Portals\Assistant\Http\Controllers\DomainStoreTeamController;
use App\Portals\Assistant\Http\Controllers\FashionAdvertisingReviewController;
use App\Portals\Assistant\Http\Controllers\FashionAppLovinPerformanceReportController;
use App\Portals\Assistant\Http\Controllers\FashionOperationReportController;
use App\Portals\Assistant\Http\Controllers\FashionStoreAnalyticsController;
use App\Portals\Assistant\Http\Controllers\MailboxVerificationCodeController;
use App\Portals\Assistant\Http\Controllers\MailboxAccountController;
use App\Portals\Assistant\Http\Controllers\OperationReportDashboardController;
use App\Portals\Assistant\Http\Controllers\OperationDashboardDepartmentScopeController;
use App\Portals\Assistant\Http\Controllers\OperationReportReviewController;
use App\Portals\Assistant\Http\Controllers\OperationMiscFeeController;
use App\Portals\Assistant\Http\Controllers\OperationManualController;
use App\Portals\Assistant\Http\Controllers\PurchaseRenewalReviewController;
use App\Portals\Assistant\Http\Controllers\ShoplineRenewalReviewController;
use App\Portals\Assistant\Http\Controllers\ShopifyAnalyticsController;
use App\Portals\Assistant\Http\Controllers\StoreLaunchReviewController;
use App\Portals\Assistant\Http\Controllers\StoreEmailPurchaseReminderController;
use App\Portals\Fashion\Http\Controllers\AdvertisingExpenseController;
use App\Portals\Fashion\Http\Controllers\AppLovinSpendController as FashionAppLovinSpendController;
use App\Portals\Fashion\Http\Controllers\PerformanceReportController;
use App\Portals\Fashion\Http\Controllers\StoreController as FashionStoreController;
use App\Portals\Fashion\OperationProjectCatalog;
use App\Portals\FashionLogistics\Http\Controllers\FashionOrderController;
use App\Portals\FashionLogistics\Http\Controllers\ShoplineOrderController;
use App\Portals\FashionLogistics\Http\Controllers\NbcOrderController;
use App\Portals\Logistics\Http\Controllers\AbnormalSkuController;
use App\Portals\Logistics\Http\Controllers\LogisticsOrderController;
use App\Portals\Logistics\Http\Controllers\PayPalDisputeAnalysisController;
use App\Portals\Logistics\Http\Controllers\PayPalImportController;
use App\Portals\Logistics\Http\Controllers\PayPalRiskController;
use App\Portals\Logistics\Http\Controllers\ProductStatisticsController;
use App\Portals\Logistics\Http\Controllers\ShopifyStoreController;
use App\Portals\Logistics\Http\Controllers\ShopifyWebhookController;
use App\Portals\Logistics\Http\Controllers\WarehouseProductStatisticsController;
use App\Portals\Logistics\Http\Controllers\WarehouseWeightExceptionController;
use App\Portals\Operation\Http\Controllers\AppLovinSpendController;
use App\Portals\Operation\Http\Controllers\DailySubmissionController;
use App\Portals\Operation\Http\Controllers\OperationAiProductLibraryController;
use App\Portals\Operation\Http\Controllers\OperationDomainStoreController;
use App\Portals\Operation\Http\Controllers\OperationReportController;
use App\Portals\OperationTasks\Http\Controllers\OperationTaskController;
use App\Portals\DanbaoGeneral\Http\Controllers\PlacementLinkReviewController;
use App\Portals\Payment\Http\Controllers\PaymentPortalController;
use App\Portals\ProductRequests\Http\Controllers\ProductRequestController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/review_center.php';
require __DIR__.'/asset_manager.php';
require __DIR__.'/assistant_assets.php';
require __DIR__.'/aliexpress.php';
require __DIR__.'/work_orders.php';
require __DIR__.'/message_center.php';

Route::get('/fashion/advertising-expenses', [AdvertisingExpenseController::class, 'index'])->name('fashion.advertising-expenses.index');
Route::get('/fashion/applovin-spends', [FashionAppLovinSpendController::class, 'index'])->name('fashion.applovin-spends.index');
Route::get('/fashion/applovin-spends/pending-count', [FashionAppLovinSpendController::class, 'pendingCount'])->name('fashion.applovin-spends.pending-count');
Route::post('/fashion/applovin-spends/screenshot', [FashionAppLovinSpendController::class, 'uploadScreenshot'])->name('fashion.applovin-spends.screenshot.upload');
Route::post('/fashion/applovin-spends/risk-note', [FashionAppLovinSpendController::class, 'saveRiskNote'])->name('fashion.applovin-spends.risk-note.save');
Route::post('/fashion/applovin-spends/attachment-status', [FashionAppLovinSpendController::class, 'saveAttachmentStatus'])->name('fashion.applovin-spends.attachment-status.save');
Route::get('/fashion/applovin-spends/screenshots/{screenshot}', [FashionAppLovinSpendController::class, 'screenshot'])->whereNumber('screenshot')->name('fashion.applovin-spends.screenshot');
Route::get('/fashion/applovin-account-statistics', [AppLovinAccountStatisticsController::class, 'index'])->name('fashion.applovin-account-statistics.index');
Route::get('/fashion/applovin-account-statistics/accounts', [AppLovinAccountStatisticsController::class, 'spendBand'])->name('fashion.applovin-account-statistics.spend-band');
Route::get('/fashion/applovin-account-statistics/{operator}', [AppLovinAccountStatisticsController::class, 'show'])->whereNumber('operator')->name('fashion.applovin-account-statistics.show');
Route::get('/fashion/applovin-performance-reports', [FashionAppLovinPerformanceReportController::class, 'index'])->defaults('operation_project', 'fuzhuang')->name('fashion.applovin-performance-reports.index');
Route::get('/fashion/performance-report', [PerformanceReportController::class, 'index'])->name('fashion.performance-report.index');
Route::get('/fashion/performance-report/orders', [PerformanceReportController::class, 'orders'])->name('fashion.performance-report.orders');
Route::get('/fashion/stores', [FashionStoreController::class, 'index'])->name('fashion.stores.index');
Route::get('/fashion/payment-dashboard', [PortalDashboardController::class, 'index'])
    ->defaults('operation_project', 'fuzhuang')->name('fashion.payment-dashboard.index');
Route::get('/danbao-general/payment-dashboard', [PortalDashboardController::class, 'index'])
    ->defaults('operation_project', 'danbao-general')->name('danbao-general.payment-dashboard.index');
Route::get('/operation/payment-dashboard', [PortalDashboardController::class, 'index'])
    ->defaults('operation_project', 'yunying')->name('operation.payment-dashboard.index');
Route::post('/fashion/stores/{store}/order-sync', [FashionStoreController::class, 'startOrderSync'])->whereNumber('store')->name('fashion.stores.order-sync.start');
Route::get('/fashion/stores/{store}/order-sync', [FashionStoreController::class, 'orderSyncStatus'])->whereNumber('store')->name('fashion.stores.order-sync.status');
Route::patch('/fashion/stores/{store}/xshoppy-credentials', [FashionStoreController::class, 'updateCredentials'])->whereNumber('store')->name('fashion.stores.credentials.update');
Route::get('/fashion-logistics/orders', [FashionOrderController::class, 'index'])->name('fashion-logistics.orders.index');
Route::post('/fashion-logistics/orders/export', [FashionOrderController::class, 'index'])->name('fashion-logistics.orders.export');
Route::get('/fashion-logistics/orders/test-api/{store}', [FashionOrderController::class, 'testApi'])->whereNumber('store')->name('fashion-logistics.orders.test-api');
Route::get('/fashion-logistics/orders/{order}', [FashionOrderController::class, 'show'])->whereNumber('order')->name('fashion-logistics.orders.show');
Route::get('/fashion-logistics/shopline-orders', [ShoplineOrderController::class, 'index'])->name('fashion-logistics.shopline-orders.index');
Route::post('/fashion-logistics/shopline-orders/export', [ShoplineOrderController::class, 'index'])->name('fashion-logistics.shopline-orders.export');
Route::get('/fashion-logistics/shopline-orders/sync-status', [ShoplineOrderController::class, 'syncStatus'])->name('fashion-logistics.shopline-orders.sync-status');
Route::get('/fashion-logistics/shopline-orders/shard-status', [ShoplineOrderController::class, 'shardStatus'])->name('fashion-logistics.shopline-orders.shard-status');
Route::get('/fashion-logistics/shopline-orders/{order}', [ShoplineOrderController::class, 'show'])->whereNumber('order')->name('fashion-logistics.shopline-orders.show');
Route::get('/fashion-logistics/nbc-orders', [NbcOrderController::class, 'index'])->name('fashion-logistics.nbc-orders.index');
Route::post('/fashion-logistics/nbc-orders/export', [NbcOrderController::class, 'index'])->name('fashion-logistics.nbc-orders.export');
Route::get('/fashion-logistics/nbc-orders/sync-status', [NbcOrderController::class, 'syncStatus'])->name('fashion-logistics.nbc-orders.sync-status');
Route::get('/fashion-logistics/nbc-orders/{order}', [NbcOrderController::class, 'show'])->whereNumber('order')->name('fashion-logistics.nbc-orders.show');
Route::post('/fashion/advertising-expenses', [AdvertisingExpenseController::class, 'store'])->name('fashion.advertising-expenses.store');
Route::put('/fashion/advertising-expenses/{report}', [AdvertisingExpenseController::class, 'update'])->name('fashion.advertising-expenses.update');
Route::delete('/fashion/advertising-expenses/{report}', [AdvertisingExpenseController::class, 'destroy'])->name('fashion.advertising-expenses.destroy');
Route::get('/fashion/advertising-expenses/screenshots/{type}/{entry}', [AdvertisingExpenseController::class, 'screenshot'])->whereIn('type', ['performance', 'advertising'])->whereNumber('entry')->name('fashion.advertising-expenses.screenshot');

foreach (OperationProjectCatalog::all() as $operationPortalCode => $operationProject) {
    if ($operationPortalCode === 'fuzhuang') {
        continue;
    }
    Route::prefix($operationProject['path'])->name($operationProject['route'].'.')->group(function () use ($operationPortalCode): void {
        Route::get('/advertising-expenses', [AdvertisingExpenseController::class, 'index'])->defaults('operation_project', $operationPortalCode)->name('advertising-expenses.index');
        Route::post('/advertising-expenses', [AdvertisingExpenseController::class, 'store'])->defaults('operation_project', $operationPortalCode)->name('advertising-expenses.store');
        Route::put('/advertising-expenses/{report}', [AdvertisingExpenseController::class, 'update'])->defaults('operation_project', $operationPortalCode)->name('advertising-expenses.update');
        Route::delete('/advertising-expenses/{report}', [AdvertisingExpenseController::class, 'destroy'])->defaults('operation_project', $operationPortalCode)->name('advertising-expenses.destroy');
        Route::get('/advertising-expenses/screenshots/{type}/{entry}', [AdvertisingExpenseController::class, 'screenshot'])->defaults('operation_project', $operationPortalCode)->whereIn('type', ['performance', 'advertising'])->whereNumber('entry')->name('advertising-expenses.screenshot');
        Route::get('/performance-report', [PerformanceReportController::class, 'index'])->defaults('operation_project', $operationPortalCode)->name('performance-report.index');
        Route::get('/performance-report/orders', [PerformanceReportController::class, 'orders'])->defaults('operation_project', $operationPortalCode)->name('performance-report.orders');
        Route::get('/applovin-performance-reports', [FashionAppLovinPerformanceReportController::class, 'index'])->defaults('operation_project', $operationPortalCode)->name('applovin-performance-reports.index');
        Route::get('/stores', [FashionStoreController::class, 'index'])->defaults('operation_project', $operationPortalCode)->name('stores.index');
        Route::post('/stores/{store}/order-sync', [FashionStoreController::class, 'startOrderSync'])->defaults('operation_project', $operationPortalCode)->whereNumber('store')->name('stores.order-sync.start');
        Route::get('/stores/{store}/order-sync', [FashionStoreController::class, 'orderSyncStatus'])->defaults('operation_project', $operationPortalCode)->whereNumber('store')->name('stores.order-sync.status');
        Route::patch('/stores/{store}/xshoppy-credentials', [FashionStoreController::class, 'updateCredentials'])->defaults('operation_project', $operationPortalCode)->whereNumber('store')->name('stores.credentials.update');
    });
}

Route::prefix('danbao-general/ai-product-reference')
    ->name('danbao-general.ai-product-reference.')
    ->group(function (): void {
        $defaults = static fn ($route) => $route->defaults('library_portal', 'danbao-general')
            ->defaults('library_route_prefix', 'danbao-general.ai-product-reference');

        $defaults(Route::get('/', [OperationAiProductLibraryController::class, 'index']))->name('index');
        $defaults(Route::get('/leaders', [OperationAiProductLibraryController::class, 'leaders']))->name('leaders');
        $defaults(Route::post('/leaders', [OperationAiProductLibraryController::class, 'updateLeader']))->name('leaders.update');
        $defaults(Route::get('/placement-evaluations', [AiProductPlacementTrackingController::class, 'operationIndex']))->name('placement-evaluations.index');
        $defaults(Route::get('/placement-trackings/{tracking}', [AiProductPlacementTrackingController::class, 'showOperation'])->whereNumber('tracking'))->name('placement-trackings.show');
        $defaults(Route::put('/placement-trackings/{tracking}', [AiProductPlacementTrackingController::class, 'update'])->whereNumber('tracking'))->name('placement-trackings.update');
        $defaults(Route::match(['GET', 'PUT'], '/{product}/assignments', [OperationAiProductLibraryController::class, 'assignments'])->whereNumber('product'))->name('assignments');
        $defaults(Route::get('/{product}/push-members', [OperationAiProductLibraryController::class, 'pushMembers'])->whereNumber('product'))->name('push-members');
        $defaults(Route::post('/{product}/push-members', [OperationAiProductLibraryController::class, 'pushToMembers'])->whereNumber('product'))->name('push-members.store');
        $defaults(Route::get('/{product}/publish', [OperationAiProductLibraryController::class, 'publishForm'])->whereNumber('product'))->name('publish.form');
        $defaults(Route::post('/{product}/publish', [OperationAiProductLibraryController::class, 'publish'])->whereNumber('product'))->name('publish');
        $defaults(Route::get('/{product}/detail', [OperationAiProductLibraryController::class, 'detail'])->whereNumber('product'))->name('detail');
        $defaults(Route::get('/{product}/images/{imageIndex}', [OperationAiProductLibraryController::class, 'image'])->whereNumber('product')->whereNumber('imageIndex'))->name('images.show');
        $defaults(Route::get('/{product}/package', [OperationAiProductLibraryController::class, 'downloadPackage'])->whereNumber('product'))->name('package.download');
        $defaults(Route::get('/{product}/reference-preview', [OperationAiProductLibraryController::class, 'referencePreview'])->whereNumber('product'))->name('reference-preview');
        $defaults(Route::get('/{product}/reference-preview/content', [OperationAiProductLibraryController::class, 'referencePreviewContent'])->whereNumber('product'))->name('reference-preview.content');
        $defaults(Route::post('/reference-videos/upload', [OperationAiProductLibraryController::class, 'uploadReferenceVideoFromLibrary']))->name('reference-videos.upload');
        $defaults(Route::post('/{product}/reference-videos', [OperationAiProductLibraryController::class, 'uploadReferenceVideo'])->whereNumber('product'))->name('reference-videos.upload.by-product');
        $defaults(Route::get('/{product}/reference-videos/{video}/preview', [OperationAiProductLibraryController::class, 'previewReferenceVideo'])->whereNumber('product')->whereNumber('video'))->name('reference-videos.preview');
        $defaults(Route::get('/{product}/reference-videos/{video}/download', [OperationAiProductLibraryController::class, 'downloadReferenceVideo'])->whereNumber('product')->whereNumber('video'))->name('reference-videos.download');
        $defaults(Route::get('/{product}/placement-evaluations', [OperationAiProductLibraryController::class, 'placementEvaluationForm'])->whereNumber('product'))->name('placement-evaluations.form');
        $defaults(Route::get('/{product}/placement-evaluations/material-videos', [OperationAiProductLibraryController::class, 'searchPlacementMaterialVideos'])->whereNumber('product'))->name('placement-evaluations.material-videos');
        $defaults(Route::post('/{product}/placement-evaluations', [OperationAiProductLibraryController::class, 'storePlacementEvaluation'])->whereNumber('product'))->name('placement-evaluations.store');
        $defaults(Route::get('/placement-evaluations/{evaluation}/records/{record}/video', [OperationAiProductLibraryController::class, 'placementEvaluationVideo'])->whereNumber('evaluation')->whereNumber('record'))->name('placement-evaluations.video');
    });

Route::get('/danbao-general/existing-product-link-submissions', [PlacementLinkReviewController::class, 'existingOperationIndex'])->name('danbao-general.existing-product-link-submissions.index');
Route::post('/danbao-general/existing-product-link-submissions', [PlacementLinkReviewController::class, 'existingOperationStore'])->name('danbao-general.existing-product-link-submissions.store');

Route::prefix('danbao-general/placement-link-submissions')
    ->name('danbao-general.placement-link-submissions.')
    ->group(function (): void {
        Route::get('/', [PlacementLinkReviewController::class, 'operationIndex'])->name('index');
        Route::post('/', [PlacementLinkReviewController::class, 'operationStore'])->name('store');
        Route::get('/product-skus', [PlacementLinkReviewController::class, 'productSkuIndex'])->name('product-skus.index');
        Route::put('/{submission}', [PlacementLinkReviewController::class, 'operationUpdate'])->whereNumber('submission')->name('update');
        Route::delete('/{submission}', [PlacementLinkReviewController::class, 'operationDestroy'])->whereNumber('submission')->name('destroy');
        Route::get('/{submission}/review-image', [PlacementLinkReviewController::class, 'reviewImage'])->whereNumber('submission')->name('review-image');
        Route::get('/{submission}/product-image/{slot}', [PlacementLinkReviewController::class, 'productImage'])->whereNumber('submission')->whereNumber('slot')->name('product-image');
    });

Route::prefix('danbao-review/placement-link-reviews')
    ->name('danbao-review.placement-link-reviews.')
    ->group(function (): void {
        Route::get('/', [PlacementLinkReviewController::class, 'reviewIndex'])->name('index');
        Route::get('/product-skus', [PlacementLinkReviewController::class, 'productSkuIndex'])->name('product-skus.index');
        Route::post('/{submission}/approve', [PlacementLinkReviewController::class, 'approve'])->whereNumber('submission')->name('approve');
        Route::post('/{submission}/reject', [PlacementLinkReviewController::class, 'reject'])->whereNumber('submission')->name('reject');
        Route::get('/{submission}/review-image', [PlacementLinkReviewController::class, 'reviewImage'])->whereNumber('submission')->name('review-image');
        Route::get('/{submission}/product-image/{slot}', [PlacementLinkReviewController::class, 'productImage'])->whereNumber('submission')->whereNumber('slot')->name('product-image');
    });

Route::get('/', [PortalEntryController::class, 'root'])->middleware([MonitorPaymentPerformance::class])->name('portal.root');
Route::get('/management/menus', [PortalMenuConfigurationController::class, 'index'])->name('portal.menus.index');
Route::post('/management/menus/order', [PortalMenuConfigurationController::class, 'saveOrder'])->name('portal.menus.order');
Route::get('/internal-messages', [InternalMessageController::class, 'index'])->name('internal-messages.index');
Route::get('/abnormal-orders', [AbnormalOrderController::class, 'index'])->name('abnormal-orders.index');
Route::get('/api/operation/abnormal-orders/pending-count', [AbnormalOrderController::class, 'pendingCount'])->name('operation.abnormal-orders.pending-count');
Route::patch('/abnormal-orders/{order}/status', [AbnormalOrderController::class, 'updateStatus'])->whereNumber('order')->name('abnormal-orders.status');
Route::post('/abnormal-orders/{order}/notify', [AbnormalOrderController::class, 'notify'])->whereNumber('order')->name('abnormal-orders.notify');
Route::post('/internal-messages', [InternalMessageController::class, 'store'])->name('internal-messages.store');
Route::get('/internal-messages/unread', [InternalMessageController::class, 'unread'])->name('internal-messages.unread');
Route::post('/internal-messages/{message}/read', [InternalMessageController::class, 'markRead'])->whereNumber('message')->name('internal-messages.read');
Route::get('/internal-messages/{message}/images/{image}', [InternalMessageController::class, 'image'])->whereNumber(['message', 'image'])->name('internal-messages.images.show');
Route::get('/operation/internal-messages', [InternalMessageController::class, 'receivedIndex'])->name('operation.internal-messages.index');
if (app()->environment('local', 'testing') && class_exists(InternalMessagePreviewController::class)) {
    Route::get('/operation/internal-messages/preview', InternalMessagePreviewController::class)->name('operation.internal-messages.preview');
}
Route::post('/operation/internal-messages/{message}/process', [InternalMessageController::class, 'markProcessed'])->whereNumber('message')->name('operation.internal-messages.process');
Route::post('/operation/internal-messages/listing-tasks/{task}/assign', [InternalMessageController::class, 'assignListingTask'])->whereNumber('task')->name('operation.internal-messages.listing-tasks.assign');
Route::get('/api/operation/internal-messages/pending-count', [InternalMessageController::class, 'pendingCount'])->name('operation.internal-messages.pending-count');
Route::get('/domain-stores', [DomainStoreController::class, 'index'])->name('assistant.domain-stores.index');
Route::get('/domain-stores-v2', DomainStoreV2Controller::class)->name('assistant.domain-stores-v2.index');
Route::get('/domain-stores/teams', [DomainStoreTeamController::class, 'index'])->name('assistant.domain-stores.teams');
Route::post('/domain-stores/teams', [DomainStoreTeamController::class, 'update'])->name('assistant.domain-stores.teams.update');
Route::get('/advertising-media', [AdvertisingMediaController::class, 'index'])->name('assistant.advertising-media.index');
Route::post('/advertising-media', [AdvertisingMediaController::class, 'store'])->name('assistant.advertising-media.store');
Route::patch('/advertising-media/{advertisingMedium}', [AdvertisingMediaController::class, 'update'])->name('assistant.advertising-media.update');
Route::patch('/advertising-media/{advertisingMedium}/toggle', [AdvertisingMediaController::class, 'toggle'])->name('assistant.advertising-media.toggle');
Route::delete('/advertising-media/{advertisingMedium}', [AdvertisingMediaController::class, 'destroy'])->name('assistant.advertising-media.destroy');
Route::get('/assistant/operation-manuals', [OperationManualController::class, 'index'])->name('assistant.operation-manuals.index');
Route::get('/assistant/operation-manuals/{manual}', [OperationManualController::class, 'show'])->whereNumber('manual')->name('assistant.operation-manuals.show');
Route::post('/assistant/operation-manuals', [OperationManualController::class, 'store'])->name('assistant.operation-manuals.store');
Route::put('/assistant/operation-manuals/{manual}', [OperationManualController::class, 'update'])->whereNumber('manual')->name('assistant.operation-manuals.update');
Route::delete('/assistant/operation-manuals/{manual}', [OperationManualController::class, 'destroy'])->whereNumber('manual')->name('assistant.operation-manuals.destroy');
Route::get('/operation/operation-manuals', [OperationManualController::class, 'index'])->name('operation.operation-manuals.index');
Route::get('/operation/operation-manuals/{manual}', [OperationManualController::class, 'show'])->whereNumber('manual')->name('operation.operation-manuals.show');
Route::post('/operation/operation-manuals', [OperationManualController::class, 'store'])->name('operation.operation-manuals.store');
Route::put('/operation/operation-manuals/{manual}', [OperationManualController::class, 'update'])->whereNumber('manual')->name('operation.operation-manuals.update');
Route::delete('/operation/operation-manuals/{manual}', [OperationManualController::class, 'destroy'])->whereNumber('manual')->name('operation.operation-manuals.destroy');
Route::get('/procurement/operation-manuals', [OperationManualController::class, 'index'])->name('procurement.operation-manuals.index');
Route::get('/procurement/operation-manuals/{manual}', [OperationManualController::class, 'show'])->whereNumber('manual')->name('procurement.operation-manuals.show');
Route::post('/procurement/operation-manuals', [OperationManualController::class, 'store'])->name('procurement.operation-manuals.store');
Route::put('/procurement/operation-manuals/{manual}', [OperationManualController::class, 'update'])->whereNumber('manual')->name('procurement.operation-manuals.update');
Route::delete('/procurement/operation-manuals/{manual}', [OperationManualController::class, 'destroy'])->whereNumber('manual')->name('procurement.operation-manuals.destroy');
Route::get('/warehouse/operation-manuals', [OperationManualController::class, 'index'])->name('warehouse.operation-manuals.index');
Route::get('/warehouse/operation-manuals/{manual}', [OperationManualController::class, 'show'])->whereNumber('manual')->name('warehouse.operation-manuals.show');
Route::post('/warehouse/operation-manuals', [OperationManualController::class, 'store'])->name('warehouse.operation-manuals.store');
Route::put('/warehouse/operation-manuals/{manual}', [OperationManualController::class, 'update'])->whereNumber('manual')->name('warehouse.operation-manuals.update');
Route::delete('/warehouse/operation-manuals/{manual}', [OperationManualController::class, 'destroy'])->whereNumber('manual')->name('warehouse.operation-manuals.destroy');
Route::get('/advertising-agencies', [AdvertisingAgencyController::class, 'index'])->name('assistant.advertising-agencies.index');
Route::post('/advertising-agencies', [AdvertisingAgencyController::class, 'store'])->name('assistant.advertising-agencies.store');
Route::patch('/advertising-agencies/{advertisingAgency}', [AdvertisingAgencyController::class, 'update'])->name('assistant.advertising-agencies.update');
Route::patch('/advertising-agencies/{advertisingAgency}/toggle', [AdvertisingAgencyController::class, 'toggle'])->name('assistant.advertising-agencies.toggle');
Route::delete('/advertising-agencies/{advertisingAgency}', [AdvertisingAgencyController::class, 'destroy'])->name('assistant.advertising-agencies.destroy');
Route::get('/advertising-accounts', [AdvertisingAccountController::class, 'index'])->name('assistant.advertising-accounts.index');
Route::post('/advertising-accounts', [AdvertisingAccountController::class, 'store'])->name('assistant.advertising-accounts.store');
Route::delete('/advertising-accounts/batch-delete', [AdvertisingAccountController::class, 'destroyBatch'])->name('assistant.advertising-accounts.destroy-batch');
Route::put('/advertising-accounts/{assistantAdvertisingAccount}', [AdvertisingAccountController::class, 'update'])->name('assistant.advertising-accounts.update');
Route::delete('/advertising-accounts/{assistantAdvertisingAccount}', [AdvertisingAccountController::class, 'destroy'])->name('assistant.advertising-accounts.destroy');
Route::get('/advertising-accounts/export', [AdvertisingAccountController::class, 'export'])->name('assistant.advertising-accounts.export');
Route::get('/advertising-accounts/import-template', [AdvertisingAccountController::class, 'importTemplate'])->name('assistant.advertising-accounts.import-template');
Route::post('/advertising-accounts/import', [AdvertisingAccountController::class, 'import'])->name('assistant.advertising-accounts.import');
Route::get('/assistant-projects', [AssistantProjectController::class, 'index'])->name('assistant.projects.index');
Route::post('/assistant-projects', [AssistantProjectController::class, 'store'])->name('assistant.projects.store');
Route::patch('/assistant-projects/{project}', [AssistantProjectController::class, 'update'])->name('assistant.projects.update');
Route::patch('/assistant-projects/{project}/toggle', [AssistantProjectController::class, 'toggle'])->name('assistant.projects.toggle');
Route::delete('/assistant-projects/{project}', [AssistantProjectController::class, 'destroy'])->name('assistant.projects.destroy');
Route::get('/assistant-website-systems', [AssistantWebsiteSystemController::class, 'index'])->name('assistant.website-systems.index');
Route::post('/assistant-website-systems', [AssistantWebsiteSystemController::class, 'store'])->name('assistant.website-systems.store');
Route::patch('/assistant-website-systems/{websiteSystem}', [AssistantWebsiteSystemController::class, 'update'])->name('assistant.website-systems.update');
Route::patch('/assistant-website-systems/{websiteSystem}/toggle', [AssistantWebsiteSystemController::class, 'toggle'])->name('assistant.website-systems.toggle');
Route::delete('/assistant-website-systems/{websiteSystem}', [AssistantWebsiteSystemController::class, 'destroy'])->name('assistant.website-systems.destroy');
Route::post('/domain-stores/email-purchases/sync', [DomainStoreController::class, 'syncEmailPurchases'])->name('assistant.domain-stores.email-purchases.sync');
Route::put('/domain-stores/department-permissions/{department}', [DomainStoreController::class, 'updateDepartmentOperationPermissions'])->whereNumber('department')->name('assistant.domain-stores.department-permissions.update');
Route::get('/domain-stores/email-purchases/status', [DomainStoreController::class, 'emailPurchaseStatus'])->name('assistant.domain-stores.email-purchases.status');
Route::patch('/domain-stores/{domainStore}/domain-renewal-reminder', [DomainStoreController::class, 'updateDomainRenewalReminder'])
    ->whereNumber('domainStore')
    ->name('assistant.domain-stores.domain-renewal-reminder.update');
Route::get('/domain-stores/batch-edit', [DomainStoreController::class, 'batchEdit'])->name('assistant.domain-stores.batch-edit');
Route::get('/domain-stores/create', [DomainStoreController::class, 'create'])->name('assistant.domain-stores.create');
Route::post('/domain-stores', [DomainStoreController::class, 'store'])->middleware(\App\Portals\Assistant\Http\Middleware\DiagnoseDomainStoreSave::class)->name('assistant.domain-stores.store');
Route::post('/domain-stores/export', [DomainStoreController::class, 'export'])->name('assistant.domain-stores.export');
Route::get('/domain-stores/import-template', [DomainStoreController::class, 'importTemplate'])->name('assistant.domain-stores.import-template');
Route::post('/domain-stores/import', [DomainStoreController::class, 'import'])->name('assistant.domain-stores.import');
Route::post('/domain-stores/quick-options', [DomainStoreController::class, 'addQuickOption'])->name('assistant.domain-stores.quick-options.store');
Route::delete('/domain-stores/quick-options', [DomainStoreController::class, 'removeQuickOption'])->name('assistant.domain-stores.quick-options.destroy');
Route::delete('/domain-stores/batch', [DomainStoreController::class, 'destroyBatch'])->name('assistant.domain-stores.destroy-batch');
Route::post('/domain-stores/batch-update', [DomainStoreController::class, 'updateBatch'])->name('assistant.domain-stores.update-batch');
Route::post('/domain-stores/check', [DomainStoreController::class, 'checkBatch'])->name('assistant.domain-stores.check-batch');
Route::post('/domain-stores/access/grant', [DomainStoreController::class, 'grantDepartmentAccessBatch'])->name('assistant.domain-stores.access.grant-batch');
Route::delete('/domain-stores/access/revoke', [DomainStoreController::class, 'revokeDepartmentAccessBatch'])->name('assistant.domain-stores.access.revoke-batch');
Route::get('/domain-stores/owners/options', [DomainStoreController::class, 'ownerOptions'])->name('assistant.domain-stores.owners.options');
Route::post('/domain-stores/owners/assign', [DomainStoreController::class, 'assignOwnerBatch'])->name('assistant.domain-stores.owners.assign');
Route::delete('/domain-stores/owners/clear', [DomainStoreController::class, 'clearOwnerBatch'])->name('assistant.domain-stores.owners.clear');
Route::put('/domain-stores/owner-scopes', [DomainStoreController::class, 'updateOwnerDepartmentScopes'])->name('assistant.domain-stores.owner-scopes.update');
Route::get('/domain-stores/{domainStore}/edit', [DomainStoreController::class, 'edit'])->name('assistant.domain-stores.edit');
Route::put('/domain-stores/{domainStore}', [DomainStoreController::class, 'update'])->middleware(\App\Portals\Assistant\Http\Middleware\DiagnoseDomainStoreSave::class)->name('assistant.domain-stores.update');
Route::delete('/domain-stores/{domainStore}', [DomainStoreController::class, 'destroy'])->name('assistant.domain-stores.destroy');
Route::get('/domain-stores/{domainStore}/operations', [DomainStoreController::class, 'operations'])->name('assistant.domain-stores.operations');
Route::post('/domain-stores/{domainStore}/operations', [DomainStoreController::class, 'saveOperation'])->name('assistant.domain-stores.operations.save');
Route::get('/domain-stores/{domainStore}/history', [DomainStoreController::class, 'history'])->name('assistant.domain-stores.history');
Route::get('/shopify-analytics', [ShopifyAnalyticsController::class, 'index'])->name('assistant.shopify-analytics.index');
Route::get('/assistant/fashion-store-analytics', [FashionStoreAnalyticsController::class, 'index'])->name('assistant.fashion-store-analytics.index');
Route::get('/assistant/fashion-store-analytics/export', [FashionStoreAnalyticsController::class, 'export'])->name('assistant.fashion-store-analytics.export');
Route::patch('/assistant/store-analytics/{domainStore}/email-purchase-reminder', StoreEmailPurchaseReminderController::class)
    ->whereNumber('domainStore')
    ->name('assistant.store-analytics.email-purchase-reminder.update');
Route::get('/shopify-analytics/export-orders', [ShopifyAnalyticsController::class, 'exportOrders'])->name('assistant.shopify-analytics.export-orders');
Route::post('/shopify-analytics/refresh-batch', [ShopifyAnalyticsController::class, 'refreshBatch'])->name('assistant.shopify-analytics.refresh-batch');
Route::get('/shopify-analytics/sync-batches/{batch}/progress', [ShopifyAnalyticsController::class, 'syncProgress'])->name('assistant.shopify-analytics.sync-progress');
Route::post('/shopify-analytics/{domainStore}/refresh', [ShopifyAnalyticsController::class, 'refresh'])->name('assistant.shopify-analytics.refresh');
Route::get('/product-requests', [ProductRequestController::class, 'operationIndex'])->name('product-requests.operation.index');
Route::get('/product-request-dedupe', [ProductRequestController::class, 'operationDedupeIndex'])->name('product-requests.operation.dedupe');
Route::get('/operation/domain-stores', [OperationDomainStoreController::class, 'index'])->name('operation.domain-stores.index');
Route::get('/operation/ai-product-library', [OperationAiProductLibraryController::class, 'index'])->name('operation.ai-product-library.index');
Route::get('/operation/ai-product-library/{product}/push-members', [OperationAiProductLibraryController::class, 'pushMembers'])->whereNumber('product')->name('operation.ai-product-library.push-members');
Route::post('/operation/ai-product-library/{product}/push-members', [OperationAiProductLibraryController::class, 'pushToMembers'])->whereNumber('product')->name('operation.ai-product-library.push-members.store');
Route::get('/operation/ai-product-library/placement-evaluations', [AiProductPlacementTrackingController::class, 'operationIndex'])->name('operation.ai-product-library.placement-evaluations.index');
Route::get('/operation/ai-product-library/placement-trackings/{tracking}', [AiProductPlacementTrackingController::class, 'showOperation'])->whereNumber('tracking')->name('operation.ai-product-library.placement-trackings.show');
Route::put('/operation/ai-product-library/placement-trackings/{tracking}', [AiProductPlacementTrackingController::class, 'update'])->whereNumber('tracking')->name('operation.ai-product-library.placement-trackings.update');
Route::get('/operation/ai-product-library/placement-evaluations/product-options', [OperationAiProductLibraryController::class, 'placementEvaluationProductOptions'])->name('operation.ai-product-library.placement-evaluations.product-options');
Route::get('/operation/ai-product-library/placement-evaluations/products/{product}', [OperationAiProductLibraryController::class, 'placementEvaluationProductDetails'])->name('operation.ai-product-library.placement-evaluations.products.show');
Route::post('/operation/ai-product-library/placement-evaluations', [OperationAiProductLibraryController::class, 'storeStandalonePlacementEvaluation'])->name('operation.ai-product-library.placement-evaluations.standalone.store');
Route::get('/operation/ai-product-library/placement-evaluations/{evaluation}', [OperationAiProductLibraryController::class, 'showStandalonePlacementEvaluation'])->whereNumber('evaluation')->name('operation.ai-product-library.placement-evaluations.show');
Route::put('/operation/ai-product-library/placement-evaluations/{evaluation}', [OperationAiProductLibraryController::class, 'updateStandalonePlacementEvaluation'])->whereNumber('evaluation')->name('operation.ai-product-library.placement-evaluations.update');
Route::delete('/operation/ai-product-library/placement-evaluations/{evaluation}', [OperationAiProductLibraryController::class, 'destroyStandalonePlacementEvaluation'])->whereNumber('evaluation')->name('operation.ai-product-library.placement-evaluations.destroy');
Route::get('/operation/reports', [OperationReportDashboardController::class, 'index'])->name('operation.reports.index');
Route::get('/operation/weekly-reports', [OperationReportController::class, 'weekly'])->name('operation.weekly-reports.index');
Route::get('/operation/daily-submissions/{type}', [DailySubmissionController::class, 'index'])
    ->whereIn('type', ['advertising-recharge', 'account-opening', 'store-launch', 'advertising-account-authorization', 'account-store-transfer', 'purchase-renewal', 'shopline-renewal'])
    ->name('operation.daily-submissions.index');
Route::post('/operation/daily-submissions/advertising-recharge', [DailySubmissionController::class, 'storeAdvertisingRecharge'])
    ->name('operation.daily-submissions.advertising-recharge.store');
Route::post('/operation/daily-submissions/account-opening', [DailySubmissionController::class, 'storeAccountOpening'])
    ->name('operation.daily-submissions.account-opening.store');
Route::post('/operation/daily-submissions/store-launch', [DailySubmissionController::class, 'storeStoreLaunch'])
    ->name('operation.daily-submissions.store-launch.store');
Route::match(['get', 'post'], '/operation/daily-submissions/account-opening/{submission}/comments', [DailySubmissionController::class, 'accountOpeningComments'])
    ->whereNumber('submission')->name('operation.daily-submissions.account-opening.comments');
Route::match(['get', 'post'], '/operation/daily-submissions/store-launch/{submission}/comments', [DailySubmissionController::class, 'storeLaunchComments'])
    ->whereNumber('submission')->name('operation.daily-submissions.store-launch.comments');
Route::post('/operation/daily-submissions/advertising-account-authorization', [DailySubmissionController::class, 'storeAdvertisingAccountAuthorization'])
    ->name('operation.daily-submissions.advertising-account-authorization.store');
Route::post('/operation/daily-submissions/account-store-transfer', [DailySubmissionController::class, 'storeAccountStoreTransfer'])
    ->name('operation.daily-submissions.account-store-transfer.store');
Route::post('/operation/daily-submissions/purchase-renewal', [DailySubmissionController::class, 'storePurchaseRenewal'])
    ->name('operation.daily-submissions.purchase-renewal.store');
Route::post('/operation/daily-submissions/shopline-renewal', [DailySubmissionController::class, 'storeShoplineRenewal'])
    ->name('operation.daily-submissions.shopline-renewal.store');
Route::prefix('fashion/operation-tasks')->name('operation-tasks.')->controller(OperationTaskController::class)->group(function (): void {
    Route::get('/recaps', 'recaps')->name('recaps.index');
    Route::post('/recaps', 'storeRecap')->name('recaps.store');
    Route::get('/recaps/{recap}/edit', 'editRecap')->whereNumber('recap')->name('recaps.edit');
    Route::delete('/recaps/{recap}', 'deleteRecap')->whereNumber('recap')->name('recaps.destroy');
    Route::post('/recaps/{recap}/resubmit', 'resubmitRecap')->whereNumber('recap')->name('recaps.resubmit');
    Route::post('/recaps/{recap}/reviews', 'reviewRecap')->name('recaps.reviews.store');
    Route::post('/recaps/questions', 'saveRecapQuestions')->name('recaps.questions.store');
    Route::get('/tests', 'tests')->name('tests.index');
    Route::post('/tests', 'storeTest')->name('tests.store');
    Route::post('/tests/uploads', 'beginAssetUpload')->name('tests.uploads.store');
    Route::get('/tests/uploads/{token}', 'assetUploadStatus')->whereUuid('token')->name('tests.uploads.show');
    Route::post('/tests/uploads/{token}/parts/{index}', 'uploadAssetPart')->whereUuid('token')->whereNumber('index')->name('tests.uploads.parts.store');
    Route::post('/tests/uploads/{token}/complete', 'completeAssetUpload')->whereUuid('token')->name('tests.uploads.complete');
    Route::post('/tests/{task}/edit', 'updatePendingTest')->whereNumber('task')->name('tests.update');
    Route::delete('/tests/{task}', 'deleteTest')->whereNumber('task')->name('tests.destroy');
    Route::get('/tests/{task}', 'showTest')->whereNumber('task')->name('tests.show');
    Route::get('/assets/{asset}/file', 'assetFile')->whereNumber('asset')->name('assets.file');
    Route::post('/assets/{asset}/daily-records', 'storeAssetDaily')->whereNumber('asset')->name('assets.daily-records.store');
    Route::post('/daily-plans', 'storeDailyPlan')->name('daily-plans.store');
    Route::post('/tests/{task}/assets', 'appendAsset')->whereNumber('task')->name('tests.assets.store');
    Route::post('/assets/{asset}/retire', 'retireAsset')->whereNumber('asset')->name('assets.retire');
    Route::post('/rectifications/{rectification}/resubmit', 'resubmitRectification')->whereNumber('rectification')->name('rectifications.resubmit');
    Route::post('/rectifications/{rectification}/restore', 'restoreRectification')->whereNumber('rectification')->name('rectifications.restore');
    Route::get('/reviews', 'reviews')->name('reviews.index');
    Route::post('/reviews', 'review')->name('reviews.store');
    Route::post('/reviews/assets', 'reviewAssets')->name('reviews.assets.store');
    Route::post('/reviews/batch', 'reviewBatch')->name('reviews.batch.store');
    Route::get('/dashboard', 'dashboard')->name('dashboard');
});
Route::get('/assistant/daily-submissions/advertising-recharges', [AdvertisingRechargeReviewController::class, 'index'])
    ->name('assistant.daily-submissions.advertising-recharges.index');
Route::get('/assistant/daily-submission-departments', [DailyReportDepartmentSettingController::class, 'edit'])
    ->name('assistant.daily-submission-departments.edit');
Route::put('/assistant/daily-submission-departments', [DailyReportDepartmentSettingController::class, 'update'])
    ->name('assistant.daily-submission-departments.update');
Route::patch('/assistant/daily-submissions/advertising-recharges/{submission}/process', [AdvertisingRechargeReviewController::class, 'process'])
    ->whereNumber('submission')->name('assistant.daily-submissions.advertising-recharges.process');
Route::patch('/assistant/daily-submissions/advertising-recharges/{submission}/processing', [AdvertisingRechargeReviewController::class, 'markProcessing'])
    ->whereNumber('submission')->name('assistant.daily-submissions.advertising-recharges.processing');
Route::post('/assistant/daily-submissions/advertising-recharges/process-selected', [AdvertisingRechargeReviewController::class, 'processSelected'])
    ->name('assistant.daily-submissions.advertising-recharges.process-selected');
Route::get('/assistant/daily-submissions/account-openings', [AccountOpeningReviewController::class, 'index'])
    ->name('assistant.daily-submissions.account-openings.index');
Route::patch('/assistant/daily-submissions/account-openings/{submission}/process', [AccountOpeningReviewController::class, 'process'])
    ->whereNumber('submission')->name('assistant.daily-submissions.account-openings.process');
Route::patch('/assistant/daily-submissions/account-openings/{submission}/processing', [AccountOpeningReviewController::class, 'markProcessing'])
    ->whereNumber('submission')->name('assistant.daily-submissions.account-openings.processing');
Route::get('/assistant/daily-submissions/store-launches', [StoreLaunchReviewController::class, 'index'])
    ->name('assistant.daily-submissions.store-launches.index');
Route::match(['get', 'post'], '/assistant/daily-submissions/account-openings/{submission}/comments', [AccountOpeningReviewController::class, 'comments'])
    ->whereNumber('submission')->name('assistant.daily-submissions.account-openings.comments');
Route::match(['get', 'post'], '/assistant/daily-submissions/store-launches/{submission}/comments', [StoreLaunchReviewController::class, 'comments'])
    ->whereNumber('submission')->name('assistant.daily-submissions.store-launches.comments');
Route::patch('/assistant/daily-submissions/store-launches/{submission}/process', [StoreLaunchReviewController::class, 'process'])
    ->whereNumber('submission')->name('assistant.daily-submissions.store-launches.process');
Route::patch('/assistant/daily-submissions/store-launches/{submission}/processing', [StoreLaunchReviewController::class, 'markProcessing'])
    ->whereNumber('submission')->name('assistant.daily-submissions.store-launches.processing');
Route::get('/assistant/daily-submissions/advertising-account-authorizations', [AdvertisingAccountAuthorizationReviewController::class, 'index'])
    ->name('assistant.daily-submissions.advertising-account-authorizations.index');
Route::patch('/assistant/daily-submissions/advertising-account-authorizations/{submission}/process', [AdvertisingAccountAuthorizationReviewController::class, 'process'])
    ->whereNumber('submission')->name('assistant.daily-submissions.advertising-account-authorizations.process');
Route::patch('/assistant/daily-submissions/advertising-account-authorizations/{submission}/processing', [AdvertisingAccountAuthorizationReviewController::class, 'markProcessing'])
    ->whereNumber('submission')->name('assistant.daily-submissions.advertising-account-authorizations.processing');
Route::get('/assistant/daily-submissions/account-store-transfers', [AccountStoreTransferReviewController::class, 'index'])
    ->name('assistant.daily-submissions.account-store-transfers.index');
Route::get('/assistant/daily-submissions/account-store-transfers/{submission}/images/{image}', [AccountStoreTransferReviewController::class, 'image'])
    ->whereNumber('submission')->whereNumber('image')->name('assistant.daily-submissions.account-store-transfers.images.view');
Route::get('/assistant/daily-submissions/account-store-transfers/{submission}/images/{image}/download', [AccountStoreTransferReviewController::class, 'downloadImage'])
    ->whereNumber('submission')->whereNumber('image')->name('assistant.daily-submissions.account-store-transfers.images.download');
Route::patch('/assistant/daily-submissions/account-store-transfers/{submission}/process', [AccountStoreTransferReviewController::class, 'process'])
    ->whereNumber('submission')->name('assistant.daily-submissions.account-store-transfers.process');
Route::patch('/assistant/daily-submissions/account-store-transfers/{submission}/processing', [AccountStoreTransferReviewController::class, 'markProcessing'])
    ->whereNumber('submission')->name('assistant.daily-submissions.account-store-transfers.processing');
Route::get('/assistant/daily-submissions/purchase-renewals', [PurchaseRenewalReviewController::class, 'index'])
    ->name('assistant.daily-submissions.purchase-renewals.index');
Route::patch('/assistant/daily-submissions/purchase-renewals/{submission}/process', [PurchaseRenewalReviewController::class, 'process'])
    ->whereNumber('submission')->name('assistant.daily-submissions.purchase-renewals.process');
Route::patch('/assistant/daily-submissions/purchase-renewals/{submission}/processing', [PurchaseRenewalReviewController::class, 'markProcessing'])
    ->whereNumber('submission')->name('assistant.daily-submissions.purchase-renewals.processing');
Route::get('/assistant/daily-submissions/shopline-renewals', [ShoplineRenewalReviewController::class, 'index'])
    ->name('assistant.daily-submissions.shopline-renewals.index');
Route::patch('/assistant/daily-submissions/shopline-renewals/{submission}/process', [ShoplineRenewalReviewController::class, 'process'])
    ->whereNumber('submission')->name('assistant.daily-submissions.shopline-renewals.process');
Route::patch('/assistant/daily-submissions/shopline-renewals/{submission}/processing', [ShoplineRenewalReviewController::class, 'markProcessing'])
    ->whereNumber('submission')->name('assistant.daily-submissions.shopline-renewals.processing');
Route::get('/operation/daily-submissions/applovin-spends', [AppLovinSpendController::class, 'index'])
    ->name('operation.applovin-spends.index');
Route::get('/operation/daily-submissions/applovin-spends/pending-count', [AppLovinSpendController::class, 'pendingCount'])
    ->name('operation.applovin-spends.pending-count');
Route::post('/operation/daily-submissions/applovin-spends/screenshot', [AppLovinSpendController::class, 'uploadScreenshot'])
    ->name('operation.applovin-spends.screenshot.upload');
Route::post('/operation/daily-submissions/applovin-spends/risk-note', [AppLovinSpendController::class, 'saveRiskNote'])
    ->name('operation.applovin-spends.risk-note.save');
Route::post('/operation/daily-submissions/applovin-spends/attachment-status', [AppLovinSpendController::class, 'saveAttachmentStatus'])
    ->name('operation.applovin-spends.attachment-status.save');
Route::get('/operation/daily-submissions/applovin-spends/screenshots/{screenshot}', [AppLovinSpendController::class, 'screenshot'])
    ->whereNumber('screenshot')->name('operation.applovin-spends.screenshot');
Route::get('/operation/applovin-account-statistics', [AppLovinAccountStatisticsController::class, 'index'])->name('operation.applovin-account-statistics.index');
Route::get('/operation/applovin-account-statistics/accounts', [AppLovinAccountStatisticsController::class, 'spendBand'])->name('operation.applovin-account-statistics.spend-band');
Route::get('/operation/applovin-account-statistics/{operator}', [AppLovinAccountStatisticsController::class, 'show'])->whereNumber('operator')->name('operation.applovin-account-statistics.show');
Route::get('/operation/applovin-performance-reports', [AppLovinPerformanceReportController::class, 'index'])->name('operation.applovin-performance-reports.index');
Route::get('/assistant/daily-submissions/applovin-spends', [AppLovinSpendReviewController::class, 'index'])
    ->name('assistant.applovin-spends.index');
Route::get('/assistant/applovin-account-statistics', [AppLovinAccountStatisticsController::class, 'index'])
    ->name('assistant.applovin-account-statistics.index');
Route::get('/assistant/applovin-account-statistics/accounts', [AppLovinAccountStatisticsController::class, 'spendBand'])
    ->name('assistant.applovin-account-statistics.spend-band');
Route::get('/assistant/applovin-account-statistics/{operator}', [AppLovinAccountStatisticsController::class, 'show'])
    ->whereNumber('operator')->name('assistant.applovin-account-statistics.show');
Route::get('/assistant/applovin-performance-reports', [AppLovinPerformanceReportController::class, 'index'])
    ->name('assistant.applovin-performance-reports.index');
Route::get('/assistant/fashion-applovin-performance-reports', [FashionAppLovinPerformanceReportController::class, 'index'])
    ->name('assistant.fashion-applovin-performance-reports.index');
Route::get('/assistant/danbao-general-applovin-performance-reports', [FashionAppLovinPerformanceReportController::class, 'index'])
    ->defaults('operation_project', 'danbao-general')->name('assistant.danbao-general-applovin-performance-reports.index');
Route::post('/assistant/daily-submissions/applovin-spends/store-binding', [AppLovinSpendReviewController::class, 'bindStore'])
    ->name('assistant.applovin-spends.store-binding');
Route::post('/assistant/daily-submissions/applovin-spends/account-details', [AppLovinSpendReviewController::class, 'saveAccountDetails'])
    ->name('assistant.applovin-spends.account-details.save');
Route::get('/assistant/daily-submissions/applovin-spends/screenshots/{screenshot}', [AppLovinSpendReviewController::class, 'screenshot'])
    ->whereNumber('screenshot')->name('assistant.applovin-spends.screenshot');
Route::get('/operation/reports/order-details', [OperationReportDashboardController::class, 'orderDetails'])->name('operation.reports.order-details');
Route::get('/operation/advertising-reports', [OperationReportController::class, 'advertising'])->name('operation.advertising-reports.index');
Route::get('/operation/advertising-reports/import-template', [OperationReportController::class, 'advertisingImportTemplate'])->name('operation.advertising-reports.import-template');
Route::post('/operation/advertising-reports/import', [OperationReportController::class, 'advertisingImport'])->name('operation.advertising-reports.import');
Route::get('/operation/advertising-reports/{report}/edit-status', [OperationReportController::class, 'advertisingEditStatus'])->whereNumber('report')->name('operation.advertising-reports.edit-status');
Route::get('/operation/advertising-reports/{report}', [OperationReportController::class, 'advertisingShow'])->whereNumber('report')->name('operation.advertising-reports.show');
Route::get('/operation/reports/export', [OperationReportController::class, 'export'])->name('operation.reports.export');
Route::get('/operation/reports/missing-guide-skus.txt', [OperationReportController::class, 'exportMissingGuideSkus'])->name('operation.reports.missing-guide-skus.export');
Route::get('/operation/reports/screenshot', [OperationReportController::class, 'screenshot'])->name('operation.reports.screenshot');
Route::post('/operation/reports', [OperationReportController::class, 'store'])->name('operation.reports.store');
Route::post('/operation/advertising-reports', [OperationReportController::class, 'store'])->name('operation.advertising-reports.store');
Route::delete('/operation/advertising-reports/{report}', [OperationReportController::class, 'destroy'])->whereNumber('report')->name('operation.advertising-reports.destroy');
Route::get('/operation/reports/{report}', [OperationReportController::class, 'show'])->whereNumber('report')->name('operation.reports.show');
Route::post('/operation/reports/{report}/approve', [OperationReportController::class, 'approve'])->name('operation.reports.approve');
Route::get('/assistant/operation-reports', [OperationReportDashboardController::class, 'index'])->name('assistant.operation-reports.index');
Route::get('/assistant/mailbox-verification-code', [MailboxVerificationCodeController::class, 'index'])->name('assistant.mailbox-verification-code.index');
Route::post('/assistant/mailbox-verification-code', [MailboxVerificationCodeController::class, 'fetch'])->name('assistant.mailbox-verification-code.fetch');
Route::get('/assistant/mailbox-accounts', [MailboxAccountController::class, 'index'])->name('assistant.mailbox-accounts.index');
Route::get('/assistant/mailbox-accounts/export', [MailboxAccountController::class, 'export'])->name('assistant.mailbox-accounts.export');
Route::get('/assistant/mailbox-accounts/import-template', [MailboxAccountController::class, 'importTemplate'])->name('assistant.mailbox-accounts.import-template');
Route::post('/assistant/mailbox-accounts/import', [MailboxAccountController::class, 'import'])->name('assistant.mailbox-accounts.import');
Route::post('/assistant/mailbox-accounts', [MailboxAccountController::class, 'store'])->name('assistant.mailbox-accounts.store');
Route::put('/assistant/mailbox-accounts/{mailboxAccount}', [MailboxAccountController::class, 'update'])->name('assistant.mailbox-accounts.update');
Route::patch('/assistant/mailbox-accounts/{mailboxAccount}/toggle', [MailboxAccountController::class, 'toggle'])->name('assistant.mailbox-accounts.toggle');
Route::get('/assistant/operation-reports/export', [OperationReportDashboardController::class, 'index'])->name('assistant.operation-reports.export');
Route::get('/assistant/operation-reports/export-progress', [OperationReportDashboardController::class, 'exportProgress'])->name('assistant.operation-reports.export-progress');
Route::get('/assistant/operation-reports/order-details', [OperationReportDashboardController::class, 'orderDetails'])->name('assistant.operation-reports.order-details');
Route::get('/operation-dashboard/operation-reports', [OperationReportDashboardController::class, 'index'])->name('operation-dashboard.operation-reports.index');
Route::get('/operation-dashboard/operation-reports/order-details', [OperationReportDashboardController::class, 'orderDetails'])->name('operation-dashboard.operation-reports.order-details');
Route::post('/operation-dashboard/operation-reports/department-scope', [OperationReportDashboardController::class, 'updateDepartmentScope'])->name('operation-dashboard.operation-reports.department-scope.update');
Route::get('/operation-dashboard/department-scopes', [OperationDashboardDepartmentScopeController::class, 'index'])->name('operation-dashboard.department-scopes.index');
Route::post('/operation-dashboard/department-scopes', [OperationDashboardDepartmentScopeController::class, 'update'])->name('operation-dashboard.department-scopes.update');
Route::get('/operation-dashboard/applovin-spends', [AppLovinSpendReviewController::class, 'index'])->name('operation-dashboard.applovin-spends.index');
Route::post('/operation-dashboard/applovin-spends/store-binding', [AppLovinSpendReviewController::class, 'bindStore'])
    ->name('operation-dashboard.applovin-spends.store-binding');
Route::get('/operation-dashboard/applovin-spends/screenshots/{screenshot}', [AppLovinSpendReviewController::class, 'screenshot'])
    ->whereNumber('screenshot')->name('operation-dashboard.applovin-spends.screenshot');
Route::get('/operation-dashboard/department-summary', [FashionOperationReportController::class, 'index'])->name('operation-dashboard.department-summary');
Route::get('/operation-dashboard/fashion-operation-reports', [FashionOperationReportController::class, 'index'])
    ->name('operation-dashboard.fashion-operation-reports.index');
Route::get('/operation-dashboard/applovin-account-statistics', [AppLovinAccountStatisticsController::class, 'index'])
    ->name('operation-dashboard.applovin-account-statistics.index');
Route::get('/operation-dashboard/applovin-account-statistics/accounts', [AppLovinAccountStatisticsController::class, 'spendBand'])
    ->name('operation-dashboard.applovin-account-statistics.spend-band');
Route::get('/operation-dashboard/applovin-account-statistics/{operator}', [AppLovinAccountStatisticsController::class, 'show'])
    ->whereNumber('operator')->name('operation-dashboard.applovin-account-statistics.show');
Route::get('/operation-dashboard/applovin-personal-situations', [AppLovinAccountStatisticsController::class, 'personalSituation'])
    ->name('operation-dashboard.applovin-personal-situations.index');
Route::get('/operation-dashboard/applovin-performance-reports', [AppLovinPerformanceReportController::class, 'index'])
    ->name('operation-dashboard.applovin-performance-reports.index');
Route::get('/operation-dashboard/fashion-applovin-performance-reports', [FashionAppLovinPerformanceReportController::class, 'index'])
    ->name('operation-dashboard.fashion-applovin-performance-reports.index');
Route::get('/operation-dashboard/danbao-general-applovin-performance-reports', [FashionAppLovinPerformanceReportController::class, 'index'])
    ->defaults('operation_project', 'danbao-general')->name('operation-dashboard.danbao-general-applovin-performance-reports.index');
Route::get('/assistant/advertising-spend-summary', [AdvertisingSpendSummaryController::class, 'index'])->name('assistant.advertising-spend-summary.index');
Route::get('/assistant/advertising-spend-analysis', [AdvertisingSpendAnalysisController::class, 'index'])->name('assistant.advertising-spend-analysis.index');
Route::get('/assistant/fashion-advertising-reviews', [FashionAdvertisingReviewController::class, 'index'])->name('assistant.fashion-advertising-reviews.index');
Route::get('/assistant/fashion-advertising-reviews/import-template', [FashionAdvertisingReviewController::class, 'importTemplate'])->name('assistant.fashion-advertising-reviews.import-template');
Route::get('/assistant/fashion-advertising-reviews/export', [FashionAdvertisingReviewController::class, 'export'])->name('assistant.fashion-advertising-reviews.export');
Route::post('/assistant/fashion-advertising-reviews/import', [FashionAdvertisingReviewController::class, 'import'])->name('assistant.fashion-advertising-reviews.import');
Route::post('/assistant/fashion-advertising-reviews/bulk-review', [FashionAdvertisingReviewController::class, 'bulkReview'])->name('assistant.fashion-advertising-reviews.bulk-review');
Route::get('/assistant/fashion-advertising-reviews/{report}', [FashionAdvertisingReviewController::class, 'show'])->withTrashed()->whereNumber('report')->name('assistant.fashion-advertising-reviews.show');
Route::get('/assistant/fashion-advertising-reviews/{report}/edit', [FashionAdvertisingReviewController::class, 'edit'])->whereNumber('report')->name('assistant.fashion-advertising-reviews.edit');
Route::put('/assistant/fashion-advertising-reviews/{report}', [FashionAdvertisingReviewController::class, 'update'])->whereNumber('report')->name('assistant.fashion-advertising-reviews.update');
Route::post('/assistant/fashion-advertising-reviews/{report}/review', [FashionAdvertisingReviewController::class, 'review'])->whereNumber('report')->name('assistant.fashion-advertising-reviews.review');
Route::delete('/assistant/fashion-advertising-reviews/{report}', [FashionAdvertisingReviewController::class, 'destroy'])->whereNumber('report')->name('assistant.fashion-advertising-reviews.destroy');
Route::get('/assistant/fashion-advertising-reviews/screenshots/{type}/{entry}', [FashionAdvertisingReviewController::class, 'screenshot'])->whereIn('type', ['performance', 'advertising'])->whereNumber('entry')->name('assistant.fashion-advertising-reviews.screenshot');
Route::get('/assistant/department-summary', [FashionOperationReportController::class, 'index'])->name('assistant.department-summary');
Route::post('/assistant/department-summary/exchange-rate', [FashionOperationReportController::class, 'updateSummaryExchangeRate'])->name('assistant.department-summary.exchange-rate');
Route::get('/assistant/fashion-operation-reports', [FashionOperationReportController::class, 'index'])->name('assistant.fashion-operation-reports.index');
Route::get('/assistant/operation-misc-fees', [OperationMiscFeeController::class, 'index'])->name('assistant.operation-misc-fees.index');
Route::post('/assistant/operation-misc-fees', [OperationMiscFeeController::class, 'store'])->name('assistant.operation-misc-fees.store');
Route::put('/assistant/operation-misc-fees/{miscFee}', [OperationMiscFeeController::class, 'update'])->name('assistant.operation-misc-fees.update');
Route::delete('/assistant/operation-misc-fees/{miscFee}', [OperationMiscFeeController::class, 'destroy'])->name('assistant.operation-misc-fees.destroy');
Route::post('/assistant/fashion-operation-reports/misc-fees', [FashionOperationReportController::class, 'storeMiscFee'])->name('assistant.fashion-operation-reports.misc-fees.store');
Route::delete('/assistant/fashion-operation-reports/misc-fees/{miscFee}', [FashionOperationReportController::class, 'destroyMiscFee'])->name('assistant.fashion-operation-reports.misc-fees.destroy');
Route::post('/assistant/fashion-operation-reports/import-legacy-performance', [FashionOperationReportController::class, 'importLegacyPerformance'])->name('assistant.fashion-operation-reports.import-legacy-performance');
Route::get('/assistant/fashion-operation-reports/legacy-performance-template', [FashionOperationReportController::class, 'legacyPerformanceTemplate'])->name('assistant.fashion-operation-reports.legacy-performance-template');
Route::get('/operation-report-reviews', [OperationReportReviewController::class, 'index'])->name('assistant.operation-report-reviews.index');
Route::get('/operation-report-reviews/import-template', [OperationReportReviewController::class, 'importTemplate'])->name('assistant.operation-report-reviews.import-template');
Route::get('/operation-report-reviews/export', [OperationReportReviewController::class, 'export'])->name('assistant.operation-report-reviews.export');
Route::post('/operation-report-reviews/import', [OperationReportReviewController::class, 'import'])->name('assistant.operation-report-reviews.import');
Route::get('/operation-report-reviews/screenshot', [OperationReportReviewController::class, 'screenshot'])->name('assistant.operation-report-reviews.screenshot');
Route::post('/operation-report-reviews/bulk-review', [OperationReportReviewController::class, 'bulkReview'])->name('assistant.operation-report-reviews.bulk-review');
Route::get('/operation-report-reviews/{report}', [OperationReportReviewController::class, 'show'])->withTrashed()->whereNumber('report')->name('assistant.operation-report-reviews.show');
Route::get('/operation-report-reviews/{report}/edit', [OperationReportReviewController::class, 'edit'])->whereNumber('report')->name('assistant.operation-report-reviews.edit');
Route::put('/operation-report-reviews/{report}', [OperationReportReviewController::class, 'update'])->whereNumber('report')->name('assistant.operation-report-reviews.update');
Route::post('/operation-report-reviews/{report}/approve', [OperationReportReviewController::class, 'approve'])->whereNumber('report')->name('assistant.operation-report-reviews.approve');
Route::post('/operation-report-reviews/{report}/reject', [OperationReportReviewController::class, 'reject'])->whereNumber('report')->name('assistant.operation-report-reviews.reject');
Route::delete('/operation-report-reviews/{report}', [OperationReportReviewController::class, 'destroy'])->whereNumber('report')->name('assistant.operation-report-reviews.destroy');
Route::get('/operation/ai-product-library/{product}/publish', [OperationAiProductLibraryController::class, 'publishForm'])->name('operation.ai-product-library.publish.form');
Route::post('/operation/ai-product-library/{product}/publish', [OperationAiProductLibraryController::class, 'publish'])->name('operation.ai-product-library.publish');
Route::get('/operation/ai-product-library/shopify-remote-images/{filename}', [OperationAiProductLibraryController::class, 'shopifyRemoteImage'])->where('filename', '[A-Za-z0-9._-]+')->name('operation.ai-product-library.shopify-remote-image');
Route::get('/operation/ai-product-library/{product}/shopify-images/{imageIndex}', [OperationAiProductLibraryController::class, 'shopifyImage'])->whereNumber('imageIndex')->name('operation.ai-product-library.shopify-image');
Route::get('/operation/ai-product-library/{product}/detail', [OperationAiProductLibraryController::class, 'detail'])->name('operation.ai-product-library.detail');
Route::get('/operation/ai-product-library/{product}/placement-evaluations', [OperationAiProductLibraryController::class, 'placementEvaluationForm'])->name('operation.ai-product-library.placement-evaluations.form');
Route::get('/operation/ai-product-library/{product}/placement-evaluations/material-videos', [OperationAiProductLibraryController::class, 'searchPlacementMaterialVideos'])->name('operation.ai-product-library.placement-evaluations.material-videos');
Route::post('/operation/ai-product-library/{product}/placement-evaluations', [OperationAiProductLibraryController::class, 'storePlacementEvaluation'])->name('operation.ai-product-library.placement-evaluations.store');
Route::get('/operation/ai-product-library/placement-evaluations/{evaluation}/records/{record}/video', [OperationAiProductLibraryController::class, 'placementEvaluationVideo'])->whereNumber('evaluation')->whereNumber('record')->name('operation.ai-product-library.placement-evaluations.video');
Route::get('/operation/ai-product-library/{product}/reference-preview', [OperationAiProductLibraryController::class, 'referencePreview'])->name('operation.ai-product-library.reference-preview');
Route::get('/operation/ai-product-library/{product}/reference-preview/content', [OperationAiProductLibraryController::class, 'referencePreviewContent'])->name('operation.ai-product-library.reference-preview.content');
Route::post('/operation/ai-product-library/reference-videos/upload', [OperationAiProductLibraryController::class, 'uploadReferenceVideoFromLibrary'])->name('operation.ai-product-library.reference-videos.upload');
Route::post('/operation/ai-product-library/{product}/reference-videos', [OperationAiProductLibraryController::class, 'uploadReferenceVideo'])->whereNumber('product')->name('operation.ai-product-library.reference-videos.upload.by-product');
Route::get('/operation/ai-product-library/{product}/reference-videos/{video}/preview', [OperationAiProductLibraryController::class, 'previewReferenceVideo'])->whereNumber('video')->name('operation.ai-product-library.reference-videos.preview');
Route::get('/operation/ai-product-library/{product}/reference-videos/{video}/download', [OperationAiProductLibraryController::class, 'downloadReferenceVideo'])->whereNumber('video')->name('operation.ai-product-library.reference-videos.download');
Route::get('/operation/ai-product-library/{product}/images/{imageIndex}', [OperationAiProductLibraryController::class, 'image'])->whereNumber('imageIndex')->name('operation.ai-product-library.images.show');
Route::get('/operation/ai-product-library/{product}/package', [OperationAiProductLibraryController::class, 'downloadPackage'])->name('operation.ai-product-library.package.download');
Route::get('/operation/existing-product-library', [ProductRequestController::class, 'existingProductLibraryIndex'])->name('product-requests.operation.existing-product-library');
Route::get('/operation/existing-product-library/{linkSku}', [ProductRequestController::class, 'existingProductLibraryDetail'])->name('product-requests.operation.existing-product-library.detail');
Route::get('/operation/non-runnable-product-library', [ProductRequestController::class, 'nonRunnableProductLibraryIndex'])->name('product-requests.operation.non-runnable-product-library');
Route::post('/operation/domain-stores/{domainStore}/refresh', [OperationDomainStoreController::class, 'refresh'])->name('operation.domain-stores.refresh');
Route::get('/api/product-requests/operation-pending-count', [ProductRequestController::class, 'operationPendingCount'])->name('product-requests.operation.pending-count');
Route::get('/api/procurement-inspections/pending-count', [ProductRequestController::class, 'procurementPendingCount'])->name('product-requests.procurement.pending-count');
Route::get('/api/placement-reviews/pending-count', [ProductRequestController::class, 'placementReviewPendingCount'])->name('product-requests.placement.pending-count');
Route::get('/api/warehouse-acceptances/pending-count', [ProductRequestController::class, 'warehousePendingCount'])->name('product-requests.warehouse.pending-count');
Route::get('/api/warehouse-weight-exceptions/pending-count', [WarehouseWeightExceptionController::class, 'pendingCount'])->name('caigou.warehouse-weight-exceptions.pending-count');
Route::get('/product-requests/create', [ProductRequestController::class, 'operationCreate'])->name('product-requests.operation.create');
Route::post('/product-requests', [ProductRequestController::class, 'operationStore'])->name('product-requests.operation.store');
Route::post('/link-sku-manager/import', [ProductRequestController::class, 'linkSkuImport'])->name('product-requests.link-skus.import');
Route::get('/product-requests/import-template', [ProductRequestController::class, 'operationImportTemplate'])->name('product-requests.operation.import-template');
Route::post('/product-requests/drafts', [ProductRequestController::class, 'operationDraftStore'])->name('product-requests.operation.drafts.store');
Route::get('/product-requests/drafts/{draft}/edit', [ProductRequestController::class, 'operationDraftEdit'])->name('product-requests.operation.drafts.edit');
Route::delete('/product-requests/drafts/{draft}', [ProductRequestController::class, 'operationDraftDestroy'])->name('product-requests.operation.drafts.destroy');
Route::get('/product-requests/drafts/{draft}/images/{type}/{index}', [ProductRequestController::class, 'operationDraftImage'])->name('product-requests.operation.drafts.image');
Route::get('/product-request-drafts/{draft}/images/{type}/{index}', [ProductRequestController::class, 'draftImage'])->name('product-requests.drafts.image');
Route::get('/product-requests/{productRequest}/edit', [ProductRequestController::class, 'operationEdit'])->name('product-requests.operation.edit');
Route::put('/product-requests/{productRequest}', [ProductRequestController::class, 'operationUpdate'])->name('product-requests.operation.update');
Route::post('/product-requests/{productRequest}/rectify', [ProductRequestController::class, 'operationRectify'])->name('product-requests.operation.rectify');
Route::delete('/product-requests/{productRequest}', [ProductRequestController::class, 'operationDestroy'])->name('product-requests.operation.destroy');
Route::get('/link-review-issues', [ProductRequestController::class, 'linkIssuesIndex'])->name('product-requests.link-issues.index');
Route::get('/warehouse-issues', [ProductRequestController::class, 'warehouseIssuesIndex'])->name('product-requests.warehouse-issues.index');
Route::get('/product-requests/{productRequest}', [ProductRequestController::class, 'show'])->name('product-requests.show');
Route::get('/product-requests/{productRequest}/placement', [ProductRequestController::class, 'placementEdit'])->name('product-requests.placement.edit');
Route::put('/product-requests/{productRequest}/placement', [ProductRequestController::class, 'placementUpdate'])->name('product-requests.placement.update');
Route::get('/product-requests/{productRequest}/attachments/{attachment}', [ProductRequestController::class, 'attachment'])->name('product-requests.attachments.show');
Route::get('/procurement-inspections', [ProductRequestController::class, 'procurementIndex'])->name('product-requests.procurement.index');
Route::get('/procurement-inspections/assign', [ProductRequestController::class, 'procurementAssignForm'])->name('product-requests.procurement.assign.form');
Route::post('/procurement-inspections/assign', [ProductRequestController::class, 'procurementAssign'])->name('product-requests.procurement.assign');
Route::post('/procurement-inspections/drafts', [ProductRequestController::class, 'procurementDraftStore'])->name('product-requests.procurement.drafts.store');
Route::post('/procurement-inspections/{productRequest}/draft/clear', [ProductRequestController::class, 'procurementDraftDestroy'])->name('product-requests.procurement.drafts.destroy');
Route::get('/procurement-inspections/{productRequest}/edit', [ProductRequestController::class, 'procurementEdit'])->name('product-requests.procurement.edit');
Route::post('/procurement-inspections/{productRequest}/inspection-reject-images', [ProductRequestController::class, 'inspectionRejectImageStore'])->name('product-requests.procurement.inspection-reject-images.store');
Route::put('/procurement-inspections/{productRequest}', [ProductRequestController::class, 'procurementUpdate'])->name('product-requests.procurement.update');
Route::post('/procurement-inspections/{productRequest}/rectify', [ProductRequestController::class, 'procurementRectify'])->name('product-requests.procurement.rectify');
Route::post('/procurement-inspections/reuse-check', [ProductRequestController::class, 'procurementReuseCheck'])->name('product-requests.procurement.reuse-check');
Route::get('/api/procurement-inspections/sku-suggestions', [ProductRequestController::class, 'procurementSkuSuggestions'])->name('product-requests.procurement.sku-suggestions');
Route::get('/link-sku-manager', [ProductRequestController::class, 'linkSkuIndex'])->name('product-requests.link-skus.index');
Route::get('/link-sku-manager/{linkSku}/edit', [ProductRequestController::class, 'linkSkuEdit'])->name('product-requests.link-skus.edit');
Route::put('/link-sku-manager/{linkSku}', [ProductRequestController::class, 'linkSkuUpdate'])->name('product-requests.link-skus.update');
Route::delete('/link-sku-manager/{linkSku}', [ProductRequestController::class, 'linkSkuDestroy'])->name('product-requests.link-skus.destroy');
Route::post('/link-sku-manager/{linkSku}/review', [ProductRequestController::class, 'linkSkuReviewDone'])->name('product-requests.link-skus.review');
Route::get('/link-sku-manager/{linkSku}/images/{index}', [ProductRequestController::class, 'linkSkuImage'])->name('product-requests.link-skus.image');
Route::get('/link-sku-manager/{linkSku}/product-image', [ProductRequestController::class, 'linkSkuProductImage'])->name('product-requests.link-skus.product-image');
Route::get('/placement-reviews', [ProductRequestController::class, 'placementReviewIndex'])->name('product-requests.placement-reviews.index');
Route::get('/placement-reviews/{productRequest}/edit', [ProductRequestController::class, 'placementReviewEdit'])->name('product-requests.placement-reviews.edit');
Route::put('/placement-reviews/{productRequest}', [ProductRequestController::class, 'placementReviewUpdate'])->name('product-requests.placement-reviews.update');
Route::post('/placement-reviews/{productRequest}/images', [ProductRequestController::class, 'placementReviewImageStore'])->name('product-requests.placement-reviews.images.store');
Route::post('/placement-reviews/{productRequest}/recheck', [ProductRequestController::class, 'placementReviewRecheck'])->name('product-requests.placement-reviews.recheck');
Route::get('/warehouse-acceptances', [ProductRequestController::class, 'warehouseIndex'])->name('product-requests.warehouse.index');
Route::get('/warehouse-acceptances/{productRequest}/edit', [ProductRequestController::class, 'warehouseEdit'])->name('product-requests.warehouse.edit');
Route::put('/warehouse-acceptances/{productRequest}', [ProductRequestController::class, 'warehouseUpdate'])->name('product-requests.warehouse.update');
Route::post('/warehouse-acceptances/{productRequest}/images', [ProductRequestController::class, 'warehouseImageStore'])->name('product-requests.warehouse.images.store');
Route::get('/shopify-stores', [ShopifyStoreController::class, 'index'])->name('logistics.shopify-stores.index');
Route::post('/shopify-stores/batch-sync', [ShopifyStoreController::class, 'batchSync'])->name('logistics.shopify-stores.batch-sync');
Route::post('/shopify-stores/batch-register-webhooks', [ShopifyStoreController::class, 'batchRegisterWebhooks'])->name('logistics.shopify-stores.batch-register-webhooks');
Route::get('/shopify-stores/sync-batches/{batch}/progress', [ShopifyStoreController::class, 'syncProgress'])->name('logistics.shopify-stores.sync-progress');
Route::post('/shopify-stores/sync-batches/{batch}/cancel', [ShopifyStoreController::class, 'cancelSync'])->name('logistics.shopify-stores.sync-cancel');
Route::post('/shopify-stores/{domainStore}/sync', [ShopifyStoreController::class, 'sync'])->name('logistics.shopify-stores.sync');
Route::post('/shopify-stores/{domainStore}/register-webhooks', [ShopifyStoreController::class, 'registerWebhooks'])->name('logistics.shopify-stores.register-webhooks');
Route::post('/shopify/webhooks/orders', ShopifyWebhookController::class)->name('logistics.shopify.webhooks.orders');
Route::get('/orders', [LogisticsOrderController::class, 'index'])->name('logistics.orders.index');
Route::get('/orders/create', [LogisticsOrderController::class, 'create'])->name('logistics.orders.create');
Route::post('/orders', [LogisticsOrderController::class, 'store'])->name('logistics.orders.store');
Route::get('/missing-tongtu-orders', [LogisticsOrderController::class, 'missingTongtu'])->name('logistics.orders.missing-tongtu');
Route::post('/orders/export', [LogisticsOrderController::class, 'export'])->name('logistics.orders.export');
Route::get('/orders/refund-import-template', [LogisticsOrderController::class, 'refundImportTemplate'])->name('logistics.orders.refund-import-template');
Route::post('/orders/import-refunds', [LogisticsOrderController::class, 'importRefunds'])->name('logistics.orders.import-refunds');
Route::get('/orders/refund-import-errors/{token}', [LogisticsOrderController::class, 'refundImportErrors'])->name('logistics.orders.refund-import-errors');
Route::get('/orders/manual-delivery/template', [LogisticsOrderController::class, 'manualDeliveryTemplate'])->name('logistics.orders.manual-delivery.template');
Route::post('/orders/manual-delivery/preview', [LogisticsOrderController::class, 'previewManualDelivery'])->name('logistics.orders.manual-delivery.preview');
Route::post('/orders/manual-delivery/confirm/{token}', [LogisticsOrderController::class, 'confirmManualDelivery'])->whereUuid('token')->name('logistics.orders.manual-delivery.confirm');
Route::delete('/orders/{order}/manual-delivery', [LogisticsOrderController::class, 'clearManualDelivery'])->whereNumber('order')->name('logistics.orders.manual-delivery.clear');
Route::post('/orders/sync-tracking', [LogisticsOrderController::class, 'syncTracking'])->name('logistics.orders.sync-tracking');
Route::get('/orders/tracking-sync-batches/{batch}/progress', [LogisticsOrderController::class, 'trackingProgress'])->name('logistics.orders.tracking-progress');
Route::post('/orders/assign-store', [LogisticsOrderController::class, 'assignStore'])->name('logistics.orders.assign-store');
Route::get('/orders/{order}/detail', [LogisticsOrderController::class, 'detail'])->name('logistics.orders.detail');
Route::get('/orders/{order}/edit', [LogisticsOrderController::class, 'edit'])->name('logistics.orders.edit');
Route::put('/orders/{order}', [LogisticsOrderController::class, 'update'])->name('logistics.orders.update');
Route::put('/orders/{order}/refunds/{refund}', [LogisticsOrderController::class, 'updateRefund'])->name('logistics.orders.refunds.update');
Route::delete('/orders/{order}/refunds/{refund}', [LogisticsOrderController::class, 'voidRefund'])->name('logistics.orders.refunds.void');
Route::get('/product-statistics', [ProductStatisticsController::class, 'index'])->name('logistics.product-statistics.index');
Route::get('/product-statistics/list', [ProductStatisticsController::class, 'listData'])->name('logistics.product-statistics.list');
Route::get('/product-statistics/stores', [ProductStatisticsController::class, 'storeOptions'])->name('logistics.product-statistics.stores');
Route::get('/product-statistics/refund-reasons', [ProductStatisticsController::class, 'refundReasons'])->name('logistics.product-statistics.refund-reasons');
Route::get('/product-statistics/detail', [ProductStatisticsController::class, 'detail'])->name('logistics.product-statistics.detail');
Route::post('/product-statistics/export', [ProductStatisticsController::class, 'export'])->name('logistics.product-statistics.export');
Route::post('/product-statistics/tongtu-skus/retry', [ProductStatisticsController::class, 'retryTongtuSkus'])->name('logistics.product-statistics.tongtu-skus.retry');
Route::get('/warehouse-product-statistics', [WarehouseProductStatisticsController::class, 'index'])->name('warehouse.product-statistics.index');
Route::get('/warehouse-product-statistics/detail', [WarehouseProductStatisticsController::class, 'detail'])->name('warehouse.product-statistics.detail');
Route::post('/warehouse-product-statistics/fill-weight-exceptions', [WarehouseProductStatisticsController::class, 'fillWeightExceptions'])->name('warehouse.product-statistics.fill-weight-exceptions');
Route::post('/warehouse-product-statistics/refresh-weights', [WarehouseProductStatisticsController::class, 'refreshWeights'])->name('warehouse.product-statistics.refresh-weights');
Route::get('/warehouse-product-statistics/link-sku-images', [WarehouseProductStatisticsController::class, 'linkSkuImages'])->name('warehouse.product-statistics.link-sku-images');
Route::post('/warehouse-product-statistics/link-sku-images/upload', [WarehouseProductStatisticsController::class, 'linkSkuImageUpload'])->name('warehouse.product-statistics.link-sku-images.upload');
Route::delete('/warehouse-product-statistics/link-sku-images/delete', [WarehouseProductStatisticsController::class, 'linkSkuImageDelete'])->name('warehouse.product-statistics.link-sku-images.delete');
Route::get('/warehouse-product-statistics/warehouse-images/{linkSku}/{index}', [WarehouseProductStatisticsController::class, 'warehouseImage'])->whereNumber('linkSku')->whereNumber('index')->name('warehouse.product-statistics.warehouse-image');
Route::post('/warehouse-product-statistics/approve', [WarehouseProductStatisticsController::class, 'approve'])->name('warehouse.product-statistics.approve');
Route::get('/warehouse-weight-exceptions/{id}/physical-image', [WarehouseProductStatisticsController::class, 'physicalImage'])->name('warehouse.weight-exceptions.physical-image');
Route::get('/warehouse-weight-exceptions', [WarehouseWeightExceptionController::class, 'index'])->name('caigou.warehouse-weight-exceptions.index');
Route::get('/abnormal-skus', [AbnormalSkuController::class, 'index'])->name('caigou.abnormal-skus.index');
Route::get('/warehouse-weight-exceptions/{id}/sales-detail', [WarehouseWeightExceptionController::class, 'salesDetail'])->whereNumber('id')->name('caigou.warehouse-weight-exceptions.sales-detail');
Route::get('/warehouse-weight-exceptions/warehouse-images/{linkSku}/{index}', [WarehouseWeightExceptionController::class, 'warehouseImage'])->whereNumber('linkSku')->whereNumber('index')->name('caigou.warehouse-weight-exceptions.warehouse-image');
Route::post('/warehouse-weight-exceptions/{id}/resolve', [WarehouseWeightExceptionController::class, 'resolve'])->name('caigou.warehouse-weight-exceptions.resolve');
Route::post('/warehouse-weight-exceptions/{id}/refresh', [WarehouseWeightExceptionController::class, 'refresh'])->name('caigou.warehouse-weight-exceptions.refresh');
Route::post('/warehouse-weight-exceptions/{id}/approve', [WarehouseWeightExceptionController::class, 'approve'])->name('caigou.warehouse-weight-exceptions.approve');
Route::get('/product-library', [ProductLibraryController::class, 'index'])->name('aikaipin.product-library.index');
Route::get('/product-library/stat-details', [ProductLibraryController::class, 'statDetails'])->name('aikaipin.product-library.stat-details');
Route::get('/product-order-statistics', [ProductOrderStatisticsController::class, 'index'])->name('aikaipin.product-order-statistics.index');
Route::get('/product-order-statistics/manual-assignments/search', [ProductOrderStatisticsController::class, 'searchManualAssignment'])->name('aikaipin.product-order-statistics.manual-assignments.search');
Route::post('/product-order-statistics/manual-assignments', [ProductOrderStatisticsController::class, 'storeManualAssignment'])->name('aikaipin.product-order-statistics.manual-assignments.store');
Route::patch('/product-order-statistics/manual-assignments/{assignment}/sync', [ProductOrderStatisticsController::class, 'syncManualAssignment'])->whereNumber('assignment')->name('aikaipin.product-order-statistics.manual-assignments.sync');
Route::get('/product-order-statistics/products/{product}/details', [ProductOrderStatisticsController::class, 'productDetails'])
    ->where('product', '-?[0-9]+')
    ->name('aikaipin.product-order-statistics.products.details');
Route::get('/product-order-statistics/{publication}/orders', [ProductOrderStatisticsController::class, 'orders'])
    ->whereNumber('publication')
    ->name('aikaipin.product-order-statistics.orders');
Route::middleware(MonitorPaymentPerformance::class)->group(function (): void {
    Route::get('/account-risk', [PaymentPortalController::class, 'accountRisk'])->name('payment.account-risk.index');
    Route::post('/account-risk/accounts', [PaymentPortalController::class, 'storeAccountRiskAccount'])->name('payment.account-risk.accounts.store');
    Route::put('/account-risk/accounts/{account}', [PaymentPortalController::class, 'updateAccountRiskAccount'])->name('payment.account-risk.accounts.update');
    Route::post('/account-risk/accounts/{account}/balance/refresh', [PaymentPortalController::class, 'refreshAccountRiskBalance'])->name('payment.account-risk.accounts.balance.refresh');
    Route::get('/account-risk/accounts/{account}/detail', [PaymentPortalController::class, 'accountRiskDetail'])->name('payment.account-risk.accounts.detail');
    Route::get('/account-risk/accounts/{account}/monthly-report/export', [PaymentPortalController::class, 'exportAccountMonthlyReport'])->name('payment.account-risk.accounts.monthly-report.export');
    Route::get('/product-risk-profit', [PaymentPortalController::class, 'productRiskProfit'])->name('payment.product-risk-profit.index');
    Route::get('/product-risk-profit/export', [PaymentPortalController::class, 'exportProductRiskProfit'])->name('payment.product-risk-profit.export');
    Route::post('/product-risk-profit/export', [PaymentPortalController::class, 'exportProductRiskList'])->name('payment.product-risk-profit.export-list');
    Route::get('/product-risk-profit/tab', [PaymentPortalController::class, 'productRiskProfitTab'])->name('payment.product-risk-profit.tab');
    Route::get('/product-risk-profit/detail', [PaymentPortalController::class, 'productRiskProfitDetail'])->name('payment.product-risk-profit.detail');
    Route::get('/product-alerts', [PaymentPortalController::class, 'productAlerts'])->name('payment.product-alerts.index');
    Route::get('/product-alerts/export', [PaymentPortalController::class, 'exportProductAlerts'])->name('payment.product-alerts.export');
    Route::put('/product-alerts/{alert}/status', [PaymentPortalController::class, 'updateProductAlertStatus'])->where('alert', 'PW-(?:[PC]-)?[0-9]+')->name('payment.product-alerts.status.update');
    Route::get('/product-alerts/{alert}', [PaymentPortalController::class, 'productAlertDetail'])->where('alert', 'PW-(?:[PC]-)?[0-9]+')->name('payment.product-alerts.show');
    Route::get('/payment-orders', [PaymentPortalController::class, 'paymentOrders'])->name('payment.orders.index');
    Route::get('/payment-orders/detail', [PaymentPortalController::class, 'paymentOrderDetail'])->name('payment.orders.detail');
    Route::get('/renewal-analysis', [PaymentPortalController::class, 'renewalAnalysis'])->name('payment.renewal-analysis.index');
    Route::get('/renewal-analysis/order-details/export', [PaymentPortalController::class, 'exportRenewalAnalysisOrderDetails'])->name('payment.renewal-analysis.order-details.export');
    Route::get('/renewal-analysis/order-details', [PaymentPortalController::class, 'renewalAnalysisOrderDetails'])->name('payment.renewal-analysis.order-details');
    Route::get('/renewal-analysis/export', [PaymentPortalController::class, 'exportRenewalAnalysis'])->name('payment.renewal-analysis.export');
});
Route::post('/product-library', [ProductLibraryController::class, 'storeProduct'])->name('aikaipin.product-library.store');
Route::get('/product-library/{product}/edit-data', [ProductLibraryController::class, 'editProduct'])->name('aikaipin.product-library.edit');
Route::get('/product-library/{product}/view-data', [ProductLibraryController::class, 'viewProduct'])->name('aikaipin.product-library.view');
Route::put('/product-library/{product}', [ProductLibraryController::class, 'updateProduct'])->name('aikaipin.product-library.update');
Route::patch('/product-library/{product}/publication', [ProductLibraryController::class, 'updatePublication'])->name('aikaipin.product-library.publication.update');
Route::post('/product-library/{product}/shopify-import/preview', [ProductLibraryController::class, 'previewShopifyImport'])->name('aikaipin.product-library.shopify-import.preview');
Route::post('/product-library/{product}/shopify-import', [ProductLibraryController::class, 'importShopifyCsv'])->name('aikaipin.product-library.shopify-import.store');
Route::patch('/product-library/{product}/product-pages/{page}', [ProductLibraryController::class, 'updateProductPage'])->name('aikaipin.product-library.product-pages.update');
Route::delete('/product-library/{product}/product-pages/{page}', [ProductLibraryController::class, 'destroyProductPage'])->name('aikaipin.product-library.product-pages.destroy');
Route::delete('/product-library/{product}', [ProductLibraryController::class, 'destroyProduct'])->name('aikaipin.product-library.destroy');
Route::post('/product-library/package-uploads', [ProductLibraryController::class, 'initializePackageUpload'])->name('aikaipin.product-library.package-uploads.initialize');
Route::post('/product-library/package-uploads/{uploadToken}/parts/{chunkIndex}', [ProductLibraryController::class, 'storePackageUploadPart'])->whereNumber('chunkIndex')->name('aikaipin.product-library.package-uploads.parts.store');
Route::post('/product-library/package-uploads/{uploadToken}/complete', [ProductLibraryController::class, 'completePackageUpload'])->name('aikaipin.product-library.package-uploads.complete');
Route::post('/product-library/visibility', [ProductLibraryController::class, 'updateVisibility'])->name('aikaipin.product-library.visibility.update');
Route::get('/product-library/{product}/images/{imageIndex}', [ProductLibraryController::class, 'showProductImage'])->whereNumber('imageIndex')->name('aikaipin.product-library.images.show');
Route::get('/product-library/{product}/reference-preview', [ProductLibraryController::class, 'showProductReferencePreview'])->name('aikaipin.product-library.reference-preview');
Route::get('/product-library/{product}/reference-preview/content', [ProductLibraryController::class, 'showProductReferencePreviewContent'])->name('aikaipin.product-library.reference-preview.content');
Route::post('/product-library/{product}/reference-videos', [ProductLibraryController::class, 'uploadReferenceVideo'])->name('aikaipin.product-library.reference-videos.upload');
Route::get('/product-library/{product}/reference-videos/{video}/preview', [ProductLibraryController::class, 'previewReferenceVideo'])->whereNumber('video')->name('aikaipin.product-library.reference-videos.preview');
Route::get('/product-library/{product}/reference-videos/{video}/download', [ProductLibraryController::class, 'downloadReferenceVideo'])->whereNumber('video')->name('aikaipin.product-library.reference-videos.download');
Route::get('/product-library/{product}/files/{kind}', [ProductLibraryController::class, 'showProductFile'])->whereIn('kind', ['reference', 'package'])->name('aikaipin.product-library.files.show');
Route::get('/selection-proposals', [ProductLibraryController::class, 'selectionProposal'])->name('aikaipin.selection-proposals.index');
Route::post('/selection-proposals', [ProductLibraryController::class, 'storeSelectionProposal'])->name('aikaipin.selection-proposals.store');
Route::get('/selection-proposals/{proposal}', [ProductLibraryController::class, 'showSelectionProposal'])->name('aikaipin.selection-proposals.show');
Route::put('/selection-proposals/{proposal}', [ProductLibraryController::class, 'updateSelectionProposal'])->name('aikaipin.selection-proposals.update');
Route::post('/selection-proposals/{proposal}/withdraw', [ProductLibraryController::class, 'withdrawSelectionProposal'])->name('aikaipin.selection-proposals.withdraw');
Route::get('/selection-proposals/{proposal}/images/{image}', [ProductLibraryController::class, 'showSelectionProposalImage'])->name('aikaipin.selection-proposals.images.show');
Route::get('/placement-evaluations', [AiProductPlacementTrackingController::class, 'aikaipinIndex'])->name('aikaipin.placement-evaluations.index');
Route::get('/placement-trackings/{tracking}', [AiProductPlacementTrackingController::class, 'showAikaipin'])->whereNumber('tracking')->name('aikaipin.placement-trackings.show');
Route::get('/placement-evaluations/product-options', [ProductLibraryController::class, 'placementEvaluationProductOptions'])->name('aikaipin.placement-evaluations.product-options');
Route::get('/placement-evaluations/products/{product}', [ProductLibraryController::class, 'showProductPlacementEvaluations'])->name('aikaipin.placement-evaluations.products.show');
Route::get('/placement-evaluations/{evaluation}/records/{record}/video', [ProductLibraryController::class, 'placementEvaluationRecordVideo'])->whereNumber('evaluation')->whereNumber('record')->name('aikaipin.placement-evaluations.records.video');
Route::post('/placement-evaluations', [ProductLibraryController::class, 'storePlacementEvaluation'])->name('aikaipin.placement-evaluations.store');
Route::get('/placement-evaluations/{evaluation}', [ProductLibraryController::class, 'showPlacementEvaluation'])->name('aikaipin.placement-evaluations.show');
Route::put('/placement-evaluations/{evaluation}', [ProductLibraryController::class, 'updatePlacementEvaluation'])->name('aikaipin.placement-evaluations.update');
Route::delete('/placement-evaluations/{evaluation}', [ProductLibraryController::class, 'destroyPlacementEvaluation'])->name('aikaipin.placement-evaluations.destroy');
Route::get('/paypal-risk', [PayPalRiskController::class, 'index'])->name('logistics.paypal-risk.index');
Route::get('/paypal-dispute-analysis', [PayPalDisputeAnalysisController::class, 'index'])->name('logistics.paypal-dispute-analysis.index');
Route::get('/credit-card-analysis', [\App\Portals\Logistics\Http\Controllers\CreditCardAnalysisController::class, 'index'])->name('logistics.credit-card-analysis.index');
Route::post('/credit-card-analysis/export', [\App\Portals\Logistics\Http\Controllers\CreditCardAnalysisController::class, 'export'])->name('logistics.credit-card-analysis.export');
Route::post('/credit-card-analysis/{refund}/handle', [\App\Portals\Logistics\Http\Controllers\CreditCardAnalysisController::class, 'handle'])->name('logistics.credit-card-analysis.handle');
Route::get('/apple-pay-analysis', [\App\Portals\Logistics\Http\Controllers\ApplePayAnalysisController::class, 'index'])->name('logistics.apple-pay-analysis.index');
Route::post('/apple-pay-analysis/export', [\App\Portals\Logistics\Http\Controllers\ApplePayAnalysisController::class, 'export'])->name('logistics.apple-pay-analysis.export');
Route::post('/apple-pay-analysis/{refund}/handle', [\App\Portals\Logistics\Http\Controllers\ApplePayAnalysisController::class, 'handle'])->name('logistics.apple-pay-analysis.handle');
Route::delete('/apple-pay-analysis/{refund}/delete', [\App\Portals\Logistics\Http\Controllers\ApplePayAnalysisController::class, 'destroy'])->name('logistics.apple-pay-analysis.delete');
Route::post('/paypal-dispute-analysis/export', [PayPalDisputeAnalysisController::class, 'export'])->name('logistics.paypal-dispute-analysis.export');
Route::post('/paypal-dispute-analysis/{dispute}/handle', [PayPalDisputeAnalysisController::class, 'handle'])->name('logistics.paypal-dispute-analysis.handle');
Route::post('/paypal-risk/accounts', [PayPalRiskController::class, 'store'])->name('logistics.paypal-risk.accounts.store');
Route::put('/paypal-risk/accounts/{account}', [PayPalRiskController::class, 'update'])->name('logistics.paypal-risk.accounts.update');
Route::get('/paypal-risk/accounts/{account}/detail', [PayPalRiskController::class, 'detail'])->name('logistics.paypal-risk.accounts.detail');
Route::get('/paypal-risk/accounts/{account}/export/{tab}', [PayPalRiskController::class, 'exportDetail'])->name('logistics.paypal-risk.accounts.export');
Route::post('/api/paypal/import', PayPalImportController::class)->name('logistics.paypal.import');
Route::get('/ai-product-requests', [AiProductController::class, 'operationIndex'])->name('ai-products.operation.index');
Route::post('/ai-product-requests', [AiProductController::class, 'operationStore'])->name('ai-products.operation.store');
Route::put('/ai-product-requests/{submission}', [AiProductController::class, 'operationUpdate'])->name('ai-products.operation.update');
Route::delete('/ai-product-requests/{submission}', [AiProductController::class, 'operationDestroy'])->name('ai-products.operation.destroy');
Route::get('/ai-product-reviews', [AiProductController::class, 'reviewIndex'])->name('ai-products.review.index');
Route::post('/ai-product-reviews/{submission}/approve', [AiProductController::class, 'reviewApprove'])->name('ai-products.review.approve');
Route::post('/ai-product-reviews/{submission}/reject', [AiProductController::class, 'reviewReject'])->name('ai-products.review.reject');
Route::get('auth/enterprise-logo/{file}', \App\Http\Controllers\LoginSiteLogoController::class)
    ->where('file', \App\Services\Authentication\LoginSiteLogo::FILE_PATTERN)->name('enterprise-login.logo');

Route::get('auth/session-status', \App\Http\Controllers\SessionStatusController::class)->withoutMiddleware([
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    \App\Http\Middleware\EnforceDingTalkSession::class,
]);

Route::prefix('uppay/risk/remediation')->name('uppay.risk.remediation.')->controller(\App\Portals\Uppay\RiskRemediationController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('/domain/{domain}', 'domain')->name('domain');
    Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    Route::post('/{id}', 'act')->whereNumber('id')->name('act');
});

Route::prefix('uppay')->name('uppay.risk.')->controller(\App\Portals\Uppay\RiskPortalController::class)->group(function (): void {
    Route::get('risk/{period}', 'index')->whereIn('period', ['10', '20', '30', '60', '90'])->name('index');
    Route::get('risk/{period}/alerts/{alert}', 'detail')->whereIn('period', ['10', '20', '30', '60', '90'])
        ->whereNumber('alert')->name('detail');
    Route::get('risk/{period}/checks/{revision}/alerts/{alert}', 'displayDetail')->whereIn('period', ['10', '20', '30', '60', '90'])
        ->where('revision', '[a-f0-9]{64}')->whereNumber('alert')->name('display.detail');
    Route::get('risk-permissions', 'permissions')->name('permissions');
    Route::post('risk-permissions', 'savePermissions')->name('permissions.save');
});

Route::prefix('uppay/product-analysis')->name('uppay.product-analysis.')
    ->controller(\App\Portals\Uppay\ProductAnalysisController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('list', 'listData')->name('list');
        Route::get('totals', 'totals')->name('totals');
        Route::get('detail', 'detail')->name('detail');
        Route::post('catalog/export', 'export')->name('export');
        Route::post('catalog/import', 'reviewTags')->name('catalog.import');
        Route::post('catalog/tag', 'saveTag')->name('catalog.tag');
        Route::post('catalog/assign', 'assign')->name('catalog.assign');
        Route::post('catalog/merge', 'merge')->name('catalog.merge');
        Route::post('catalog/undo', 'undo')->name('catalog.undo');
        Route::post('preview', 'preview')->name('preview');
        Route::post('import', 'import')->name('import');
    });

Route::fallback([PortalEntryController::class, 'fallback']);
