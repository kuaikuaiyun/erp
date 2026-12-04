<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssistantAdvertisingAccount extends Model
{
    protected $fillable = ['assistant_department_id', 'project_id', 'advertising_agency_id', 'advertising_media_id', 'agency', 'media', 'account_name', 'account_number', 'assistant_domain_store_id', 'store_domain', 'timezone', 'operator_user_id', 'operation_department_id', 'is_enabled'];

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));
        parent::__construct($attributes);
    }

    protected function casts(): array
    {
        return ['assistant_department_id' => 'integer', 'project_id' => 'integer', 'advertising_agency_id' => 'integer', 'advertising_media_id' => 'integer', 'assistant_domain_store_id' => 'integer', 'operator_user_id' => 'integer', 'operation_department_id' => 'integer', 'is_enabled' => 'boolean'];
    }

    public function agencyRelation(): BelongsTo { return $this->belongsTo(AssistantAdvertisingAgency::class, 'advertising_agency_id'); }
    public function mediaRelation(): BelongsTo { return $this->belongsTo(AssistantAdvertisingMedia::class, 'advertising_media_id'); }
    public function store(): BelongsTo { return $this->belongsTo(AssistantDomainStore::class, 'assistant_domain_store_id'); }
    public function operator(): BelongsTo { return $this->belongsTo(AdminUser::class, 'operator_user_id'); }
    public function operationDepartment(): BelongsTo { return $this->belongsTo(Department::class, 'operation_department_id'); }
    public function project(): BelongsTo { return $this->belongsTo(AssistantProject::class, 'project_id'); }
}
