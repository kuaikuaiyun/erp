<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DanbaoGeneralProduct extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['product_images' => 'array', 'created_at' => 'datetime', 'updated_at' => 'datetime'];
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(DanbaoGeneralPlacementLinkSubmission::class, 'product_id');
    }

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));
        parent::__construct($attributes);
    }
}
