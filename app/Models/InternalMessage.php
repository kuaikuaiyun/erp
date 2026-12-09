<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InternalMessage extends Model
{
    public const KIND_NOTICE = 'notice';

    public const KIND_ABNORMAL_ORDER = 'abnormal_order';

    private const LEGACY_RECHARGE_TITLE = '广告充值处理完成通知';

    private const LEGACY_RECHARGE_PREFIX = '您提交的以下广告充值记录已处理完成：';

    protected $fillable = ['title', 'content', 'sender_user_id', 'sender_name', 'sender_portal_code', 'sender_portal_name', 'published_at', 'kind', 'popup', 'logistics_order_id', 'order_alert_store_id'];

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));
        parent::__construct($attributes);
    }

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'popup' => 'boolean'];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'sender_user_id');
    }

    public function orderAlertStore(): BelongsTo
    {
        return $this->belongsTo(AssistantDomainStore::class, 'order_alert_store_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(InternalMessageImage::class)->orderBy('sort')->orderBy('id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(InternalMessageRecipient::class);
    }

    public function isNotice(): bool
    {
        return $this->kind === self::KIND_NOTICE || ($this->kind === null
            && $this->sender_portal_code === 'zhuli' && $this->title === self::LEGACY_RECHARGE_TITLE
            && str_starts_with($this->content ?? '', self::LEGACY_RECHARGE_PREFIX));
    }

    public function scopeActionable(Builder $query): Builder
    {
        return $query->where(fn (Builder $kind) => $kind
            ->where('kind', self::KIND_ABNORMAL_ORDER)
            ->orWhere(fn (Builder $legacy) => $legacy->whereNull('kind')->whereNot(fn (Builder $recharge) => $recharge
                ->where('title', self::LEGACY_RECHARGE_TITLE)->where('sender_portal_code', 'zhuli')
                ->whereNotNull('content')->where('content', 'like', self::LEGACY_RECHARGE_PREFIX.'%'))));
    }
}
