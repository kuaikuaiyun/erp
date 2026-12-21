<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DailyStoreLaunch extends Model
{
    public function canDiscussProgress(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_PROCESSING, self::STATUS_PROCESSED], true);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(DailyStoreLaunchComment::class);
    }

    public function latestComment(): HasOne
    {
        return $this->hasOne(DailyStoreLaunchComment::class)->latestOfMany();
    }

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_PROCESSED = 'processed';
    public const STATUS_REJECTED = 'rejected';
    protected $fillable = ['operator_user_id','operator_name','operation_department_id','operation_department_name','assistant_department_id','project_id','project_name','website_system_id','website_system_name','email','remark','status','response_text','processed_by','processed_by_name','processed_at'];
    public function __construct(array $attributes = []) { $this->setConnection(config('admin.database.connection') ?: config('database.default')); parent::__construct($attributes); }
    protected function casts(): array { return ['operator_user_id'=>'integer','operation_department_id'=>'integer','assistant_department_id'=>'integer','project_id'=>'integer','website_system_id'=>'integer','processed_by'=>'integer','processed_at'=>'datetime']; }
    public function statusLabel(): string { return match ($this->status) { self::STATUS_PROCESSING => '处理中', self::STATUS_PROCESSED => '已处理', self::STATUS_REJECTED => '已驳回', default => '未处理' }; }
}
