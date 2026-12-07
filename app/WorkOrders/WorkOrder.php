<?php

namespace App\WorkOrders;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

final class WorkOrder extends Model
{
    protected $table = 'erp_work_orders';

    protected $guarded = [];

    public const STATUSES = ['unassigned', 'awaitingEstimate', 'inProgress', 'inReview', 'returned', 'closed'];

    public const PRIORITIES = ['low', 'medium', 'high'];

    public const TICKET_TYPES = ['bugFix', 'newFeature'];

    public static function requesterId(int $userId): string
    {
        return 'erp-user-'.$userId;
    }

    public function events(): HasMany
    {
        return $this->hasMany(WorkOrderEvent::class);
    }

    public function applyRemoteSnapshot(array $ticket): void
    {
        $updated = (int) ($ticket['updatedAt'] ?? 0);
        $status = $ticket['status'] ?? null;
        if ($updated < (int) $this->remote_updated_ms || ! in_array($status, self::STATUSES, true)
            || ! is_string($ticket['number'] ?? null) || strlen($ticket['number']) > 80) {
            return;
        }

        $submission = $status === 'inReview' ? data_get($ticket, 'latest.submissionId') : null;
        if ($status === 'inReview' && ! Str::isUuid($submission)) {
            return;
        }
        if ($submission && $this->events()->where('event_key', WorkOrderEvent::reviewKey($this, $submission))
            ->where('state', 'sent')->exists()) {
            return;
        }

        $this->fill([
            'remote_id' => $ticket['id'],
            'remote_number' => $ticket['number'],
            'remote_status' => $status,
            'remote_updated_ms' => $updated,
            'submission_id' => $submission,
        ]);
        if ($this->isDirty()) {
            $this->save();
        }
    }
}
