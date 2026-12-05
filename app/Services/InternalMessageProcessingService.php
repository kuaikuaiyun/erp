<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\AiProductListingTask;
use App\Models\InternalMessage;
use App\Models\InternalMessageRecipient;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InternalMessageProcessingService
{
    public function complete(InternalMessage $message, AdminUser $user): void
    {
        DB::connection($message->getConnectionName())->transaction(function () use ($message, $user): void {
            $receipt = InternalMessageRecipient::query()
                ->where('recipient_user_id', $user->getKey())
                ->where('internal_message_id', $message->getKey())
                ->lockForUpdate()->firstOrFail();
            $receipt->load(['managerListingTask', 'assigneeListingTask']);

            $error = match (true) {
                $message->isNotice(), $message->kind === InternalMessage::KIND_ABNORMAL_ORDER => 'use_business_state',
                $receipt->managerListingTask?->status === AiProductListingTask::STATUS_PENDING_ASSIGNMENT => 'assignment_required',
                $receipt->assigneeListingTask && $receipt->assigneeListingTask->status !== AiProductListingTask::STATUS_PROCESSED => 'publication_required',
                default => null,
            };
            if ($error) {
                throw ValidationException::withMessages(['message' => __('message_center.'.$error, [], 'zh-CN')]);
            }
            if ($receipt->processed_at === null) {
                $now = now();
                $receipt->update([
                    'read_at' => $receipt->read_at ?: $now,
                    'processed_at' => $now,
                    'processed_by' => $user->getKey(),
                ]);
            }
        });
    }
}
