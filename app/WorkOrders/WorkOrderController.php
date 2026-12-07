<?php

namespace App\WorkOrders;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use Encore\Admin\Facades\Admin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class WorkOrderController extends Controller
{
    public function __construct(private WorkOrderClient $client, private WorkOrderFiles $files) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->user();
        $administrator = $user->isAdministrator();
        $input = $request->validate(['keyword' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1|max:1000000']);
        $keyword = trim((string) ($input['keyword'] ?? ''));
        $query = $this->visibleOrders($user)->orderByDesc('id');
        if ($keyword !== '') {
            $query->where(function (Builder $filters) use ($administrator, $keyword): void {
                $filters->where('title', 'like', '%'.$keyword.'%')
                    ->orWhere('remote_number', 'like', '%'.$keyword.'%')->orWhere('source_id', $keyword);
                if ($administrator) {
                    $filters->orWhere('requester_name', 'like', '%'.$keyword.'%');
                }
            });
        }
        $orders = $query->paginate(20);
        $unavailable = false;
        if ($request->boolean('refresh') && $orders->getCollection()->contains(fn (WorkOrder $order) => $order->remote_id)) {
            try {
                $remote = $this->client->list([
                    ...($administrator ? [] : ['requesterId' => WorkOrder::requesterId((int) $user->getKey())]),
                    'page' => $orders->currentPage(), 'pageSize' => $orders->perPage(),
                    ...($keyword === '' ? [] : ['keyword' => $keyword]),
                ]);
                $matches = collect($remote['items'] ?? [])->filter(fn ($ticket) => is_array($ticket))->keyBy('sourceTicketId');
                foreach ($orders as $order) {
                    $ticket = $matches->get($order->source_id);
                    if ($ticket && $order->remote_id && (int) $order->remote_id === ($ticket['id'] ?? null)
                        && ($ticket['requesterId'] ?? null) === WorkOrder::requesterId((int) $order->owner_id)) {
                        $this->updateSnapshot($order, $ticket);
                    }
                }
            } catch (RemoteWorkOrderException) {
                $unavailable = true;
            }
        }

        $orders->getCollection()->load(['events' => fn ($events) => $events->where('kind', 'create')]);

        return $this->json([
            'items' => $orders->getCollection()->map(fn (WorkOrder $order) => [
                ...$this->summary($order),
                ...($administrator ? ['requesterName' => $order->requester_name] : []),
            ])->values(),
            'page' => $orders->currentPage(),
            'pages' => $orders->lastPage(),
            'unavailable' => $unavailable,
        ]);
    }

    public function badge(): JsonResponse
    {
        $count = WorkOrder::query()->where('owner_id', $this->user()->getKey())->whereNotNull('submission_id')->count();

        return $this->json(['count' => $count]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->user();
        $input = $request->validate([
            'request_id' => 'required|uuid',
            'title' => 'required|string|max:160',
            'description' => 'required|string|max:8000',
            'priority' => ['nullable', Rule::in(WorkOrder::PRIORITIES)],
            'ticket_type' => ['required', Rule::in(WorkOrder::TICKET_TYPES)],
            ...$this->fileRules(),
        ], $this->validationMessages());
        $source = 'erp-'.hash('sha256', $user->getKey().':'.strtolower($input['request_id']));
        if ($order = WorkOrder::query()->where('owner_id', $user->getKey())->where('source_id', $source)->first()) {
            return $this->json(['id' => $order->getKey()], 202);
        }

        $priority = $input['priority'] ?? 'low';
        $description = $this->processorDescription($input['description'], $priority, $input['ticket_type']);
        if (strlen(mb_convert_encoding($description, 'UTF-16LE', 'UTF-8')) > 16000) {
            throw ValidationException::withMessages(['description' => __('work_orders.validation.processor_length')]);
        }

        $name = Str::limit(trim((string) $user->name) ?: $user->username, 100, '');
        $files = $this->files->stage($request->file('attachments', []));
        $committed = false;
        try {
            $order = DB::transaction(function () use ($user, $name, $source, $input, $files, $priority, $description): WorkOrder {
                $order = WorkOrder::query()->createOrFirst(['source_id' => $source], [
                    'owner_id' => $user->getKey(), 'requester_name' => $name,
                    'title' => $input['title'], 'description' => $input['description'],
                    'priority' => $priority, 'ticket_type' => $input['ticket_type'],
                ]);
                if ($order->wasRecentlyCreated) {
                    $this->queue($order, 'create:'.$source, 'create', [
                        'sourceTicketId' => $source,
                        'requesterId' => WorkOrder::requesterId((int) $user->getKey()),
                        'requesterName' => $name,
                        'title' => $order->title,
                        'description' => $description,
                        'requestedAt' => $order->created_at->toIso8601String(),
                    ], $files);
                }

                return $order;
            });
            $committed = $order->wasRecentlyCreated;
        } finally {
            if (! $committed) {
                $this->files->delete($files);
            }
        }
        abort_unless((int) $order->owner_id === (int) $user->getKey(), 404);

        return $this->json(['id' => $order->getKey()], 202);
    }

    public function show(int $order): JsonResponse
    {
        $user = $this->user();
        $ticket = $this->visibleOrders($user)->findOrFail($order);
        $isOwner = (int) $ticket->owner_id === (int) $user->getKey();
        $history = [];
        $error = null;
        if ($ticket->remote_id) {
            try {
                $history = $this->client->timeline($ticket);
                $this->updateSnapshot($ticket, $history['ticket']);
                if ($ticket->priority !== null && $ticket->ticket_type !== null) {
                    $sentDescription = $this->processorDescription($ticket->description, $ticket->priority, $ticket->ticket_type);
                    foreach ($history['items'] as &$item) {
                        if (($item['kind'] ?? null) === 'created' && ($item['text'] ?? null) === $sentDescription) {
                            $item['text'] = $ticket->description;
                            break;
                        }
                    }
                    unset($item);
                }
            } catch (RemoteWorkOrderException $exception) {
                $error = __('work_orders.errors.'.$exception->reason);
            }
        }

        $deliveries = $ticket->events()->whereIn('kind', ['create', 'review'])->latest('id')->limit(10)->get();
        $review = $ticket->submission_id
            ? $ticket->events()->where('event_key', WorkOrderEvent::reviewKey($ticket, $ticket->submission_id))->first()
            : null;

        return $this->json([
            'ticket' => [
                ...$this->summary($ticket),
                'description' => $ticket->description,
                'requesterName' => $ticket->requester_name,
                'estimatedMinutes' => data_get($history, 'ticket.estimatedMinutes'),
                'dueAt' => data_get($history, 'ticket.dueAt'),
            ],
            'items' => $history['items'] ?? [],
            'error' => $error,
            'canReview' => $isOwner && $error === null && $ticket->remote_status === 'inReview' && $ticket->submission_id && ! $review,
            'submissionId' => $ticket->submission_id,
            'deliveries' => $deliveries->filter(fn (WorkOrderEvent $event) => $event->state !== 'sent')->map(fn (WorkOrderEvent $event) => [
                'id' => $event->getKey(), 'kind' => $event->kind, 'state' => $event->state,
                'error' => $event->error_code ? __('work_orders.errors.'.$event->error_code) : null,
                'canRetry' => $isOwner && $this->canRetry($event),
            ])->values(),
        ]);
    }

    public function review(Request $request, int $order): JsonResponse
    {
        $ticket = $this->owned($order);
        $input = $request->validate([
            'submission_id' => 'required|uuid',
            'decision' => ['required', Rule::in(['approved', 'returned'])],
            'reason' => 'nullable|required_if:decision,returned|string|max:8000',
            'reason_type' => ['nullable', Rule::in(['rework', 'scopeChange'])],
            ...$this->fileRules(),
        ], $this->validationMessages());
        $key = WorkOrderEvent::reviewKey($ticket, $input['submission_id']);
        if ($ticket->events()->where('event_key', $key)->exists()) {
            return $this->json(['id' => $ticket->getKey()], 202);
        }

        $files = $this->files->stage($request->file('attachments', []));
        $committed = false;
        try {
            $committed = DB::transaction(function () use ($ticket, $key, $input, $files): bool {
                $locked = WorkOrder::query()->lockForUpdate()->findOrFail($ticket->getKey());
                if ($locked->events()->where('event_key', $key)->exists()) {
                    return false;
                }
                abort_unless($locked->remote_id && $locked->remote_status === 'inReview'
                    && $locked->submission_id === $input['submission_id'], 409, __('work_orders.errors.stale_review'));
                $this->queue($locked, $key, 'review', [
                    'eventId' => (string) Str::uuid(),
                    'submissionId' => $input['submission_id'],
                    'reviewerName' => Str::limit(trim((string) $this->user()->name) ?: $this->user()->username, 100, ''),
                    'decision' => $input['decision'],
                    ...($input['decision'] === 'returned' ? [
                        'reason' => $input['reason'], 'reasonType' => $input['reason_type'] ?? 'rework',
                    ] : []),
                ], $files);

                return true;
            });
        } finally {
            if (! $committed) {
                $this->files->delete($files);
            }
        }

        return $this->json(['id' => $ticket->getKey()], 202);
    }

    public function retry(int $order, int $event): JsonResponse
    {
        $ticket = $this->owned($order);
        DB::transaction(function () use ($ticket, $event): void {
            $delivery = $ticket->events()->lockForUpdate()->findOrFail($event);
            abort_unless($this->canRetry($delivery), 409, __('work_orders.errors.rejected'));
            $delivery->update(['state' => 'pending', 'attempts' => 0, 'available_at' => now(), 'error_code' => null]);
        });

        return $this->json(['id' => $ticket->getKey()], 202);
    }

    public function image(int $order, int $event, string $file): Response
    {
        $ticket = $this->visibleOrders($this->user())->findOrFail($order);
        abort_unless($ticket->remote_id && $event >= 1, 404);
        try {
            $page = $this->client->history($ticket, $event - 1, 1);
            $item = $page['items'][0] ?? [];
            abort_unless(($item['id'] ?? null) === $event
                && collect($item['attachments'] ?? [])->contains(fn ($attachment) => ($attachment['id'] ?? null) === $file), 404);
            $image = $this->client->image($file);
        } catch (RemoteWorkOrderException $exception) {
            abort($exception->reason === 'not_found' ? 404 : 502, __('work_orders.errors.'.$exception->reason));
        }

        return response($image->body(), 200, [
            'Content-Type' => $image->header('Content-Type'),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function user(): AdminUser
    {
        abort_unless(config('work_orders.enabled'), 404);
        $user = Admin::user();
        abort_unless($user instanceof AdminUser && (int) $user->status === AdminUser::STATUS_ACTIVE,
            403, __('work_orders.errors.forbidden'));

        return $user;
    }

    private function visibleOrders(AdminUser $user): Builder
    {
        $query = WorkOrder::query();

        return $user->isAdministrator() ? $query : $query->where('owner_id', $user->getKey());
    }

    private function owned(int $order): WorkOrder
    {
        return WorkOrder::query()->where('owner_id', $this->user()->getKey())->findOrFail($order);
    }

    private function queue(WorkOrder $order, string $key, string $kind, array $request, array $files): void
    {
        $order->events()->create([
            'event_key' => $key, 'kind' => $kind, 'state' => 'pending',
            'payload' => ['request' => $request, 'files' => $files], 'available_at' => now(),
        ]);
    }

    private function updateSnapshot(WorkOrder $order, array $data): void
    {
        DB::transaction(function () use ($order, $data): void {
            WorkOrder::query()->lockForUpdate()->findOrFail($order->getKey())->applyRemoteSnapshot($data);
        });
        $order->refresh();
    }

    private function summary(WorkOrder $order): array
    {
        $create = $order->relationLoaded('events') ? $order->events->first() : $order->events()->where('kind', 'create')->first();

        return [
            'id' => $order->getKey(), 'title' => $order->title, 'number' => $order->remote_number,
            'status' => $order->remote_status, 'deliveryState' => $create?->state,
            'priority' => $order->priority, 'ticketType' => $order->ticket_type,
            'requestedAt' => $order->created_at->toIso8601String(),
        ];
    }

    private function processorDescription(string $description, string $priority, string $type): string
    {
        return __('work_orders.processor_classification', [
            'priority' => __('work_orders.priorities.'.$priority, [], 'zh-CN'),
            'type' => __('work_orders.ticket_types.'.$type, [], 'zh-CN'),
        ], 'zh-CN')."\n\n".$description;
    }

    private function canRetry(WorkOrderEvent $event): bool
    {
        return $event->state === 'failed'
            && ! in_array($event->error_code, ['stale_review', 'duplicate_conflict', 'file_missing', 'rejected'], true);
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'private, no-store']);
    }

    private function fileRules(): array
    {
        return ['attachments' => 'nullable|array|max:6', 'attachments.*' => 'required|file|max:5120|mimetypes:'.implode(',', WorkOrderClient::IMAGE_TYPES)];
    }

    private function validationMessages(): array
    {
        return [
            'required' => __('work_orders.validation.required'),
            'ticket_type.required' => __('work_orders.validation.ticket_type'),
            'priority.in' => __('work_orders.validation.invalid'),
            'ticket_type.in' => __('work_orders.validation.invalid'),
            'required_if' => __('work_orders.validation.reason'),
            'max' => __('work_orders.validation.invalid'),
            'attachments.max' => __('work_orders.validation.file_count'),
            'attachments.*.max' => __('work_orders.validation.file_size'),
            'attachments.*.mimetypes' => __('work_orders.validation.file_type'),
        ];
    }
}
