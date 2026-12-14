<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AliExpressProcurementOrderUpdate extends Model
{
    protected $table = 'aliexpress_procurement_order_updates';
    protected $primaryKey = 'order_id';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $casts = [
        'tracking_numbers' => 'array',
        'check_payment' => 'boolean',
        'shopify_tracking_verified' => 'boolean',
    ];

    public function getConnectionName()
    {
        return parent::getConnectionName() ?? (config('admin.database.connection') ?: config('database.default'));
    }
}
