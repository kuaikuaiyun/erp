<?php

namespace App\Portals\DanbaoGeneral\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\DanbaoGeneralPlacementLinkSubmission;
use App\Models\DanbaoGeneralProduct;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\AiProducts\AiProductAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PlacementLinkReviewController extends Controller
{
    public function __construct(
        private readonly PortalEntryController $portalEntries,
        private readonly AiProductAccessService $reviewAccess,
    ) {}


    public function existingOperationIndex(Request $request): Response|View
    {
        $context = $this->context($request, 'danbao-general');
        if ($context instanceof Response) return $context;
        $products = DanbaoGeneralProduct::query()->orderBy('product_name')->get(['id', 'product_name', 'sku', 'placement_link']);
        return view('portals.danbao-general.placement-link-submissions.existing', [...$context, 'products' => $products]);
    }

    public function existingOperationStore(Request $request): Response
    {
        $context = $this->context($request, 'danbao-general');
        if ($context instanceof Response) return $context;
        $data = $request->validate(['product_id' => ['required', 'integer', 'exists:danbao_general_products,id'], 'own_placement_link' => ['required', 'url', 'max:2048']]);
        /** @var AdminUser $user */
        $user = $context['user'];
        $department = app(AiProductAccessService::class)->primaryDepartment($user);
        $product = DanbaoGeneralProduct::findOrFail($data['product_id']);
        $row = DanbaoGeneralPlacementLinkSubmission::query()->create(['report_no' => 'DB-TMP-'.uniqid(), 'submission_type' => 'existing', 'product_id' => $product->getKey(), 'product_name' => $product->product_name, 'sku' => $product->sku, 'sku_rule' => $product->sku_rule, 'own_placement_link' => $data['own_placement_link'], 'placement_link' => $data['own_placement_link'], 'submitter_id' => $user->getKey(), 'submitter_name' => (string) $user->name, 'submitter_department_id' => $department?->getKey(), 'submitter_department_name' => $department?->name, 'status' => DanbaoGeneralPlacementLinkSubmission::STATUS_PENDING]);
        $row->update(['report_no' => now('Asia/Shanghai')->format('Ymd').'-DB-'.str_pad((string) $row->getKey(), 6, '0', STR_PAD_LEFT)]);
        return redirect()->route('danbao-general.existing-product-link-submissions.index')->with('success', '已有产品投放链接已提交，等待审核。');
    }

    public function operationIndex(Request $request): Response|View
    {
        $context = $this->context($request, 'danbao-general');
        if ($context instanceof Response) return $context;
        $filters = $this->filters($request);
        $department = app(AiProductAccessService::class)->primaryDepartment($context['user']);
        $teamShortName = trim((string) ($department?->short_name ?: $department?->name ?: $context['user']->name ?: 'SKU'));
        $skuPrefix = $teamShortName.'-'.now('Asia/Shanghai')->format('Ymd').'-';
        $submissions = DanbaoGeneralPlacementLinkSubmission::query()
            ->when(! $context['user']->isAdministrator(), fn (Builder $q): Builder => $q->where('submitter_id', $context['user']->getKey()))
            ->when($filters['status'] !== '', fn (Builder $q): Builder => $q->where('status', $filters['status']))
            ->when($filters['keyword'] !== '', fn (Builder $q): Builder => $q->where(function (Builder $inner) use ($filters): void {
                $inner->where('report_no', 'like', '%'.$filters['keyword'].'%')
                    ->orWhere('product_name', 'like', '%'.$filters['keyword'].'%')
                    ->orWhere('sku', 'like', '%'.$filters['keyword'].'%')
                    ->orWhere('own_placement_link', 'like', '%'.$filters['keyword'].'%')
                    ->orWhere('competitor_link', 'like', '%'.$filters['keyword'].'%');
            }))
            ->latest('id')->paginate($filters['per_page'])->withQueryString();

        return view('portals.danbao-general.placement-link-submissions.index', [
            ...$context, 'submissions' => $submissions, 'filters' => $filters, 'skuPrefix' => $skuPrefix,
            'statusLabels' => DanbaoGeneralPlacementLinkSubmission::statusLabels(),
        ]);
    }

    public function operationStore(Request $request): Response
    {
        $context = $this->context($request, 'danbao-general');
        if ($context instanceof Response) return $context;
        $data = $this->linkFields($request, true);
        $imagePaths = $this->storeProductImages($data);
        /** @var AdminUser $user */
        $user = $context['user'];
        $department = app(AiProductAccessService::class)->primaryDepartment($user);
        $submission = DB::connection(config('admin.database.connection') ?: config('database.default'))->transaction(function () use ($data, $imagePaths, $user, $department): DanbaoGeneralPlacementLinkSubmission {
            $row = DanbaoGeneralPlacementLinkSubmission::query()->create([
                'report_no' => 'DB-TMP-'.uniqid(), 'product_id' => null, 'product_name' => trim((string) $data['product_name']), 'sku' => trim((string) $data['sku']), 'sku_rule' => self::SKU_RULE,
                'product_image_1_path' => $imagePaths[0], 'product_image_2_path' => $imagePaths[1],
                'own_placement_link' => trim((string) $data['own_placement_link']), 'competitor_link' => trim((string) ($data['competitor_link'] ?? '')) ?: null,
                'placement_link' => trim((string) $data['own_placement_link']),
                'submitter_id' => $user->getKey(), 'submitter_name' => (string) $user->name,
                'submitter_department_id' => $department?->getKey(), 'submitter_department_name' => $department?->name,
                'status' => DanbaoGeneralPlacementLinkSubmission::STATUS_PENDING,
            ]);
            $row->update(['report_no' => now('Asia/Shanghai')->format('Ymd').'-DB-'.str_pad((string) $row->getKey(), 6, '0', STR_PAD_LEFT)]);
            return $row;
        });

        return redirect()->route('danbao-general.placement-link-submissions.index')
            ->with('success', '投放链接已提交，等待审核。提报编号 '.$submission->report_no);
    }

    public function operationUpdate(Request $request, DanbaoGeneralPlacementLinkSubmission $submission): Response
    {
        $context = $this->context($request, 'danbao-general');
        if ($context instanceof Response) return $context;
        abort_unless($context['user']->isAdministrator() || (int) $submission->submitter_id === (int) $context['user']->getKey(), 403);
        abort_unless($submission->status === DanbaoGeneralPlacementLinkSubmission::STATUS_REJECTED, 403);
        $data = $this->linkFields($request, true);
        $imagePaths = $this->storeProductImages($data);
        $oldReviewImage = (string) ($submission->review_image_path ?? '');
        $oldImages = [(string) $submission->product_image_1_path, (string) $submission->product_image_2_path];
        $submission->forceFill(['product_id' => null, 'product_name' => trim((string) $data['product_name']), 'sku' => trim((string) $data['sku']), 'sku_rule' => self::SKU_RULE, 'product_image_1_path' => $imagePaths[0], 'product_image_2_path' => $imagePaths[1], 'own_placement_link' => trim((string) $data['own_placement_link']), 'competitor_link' => trim((string) ($data['competitor_link'] ?? '')) ?: null, 'placement_link' => trim((string) $data['own_placement_link']), 'status' => DanbaoGeneralPlacementLinkSubmission::STATUS_PENDING, 'review_remark' => null, 'reject_reason' => null, 'review_image_path' => null, 'reviewer_id' => null, 'reviewer_name' => null, 'reviewed_at' => null])->save();
        if ($oldReviewImage !== '') Storage::disk('public')->delete($oldReviewImage);
        foreach ($oldImages as $oldImage) if ($oldImage !== '' && ! in_array($oldImage, $imagePaths, true)) Storage::disk('public')->delete($oldImage);

        return redirect()->route('danbao-general.placement-link-submissions.index')->with('success', '链接已重新提交审核。');
    }

    public function operationDestroy(Request $request, DanbaoGeneralPlacementLinkSubmission $submission): Response
    {
        $context = $this->context($request, 'danbao-general');
        if ($context instanceof Response) return $context;
        abort_unless($context['user']->isAdministrator() || (int) $submission->submitter_id === (int) $context['user']->getKey(), 403);
        abort_unless($submission->status === DanbaoGeneralPlacementLinkSubmission::STATUS_PENDING, 403);
        $submission->delete();

        return redirect()->route('danbao-general.placement-link-submissions.index')->with('success', '待审核链接已删除。');
    }

    public function reviewIndex(Request $request): Response|View
    {
        $context = $this->context($request, 'danbao-review');
        if ($context instanceof Response) return $context;
        abort_unless($this->reviewAccess->canReview($context['user']), 403);
        $filters = $this->filters($request);
        $submissionType = in_array((string) $request->query('submission_type'), ['new', 'existing'], true) ? (string) $request->query('submission_type') : '';
        $submissions = DanbaoGeneralPlacementLinkSubmission::query()
            ->when($filters['status'] !== '', fn (Builder $q): Builder => $q->where('status', $filters['status']))
            ->when($submissionType !== '', fn (Builder $q): Builder => $q->where('submission_type', $submissionType))
            ->when($filters['keyword'] !== '', fn (Builder $q): Builder => $q->where(function (Builder $inner) use ($filters): void {
                $inner->where('report_no', 'like', '%'.$filters['keyword'].'%')->orWhere('product_name', 'like', '%'.$filters['keyword'].'%')->orWhere('sku', 'like', '%'.$filters['keyword'].'%')->orWhere('own_placement_link', 'like', '%'.$filters['keyword'].'%')->orWhere('competitor_link', 'like', '%'.$filters['keyword'].'%')->orWhere('submitter_name', 'like', '%'.$filters['keyword'].'%');
            }))
            ->latest('id')->paginate($filters['per_page'])->withQueryString();

        return view('portals.danbao-general.placement-link-reviews.index', [
            ...$context, 'submissions' => $submissions, 'filters' => $filters,
            'statusLabels' => DanbaoGeneralPlacementLinkSubmission::statusLabels(),
        ]);
    }

    public function approve(Request $request, DanbaoGeneralPlacementLinkSubmission $submission): Response
    {
        return $this->review($request, $submission, true);
    }

    public function reject(Request $request, DanbaoGeneralPlacementLinkSubmission $submission): Response
    {
        $data = Validator::make($request->all(), [
            'review_remark' => ['nullable', 'string', 'max:2000'],
            'reject_reason' => ['required', 'string', 'in:infringement,oversized,other'],
            'review_image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
        ], [
            'reject_reason.required' => '请选择驳回理由。',
            'review_image.image' => '驳回图片格式不正确。',
            'review_image.mimes' => '驳回图片仅支持 JPG、PNG、WEBP、GIF 格式。',
            'review_image.max' => '驳回图片不能超过 5MB。',
        ])->validate();
        return $this->review($request, $submission, false, trim((string) $data['review_remark']), $data['review_image'] ?? null, (string) $data['reject_reason']);
    }

    private function review(Request $request, DanbaoGeneralPlacementLinkSubmission $submission, bool $approved, ?string $remark = null, ?UploadedFile $reviewImage = null, ?string $rejectReason = null): Response
    {
        $context = $this->context($request, 'danbao-review');
        if ($context instanceof Response) return $context;
        abort_unless($this->reviewAccess->canReview($context['user']), 403);
        abort_unless($submission->status === DanbaoGeneralPlacementLinkSubmission::STATUS_PENDING, 422, '该链接已经审核。');
        $reviewer = $context['user'];
        if ($approved && (string) $submission->submission_type !== 'existing' && ! $submission->product_id) {
            $product = $this->resolveProduct(['product_name' => $submission->product_name, 'own_placement_link' => $submission->own_placement_link, 'sku' => $submission->sku], [(string) $submission->product_image_1_path, (string) $submission->product_image_2_path], $submission->submitter_id ? (AdminUser::find($submission->submitter_id) ?: $reviewer) : $reviewer);
            $submission->product_id = $product->getKey();
        }
        $reviewImagePath = $reviewImage?->store('danbao-general/placement-link-reviews', 'public');
        $submission->forceFill([
            'status' => $approved ? DanbaoGeneralPlacementLinkSubmission::STATUS_APPROVED : DanbaoGeneralPlacementLinkSubmission::STATUS_REJECTED,
            'review_remark' => $remark, 'reject_reason' => $rejectReason, 'review_image_path' => $reviewImagePath,
            'reviewer_id' => $reviewer->getKey(), 'reviewer_name' => (string) $reviewer->name, 'reviewed_at' => now(),
        ])->save();

        return redirect()->route('danbao-review.placement-link-reviews.index')->with('success', $approved ? '链接审核通过，运营可以投放。' : '链接已驳回。');
    }

    private const SKU_RULE = '团队简称-YYYYMMDD-拼音-属性-包装规格，例如：yunying-20261231-jiadian-black-1pc';

    private function linkFields(Request $request, bool $imagesRequired = false): array
    {
        return Validator::make($request->all(), [
            'product_name' => ['required', 'string', 'max:191'],
            'own_placement_link' => ['required', 'url', 'max:2048'],
            'competitor_link' => ['nullable', 'url', 'max:2048'],
            'sku' => ['required', 'string', 'max:191', function (string $attribute, mixed $value, \Closure $fail): void {
                $skus = preg_split('/[,，;；\\n]+/u', trim((string) $value), -1, PREG_SPLIT_NO_EMPTY);
                foreach ($skus as $sku) {
                    $parts = explode('-', trim((string) $sku));
                    if (count($parts) < 5 || trim($parts[0]) === '' || ! preg_match('/^\d{8}$/', $parts[1]) || collect($parts)->contains(fn (string $part): bool => trim($part) === '')) {
                        $fail('SKU 必须符合“团队简称-YYYYMMDD-拼音-属性-包装规格”的命名规则。');
                        return;
                    }
                }
            }],
            'product_image_1' => [$imagesRequired ? 'required' : 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
            'product_image_2' => [$imagesRequired ? 'required' : 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
        ], [
            'product_name.required' => '请填写品名（中文名）。',
            'own_placement_link.required' => '请填写自己的投放链接。',
            'own_placement_link.url' => '自己的投放链接格式不正确。',
            'competitor_link.url' => '同行链接格式不正确。',
            'sku.required' => '请填写产品 SKU。',
            'product_image_1.required' => '请上传产品主图 1。',
            'product_image_2.required' => '请上传产品主图 2。',
            'product_image_1.image' => '产品主图 1 格式不正确。',
            'product_image_2.image' => '产品主图 2 格式不正确。',
        ])->validate();
    }

    /** @return array{0:string,1:string} */
    private function storeProductImages(array $data): array
    {
        return [
            $data['product_image_1']->store('danbao-general/products', 'public'),
            $data['product_image_2']->store('danbao-general/products', 'public'),
        ];
    }

    private function resolveProduct(array $data, array $imagePaths, AdminUser $user): DanbaoGeneralProduct
    {
        $sku = trim((string) $data['sku']);
        $existing = DanbaoGeneralProduct::query()->whereRaw('LOWER(TRIM(sku)) = ?', [mb_strtolower($sku)])->first();
        if ($existing) return $existing;

        return DanbaoGeneralProduct::query()->create([
            'product_name' => trim((string) $data['product_name']), 'placement_link' => trim((string) $data['own_placement_link']),
            'sku' => $sku, 'sku_rule' => self::SKU_RULE, 'product_images' => $imagePaths,
            'first_submitter_id' => $user->getKey(), 'first_submitter_name' => (string) $user->name,
        ]);
    }

    public function reviewImage(Request $request, DanbaoGeneralPlacementLinkSubmission $submission): Response
    {
        $portalCode = $request->routeIs('danbao-review.*') ? 'danbao-review' : 'danbao-general';
        $context = $this->context($request, $portalCode);
        if ($context instanceof Response) return $context;
        if ($portalCode === 'danbao-review') {
            abort_unless($this->reviewAccess->canReview($context['user']), 403);
        } else {
            abort_unless($context['user']->isAdministrator() || (int) $submission->submitter_id === (int) $context['user']->getKey(), 403);
        }
        $path = (string) ($submission->review_image_path ?? '');
        abort_unless($path !== '' && Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, basename($path));
    }

    public function productImage(Request $request, DanbaoGeneralPlacementLinkSubmission $submission, int $slot): Response
    {
        $portalCode = $request->routeIs('danbao-review.*') ? 'danbao-review' : 'danbao-general';
        $context = $this->context($request, $portalCode);
        if ($context instanceof Response) return $context;
        if ($portalCode === 'danbao-review') {
            abort_unless($this->reviewAccess->canReview($context['user']), 403);
        } else {
            abort_unless($context['user']->isAdministrator() || (int) $submission->submitter_id === (int) $context['user']->getKey(), 403);
        }
        abort_unless(in_array($slot, [1, 2], true), 404);
        $path = (string) $submission->{'product_image_'.$slot.'_path'};
        abort_unless($path !== '' && Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, basename($path));
    }

    public function productSkuIndex(Request $request): Response|View
    {
        $portalCode = $request->routeIs('danbao-review.*') ? 'danbao-review' : 'danbao-general';
        $context = $this->context($request, $portalCode);
        if ($context instanceof Response) return $context;
        if ($portalCode === 'danbao-review') abort_unless($this->reviewAccess->canReview($context['user']), 403);
        $keyword = trim((string) $request->query('keyword', ''));
        $products = DanbaoGeneralProduct::query()->whereHas('submissions', fn (Builder $q): Builder => $q->where('status', DanbaoGeneralPlacementLinkSubmission::STATUS_APPROVED))->withCount('submissions')
            ->when($keyword !== '', fn (Builder $q): Builder => $q->where(fn (Builder $inner): Builder => $inner->where('product_name', 'like', '%'.$keyword.'%')->orWhere('sku', 'like', '%'.$keyword.'%')->orWhere('placement_link', 'like', '%'.$keyword.'%')))
            ->latest('id')->paginate(20)->withQueryString();

        return view('portals.danbao-general.product-skus.index', [...$context, 'products' => $products, 'keyword' => $keyword, 'reviewPortal' => $portalCode === 'danbao-review']);
    }

    private function context(Request $request, string $portalCode): array|Response
    {
        $context = $this->portalEntries->portalContext($request);
        if ($context instanceof Response) return $context;
        abort_unless($context['portal']->code === $portalCode, 404);
        $context['portal']->loadMissing('menus');
        return $context;
    }

    /** @return array{keyword:string,status:string,per_page:int} */
    private function filters(Request $request): array
    {
        $perPage = (int) $request->input('per_page', 20);
        return ['keyword' => trim((string) $request->input('keyword', '')), 'status' => array_key_exists((string) $request->input('status'), DanbaoGeneralPlacementLinkSubmission::statusLabels()) ? (string) $request->input('status') : '', 'per_page' => in_array($perPage, [20, 50, 100], true) ? $perPage : 20];
    }
}
