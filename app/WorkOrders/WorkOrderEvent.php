<?php

namespace App\WorkOrders;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class WorkOrderEvent extends Model
{
    protected $table = 'erp_work_order_events';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array', 'available_at' => 'datetime', 'attempts' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class, 'work_order_id');
    }

    public static function reviewKey(WorkOrder $order, string $submission): string
    {
        return 'review:'.$order->getKey().':'.$submission;
    }
}
