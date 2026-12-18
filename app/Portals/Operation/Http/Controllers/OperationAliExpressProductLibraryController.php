<?php

namespace App\Portals\Operation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AliExpressProcurementApp;
use App\Models\AliExpressSelectionProduct;
use App\Models\AliExpressSelectionSku;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Operation\AliExpressProductDetailService;
use App\Portals\Operation\AliExpressProductImageProxy;
use App\Portals\Operation\AliExpressShopifyPublisher;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class OperationAliExpressProductLibraryController extends Controller
{
    private const MENU = 'operation_aliexpress_product_library';
    private const VIEW = 'portals.operation.aliexpress-product-library.';
    private const TIMEZONE = 'Asia/Shanghai';
    private const PRICING = ['costShare' => 30, 'discount' => 20];
    private const COST_FIELDS = ['supplier_original_price', 'estimated_shipping_fee', 'estimated_tax_fee', 'supplier_currency', 'shipping_pending'];

    public function __construct(private readonly PortalEntryController $entries)
    {
    }

    public function index(Request $request): Response|View
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }

        $validator = Validator::make($request->query(), [
            'keyword' => ['nullable', 'string', 'max:191'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if ($validator->fails()) {
            return redirect()->route('operation.aliexpress-product-library.index')
                ->with('library_error', __(self::MENU.'.invalid_filters'));
        }
        $filters = array_replace(['keyword' => '', 'from' => '', 'to' => ''], $validator->validated());
        $filters['keyword'] = trim((string) $filters['keyword']);
        if ($filters['from'] && $filters['to'] && $filters['from'] > $filters['to']) {
            return redirect()->route('operation.aliexpress-product-library.index')
                ->with('library_error', __(self::MENU.'.invalid_dates'));
        }
        $perPage = $request->integer('per_page', 50);
        $perPage = in_array($perPage, [20, 50, 100], true) ? $perPage : 50;

        $query = $this->products();
        if ($filters['keyword'] !== '') {
            // Underscores are part of valid ERP SKUs, not single-character wildcards.
            $like = '%'.strtr($filters['keyword'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $query) use ($like): void {
                $query->whereRaw("name LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("supplier_product_id LIKE ? ESCAPE '!'", [$like])
                    ->orWhereHas('skus', fn (Builder $skus) => $skus->where('is_enabled', true)
                        ->whereRaw("sku LIKE ? ESCAPE '!'", [$like]));
            });
        }
        if ($filters['from']) {
            $query->where('library_updated_at', '>=', CarbonImmutable::parse($filters['from'], self::TIMEZONE)->utc());
        }
        if ($filters['to']) {
            $query->where('library_updated_at', '<', CarbonImmutable::parse($filters['to'], self::TIMEZONE)->addDay()->utc());
        }
        $products = $query->orderByDesc('library_updated_at')->orderByDesc('id')
            ->paginate($perPage)->appends($filters + ['per_page' => $perPage]);
        if ($products->currentPage() > $products->lastPage()) {
            return redirect()->to($products->url($products->lastPage()));
        }
        $products->through(fn (AliExpressSelectionProduct $product) => $this->presentation($product));

        return view(self::VIEW.'index', $context + compact('products', 'filters', 'perPage'));
    }

    public function image(Request $request, string $token, AliExpressProductImageProxy $images): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }

        return $images->respond($token);
    }

    public function dialog(Request $request, int $product, string $mode): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }

        $record = $this->products($product)->firstOrFail();
        abort_if($record->skus->isEmpty(), 404);

        return response()->view(self::VIEW.'partials.detail', [
            'product' => $this->presentation($record),
            'publish' => $mode === 'publish',
        ])->header('Cache-Control', 'private, no-store');
    }

    public function preview(Request $request, int $product, AliExpressProductDetailService $details, AliExpressShopifyPublisher $publisher): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }
        $record = $this->source($product);
        $user = $context['user'];
        $stores = $publisher->choices($user, $record);
        try {
            $preview = $details->preview($record, $user);
            $failure = null;
        } catch (ValidationException $exception) {
            $preview = null;
            $failure = AliExpressProductDetailService::catalogText($exception->getMessage()) ?: __(self::MENU.'.fetch_failed');
        } catch (\Throwable) {
            $preview = null;
            $failure = __(self::MENU.'.fetch_failed');
        }

        $rate = AliExpressProcurementApp::query()->find(AliExpressProcurementApp::CONFIGURATION_ID, ['reference_tax_rate'])?->reference_tax_rate
            ?? AliExpressProcurementApp::DEFAULT_REFERENCE_TAX_RATE;
        $rate = (string) BigDecimal::of($rate)->strippedOfTrailingZeros();
        $costs = $record->skus->mapWithKeys(fn ($sku) => [$sku->id => $this->previewCost($sku, $rate)]);

        return response()->view(self::VIEW.'partials.shopify', compact('preview', 'stores', 'failure', 'costs', 'rate') + ['pricing' => self::PRICING])
            ->header('Cache-Control', 'private, no-store');
    }

    public function review(Request $request, int $product, AliExpressProductDetailService $details, AliExpressShopifyPublisher $publisher): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }
        $data = $this->validated($request, [
            'token' => ['required', 'alpha_num:ascii', 'size:48'],
            'stores' => ['required', 'array', 'list', 'min:1', 'max:6'],
            'stores.*' => ['required', 'integer', 'min:1', 'distinct'],
            'title' => ['required', 'string', 'max:255'],
            'status' => ['required', 'in:DRAFT,ACTIVE'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/D'],
            'gallery' => ['required', 'array', 'list', 'min:1', 'max:250'],
            'gallery.*' => ['integer', 'min:0', 'distinct'],
            'variants' => ['required', 'array', 'list', 'min:1', 'max:250'],
            'variants.*' => ['array:id,price,quantity'],
            'variants.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'variants.*.price' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,8}(\.\d{1,2})?$/D'],
            'variants.*.quantity' => ['required', 'integer', 'between:1,2147483647'],
        ]);
        $publisher->checkStores($context['user'], $data['stores']);

        return response()->json($details->review($this->source($product), $context['user'], $data))
            ->header('Cache-Control', 'private, no-store');
    }

    public function shopify(Request $request, int $product, AliExpressShopifyPublisher $publisher): Response
    {
        $context = $this->context($request);
        if ($context instanceof Response) {
            return $context;
        }
        $data = $this->validated($request, [
            'store' => ['required', 'integer', 'min:1'],
            'ticket' => ['required_without:resume', 'prohibits:resume', 'alpha_num:ascii', 'size:48'],
            'resume' => ['required_without:ticket', 'integer', 'min:1'],
        ]);

        return response()->json($publisher->publish(
            $context['user'], $this->source($product), (int) $data['store'], $data['ticket'] ?? null, $data['resume'] ?? null,
        ))->header('Cache-Control', 'private, no-store');
    }

    private function validated(Request $request, array $rules): array
    {
        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            throw ValidationException::withMessages(['product' => __(self::MENU.'.invalid_input')]);
        }

        return $validator->validated();
    }

    private function source(int $id): AliExpressSelectionProduct
    {
        $product = AliExpressSelectionProduct::with(['skus' => fn ($q) => $q->where('is_enabled', true)
            ->select(['id', 'product_id', 'sku', 'sku_key', 'attribute', 'supplier_sku', 'supplier_sku_attr', 'is_enabled', 'supplier_price', ...self::COST_FIELDS])])
            ->findOrFail($id, ['id', 'supplier_product_id', 'name']);
        abort_if($product->skus->isEmpty(), 404);

        return $product;
    }

    private function context(Request $request): array|Response
    {
        $context = $this->entries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        $portal = $context['portal'];
        abort_unless($portal->code === 'yunying', 404);
        abort_unless($portal->menus->contains(fn ($menu) => $menu->code === self::MENU && $menu->is_enabled), 403);
        app()->setLocale('zh-CN');

        return $context;
    }

    private function products(?int $id = null): Builder
    {
        // Disabling a SKU also changes the product's effective update time.
        $changes = AliExpressSelectionSku::query()
            ->when($id !== null, fn (Builder $query) => $query->where('product_id', $id))
            ->selectRaw('product_id, MAX(updated_at) AS sku_updated_at')
            ->selectRaw("CASE
                WHEN COUNT(CASE WHEN is_enabled AND supplier_original_price IS NOT NULL
                    AND estimated_shipping_fee IS NOT NULL AND estimated_tax_fee IS NOT NULL THEN 1 END) = 0 THEN 'none'
                WHEN COUNT(CASE WHEN is_enabled AND (supplier_original_price IS NULL
                    OR estimated_shipping_fee IS NULL OR shipping_pending OR estimated_tax_fee IS NULL) THEN 1 END) > 0 THEN 'partial'
                ELSE 'full' END AS quote_state")
            ->groupBy('product_id')
            ->havingRaw('MAX(CASE WHEN is_enabled THEN 1 ELSE 0 END) = 1');

        $products = AliExpressSelectionProduct::query()
            ->joinSub($changes, 'changes', 'changes.product_id', '=', 'aliexpress_selection_products.id')
            ->select(['id', 'name', 'supplier_product_id', 'created_at', 'quote_state'])
            ->selectRaw('CASE WHEN updated_at IS NULL OR sku_updated_at > updated_at
                THEN sku_updated_at ELSE updated_at END AS library_updated_at');

        return AliExpressSelectionProduct::query()->fromSub($products, 'aliexpress_selection_products')
            ->withCasts(['library_updated_at' => 'datetime'])
            ->with(['skus' => fn ($skus) => $skus->where('is_enabled', true)->select([
                'id', 'product_id', 'sku', 'attribute', 'package_label', 'supplier_product_image_url', 'supplier_image_url',
                ...self::COST_FIELDS,
            ])]);
    }

    private function previewCost(AliExpressSelectionSku $sku, string $rate): array
    {
        $cost = $this->unitCost($sku);
        // Only the saved tax enters the total. The current rate is for comparison.
        $check = null;
        $price = $sku->supplier_price ?? $cost['original'];
        if ($cost['shipping'] !== null && is_numeric($price) && (float) $price >= 0 && (float) $price < 1e14) {
            $base = BigDecimal::of(trim($price))->strippedOfTrailingZeros();
            $raw = $base->plus($cost['shipping'])->multipliedBy($rate)->dividedByExact(100);
            $rounded = $raw->toScale(2, RoundingMode::HALF_UP);
            $check = [
                'price' => (string) $base->toScale(max(2, $base->getScale())),
                'raw' => (string) $raw,
                'rounded' => (string) $rounded,
                'rounding' => !$raw->isEqualTo($rounded),
                'different' => $cost['tax'] !== null && !$rounded->isEqualTo($cost['tax']),
            ];
        }

        $subscription = $original = null;
        if ($cost['total'] !== null && BigDecimal::of($cost['total'])->isPositive()) {
            $subscription = BigDecimal::of($cost['total'])->multipliedBy(100)
                ->dividedBy(self::PRICING['costShare'], 2, RoundingMode::HALF_UP);
            $original = $subscription->multipliedBy(100)
                ->dividedBy(100 - self::PRICING['discount'], 2, RoundingMode::HALF_UP);
        }

        return $cost + [
            'check' => $check,
            'subscription' => $subscription === null ? null : (string) $subscription,
            'originalPrice' => $original === null ? null : (string) $original,
            'prefill' => $original?->isLessThanOrEqualTo('99999999.99') ? (string) $original : null,
        ];
    }

    private function unitCost(AliExpressSelectionSku $sku): array
    {
        $parts = [
            'original' => $sku->supplier_original_price,
            'shipping' => $sku->estimated_shipping_fee,
            'tax' => $sku->estimated_tax_fee,
        ];
        // DECIMAL(18,4): add ten-thousandths first, then round once to cents.
        $units = 0;
        foreach ($parts as $key => $amount) {
            if ($amount !== null) {
                $units += (int) str_replace('.', '', $amount);
                $parts[$key] = substr($amount, 0, -2).rtrim(substr($amount, -2), '0');
            }
        }
        $cents = intdiv($units + 50, 100);
        $total = in_array(null, $parts, true) ? null : sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);

        return $parts + [
            'shipping_pending' => (bool) $sku->shipping_pending,
            'currency' => $sku->supplier_currency ?: 'USD',
            'total' => $total,
        ];
    }

    private function presentation(AliExpressSelectionProduct $product): array
    {
        $variants = $product->skus->map(fn (AliExpressSelectionSku $sku) => [
            'sku' => $sku->sku,
            'cost' => $this->unitCost($sku),
            'attribute' => AliExpressProductDetailService::catalogText(implode(' / ', array_filter([$sku->attribute, $sku->package_label], 'filled'))),
            'image' => AliExpressSelectionSku::supplierImageUrl($sku->supplier_image_url),
        ]);
        $image = $product->skus->lazy()->map(fn ($sku) => AliExpressSelectionSku::supplierImageUrl($sku->supplier_product_image_url))
            ->first(fn ($url) => $url !== null);
        $fallback = $variants->pluck('image')->first(fn ($url) => $url && $url !== $image);
        $ranges = $variants->pluck('cost')->whereNotNull('total')->groupBy('currency')
            ->map(function ($group) {
                $values = $group->pluck('total')->sortBy(fn ($value) => (int) str_replace('.', '', $value));
                return $values->first() === $values->last() ? $values->first() : $values->first().' – '.$values->last();
            });

        return [
            'id' => $product->getKey(),
            'name' => AliExpressProductDetailService::catalogText($product->name) ?: __(self::MENU.'.title'),
            'number' => $product->supplier_product_id,
            'quote' => $product->quote_state,
            'ranges' => $ranges,
            'image' => AliExpressProductImageProxy::url($image ?? $fallback),
            'fallback' => AliExpressProductImageProxy::url($image ? $fallback : null),
            'variants' => $variants->map(fn (array $variant) => array_replace($variant, [
                'image' => AliExpressProductImageProxy::url($variant['image']),
            ])),
            'created' => $product->created_at?->timezone(self::TIMEZONE)->format('Y-m-d H:i:s'),
            'updated' => $product->library_updated_at?->timezone(self::TIMEZONE)->format('Y-m-d H:i:s'),
        ];
    }
}
