<?php

namespace App\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\AiProductListingTask;
use App\Models\Department;
use App\Models\InternalMessage;
use App\Models\InternalMessageImage;
use App\Models\InternalMessageRecipient;
use App\Models\Portal;
use App\Portal\Services\PortalDomainService;
use App\Services\AiProductListingPushService;
use App\Services\DanbaoProductAssignments;
use App\Services\InternalMessageProcessingService;
use App\Services\InternalMessageAuthorizationService;
use Encore\Admin\Facades\Admin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class MessageCenterController extends Controller
{
    private const TABS = ['unread', 'read', 'pending', 'processed'];
    private const STORE_ALERT_POPUP_LIMIT = 500;

    public function __construct(private readonly InternalMessageAuthorizationService $authorization)
    {
    }

    public function index(Request $request, PortalDomainService $domains, AiProductListingPushService $listing): Response
    {
        $user = $this->user();
        $input = $request->validate([
            'tab' => ['nullable', Rule::in([...self::TABS, 'all', 'sent'])],
            'keyword' => ['nullable', 'string', 'max:100'],
            'source' => ['nullable', 'string', 'max:30'],
            'message' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', Rule::in([20, 50, 100])],
        ], [], __('message_center.attributes'));
        $tab = $input['tab'] ?? 'all';
        $keyword = trim($input['keyword'] ?? '');
        $filters = array_merge(['tab' => $tab], array_intersect_key($input, array_flip(['keyword', 'source', 'per_page'])));
        $sent = $tab === 'sent';
        $inbox = $this->inbox($user);
        $outbox = InternalMessage::query()->where('sender_user_id', $user->getKey());
        $sourceQuery = $sent ? clone $outbox : InternalMessage::query()->whereHas('recipients',
            fn (Builder $query) => $query->where('recipient_user_id', $user->getKey()));
        $sources = $sourceQuery->select('sender_portal_code')->selectRaw('MAX(sender_portal_name) AS source_name')
            ->groupBy('sender_portal_code')->orderBy('source_name')->pluck('source_name', 'sender_portal_code');
        $source = $input['source'] ?? null;
        $pattern = '%'.strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $search = static fn (Builder $query) => $query->where(fn (Builder $text) => $text
            ->whereRaw("title LIKE ? ESCAPE '!'", [$pattern])
            ->orWhereRaw("sender_name LIKE ? ESCAPE '!'", [$pattern])
            ->orWhereRaw("content LIKE ? ESCAPE '!'", [$pattern]));

        if ($sent) {
            $records = (clone $outbox)->when($keyword !== '', $search)
                ->when($source !== null, fn (Builder $query) => $query->where('sender_portal_code', $source))->orderByDesc('id')
                ->withCount(['recipients', 'recipients as read_count' => fn (Builder $query) => $query->whereNotNull('read_at')]);
            $detail = isset($input['message']) ? $outbox->with(['images', 'recipients.recipientUser'])->findOrFail($input['message']) : null;
            $receipt = null;
        } else {
            $records = $this->tab(clone $inbox, $tab)->when($keyword !== '', fn (Builder $query) => $query->whereHas('message', $search))
                ->when($source !== null, fn (Builder $query) => $query->whereHas('message', fn (Builder $message) => $message->where('sender_portal_code', $source)))
                ->with('message')->orderByDesc('id');
            $receipt = isset($input['message']) ? $inbox->with('message.images')
                ->where('internal_message_id', $input['message'])->firstOrFail() : null;
            $detail = $receipt?->message;
        }

        $businessUrl = null;
        $assignees = collect();
        $canProcess = false;
        $listingAction = null;
        if ($receipt && ! $detail->isNotice()) {
            if ($detail->kind === InternalMessage::KIND_ABNORMAL_ORDER) {
                $businessUrl = $domains->portalUrl('yunying', '/abnormal-orders?order_id='.(int) $detail->logistics_order_id);
            } elseif ($receipt->processed_at === null) {
                $receipt->load(['managerListingTask', 'assigneeListingTask.product']);
                $manager = $receipt->managerListingTask;
                $assigned = $receipt->assigneeListingTask;

                if ($manager?->status === AiProductListingTask::STATUS_PENDING_ASSIGNMENT) {
                    $listingAction = 'assign';
                    if ((int) $manager->manager_user_id === (int) $user->getKey() || $user->isAdministrator()) {
                        $assignees = $listing->eligibleAssignees($manager);
                    }
                } elseif ($assigned && $assigned->status !== AiProductListingTask::STATUS_PROCESSED) {
                    $listingAction = 'publish';
                    if ($productCode = $assigned->product?->product_code) {
                        $businessUrl = DanbaoProductAssignments::applies($assigned->product)
                            ? DanbaoProductAssignments::libraryUrl($assigned->product)
                            : $domains->portalUrl('yunying', route('operation.ai-product-library.index', ['keyword' => $productCode], false));
                    }
                } else {
                    $canProcess = true;
                }
            }
        }

        return response()->view('message-center.index', [
            'user' => $user, 'tab' => $tab, 'keyword' => $keyword, 'filters' => $filters, 'sent' => $sent, 'sources' => $sources,
            'records' => $records->paginate((int) ($input['per_page'] ?? 50))->appends($filters),
            'detail' => $detail, 'receipt' => $receipt, 'businessUrl' => $businessUrl,
            'assignees' => $assignees, 'canProcess' => $canProcess, 'listingAction' => $listingAction,
            'tabs' => ['all', ...self::TABS, 'sent'],
            'returnUrl' => $domains->isMainRequest($request) ? $domains->mainAdminUrl() : '/',
            'inDialog' => $request->header('X-Message-Center') === 'dialog',
        ])->header('Cache-Control', 'private, no-store');
    }

    public function feed(Request $request): JsonResponse
    {
        $user = $this->user();
        $inbox = $this->inbox($user);
        $input = $request->validate(['tab' => ['nullable', Rule::in(self::TABS)]]);
        $tab = $input['tab'] ?? 'unread';
        $unread = $this->tab(clone $inbox, 'unread');
        $popups = (clone $unread)->whereHas('message', fn (Builder $query) => $query
            ->where('popup', true)->whereNull('order_alert_store_id'))
            ->with('message.images')->latest('id')->limit(30)->get()
            ->map(fn (InternalMessageRecipient $receipt) => $this->summary($receipt, 'unread') + [
                'content' => $receipt->message->content,
                'images' => $receipt->message->images->map(fn (InternalMessageImage $image) => [
                    'url' => route('message-center.image', [$receipt->message, $image], false),
                    'name' => $image->original_name,
                ])->values(),
            ]);
        $storeAlerts = $this->storeOrderAlertPopup(clone $unread);
        if ($storeAlerts !== null) {
            $popups->push($storeAlerts);
        }

        return response()->json([
            'unread' => (clone $unread)->count(),
            'canSend' => $this->authorization->canSend($user),
            'items' => $this->tab($inbox, $tab)->with('message')->latest('id')->limit(10)->get()
                ->map(fn (InternalMessageRecipient $receipt) => $this->summary($receipt, $tab)),
            'popups' => $popups,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function storeOrderAlertPopup(Builder $unread): ?array
    {
        $receipts = $unread->whereHas('message', fn (Builder $query) => $query
            ->whereHas('orderAlertStore', fn (Builder $store) => $store->where('order_alert', true)))
            ->with('message.orderAlertStore:id,shop_name')->latest('id')->limit(self::STORE_ALERT_POPUP_LIMIT)->get()
            ->filter(fn (InternalMessageRecipient $receipt) => $receipt->message?->orderAlertStore !== null);
        if ($receipts->isEmpty()) {
            return null;
        }

        $firstMessage = $receipts->first()->message;
        $shops = $receipts->map(fn (InternalMessageRecipient $receipt) => $receipt->message->orderAlertStore)
            ->unique('id')
            ->map(fn ($store) => __('assistant.domain_stores.order_alert.popup_shop', ['name' => $store->shop_name]))
            ->implode(__('assistant.domain_stores.order_alert.popup_separator'));

        return [
            'id' => 'assistant-store-order-alerts',
            'title' => __('assistant.domain_stores.order_alert.notice_title'),
            'sender' => $firstMessage->sender_name,
            'date' => $firstMessage->published_at?->timezone('Asia/Shanghai')->format('Y-m-d H:i'),
            'content' => __('assistant.domain_stores.order_alert.popup_body', ['shops' => $shops]),
            'images' => [],
            'readUrl' => route('message-center.store-order-alerts.read', [], false),
            'messageIds' => $receipts->pluck('internal_message_id')->values(),
        ];
    }

    public function recipients(): JsonResponse
    {
        abort_unless($this->authorization->canSend($this->user()), 403);

        $departments = Department::business()->orderBy('sort')->orderBy('name')->with([
            'departmentMembers' => fn ($query) => $query->where('status', AdminUser::STATUS_ACTIVE)->orderBy('name')->orderBy('username'),
        ])->get();

        return response()->json($departments->map(fn (Department $department) => [
            'id' => $department->getKey(),
            'parent' => $department->parent_id,
            'name' => $department->name,
            'members' => $department->departmentMembers->map(fn (AdminUser $user) => [
                'id' => $user->getKey(), 'name' => $user->name, 'username' => $user->username,
            ])->values(),
        ]))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, PortalDomainService $domains): JsonResponse
    {
        $sender = $this->user();
        abort_unless($this->authorization->canSend($sender), 403);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'content' => ['nullable', 'required_without:images', 'string', 'max:10000'],
            'images' => ['nullable', 'array', 'max:6'],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'popup' => ['required', 'boolean'],
            'recipient_ids' => ['required', 'array', 'min:1'],
            'recipient_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ], [
            'content.required_without' => __('message_center.content_or_images'),
            'images.max' => __('message_center.image_limit'),
            'images.*.max' => __('message_center.image_size'),
            'images.*.mimes' => __('message_center.image_type'),
            'images.*.image' => __('message_center.image_type'),
        ], __('message_center.attributes'));

        $portal = $domains->portalForRequest($request);
        $paths = [];
        try {
            $this->deliverNotice($data, $sender, $portal, $paths);
        } catch (\Throwable $error) {
            if ($paths !== []) {
                Storage::disk('local')->delete($paths);
            }
            throw $error;
        }

        return response()->json(['message' => __('message_center.sent_success', ['count' => count($data['recipient_ids'])])], 201);
    }

    private function deliverNotice(array $data, AdminUser $sender, ?Portal $portal, array &$paths): void
    {
        $disk = Storage::disk('local');
        DB::connection((new InternalMessage)->getConnectionName())->transaction(function () use ($data, $sender, $portal, $disk, &$paths): void {
            $recipients = AdminUser::query()->whereKey($data['recipient_ids'])->where('status', AdminUser::STATUS_ACTIVE)
                ->whereHas('departments')->orderBy('id')->lockForUpdate()->pluck('id');
            if ($recipients->count() !== count($data['recipient_ids'])) {
                throw ValidationException::withMessages(['recipient_ids' => __('message_center.invalid_recipients')]);
            }

            $message = InternalMessage::query()->create([
                'title' => $data['title'], 'content' => $data['content'] ?? null, 'kind' => InternalMessage::KIND_NOTICE,
                'popup' => $data['popup'], 'sender_user_id' => $sender->getKey(),
                'sender_name' => $sender->name ?: $sender->username,
                'sender_portal_code' => $portal?->code ?? 'admin',
                'sender_portal_name' => $portal?->name ?? __('message_center.admin'),
                'published_at' => now(),
            ]);
            $now = now();
            InternalMessageRecipient::query()->insert($recipients->map(fn ($id) => [
                'internal_message_id' => $message->getKey(), 'recipient_user_id' => $id,
                'created_at' => $now, 'updated_at' => $now,
            ])->all());
            $directory = InternalMessageImage::NOTICE_UPLOAD_DIRECTORY.'/'.now()->format('Y/m');
            foreach (array_values($data['images'] ?? []) as $position => $image) {
                $filename = Str::uuid().'.'.$image->extension();
                $paths[] = $directory.'/'.$filename;
                if ($disk->putFileAs($directory, $image, $filename) === false) {
                    throw ValidationException::withMessages(['images' => __('message_center.image_upload_failed')]);
                }
                $message->images()->create([
                    'path' => $directory.'/'.$filename,
                    'original_name' => Str::substr($image->getClientOriginalName(), 0, 255),
                    'mime_type' => $image->getMimeType(),
                    'sort' => $position,
                ]);
            }
        });
    }

    public function read(Request $request, int $message): Response
    {
        $receipt = $this->inbox($this->user())->where('internal_message_id', $message)->firstOrFail();
        InternalMessageRecipient::query()->whereKey($receipt->getKey())->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }

    public function readStoreOrderAlerts(Request $request): JsonResponse
    {
        $user = $this->user();
        $data = $request->validate([
            'message_ids' => ['required', 'array', 'list', 'max:'.self::STORE_ALERT_POPUP_LIMIT],
            'message_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);
        $this->tab($this->inbox($user), 'unread')
            ->whereIntegerInRaw('internal_message_id', $data['message_ids'])
            ->whereHas('message', fn (Builder $query) => $query->whereNotNull('order_alert_store_id'))
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function process(Request $request, InternalMessage $message, InternalMessageProcessingService $processing): Response
    {
        $processing->complete($message, $this->user());

        return $this->actionResponse($request, 'processed_success');
    }

    public function assign(Request $request, int $message, AiProductListingPushService $listing): Response
    {
        $user = $this->user();
        $receipt = $this->inbox($user)->where('internal_message_id', $message)->firstOrFail();
        $task = $receipt->managerListingTask()->firstOrFail();
        abort_unless((int) $task->manager_user_id === (int) $user->getKey() || $user->isAdministrator(), 403);
        $data = $request->validate(['assignee_id' => ['required', 'string', 'max:30']],
            [], ['assignee_id' => __('message_center.choose_assignee')]);
        if ($data['assignee_id'] === 'all') {
            $listing->assignAll($task, $user);
        } else {
            if (! ctype_digit($data['assignee_id'])) {
                throw ValidationException::withMessages(['assignee_id' => __('message_center.choose_assignee')]);
            }
            $assignee = AdminUser::query()->findOrFail((int) $data['assignee_id']);
            $listing->assign($task, $assignee, $user);
        }

        return $this->actionResponse($request, 'assignment_success');
    }

    private function actionResponse(Request $request, string $key): Response
    {
        $message = __('message_center.'.$key);

        return $request->expectsJson() ? response()->json(['ok' => true, 'message' => $message]) : back()->with('message_center_success', $message);
    }

    public function image(int $message, int $image): Response
    {
        $user = $this->user();
        $attachment = InternalMessageImage::query()->where('internal_message_id', $message)->whereKey($image)
            ->whereHas('message', fn (Builder $query) => $query->where(fn (Builder $owner) => $owner
                ->where('sender_user_id', $user->getKey())
                ->orWhereHas('recipients', fn (Builder $receipts) => $receipts->where('recipient_user_id', $user->getKey()))))
            ->firstOrFail();
        $disk = Storage::disk($attachment->storageDisk());
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->response($attachment->path, headers: ['Cache-Control' => 'private, no-store']);
    }

    private function user(): AdminUser
    {
        app()->setLocale('zh-CN');
        $user = Admin::user();
        abort_unless($user instanceof AdminUser && (int) $user->status === AdminUser::STATUS_ACTIVE, 403);

        return $user;
    }

    private function inbox(AdminUser $user): Builder
    {
        return InternalMessageRecipient::query()->where('recipient_user_id', $user->getKey())->whereHas('message');
    }

    private function tab(Builder $query, string $tab): Builder
    {
        if ($tab === 'unread' || $tab === 'read') {
            return $tab === 'unread' ? $query->whereNull('read_at') : $query->whereNotNull('read_at');
        }
        if ($tab === 'pending' || $tab === 'processed') {
            $query->whereHas('message', fn (Builder $message) => $message->actionable());

            return $tab === 'pending' ? $query->whereNull('processed_at') : $query->whereNotNull('processed_at');
        }

        return $query;
    }

    private function summary(InternalMessageRecipient $receipt, string $tab): array
    {
        $message = $receipt->message;

        return [
            'id' => $message->getKey(), 'title' => $message->title,
            'sender' => $message->sender_name, 'date' => $message->published_at?->timezone('Asia/Shanghai')->format('Y-m-d H:i'),
            'url' => route('message-center.index', ['tab' => $tab, 'message' => $message->getKey()], false),
            'readUrl' => route('message-center.read', $message, false),
            'excerpt' => Str::limit($message->content ?? '', 75),
        ];
    }
}
