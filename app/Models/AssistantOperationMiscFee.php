<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssistantOperationMiscFee extends Model
{
    protected $fillable = [
        'project_code',
        'operator_user_id',
        'fee_date',
        'amount_rmb',
        'exchange_rate',
        'amount_usd',
        'remark',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'operator_user_id' => 'integer',
            'fee_date' => 'date',
            'amount_rmb' => 'decimal:2',
            'exchange_rate' => 'decimal:4',
            'amount_usd' => 'decimal:2',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'operator_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'updated_by');
    }
}
