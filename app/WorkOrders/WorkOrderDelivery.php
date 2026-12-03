<?php

namespace App\WorkOrders;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class WorkOrderDelivery
{
    public function __construct(private WorkOrderClient $client, private WorkOrderFiles $files) {}

    public function run(int $limit): int
    {
        $ids = WorkOrderEvent::query()->whereIn('state', ['pending', 'sending'])
            ->where('available_at', '<=', now())->orderBy('available_at')->orderBy('id')
            ->limit($limit)->pluck('id');

        foreach ($ids as $id) {
            $this->deliver($id);
        }

        return $ids->count();
    }

    private function deliver(int $id): void
    {
        $event = DB::transaction(function () use ($id): ?WorkOrderEvent {
            $event = WorkOrderEvent::query()->lockForUpdate()->find($id);
            if (! $event || ! in_array($event->state, ['pending', 'sending'], true) || $event->available_at?->isFuture()) {
                return null;
            }

            $event->fill([
                'state' => 'sending',
                'attempts' => $event->attempts + 1,
                'available_at' => now()->addMinutes(5),
                'lease' => (string) Str::uuid(),
            ])->save();

            return $event;
        });
        if (! $event) {
            return;
        }

        $payload = $event->payload;
        try {
            $payload = $this->upload($event, $payload);
            $result = $event->kind === 'create'
                ? $this->client->create($event->order, $payload['request'])
                : $this->client->review($event->order, $payload['request']);
            $this->complete($event, $result);
        } catch (RemoteWorkOrderException $error) {
            $replaceExpired = $error->reason === 'invalid_files' && ! empty($payload['request']['attachmentIds'])
                && empty($payload['renewedAttachments']);
            if ($replaceExpired) {
                // B validates deduplication before consuming attachments. This rejection permits a new upload.
                $payload['request']['attachmentIds'] = [];
                $payload['renewedAttachments'] = true;
                $this->leaseQuery($event)->update(['payload' => json_encode($payload, JSON_THROW_ON_ERROR)]);
            }
            $this->markFailure($event, $error->reason, $error->retryable || $replaceExpired);
        } catch (Throwable $error) {
            report($error);
            $this->markFailure($event, 'internal', true);
        }
    }

    private function upload(WorkOrderEvent $event, array $payload): array
    {
        $ids = $payload['request']['attachmentIds'] ?? [];
        foreach (array_slice($payload['files'], count($ids)) as $file) {
            $bytes = Storage::disk('local')->get($file['path']);
            if ($bytes === null) {
                throw new RemoteWorkOrderException('file_missing');
            }

            $payload['request']['attachmentIds'][] = $this->client->upload($file['name'], $file['mime'], $bytes);
            if ($this->leaseQuery($event)->update(['payload' => json_encode($payload, JSON_THROW_ON_ERROR)]) !== 1) {
                throw new RemoteWorkOrderException('lease_lost');
            }
        }

        return $payload;
    }

    private function complete(WorkOrderEvent $event, array $result): void
    {
        $files = DB::transaction(function () use ($event, $result): array {
            $order = WorkOrder::query()->lockForUpdate()->findOrFail($event->work_order_id);
            $delivery = $this->leaseQuery($event)->lockForUpdate()->first();
            if (! $delivery) {
                return [];
            }

            $payload = $delivery->payload;
            $files = $payload['files'];
            unset($payload['files'], $payload['renewedAttachments']);
            $delivery->fill([
                'payload' => $payload,
                'state' => 'sent',
                'available_at' => null,
                'lease' => null,
                'error_code' => null,
            ])->save();

            if ($delivery->kind === 'create') {
                if ($order->remote_id && (int) $order->remote_id !== $result['id']) {
                    throw new RemoteWorkOrderException('invalid_response');
                }
                $order->applyRemoteSnapshot($result);
            } elseif ($order->submission_id === $payload['request']['submissionId']) {
                $order->update(['remote_status' => $result['status'], 'submission_id' => null]);
            }

            return $files;
        });

        $this->files->delete($files);
    }

    private function markFailure(WorkOrderEvent $event, string $reason, bool $retryable): void
    {
        $retry = $retryable && $event->attempts < 5;
        $this->leaseQuery($event)->update([
            'state' => $retry ? 'pending' : 'failed',
            'lease' => null,
            'available_at' => $retry ? now()->addSeconds(30 * (2 ** ($event->attempts - 1))) : null,
            'error_code' => $reason,
        ]);
    }

    private function leaseQuery(WorkOrderEvent $event): \Illuminate\Database\Eloquent\Builder
    {
        return WorkOrderEvent::query()->whereKey($event->getKey())->where('state', 'sending')->where('lease', $event->lease);
    }
}
