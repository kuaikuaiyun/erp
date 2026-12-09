<?php

namespace App\Portals\Assistant;

use App\Models\AdminUser;
use App\Models\AssistantDomainStore;
use App\Models\InternalMessage;
use App\Models\InternalMessageRecipient;
use Illuminate\Database\Eloquent\Builder;

final class AssistantStoreOrderAlertService
{
    public function __construct(private readonly AssistantPortalAuthorizationService $authorization) {}

    public function configured(): bool
    {
        return $this->reserveOwnerIds() !== [];
    }

    /** @return array{result:string, order_alert:bool} */
    public function receive(string $shopName, bool $requested): array
    {
        return (new AssistantDomainStore)->getConnection()->transaction(function () use ($shopName, $requested): array {
            $matches = AssistantDomainStore::query()
                ->where('shop_name', $shopName)
                ->limit(2)
                ->lockForUpdate()
                ->get();
            abort_if($matches->count() > 1, 409, __('assistant.domain_stores.order_alert.ambiguous'));
            $store = $matches->first();
            abort_if($store === null || $store->shop_name !== $shopName, 404, __('assistant.domain_stores.order_alert.not_found'));

            $pending = $requested && $this->hasReserveOwner($store);
            if ((bool) $store->order_alert === $pending) {
                return ['result' => $requested && !$pending ? 'not_needed' : 'unchanged', 'order_alert' => $pending];
            }

            $store->order_alert = $pending;
            AssistantDomainStore::withoutTimestamps(fn () => $store->save());
            if ($pending) {
                $this->notifyAuthorizedDepartments($store);
            }

            return ['result' => $pending ? 'raised' : 'cleared', 'order_alert' => $pending];
        }, 3);
    }

    /** Close the alert as part of the same save that projects current ownership. */
    public function clearForAssignedStore(AssistantDomainStore $store): void
    {
        if ($store->order_alert && $this->configured() && !$this->hasReserveOwner($store)) {
            $store->order_alert = false;
        }
    }

    private function hasReserveOwner(AssistantDomainStore $store): bool
    {
        return $store->owner_user_id === null || in_array((int) $store->owner_user_id, $this->reserveOwnerIds(), true);
    }

    /** @return list<int> */
    private function reserveOwnerIds(): array
    {
        $list = config('assistant_order_alerts.reserve_owner_ids');
        if ($list !== null && !is_string($list)) {
            return [];
        }

        $list = trim($list ?? '');
        $values = $list !== '' ? explode(',', $list) : [
            config('assistant_order_alerts.brush_owner_id'),
            config('assistant_order_alerts.reserve_owner_id'),
        ];
        $ids = [];
        foreach ($values as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                return [];
            }
            $ids[$id] = $id;
        }

        return $list === '' && count($ids) !== 2 ? [] : array_values($ids);
    }

    private function notifyAuthorizedDepartments(AssistantDomainStore $store): void
    {
        $departments = $store->authorizedDepartments();
        $departmentIds = $departments->whereKey($this->authorization->assistantChildDepartments()->modelKeys())
            ->pluck($departments->getRelated()->getQualifiedKeyName());
        if ($departmentIds->isEmpty()) {
            return;
        }

        $recipients = AdminUser::query()
            ->where('status', AdminUser::STATUS_ACTIVE)
            ->whereHas('departments', fn (Builder $departments) => $departments->whereKey($departmentIds->all()))
            ->pluck((new AdminUser)->getQualifiedKeyName());
        if ($recipients->isEmpty()) {
            return;
        }

        $message = InternalMessage::query()->create([
            'kind' => InternalMessage::KIND_NOTICE,
            'order_alert_store_id' => $store->getKey(),
            'title' => __('assistant.domain_stores.order_alert.notice_title'),
            'content' => __('assistant.domain_stores.order_alert.notice_body', ['store' => $store->shop_name]),
            'sender_user_id' => 0,
            'sender_name' => __('assistant.domain_stores.order_alert.system_sender'),
            'sender_portal_code' => AssistantPortalAuthorizationService::PORTAL_CODE,
            'sender_portal_name' => __('assistant.domain_stores.subtitle'),
            'published_at' => now(),
        ]);
        $now = now();
        foreach ($recipients->chunk(250) as $chunk) {
            InternalMessageRecipient::query()->insert($chunk->map(fn ($id) => [
                'internal_message_id' => $message->getKey(),
                'recipient_user_id' => $id,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        }
    }
}
