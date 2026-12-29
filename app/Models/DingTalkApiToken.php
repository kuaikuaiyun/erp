<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class DingTalkApiToken extends Model
{
    protected $table = 'dingtalk_api_tokens';

    protected $guarded = ['id'];

    protected $casts = [
        'expires_at' => 'datetime',
        'last_used_at' => 'datetime',
        'revoked_at' => 'datetime',
        'company_version' => 'integer',
        'identity_version' => 'integer',
        'binding_version' => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(DingTalkCompany::class);
    }

    public function identity(): BelongsTo
    {
        return $this->belongsTo(DingTalkIdentity::class);
    }

    public function binding(): BelongsTo
    {
        return $this->belongsTo(DingTalkBinding::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'account_id');
    }
}
