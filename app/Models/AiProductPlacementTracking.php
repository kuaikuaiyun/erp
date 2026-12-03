<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AiProductPlacementTracking extends Model
{
    public const STATUS_UNKNOWN = 'unknown';
    public const STATUS_NOT_STARTED = 'not_started';
    public const STATUS_RUNNING = 'running';
    public const STATUS_ENDED = 'ended';

    protected $guarded = [];

    protected $casts = ['started_on' => 'date', 'ended_on' => 'date', 'listed_at' => 'datetime'];

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));
        parent::__construct($attributes);
    }

    public function product(): BelongsTo { return $this->belongsTo(AikaipinProduct::class, 'aikaipin_product_id'); }
    public function store(): BelongsTo { return $this->belongsTo(AssistantDomainStore::class, 'assistant_domain_store_id'); }
    public function operator(): BelongsTo { return $this->belongsTo(AdminUser::class, 'operator_id'); }
    public function snapshots(): HasMany { return $this->hasMany(AiProductPlacementSnapshot::class, 'tracking_id')->latest('id'); }
    public function latestSnapshot(): HasOne { return $this->hasOne(AiProductPlacementSnapshot::class, 'tracking_id')->latestOfMany(); }
    public function latestDataSnapshot(): HasOne
    {
        return $this->hasOne(AiProductPlacementSnapshot::class, 'tracking_id')
            ->ofMany(['id' => 'max'], fn ($query) => $query->whereHas('metrics'));
    }
}
