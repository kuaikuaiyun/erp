<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyAccountOpening extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_PROCESSED = 'processed';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'operator_user_id', 'operator_name', 'operation_department_id', 'operation_department_name',
        'project_id', 'project_name', 'agency_id', 'agency_name', 'media', 'quantity', 'email', 'profile_link', 'bcid', 'remark', 'status',
        'processed_by', 'processed_by_name', 'processed_at', 'response_text',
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
            'project_id' => 'integer',
            'quantity' => 'integer',
            'agency_id' => 'integer',
            'processed_by' => 'integer',
            'processed_at' => 'datetime',
        ];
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
