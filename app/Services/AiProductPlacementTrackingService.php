<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\AiProductPlacementSnapshot;
use App\Models\AiProductPlacementTracking;
use App\Models\AiProductShopifyPublication;
use App\Models\OperationAiProductReferenceVideo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AiProductPlacementTrackingService
{
    public function syncSuccessfulPublication(AiProductShopifyPublication $publication): AiProductPlacementTracking
    {
        abort_unless($publication->status === 'success' && $publication->published_at !== null, 422);

        return AiProductPlacementTracking::query()->updateOrCreate([
            'aikaipin_product_id' => (int) $publication->aikaipin_product_id,
            'operator_id' => (int) $publication->published_by,
            'assistant_domain_store_id' => (int) $publication->assistant_domain_store_id,
        ], [
            'publication_id' => (int) $publication->getKey(),
            'operator_name' => (string) $publication->published_by_name,
            'listed_at' => $publication->published_at,
        ]);
    }

    /** @param array<string,mixed> $data */
    public function save(AiProductPlacementTracking $tracking, AdminUser $actor, array $data): AiProductPlacementTracking
    {
        abort_unless((int) $tracking->operator_id === (int) $actor->getKey(), 403);
        $status = (string) $data['status'];
        $startedOn = filled($data['started_on'] ?? null) ? $data['started_on'] : null;
        $endedOn = filled($data['ended_on'] ?? null) ? $data['ended_on'] : null;
        $metrics = array_values($data['metrics'] ?? []);

        if ($status === AiProductPlacementTracking::STATUS_NOT_STARTED && blank($data['status_reason'] ?? null)) {
            throw ValidationException::withMessages(['status_reason' => '未投放时请填写原因。']);
        }
        if (in_array($status, [AiProductPlacementTracking::STATUS_RUNNING, AiProductPlacementTracking::STATUS_ENDED], true) && ! $startedOn) {
            throw ValidationException::withMessages(['started_on' => '正在投放或已结束时必须填写开始投放日期。']);
        }
        if ($status === AiProductPlacementTracking::STATUS_ENDED && ! $endedOn) {
            throw ValidationException::withMessages(['ended_on' => '已结束时必须填写结束投放日期。']);
        }
        if ($status !== AiProductPlacementTracking::STATUS_ENDED) $endedOn = null;
        if ($metrics !== [] && blank($data['data_cutoff_on'] ?? null)) {
            throw ValidationException::withMessages(['data_cutoff_on' => '填写投放数据时必须选择数据截至日期。']);
        }
        $materialIds = collect($metrics)->pluck('material_video_id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        if ($materialIds->isNotEmpty()) {
            $visibleMaterialCount = OperationAiProductReferenceVideo::query()
                ->whereIn('id', $materialIds)
                ->where('aikaipin_product_id', $tracking->aikaipin_product_id)
                ->where(fn (Builder $query) => $query->where('department_code', 'AI')->orWhere('uploaded_by', $actor->getKey()))
                ->count();
            if ($visibleMaterialCount !== $materialIds->count()) {
                throw ValidationException::withMessages(['metrics' => '选择的素材不存在或不属于当前产品。']);
            }
        }

        $connection = config('admin.database.connection') ?: config('database.default');
        DB::connection($connection)->transaction(function () use ($tracking, $actor, $data, $status, $startedOn, $endedOn, $metrics): void {
            $tracking->forceFill([
                'status' => $status,
                'status_reason' => ($data['status_reason'] ?? null) ?: null,
                'started_on' => $startedOn,
                'ended_on' => $endedOn,
            ])->save();

            $snapshot = $tracking->snapshots()->create([
                'status' => $status,
                'status_reason' => ($data['status_reason'] ?? null) ?: null,
                'started_on' => $startedOn,
                'ended_on' => $endedOn,
                'data_cutoff_on' => ($data['data_cutoff_on'] ?? null) ?: null,
                'remark' => ($data['remark'] ?? null) ?: null,
                'created_by' => (int) $actor->getKey(),
                'created_by_name' => (string) ($actor->name ?: $actor->username),
            ]);
            foreach ($metrics as $sort => $metric) {
                $snapshot->metrics()->create([
                    'platform' => $metric['platform'], 'currency' => $metric['currency'],
                    'actual_spend' => $metric['actual_spend'], 'orders' => $metric['orders'],
                    'roi' => $metric['roi'], 'material_video_id' => $metric['material_video_id'] ?? null,
                    'material_name' => ($metric['material_name'] ?? null) ?: null, 'sort' => $sort,
                ]);
            }
        });

        return $tracking->refresh()->load(['product', 'store', 'latestDataSnapshot.metrics', 'snapshots.metrics']);
    }

    /** @param array<string,string|int> $filters */
    public function query(array $filters): Builder
    {
        return AiProductPlacementTracking::query()
            ->with(['product', 'store', 'latestDataSnapshot.metrics'])
            ->when(($filters['operator_id'] ?? '') !== '', fn (Builder $q) => $q->where('operator_id', (int) $filters['operator_id']))
            ->when(($filters['status'] ?? '') !== '', fn (Builder $q) => $q->where('status', $filters['status']))
            ->when(($filters['data_status'] ?? '') === 'filled', fn (Builder $q) => $q->whereHas('latestDataSnapshot'))
            ->when(($filters['data_status'] ?? '') === 'empty', fn (Builder $q) => $q->whereDoesntHave('latestDataSnapshot'))
            ->when(($filters['category'] ?? '') !== '', fn (Builder $q) => $q->whereHas('product', fn (Builder $products) => $products->whereJsonContains('categories', $filters['category'])))
            ->when(($filters['keyword'] ?? '') !== '', function (Builder $q) use ($filters): void {
                $like = '%'.addcslashes((string) $filters['keyword'], '\\%_').'%';
                $q->where(function (Builder $nested) use ($like): void {
                    $nested->whereHas('product', fn (Builder $products) => $products->where('product_code', 'like', $like)->orWhere('name', 'like', $like))
                        ->orWhereHas('store', fn (Builder $stores) => $stores->where('shop_name', 'like', $like)->orWhere('domain', 'like', $like));
                });
            });
    }

    /** @return array<string,mixed> */
    public function payload(AiProductPlacementTracking $tracking, AdminUser $viewer, bool $realNames): array
    {
        $tracking->loadMissing(['product', 'store', 'latestDataSnapshot.metrics', 'snapshots.metrics']);
        $own = (int) $tracking->operator_id === (int) $viewer->getKey();
        $operator = $realNames || $own ? (string) $tracking->operator_name : '匿名运营';
        $store = $realNames || $own
            ? (string) ($tracking->store?->shop_name ?: $tracking->store?->domain ?: '—')
            : '匿名店铺-'.str_pad((string) (($tracking->id % 997) + 1), 3, '0', STR_PAD_LEFT);

        return [
            'id' => (int) $tracking->id,
            'product' => [
                'id' => (int) $tracking->aikaipin_product_id, 'code' => (string) $tracking->product?->product_code,
                'name' => (string) $tracking->product?->name, 'categories' => $tracking->product?->categoryValues() ?? [],
                'has_image' => ($tracking->product?->imageFiles() ?? []) !== [],
            ],
            'operator_name' => $operator, 'store_name' => $store, 'listed_at' => $tracking->listed_at?->toAtomString(),
            'status' => (string) $tracking->status, 'status_reason' => $tracking->status_reason,
            'started_on' => $tracking->started_on?->toDateString(), 'ended_on' => $tracking->ended_on?->toDateString(),
            'can_edit' => $own,
            'latest_snapshot' => $tracking->latestDataSnapshot ? $this->snapshotPayload($tracking->latestDataSnapshot, $realNames || $own) : null,
            'history' => $tracking->snapshots->map(fn (AiProductPlacementSnapshot $snapshot) => $this->snapshotPayload($snapshot, $realNames || $own))->values()->all(),
        ];
    }

    /** @return array<string,mixed> */
    private function snapshotPayload(AiProductPlacementSnapshot $snapshot, bool $identified): array
    {
        return [
            'id' => (int) $snapshot->id, 'status' => $snapshot->status,
            'status_reason' => $snapshot->status_reason, 'started_on' => $snapshot->started_on?->toDateString(),
            'ended_on' => $snapshot->ended_on?->toDateString(), 'data_cutoff_on' => $snapshot->data_cutoff_on?->toDateString(),
            'remark' => $snapshot->remark, 'created_by_name' => $identified ? $snapshot->created_by_name : '匿名运营',
            'created_at' => $snapshot->created_at?->toAtomString(),
            'metrics' => $snapshot->metrics->map(fn ($metric) => [
                'platform' => $metric->platform, 'currency' => strtoupper((string) $metric->currency),
                'actual_spend' => (string) $metric->actual_spend, 'orders' => (int) $metric->orders,
                'roi' => $metric->roi !== null ? (string) $metric->roi : null,
                'material_video_id' => $identified && $metric->material_video_id ? (int) $metric->material_video_id : null,
                'material_name' => $metric->material_name,
            ])->values()->all(),
        ];
    }

    /** @return array<string,array{spend:float,orders:int,roi:?float}> */
    public function totals(Collection $trackings): array
    {
        $totals = [];
        foreach ($trackings as $tracking) foreach ($tracking->latestDataSnapshot?->metrics ?? [] as $metric) {
            $currency = strtoupper((string) $metric->currency);
            $totals[$currency] ??= ['spend' => 0.0, 'orders' => 0, 'revenue' => 0.0];
            $spend = (float) $metric->actual_spend;
            $totals[$currency]['spend'] += $spend;
            $totals[$currency]['orders'] += (int) $metric->orders;
            $totals[$currency]['revenue'] += $spend * (float) ($metric->roi ?? 0);
        }
        return collect($totals)->map(fn ($total) => [
            'spend' => $total['spend'], 'orders' => $total['orders'],
            'roi' => $total['spend'] > 0 ? $total['revenue'] / $total['spend'] : null,
        ])->all();
    }
}
