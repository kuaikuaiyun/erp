<?php

namespace App\Portals\ProductRequests\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\ProductRequest;
use App\Models\ProductRequestAttachment;
use App\Models\ProductRequestDraft;
use App\Models\ProductRequestLinkSku;
use App\Models\ProductRequestPlacementReview;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\ProductRequests\ProductImageFallback;
use App\Portals\ProductRequests\ProductRequestAccessService;
use App\Portals\ProductRequests\ProductRequestWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\Response;

class ProductRequestController extends Controller
{
    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly ProductRequestAccessService $access,
        private readonly ProductRequestWorkflowService $workflow,
    ) {
    }

    public function operationIndex(Request $request): Response|View
    {
        $context = $this->portalContext($request, ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        $filters = $this->filters($request);
        // “自己开品提报”不再按仓库结果或仓库问题整改状态筛选，这两个字段仅供后续仓库流程使用。
        $filters['warehouse_status'] = '';
        $filters['operation_rectification_status'] = '';
        $requests = $this->applyFilters(
            $this->access->applyOperationVisibility(ProductRequest::query(), $context['user']),
            $filters,
        )->with(['attachments', 'placementReviews'])->latest('id')->paginate($filters['per_page'])->withQueryString();

        $drafts = ProductRequestDraft::query()
            ->where('stage', ProductRequestDraft::STAGE_OPERATION)
            ->where('user_id', $context['user']->getKey())
            ->latest('id')
            ->get();

        return view('portals.product-requests.operation.index', [
            ...$this->viewContext($context),
            'requests' => $requests,
            'drafts' => $drafts,
            'filters' => $filters,
            'statusLabels' => $this->statusLabels(),
            'reviewStatusLabels' => $this->reviewStatusLabels(),
            'rectificationLabels' => $this->rectificationLabels(),
            'warehouseResultLabels' => $this->warehouseResultLabels(),
        ]);
    }

    /** 查重工具：按产品名或 1688 链接查询 PCL SKU 管理维护的链接 SKU 库 */
    public function operationDedupeIndex(Request $request): Response|View
    {
        $context = $this->portalContext($request, ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        $keyword = trim((string) $request->input('keyword', ''));
        $supplierUrl = trim((string) $request->input('supplier_url', ''));
        $matchType = null;

        // 链接与品名不分优先级：两者都填时各自查询，并把结果合并展示
        $linkResults = [];
        if ($supplierUrl !== '') {
            // 1688 链接精确匹配：只查链接 SKU 库
            $normalizedUrl = $this->workflow->normalizeSupplierUrl($supplierUrl);
            $hash = $this->workflow->supplierUrlHash($normalizedUrl);

            foreach (ProductRequestLinkSku::query()->where('supplier_url_hash', $hash)->get() as $linkSku) {
                $linkResults[] = $this->linkSkuReusePayload($linkSku);
            }
        }

        $keywordResults = $keyword !== '' ? $this->dedupeKeywordResults($keyword) : [];

        // 同一链接下的不同 PCL 必须分别展示。
        $results = collect(array_merge($linkResults, $keywordResults))->unique('link_sku_id')->values()->all();

        if ($linkResults !== [] && $keywordResults !== []) {
            $matchType = 'mixed';
        } elseif ($linkResults !== []) {
            $matchType = 'supplier_url';
        } elseif ($keywordResults !== []) {
            $matchType = 'keyword';
        }

        return view('portals.product-requests.operation.dedupe', [
            ...$this->viewContext($context),
            'keyword' => $keyword,
            'supplierUrl' => $supplierUrl,
            'results' => $results,
            'matchType' => $matchType,
        ]);
    }

    /** 关键词模糊查询：只查 product_request_link_skus.product_name，中文按单字关联匹配 */
    private function dedupeKeywordResults(string $keyword): array
    {
        return $this->linkSkuNameMatches($keyword, 30)
            ->map(fn (ProductRequestLinkSku $row): array => $this->linkSkuReusePayload($row))
            ->values()
            ->all();
    }

    /**
     * 截取候选集前优先保留同名和包含完整关键词的商品，避免旧商品被近期单字命中挤掉。
     */
    private function linkSkuNameMatches(string $keyword, int $limit = 20): Collection
    {
        $terms = $this->linkSkuNameSearchTerms($keyword);
        if ($terms === []) {
            return collect();
        }

        $contains = static fn (string $value): string => '%'.strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $keyword = trim($keyword);
        $rows = ProductRequestLinkSku::query()
            ->select('*')
            ->selectRaw("CASE WHEN product_name = ? THEN 2 WHEN product_name LIKE ? ESCAPE '!' THEN 1 ELSE 0 END AS name_priority", [
                $keyword, $contains($keyword),
            ])
            ->where('skus', '<>', '')
            ->where(function (Builder $query) use ($terms, $contains): void {
                foreach ($terms as $term) {
                    $query->orWhereRaw("product_name LIKE ? ESCAPE '!'", [$contains($term)]);
                }
            })
            ->orderByDesc('name_priority')
            ->orderByDesc('id')
            ->limit(300)
            ->get()
            ->filter(fn (ProductRequestLinkSku $row): bool => $this->splitSkus((string) $row->skus) !== []);

        $rows = $rows->sortByDesc(function (ProductRequestLinkSku $row) use ($terms): string {
            $name = mb_strtolower((string) $row->product_name);
            $score = 0;
            foreach ($terms as $term) {
                if ($name !== '' && mb_strpos($name, mb_strtolower($term)) !== false) {
                    $score++;
                }
            }

            return sprintf('%d-%03d-%012d', $row->name_priority, $score, (int) $row->getKey());
        })->values();

        return $rows->take($limit)->values();
    }

    /** 把关键词拆成用于关联匹配的片段：中文按单字，英文按整词 */
    private function linkSkuNameSearchTerms(string $keyword): array
    {
        $keyword = trim(preg_replace('/\s+/u', ' ', $keyword) ?? $keyword);
        if ($keyword === '') {
            return [];
        }

        $terms = [];
        foreach (preg_split('/[\s,，、;；\/|]+/u', $keyword) ?: [] as $chunk) {
            $chunk = trim($chunk);
            $length = mb_strlen($chunk, 'UTF-8');
            if ($length === 0) {
                continue;
            }
            // 纯英文/数字片段按整词匹配，避免被切碎后命中大量无关产品
            if (preg_match('/^[\x20-\x7E]+$/', $chunk) === 1) {
                $terms[] = $chunk;
                continue;
            }
            for ($i = 0; $i < $length; $i++) {
                $terms[] = mb_substr($chunk, $i, 1, 'UTF-8');
            }
        }

        $terms = array_values(array_unique($terms));

        return array_slice($terms, 0, 12);
    }

    /** 审核链接问题：投放链接审核失败的需求提报，按提报编号唯一展示 */
    public function linkIssuesIndex(Request $request): Response|View
    {
        $context = $this->portalContext($request, ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        $filters = $this->linkIssueFilters($request);
        $canViewAll = $context['user']->isAdministrator()
            || strcasecmp((string) $context['user']->username, 'kky_boss') === 0;
        $requests = ProductRequest::query()
            ->when(! $canViewAll, fn (Builder $query) => $query->where(
                'operation_user_id',
                $context['user']->getKey(),
            ))
            ->where('placement_review_status', ProductRequest::REVIEW_REJECTED)
            ->when($filters['keyword'] !== '', function ($query) use ($filters): void {
                $keyword = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['keyword']).'%';
                $query->where(function ($sub) use ($keyword): void {
                    $sub->where('report_no', 'like', $keyword)
                        ->orWhere('skus', 'like', $keyword)
                        ->orWhere('procurement_skus', 'like', $keyword)
                        ->orWhere('supplier_url', 'like', $keyword)
                        ->orWhere('operation_supplier_url', 'like', $keyword);
                });
            })
            ->when($filters['operator'] !== '', function ($query) use ($filters): void {
                $operator = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['operator']).'%';
                $query->where(function ($operatorQuery) use ($operator): void {
                    $operatorQuery->where('operation_user_name', 'like', $operator)
                        ->orWhere('operation_display_name', 'like', $operator);
                });
            })
            ->when($filters['department'] !== '', function ($query) use ($filters): void {
                $department = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['department']).'%';
                $query->where('operation_department_name', 'like', $department);
            })
            ->when(
                $filters['reviewer'] !== '' || $filters['reviewed_from'] !== '' || $filters['reviewed_to'] !== '',
                function ($query) use ($filters): void {
                    $query->whereHas('latestRejectedPlacementReview', function ($reviewQuery) use ($filters): void {
                        if ($filters['reviewer'] !== '') {
                            $reviewer = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['reviewer']).'%';
                            $reviewQuery->where('reviewer_name', 'like', $reviewer);
                        }
                        if ($filters['reviewed_from'] !== '') {
                            $reviewQuery->where('reviewed_at', '>=', $filters['reviewed_from'].' 00:00:00');
                        }
                        if ($filters['reviewed_to'] !== '') {
                            $reviewQuery->where('reviewed_at', '<=', $filters['reviewed_to'].' 23:59:59');
                        }
                    });
                },
            )
            ->with([
                'attachments' => static fn ($query) => $query->whereIn('stage', [
                    ProductRequestAttachment::STAGE_OPERATION,
                    ProductRequestAttachment::STAGE_REVIEW,
                ]),
                'latestRejectedPlacementReview',
            ])
            ->latest('id')
            ->paginate($filters['per_page'])
            ->withQueryString();

        return view('portals.product-requests.operation.link-issues', [
            ...$this->viewContext($context),
            'requests' => $requests,
            'filters' => $filters,
            'canViewAll' => $canViewAll,
        ]);
    }

    /** 仓库问题：仓库验收审核不通过的需求提报，按提报编号唯一展示 */
    public function warehouseIssuesIndex(Request $request): Response|View
    {
        $context = $this->portalContext($request, ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        [$keyword, $perPage] = $this->issueFilters($request);
        $requests = $this->access->applyOperationVisibility(ProductRequest::query(), $context['user'])
            ->where('warehouse_acceptance_result', ProductRequest::WAREHOUSE_REJECTED)
            ->when($keyword !== '', function ($query) use ($keyword): void {
                $query->where(function ($sub) use ($keyword): void {
                    $sub->where('report_no', 'like', '%'.$keyword.'%')
                        ->orWhere('skus', 'like', '%'.$keyword.'%')
                        ->orWhere('procurement_skus', 'like', '%'.$keyword.'%')
                        ->orWhere('standard_chinese_name', 'like', '%'.$keyword.'%');
                });
            })
            ->with(['attachments' => static fn ($query) => $query->whereIn('stage', [
                ProductRequestAttachment::STAGE_OPERATION,
                ProductRequestAttachment::STAGE_WAREHOUSE_REMARK,
            ])])
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        return view('portals.product-requests.operation.warehouse-issues', [
            ...$this->viewContext($context),
            'requests' => $requests,
            'filters' => ['keyword' => $keyword, 'per_page' => $perPage],
            'warehouseRejectReasonLabels' => $this->warehouseRejectReasonLabels(),
        ]);
    }

    /** @return array{0: string, 1: int} */
    private function issueFilters(Request $request): array
    {
        $keyword = trim((string) $request->query('keyword', ''));
        $perPage = (int) $request->query('per_page', 20);

        return [$keyword, in_array($perPage, [20, 50, 100], true) ? $perPage : 20];
    }

    /** @return array{keyword:string,operator:string,department:string,reviewer:string,reviewed_from:string,reviewed_to:string,per_page:int} */
    private function linkIssueFilters(Request $request): array
    {
        [, $perPage] = $this->issueFilters($request);
        $reviewedFrom = trim((string) $request->query('reviewed_from', ''));
        $reviewedTo = trim((string) $request->query('reviewed_to', ''));
        $reviewedFrom = Validator::make(['date' => $reviewedFrom], ['date' => ['nullable', 'date_format:Y-m-d']])->passes()
            ? $reviewedFrom
            : '';
        $reviewedTo = Validator::make(['date' => $reviewedTo], ['date' => ['nullable', 'date_format:Y-m-d']])->passes()
            ? $reviewedTo
            : '';

        return [
            'keyword' => trim((string) $request->query('keyword', '')),
            'operator' => trim((string) $request->query('operator', '')),
            'department' => trim((string) $request->query('department', '')),
            'reviewer' => trim((string) $request->query('reviewer', '')),
            'reviewed_from' => $reviewedFrom,
            'reviewed_to' => $reviewedTo,
            'per_page' => $perPage,
        ];
    }

    public function operationCreate(Request $request): Response|View
    {
        $context = $this->portalContext($request, ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        if (!$this->isModalRequest($request)) {
            return redirect()->route('product-requests.operation.index');
        }

        return view('portals.product-requests.operation.form', [
            ...$this->viewContext($context),
            'actor' => $this->access->actorSnapshot($context['user']),
            'productRequest' => new ProductRequest(),
        ]);
    }

    public function operationStore(Request $request): Response|RedirectResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        $draft = $this->resolveDraft($request, $context['user']);
        $data = $this->validateOperationData($request, null, $draft);
        $connection = config('admin.database.connection') ?: config('database.default');

        $productRequest = DB::connection($connection)->transaction(function () use ($context, $data, $request, $draft): ProductRequest {
            $actor = $this->access->actorSnapshot($context['user']);
            $productRequest = ProductRequest::query()->create([
                'report_no' => 'REQ-'.Str::upper((string) Str::uuid()),
                'reported_at' => now('Asia/Shanghai')->toDateString(),
                'status' => ProductRequest::STATUS_PENDING,
                'placement_review_status' => ProductRequest::REVIEW_UNFILLED,
                'operation_user_id' => $actor['user_id'],
                'operation_user_name' => $actor['user_name'],
                'operation_department_id' => $actor['department_id'],
                'operation_root_department_id' => $actor['root_department_id'],
                'operation_department_name' => $actor['department_name'],
                'operation_display_name' => $actor['display_name'],
                'skus' => $this->normalizeSkus($data['skus']),
                'operation_supplier_url' => $data['operation_supplier_url'],
                'has_stock' => $data['has_stock'],
                'operation_remark' => $data['operation_remark'] ?? null,
            ]);
            $productRequest->forceFill([
                'report_no' => 'REQ-'.now('Asia/Shanghai')->format('Ymd').'-'.str_pad((string) $productRequest->getKey(), 6, '0', STR_PAD_LEFT),
            ])->save();

            $this->workflow->replaceStageAttachments(
                $productRequest,
                ProductRequestAttachment::STAGE_OPERATION,
                $request->hasFile('product_image') ? [$request->file('product_image')] : [],
                $context['user'],
            );
            if (!$request->hasFile('product_image') && $draft) {
                $draftProductImages = $this->draftItems($draft, 'images');
                if ($draftProductImages !== []) {
                    $this->workflow->adoptStageAttachments(
                        $productRequest,
                        ProductRequestAttachment::STAGE_OPERATION,
                        [$draftProductImages[0]],
                        $context['user'],
                    );
                }
            }

            // 草稿中保留的图片先接管，再追加本次新上传的图片，总数不超过 6 张
            $keptPurchaseImages = $draft ? $this->draftSplitItems($draft, $request, 'purchase_images', 'purchase_images_removed')[0] : [];
            if ($keptPurchaseImages !== []) {
                $this->workflow->adoptStageAttachments(
                    $productRequest,
                    ProductRequestAttachment::STAGE_PURCHASE_ITEM,
                    $keptPurchaseImages,
                    $context['user'],
                );
            }
            $newPurchaseImages = array_slice(
                (array) $request->file('purchase_item_images', []),
                0,
                max(0, 6 - count($keptPurchaseImages)),
            );
            foreach ($newPurchaseImages as $file) {
                $this->workflow->storeStageAttachment(
                    $productRequest,
                    ProductRequestAttachment::STAGE_PURCHASE_ITEM,
                    $file,
                    $context['user'],
                );
            }
            $this->workflow->log($productRequest, 'operation_submitted', $context['user']);

            if ($draft) {
                $this->deleteDraft($draft);
            }

            return $productRequest;
        });

        return $this->modalSuccess(
            $request,
            __('product_requests.messages.operation_submitted', ['report_no' => $productRequest->report_no]),
            'product-requests.operation.index',
        );
    }

    /** 保存需求提报草稿：不进入流程，仅本人可见，可随时回来继续编辑 */
    public function operationDraftStore(Request $request): Response|RedirectResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        $user = $context['user'];
        $data = $request->validate([
            'skus' => ['nullable', 'string', 'max:2048'],
            'operation_supplier_url' => ['nullable', 'string', 'max:2048'],
            'has_stock' => ['nullable', Rule::in(['yes', 'no'])],
            'operation_remark' => ['nullable', 'string', 'max:2000'],
            'product_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'purchase_item_images' => ['nullable', 'array', 'max:6'],
            'purchase_item_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $existing = $this->resolveDraft($request, $user);
        $draft = $existing ?? new ProductRequestDraft();
        $draft->user_id = $user->getKey();
        $draft->stage = ProductRequestDraft::STAGE_OPERATION;
        $draft->product_request_id = null;
        $draft->skus = $this->normalizeSkus((string) ($data['skus'] ?? ''));
        $draft->operation_supplier_url = trim((string) ($data['operation_supplier_url'] ?? ''));
        $draft->has_stock = $data['has_stock'] ?? null;
        $draft->operation_remark = $data['operation_remark'] ?? null;

        $images = $existing ? $this->draftItems($existing, 'images') : [];
        if ($request->hasFile('product_image')) {
            $this->deleteDraftImageFiles($images);
            $images = [$this->storeDraftImage($request->file('product_image'))];
        }
        $draft->images = $images === [] ? null : $images;

        [$keptPurchaseImages, $droppedPurchaseImages] = $existing
            ? $this->draftSplitItems($existing, $request, 'purchase_images', 'purchase_images_removed')
            : [[], []];
        $this->deleteDraftImageFiles($droppedPurchaseImages);
        foreach (array_slice((array) $request->file('purchase_item_images', []), 0, max(0, 6 - count($keptPurchaseImages))) as $file) {
            $keptPurchaseImages[] = $this->storeDraftImage($file);
        }
        $draft->purchase_images = $keptPurchaseImages === [] ? null : $keptPurchaseImages;

        $draft->save();

        return $this->modalSuccess($request, __('product_requests.operation.draft_saved'), 'product-requests.operation.index');
    }

    /** 打开草稿继续编辑 */
    public function operationDraftEdit(Request $request, ProductRequestDraft $draft): Response|View
    {
        $context = $this->portalContext($request, ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        $this->assertDraftOwner($draft, $context['user'], ProductRequestDraft::STAGE_OPERATION);

        if (!$this->isModalRequest($request)) {
            return redirect()->route('product-requests.operation.index');
        }

        return view('portals.product-requests.operation.form', [
            ...$this->viewContext($context),
            'actor' => $this->access->actorSnapshot($context['user']),
            'productRequest' => new ProductRequest(),
            'draft' => $draft,
        ]);
    }

    public function operationDraftDestroy(Request $request, ProductRequestDraft $draft): JsonResponse|RedirectResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        $this->assertDraftOwner($draft, $context['user'], ProductRequestDraft::STAGE_OPERATION);

        $this->deleteDraft($draft);

        return $this->modalSuccess($request, __('product_requests.operation.draft_deleted'), 'product-requests.operation.index');
    }

    /** 读取草稿图片（仅草稿归属人可见） */
    public function operationDraftImage(Request $request, ProductRequestDraft $draft, string $type, int $index): Response
    {
        $context = $this->portalContext($request, ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        $this->assertDraftOwner($draft, $context['user'], ProductRequestDraft::STAGE_OPERATION);
        abort_unless(in_array($type, ['product', 'purchase'], true), 404);

        $items = $this->draftItems($draft, $type === 'product' ? 'images' : 'purchase_images');
        $item = $items[$index] ?? null;
        $path = is_array($item) ? (string) ($item['path'] ?? '') : '';
        abort_unless($path !== '' && Storage::disk('local')->exists($path), 404);

        return $this->cachedImageResponse(
            Storage::disk('local')->path($path),
            ($item['mime_type'] ?? '') ?: null,
        );
    }

    /** 校验草稿归属与类型，避免跨用户、跨模块操作草稿 */
    private function assertDraftOwner(ProductRequestDraft $draft, AdminUser $user, string $stage): void
    {
        abort_unless($draft->stage === $stage && (int) $draft->user_id === (int) $user->getKey(), 403);
    }

    /** 读取草稿图片：按草稿类型匹配对应门户，且仅草稿归属人可见 */
    public function draftImage(Request $request, ProductRequestDraft $draft, string $type, int $index): Response
    {
        $context = $this->portalContext($request, $draft->stage === ProductRequestDraft::STAGE_PROCUREMENT
            ? ProductRequestAccessService::PROCUREMENT_PORTAL_CODE
            : ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        $this->assertDraftOwner($draft, $context['user'], $draft->stage);

        $items = $this->draftItems($draft, $type === 'purchase' ? 'purchase_images' : 'images');
        $item = $items[$index] ?? null;
        $path = is_array($item) ? (string) ($item['path'] ?? '') : '';
        abort_unless($path !== '' && Storage::disk('local')->exists($path), 404);

        return $this->cachedImageResponse(
            Storage::disk('local')->path($path),
            ($item['mime_type'] ?? '') ?: null,
        );
    }

    private function resolveDraft(Request $request, AdminUser $user): ?ProductRequestDraft
    {
        $id = (int) $request->input('draft_id', 0);
        if ($id <= 0) {
            return null;
        }

        return ProductRequestDraft::query()
            ->where('stage', ProductRequestDraft::STAGE_OPERATION)
            ->where('user_id', $user->getKey())
            ->find($id);
    }

    /** @return array<int, array<string, mixed>> */
    private function draftItems(ProductRequestDraft $draft, string $field): array
    {
        return array_values(array_filter((array) ($draft->{$field} ?? []), 'is_array'));
    }

    /** 拆出草稿中保留与移除的图片 @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>} */
    private function draftSplitItems(ProductRequestDraft $draft, Request $request, string $field, string $removedField): array
    {
        $removed = collect(preg_split('/[,，;；\s]+/u', (string) $request->input($removedField, '')))
            ->map(fn ($value): string => trim((string) $value))
            ->filter(fn (string $value): bool => $value !== '' && ctype_digit($value))
            ->map(fn (string $value): int => (int) $value)
            ->all();

        $kept = [];
        $dropped = [];
        foreach ($this->draftItems($draft, $field) as $index => $item) {
            if (in_array($index, $removed, true)) {
                $dropped[] = $item;
            } else {
                $kept[] = $item;
            }
        }

        return [$kept, $dropped];
    }

    /** @return array{path: string, original_name: string, mime_type: string|null, size: int} */
    private function storeDraftImage(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension()) ?: 'img';
        $path = 'product-request-drafts/'.Str::uuid().'.'.$extension;
        Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));

        return [
            'path' => $path,
            'original_name' => Str::limit((string) $file->getClientOriginalName(), 255, ''),
            'mime_type' => $file->getMimeType(),
            'size' => (int) $file->getSize(),
        ];
    }

    /** @param array<int, array<string, mixed>> $items */
    private function deleteDraftImageFiles(array $items): void
    {
        foreach ($items as $item) {
            $path = is_array($item) ? (string) ($item['path'] ?? '') : '';
            if ($path !== '') {
                Storage::disk('local')->delete($path);
            }
        }
    }

    private function deleteDraft(ProductRequestDraft $draft): void
    {
        $this->deleteDraftImageFiles($this->draftItems($draft, 'images'));
        $this->deleteDraftImageFiles($this->draftItems($draft, 'purchase_images'));
        $draft->delete();
    }

    /** Excel 批量导入链接级 SKU 与 PCL 数据：仅 boss 账号可用，只写链接维度数据供流程使用，不生成需求提报记录 */
    public function linkSkuImport(Request $request): Response|RedirectResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->canImportProductRequests($context['user']), 403);

        $data = $request->validate([
            'import_file' => ['required', 'file', 'extensions:xlsx,xls', 'max:10240'],
        ]);

        try {
            [$groups, $rowErrors] = $this->parseProductRequestImport($data['import_file']->getRealPath());
        } catch (\Throwable) {
            return back()->with('error', __('product_requests.import.parse_failed'));
        }

        if ($groups === []) {
            $message = $rowErrors !== [] ? implode('；', array_slice($rowErrors, 0, 5)) : __('product_requests.import.empty');
            return back()->with('error', $message);
        }

        $connection = config('admin.database.connection') ?: config('database.default');
        $linkCount = 0;
        $skuCount = 0;

        try {
            DB::connection($connection)->transaction(function () use ($groups, &$linkCount, &$skuCount): void {
                foreach ($groups as $group) {
                    $linkSku = ProductRequestLinkSku::query()->firstOrNew(['supplier_url_hash' => $group['hash'], 'pcl_product_no' => $group['pcl']]);
                    $linkSku->supplier_url = $group['url'];
                    if (trim((string) ($group['name'] ?? '')) !== '') {
                        $linkSku->product_name = mb_substr(trim((string) $group['name']), 0, 191);
                    }
                    // 来源与复查状态：新建记录标记为导入添加，导入后统一进入待复查
                    if (!$linkSku->exists) {
                        $linkSku->source = 'import';
                    }
                    $linkSku->review_status = 'pending';
                    // 链接级 SKU 只增不减：导入的 SKU 与历史集合合并去重
                    $linkSku->skus = implode(',', $this->mergeLinkSkus((string) $linkSku->skus, $group['skus']));
                    // 按 SKU 的采购价/重量以导入值覆盖同 SKU 的历史值
                    $values = (array) ($linkSku->sku_values ?? []);
                    foreach ($group['values'] as $sku => $row) {
                        $values[$sku] = $row;
                    }
                    $linkSku->sku_values = $values === [] ? null : $values;
                    $linkSku->save();
                    // 产品图：取导入 Excel 的主图单独保存，与后台上传的实拍图字段区分；重复导入有图时覆盖旧图
                    $importImage = $group['images'][0] ?? null;
                    if (is_array($importImage) && ($importImage['bytes'] ?? '') !== '') {
                        $ext = strtolower((string) ($importImage['ext'] ?: 'jpg'));
                        $path = 'link-skus/'.$linkSku->getKey().'/product-'.Str::uuid().'.'.$ext;
                        Storage::disk('local')->put($path, $importImage['bytes']);
                        if (str_starts_with((string) $linkSku->product_image, 'link-skus/'.$linkSku->getKey().'/') && $linkSku->product_image !== $path) {
                            Storage::disk('local')->delete($linkSku->product_image);
                        }
                        $linkSku->forceFill(['product_image' => $path])->save();
                    }
                    $linkCount++;
                    $skuCount += count($group['skus']);
                }
            });
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', __('product_requests.import.failed', ['message' => $e->getMessage()]));
        }

        $message = __('product_requests.import.success', ['count' => $linkCount, 'skus' => $skuCount]);
        if ($rowErrors !== []) {
            $message .= '；'.implode('；', array_slice($rowErrors, 0, 5));
        }

        return redirect()->route('product-requests.link-skus.index')->with('success', $message);
    }

    /** 下载链接 SKU 导入模板（仅 boss 账号，入口在 PCL SKU 管理页） */
    public function operationImportTemplate(Request $request): Response
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        abort_unless($this->canImportProductRequests($context['user']), 403);

        return response()->download(
            storage_path('app/templates/product-request-import-template.xlsx'),
            '链接SKU导入模板.xlsx'
        );
    }

    /** 导入基础数据：boss 账号与入录审核部门树内主管/副主管可用 */
    private function canImportProductRequests(AdminUser $user): bool
    {
        return $this->access->canImportLinkSkus($user);
    }

    /** 链接 SKU 记录删除：同时清理产品图、实拍图等磁盘文件，仅移除链接级数据不影响流程记录 */
    public function linkSkuDestroy(Request $request, ProductRequestLinkSku $linkSku): JsonResponse|RedirectResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canManageLinkSkus($context['user']), 403);

        $disk = Storage::disk('local');
        foreach (array_values((array) ($linkSku->images ?? [])) as $imagePath) {
            if (is_string($imagePath) && $imagePath !== '') {
                $disk->delete($imagePath);
            }
        }
        if (str_starts_with((string) $linkSku->product_image, 'link-skus/'.$linkSku->getKey().'/')) {
            $disk->delete($linkSku->product_image);
        }
        $linkSku->delete();

        return $this->modalSuccess($request, __('product_requests.link_skus.deleted'), 'product-requests.link-skus.index');
    }

    /** 确认复查：仅待复查状态可变更 */
    public function linkSkuReviewDone(Request $request, ProductRequestLinkSku $linkSku): RedirectResponse|Response
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canManageLinkSkus($context['user']), 403);
        abort_unless($linkSku->review_status === 'pending', 403);

        $linkSku->forceFill(['review_status' => 'done'])->save();

        return redirect()->route('product-requests.link-skus.index')->with('success', __('product_requests.link_skus.review_done_success'));
    }

    /** 链接实拍图鉴权读取（跨门户共享，已登录即可访问） */
    public function linkSkuImage(Request $request, ProductRequestLinkSku $linkSku, int $index): Response
    {
        $context = $this->anyPortalContext($request);
        if ($context instanceof Response) {
            return $context;
        }

        $images = array_values((array) ($linkSku->images ?? []));
        $path = $images[$index] ?? null;
        abort_if(!is_string($path) || $path === '' || !Storage::disk('local')->exists($path), 404);

        return $this->linkSkuImageResponse($request, $path);
    }

    /** 链接产品图（导入 Excel 主图）鉴权读取（跨门户共享，已登录即可访问） */
    public function linkSkuProductImage(Request $request, ProductRequestLinkSku $linkSku): Response
    {
        $context = $this->anyPortalContext($request);
        if ($context instanceof Response) {
            return $context;
        }

        if (!ProductImageFallback::usable($linkSku->product_image)) {
            return $this->fallbackImageResponse($request, ProductImageFallback::forLink($linkSku));
        }

        return $this->linkSkuImageResponse($request, $linkSku->product_image);
    }

    private function fallbackImageResponse(Request $request, ?string $path): Response
    {
        if ($path === null) {
            return response('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 160 160" width="160" height="160">'
                .'<rect width="160" height="160" rx="10" fill="#f1f5f9"/>'
                .'<text x="80" y="90" text-anchor="middle" font-size="28" fill="#53687e">暂无图片</text></svg>',
                200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'private, no-store']);
        }

        $response = $this->linkSkuImageResponse($request, $path);
        // 备用图只用于展示，补传原图后应立即生效。
        $response->headers->set('Cache-Control', 'private, no-cache');

        return $response;
    }

    private function linkSkuImageResponse(Request $request, string $path): Response
    {
        $source = Storage::disk('local')->path($path);
        if ($request->query('w') === '120' && ($thumbnail = $this->thumbnailPath($source, 120)) !== null) {
            return $this->cachedImageResponse($thumbnail, 'image/jpeg');
        }

        return $this->cachedImageResponse($source);
    }

    /**
     * 解析导入 Excel：表头固定为 产品主图/PCL（商品编号）/商品名称/当前SKU/采购参考价(CNY)/重量(g)/1688采购链接
     * 主图列支持 WPS DISPIMG 内嵌图片与标准 Excel 嵌入图片，行按 1688 链接聚合为一条提报
     *
     * @return array{0: array<int, array{url: string, hash: string, pcl: ?string, name: string, skus: array<int, string>, values: array<string, array{price: string, weight: string}>, images: array<int, array{bytes: string, ext: string, name: string}>}>, 1: array<int, string>}
     */
    private function parseProductRequestImport(string $path): array
    {
        $sheet = IOFactory::load($path)->getSheet(0);
        $highest = $sheet->getHighestDataRow();
        $cellImages = $this->extractWpsCellImages($path);
        $drawingImages = $this->extractDrawingImages($sheet);
        $groups = [];
        $errors = [];

        for ($row = 2; $row <= $highest; $row++) {
            $imageRef = trim((string) $sheet->getCell('A'.$row)->getValue());
            $pcl = trim((string) $sheet->getCell('B'.$row)->getValue());
            $name = trim((string) $sheet->getCell('C'.$row)->getValue());
            $sku = trim((string) $sheet->getCell('D'.$row)->getValue());
            $price = trim((string) $sheet->getCell('E'.$row)->getValue());
            $weight = trim((string) $sheet->getCell('F'.$row)->getValue());
            $url = trim((string) $sheet->getCell('G'.$row)->getValue());
            if ($pcl === '' && $name === '' && $sku === '' && $url === '') {
                continue;
            }
            $missing = [];
            if ($name === '') { $missing[] = '商品名称'; }
            if ($sku === '') { $missing[] = 'SKU'; }
            if ($url === '') { $missing[] = '1688采购链接'; }
            if ($missing !== []) {
                $errors[] = __('product_requests.import.row_missing', ['row' => $row, 'fields' => implode('、', $missing)]);
                continue;
            }
            if (!preg_match('#^https?://#i', $url)) {
                $errors[] = __('product_requests.import.row_invalid_url', ['row' => $row]);
                continue;
            }

            $normalized = $this->workflow->normalizeSupplierUrl($url);
            $hash = $this->workflow->supplierUrlHash($normalized);
            $groupKey = $hash.':'.mb_strtolower($pcl);
            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = ['url' => $normalized, 'hash' => $hash, 'pcl' => $pcl !== '' ? $pcl : null, 'name' => $name, 'skus' => [], 'values' => [], 'images' => []];
            }
            if (!in_array($sku, $groups[$groupKey]['skus'], true)) {
                $groups[$groupKey]['skus'][] = $sku;
            }
            $groups[$groupKey]['values'][$sku] = ['price' => $price, 'weight' => $weight];

            // 收集产品主图：WPS DISPIMG 按图片 ID 解析，标准嵌入图片按行号匹配，均按图源去重
            if (preg_match('/DISPIMG\("([^"]+)"/i', $imageRef, $matches) && isset($cellImages[$matches[1]])) {
                $image = $cellImages[$matches[1]];
                $groups[$groupKey]['images'][$image['key']] = $image;
            }
            foreach ($drawingImages[$row] ?? [] as $image) {
                $groups[$groupKey]['images'][$image['key']] = $image;
            }
        }

        foreach ($groups as &$group) {
            $group['images'] = array_values($group['images']);
        }
        unset($group);

        return [array_values($groups), $errors];
    }

    /**
     * 读取 WPS cellimages.xml 内嵌图片，返回 DISPIMG 图片 ID => 图片数据 的映射
     *
     * @return array<string, array{key: string, bytes: string, ext: string, name: string}>
     */
    private function extractWpsCellImages(string $path): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return [];
        }
        $cellImagesXml = $zip->getFromName('xl/cellimages.xml');
        $relsXml = $zip->getFromName('xl/_rels/cellimages.xml.rels');
        if ($cellImagesXml === false || $relsXml === false) {
            $zip->close();

            return [];
        }

        $relMap = [];
        $rels = simplexml_load_string($relsXml);
        if ($rels !== false) {
            foreach ($rels->Relationship as $relationship) {
                $relMap[(string) $relationship['Id']] = (string) $relationship['Target'];
            }
        }

        $images = [];
        $dom = new \DOMDocument();
        if (@$dom->loadXML($cellImagesXml)) {
            $xpath = new \DOMXPath($dom);
            $xpath->registerNamespace('xdr', 'http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing');
            $xpath->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
            foreach ($xpath->query('//xdr:pic') ?: [] as $pic) {
                $idNode = $xpath->query('.//xdr:cNvPr', $pic)?->item(0);
                $blipNode = $xpath->query('.//a:blip', $pic)?->item(0);
                if (!$idNode instanceof \DOMElement || !$blipNode instanceof \DOMElement) {
                    continue;
                }
                $imageId = $idNode->getAttribute('name');
                $rId = $blipNode->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'embed');
                $target = $relMap[$rId] ?? '';
                if ($imageId === '' || $target === '') {
                    continue;
                }
                $zipPath = 'xl/'.ltrim($target, '/');
                $bytes = $zip->getFromName($zipPath);
                if ($bytes === false) {
                    continue;
                }
                $extension = strtolower(pathinfo($target, PATHINFO_EXTENSION)) ?: 'png';
                $images[$imageId] = ['key' => $zipPath, 'bytes' => $bytes, 'ext' => $extension, 'name' => basename($target)];
            }
        }
        $zip->close();

        return $images;
    }

    /**
     * 读取标准 Excel 嵌入图片（绘图对象），返回 行号 => 图片数据列表 的映射，仅采集产品主图所在的 A 列
     *
     * @return array<int, array<int, array{key: string, bytes: string, ext: string, name: string}>>
     */
    private function extractDrawingImages($sheet): array
    {
        $images = [];
        foreach ($sheet->getDrawingCollection() as $index => $drawing) {
            if (!preg_match('/^([A-Z]+)(\d+)$/', (string) $drawing->getCoordinates(), $matches) || strtoupper($matches[1]) !== 'A') {
                continue;
            }
            $bytes = @file_get_contents($drawing->getPath());
            if ($bytes === false) {
                continue;
            }
            $extension = strtolower((string) $drawing->getExtension()) ?: 'png';
            $images[(int) $matches[2]][] = [
                'key' => 'drawing-'.$index,
                'bytes' => $bytes,
                'ext' => $extension,
                'name' => trim((string) $drawing->getName()) !== '' ? trim((string) $drawing->getName()) : 'image.'.$extension,
            ];
        }

        return $images;
    }

    /** 运营重新编辑检验不通过的需求提报 */
    public function operationEdit(Request $request, ProductRequest $productRequest): Response|View
    {
        $context = $this->portalContext($request, ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        if (!$this->isModalRequest($request)) {
            return redirect()->route('product-requests.operation.index');
        }

        // 仅允许检验不通过的记录由原提报人编辑
        abort_unless(
            (int) $productRequest->operation_user_id === (int) $context['user']->getKey()
            && trim((string) $productRequest->inspection_reject_reason) !== '',
            403,
        );

        return view('portals.product-requests.operation.form', [
            ...$this->viewContext($context),
            'actor' => $this->access->actorSnapshot($context['user']),
            'productRequest' => $productRequest->loadMissing('attachments'),
        ]);
    }

    public function operationUpdate(Request $request, ProductRequest $productRequest): Response|RedirectResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        abort_unless(
            (int) $productRequest->operation_user_id === (int) $context['user']->getKey()
            && trim((string) $productRequest->inspection_reject_reason) !== '',
            403,
        );

        $data = $this->validateOperationData($request, $productRequest);
        $connection = config('admin.database.connection') ?: config('database.default');

        DB::connection($connection)->transaction(function () use ($productRequest, $data, $request, $context): void {
            $locked = ProductRequest::query()->lockForUpdate()->findOrFail($productRequest->getKey());
            $locked->fill([
                'skus' => $this->normalizeSkus($data['skus']),
                'operation_supplier_url' => $data['operation_supplier_url'],
                'has_stock' => $data['has_stock'],
                'operation_remark' => $data['operation_remark'] ?? null,
                'status' => ProductRequest::STATUS_PENDING,
                'inspection_reject_reason' => null,
            ])->save();

            if ($request->hasFile('product_image')) {
                $this->workflow->replaceStageAttachments(
                    $locked,
                    ProductRequestAttachment::STAGE_OPERATION,
                    [$request->file('product_image')],
                    $context['user'],
                );
            } else {
                $this->workflow->deleteStageAttachments(
                    $locked,
                    ProductRequestAttachment::STAGE_OPERATION,
                    $this->attachmentIds($data['product_image_removed'] ?? ''),
                );
            }
            if ($request->hasFile('purchase_item_images')) {
                $this->workflow->replaceStageAttachments(
                    $locked,
                    ProductRequestAttachment::STAGE_PURCHASE_ITEM,
                    $request->file('purchase_item_images', []),
                    $context['user'],
                );
            } else {
                $this->workflow->deleteStageAttachments(
                    $locked,
                    ProductRequestAttachment::STAGE_PURCHASE_ITEM,
                    $this->attachmentIds($data['purchase_item_images_removed'] ?? ''),
                );
            }
            $this->workflow->log($locked, 'operation_resubmitted', $context['user']);
        });

        return $this->modalSuccess(
            $request,
            __('product_requests.messages.operation_resubmitted', ['report_no' => $productRequest->report_no]),
            'product-requests.operation.index',
        );
    }

    /** 运营标记已整改 */
    public function operationRectify(Request $request, ProductRequest $productRequest): JsonResponse|RedirectResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        abort_unless(
            (int) $productRequest->operation_user_id === (int) $context['user']->getKey()
            && $productRequest->operation_rectification_status === ProductRequest::RECTIFICATION_PENDING,
            403,
        );

        $connection = config('admin.database.connection') ?: config('database.default');
        DB::connection($connection)->transaction(function () use ($productRequest, $context): void {
            $locked = ProductRequest::query()->lockForUpdate()->findOrFail($productRequest->getKey());
            $locked->operation_rectification_status = ProductRequest::RECTIFICATION_DONE;
            // 双方都已整改时，仓库审核状态自动变为通过，并进入审核链接人员复查流程
            if ($locked->procurement_rectification_status === ProductRequest::RECTIFICATION_DONE) {
                $locked->warehouse_acceptance_result = ProductRequest::WAREHOUSE_PASSED;
                $locked->warehouse_reject_reason = null;
                $locked->placement_recheck_status = ProductRequest::RECTIFICATION_PENDING;
            }
            $locked->save();
            $this->workflow->log($locked, 'operation_rectified', $context['user']);
        });

        return $this->modalSuccess(
            $request,
            __('product_requests.messages.operation_rectified', ['report_no' => $productRequest->report_no]),
            'product-requests.operation.index',
        );
    }

    /** 录入人员（采购）标记已整改 */
    public function procurementRectify(Request $request, ProductRequest $productRequest): JsonResponse|RedirectResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        abort_unless(
            $productRequest->procurement_rectification_status === ProductRequest::RECTIFICATION_PENDING,
            403,
        );

        $connection = config('admin.database.connection') ?: config('database.default');
        DB::connection($connection)->transaction(function () use ($productRequest, $context): void {
            $locked = ProductRequest::query()->lockForUpdate()->findOrFail($productRequest->getKey());
            $locked->procurement_rectification_status = ProductRequest::RECTIFICATION_DONE;
            // 双方都已整改时，仓库审核状态自动变为通过，并进入审核链接人员复查流程
            if ($locked->operation_rectification_status === ProductRequest::RECTIFICATION_DONE) {
                $locked->warehouse_acceptance_result = ProductRequest::WAREHOUSE_PASSED;
                $locked->warehouse_reject_reason = null;
                $locked->placement_recheck_status = ProductRequest::RECTIFICATION_PENDING;
            }
            $locked->save();
            $this->workflow->log($locked, 'procurement_rectified', $context['user']);
        });

        return $this->modalSuccess(
            $request,
            __('product_requests.messages.procurement_rectified', ['report_no' => $productRequest->report_no]),
            'product-requests.procurement.index',
        );
    }

    /** 审核链接人员确认复查（双方整改完成后） */
    public function placementReviewRecheck(Request $request, ProductRequest $productRequest): JsonResponse|RedirectResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        abort_unless($this->access->canReviewPlacement($context['user']), 403);
        abort_unless($productRequest->placement_recheck_status === ProductRequest::RECTIFICATION_PENDING, 403);

        $connection = config('admin.database.connection') ?: config('database.default');
        DB::connection($connection)->transaction(function () use ($productRequest, $context): void {
            $locked = ProductRequest::query()->lockForUpdate()->findOrFail($productRequest->getKey());
            abort_unless($locked->placement_recheck_status === ProductRequest::RECTIFICATION_PENDING, 403);
            $locked->placement_recheck_status = ProductRequest::RECTIFICATION_DONE;
            $locked->save();
            $this->workflow->log($locked, 'placement_rechecked', $context['user']);
        });

        return $this->modalSuccess(
            $request,
            __('product_requests.messages.placement_rechecked', ['report_no' => $productRequest->report_no]),
            'product-requests.placement-reviews.index',
        );
    }

    public function operationDestroy(Request $request, ProductRequest $productRequest): JsonResponse|RedirectResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        $visible = $this->access->applyOperationVisibility(ProductRequest::query(), $context['user'])
            ->whereKey($productRequest->getKey())
            ->exists();
        abort_unless($visible, 404);
        abort_unless($productRequest->status === ProductRequest::STATUS_PENDING, 403);

        $connection = config('admin.database.connection') ?: config('database.default');
        DB::connection($connection)->transaction(function () use ($productRequest): void {
            foreach ($productRequest->attachments as $attachment) {
                if ($attachment->disk && $attachment->path) {
                    Storage::disk($attachment->disk)->delete($attachment->path);
                }

                $attachment->delete();
            }

            $productRequest->placementReviews()->delete();
            $productRequest->logs()->delete();
            $productRequest->delete();
        });

        return $this->modalSuccess($request, __('product_requests.operation.deleted'), 'product-requests.operation.index');
    }

    public function show(Request $request, ProductRequest $productRequest): Response|View
    {
        $context = $this->anyPortalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canViewRequestFromPortal($productRequest, $context['user'], $context['portal']), 403);

        $productRequest->load(['attachments', 'placementReviews', 'logs']);
        $this->normalizeProductRequestRichRemarkUrls($productRequest);

        $viewData = [
            ...$this->viewContext($context),
            'productRequest' => $productRequest,
            'statusLabels' => $this->statusLabels(),
            'reviewStatusLabels' => $this->reviewStatusLabels(),
            'warehouseResultLabels' => $this->warehouseResultLabels(),
            'warehouseRejectReasonLabels' => $this->warehouseRejectReasonLabels(),
        ];

        if ($this->isModalRequest($request)) {
            return view('portals.product-requests.partials.detail-modal', $viewData);
        }

        return view('portals.product-requests.show', $viewData);
    }

    public function placementEdit(Request $request, ProductRequest $productRequest): Response|View
    {
        $context = $this->portalContext($request, ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canViewOperationRequest($productRequest, $context['user']), 403);
        abort_unless($this->access->canEditPlacement($productRequest, $context['user']), 403);

        if (!$this->isModalRequest($request)) {
            return redirect()->route('product-requests.operation.index');
        }

        return view('portals.product-requests.operation.placement-form', [
            ...$this->viewContext($context),
            'productRequest' => $productRequest,
            'reviewStatusLabels' => $this->reviewStatusLabels(),
        ]);
    }

    public function placementUpdate(Request $request, ProductRequest $productRequest): Response|RedirectResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canViewOperationRequest($productRequest, $context['user']), 403);
        abort_unless($this->access->canEditPlacement($productRequest, $context['user']), 403);

        $data = $request->validate(['placement_link' => ['required', 'url', 'max:2048']]);
        $connection = config('admin.database.connection') ?: config('database.default');

        DB::connection($connection)->transaction(function () use ($productRequest, $data, $context): void {
            $locked = ProductRequest::query()->lockForUpdate()->findOrFail($productRequest->getKey());
            abort_unless($this->access->canEditPlacement($locked, $context['user']), 403);
            $locked->forceFill([
                'placement_link' => $data['placement_link'],
                'placement_review_status' => ProductRequest::REVIEW_PENDING,
            ])->save();

            ProductRequestPlacementReview::query()->create([
                'product_request_id' => $locked->getKey(),
                'submission_user_id' => $context['user']->getKey(),
                'submission_user_name' => $context['user']->name,
                'placement_link' => $data['placement_link'],
                'status' => ProductRequestPlacementReview::STATUS_PENDING,
                'submitted_at' => now(),
            ]);
            $this->workflow->log($locked, 'placement_submitted', $context['user']);
        });

        return $this->modalSuccess(
            $request,
            __('product_requests.messages.placement_submitted'),
            'product-requests.operation.index',
        );
    }

    public function operationPendingCount(Request $request): JsonResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::OPERATION_PORTAL_CODE);
        if ($context instanceof Response) {
            return response()->json(['count' => 0, 'items' => []]);
        }

        $records = $this->access->applyOperationVisibility(
            ProductRequest::query()
                ->where(function ($q): void {
                    $q->where('status', ProductRequest::STATUS_INSPECTION_PASSED)
                        ->whereIn('placement_review_status', [ProductRequest::REVIEW_UNFILLED, ProductRequest::REVIEW_REJECTED])
                        ->orWhere('operation_rectification_status', ProductRequest::RECTIFICATION_PENDING)
                        ->orWhere('inspection_reject_reason', '!=', '');
                }),
            $context['user'],
        )->get(['id', 'report_no']);

        return response()->json([
            'count' => $records->count(),
            'items' => $records->map(fn ($r) => ['id' => $r->id, 'report_no' => $r->report_no]),
        ]);
    }

    public function procurementPendingCount(Request $request): JsonResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return response()->json(['count' => 0, 'items' => []]);
        }

        if (!$this->access->canInspectProcurement($context['user'])) {
            return response()->json(['count' => 0, 'items' => []]);
        }

        $records = $this->access->applyInspectionVisibility(
            ProductRequest::query()
                ->where(function ($q): void {
                    $q->where('status', ProductRequest::STATUS_PENDING)
                        ->where(function ($sub): void {
                            $sub->whereNull('inspection_reject_reason')->orWhere('inspection_reject_reason', '');
                        })
                        ->orWhere('procurement_rectification_status', ProductRequest::RECTIFICATION_PENDING);
                }),
            $context['user'],
        )->get(['id', 'report_no']);

        return response()->json([
            'count' => $records->count(),
            'items' => $records->map(fn ($r) => ['id' => $r->id, 'report_no' => $r->report_no]),
        ]);
    }

    public function procurementIndex(Request $request): Response|View
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canInspectProcurement($context['user']), 403);

        $filters = $this->filters($request);
        $requests = $this->applyFilters(
            $this->access->applyInspectionVisibility(ProductRequest::query(), $context['user']),
            $filters,
        )
            ->with('attachments')
            ->latest('id')
            ->paginate($filters['per_page'])
            ->withQueryString();

        return view('portals.product-requests.procurement.index', [
            ...$this->viewContext($context),
            'requests' => $requests,
            'filters' => $filters,
            'canInspect' => $this->access->canInspectProcurement($context['user']),
            'canAssign' => $this->access->canAssignProcurement($context['user']),
            'statusLabels' => $this->statusLabels(),
            'warehouseResultLabels' => $this->warehouseResultLabels(),
            'warehouseRejectReasonLabels' => $this->warehouseRejectReasonLabels(),
            'rectificationLabels' => $this->rectificationLabels(),
        ]);
    }

    public function procurementEdit(Request $request, ProductRequest $productRequest): Response|View
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canInspectProcurement($context['user']), 403);
        abort_unless($this->access->canViewInspectionRequest($productRequest, $context['user']), 403);
        // 已检验通过的记录允许再次编辑（覆盖保存）
        abort_unless(in_array($productRequest->status, [ProductRequest::STATUS_PENDING, ProductRequest::STATUS_INSPECTION_PASSED], true), 403);
        // 检验通过且仓库审核已通过的记录不允许再修改
        abort_if($productRequest->status === ProductRequest::STATUS_INSPECTION_PASSED && $productRequest->warehouse_acceptance_result === ProductRequest::WAREHOUSE_PASSED, 403);

        if (!$this->isModalRequest($request)) {
            return redirect()->route('product-requests.procurement.index');
        }

        $productRequest->load('attachments');

        // 存在本人草稿时优先回填草稿内容，方便继续上次未完成的填写
        $draft = $this->resolveProcurementDraft($productRequest, $context['user']);
        $skuValues = is_array($productRequest->procurement_sku_values) ? $productRequest->procurement_sku_values : [];
        if ($draft) {
            foreach ((array) (($draft->payload ?? [])['sku_values'] ?? []) as $sku => $value) {
                if (is_array($value) && is_array($skuValues[$sku] ?? null)) {
                    $skuValues[$sku] = array_merge($skuValues[$sku], $value);
                } elseif (is_array($value)) {
                    $skuValues[$sku] = $value;
                }
            }
        }

        return view('portals.product-requests.procurement.form', [
            ...$this->viewContext($context),
            'productRequest' => $productRequest,
            'actor' => $this->access->actorSnapshot($context['user']),
            'skuValues' => $skuValues,
            'draft' => $draft,
        ]);
    }

    public function procurementUpdate(Request $request, ProductRequest $productRequest): Response|RedirectResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canInspectProcurement($context['user']), 403);
        abort_unless($this->access->canViewInspectionRequest($productRequest, $context['user']), 403);

        $draft = $this->resolveProcurementDraft($productRequest, $context['user']);
        $data = $this->validateProcurementData($request, $productRequest, $draft);
        $rejected = ($data['result'] ?? '') === 'rejected';
        unset($data['result']);
        $connection = config('admin.database.connection') ?: config('database.default');

        DB::connection($connection)->transaction(function () use ($productRequest, $request, $data, $context, $rejected, $draft): void {
            $locked = ProductRequest::query()->lockForUpdate()->findOrFail($productRequest->getKey());
            abort_unless($this->access->canViewInspectionRequest($locked, $context['user']), 403);
            // 允许已检验通过的记录再次编辑，第二次保存覆盖第一次结果
            abort_unless(in_array($locked->status, [ProductRequest::STATUS_PENDING, ProductRequest::STATUS_INSPECTION_PASSED], true), 403);
            // 检验通过且仓库审核已通过的记录不允许再修改
            abort_if($locked->status === ProductRequest::STATUS_INSPECTION_PASSED && $locked->warehouse_acceptance_result === ProductRequest::WAREHOUSE_PASSED, 403);

            $actor = $this->access->actorSnapshot($context['user']);

            // 审核不通过：仅保存备注理由，状态保持待处理，运营可重新提交
            if ($rejected) {
                $locked->fill([
                    'inspection_reject_reason' => $data['inspection_reject_reason'],
                    'status' => ProductRequest::STATUS_PENDING,
                    'erp_operator_id' => $actor['user_id'],
                    'erp_operator_name' => $actor['user_name'],
                    'erp_operator_department_name' => $actor['department_name'],
                    'erp_operator_display_name' => $actor['display_name'],
                    'inspected_at' => now(),
                ])->save();

                $this->workflow->log($locked, 'procurement_inspection_rejected', $context['user'], [
                    'inspection_reject_reason' => $data['inspection_reject_reason'],
                ]);
                return;
            }

            $normalizedUrl = $this->workflow->normalizeSupplierUrl($data['supplier_url']);
            $linkHash = $this->workflow->supplierUrlHash($normalizedUrl);
            $reuseSourceId = (int) ($data['reuse_source_id'] ?? 0);
            // 前端删除的已保存附件 ID，仅限当前记录的采购阶段附件
            $removedImageIds = collect(explode(',', (string) ($data['removed_seller_images'] ?? '')))
                ->map(fn (string $value): int => (int) trim($value))
                ->filter(fn (int $value): bool => $value > 0)
                ->unique()
                ->values()
                ->all();
            $removedImageIds = $locked->attachments()
                ->where('stage', ProductRequestAttachment::STAGE_PROCUREMENT)
                ->whereIn('id', $removedImageIds)
                ->pluck('id')
                ->all();
            $checkedSkus = $this->splitSkus(implode(',', $data['selected_skus'] ?? []));
            $selectedSystemSkus = $this->splitSkus((string) ($data['system_skus'] ?? ''));
            $submittedLinkSkus = $this->splitSkus((string) ($data['link_skus'] ?? ''));
            // 面板左列可临时修正运营 SKU，仅用于本次勾选与链接级 SKU 处理；
            // 需求记录保留运营原始提交的 skus，采购确认值写入 procurement_skus，运营端据此提示 SKU 有变动
            // 右侧系统 SKU 是同一 1688 链接和 PCL 编号的历史主数据，当前检验只能追加，不能删除或覆盖。
            $skuValueMap = $this->parseProcurementSkuValues((string) ($data['sku_value_rows'] ?? ''), $checkedSkus);
            $systemSkuValueMap = $this->parseProcurementSkuValues((string) ($data['system_sku_value_rows'] ?? ''), $selectedSystemSkus);
            unset($data['skus'], $data['reuse_source_id'], $data['seller_images'], $data['selected_skus'], $data['system_skus'], $data['link_skus'], $data['sku_value_rows'], $data['system_sku_value_rows'], $data['removed_seller_images'], $data['inspection_reject_reason']);

            // 同链接不同 PCL、同 PCL 不同链接均独立维护。
            $pclNo = trim((string) $data['pcl_product_no']);
            $identity = ['supplier_url_hash' => $linkHash, 'pcl_product_no' => $pclNo];
            $data['pcl_product_no'] = $pclNo;
            $linkSku = ProductRequestLinkSku::query()->where($identity)->lockForUpdate()->first();
            $storedLinkSkus = $this->splitSkus((string) ($linkSku?->skus ?? ''));
            $storedLinkSkuValues = collect((array) ($linkSku?->sku_values ?? []))
                ->filter(fn (mixed $row, mixed $sku): bool => trim((string) $sku) !== '' && is_array($row))
                ->mapWithKeys(fn (array $row, mixed $sku): array => [trim((string) $sku) => [
                    'price' => (string) ($row['price'] ?? ''),
                    'weight' => (string) ($row['weight'] ?? ''),
                ]])
                ->all();

            // PCL SKU 管理中的历史 SKU 是主数据基线，取消勾选只影响当前提报记录，不能删除主数据；
            // 本次勾选的运营 SKU 则追加到主数据中。
            $linkSkus = array_values(array_unique(array_merge(
                $storedLinkSkus,
                $this->splitSkus($this->linkSkuSet($linkHash, $pclNo, $locked->getKey())),
                $submittedLinkSkus,
                $selectedSystemSkus,
                $checkedSkus,
            )));
            $this->validateSystemSkus($linkHash, $pclNo, array_diff($linkSkus, $storedLinkSkus));
            $linkSkuValueMap = array_replace(
                $storedLinkSkuValues,
                $this->linkSkuValues($linkHash, $pclNo),
                $systemSkuValueMap,
                $skuValueMap,
            );
            // 当前记录必须完整保存本次勾选的运营 SKU 与系统 SKU；详情、仓库验收等后续流程
            // 均以 procurement_skus 为准，不能在同时勾选时遗漏系统 SKU。
            $recordSkus = array_values(array_unique(array_merge($checkedSkus, $selectedSystemSkus)));
            if ($recordSkus === []) {
                $recordSkus = $linkSkus;
            }
            $recordSkuValues = array_intersect_key(array_replace(
                $linkSkuValueMap,
                $systemSkuValueMap,
                $skuValueMap,
            ), array_flip($recordSkus));
            $procurementSkus = implode(',', $recordSkus);
            if ($linkSkus !== []) {
                $linkSkuPayload = [
                    'supplier_url' => $normalizedUrl,
                    'skus' => implode(',', $linkSkus),
                    'sku_values' => $linkSkuValueMap === [] ? null : $linkSkuValueMap,
                    'pcl_product_no' => trim((string) ($data['pcl_product_no'] ?? $locked->pcl_product_no)) ?: null,
                    'product_name' => trim((string) ($data['standard_chinese_name'] ?? $locked->standard_chinese_name)) ?: null,
                    'source' => 'system',
                ];
                $linkCover = $locked->attachmentsFor(ProductRequestAttachment::STAGE_OPERATION)->first();
                if ($linkCover) {
                    $linkSkuPayload['product_image'] = $linkCover->path;
                }

                ProductRequestLinkSku::query()->updateOrCreate($identity, $linkSkuPayload);
            }
            $locked->fill([
                ...$data,
                'procurement_skus' => $procurementSkus,
                'procurement_sku_values' => $recordSkuValues === [] ? null : $recordSkuValues,
                'supplier_url_normalized' => $normalizedUrl,
                'supplier_url_hash' => $linkHash,
                'status' => ProductRequest::STATUS_INSPECTION_PASSED,
                'inspection_reject_reason' => null,
                'erp_operator_id' => $actor['user_id'],
                'erp_operator_name' => $actor['user_name'],
                'erp_operator_department_name' => $actor['department_name'],
                'erp_operator_display_name' => $actor['display_name'],
                'inspected_at' => now(),
            ])->save();

            $newImages = $request->file('seller_images', []);
            // 草稿中保留的图片（本次未删除的），在未新上传且未复用来源时接管为正式附件
            $draftImages = $draft ? $this->draftSplitItems($draft, $request, 'images', 'removed_seller_images')[0] : [];
            // 复用来源：本次未删除任何已存图片且携带复用来源时使用
            $reuseSource = null;
            if ($removedImageIds === [] && $reuseSourceId > 0) {
                $reuseSource = ProductRequest::query()->with('attachments')->find($reuseSourceId);
                if (!$reuseSource || $reuseSource->getKey() === $locked->getKey()) {
                    $reuseSource = null;
                }
            }
            $adoptDraftImages = ($newImages === [] && $reuseSource === null) ? $draftImages : [];
            // 删除后剩余 0 张视为必填校验失败；携带复用来源且来源已包含采购阶段图片时放行
            $totalAfter = max(0, $locked->attachmentsFor(ProductRequestAttachment::STAGE_PROCUREMENT)->count() - count($removedImageIds)) + count($newImages) + count($adoptDraftImages);
            if ($totalAfter === 0 && !($reuseSource && $reuseSource->attachmentsFor(ProductRequestAttachment::STAGE_PROCUREMENT)->isNotEmpty())) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'seller_images' => [__('product_requests.uploads.required')],
                ]);
            }
            if ($removedImageIds !== []) {
                $this->workflow->deleteStageAttachments($locked, ProductRequestAttachment::STAGE_PROCUREMENT, $removedImageIds);
            }
            if ($newImages !== []) {
                $this->workflow->appendStageAttachments($locked, ProductRequestAttachment::STAGE_PROCUREMENT, $newImages, $context['user']);
            } elseif ($reuseSource) {
                $this->workflow->copyStageAttachments($reuseSource, $locked, ProductRequestAttachment::STAGE_PROCUREMENT, $context['user']);
                $locked->forceFill(['reused_from_product_request_id' => $reuseSource->getKey()])->save();
            } elseif ($adoptDraftImages !== []) {
                $this->workflow->adoptStageAttachments($locked, ProductRequestAttachment::STAGE_PROCUREMENT, $adoptDraftImages, $context['user']);
            }

            // 系统添加的实拍图同步复制到链接 SKU 记录，PCL SKU 管理中可统一查看与编辑
            $this->syncLinkSellerImages($locked);

            // 仓库验收不通过后，采购重新检验通过即重新进入仓库验收流程
            if ($locked->warehouse_acceptance_result === ProductRequest::WAREHOUSE_REJECTED) {
                $locked->forceFill([
                    'warehouse_acceptance_result' => ProductRequest::WAREHOUSE_PENDING_REVIEW,
                    'warehouse_reject_reason' => null,
                ])->save();
            }

            $this->workflow->log($locked, 'procurement_inspection_passed', $context['user'], [
                'reused_from_product_request_id' => $locked->reused_from_product_request_id,
            ]);
        });

        // 正式提交完成后草稿已无意义，一并清理
        $draft = $this->resolveProcurementDraft($productRequest, $context['user']);
        if ($draft) {
            $this->deleteDraft($draft);
        }

        return $this->modalSuccess(
            $request,
            $rejected
                ? __('product_requests.messages.procurement_rejected')
                : __('product_requests.messages.procurement_completed'),
            'product-requests.procurement.index',
        );
    }

    /** 保存商品信息检验草稿：不改变记录状态，仅本人可见，下次打开该表单自动回填 */
    public function procurementDraftStore(Request $request): Response|RedirectResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        $user = $context['user'];
        abort_unless($this->access->canInspectProcurement($user), 403);

        $data = $request->validate([
            'product_request_id' => ['required', 'integer'],
            'pcl_product_no' => ['nullable', 'string', 'max:100'],
            'standard_chinese_name' => ['nullable', 'string', 'max:191'],
            'inspection_reject_reason' => ['nullable', 'string', 'max:20000'],
            'skus' => ['nullable', 'string', 'max:10000'],
            'selected_skus' => ['nullable', 'array', 'max:100'],
            'selected_skus.*' => ['string', 'max:500'],
            'system_skus' => ['nullable', 'string', 'max:20000'],
            'link_skus' => ['nullable', 'string', 'max:20000'],
            'sku_value_rows' => ['nullable', 'string', 'max:20000'],
            'system_sku_value_rows' => ['nullable', 'string', 'max:20000'],
            'reuse_source_id' => ['nullable', 'integer'],
            'removed_seller_images' => ['nullable', 'string', 'max:100'],
            'seller_images' => ['nullable', 'array', 'max:3'],
            'seller_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $productRequest = ProductRequest::query()->findOrFail((int) $data['product_request_id']);
        abort_unless($this->access->canViewInspectionRequest($productRequest, $user), 403);

        $draft = $this->resolveProcurementDraft($productRequest, $user);
        $isExisting = $draft !== null;
        $draft ??= new ProductRequestDraft();
        $draft->user_id = $user->getKey();
        $draft->stage = ProductRequestDraft::STAGE_PROCUREMENT;
        $draft->product_request_id = $productRequest->getKey();

        // 草稿图片：按勾选移除旧图，再追加本次新上传的图片，总数不超过 3 张
        [$images] = $isExisting
            ? $this->draftSplitItems($draft, $request, 'images', 'removed_seller_images')
            : [[], []];
        $dropped = $isExisting
            ? $this->draftSplitItems($draft, $request, 'images', 'removed_seller_images')[1]
            : [];
        $this->deleteDraftImageFiles($dropped);
        foreach (array_slice((array) $request->file('seller_images', []), 0, max(0, 3 - count($images))) as $file) {
            $images[] = $this->storeDraftImage($file);
        }
        $draft->images = $images === [] ? null : $images;

        $skuValueRows = json_decode((string) ($data['sku_value_rows'] ?? ''), true);
        $draft->payload = [
            'pcl_product_no' => (string) ($data['pcl_product_no'] ?? ''),
            'standard_chinese_name' => (string) ($data['standard_chinese_name'] ?? ''),
            'inspection_reject_reason' => (string) ($data['inspection_reject_reason'] ?? ''),
            'skus' => $this->normalizeSkus((string) ($data['skus'] ?? '')),
            'selected_skus' => array_values(array_unique(array_filter(array_map(
                fn ($value): string => trim((string) $value),
                (array) ($data['selected_skus'] ?? []),
            ), fn (string $value): bool => $value !== ''))),
            'system_skus' => $this->splitSkus((string) ($data['link_skus'] ?? '')),
            'sku_values' => is_array($skuValueRows) ? $skuValueRows : [],
            'reuse_source_id' => (int) ($data['reuse_source_id'] ?? 0),
        ];
        $draft->save();

        return $this->modalSuccess($request, __('product_requests.procurement.draft_saved'), 'product-requests.procurement.index');
    }

    /** 清空当前登录人员为该商品信息检验保存的草稿，不影响正式记录与其他人员草稿。 */
    public function procurementDraftDestroy(Request $request, ProductRequest $productRequest): Response|RedirectResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        $user = $context['user'];
        abort_unless($this->access->canInspectProcurement($user), 403);
        abort_unless($this->access->canViewInspectionRequest($productRequest, $user), 403);

        $draft = $this->resolveProcurementDraft($productRequest, $user);
        if ($draft) {
            $this->deleteDraft($draft);
        }

        return $this->modalSuccess(
            $request,
            __('product_requests.procurement.draft_cleared'),
            'product-requests.procurement.index',
        );
    }

    private function resolveProcurementDraft(ProductRequest $productRequest, AdminUser $user): ?ProductRequestDraft
    {
        return ProductRequestDraft::query()
            ->where('stage', ProductRequestDraft::STAGE_PROCUREMENT)
            ->where('user_id', $user->getKey())
            ->where('product_request_id', $productRequest->getKey())
            ->latest('id')
            ->first();
    }

    public function procurementReuseCheck(Request $request): JsonResponse|Response
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canInspectProcurement($context['user']), 403);

        $data = $request->validate([
            'supplier_url' => ['required', 'string', 'max:2048'],
            'standard_chinese_name' => ['nullable', 'string', 'max:191'],
            'current_id' => ['nullable', 'integer'],
        ]);
        $normalizedUrl = $this->workflow->normalizeSupplierUrl($data['supplier_url']);
        $hash = $this->workflow->supplierUrlHash($normalizedUrl);
        $linkMatches = ProductRequestLinkSku::query()->where('supplier_url_hash', $hash)->get()
            ->filter(fn (ProductRequestLinkSku $row): bool => $this->splitSkus((string) $row->skus) !== []);

        $keywordMatches = collect();
        $keyword = trim((string) ($data['standard_chinese_name'] ?? ''));

        // 名称命中与链接命中按主记录去重。
        if ($keyword !== '') {
            $keywordMatches = $this->linkSkuNameMatches($keyword, 50);
        }

        $linkSkus = $linkMatches->concat($keywordMatches)->unique('id')->values();

        $matchType = 'supplier_url';
        if ($linkMatches->isNotEmpty() && $keywordMatches->isNotEmpty()) {
            $matchType = 'mixed';
        } elseif ($linkMatches->isEmpty() && $keywordMatches->isNotEmpty()) {
            $matchType = 'standard_chinese_name';
        }

        return response()->json([
            'match_type' => $matchType,
            'records' => $linkSkus
                ->map(fn (ProductRequestLinkSku $row): array => $this->linkSkuReusePayload($row))
                ->values()
                ->all(),
        ]);
    }

    /** 输入 1688 链接时返回该链接对应的一套 SKU，供采购勾选 */
    public function procurementSkuSuggestions(Request $request): JsonResponse|Response
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return response()->json(['items' => []]);
        }
        abort_unless($this->access->canInspectProcurement($context['user']), 403);

        $data = $request->validate([
            'supplier_url' => ['required', 'string', 'max:2048'],
            'pcl_product_no' => ['nullable', 'string', 'max:255'],
            'current_id' => ['nullable', 'integer'],
        ]);
        $normalizedUrl = $this->workflow->normalizeSupplierUrl($data['supplier_url']);
        $hash = $this->workflow->supplierUrlHash($normalizedUrl);
        $pcl = trim((string) ($data['pcl_product_no'] ?? ''));
        if ($pcl === '') {
            $choices = ProductRequestLinkSku::query()->where('supplier_url_hash', $hash)->limit(2)->pluck('pcl_product_no');
            if ($choices->count() !== 1) {
                return response()->json(['items' => [], 'values' => (object) [], 'multiple' => $choices->count() > 1]);
            }
            $pcl = $choices->first();
        }
        $skus = $this->splitSkus($this->linkSkuSet($hash, $pcl));

        // 同链接历史记录按 SKU 保存的采购价/重量（新记录覆盖旧记录），供右栏只读展示
        $skuValues = $skus === [] ? [] : array_intersect_key($this->linkSkuValues($hash, $pcl), array_flip($skus));

        return response()->json([
            'items' => $skus === [] ? [] : [[
                'id' => null,
                'report_no' => null,
                'skus' => $skus,
            ]],
            'values' => $skuValues === [] ? new \stdClass() : $skuValues,
        ]);
    }

    /** 分配录入人员弹窗：展示本次分配的记录与候选人今日已分配条数 */
    public function procurementAssignForm(Request $request): Response|View
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canInspectProcurement($context['user']), 403);
        abort_unless($this->access->canAssignProcurement($context['user']), 403);

        $ids = collect((array) $request->input('ids', []))
            ->map(fn ($value): int => (int) $value)
            ->filter(fn (int $value): bool => $value > 0)
            ->unique()
            ->values();
        // 仅允许分配主状态为待检验的记录，且必须在当前用户可见范围内
        $records = $this->access->applyInspectionVisibility(
            ProductRequest::query()
                ->whereIn('id', $ids->all() ?: [0])
                ->where('status', ProductRequest::STATUS_PENDING),
            $context['user'],
        )
            ->orderByDesc('id')
            ->get(['id', 'report_no', 'standard_chinese_name', 'procurement_assignee_name']);
        abort_if($records->isEmpty(), 404);

        return view('portals.product-requests.procurement.assign', [
            ...$this->viewContext($context),
            'records' => $records,
            'assignees' => $this->assigneeOptions(),
        ]);
    }

    /** 保存分配：写入录入人员与分配时间，并记录操作日志 */
    public function procurementAssign(Request $request): JsonResponse|RedirectResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canInspectProcurement($context['user']), 403);
        abort_unless($this->access->canAssignProcurement($context['user']), 403);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
            'assignee_id' => ['required', 'integer'],
        ]);

        $assignee = AdminUser::query()->findOrFail((int) $data['assignee_id']);
        abort_unless($this->access->isAssignableUser($assignee), 403);
        $assigneeSnapshot = $this->access->actorSnapshot($assignee);

        $records = $this->access->applyInspectionVisibility(
            ProductRequest::query()
                ->whereIn('id', collect($data['ids'])->map(fn ($value): int => (int) $value)->all())
                ->where('status', ProductRequest::STATUS_PENDING),
            $context['user'],
        )->get();

        foreach ($records as $record) {
            $record->fill([
                'procurement_assignee_id' => $assigneeSnapshot['user_id'],
                'procurement_assignee_name' => $assigneeSnapshot['display_name'],
                'procurement_assigned_at' => now(),
            ])->save();
            $this->workflow->log($record, 'procurement_assigned', $context['user'], [
                'assignee' => $assigneeSnapshot['display_name'],
            ]);
        }

        return $this->modalSuccess(
            $request,
            __('product_requests.procurement.assign_success', ['count' => $records->count()]),
            'product-requests.procurement.index',
        );
    }

    /** 候选录入人员：树内成员 + 今日已被分配条数（按东八区当天统计） */
    private function assigneeOptions(): array
    {
        $dayStart = \Carbon\Carbon::today('Asia/Shanghai');
        $counts = ProductRequest::query()
            ->whereBetween('procurement_assigned_at', [$dayStart->copy()->startOfDay(), $dayStart->copy()->endOfDay()])
            ->groupBy('procurement_assignee_id')
            ->selectRaw('procurement_assignee_id, count(*) as total')
            ->pluck('total', 'procurement_assignee_id');

        return collect($this->access->assignableUsers())
            ->map(fn (array $user): array => [
                'id' => $user['id'],
                'name' => $user['name'],
                'display_name' => $user['display_name'],
                'today_count' => (int) ($counts[(int) $user['id']] ?? 0),
            ])
            ->values()
            ->all();
    }

    /** 已有产品库（运营系统只读版）：数据源与 PCL SKU 管理完全一致，仅查看与搜索 */
    public function nonRunnableProductLibraryIndex(Request $request): Response|View
    {
        $request->attributes->set('non_runnable_product_library', true);

        return $this->existingProductLibraryIndex($request);
    }

    public function existingProductLibraryIndex(Request $request): Response|View
    {
        $context = $this->anyPortalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($context['portal']->code === 'aikaipin' || $this->access->canViewExistingProductLibrary($context['user']), 403);

        $keyword = trim((string) $request->query('keyword', ''));
        $nonRunnableLibrary = (bool) $request->attributes->get('non_runnable_product_library', false);
        $runnableFilter = $nonRunnableLibrary ? '0' : (string) $request->query('is_runnable', '');
        $reasonFilter = (string) $request->query('not_runnable_reason', '');
        $perPage = (int) $request->query('per_page', 10);
        if (!in_array($perPage, [10, 20, 50, 100], true)) {
            $perPage = 10;
        }
        $columns = ['id', 'supplier_url', 'pcl_product_no', 'product_name', 'skus',
            'is_runnable', 'not_runnable_reason', 'product_image', 'images', 'created_at', 'updated_at'];
        $query = ProductRequestLinkSku::query()
            ->when(in_array($runnableFilter, ['0', '1'], true), fn (Builder $query): Builder => $query->where('is_runnable', $runnableFilter === '1'))
            ->when($reasonFilter !== '' && array_key_exists($reasonFilter, ProductRequestLinkSku::NOT_RUNNABLE_REASONS), fn (Builder $query): Builder => $query->where('not_runnable_reason', $reasonFilter));
        $links = $this->paginateLinkSkus($request, $query, $keyword, $perPage, $columns, sortByCreatedAt: true);

        $results = [
            'links' => $links,
            'libraryTitle' => $nonRunnableLibrary ? '禁跑清单' : '已有产品库',
        ];
        if ($request->header('X-Product-Library') === 'results') {
            return view('portals.product-requests.operation.existing-product-library-results', $results);
        }

        return view('portals.product-requests.operation.existing-product-library', [
            ...$this->viewContext($context),
            ...$results,
            'filters' => [
                'keyword' => $keyword,
                'is_runnable' => $runnableFilter,
                'not_runnable_reason' => $reasonFilter,
                'per_page' => $perPage,
            ],
            'libraryDescription' => $nonRunnableLibrary ? '查看已有产品库中已标记为不可跑的产品数据' : '查看和搜索已录入的 PCL SKU 产品数据',
            'libraryRoute' => $nonRunnableLibrary
                ? 'product-requests.operation.non-runnable-product-library'
                : 'product-requests.operation.existing-product-library',
            'showRunnableFilter' => !$nonRunnableLibrary,
        ]);
    }

    /** 已有产品库详情弹窗（只读） */
    public function existingProductLibraryDetail(Request $request, ProductRequestLinkSku $linkSku): Response|View
    {
        $context = $this->anyPortalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($context['portal']->code === 'aikaipin' || $this->access->canViewExistingProductLibrary($context['user']), 403);

        if (!$this->isModalRequest($request)) {
            return redirect()->route('product-requests.operation.existing-product-library');
        }

        $pcl = $linkSku->pcl_product_no;
        $productName = trim((string) $linkSku->product_name) !== ''
            ? $linkSku->product_name
            : ProductRequest::query()
                ->where('supplier_url_hash', $linkSku->supplier_url_hash)
                ->where('pcl_product_no', $linkSku->pcl_product_no)
                ->whereNotNull('standard_chinese_name')
                ->where('standard_chinese_name', '!=', '')
                ->orderByDesc('updated_at')
                ->value('standard_chinese_name');

        return view('portals.product-requests.operation.existing-product-library-detail', [
            'showSkuCost' => $context['portal']->code === 'yunying',
            'linkSku' => $linkSku,
            'pcl' => $pcl,
            'productName' => $productName,
            'skus' => $this->splitSkus((string) $linkSku->skus),
            'skuValues' => $this->linkSkuValues($linkSku->supplier_url_hash, $linkSku->pcl_product_no),
        ]);
    }

    private function paginateLinkSkus(Request $request, Builder $query, string $keyword, int $perPage, array $columns, bool $sortByCreatedAt = false): LengthAwarePaginator
    {
        // PCL 与商品名称可能只存在同链接的提报记录中，按链接和 PCL 编号同时匹配。
        $this->applyLinkSkuKeyword($query, $keyword)
            ->when($sortByCreatedAt, fn (Builder $q) => $q->orderByDesc('created_at'))
            ->orderByDesc('id');

        // 关键词模糊匹配只扫描一次。限制候选集大小，超出时仍使用数据库分页。
        $idLimit = 5000;
        $ids = $keyword !== '' ? (clone $query)->limit($idLimit + 1)->toBase()->pluck('id') : null;
        if ($ids !== null && $ids->count() <= $idLimit) {
            $page = LengthAwarePaginator::resolveCurrentPage();
            $pageIds = $ids->forPage($page, $perPage)->all();
            $items = $pageIds === [] ? (new ProductRequestLinkSku)->newCollection()
                : (clone $query)->whereKey($pageIds)
                    ->when($sortByCreatedAt, fn (Builder $q) => $q->orderByDesc('created_at'))
                    ->orderByDesc('id')->get($columns);
            $links = new LengthAwarePaginator($items, $ids->count(), $perPage, $page, ['path' => $request->url()]);
        } else {
            $links = $query->paginate($perPage, $columns);
        }
        return $links->withQueryString();
    }

    private function applyLinkSkuKeyword(Builder $query, string $keyword): Builder
    {
        if ($keyword === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($keyword): void {
            $q->where('supplier_url', 'like', '%'.$keyword.'%')
                ->orWhere('skus', 'like', '%'.$keyword.'%')
                ->orWhere('pcl_product_no', 'like', '%'.$keyword.'%')
                ->orWhere('product_name', 'like', '%'.$keyword.'%')
                ->orWhereExists(ProductRequest::query()
                    ->selectRaw('1')
                    ->whereColumn('product_requests.supplier_url_hash', 'product_request_link_skus.supplier_url_hash')
                    ->whereColumn('product_requests.pcl_product_no', 'product_request_link_skus.pcl_product_no')
                    ->where('standard_chinese_name', 'like', '%'.$keyword.'%')->toBase());
        });
    }

    /**
     * PCL SKU 对应的已付款销量。一个 PCL 记录可能包含多个 SKU，因此在
     * 订单明细中同时匹配 shopify_sku 和 tongtu_sku，并按明细数量汇总。
     */
    private function attachLinkSkuSales(Collection $links): Collection
    {
        $skuSet = $links->flatMap(fn (ProductRequestLinkSku $link): array => $this->splitSkus((string) $link->skus))
            ->map(fn (string $sku): string => strtolower(trim($sku)))
            ->filter()->unique()->values();
        $salesBySku = [];
        foreach ($skuSet->chunk(500) as $skuChunk) {
            $rows = DB::table('logistics_order_items AS sales_items')
                ->join('logistics_orders AS sales_orders', 'sales_orders.id', '=', 'sales_items.logistics_order_id')
                ->whereNotNull('sales_orders.paid_at')
                ->where(function ($query) use ($skuChunk): void {
                    $query->whereIn(DB::raw('LOWER(TRIM(sales_items.shopify_sku))'), $skuChunk->all())
                        ->orWhereIn(DB::raw('LOWER(TRIM(sales_items.tongtu_sku))'), $skuChunk->all());
                })
                ->select(['sales_items.shopify_sku', 'sales_items.tongtu_sku', 'sales_items.quantity'])
                ->get();
            foreach ($rows as $row) {
                $quantity = (float) ($row->quantity ?? 0);
                $shopifySku = strtolower(trim((string) $row->shopify_sku));
                $tongtuSku = strtolower(trim((string) $row->tongtu_sku));
                // 同一订单明细可能同时有两个 SKU 字段，只计入优先匹配到的一个，避免重复累计。
                $matchedSku = $shopifySku !== '' && $skuSet->contains($shopifySku)
                    ? $shopifySku
                    : ($tongtuSku !== '' && $skuSet->contains($tongtuSku) ? $tongtuSku : null);
                if ($matchedSku !== null) {
                    $salesBySku[$matchedSku] = ($salesBySku[$matchedSku] ?? 0) + $quantity;
                }
            }
        }

        return $links->each(function (ProductRequestLinkSku $link) use ($salesBySku): void {
            $link->sales_volume = collect($this->splitSkus((string) $link->skus))
                ->map(fn (string $sku): float => (float) ($salesBySku[strtolower(trim($sku))] ?? 0))
                ->sum();
        });
    }

    /** 将同一链接和 PCL 编号对应的提报信息带到 PCL SKU 列表。 */
    private function attachLinkSkuRequestMetadata(Collection $links): Collection
    {
        $pairs = $links->map(fn (ProductRequestLinkSku $link): array => [
            'supplier_url_hash' => (string) $link->supplier_url_hash,
            'pcl_product_no' => (string) $link->pcl_product_no,
        ])->filter(fn (array $pair): bool => $pair['supplier_url_hash'] !== '' || $pair['pcl_product_no'] !== '')->values();
        if ($pairs->isEmpty()) {
            return $links;
        }

        $requests = ProductRequest::query()
            ->select(['id', 'supplier_url_hash', 'pcl_product_no', 'placement_link', 'operation_user_name', 'reported_at', 'erp_operator_display_name', 'erp_operator_name'])
            ->where(function (Builder $query) use ($pairs): void {
                foreach ($pairs as $pair) {
                    $query->orWhere(function (Builder $nested) use ($pair): void {
                        $nested->where('supplier_url_hash', $pair['supplier_url_hash'])
                            ->where('pcl_product_no', $pair['pcl_product_no']);
                    });
                }
            })
            ->orderByDesc('id')
            ->get();
        $requestMap = $requests->groupBy(fn (ProductRequest $request): string => (string) $request->supplier_url_hash.'|'.(string) $request->pcl_product_no);
        // 部分历史系统记录的供应商链接哈希与提报记录生成规则不同，
        // 精确关联不到时按同一 PCL 编号兜底，优先级仍然低于精确关联。
        $fallbackRequests = ProductRequest::query()
            ->select(['id', 'supplier_url_hash', 'pcl_product_no', 'placement_link', 'operation_user_name', 'reported_at', 'erp_operator_display_name', 'erp_operator_name'])
            ->whereIn('pcl_product_no', $pairs->pluck('pcl_product_no')->filter()->unique()->values())
            ->orderByDesc('id')
            ->get();
        $allRequests = $requests->concat($fallbackRequests)->unique('id')->values();
        $fallbackMap = $allRequests->groupBy(fn (ProductRequest $request): string => (string) $request->pcl_product_no);
        return $links->each(function (ProductRequestLinkSku $link) use ($requestMap, $fallbackMap): void {
            $matchedRequests = $requestMap->get((string) $link->supplier_url_hash.'|'.(string) $link->pcl_product_no);
            if ($matchedRequests === null || $matchedRequests->isEmpty()) {
                $matchedRequests = $fallbackMap->get((string) $link->pcl_product_no, collect());
            }
            $link->reporter_names = $matchedRequests->map(fn (ProductRequest $request): string => trim((string) $request->operation_user_name))->values()->all();
            $link->reported_at_displays = $matchedRequests->map(fn (ProductRequest $request): string => $request->reported_at?->format('Y-m-d') ?? '')->values()->all();
            $link->reviewer_names = $matchedRequests->map(fn (ProductRequest $request): string => trim((string) $request->erp_operator_name))->values()->all();
            $link->placement_links = $matchedRequests->map(fn (ProductRequest $request): string => trim((string) $request->placement_link))
                ->filter()->unique()->values()->all();
            // 保留单值属性供其他复用视图使用，列表页使用上面的逐条数组。
            $link->reporter_name = collect($link->reporter_names)->filter()->implode('、');
            $link->reported_at_display = collect($link->reported_at_displays)->filter()->implode('、');
            $link->reviewer_name_display = collect($link->reviewer_names)->filter()->implode('、');
            $link->placement_link_display = collect($link->placement_links)->implode('、');
        });
    }

    /** PCL 与 SKU 管理列表（按 1688 链接与 PCL 编号区分） */
    public function linkSkuIndex(Request $request): Response|View
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canManageLinkSkus($context['user']), 403);

        $keyword = trim((string) $request->query('keyword', ''));
        $sourceFilter = (string) $request->query('source', '');
        $reviewStatusFilter = (string) $request->query('review_status', '');
        $runnableFilter = (string) $request->query('is_runnable', '');
        $reasonFilter = (string) $request->query('not_runnable_reason', '');
        $sort = (string) $request->query('sort', '');
        $direction = strtolower((string) $request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
        // 每页条数仅支持 20 / 50，非法值回落到默认 20
        $perPage = (int) $request->query('per_page', 20);
        if (!in_array($perPage, [20, 50], true)) {
            $perPage = 20;
        }
        $columns = ['id', 'supplier_url', 'pcl_product_no', 'product_name', 'skus', 'images',
            'product_image', 'source', 'review_status', 'is_runnable', 'not_runnable_reason', 'updated_at'];
        $query = ProductRequestLinkSku::query()
            ->when(in_array($sourceFilter, ['system', 'import'], true), fn (Builder $query): Builder => $query->where('source', $sourceFilter))
            ->when(in_array($reviewStatusFilter, ['pending', 'done'], true), fn (Builder $query): Builder => $query->where('review_status', $reviewStatusFilter))
            ->when($runnableFilter !== '' && in_array($runnableFilter, ['0', '1'], true), function (Builder $query) use ($runnableFilter): Builder {
                return $query->where('is_runnable', (bool) $runnableFilter);
            })
            ->when($reasonFilter !== '' && isset(ProductRequestLinkSku::NOT_RUNNABLE_REASONS[$reasonFilter]), function (Builder $query) use ($reasonFilter): Builder {
                return $query->where('not_runnable_reason', $reasonFilter);
            });
        if ($sort === 'sales') {
            $allLinks = $this->applyLinkSkuKeyword(clone $query, $keyword)->orderByDesc('id')->get($columns);
            $this->attachLinkSkuSales($allLinks);
            $allLinks = $direction === 'asc'
                ? $allLinks->sortBy(fn (ProductRequestLinkSku $link): float => (float) $link->sales_volume)->values()
                : $allLinks->sortByDesc(fn (ProductRequestLinkSku $link): float => (float) $link->sales_volume)->values();
            $page = LengthAwarePaginator::resolveCurrentPage();
            $links = new LengthAwarePaginator($allLinks->forPage($page, $perPage)->values(), $allLinks->count(), $perPage, $page, ['path' => $request->url()]);
            $links->withQueryString();
            $this->attachLinkSkuRequestMetadata($links->getCollection());
        } else {
            $links = $this->paginateLinkSkus($request, $query, $keyword, $perPage, $columns);
            $this->attachLinkSkuSales($links->getCollection());
            $this->attachLinkSkuRequestMetadata($links->getCollection());
        }

        return view('portals.product-requests.link-skus.index', [
            ...$this->viewContext($context),
            'links' => $links,
            'filters' => [
                'keyword' => $keyword,
                'source' => $sourceFilter,
                'review_status' => $reviewStatusFilter,
                'is_runnable' => $runnableFilter,
                'not_runnable_reason' => $reasonFilter,
                'per_page' => $perPage,
                'sort' => $sort,
                'direction' => $direction,
            ],
            'canImport' => $this->canImportProductRequests($context['user']),
        ]);
    }

    /** PCL 与 SKU 编辑弹窗 */
    public function linkSkuEdit(Request $request, ProductRequestLinkSku $linkSku): Response|View
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canManageLinkSkus($context['user']), 403);

        if (!$this->isModalRequest($request)) {
            return redirect()->route('product-requests.link-skus.index');
        }

        $pcl = $linkSku->pcl_product_no;
        $productName = trim((string) $linkSku->product_name) !== ''
            ? $linkSku->product_name
            : ProductRequest::query()
                ->where('supplier_url_hash', $linkSku->supplier_url_hash)
                ->where('pcl_product_no', $linkSku->pcl_product_no)
                ->whereNotNull('standard_chinese_name')
                ->where('standard_chinese_name', '!=', '')
                ->orderByDesc('updated_at')
                ->value('standard_chinese_name');

        return view('portals.product-requests.link-skus.form', [
            'linkSku' => $linkSku,
            'pcl' => $pcl,
            'productName' => $productName,
            'skus' => $this->splitSkus((string) $linkSku->skus),
            'skuValues' => $this->linkSkuValues($linkSku->supplier_url_hash, $linkSku->pcl_product_no),
        ]);
    }

    /** 保存链接 SKU：只增不减，提交值与历史值合并去重；PCL 商品编号可编辑 */
    public function linkSkuUpdate(Request $request, ProductRequestLinkSku $linkSku): JsonResponse|RedirectResponse|Response
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canManageLinkSkus($context['user']), 403);

        $data = $request->validate([
            'supplier_url' => ['nullable', 'string', 'max:500', 'regex:#^https?://detail\.1688\.com/#i'],
            'product_name' => ['nullable', 'string', 'max:255'],
            'pcl_product_no' => ['nullable', 'string', 'max:100'],
            'skus' => ['nullable', 'string', 'max:10000'],
            'sku_values' => ['nullable', 'array', 'max:100'],
            'sku_values.*.price' => ['nullable', 'string', 'max:100'],
            'sku_values.*.weight' => ['nullable', 'string', 'max:100'],
            'product_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_product_image' => ['nullable', 'boolean'],
            'images' => ['nullable', 'array', 'max:3'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer'],
            'is_runnable' => ['required', 'in:0,1'],
            'not_runnable_reason' => ['nullable', 'required_if:is_runnable,0', 'in:'.implode(',', array_keys(\App\Models\ProductRequestLinkSku::NOT_RUNNABLE_REASONS))],
        ]);

        // 是否可跑：不可跑必须选原因
        $isRunnable = (bool) ($data['is_runnable'] ?? true);
        $notRunnableReason = $isRunnable ? null : ($data['not_runnable_reason'] ?? null);
        if (!$isRunnable && empty($notRunnableReason)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'not_runnable_reason' => '设为不可跑时必须选择原因。',
            ]);
        }

        $submittedUrl = trim((string) ($data['supplier_url'] ?? ''));
        if ($submittedUrl !== '') {
            $linkSku->supplier_url = $this->workflow->normalizeSupplierUrl($submittedUrl);
            $linkSku->supplier_url_hash = $this->workflow->supplierUrlHash($linkSku->supplier_url);
        }
        $newPcl = trim((string) ($data['pcl_product_no'] ?? ''));
        $linkSku->pcl_product_no = $newPcl === '' ? null : $newPcl;
        if (ProductRequestLinkSku::query()
            ->where('supplier_url_hash', $linkSku->supplier_url_hash)
            ->where('pcl_product_no', $linkSku->pcl_product_no)
            ->whereKeyNot($linkSku->getKey())->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'pcl_product_no' => '该 1688 链接下已存在相同的 PCL 商品编号。',
            ]);
        }

        // PCL SKU 管理为全量维护：提交内容即最终集合，删除的 SKU 会被移除
        $submitted = $this->splitSkus(str_replace(["\r\n", "\r", "\n"], ',', (string) ($data['skus'] ?? '')));
        $linkSku->forceFill([
            'skus' => implode(',', $submitted),
            'product_name' => trim((string) ($data['product_name'] ?? '')) !== '' ? trim((string) $data['product_name']) : null,
            'is_runnable' => $isRunnable,
            'not_runnable_reason' => $notRunnableReason,
        ])->save();

        // 按 SKU 的采购价/重量同步到链接表（仅保留本次提交 SKU 的数值，两项都清空表示移除）
        $valueRows = collect($data['sku_values'] ?? [])->map(fn (mixed $row): array => [
            'price' => trim((string) (is_array($row) ? ($row['price'] ?? '') : '')),
            'weight' => trim((string) (is_array($row) ? ($row['weight'] ?? '') : '')),
        ]);
        $linkValues = [];
        foreach ($submitted as $sku) {
            if (!$valueRows->has($sku)) {
                continue;
            }
            $row = $valueRows->get($sku);
            if ($row['price'] !== '' || $row['weight'] !== '') {
                $linkValues[$sku] = $row;
            }
        }
        $linkSku->forceFill(['sku_values' => $linkValues === [] ? null : $linkValues])->save();

        // 产品主图编辑：勾选删除 → 删旧图并清空；上传新图 → 覆盖旧图
        $oldProductImage = (string) ($linkSku->product_image ?? '');
        // 运营提报的原图可能被多个记录引用，仅删除当前 PCL 自有的文件。
        $ownsProductImage = str_starts_with($oldProductImage, 'link-skus/'.$linkSku->getKey().'/');
        $newProductImage = $oldProductImage;
        if (!empty($data['remove_product_image'])) {
            if ($ownsProductImage) {
                Storage::disk('local')->delete($oldProductImage);
            }
            $newProductImage = '';
        }
        if ($request->hasFile('product_image')) {
            $file = $request->file('product_image');
            $ext = strtolower((string) ($file->getClientOriginalExtension() ?: 'jpg'));
            $path = 'link-skus/'.$linkSku->getKey().'/product-image.'.$ext;
            Storage::disk('local')->put($path, file_get_contents($file->getRealPath()));
            if ($ownsProductImage && $oldProductImage !== $path) {
                Storage::disk('local')->delete($oldProductImage);
            }
            $newProductImage = $path;
        }
        if ($newProductImage !== $oldProductImage) {
            $linkSku->forceFill(['product_image' => $newProductImage === '' ? null : $newProductImage])->save();
        }

        // 实拍图编辑：先移除勾选删除的旧图并清理磁盘文件，再追加新上传图片，合计最多 3 张
        $currentImages = array_values((array) ($linkSku->images ?? []));
        $removeIndexes = collect($data['remove_images'] ?? [])->map(fn (mixed $i): int => (int) $i)->all();
        $keptImages = [];
        foreach ($currentImages as $i => $imagePath) {
            if (in_array($i, $removeIndexes, true)) {
                Storage::disk('local')->delete($imagePath);
                continue;
            }
            $keptImages[] = $imagePath;
        }
        foreach (array_slice($request->file('images', []), 0, max(0, 3 - count($keptImages))) as $file) {
            $ext = strtolower((string) ($file->getClientOriginalExtension() ?: 'jpg'));
            $path = 'link-skus/'.$linkSku->getKey().'/'.Str::uuid().'.'.$ext;
            Storage::disk('local')->put($path, file_get_contents($file->getRealPath()));
            $keptImages[] = $path;
        }
        if ($keptImages !== $currentImages) {
            $linkSku->forceFill(['images' => $keptImages === [] ? null : $keptImages])->save();
        }

        // 仅同步同链接、同 PCL 的提报记录
        if ($valueRows->isNotEmpty()) {
            ProductRequest::query()
                ->where('supplier_url_hash', $linkSku->supplier_url_hash)
                ->where('pcl_product_no', $linkSku->pcl_product_no)
                ->whereNotNull('procurement_skus')
                ->get(['id', 'procurement_skus', 'procurement_sku_values'])
                ->each(function (ProductRequest $record) use ($valueRows): void {
                    $values = (array) $record->procurement_sku_values;
                    foreach ($this->splitSkus((string) $record->procurement_skus) as $sku) {
                        if (!$valueRows->has($sku)) {
                            continue;
                        }
                        $row = $valueRows->get($sku);
                        if ($row['price'] === '' && $row['weight'] === '') {
                            unset($values[$sku]);
                        } else {
                            $values[$sku] = $row;
                        }
                    }
                    $record->forceFill(['procurement_sku_values' => $values === [] ? null : $values])->save();
                });
        }

        return $this->modalSuccess($request, __('product_requests.link_skus.updated'), 'product-requests.link-skus.index');
    }

    public function placementReviewPendingCount(Request $request): JsonResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return response()->json(['count' => 0, 'items' => []]);
        }

        if (!$this->access->canReviewPlacement($context['user'])) {
            return response()->json(['count' => 0, 'items' => []]);
        }

        // 与投放链接审核列表保持一致：同样不带可见性过滤
        // 统计待审核记录 + 双方整改完成后待复查的记录
        $records = ProductRequest::query()
            ->where(function (Builder $query): void {
                $query->where('placement_review_status', ProductRequest::REVIEW_PENDING)
                    ->orWhere('placement_recheck_status', ProductRequest::RECTIFICATION_PENDING);
            })
            ->get(['id', 'report_no']);

        return response()->json([
            'count' => $records->count(),
            'items' => $records->map(fn ($r) => ['id' => $r->id, 'report_no' => $r->report_no]),
        ]);
    }

    public function placementReviewIndex(Request $request): Response|View
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canReviewPlacement($context['user']), 403);

        $filters = $this->filters($request);
        $requests = $this->applyFilters(ProductRequest::query(), $filters)
            ->with(['attachments', 'placementReviews'])
            ->latest('id')
            ->paginate($filters['per_page'])
            ->withQueryString();

        return view('portals.product-requests.review.index', [
            ...$this->viewContext($context),
            'requests' => $requests,
            'filters' => $filters,
            'reviewStatusLabels' => $this->reviewStatusLabels(),
        ]);
    }

    public function placementReviewEdit(Request $request, ProductRequest $productRequest): Response|View
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canReviewPlacement($context['user']), 403);

        if (!$this->isModalRequest($request)) {
            return redirect()->route('product-requests.placement-reviews.index');
        }

        $productRequest->load('placementReviews');
        $pendingReview = $productRequest->placementReviews
            ->firstWhere('status', ProductRequestPlacementReview::STATUS_PENDING);
        abort_unless(
            $productRequest->placement_review_status === ProductRequest::REVIEW_PENDING && $pendingReview,
            403,
        );

        return view('portals.product-requests.review.form', [
            ...$this->viewContext($context),
            'productRequest' => $productRequest,
            'pendingReview' => $pendingReview,
        ]);
    }

    public function placementReviewUpdate(Request $request, ProductRequest $productRequest): Response|RedirectResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canReviewPlacement($context['user']), 403);

        $rejected = $request->input('result') === ProductRequestPlacementReview::STATUS_REJECTED;
        $data = $request->validate([
            'result' => ['required', Rule::in([
                ProductRequestPlacementReview::STATUS_APPROVED,
                ProductRequestPlacementReview::STATUS_REJECTED,
            ])],
            'remark' => [
                Rule::requiredIf($rejected),
                'nullable',
                'string',
                'max:20000',
                function (string $attribute, mixed $value, \Closure $fail) use ($rejected): void {
                    if ($rejected && $this->remarkIsEmpty($value)) {
                        $fail(__('product_requests.review.remark_required_hint'));
                    }
                },
            ],
        ]);
        $data['remark'] = $this->sanitizeRichRemark($data['remark'] ?? null);
        $connection = config('admin.database.connection') ?: config('database.default');

        DB::connection($connection)->transaction(function () use ($productRequest, $data, $context): void {
            $locked = ProductRequest::query()->lockForUpdate()->findOrFail($productRequest->getKey());
            abort_unless($locked->placement_review_status === ProductRequest::REVIEW_PENDING, 403);
            $review = ProductRequestPlacementReview::query()
                ->where('product_request_id', $locked->getKey())
                ->where('status', ProductRequestPlacementReview::STATUS_PENDING)
                ->latest('id')
                ->lockForUpdate()
                ->firstOrFail();
            $actor = $this->access->actorSnapshot($context['user']);
            $review->forceFill([
                'status' => $data['result'],
                'remark' => $data['remark'] ?? null,
                'reviewer_id' => $actor['user_id'],
                'reviewer_name' => $actor['user_name'],
                'reviewer_department_name' => $actor['department_name'],
                'reviewed_at' => now(),
            ])->save();
            $approved = $data['result'] === ProductRequestPlacementReview::STATUS_APPROVED;
            $locked->forceFill([
                'placement_review_status' => $approved ? ProductRequest::REVIEW_APPROVED : ProductRequest::REVIEW_REJECTED,
                'status' => $approved ? ProductRequest::STATUS_APPROVED : ProductRequest::STATUS_INSPECTION_PASSED,
            ])->save();
            $this->workflow->log($locked, $approved ? 'placement_approved' : 'placement_rejected', $context['user']);
        });

        return $this->modalSuccess(
            $request,
            $data['result'] === ProductRequestPlacementReview::STATUS_APPROVED
                ? __('product_requests.messages.placement_approved')
                : __('product_requests.messages.placement_rejected'),
            'product-requests.placement-reviews.index',
        );
    }

    public function placementReviewImageStore(Request $request, ProductRequest $productRequest): JsonResponse|Response
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canReviewPlacement($context['user']), 403);

        $data = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $attachment = $this->workflow->storeStageAttachment(
            $productRequest,
            ProductRequestAttachment::STAGE_REVIEW,
            $data['image'],
            $context['user'],
        );

        return response()->json([
            'url' => route('product-requests.attachments.show', [$productRequest, $attachment], false),
        ]);
    }

    /** 富文本备注允许（含图片），此处仅保留白名单标签并清理事件属性 */
    private function sanitizeRichRemark(?string $html): ?string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return null;
        }

        $allowed = '<p><br><b><strong><i><em><u><s><ul><ol><li><span><div><img><a><blockquote>';
        $html = strip_tags($html, $allowed);
        $html = preg_replace('/\son[a-z]+\s*=\s*"[^"]*"/i', '', $html) ?? $html;
        $html = preg_replace("/\son[a-z]+\s*=\s*'[^']*'/i", '', $html) ?? $html;
        $html = preg_replace('/\son[a-z]+\s*=\s*[^\s>]+/i', '', $html) ?? $html;
        $html = preg_replace('/(<a\b[^>]*?)\shref\s*=\s*(["\']?)\s*javascript:[^"\'>]*\2/i', '$1', $html) ?? $html;

        $html = $this->normalizeRichRemarkAttachmentUrls($html);

        return trim($html) !== '' ? trim($html) : null;
    }

    /**
     * 审核备注会在采购、运营和仓库等不同子域名中展示。历史数据中的图片地址
     * 可能写死为上传时的采购系统域名，导致其他子域名下的登录账号无法携带会话。
     * 这里只将本系统受保护的附件地址转换为相对路径，外部图片地址保持不变。
     */
    private function normalizeRichRemarkAttachmentUrls(?string $html): ?string
    {
        if ($html === null || $html === '') {
            return $html;
        }

        return preg_replace_callback(
            '~(<img\b[^>]*\bsrc\s*=\s*)(["\'])(?:https?:)?//[^/"\']+(/product-requests/\d+/attachments/\d+(?:\?[^"\']*)?)\2~i',
            static fn (array $matches): string => $matches[1].$matches[2].$matches[3].$matches[2],
            $html,
        ) ?? $html;
    }

    private function normalizeProductRequestRichRemarkUrls(ProductRequest $productRequest): void
    {
        foreach ($productRequest->placementReviews as $review) {
            $review->setAttribute('remark', $this->normalizeRichRemarkAttachmentUrls($review->remark));
        }

        $productRequest->setAttribute(
            'warehouse_remark',
            $this->normalizeRichRemarkAttachmentUrls($productRequest->warehouse_remark),
        );
        $productRequest->setAttribute(
            'inspection_reject_reason',
            $this->normalizeRichRemarkAttachmentUrls($productRequest->inspection_reject_reason),
        );
    }

    /** 判断富文本备注是否为空内容（忽略空标签、换行与空白，含图片视为非空） */
    private function remarkIsEmpty(mixed $value): bool
    {
        $html = (string) $value;
        if (stripos($html, '<img') !== false) {
            return false;
        }
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);
        $text = str_replace(["\xC2\xA0", '&nbsp;'], ' ', $text);

        return trim($text) === '';
    }

    public function warehouseIndex(Request $request): Response|View
    {
        $context = $this->portalContext($request, ProductRequestAccessService::WAREHOUSE_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        $filters = $this->filters($request);
        $requests = $this->applyFilters(
            ProductRequest::query()->whereIn('status', [ProductRequest::STATUS_INSPECTION_PASSED, ProductRequest::STATUS_APPROVED]),
            $filters,
        )->with('attachments')->latest('id')->paginate($filters['per_page'])->withQueryString();

        return view('portals.product-requests.warehouse.index', [
            ...$this->viewContext($context),
            'requests' => $requests,
            'filters' => $filters,
            'warehouseResultLabels' => $this->warehouseResultLabels(),
            'warehouseRejectReasonLabels' => $this->warehouseRejectReasonLabels(),
        ]);
    }

    public function warehousePendingCount(Request $request): JsonResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::WAREHOUSE_PORTAL_CODE);
        if ($context instanceof Response) {
            return response()->json(['count' => 0, 'items' => []]);
        }

        // 与仓库验收列表保持一致：主状态为检验通过/审核通过，且验收结果为待审核
        $records = ProductRequest::query()
            ->whereIn('status', [ProductRequest::STATUS_INSPECTION_PASSED, ProductRequest::STATUS_APPROVED])
            ->where('warehouse_acceptance_result', ProductRequest::WAREHOUSE_PENDING_REVIEW)
            ->get(['id', 'report_no']);

        return response()->json([
            'count' => $records->count(),
            'items' => $records->map(fn ($r) => ['id' => $r->id, 'report_no' => $r->report_no]),
        ]);
    }

    public function warehouseEdit(Request $request, ProductRequest $productRequest): Response|View
    {
        $context = $this->portalContext($request, ProductRequestAccessService::WAREHOUSE_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless(in_array($productRequest->status, [ProductRequest::STATUS_INSPECTION_PASSED, ProductRequest::STATUS_APPROVED], true), 403);
        abort_if($productRequest->warehouse_acceptance_result === ProductRequest::WAREHOUSE_PASSED, 403);

        if (!$this->isModalRequest($request)) {
            return redirect()->route('product-requests.warehouse.index');
        }

        $productRequest->load('attachments');

        // 每条采购 SKU 一行：参考值为采购填写的重量，输入框默认回填已保存的实测值（无则取参考值）
        $procurementSkuValues = is_array($productRequest->procurement_sku_values) ? $productRequest->procurement_sku_values : [];
        $warehouseSkuWeights = is_array($productRequest->warehouse_sku_weights) ? $productRequest->warehouse_sku_weights : [];
        $skuWeightRows = collect($this->splitSkus((string) $productRequest->procurement_skus))
            ->map(function (string $sku) use ($procurementSkuValues, $warehouseSkuWeights): array {
                $ref = trim((string) ($procurementSkuValues[$sku]['weight'] ?? ''));
                return [
                    'sku' => $sku,
                    'ref' => $ref,
                    'value' => (string) ($warehouseSkuWeights[$sku] ?? $ref),
                ];
            })->values()->all();

        return view('portals.product-requests.warehouse.form', [
            ...$this->viewContext($context),
            'productRequest' => $productRequest,
            'actor' => $this->access->actorSnapshot($context['user']),
            'warehouseRejectReasonLabels' => $this->warehouseRejectReasonLabels(),
            'skuWeightRows' => $skuWeightRows,
        ]);
    }

    public function warehouseUpdate(Request $request, ProductRequest $productRequest): Response|RedirectResponse
    {
        $context = $this->portalContext($request, ProductRequestAccessService::WAREHOUSE_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        $data = $this->validateWarehouseData($request, $productRequest);
        $rejected = $data['result'] === ProductRequest::WAREHOUSE_REJECTED;
        $connection = config('admin.database.connection') ?: config('database.default');

        DB::connection($connection)->transaction(function () use ($productRequest, $data, $request, $context, $rejected): void {
            $locked = ProductRequest::query()->lockForUpdate()->findOrFail($productRequest->getKey());
            abort_unless(in_array($locked->status, [ProductRequest::STATUS_INSPECTION_PASSED, ProductRequest::STATUS_APPROVED], true), 403);
            abort_if($locked->warehouse_acceptance_result === ProductRequest::WAREHOUSE_PASSED, 403);
            $actor = $this->access->actorSnapshot($context['user']);
            $result = $data['result'];
            $rejectReason = $rejected ? ($data['warehouse_reject_reason'] ?? null) : null;
            // 按 SKU 组装实测重量，仅保留本次采购 SKU
            $skuWeights = [];
            foreach ((array) ($data['sku_weight_rows'] ?? []) as $row) {
                $sku = trim((string) ($row['sku'] ?? ''));
                $weight = mb_substr(trim((string) ($row['weight'] ?? '')), 0, 100);
                if ($sku === '' || $weight === '') {
                    continue;
                }
                $skuWeights[$sku] = $weight;
            }
            $skuWeights = array_intersect_key($skuWeights, array_flip($this->splitSkus((string) $locked->procurement_skus)));
            unset($data['result'], $data['warehouse_reject_reason'], $data['sku_weight_rows']);
            $locked->fill([
                ...$data,
                'warehouse_sku_weights' => $skuWeights === [] ? null : $skuWeights,
                'warehouse_acceptance_result' => $result,
                'warehouse_reject_reason' => $rejectReason,
                // 审核不通过时回退到检验通过，商品信息检验可修改后重新提交审核
                'status' => $rejected ? ProductRequest::STATUS_INSPECTION_PASSED : $locked->status,
                'operation_rectification_status' => $rejected ? ProductRequest::RECTIFICATION_PENDING : ProductRequest::RECTIFICATION_NONE,
                'procurement_rectification_status' => $rejected ? ProductRequest::RECTIFICATION_PENDING : ProductRequest::RECTIFICATION_NONE,
                // 仓库重新审核不通过时重置复查状态，待双方整改完成后重新进入复查流程
                'placement_recheck_status' => $rejected ? ProductRequest::RECTIFICATION_NONE : $locked->placement_recheck_status,
                'warehouse_operator_id' => $actor['user_id'],
                'warehouse_operator_name' => $actor['user_name'],
                'warehouse_operator_department_name' => $actor['department_name'],
                'warehouse_operator_display_name' => $actor['display_name'],
                'warehouse_processed_at' => now(),
            ])->save();
            $this->workflow->log($locked, $rejected ? 'warehouse_rejected' : 'warehouse_passed', $context['user'], [
                'warehouse_reject_reason' => $rejectReason,
            ]);
        });

        return $this->modalSuccess(
            $request,
            $rejected
                ? __('product_requests.messages.warehouse_rejected')
                : __('product_requests.messages.warehouse_passed'),
            'product-requests.warehouse.index',
        );
    }

    public function warehouseImageStore(Request $request, ProductRequest $productRequest): JsonResponse|Response
    {
        $context = $this->portalContext($request, ProductRequestAccessService::WAREHOUSE_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }

        $data = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $attachment = $this->workflow->storeStageAttachment(
            $productRequest,
            ProductRequestAttachment::STAGE_WAREHOUSE_REMARK,
            $data['image'],
            $context['user'],
        );

        return response()->json([
            'url' => route('product-requests.attachments.show', [$productRequest, $attachment], false),
        ]);
    }

    /** 上传审核不通过理由中的图片，图片通过统一附件权限由运营端查看。 */
    public function inspectionRejectImageStore(Request $request, ProductRequest $productRequest): JsonResponse|Response
    {
        $context = $this->portalContext($request, ProductRequestAccessService::PROCUREMENT_PORTAL_CODE);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless($this->access->canViewInspectionRequest($productRequest, $context['user']), 403);

        $data = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $attachment = $this->workflow->storeStageAttachment(
            $productRequest,
            ProductRequestAttachment::STAGE_INSPECTION_REJECT,
            $data['image'],
            $context['user'],
        );

        return response()->json([
            'url' => route('product-requests.attachments.show', [$productRequest, $attachment], false),
        ]);
    }

    public function attachment(Request $request, ProductRequest $productRequest, ProductRequestAttachment $attachment): Response
    {
        $context = $this->anyPortalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless((int) $attachment->product_request_id === (int) $productRequest->getKey(), 404);
        abort_unless($this->access->canViewRequestFromPortal($productRequest, $context['user'], $context['portal']), 403);
        if ($attachment->stage === ProductRequestAttachment::STAGE_OPERATION && $attachment->disk === 'local'
            && !ProductImageFallback::usable($attachment->path)) {
            return $this->fallbackImageResponse($request, ProductImageFallback::forRequest($productRequest));
        }
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        $path = Storage::disk($attachment->disk)->path($attachment->path);
        $mimeType = (string) ($attachment->mime_type ?: '');
        // 列表缩略图按 ?w= 生成缓存小图，避免每张原图（截图常见近 1MB）都完整下载
        $width = (int) $request->query('w', 0);
        if ($width > 0 && str_starts_with($mimeType, 'image/') && ($thumb = $this->thumbnailPath($path, $width)) !== null) {
            return $this->cachedImageResponse($thumb, 'image/jpeg');
        }

        return $this->cachedImageResponse($path, $mimeType ?: null);
    }

    /**
     * 按宽度生成缩略图并缓存到本地磁盘，原图更新后自动重建；GD 不可用时返回 null 走原图。
     */
    private function thumbnailPath(string $sourcePath, int $width): ?string
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagescale') || !function_exists('imagejpeg')) {
            return null;
        }

        $width = max(80, min(1600, $width));
        $modifiedAt = (int) (@filemtime($sourcePath) ?: 0);
        $target = storage_path('app/private/thumbnails/'.$width.'/'.md5($sourcePath.'|'.$modifiedAt).'.jpg');

        if (is_file($target)) {
            return $target;
        }

        // 缩略图生成失败（GD 缺失、超大图内存不足、目录不可写等）时统一回退原图，
        // 不能让 ?w= 请求直接报错，否则列表图片会整片无法访问
        try {
            $info = @getimagesize($sourcePath);
            if (!$info || (int) $info[0] <= $width || (int) $info[1] <= 0) {
                return null;
            }
            // 超大图解码会占用大量内存，直接跳过缩略图，避免触发内存耗尽导致 500
            if ((int) $info[0] * (int) $info[1] > 20000000) {
                return null;
            }

            $contents = @file_get_contents($sourcePath);
            if ($contents === false) {
                return null;
            }

            $image = @imagecreatefromstring($contents);
            if (!$image) {
                return null;
            }

            $height = (int) max(1, round($info[1] * $width / $info[0]));
            $resized = @imagescale($image, $width, $height, IMG_BILINEAR_FIXED);
            imagedestroy($image);
            if (!$resized) {
                return null;
            }

            if (!is_dir(dirname($target))) {
                @mkdir(dirname($target), 0775, true);
            }
            @imagejpeg($resized, $target, 82);
            imagedestroy($resized);
        } catch (\Throwable $e) {
            return null;
        }

        return is_file($target) ? $target : null;
    }

    /**
     * 图片响应统一加浏览器缓存头：附件/图片按 uuid 命名且不覆盖，
     * 首次加载后浏览器直接命中本地缓存，避免列表里几十张缩略图每次都回源触发框架启动与鉴权查询。
     */
    private function cachedImageResponse(string $path, ?string $mimeType = null): Response
    {
        $lastModified = @filemtime($path) ?: time();
        $lastModifiedHttp = gmdate('D, d M Y H:i:s', $lastModified).' GMT';
        $etag = '"'.md5($path.'|'.$lastModified.'|'.(@filesize($path) ?: 0)).'"';
        $mimeType = $mimeType ?: (string) (@mime_content_type($path) ?: 'application/octet-stream');
        $cacheHeaders = [
            'Cache-Control' => 'private, max-age=604800, immutable',
            'ETag' => $etag,
            'Last-Modified' => $lastModifiedHttp,
        ];

        $request = request();
        if ($request->headers->get('If-None-Match') === $etag
            || $request->headers->get('If-Modified-Since') === $lastModifiedHttp) {
            return response('', 304, $cacheHeaders);
        }

        return response()->file($path, $cacheHeaders + ['Content-Type' => $mimeType]);
    }

    /** @return array{portal:\App\Models\Portal,user:AdminUser}|Response */
    private function portalContext(Request $request, string $portalCode): array|Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        $this->access->assertPortal($context['portal'], $portalCode);

        return $context;
    }

    /** @return array{portal:\App\Models\Portal,user:AdminUser}|Response */
    private function anyPortalContext(Request $request): array|Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }
        abort_unless(in_array($context['portal']->code, [
            ProductRequestAccessService::OPERATION_PORTAL_CODE,
            ProductRequestAccessService::PROCUREMENT_PORTAL_CODE,
            ProductRequestAccessService::WAREHOUSE_PORTAL_CODE,
            'aikaipin',
        ], true), 404);
        app()->setLocale('zh-CN');

        return $context;
    }

    private function isModalRequest(Request $request): bool
    {
        return $request->boolean('modal') || $request->header('X-Product-Request-Modal') === '1';
    }

    private function modalSuccess(Request $request, string $message, string $routeName): JsonResponse|RedirectResponse
    {
        $url = route($routeName);
        // 优先从 referer 拿 query string（保留列表页的 page/per_page/keyword 等）
        $referer = $request->headers->get('referer', '');
        if ($referer !== '' && ($query = parse_url($referer, PHP_URL_QUERY))) {
            $url .= '?'.$query;
        } elseif ($request->getQueryString()) {
            $url .= '?'.$request->getQueryString();
        }

        if ($this->isModalRequest($request)) {
            return response()->json([
                'message' => $message,
                'redirect' => $url,
            ]);
        }

        return redirect($url)->with('success', $message);
    }

    /** @param array{portal:\App\Models\Portal,user:AdminUser} $context
     * @return array{portal:\App\Models\Portal,user:AdminUser}
     */
    private function viewContext(array $context): array
    {
        $context['portal']->loadMissing('menus');

        return $context;
    }

    /** @return array{keyword:string,status:string,review_status:string,per_page:int} */
    private function filters(Request $request): array
    {
        $perPage = (int) $request->input('per_page', 20);
        if (!in_array($perPage, [20, 50, 100], true)) {
            $perPage = 20;
        }

        $reportedDate = trim((string) $request->input('reported_date', ''));
        $reportedDate = Validator::make(['date' => $reportedDate], ['date' => ['nullable', 'date_format:Y-m-d']])->passes() ? $reportedDate : '';

        return [
            'keyword' => trim((string) $request->input('keyword', '')),
            'placement_link' => trim((string) $request->input('placement_link', '')),
            'placement_link_status' => in_array($request->input('placement_link_status'), ['filled', 'empty'], true)
                ? (string) $request->input('placement_link_status')
                : '',
            'reported_date' => $reportedDate,
            'status' => in_array($request->input('status'), array_keys($this->statusLabels()), true) ? (string) $request->input('status') : '',
            'review_status' => in_array($request->input('review_status'), array_keys($this->reviewStatusLabels()), true) ? (string) $request->input('review_status') : '',
            'warehouse_status' => in_array($request->input('warehouse_status'), array_keys($this->warehouseResultLabels()), true) ? (string) $request->input('warehouse_status') : '',
            'operation_rectification_status' => in_array($request->input('operation_rectification_status'), array_keys($this->rectificationLabels()), true) ? (string) $request->input('operation_rectification_status') : '',
            'procurement_rectification_status' => in_array($request->input('procurement_rectification_status'), array_keys($this->rectificationLabels()), true) ? (string) $request->input('procurement_rectification_status') : '',
            'placement_recheck_status' => in_array($request->input('placement_recheck_status'), array_keys($this->rectificationLabels()), true) ? (string) $request->input('placement_recheck_status') : '',
            'assign_status' => in_array($request->input('assign_status'), ['unassigned', 'assigned'], true) ? (string) $request->input('assign_status') : '',
            'per_page' => $perPage,
        ];
    }

    /** @param array{keyword:string,status:string,review_status:string,per_page:int} $filters */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        if ($filters['keyword'] !== '') {
            $keyword = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['keyword']).'%';
            $query->where(function (Builder $search) use ($keyword): void {
                $search->where('report_no', 'like', $keyword)
                    ->orWhere('skus', 'like', $keyword)
                    ->orWhere('procurement_skus', 'like', $keyword)
                    ->orWhere('operation_user_name', 'like', $keyword)
                    ->orWhere('operation_display_name', 'like', $keyword)
                    ->orWhere('operation_department_name', 'like', $keyword)
                    ->orWhere('standard_chinese_name', 'like', $keyword)
                    ->orWhere('company_spu', 'like', $keyword)
                    ->orWhere('supplier_url', 'like', $keyword)
                    ->orWhere('operation_supplier_url', 'like', $keyword);
            });
        }
        if (($filters['placement_link'] ?? '') !== '') {
            $placementLink = '%'.str_replace(
                ['\\', '%', '_'],
                ['\\\\', '\\%', '\\_'],
                $filters['placement_link'],
            ).'%';
            $query->where('placement_link', 'like', $placementLink);
        }
        if (($filters['placement_link_status'] ?? '') === 'filled') {
            $query->whereNotNull('placement_link')->where('placement_link', '!=', '');
        } elseif (($filters['placement_link_status'] ?? '') === 'empty') {
            $query->where(function (Builder $placementLinkQuery): void {
                $placementLinkQuery->whereNull('placement_link')->orWhere('placement_link', '');
            });
        }
        if (($filters['reported_date'] ?? '') !== '') {
            $query->whereDate('reported_at', $filters['reported_date']);
        }
        if ($filters['status'] !== '') {
            if ($filters['status'] === 'inspection_rejected') {
                $query->whereNotNull('inspection_reject_reason')->where('inspection_reject_reason', '!=', '');
            } elseif ($filters['status'] === ProductRequest::STATUS_PENDING) {
                $query->where('status', ProductRequest::STATUS_PENDING)
                    ->where(function (Builder $inspection): void {
                        $inspection->whereNull('inspection_reject_reason')->orWhere('inspection_reject_reason', '');
                    });
            } else {
                $query->where('status', $filters['status']);
            }
        }
        if ($filters['review_status'] !== '') {
            $query->where('placement_review_status', $filters['review_status']);
        }
        if (($filters['warehouse_status'] ?? '') !== '') {
            $query->where('warehouse_acceptance_result', $filters['warehouse_status']);
        }
        if (($filters['operation_rectification_status'] ?? '') !== '') {
            $query->where('operation_rectification_status', $filters['operation_rectification_status']);
        }
        if (($filters['procurement_rectification_status'] ?? '') !== '') {
            $query->where('procurement_rectification_status', $filters['procurement_rectification_status']);
        }
        if (($filters['placement_recheck_status'] ?? '') !== '') {
            $query->where('placement_recheck_status', $filters['placement_recheck_status']);
        }
        if (($filters['assign_status'] ?? '') !== '') {
            if ($filters['assign_status'] === 'unassigned') {
                $query->whereNull('procurement_assignee_id');
            } else {
                $query->whereNotNull('procurement_assignee_id');
            }
        }

        return $query;
    }

    /** @return array<string, mixed> */
    private function validateOperationData(Request $request, ?ProductRequest $productRequest = null, ?ProductRequestDraft $draft = null): array
    {
        $hasProductImage = false;
        $hasPurchaseImages = false;
        if ($productRequest) {
            $productRequest->loadMissing('attachments');
            $removedProductImageIds = $this->attachmentIds($request->input('product_image_removed'));
            $removedPurchaseImageIds = $this->attachmentIds($request->input('purchase_item_images_removed'));
            $hasProductImage = $productRequest->attachmentsFor(ProductRequestAttachment::STAGE_OPERATION)
                ->whereNotIn('id', $removedProductImageIds)->isNotEmpty();
            $hasPurchaseImages = $productRequest->attachmentsFor(ProductRequestAttachment::STAGE_PURCHASE_ITEM)
                ->whereNotIn('id', $removedPurchaseImageIds)->isNotEmpty();
        } elseif ($draft) {
            // 草稿已保存的图片同样视为已上传，提交时无需重复选择
            $hasProductImage = $this->draftItems($draft, 'images') !== [];
            $hasPurchaseImages = $this->draftSplitItems($draft, $request, 'purchase_images', 'purchase_images_removed')[0] !== [];
        }

        return $request->validate([
            'skus' => [
                'required',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $skus = collect(preg_split('/[\n,，;；\t]+/u', (string) $value))
                        ->map(fn (string $sku): string => trim($sku))
                        ->filter(fn (string $sku): bool => $sku !== '');

                    if ($skus->isEmpty()) {
                        $fail('请至少填写一个 SKU。');

                        return;
                    }
                    if ($skus->count() > 50) {
                        $fail('SKU 最多 50 个。');

                        return;
                    }
                    if ($skus->unique()->count() !== $skus->count()) {
                        $fail('SKU 不能重复。');
                    }
                },
            ],
            'operation_supplier_url' => [
                'required',
                'string',
                'max:2048',
                'regex:#^https://detail\.1688\.com/#i',
            ],
            'has_stock' => ['required', Rule::in(['yes', 'no'])],
            'product_image' => [$hasProductImage ? 'nullable' : 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'purchase_item_images' => [$hasPurchaseImages ? 'nullable' : 'required', 'array', 'min:1', 'max:6'],
            'purchase_item_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'product_image_removed' => ['nullable', 'string', 'max:500'],
            'purchase_item_images_removed' => ['nullable', 'string', 'max:500'],
            'operation_remark' => ['nullable', 'string', 'max:2000'],
        ], [
            'operation_supplier_url.regex' => __('product_requests.operation.link_prefix_error'),
        ]);
    }

    /** @return array<int, int> */
    private function attachmentIds(mixed $value): array
    {
        return collect(explode(',', (string) $value))
            ->map(fn (string $id): int => (int) trim($id))
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /** 将换行/逗号/分号分隔的 SKU 规范化为英文逗号分隔 */
    private function normalizeSkus(string $value): string
    {
        return collect(preg_split('/[\n,，;；\t]+/u', $value))
            ->map(fn (string $sku): string => trim($sku))
            ->filter(fn (string $sku): bool => $sku !== '')
            ->unique()
            ->values()
            ->implode(',');
    }

    /** @return array<string, mixed> */
    private function validateProcurementData(Request $request, ?ProductRequest $productRequest = null, ?ProductRequestDraft $draft = null): array
    {
        $rejected = $request->input('result') === 'rejected';
        $hasExistingImages = $productRequest
            ? $productRequest->loadMissing('attachments')->attachmentsFor(ProductRequestAttachment::STAGE_PROCUREMENT)->isNotEmpty()
            : false;
        $reusedImages = (int) $request->input('reuse_source_id', 0) > 0;
        // 草稿中保留的图片同样视为已上传，正式保存时会被接管为附件
        $hasDraftImages = $draft
            ? $this->draftSplitItems($draft, $request, 'images', 'removed_seller_images')[0] !== []
            : false;

        if ($rejected) {
            $data = $request->validate([
                'result' => ['required', Rule::in(['passed', 'rejected'])],
                'inspection_reject_reason' => ['required', 'string', 'max:20000'],
            ]);
            $data['inspection_reject_reason'] = $this->sanitizeRichRemark($data['inspection_reject_reason'] ?? null);
            if ($this->remarkIsEmpty($data['inspection_reject_reason'])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'inspection_reject_reason' => '请填写审核不通过理由或插入一张图片。',
                ]);
            }
            return $data;
        }

        $data = $request->validate([
            'result' => ['required', Rule::in(['passed', 'rejected'])],
            'standard_chinese_name' => ['required', 'string', 'max:191'],
            'supplier_url' => ['required', 'string', 'max:2048', 'regex:#^https?://#i'],
            'company_spu' => ['nullable', 'string', 'max:191'],
            'sku_sequence' => ['nullable', 'string', 'max:191'],
            'standard_sku' => ['nullable', 'string', 'max:191'],
            'stock_status' => ['nullable', Rule::in(['yes', 'no'])],
            'minimum_order_quantity' => ['nullable', 'string', 'max:255'],
            'pcl_product_no' => ['required', 'string', 'max:100'],
            'erp_binding_status' => ['nullable', Rule::in(['unbound', 'bound'])],
            'selected_skus' => ['nullable', 'array', 'max:100'],
            'selected_skus.*' => ['string', 'max:500'],
            'system_skus' => ['nullable', 'string', 'max:20000'],
            'skus' => ['nullable', 'string', 'max:10000'],
            'link_skus' => ['nullable', 'string', 'max:20000'],
            'sku_value_rows' => ['nullable', 'string', 'max:20000'],
            'system_sku_value_rows' => ['nullable', 'string', 'max:20000'],
            // 卖家图 / 实拍图必填：已保存附件或复用来源已带图时无需重复上传
            'seller_images' => ($reusedImages || $hasExistingImages || $hasDraftImages) ? ['nullable', 'array', 'max:3'] : ['required', 'array', 'max:3'],
            'seller_images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'reuse_source_id' => ['nullable', 'integer'],
            'removed_seller_images' => ['nullable', 'string', 'max:100'],
            'inspection_reject_reason' => ['nullable', 'string', 'max:20000'],
        ]);
        $data['inspection_reject_reason'] = $this->sanitizeRichRemark($data['inspection_reject_reason'] ?? null);

        // 运营填写且勾选的 SKU 必须填写采购价与重量（未勾选的 SKU 不要求）
        $validator = Validator::make($request->all(), []);
        $validator->after(function (\Illuminate\Validation\Validator $validator) use ($request, $productRequest): void {
            $checkedSkus = collect((array) $request->input('selected_skus', []))
                ->map(fn (mixed $value): string => trim((string) $value))
                ->filter(fn (string $value): bool => $value !== '')
                ->unique();
            // 系统 SKU 不作为 selected_skus[] 提交，保存时会由服务端自动保留。
            $supplierUrl = trim((string) $request->input('supplier_url', ''));
            $systemSkus = array_values(array_unique(array_merge(
                $this->splitSkus((string) $request->input('system_skus', '')),
                $this->splitSkus((string) $request->input('link_skus', '')),
            )));
            $pclNo = trim((string) $request->input('pcl_product_no', ''));
            if ($supplierUrl !== '' && $productRequest && $pclNo !== '') {
                $supplierHash = $this->workflow->supplierUrlHash($this->workflow->normalizeSupplierUrl($supplierUrl));
                $systemSkus = array_merge($systemSkus, $this->splitSkus($this->linkSkuSet($supplierHash, $pclNo, $productRequest->getKey())));
            }
            if ($checkedSkus->isEmpty() && $systemSkus === []) {
                $validator->errors()->add('selected_skus', __('product_requests.procurement.sku_check_required'));
                return;
            }
            $operationSkus = $this->splitSkus(str_replace(["\r\n", "\r", "\n"], ',', (string) $request->input('skus', '')));
            $rows = json_decode((string) $request->input('sku_value_rows', ''), true);
            $rows = is_array($rows) ? $rows : [];
            $checkedSkus->intersect($operationSkus)
                ->each(function (string $sku) use ($rows, $validator): void {
                    $row = $rows[$sku] ?? [];
                    $price = trim((string) (is_array($row) ? ($row['price'] ?? '') : ''));
                    $weight = trim((string) (is_array($row) ? ($row['weight'] ?? '') : ''));
                    if ($price === '' || $weight === '') {
                        $validator->errors()->add('sku_value_rows', __('product_requests.procurement.sku_value_required', ['sku' => $sku]));
                    }
                });
        });
        $validator->validate();

        return $data;
    }

    /** @return array<string, mixed> */
    private function validateWarehouseData(Request $request, ProductRequest $productRequest): array
    {
        $rejected = $request->input('result') === ProductRequest::WAREHOUSE_REJECTED;

        $data = $request->validate([
            'result' => ['required', Rule::in([ProductRequest::WAREHOUSE_PASSED, ProductRequest::WAREHOUSE_REJECTED])],
            'sku_weight_rows' => ['nullable', 'array', 'max:100'],
            'sku_weight_rows.*.sku' => ['nullable', 'string', 'max:500'],
            'sku_weight_rows.*.weight' => [Rule::requiredIf(! $rejected), 'nullable', 'string', 'max:100'],
            'package_length_cm' => ['nullable', 'string', 'max:100', 'required_with:package_width_cm,package_height_cm'],
            'package_width_cm' => ['nullable', 'string', 'max:100', 'required_with:package_length_cm,package_height_cm'],
            'package_height_cm' => ['nullable', 'string', 'max:100', 'required_with:package_length_cm,package_width_cm'],
            'warehouse_reject_reason' => [Rule::requiredIf($rejected), 'nullable', Rule::in(array_keys($this->warehouseRejectReasonLabels()))],
            'warehouse_remark' => [
                Rule::requiredIf($rejected),
                'nullable',
                'string',
                'max:20000',
                function (string $attribute, mixed $value, \Closure $fail) use ($rejected): void {
                    if ($rejected && $this->remarkIsEmpty($value)) {
                        $fail(__('product_requests.warehouse.remark_required_hint'));
                    }
                },
            ],
        ]);
        $data['warehouse_remark'] = $this->sanitizeRichRemark($data['warehouse_remark'] ?? null);

        return $data;
    }

    /** @return array<string, string> */
    private function statusLabels(): array
    {
        return [
            ProductRequest::STATUS_PENDING => __('product_requests.status.pending'),
            'inspection_rejected' => __('product_requests.status.inspection_rejected'),
            ProductRequest::STATUS_INSPECTION_PASSED => __('product_requests.status.inspection_passed'),
            ProductRequest::STATUS_APPROVED => __('product_requests.status.approved'),
        ];
    }

    /** @return array<string, string> */
    private function reviewStatusLabels(): array
    {
        return [
            ProductRequest::REVIEW_UNFILLED => __('product_requests.review_status.unfilled'),
            ProductRequest::REVIEW_PENDING => __('product_requests.review_status.pending'),
            ProductRequest::REVIEW_REJECTED => __('product_requests.review_status.rejected'),
            ProductRequest::REVIEW_APPROVED => __('product_requests.review_status.approved'),
        ];
    }

    /** @return array<string, string> */
    private function warehouseResultLabels(): array
    {
        return [
            ProductRequest::WAREHOUSE_PENDING_REVIEW => __('product_requests.warehouse_result.pending_review'),
            ProductRequest::WAREHOUSE_PASSED => __('product_requests.warehouse_result.passed'),
            ProductRequest::WAREHOUSE_REJECTED => __('product_requests.warehouse_result.rejected'),
        ];
    }

    /** @return array<string, string> */
    private function rectificationLabels(): array
    {
        return [
            ProductRequest::RECTIFICATION_NONE => __('product_requests.rectification.none'),
            ProductRequest::RECTIFICATION_PENDING => __('product_requests.rectification.pending'),
            ProductRequest::RECTIFICATION_DONE => __('product_requests.rectification.done'),
        ];
    }

    /** @return array<string, string> */
    private function warehouseRejectReasonLabels(): array
    {
        return [
            ProductRequest::WAREHOUSE_REJECT_REASON_QUALITY => __('product_requests.warehouse_reason.quality'),
            ProductRequest::WAREHOUSE_REJECT_REASON_WEIGHT => __('product_requests.warehouse_reason.weight'),
            ProductRequest::WAREHOUSE_REJECT_REASON_BOTH => __('product_requests.warehouse_reason.both'),
        ];
    }

    /** 仅在相同链接和 PCL 范围内读取 SKU，缺失时回退到历史提报 */
    private function linkSkuSet(string $hash, ?string $pcl, ?int $excludeId = null): string
    {
        $stored = ProductRequestLinkSku::query()->where('supplier_url_hash', $hash)->where('pcl_product_no', $pcl)->value('skus');
        if (is_string($stored) && trim($stored) !== '') {
            return implode(',', $this->splitSkus($stored));
        }

        return implode(',', $this->legacyLinkSkus($hash, $pcl, $excludeId));
    }

    /** @return array<string, array{price: string, weight: string}> 同链接按 SKU 保存的采购价/重量（链接表为基础，历史记录新值覆盖） */
    private function linkSkuValues(string $hash, ?string $pcl): array
    {
        $skuValues = [];
        $linkRow = ProductRequestLinkSku::query()->where('supplier_url_hash', $hash)->where('pcl_product_no', $pcl)->first(['sku_values']);
        foreach ((array) ($linkRow?->sku_values ?? []) as $sku => $row) {
            if (!is_array($row)) {
                continue;
            }
            $skuValues[$sku] = [
                'price' => (string) ($row['price'] ?? ''),
                'weight' => (string) ($row['weight'] ?? ''),
            ];
        }
        ProductRequest::query()
            ->where('supplier_url_hash', $hash)
            ->where('pcl_product_no', $pcl)
            ->whereNotNull('procurement_sku_values')
            ->orderBy('id')
            ->get(['procurement_sku_values'])
            ->each(function (ProductRequest $record) use (&$skuValues): void {
                foreach ((array) $record->procurement_sku_values as $sku => $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    // 历史记录中缺失的价格或重量不能覆盖链接 SKU 库里已保存的有效值。
                    $current = $skuValues[$sku] ?? ['price' => '', 'weight' => ''];
                    $price = trim((string) ($row['price'] ?? ''));
                    $weight = trim((string) ($row['weight'] ?? ''));
                    if ($price !== '') {
                        $current['price'] = $price;
                    }
                    if ($weight !== '') {
                        $current['weight'] = $weight;
                    }
                    $skuValues[$sku] = $current;
                }
            });

        return $skuValues;
    }

    /** @return list<string> */
    private function legacyLinkSkus(string $hash, ?string $pcl, ?int $excludeId = null): array
    {
        return ProductRequest::query()
            ->where('supplier_url_hash', $hash)
            ->where('pcl_product_no', $pcl)
            ->when($excludeId, fn (Builder $query, int $id): Builder => $query->where('id', '!=', $id))
            ->get(['skus', 'procurement_skus'])
            ->flatMap(fn (ProductRequest $record): array => $this->splitSkus((string) ($record->procurement_skus ?: $record->skus)))
            ->unique()
            ->values()
            ->all();
    }

    /** 拒绝旧窗口或草稿带入同链接下其他 PCL 的系统 SKU。 */
    private function validateSystemSkus(string $hash, string $pcl, array $skus): void
    {
        if ($skus === []) {
            return;
        }
        $siblings = ProductRequestLinkSku::query()->where('supplier_url_hash', $hash)
            ->where(fn (Builder $q) => $q->whereNull('pcl_product_no')->orWhere('pcl_product_no', '<>', $pcl))
            ->pluck('skus');
        foreach ($siblings as $stored) {
            if (array_intersect($skus, $this->splitSkus((string) $stored))) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'pcl_product_no' => '系统 SKU 属于同链接的其他 PCL，请重新查重并选择对应商品。',
                ]);
            }
        }
    }

    /**
     * 把提报记录采购阶段的实拍图同步复制到链接 SKU 记录（PCL SKU 管理可编辑）：
     * 复制为独立文件，删除链接图片不影响流程附件；按内容去重，合计最多 3 张
     */
    private function syncLinkSellerImages(ProductRequest $productRequest): void
    {
        $hash = (string) $productRequest->supplier_url_hash;
        if ($hash === '') {
            return;
        }
        $linkSku = ProductRequestLinkSku::query()->where('supplier_url_hash', $hash)->where('pcl_product_no', $productRequest->pcl_product_no)->first();
        if (!$linkSku) {
            return;
        }

        $disk = Storage::disk('local');
        $images = array_values((array) ($linkSku->images ?? []));
        $known = [];
        foreach ($images as $path) {
            if (is_string($path) && $path !== '' && $disk->exists($path)) {
                $known[md5((string) $disk->get($path))] = true;
            }
        }

        $attachments = $productRequest->attachments()
            ->where('stage', ProductRequestAttachment::STAGE_PROCUREMENT)
            ->orderBy('sort')
            ->get();
        foreach ($attachments as $attachment) {
            if (count($images) >= 3) {
                break;
            }
            $sourceDisk = Storage::disk($attachment->disk ?: 'local');
            $path = (string) $attachment->path;
            if ($path === '' || !$sourceDisk->exists($path)) {
                continue;
            }
            $md5 = md5((string) $sourceDisk->get($path));
            if (isset($known[$md5])) {
                continue;
            }
            $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
            $newPath = 'link-skus/'.$linkSku->getKey().'/'.Str::uuid().($extension !== '' ? '.'.$extension : '.jpg');
            $disk->put($newPath, $sourceDisk->get($path));
            $images[] = $newPath;
            $known[$md5] = true;
        }

        if ($images !== array_values((array) ($linkSku->images ?? []))) {
            $linkSku->forceFill(['images' => $images === [] ? null : $images])->save();
        }
    }

    /** @return list<string> */
    private function splitSkus(string $value): array
    {
        return collect(explode(',', $value))
            ->map(fn (string $sku): string => trim($sku))
            ->filter(fn (string $sku): bool => $sku !== '')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * 计算链接上的 SKU 集合：只增不减，历史 SKU 与本次勾选项全部保留。
     *
     * @param  list<string>  $checked   当前勾选项
     * @return list<string>
     */
    private function mergeLinkSkus(string $current, array $checked): array
    {
        return array_values(array_unique(array_merge($this->splitSkus($current), $checked)));
    }

    /**
     * 解析 SKU 价格/重量 JSON，仅保留本次勾选的 SKU
     *
     * @param  list<string>  $checkedSkus
     * @return array<string, array{price: string, weight: string}>
     */
    private function parseProcurementSkuValues(string $raw, array $checkedSkus): array
    {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        $result = [];
        foreach ($checkedSkus as $sku) {
            $row = $decoded[$sku] ?? null;
            if (!is_array($row)) {
                continue;
            }
            $price = mb_substr(trim((string) ($row['price'] ?? '')), 0, 100);
            $weight = mb_substr(trim((string) ($row['weight'] ?? '')), 0, 100);
            if ($price === '' && $weight === '') {
                continue;
            }
            $result[$sku] = ['price' => $price, 'weight' => $weight];
        }
        return $result;
    }

    /** @return array<string, mixed> */
    private function reusePayload(ProductRequest $productRequest): array
    {
        $cover = $productRequest->attachmentsFor(ProductRequestAttachment::STAGE_OPERATION)->first();

        return [
            'id' => $productRequest->getKey(),
            'report_no' => $productRequest->report_no,
            'cover_url' => $cover ? route('product-requests.attachments.show', [$productRequest, $cover]) : null,
            'standard_chinese_name' => $productRequest->standard_chinese_name,
            'pcl_product_no' => $productRequest->pcl_product_no,
            'supplier_url' => $productRequest->supplier_url,
            'company_spu' => $productRequest->company_spu,
            'sku_sequence' => $productRequest->sku_sequence,
            'standard_sku' => $productRequest->standard_sku,
            'stock_status' => $productRequest->stock_status,
            'minimum_order_quantity' => $productRequest->minimum_order_quantity,
            'minimum_purchase_price_rmb' => $productRequest->minimum_purchase_price_rmb,
            'estimated_shipping_weight_g' => $productRequest->estimated_shipping_weight_g,
            'outer_package_size' => $productRequest->outer_package_size,
            'large_volume_weight_g' => $productRequest->large_volume_weight_g,
            'erp_binding_status' => $productRequest->erp_binding_status,
            'skus' => $this->splitSkus($this->linkSkuSet((string) $productRequest->supplier_url_hash, $productRequest->pcl_product_no)),
            'sku_values' => $productRequest->procurement_sku_values ?: new \stdClass(),
            'seller_images' => $productRequest->attachmentsFor(ProductRequestAttachment::STAGE_PROCUREMENT)
                ->map(fn (ProductRequestAttachment $attachment): array => [
                    'url' => route('product-requests.attachments.show', [$productRequest, $attachment]),
                    'name' => $attachment->original_name,
                ])->values()->all(),
        ];
    }

    /**
     * 链接 SKU 表命中时合成复用记录：SKU/价格/重量/PCL/实拍图取链接级数据，
     * 品名等展示字段取同链接最新提报记录（无录入记录时为空）
     *
     * @return array<string, mixed>
     */
    private function linkSkuReusePayload(ProductRequestLinkSku $linkSku): array
    {
        $hash = (string) $linkSku->supplier_url_hash;
        $latest = ProductRequest::query()
            ->where('supplier_url_hash', $hash)
            ->where('pcl_product_no', $linkSku->pcl_product_no)
            ->with('attachments')
            ->orderByDesc('updated_at')
            ->first();

        $images = array_values((array) ($linkSku->images ?? []));
        $sellerImages = collect($images)
            ->map(fn (string $path, int $index): array => [
                'url' => route('product-requests.link-skus.image', [$linkSku, $index]),
                'name' => basename($path),
            ])->values()->all();
        // images 数组基本未存储（全表 NULL），兜底用 product_image 封面显示
        if ($sellerImages === [] && $linkSku->product_image) {
            $sellerImages = [[
                'url' => route('product-requests.link-skus.product-image', $linkSku),
                'name' => basename($linkSku->product_image),
            ]];
        }
        if ($sellerImages === [] && $latest) {
            $sellerImages = $latest->attachmentsFor(ProductRequestAttachment::STAGE_PROCUREMENT)
                ->map(fn (ProductRequestAttachment $attachment): array => [
                    'url' => route('product-requests.attachments.show', [$latest, $attachment]),
                    'name' => $attachment->original_name,
                ])->values()->all();
        }

        $pcl = trim((string) $linkSku->pcl_product_no) !== '' ? $linkSku->pcl_product_no : $latest?->pcl_product_no;
        $name = trim((string) ($latest?->standard_chinese_name ?? '')) !== ''
            ? $latest->standard_chinese_name
            : (trim((string) $linkSku->product_name) !== '' ? $linkSku->product_name : null);

        return [
            'id' => null,
            'link_sku_id' => $linkSku->getKey(),
            'report_no' => __('product_requests.procurement.dedupe_link_sku_source'),
            'cover_url' => route('product-requests.link-skus.product-image', $linkSku),
            'standard_chinese_name' => $name,
            'pcl_product_no' => $pcl,
            'supplier_url' => $linkSku->supplier_url,
            'minimum_purchase_price_rmb' => null,
            'estimated_shipping_weight_g' => null,
            'outer_package_size' => null,
            'large_volume_weight_g' => null,
            'skus' => $this->splitSkus((string) $linkSku->skus),
            'sku_values' => (object) $this->linkSkuValues($hash, $linkSku->pcl_product_no),
            'seller_images' => $sellerImages,
            'is_runnable' => (bool) ($linkSku->is_runnable ?? true),
            'not_runnable_reason' => $linkSku->not_runnable_reason,
            'not_runnable_reason_label' => $linkSku->not_runnable_reason_label,
        ];
    }
}
