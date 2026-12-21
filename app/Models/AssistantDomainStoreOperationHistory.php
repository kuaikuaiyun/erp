<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssistantDomainStoreOperationHistory extends Model
{
    public const SNAPSHOT = ['shop_name', 'domain', 'owner_user_id', 'owner_name_snapshot',
        'operation_department_id', 'operation_department_name_snapshot', 'team', 'region', 'project'];

    protected $table = 'assistant_domain_store_operation_histories';

    protected $fillable = [...self::SNAPSHOT, 'assistant_domain_store_id', 'event', 'effective_from', 'effective_to',
        'actor_id', 'actor_name_snapshot', 'reason', 'revision', 'revisions'];

    protected $casts = ['revisions' => 'array', 'team' => 'array', 'effective_from' => 'datetime', 'effective_to' => 'datetime',
        'owner_user_id' => 'integer', 'operation_department_id' => 'integer', 'revision' => 'integer'];

    public function getConnectionName()
    {
        return config('admin.database.connection') ?: config('database.default');
    }
}
