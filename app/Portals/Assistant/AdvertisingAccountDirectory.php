<?php

namespace App\Portals\Assistant;

use App\Models\AssistantAdvertisingAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class AdvertisingAccountDirectory
{
    public readonly Collection $groups;

    public function __construct(private readonly int $departmentId)
    {
        // Group before applying filters or pagination. Keep original strings, including leading zeros.
        $this->groups = $this->active()->pluck('account_number')
            ->groupBy(self::key(...))->except('')->map(fn ($group) => $group->values());
    }

    private function active(): Builder
    {
        return AssistantAdvertisingAccount::query()
            ->where('assistant_department_id', $this->departmentId)->where('is_enabled', true);
    }

    public static function key(string $number): string
    {
        $digits = preg_replace('/[\s\-‐‑–—−－]+/u', '', $number);
        return $digits !== null && ctype_digit($digits) ? 'n'.$digits : '';
    }

    public function similarGroups(): Collection
    {
        return $this->groups->filter(fn ($numbers) => $numbers->count() > 1);
    }

    public function search(string $agency, string $media, string $keyword, bool $similarOnly): Builder
    {
        $variants = $this->groups->get(self::key($keyword));
        return $this->active()
            ->when($agency !== '', fn ($q) => $q->where('agency', $agency))
            ->when($media !== '', fn ($q) => $q->where('media', $media))
            ->when($similarOnly, fn ($q) => $q->whereIn('account_number', $this->similarGroups()->flatten()))
            ->when($keyword !== '', fn ($q) => $q->where(function ($q) use ($keyword, $variants) {
                $q->where('account_name', 'like', '%'.$keyword.'%')
                    ->orWhere('account_number', 'like', '%'.$keyword.'%');
                if ($variants) $q->orWhereIn('account_number', $variants);
            }))
            ->orderBy('agency')->orderBy('media')->orderBy('account_name')->orderBy('id');
    }
}
