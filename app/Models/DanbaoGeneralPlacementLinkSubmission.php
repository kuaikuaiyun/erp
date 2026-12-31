<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DanbaoGeneralPlacementLinkSubmission extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const REJECT_REASON_INFRINGEMENT = 'infringement';
    public const REJECT_REASON_OVERSIZED = 'oversized';
    public const REJECT_REASON_OTHER = 'other';

    protected $guarded = [];

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));
        parent::__construct($attributes);
    }

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function product()
    {
        return $this->belongsTo(DanbaoGeneralProduct::class, 'product_id');
    }

    public static function statusLabels(): array
    {
        return [
            self::STATUS_PENDING => '待审核',
            self::STATUS_APPROVED => '已通过，可投放',
            self::STATUS_REJECTED => '已驳回',
        ];
    }

    public static function rejectReasonLabels(): array
    {
        return [
            self::REJECT_REASON_INFRINGEMENT => '侵权',
            self::REJECT_REASON_OVERSIZED => '大件',
            self::REJECT_REASON_OTHER => '其他',
        ];
    }
}
