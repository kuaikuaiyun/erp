<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InternalMessageImage extends Model
{
    public const NOTICE_UPLOAD_DIRECTORY = 'message-center-images';

    protected $fillable = ['internal_message_id', 'path', 'original_name', 'mime_type', 'sort'];

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));
        parent::__construct($attributes);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(InternalMessage::class, 'internal_message_id');
    }

    public function storageDisk(): string
    {
        return str_starts_with($this->path, self::NOTICE_UPLOAD_DIRECTORY.'/') ? 'local' : 'public';
    }
}
