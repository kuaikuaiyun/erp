<?php

namespace App\Portals\Assistant;

use App\Models\AssistantDomainStore as Store;
use App\Models\LogisticsOrder;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class StoreBatchReview
{
    public function __construct(private StoreOperations $operations) {}

    public static function display(string $field, mixed $value): string
    {
        if (preg_match('/secret|password|token|api_key|client_id/i', $field) && filled($value)) {
            return '••••••';
        }

        return (string) Store::displayHistoryValue($field, $value);
    }

    public static function label(string $key): string
    {
        if ($key === 'user_name') return __('assistant.domain_stores.form.user_name_label');
        $path = 'assistant.domain_stores.fields.'.$key;
        return __($path) === $path ? (Store::historyFieldLabels()[$key] ?? $key) : __($path);
    }

    // Called under the same store locks on both requests. Only mutate copies here.
    public function check(Request $request, $stores, int $actor, ?CarbonInterface $at, callable $project, bool $assignment = false): ?JsonResponse
    {
        $rows = $versions = [];
        $installed = $this->operations->installed();
        $blocked = false;
        foreach ($stores as $store) {
            $copy = clone $store;
            $project($copy);
            $changes = [];
            $before = $store->historySnapshot() + ['user_name' => $store->user_name];
            $after = $copy->historySnapshot() + ['user_name' => $copy->user_name];
            foreach ($after as $field => $value) {
                $id = ['owner_user' => 'owner_user_id', 'owner_operation_department' => 'owner_operation_department_id'][$field] ?? null;
                if ($id ? !$copy->isDirty($id) : $before[$field] === $value) continue;
                $changes[] = [
                    'label' => self::label($field),
                    'before' => self::display($field, $before[$field]),
                    'after' => self::display($field, $value),
                ];
            }
            $timeline = $this->operations->fields($copy) !== $this->operations->fields($store);
            $latest = $installed ? $this->operations->rows($store)->reorder('effective_from', 'desc')->lockForUpdate()->first() : null;
            $error = null;
            $orders = null;
            $owner = null;
            if ($timeline) {
                if (!$installed) $error = __('assistant.operations.migrate');
                elseif (!$at) $error = __('assistant.operations.required');
                elseif ($latest && $at->copy()->startOfSecond()->lte($latest->effective_from)) {
                    $error = __('assistant.review.later', ['time' => $latest->effective_from->timezone('Asia/Shanghai')->toDateTimeString()]);
                }
                if ($assignment && $copy->owner_operation_department_id && $copy->allowsManualRegion() && !$copy->region) {
                    $error = __('assistant.operations.region_required');
                }
                if ($assignment && $copy->isDirty(['owner_user_id', 'owner_operation_department_id'])) {
                    $owner = $store->ownerHistories()->reorder('effective_from', 'desc')->lockForUpdate()->first();
                    $query = LogisticsOrder::query()->where('assistant_domain_store_id', $store->id);
                    $last = $owner?->effective_from ?? \Illuminate\Support\Carbon::parse((clone $query)->min('order_created_at') ?: $store->created_at);
                    if ($at->copy()->startOfSecond()->lte($last)) {
                        $error = __('assistant.review.later', ['time' => $last->copy()->timezone('Asia/Shanghai')->toDateTimeString()]);
                    } elseif ($owner && ((int) $owner->owner_user_id !== (int) $store->owner_user_id ||
                        (int) $owner->operation_department_id !== (int) $store->owner_operation_department_id)) {
                        $error = __('assistant.operations.conflict');
                    }
                    $orders = $query->where('order_created_at', '>=', $at)->count();
                }
            }
            $blocked = $blocked || $error !== null;
            $versions[] = [$store->getRawOriginal(), $copy->getDirty(), $latest?->getRawOriginal(), $owner?->getRawOriginal()];
            $rows[] = ['id' => $store->id, 'shop' => $store->shop_name, 'domain' => $store->domain,
                'changes' => $changes, 'timeline' => $timeline, 'error' => $error, 'orders' => $orders];
        }
        $time = $at?->copy()->timezone('Asia/Shanghai')->toDateTimeString();
        $token = hash_hmac('sha256', json_encode([$actor, $assignment, $versions, $rows, $time,
            $request->only(['fields','values','clear','operation_department_id','owner_user_id','region'])], JSON_THROW_ON_ERROR), config('app.key'));
        if ($request->input('review') === 'preview') {
            return response()->json(['rows' => $rows, 'time' => $time, 'confirmation' => $blocked ? null : $token]);
        }
        if ($blocked || !is_string($request->input('confirmation')) || !hash_equals($token, $request->input('confirmation'))) {
            throw ValidationException::withMessages(['confirmation' => __('assistant.review.stale')]);
        }
        return null;
    }
}
