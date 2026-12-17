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
            ...$this->store->options(),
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
                'canEdit' => $context['user']->isAdministrator(),
            ])->render(),
            'total' => number_format($products->total()),
            'label' => __(in_array($filters['view'] ?? '', ['categories', 'tags'], true) ? 'uppay_catalog.tag_total' : 'uppay_products.total', ['count' => $products->total()]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function totals(Request $request): Response
    {
        $context = $this->viewer($request);
        if ($context instanceof Response) {
            return $context;
        }

        $totals = $this->store->metrics($this->listFilters($request));
        $rate = $totals->order_count > 0 ? 100 * $totals->dispute_count / $totals->order_count : 0;

        return response()->json([
            'product_count' => number_format($totals->product_count),
            'pending_count' => number_format($totals->pending_count),
            'tag_count' => number_format($totals->tag_count),
            'category_count' => number_format($totals->category_count),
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
            ...$this->scopeRules($request),
            'sort' => ['nullable', Rule::in(['order_count', 'dispute_count', 'dispute_rate'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', Rule::in([20, 50, 100])],
            'page' => 'nullable|integer|min:1|max:1000000',
        ], __('uppay_products.validation'))->validate();
    }

    private function scopeRules(Request $request): array
    {
        return [
            'view' => ['nullable', Rule::in(['categories', 'tags', 'products', 'pending'])],
            'category' => 'nullable|integer|min:0',
            'services' => ['nullable', Rule::in(['exclude', 'include', 'only'])],
            'shop' => 'nullable|integer|min:1',
            'owner' => 'nullable|integer|min:1',
            'tag' => 'nullable|integer|min:0',
            'state' => ['nullable', Rule::in(['single', 'merged'])],
            'minimum' => 'nullable|integer|min:1|max:1000000000',
            'q' => 'nullable|string|max:120',
            'search_type' => ['nullable', Rule::in(['auto', 'name', 'sku', 'code', 'category'])],
            'from' => 'nullable|date_format:Y-m-d',
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
        ];
    }

    public function export(Request $request, ProductCatalogExcel $excel): Response
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in(['report', 'all', 'pending', 'selected'])],
            'ids' => 'required_if:scope,selected|array|max:20000',
            'ids.*' => 'integer|min:1|distinct',
        ]);
        if ($data['scope'] === 'report') {
            $context = $this->viewer($request);
            if ($context instanceof Response) {
                return $context;
            }
        } else {
            $this->importer($request);
        }

        return $excel->export($data['scope'], $data['ids'] ?? [], $this->listFilters($request));
    }

    public function reviewTags(Request $request, ProductCatalogExcel $excel, ProductCatalog $catalog): Response
    {
        $user = $this->importer($request);
        $data = $request->validate([
            'file' => 'required|file|max:10240',
            'overwrite' => 'nullable|boolean',
            'version' => 'sometimes|required|string|size:64',
        ]);
        $review = $excel->review($data['file'], $request->boolean('overwrite'));
        if (!isset($data['version'])) {
            return response()->json([
                'html' => view('portals.uppay.product-tag-preview', $review)->render(),
                'rows' => $review['rows'], 'labels' => __('uppay_catalog.status'),
                'version' => $review['version'], 'ready' => count($review['names']),
            ])->header('Cache-Control', 'private, no-store');
        }
        if (!hash_equals($review['version'], $data['version']) || !$review['names']) {
            throw ValidationException::withMessages(['file' => __('uppay_catalog.changed')]);
        }
        $added = $catalog->assign($review['names'], $user, $review['expected'], $review['parents'], $review['fingerprint']);

        return response()->json([
            'type' => $added < count($review['rows']) ? 'warning' : 'success',
            'message' => __('uppay_catalog.import_summary', [
                'updated' => $added, 'skipped' => count($review['rows']) - $review['failed'] - $added, 'failed' => $review['failed'],
            ]),
        ]);
    }

    public function saveTag(Request $request, ProductCatalog $catalog): Response
    {
        $user = $this->importer($request);
        $data = $request->validate([
            'level' => 'nullable|in:category,tag',
            'tag_id' => 'nullable|integer|min:1',
            'tag_name' => $this->nameRules('required'),
            'category_id' => 'required_if:level,tag|nullable|integer|min:1',
            'is_service' => 'sometimes|boolean',
        ]);
        if (($data['level'] ?? '') === 'category') {
            $catalog->saveCategory($data['category_id'] ?? null, ProductCatalog::categoryName($data['tag_name']), $request->boolean('is_service'), $user);
        } else {
            $catalog->saveTag($data['tag_id'] ?? null, trim($data['tag_name']), $user, $data['category_id'] ?? null);
        }

        return response()->json(['message' => __('uppay_catalog.saved')]);
    }

    private function nameRules(string $presence): array
    {
        return [$presence, 'nullable', 'string', 'max:80', 'not_regex:/^[=+]|\p{C}/u'];
    }

    public function assign(Request $request, ProductCatalog $catalog): Response
    {
        $user = $this->importer($request);
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:20000', 'ids.*' => 'integer|min:1|distinct',
            'clear' => 'sometimes|boolean',
            'tag_name' => $this->nameRules('required_unless:clear,1'),
            'category_name' => $this->nameRules('sometimes'),
        ]);
        $name = $request->boolean('clear') ? '' : trim($data['tag_name']);
        $updated = $catalog->assign(array_fill_keys($data['ids'], $name), $user,
            parents: [mb_strtolower($name) => $data['category_name'] ?? '']);

        return response()->json(['message' => __('uppay_catalog.assigned', ['count' => $updated])]);
    }

    public function merge(Request $request, ProductCatalog $catalog): Response
    {
        $user = $this->importer($request);
        $data = $request->validate([
            'ids' => 'required|array|min:2|max:200', 'ids.*' => 'integer|min:1|distinct',
            'version' => 'sometimes|required|string|size:64',
            'main' => 'required_with:version|integer|min:1',
            'image' => 'required_with:version|integer|min:1',
            'title' => 'required_with:version|string|max:500',
            'tag_name' => $this->nameRules('present_with:version'),
            'category_name' => $this->nameRules('sometimes'),
        ]);
        if (!isset($data['version'])) {
            $preview = $catalog->preview($data['ids']);

            return response()->json(['html' => view('portals.uppay.product-merge', $preview)->render()])
                ->header('Cache-Control', 'private, no-store');
        }
        $catalog->merge($data, $user);

        return response()->json(['message' => __('uppay_catalog.merged_done')]);
    }

    public function undo(Request $request, ProductCatalog $catalog): Response
    {
        $user = $this->importer($request);
        $data = $request->validate([
            'product' => 'required|integer|min:1', 'event' => 'required|integer|min:1', 'revision' => 'required|integer|min:0',
        ]);
        $catalog->undo($data['product'], $data['event'], $data['revision'], $user);

        return response()->json(['message' => __('uppay_catalog.undone')]);
    }

    public function detail(Request $request): Response
    {
        $context = $this->viewer($request);
        if ($context instanceof Response) {
            return $context;
        }

        $legacy = $request->filled('store_id');
        $product = $request->filled('product');
        $filters = $request->validate([
            ...$this->scopeRules($request),
            'tag' => [Rule::requiredIf(!$product && !$legacy && !$request->filled('category')), 'nullable', 'integer', 'min:0'],
            'category' => [Rule::requiredIf(!$product && !$legacy && $request->query('view') === 'categories'), 'nullable', 'integer', 'min:0'],
            'product' => 'nullable|integer|min:1',
            'store_id' => 'nullable|integer|min:1',
            'platform' => 'required_with:store_id|string|max:30',
            'identity_type' => ['required_with:store_id', Rule::in(['product', 'sku', 'variation', 'line', 'unidentified'])],
            'identity_value' => 'required_with:store_id|string|max:255',
            'tab' => ['required', Rule::in($product
                ? ['overview', 'orders', 'disputes', 'trend', 'sources', 'history']
                : ['overview', 'orders', 'disputes', 'trend'])],
            'unit' => ['nullable', Rule::in(['day', 'week', 'month'])],
            'period_from' => 'required_with:period_to|date_format:Y-m-d',
            'period_to' => 'required_with:period_from|date_format:Y-m-d|after_or_equal:period_from',
            'undated' => 'nullable|boolean',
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
            'type' => $added < count($orders) ? 'warning' : 'success',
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
