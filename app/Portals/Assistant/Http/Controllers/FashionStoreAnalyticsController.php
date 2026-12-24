<?php

namespace App\Portals\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\AssistantDomainStoreOperationHistory;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Assistant\AssistantEmailPurchaseSyncService;
use App\Portals\Assistant\AssistantFashionOperationAnalyticsService;
use App\Portals\Assistant\AssistantFashionStoreAnalyticsCsvExportService;
use App\Portals\Assistant\AssistantFashionStoreAnalyticsService;
use App\Portals\Assistant\AssistantPortalAuthorizationService;
use App\Portals\Fashion\OperationProjectCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class FashionStoreAnalyticsController extends Controller
{
    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly AssistantPortalAuthorizationService $authorization,
        private readonly AssistantEmailPurchaseSyncService $emailPurchases,
        private readonly AssistantFashionStoreAnalyticsCsvExportService $csvExporter,
        private readonly AssistantFashionStoreAnalyticsService $analytics,
        private readonly AssistantFashionOperationAnalyticsService $operations,
    ) {}

    public function index(Request $request): Response|View
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) return $context;
        $this->authorization->assertAssistantPortal($context['portal']);
        $this->authorization->ensureCanViewShopifyAnalytics($context['user']);
        $projectCode = (string) $request->query('project_code', 'fuzhuang');
        abort_unless(array_key_exists($projectCode, OperationProjectCatalog::all()), 404);
        $project = OperationProjectCatalog::get($projectCode);

        $filters = $this->reportFilters($request, $context['user'], $projectCode);
        $candidates = $this->stores($context['user'], $filters, $project);
        $query = $this->analytics->rows($candidates, $filters);

        // The trial view is read-only. Email reminders manage today's stores in the original view.
        $emailReminderStores = $filters['operations'] ? collect() : $this->emailPurchaseReminderStores($context['user'], $project);

        $summaryRow = (clone $query)->reorder()->select([
            DB::raw('COUNT(*) row_count'),
            DB::raw('COUNT(DISTINCT assistant_domain_stores.id) stores_count'),
            DB::raw('COALESCE(SUM(fashion_metrics.orders_count),0) orders_count'),
            DB::raw('COALESCE(SUM(fashion_metrics.total_sales),0) total_sales'),
            DB::raw('COUNT(DISTINCT fashion_metrics.assistant_domain_store_id) active_stores_count'),
        ])
            ->first();
        $sortColumns = [
            'shop_name' => 'assistant_domain_stores.shop_name', 'domain' => 'assistant_domain_stores.domain',
            'email_purchased' => 'assistant_domain_stores.email_purchased',
            'platform' => 'assistant_domain_stores.site_builder', 'orders_count' => 'fashion_metrics.orders_count',
            'total_sales' => 'fashion_metrics.total_sales', 'average_order_value' => 'fashion_metrics.average_order_value',
            'last_paid_at' => 'fashion_metrics.last_paid_at',
        ];
        $sortColumn = $sortColumns[$filters['sort']] ?? $sortColumns['total_sales'];
        if ($filters['operations'] && in_array($filters['sort'], ['shop_name', 'domain'], true)) {
            $sortColumn = $filters['sort']; // Use the selected history value.
        } else {
            $query->orderByRaw("CASE WHEN {$sortColumn} IS NULL THEN 1 ELSE 0 END");
        }
        $query->orderBy($sortColumn, $filters['direction'])->orderBy('assistant_domain_stores.id')
            ->orderBy('fashion_metrics.last_paid_at')->orderBy('fashion_metrics.snapshot_id');
        $stores = $query->paginate($filters['per_page'], total: (int) $summaryRow->row_count)->withQueryString();
        $stores->through(fn (AssistantDomainStore $store) => $store->setAttribute(
            'ownership_period', $this->analytics->ownershipPeriod($store, $filters)
        ));

        $totalSales = (float) ($summaryRow?->total_sales ?? 0);
        $ordersCount = (int) ($summaryRow?->orders_count ?? 0);
        return view('portals.assistant.fashion-store-analytics.index', [
            'portal' => $context['portal']->loadMissing('menus'), 'user' => $context['user'],
            'stores' => $stores, 'filters' => $filters,
            'emailReminderStores' => $emailReminderStores,
            'reportProject' => $project,
            'reportProjectLabel' => OperationProjectCatalog::shortName($projectCode),
            'canSwitchStatistics' => $this->canSwitchStatistics($context['user'], $projectCode),
            'unmatchedPayments' => $filters['operations']
                ? $this->operations->unmatchedCount($this->analytics->paidOrders(), $candidates, $filters) : 0,
            'teamOptions' => $filters['operations']
                ? $this->operations->teams($candidates, $filters) : $this->visibleTeamOptions($context['user'], $project),
            'timezoneOptions' => $this->timezoneOptions(),
            'summary' => ['stores_count' => (int) ($summaryRow?->stores_count ?? 0),
                'active_stores_count' => (int) ($summaryRow?->active_stores_count ?? 0),
                'email_purchase_reminder_count' => $emailReminderStores->count(),
                'orders_count' => $ordersCount, 'total_sales' => $totalSales,
                'average_order_value' => $ordersCount > 0 ? $totalSales / $ordersCount : 0],
        ]);
    }

    public function export(Request $request): Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) return $context;
        $this->authorization->assertAssistantPortal($context['portal']);
        $this->authorization->ensureCanViewShopifyAnalytics($context['user']);
        $projectCode = (string) $request->query('project_code', 'fuzhuang');
        abort_unless(array_key_exists($projectCode, OperationProjectCatalog::all()), 404);
        $project = OperationProjectCatalog::get($projectCode);
        $filters = $this->reportFilters($request, $context['user'], $projectCode);
        $groupBy = in_array($request->input('group_by'), ['store', 'date'], true) ? (string) $request->input('group_by') : 'store';

        return $this->csvExporter->download(
            $this->stores($context['user'], $filters, $project),
            $filters,
            $groupBy,
            OperationProjectCatalog::shortName($projectCode),
        );
    }

    /** @param array<string,mixed> $filters */
    private function canSwitchStatistics(AdminUser $user, string $projectCode): bool
    {
        return $projectCode === 'fuzhuang' && (int) $user->getKey() === 1;
    }

    private function reportFilters(Request $request, AdminUser $user, string $projectCode): array
    {
        $preview = $request->query('statistics') === 'operations';
        if ($preview) {
            abort_unless($this->canSwitchStatistics($user, $projectCode), 403);
            $history = new AssistantDomainStoreOperationHistory();
            abort_unless($history->getConnection()->getSchemaBuilder()->hasTable($history->getTable()),
                503, __('assistant.fashion_store_analytics.history_unavailable'));
        }
        $region = $preview ? ($request->query('region') ?? '') : '';
        abort_unless(in_array($region, ['', AssistantFashionOperationAnalyticsService::UNSET, ...AssistantDomainStore::REGION_CODES], true), 422);

        return $this->filters($request) + ['operations' => $preview, 'region' => $region];
    }

    private function stores(AdminUser $user, array $filters, array $project): Builder
    {
        if ($filters['operations']) {
            $authorized = $this->authorization->scopeDomainStores(AssistantDomainStore::query(), $user);
            if ($filters['email_purchased'] !== '') {
                $this->emailPurchases->applyPurchaseFilter($authorized, $filters['email_purchased'] === '1');
            }

            return $this->operations->candidates($authorized, $filters);
        }

        return $this->visibleProjectStores($user, $project)
            ->when($filters['shop_name'] !== '', fn (Builder $q) => $q->where('assistant_domain_stores.shop_name', 'like', '%'.$filters['shop_name'].'%'))
            ->when($filters['domain'] !== '', fn (Builder $q) => $q->where('assistant_domain_stores.domain', 'like', '%'.$filters['domain'].'%'))
            ->when($filters['platform'] !== '', fn (Builder $q) => $filters['platform'] === 'xshoppy'
                ? $q->whereRaw("LOWER(TRIM(site_builder)) IN ('xshoppy','xshopy')")
                : $q->whereRaw('LOWER(TRIM(site_builder)) = ?', [$filters['platform']]))
            ->when($filters['team'] !== [], function (Builder $q) use ($filters): void {
                $q->where(function (Builder $teams) use ($filters): void {
                    foreach ($filters['team'] as $team) {
                        $teams->orWhereJsonContains('assistant_domain_stores.team', $team);
                    }
                });
            })
            ->when($filters['email_purchased'] !== '', function (Builder $q) use ($filters): void {
                $this->emailPurchases->applyPurchaseFilter($q, $filters['email_purchased'] === '1');
            });
    }

    private function visibleProjectStores(AdminUser $user, array $project): Builder
    {
        return $this->authorization->scopeDomainStores(AssistantDomainStore::query(), $user)
            ->whereIn(DB::raw('TRIM(assistant_domain_stores.project)'), OperationProjectCatalog::storeProjectNames($project));
    }

    /** @return list<string> */
    private function visibleTeamOptions(AdminUser $user, array $project): array
    {
        $stores = $this->visibleProjectStores($user, $project)
            ->select(['id', 'team'])
            ->whereNotNull('team');
        $teams = [];

        foreach ($stores->lazyById() as $store) {
            foreach (AssistantDomainStore::normalizeMultiValue($store->getRawOriginal('team')) as $team) {
                $teams[$team] = $team;
            }
        }

        natcasesort($teams);

        return array_values($teams);
    }

    /** @param array<string,mixed> $project */
    private function emailPurchaseReminderStores(AdminUser $user, array $project)
    {
        $metrics = $this->analytics->paidOrders()
            ->selectRaw('assistant_domain_store_id, COUNT(*) orders_count, COALESCE(SUM(total_amount),0) total_sales')
            ->groupBy('assistant_domain_store_id');

        return $this->authorization->scopeDomainStores(AssistantDomainStore::query(), $user)
            ->with('ownerUser:id,name,username')
            ->whereIn(DB::raw('TRIM(project)'), OperationProjectCatalog::storeProjectNames($project))
            ->where('assistant_domain_stores.email_purchased', false)
            ->where('assistant_domain_stores.email_purchase_reminder_exempt', false)
            ->joinSub($metrics, 'email_reminder_metrics', fn ($join) => $join
                ->on('assistant_domain_stores.id', '=', 'email_reminder_metrics.assistant_domain_store_id'))
            ->select('assistant_domain_stores.*')
            ->addSelect([
                'email_reminder_metrics.orders_count as analytics_orders_count',
                'email_reminder_metrics.total_sales as analytics_total_sales',
            ])
            ->orderBy('assistant_domain_stores.shop_name')
            ->orderBy('assistant_domain_stores.domain')
            ->get();
    }

    /** @return array<string,mixed> */
    private function filters(Request $request): array
    {
        $requestedTimezone = (string) $request->input('timezone');
        $timezone = array_key_exists($requestedTimezone, $this->timezoneOptions())
            ? $requestedTimezone
            : 'Asia/Shanghai';
        $today = now($timezone)->toDateString();
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('from_date')) ? (string) $request->input('from_date') : $today;
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->input('to_date')) ? (string) $request->input('to_date') : $from;
        if ($from > $to) [$from, $to] = [$to, $from];
        $sort = (string) $request->input('sort', 'total_sales');
        $allowedSorts = ['shop_name','domain','email_purchased','platform','orders_count','total_sales','average_order_value','last_paid_at'];
        $perPage = (int) $request->input('per_page', 20);

        return ['shop_name' => trim((string) $request->input('shop_name')), 'domain' => trim((string) $request->input('domain')),
            'platform' => '',
            'team' => $this->stringList($request->input('team', [])), 'owner_assignment' => in_array($request->input('owner_assignment'), ['assigned','unassigned'], true) ? $request->input('owner_assignment') : '',
            'email_purchased' => in_array((string) $request->input('email_purchased'), ['0','1'], true) ? (string) $request->input('email_purchased') : '',
            'timezone' => $timezone, 'from_date' => $from, 'to_date' => $to,
            'sort' => in_array($sort, $allowedSorts, true) ? $sort : 'total_sales',
            'direction' => strtolower((string) $request->input('direction')) === 'asc' ? 'asc' : 'desc',
            'per_page' => in_array($perPage, [20,50,100], true) ? $perPage : 20];
    }

    /** @return list<string> */
    private function stringList(mixed $value): array
    {
        $values = is_array($value) ? $value : [$value];

        return collect($values)
            ->filter(static fn (mixed $item): bool => is_scalar($item))
            ->map(static fn (mixed $item): string => trim((string) $item))
            ->filter(static fn (string $item): bool => $item !== '')
            ->unique()
            ->take(50)
            ->values()
            ->all();
    }

    /** @return array<string,string> */
    private function timezoneOptions(): array
    {
        $options = [];
        for ($offset = -12; $offset <= 14; $offset++) {
            $timezone = $offset === 8
                ? 'Asia/Shanghai'
                : ($offset === 0 ? 'UTC' : 'Etc/GMT'.($offset > 0 ? '-'.$offset : '+'.abs($offset)));
            $label = 'UTC'.sprintf('%+03d:00', $offset);
            $options[$timezone] = $offset === 8 ? $label.'（上海时间）' : $label;
        }

        return $options;
    }
}
