<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AliExpressProcurementItem extends Model
{
    protected $table = 'aliexpress_procurement_items';

    protected $casts = [
        'order_created_at' => 'datetime',
        'purchased_at' => 'datetime',
        'quantity' => 'integer',
        'shopify_fulfillment_started_at' => 'datetime',
    ];

    public function listKey(): string
    {
        return $this->id !== null ? (string) $this->id : 'order-'.$this->logistics_order_id.'-line-'.$this->logistics_order_item_id;
    }

    public function purchaseOrderIds(): array
    {
        $ids = json_decode((string) $this->purchase_order_ids, true, flags: JSON_BIGINT_AS_STRING);

        return is_array($ids) ? array_map('strval', $ids) : [];
    }

    public function getConnectionName()
    {
        return parent::getConnectionName() ?? (config('admin.database.connection') ?: config('database.default'));
    }
}
