<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AliExpressProcurementAccount extends Model
{
    protected $table = 'aliexpress_procurement_accounts';

    protected $fillable = [
        'name', 'buyer_identifier', 'access_token', 'refresh_token',
        'access_token_expires_at', 'refresh_token_expires_at', 'is_enabled',
    ];

    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return [
            'access_token_expires_at' => 'datetime',
            'refresh_token_expires_at' => 'datetime',
            'is_enabled' => 'boolean',
        ];
    }

    public function getConnectionName()
    {
        return parent::getConnectionName() ?? (config('admin.database.connection') ?: config('database.default'));
    }
}
