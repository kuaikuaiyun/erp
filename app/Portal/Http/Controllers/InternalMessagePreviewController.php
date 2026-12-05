<?php

namespace App\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\InternalMessage;
use App\Models\InternalMessageRecipient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class InternalMessagePreviewController extends Controller
{
    private const PAGE_SIZES = [20, 50, 100];

    public function __invoke(Request $request, PortalEntryController $portalEntries): Response
    {
        abort_unless(app()->environment('local', 'testing'), 404);

        $context = $portalEntries->portalContext($request);
        if ($context instanceof Response) {
            return $context;
        }

        app()->setLocale('zh-CN');
        $filters = $request->validate([
            'source' => ['nullable', 'string', 'max:30'],
            'read_state' => ['nullable', Rule::in(['unread', 'read'])],
            'work_state' => ['nullable', Rule::in(['pending', 'completed'])],
            'keyword' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', Rule::in(self::PAGE_SIZES)],
            'page' => ['nullable', 'integer', 'min:1'],
            'message' => ['nullable', 'integer', 'min:1'],
        ], [], __('internal_message_preview.attributes'));

        $userId = $context['user']->getKey();
        $inbox = InternalMessageRecipient::query()->where('recipient_user_id', $userId);
        $detail = isset($filters['message'])
            ? (clone $inbox)->where('internal_message_id', $filters['message'])->whereHas('message')
                ->with(['message.images', 'processedByUser'])->firstOrFail()
            : null;

        $perPage = (int) ($filters['per_page'] ?? 50);
        $filters['keyword'] = trim($filters['keyword'] ?? '');
        $queryParameters = array_filter(
            Arr::only($filters, ['source', 'read_state', 'work_state', 'keyword', 'per_page']),
            static fn ($value): bool => $value !== null && $value !== '',
        );

        $messages = $inbox->whereHas('message', function (Builder $message) use ($filters): void {
            if (($filters['source'] ?? '') !== '') {
                $message->where('sender_portal_code', $filters['source']);
            }

            if ($filters['keyword'] !== '') {
                $pattern = '%'.strtr($filters['keyword'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $message->where(fn (Builder $query) => $query
                    ->whereRaw("title LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("content LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("sender_name LIKE ? ESCAPE '!'", [$pattern]));
            }
        });

        $messages
            ->when(($filters['read_state'] ?? null) === 'unread', fn (Builder $query) => $query->whereNull('read_at'))
            ->when(($filters['read_state'] ?? null) === 'read', fn (Builder $query) => $query->whereNotNull('read_at'))
            ->when(($filters['work_state'] ?? null) === 'pending', fn (Builder $query) => $query->whereNull('processed_at'))
            ->when(($filters['work_state'] ?? null) === 'completed', fn (Builder $query) => $query->whereNotNull('processed_at'));

        $counts = (clone $messages)->toBase()->selectRaw('COUNT(*) AS total, COUNT(read_at) AS read_count, COUNT(processed_at) AS completed')->first();
        $total = (int) $counts->total;
        $page = min((int) ($filters['page'] ?? 1), max(1, (int) ceil($total / $perPage)));
        $recipients = $messages->with('message')->orderByDesc('id')
            ->paginate($perPage, page: $page, total: $total)->appends($queryParameters);

        $sources = InternalMessage::query()
            ->whereHas('recipients', fn (Builder $query) => $query->where('recipient_user_id', $userId))
            ->select('sender_portal_code')->selectRaw('MAX(sender_portal_name) AS source_name')
            ->groupBy('sender_portal_code')->orderBy('source_name')->pluck('source_name', 'sender_portal_code');

        return response()->view('portal.internal-messages.preview', [
            ...$context,
            'recipients' => $recipients,
            'detail' => $detail,
            'filters' => $queryParameters,
            'pageSizes' => self::PAGE_SIZES,
            'sources' => $sources,
            'stats' => [
                'total' => $total,
                'unread' => $total - (int) $counts->read_count,
                'read' => (int) $counts->read_count,
                'pending' => $total - (int) $counts->completed,
                'completed' => (int) $counts->completed,
            ],
        ])->header('Cache-Control', 'private, no-store');
    }
}
