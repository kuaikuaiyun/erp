<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LegacyOperationPerformance extends Model
{
    protected $fillable = [
        'source_system', 'source_id', 'project_code', 'admin_user_id', 'submitter_username',
        'employee_name', 'department_name', 'work_date', 'sales_usd', 'orders', 'roi',
        'store_reference', 'channel', 'team_name', 'responsible_person', 'ad_spend_usd',
        'source_created_at', 'imported_by',
    ];

    protected $casts = [
        'work_date' => 'date',
        'sales_usd' => 'decimal:2',
        'ad_spend_usd' => 'decimal:2',
        'roi' => 'decimal:4',
        'source_created_at' => 'datetime',
    ];
}
