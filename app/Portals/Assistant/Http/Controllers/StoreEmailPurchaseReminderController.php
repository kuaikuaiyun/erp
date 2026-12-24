<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AssistantDomainStore;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantFashionOperationAnalyticsService;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Fashion\OperationProjectCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class StoreEmailPurchaseReminderController extends Controller
{
    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly AssistantPortalAuthorizationService $authorization,
        private readonly AssistantFashionOperationAnalyticsService $operations,
    ) {}

    public function __invoke(Request $request, AssistantDomainStore $domainStore): RedirectResponse|Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }

        $code = $request->input('project_code');
        abort_unless($code === null || is_string($code), 404);
        $project = $code === null ? null : OperationProjectCatalog::get($code);
        $user = $context['user'];
        $this->authorization->ensureCanAccessStoreAnalytics($context['portal'], $user, $project);

        // Always check the current store. Access to a historical payment does not grant
        // control of a store that has moved to a different project.
        $stores = $this->authorization->scopeDomainStores(AssistantDomainStore::query(), $user)
            ->whereKey($domainStore->getKey());
        if ($project === null) {
            $stores->where('site_builder', 'shopify');
        } else {
            $stores->whereIn(DB::raw('TRIM(assistant_domain_stores.project)'), $this->operations->projectNames($code));
        }

        $data = $request->validate([
            'exempt' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $exempt = (bool) $data['exempt'];
        $reason = trim((string) ($data['reason'] ?? ''));

        $domainStore->getConnection()->transaction(function () use ($stores, $exempt, $reason, $user): void {
            $store = $stores->lockForUpdate()->first();
            abort_unless($store, 403);
            $store->forceFill([
                'email_purchase_reminder_exempt' => $exempt,
                'email_purchase_reminder_exempt_reason' => $exempt && $reason !== '' ? $reason : null,
                'email_purchase_reminder_exempted_by' => $exempt ? $user->getKey() : null,
                'email_purchase_reminder_exempted_at' => $exempt ? now() : null,
            ])->save();
        });

        return back()->with('success', __($exempt
            ? 'assistant.store_email_purchase_reminder.exempted'
            : 'assistant.store_email_purchase_reminder.restored'));
    }
}
