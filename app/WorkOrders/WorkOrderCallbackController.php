<?php

namespace App\WorkOrders;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class WorkOrderCallbackController
{
    public function __invoke(Request $request): Response
    {
        abort_unless(config('work_orders.enabled'), 404);
        $request->headers->set('Accept', 'application/json');
        abort_if(app()->isProduction() && ! $request->isSecure(), 403, __('work_orders.errors.https'));
        $secret = (string) config('work_orders.callback_token');
        abort_unless(strlen($secret) >= 24 && ! hash_equals($secret, (string) config('work_orders.token')),
            503, __('work_orders.errors.not_configured'));
        abort_unless(hash_equals($secret, (string) $request->bearerToken()),
            401, __('work_orders.errors.forbidden'), ['WWW-Authenticate' => 'Bearer']);

        $data = $request->validate([
            'eventId' => ['required', 'string', 'max:100', 'regex:/^[\w.:-]+$/D'],
            'type' => ['required', Rule::in(['estimate.confirmed', 'estimate.updated', 'result.submitted'])],
            'sourceTicketId' => ['required', 'string', 'regex:/^erp-[a-f\d]{64}$/D'],
            'ticketId' => 'required|integer|min:1',
            'ticketNumber' => 'required|string|max:80',
            'occurredAt' => ['required', 'date', 'regex:/^\d{4}-\d\d-\d\dT.+(?:Z|[+-]\d\d:\d\d)$/D'],
            'estimatedMinutes' => 'required_if:type,estimate.confirmed,estimate.updated|integer|min:1|max:525600',
            'estimatedHours' => 'nullable|numeric|min:0',
            'dueAt' => 'nullable|date',
            'reason' => 'nullable|string|max:2000',
            'submissionId' => 'required_if:type,result.submitted|uuid',
            'round' => 'required_if:type,result.submitted|integer|min:1',
            'text' => 'required_if:type,result.submitted|string|max:8000',
            'attachments' => 'nullable|array|max:6',
            'attachments.*.id' => 'required|uuid',
            'attachments.*.name' => 'required|string|max:200',
        ], ['required' => __('work_orders.validation.required'), 'required_if' => __('work_orders.validation.required')]);

        DB::transaction(function () use ($data): void {
            $order = WorkOrder::query()->where('source_id', $data['sourceTicketId'])->lockForUpdate()->firstOrFail();
            abort_if($order->remote_id && (int) $order->remote_id !== (int) $data['ticketId'], 409, __('work_orders.errors.invalid_response'));
            $event = WorkOrderEvent::query()->createOrFirst(['event_key' => 'inbound:'.$data['eventId']], [
                'work_order_id' => $order->getKey(), 'kind' => $data['type'], 'state' => 'received', 'payload' => $data,
            ]);
            abort_unless((int) $event->work_order_id === (int) $order->getKey() && $event->kind === $data['type'],
                409, __('work_orders.errors.duplicate_conflict'));
            if (! $event->wasRecentlyCreated) {
                return;
            }

            $order->fill(['remote_id' => $data['ticketId'], 'remote_number' => $data['ticketNumber']]);
            $time = CarbonImmutable::parse($data['occurredAt'])->getTimestampMs();
            if ($time >= (int) $order->remote_updated_ms) {
                if ($data['type'] === 'result.submitted') {
                    $reviewed = $order->events()->where('event_key', WorkOrderEvent::reviewKey($order, $data['submissionId']))
                        ->where('state', 'sent')->exists();
                    if (! $reviewed) {
                        $order->fill(['remote_status' => 'inReview', 'submission_id' => $data['submissionId'], 'remote_updated_ms' => $time]);
                    }
                } elseif (! in_array($order->remote_status, ['inReview', 'closed'], true)) {
                    $order->fill(['remote_status' => $order->remote_status === 'returned' ? 'returned' : 'inProgress', 'remote_updated_ms' => $time]);
                }
            }
            if ($order->isDirty()) {
                $order->save();
            }
        });

        return response()->noContent();
    }
}
