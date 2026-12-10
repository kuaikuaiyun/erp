<?php

namespace App\Portals\Uppay;

use App\Portal\Http\Controllers\PortalEntryController;
use App\Services\DepartmentAuthorizationService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class ProductAnalysisController
{
    public const PERMISSION = 'portal.uppay.product_analysis';

    public function __construct(
        private readonly PortalEntryController $entry,
        private readonly DepartmentAuthorizationService $authorization,
        private readonly ProductAnalysisStore $store,
    ) {}

    public function index(Request $request): Response
    {
        $context = $this->viewer($request);
        if ($context instanceof Response) {
            return $context;
        }

        return response()->view('portals.uppay.product-analysis', $context + [
            'filters' => $this->listFilters($request),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function listData(Request $request): Response
    {
        $context = $this->viewer($request);
        if ($context instanceof Response) {
            return $context;
        }

        $filters = $this->listFilters($request);
        $products = $this->store->products($filters)->withPath(route('uppay.product-analysis.index'));

        return response()->json([
            'html' => view('portals.uppay.product-analysis-records', [
                'filters' => Arr::except($filters, 'page'),
                'products' => $products,
            ])->render(),
            'total' => number_format($products->total()),
            'label' => __('uppay_products.total', ['count' => $products->total()]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function totals(Request $request): Response
    {
        $context = $this->viewer($request);
        if ($context instanceof Response) {
            return $context;
        }

        $totals = $this->store->orderTotals($this->listFilters($request));
        $rate = $totals->order_count > 0 ? 100 * $totals->dispute_count / $totals->order_count : 0;

        return response()->json([
            'rate' => number_format($rate, 2).'%',
            'note' => __('uppay_products.overall_dispute_counts', [
                'disputed' => number_format($totals->dispute_count),
                'paid' => number_format($totals->order_count),
            ]),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function listFilters(Request $request): array
    {
        return Validator::make($request->query(), [
            'q' => 'nullable|string|max:120',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
            'sort' => ['nullable', Rule::in(['order_count', 'dispute_count', 'dispute_rate'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', Rule::in([20, 50, 100])],
            'page' => 'nullable|integer|min:1|max:1000000',
        ], __('uppay_products.validation'))->validate();
    }

    public function detail(Request $request): Response
    {
        $context = $this->viewer($request);
        if ($context instanceof Response) {
            return $context;
        }

        $filters = $request->validate([
            'store_id' => 'required|integer|min:1',
            'platform' => 'required|string|max:30',
            'identity_type' => ['required', Rule::in(['product', 'sku', 'variation', 'unidentified'])],
            'identity_value' => 'required|string|max:255',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
            'tab' => ['required', Rule::in(['overview', 'orders', 'disputes'])],
            'page' => 'nullable|integer|min:1|max:1000000',
            'per_page' => ['nullable', 'integer', Rule::in([5, 10, 20])],
            'keyword' => 'nullable|string|max:100',
        ], __('uppay_products.detail_validation'));
        $detail = $this->store->detail($filters);
        abort_if($detail === null, 404, __('uppay_products.detail_missing'));

        return response()->json([
            'html' => view('portals.uppay.product-analysis-detail', $detail + ['filters' => $filters])->render(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function viewer(Request $request): array|Response
    {
        $context = $this->entry->portalContext($request);
        if (is_array($context)) {
            abort_unless($context['portal']->code === 'uppay', 404);
            $user = $context['user'];
            abort_unless($user->isAdministrator()
                || $this->authorization->hasPermissionForPortal($user, $context['portal'], self::PERMISSION), 403);
        }

        return $context;
    }

    public function preview(Request $request): Response
    {
        $this->importer($request);
        [$numbers, $duplicates] = $this->numbers($request);
        $matches = $this->store->matches($numbers);
        $lines = array_map(fn (string $number) => [
            'number' => $number,
            'matches' => $matches->get($number, collect())->map(fn (object $order) => [
                'id' => (string) $order->id,
                'store' => $order->shop_name ?: $order->domain,
                'domain' => $order->domain,
                'platform' => $order->source_platform,
                'paid_at' => $order->paid_at_utc,
                'registered' => $order->dispute_id !== null,
            ])->values(),
        ], $numbers);

        return response()->json(compact('lines', 'duplicates'))->header('Cache-Control', 'private, no-store');
    }

    public function import(Request $request): Response
    {
        $userId = $this->importer($request);
        [$numbers] = $this->numbers($request);
        $data = $request->validate([
            'orders' => 'required|array|min:1|max:200',
            'orders.*' => 'required|integer|min:1|distinct',
        ], __('uppay_products.validation'));
        $matches = $this->store->matches($numbers);
        $orders = [];
        foreach ($data['orders'] as $line => $id) {
            $number = $numbers[$line] ?? null;
            $order = $number === null ? null : $matches->get($number, collect())
                ->first(fn (object $candidate) => (string) $candidate->id === (string) $id);
            if (! $order) {
                throw ValidationException::withMessages(['orders' => __('uppay_products.changed')]);
            }
            $orders[] = $order;
        }
        $added = $this->store->record($orders, $userId);

        return response()->json([
            'message' => __('uppay_products.import_done', ['added' => $added, 'skipped' => count($orders) - $added]),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function importer(Request $request): int
    {
        $context = $this->entry->portalContext($request);
        abort_if($context instanceof Response, 403);
        abort_unless($context['portal']->code === 'uppay', 404);
        abort_unless($context['user']->isAdministrator(), 403);

        return (int) $context['user']->getKey();
    }

    private function numbers(Request $request): array
    {
        $data = $request->validate(['numbers' => 'required|string|max:25000'], __('uppay_products.validation'));
        $lines = array_values(array_filter(array_map(
            ProductAnalysisStore::orderNumber(...), preg_split('/\R/u', $data['numbers']) ?: [],
        ), fn (string $line) => $line !== ''));
        if ($lines === [] || count($lines) > 200 || collect($lines)->contains(fn (string $line) => mb_strlen($line) > 100)) {
            throw ValidationException::withMessages(['numbers' => __('uppay_products.number_limits')]);
        }
        $numbers = array_values(array_unique($lines));

        return [$numbers, count($lines) - count($numbers)];
    }
}
