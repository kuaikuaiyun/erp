<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssistantMailboxAccount extends Model
{
    protected $fillable = ['assistant_department_id', 'email', 'provider', 'login_password', 'credential', 'remark', 'is_enabled', 'created_by', 'updated_by'];

    protected $hidden = ['login_password', 'credential'];

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));
        parent::__construct($attributes);
    }

    protected function casts(): array
    {
        return ['assistant_department_id' => 'integer', 'login_password' => 'encrypted', 'credential' => 'encrypted', 'is_enabled' => 'boolean', 'created_by' => 'integer', 'updated_by' => 'integer'];
    }

    public function requiresCredential(): bool
    {
        return in_array($this->provider, ['gmail', '163'], true);
    }
}
