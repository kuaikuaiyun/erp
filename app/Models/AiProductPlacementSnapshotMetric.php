<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiProductPlacementSnapshotMetric extends Model
{
    protected $guarded = [];
    protected $casts = ['actual_spend' => 'decimal:2', 'orders' => 'integer', 'roi' => 'decimal:4', 'sort' => 'integer'];

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));
        parent::__construct($attributes);
    }

    public function snapshot(): BelongsTo { return $this->belongsTo(AiProductPlacementSnapshot::class, 'snapshot_id'); }
    public function materialVideo(): BelongsTo { return $this->belongsTo(OperationAiProductReferenceVideo::class, 'material_video_id'); }
}
