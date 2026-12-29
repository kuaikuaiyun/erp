<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductRequestAttachment extends Model
{
    public const STAGE_OPERATION = 'operation';
    public const STAGE_PROCUREMENT = 'procurement';
    public const STAGE_WAREHOUSE = 'warehouse';
    public const STAGE_REVIEW = 'review';
    public const STAGE_WAREHOUSE_REMARK = 'warehouse_remark';
    public const STAGE_PURCHASE_ITEM = 'purchase_item';
    /** 图片审核不通过理由中引用的图片。 */
    public const STAGE_INSPECTION_REJECT = 'inspection_reject';

    protected $guarded = [];

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));

        parent::__construct($attributes);
    }

    public function productRequest(): BelongsTo
    {
        return $this->belongsTo(ProductRequest::class);
    }
}
