<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssistantOperationManual extends Model
{
    protected $table = 'assistant_operation_manuals';

    protected $fillable = [
        'portal_code',
        'category',
        'sort_order',
        'title',
        'html_content',
        'original_filename',
        'uploaded_by',
        'uploaded_by_name',
    ];

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));
        parent::__construct($attributes);
    }
}
