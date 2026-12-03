<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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
}
