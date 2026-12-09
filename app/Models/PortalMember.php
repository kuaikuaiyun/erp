<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PortalMember extends Model
{
    protected $fillable = ['portal_id', 'user_id', 'granted_by'];

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));

        parent::__construct($attributes);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'user_id');
    }
}
