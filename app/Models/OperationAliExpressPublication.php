<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperationAliExpressPublication extends Model
{
    protected $table = 'operation_aliexpress_publications';

    protected $guarded = ['id'];

    protected $casts = [
        'variants' => 'array',
        'checkpoint' => 'array',
        'published_at' => 'datetime',
    ];

    public function getConnectionName()
    {
        return parent::getConnectionName() ?? (config('admin.database.connection') ?: config('database.default'));
    }
}
