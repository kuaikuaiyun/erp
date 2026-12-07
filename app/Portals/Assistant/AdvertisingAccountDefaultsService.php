<?php

namespace App\Portals\Assistant;

use App\Models\AssistantAdvertisingAccount;

class AdvertisingAccountDefaultsService
{
    /**
     * @param  array<int, int|string>  $assistantDepartmentIds
     * @return array<string, array{agency:string,media:string,account_name:string,timezone:string}>
     */
    public function forDepartments(array $assistantDepartmentIds): array
    {
        $departmentIds = collect($assistantDepartmentIds)
            ->map(fn ($id): int => (int) $id)->filter()->unique()->values();
        if ($departmentIds->isEmpty()) return [];

        $priority = $departmentIds->flip();

        return AssistantAdvertisingAccount::query()
            ->whereIn('assistant_department_id', $departmentIds->all())
            ->where('is_enabled', true)
            ->whereNotNull('account_number')->where('account_number', '!=', '')
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->get(['id', 'assistant_department_id', 'account_number', 'agency', 'media', 'account_name', 'timezone'])
            ->sortBy(fn (AssistantAdvertisingAccount $account): int => (int) $priority->get((int) $account->assistant_department_id, PHP_INT_MAX))
            ->unique(fn (AssistantAdvertisingAccount $account): string => trim((string) $account->account_number))
            ->mapWithKeys(fn (AssistantAdvertisingAccount $account): array => [
                trim((string) $account->account_number) => [
                    'agency' => (string) $account->agency,
                    'media' => (string) $account->media,
                    'account_name' => (string) $account->account_name,
                    'timezone' => (string) $account->timezone,
                ],
            ])->all();
    }
}
