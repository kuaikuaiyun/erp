<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyPurchaseRenewal extends Model
{
    public const TYPE_PURCHASE = 'purchase';
    public const TYPE_RENEWAL = 'renewal';

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_PROCESSED = 'processed';
    public const STATUS_REJECTED = 'rejected';

    public const PURCHASE_ITEMS = ['谷歌邮箱', '微软邮箱', '二解号', '三解号', '独立IP'];
    public const RENEWAL_ITEMS = ['独立IP', 'ChatGPT', 'shopline店铺', 'shopline套餐续费和佣金支付', '广告间谍续费'];

    protected $fillable = [
        'operator_user_id', 'operator_name', 'operation_department_id', 'operation_department_name',
        'assistant_project_id', 'project_name', 'request_type', 'item_name', 'remark', 'status', 'response_text',
        'processed_by', 'processed_by_name', 'processed_at',
    ];

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));
        parent::__construct($attributes);
    }

    protected function casts(): array
    {
        return [
            'operator_user_id' => 'integer',
            'operation_department_id' => 'integer',
            'assistant_project_id' => 'integer',
            'processed_by' => 'integer',
            'processed_at' => 'datetime',
        ];
    }

    public function typeLabel(): string
    {
        return $this->request_type === self::TYPE_RENEWAL ? '续费' : '采购';
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PROCESSING => '处理中',
            self::STATUS_PROCESSED => '已处理',
            self::STATUS_REJECTED => '已驳回',
            default => '未处理',
        };
    }
}
