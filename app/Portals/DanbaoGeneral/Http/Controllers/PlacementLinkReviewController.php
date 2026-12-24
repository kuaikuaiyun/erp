<?php

namespace App\Portals\DanbaoGeneral\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\DanbaoGeneralPlacementLinkSubmission;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\AiProducts\AiProductAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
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

    public function operationIndex(Request $request): Response|View
    {
        $context = $this->context($request, 'danbao-general');
        if ($context instanceof Response) return $context;
        $filters = $this->filters($request);
        $submissions = DanbaoGeneralPlacementLinkSubmission::query()
            ->when(! $context['user']->isAdministrator(), fn (Builder $q): Builder => $q->where('submitter_id', $context['user']->getKey()))
            ->when($filters['status'] !== '', fn (Builder $q): Builder => $q->where('status', $filters['status']))
            ->when($filters['keyword'] !== '', fn (Builder $q): Builder => $q->where(function (Builder $inner) use ($filters): void {
                $inner->where('report_no', 'like', '%'.$filters['keyword'].'%')
                    ->orWhere('product_name', 'like', '%'.$filters['keyword'].'%')
                    ->orWhere('own_placement_link', 'like', '%'.$filters['keyword'].'%')
                    ->orWhere('competitor_link', 'like', '%'.$filters['keyword'].'%');
            }))
            ->latest('id')->paginate($filters['per_page'])->withQueryString();

        return view('portals.danbao-general.placement-link-submissions.index', [
            ...$context, 'submissions' => $submissions, 'filters' => $filters,
            'statusLabels' => DanbaoGeneralPlacementLinkSubmission::statusLabels(),
        ]);
    }

    public function operationStore(Request $request): Response
    {
        $context = $this->context($request, 'danbao-general');
        if ($context instanceof Response) return $context;
        $data = $this->linkFields($request);
        /** @var AdminUser $user */
        $user = $context['user'];
        $department = app(AiProductAccessService::class)->primaryDepartment($user);
        $submission = DB::connection(config('admin.database.connection') ?: config('database.default'))->transaction(function () use ($data, $user, $department): DanbaoGeneralPlacementLinkSubmission {
            $row = DanbaoGeneralPlacementLinkSubmission::query()->create([
                'report_no' => 'DB-TMP-'.uniqid(), 'product_name' => trim((string) $data['product_name']),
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
        $data = $this->linkFields($request);
        $oldReviewImage = (string) ($submission->review_image_path ?? '');
        $submission->forceFill(['product_name' => trim((string) $data['product_name']), 'own_placement_link' => trim((string) $data['own_placement_link']), 'competitor_link' => trim((string) ($data['competitor_link'] ?? '')) ?: null, 'placement_link' => trim((string) $data['own_placement_link']), 'status' => DanbaoGeneralPlacementLinkSubmission::STATUS_PENDING, 'review_remark' => null, 'reject_reason' => null, 'review_image_path' => null, 'reviewer_id' => null, 'reviewer_name' => null, 'reviewed_at' => null])->save();
        if ($oldReviewImage !== '') Storage::disk('public')->delete($oldReviewImage);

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
        $submissions = DanbaoGeneralPlacementLinkSubmission::query()
            ->when($filters['status'] !== '', fn (Builder $q): Builder => $q->where('status', $filters['status']))
            ->when($filters['keyword'] !== '', fn (Builder $q): Builder => $q->where(function (Builder $inner) use ($filters): void {
                $inner->where('report_no', 'like', '%'.$filters['keyword'].'%')->orWhere('product_name', 'like', '%'.$filters['keyword'].'%')->orWhere('own_placement_link', 'like', '%'.$filters['keyword'].'%')->orWhere('competitor_link', 'like', '%'.$filters['keyword'].'%')->orWhere('submitter_name', 'like', '%'.$filters['keyword'].'%');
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
        $reviewImagePath = $reviewImage?->store('danbao-general/placement-link-reviews', 'public');
        $submission->forceFill([
            'status' => $approved ? DanbaoGeneralPlacementLinkSubmission::STATUS_APPROVED : DanbaoGeneralPlacementLinkSubmission::STATUS_REJECTED,
            'review_remark' => $remark, 'reject_reason' => $rejectReason, 'review_image_path' => $reviewImagePath,
            'reviewer_id' => $reviewer->getKey(), 'reviewer_name' => (string) $reviewer->name, 'reviewed_at' => now(),
        ])->save();

        return redirect()->route('danbao-review.placement-link-reviews.index')->with('success', $approved ? '链接审核通过，运营可以投放。' : '链接已驳回。');
    }

    private function linkFields(Request $request): array
    {
        return Validator::make($request->all(), [
            'product_name' => ['required', 'string', 'max:191'],
            'own_placement_link' => ['required', 'url', 'max:2048'],
            'competitor_link' => ['nullable', 'url', 'max:2048'],
        ], [
            'product_name.required' => '请填写品名（中文名）。',
            'own_placement_link.required' => '请填写自己的投放链接。',
            'own_placement_link.url' => '自己的投放链接格式不正确。',
            'competitor_link.url' => '同行链接格式不正确。',
        ])->validate();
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
