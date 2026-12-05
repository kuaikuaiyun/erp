<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PortalMenu extends Model
{
    protected $fillable = [
        'portal_id',
        'parent_id',
        'code',
        'title',
        'title_key',
        'path',
        'permission_slug',
        'icon',
        'sort',
        'is_enabled',
    ];

    public function __construct(array $attributes = [])
    {
        $this->setConnection(config('admin.database.connection') ?: config('database.default'));

        parent::__construct($attributes);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
        ];
    }

    public function isLegacyInternalMessageEntry(): bool
    {
        $url = parse_url(trim((string) $this->path));

        return is_array($url) && !isset($url['scheme']) && !isset($url['host'])
            && in_array(trim($url['path'] ?? '', '/'), ['internal-messages', 'operation/internal-messages'], true);
    }

    public function portal(): BelongsTo
    {
        return $this->belongsTo(Portal::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort')->orderBy('id');
    }
}

