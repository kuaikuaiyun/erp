<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiProductPlacementSnapshot extends Model
{
    protected $guarded = [];
    protected $casts = ['started_on' => 'date', 'ended_on' => 'date', 'data_cutoff_on' => 'date'];

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));
        parent::__construct($attributes);
    }

    public function tracking(): BelongsTo { return $this->belongsTo(AiProductPlacementTracking::class, 'tracking_id'); }
    public function metrics(): HasMany { return $this->hasMany(AiProductPlacementSnapshotMetric::class, 'snapshot_id')->orderBy('sort')->orderBy('id'); }
}
