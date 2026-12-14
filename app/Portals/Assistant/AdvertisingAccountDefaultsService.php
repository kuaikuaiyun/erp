<?php

namespace App\Portals\Assistant;

use App\Models\AssistantAdvertisingAccount;
use Illuminate\Http\Request;

class AdvertisingAccountDefaultsService
{
    /**
     * @param  array<int, int|string>  $assistantDepartmentIds
     * @return array<string, array{id:int,agency_id:int,media_id:int,agency:string,media:string,account_name:string,timezone:string}>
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
            ->get(['id', 'assistant_department_id', 'account_number', 'advertising_agency_id', 'advertising_media_id', 'agency', 'media', 'account_name', 'timezone'])
            ->sortBy(fn (AssistantAdvertisingAccount $account): int => (int) $priority->get((int) $account->assistant_department_id, PHP_INT_MAX))
            ->uniqueStrict(fn (AssistantAdvertisingAccount $account): string => trim((string) $account->account_number))
            ->mapWithKeys(fn (AssistantAdvertisingAccount $account): array => [
                trim((string) $account->account_number) => [
                    'id' => (int) $account->id,
                    'agency_id' => (int) $account->advertising_agency_id,
                    'media_id' => (int) $account->advertising_media_id,
                    'agency' => (string) $account->agency,
                    'media' => (string) $account->media,
                    'account_name' => (string) $account->account_name,
                    'timezone' => (string) $account->timezone,
                ],
            ])->all();
    }

    /** Keep the existing format restriction for new numbers, but accept exact legacy account IDs. */
    public function numberRule(array $accounts): \Closure
    {
        return static function (string $attribute, mixed $value, \Closure $fail) use ($accounts): void {
            if (is_string($value) && ! isset($accounts[$value]) && ! preg_match('/^\d+(?:-\d+)*$/D', $value)) {
                $fail(__('advertising.number_format'));
            }
        };
    }

    /** Resolve locked fields again on submission, including disabled controls omitted by browsers. */
    public function applyToRequest(Request $request, string $group, array $accounts, bool $agencyAsId = false): void
    {
        $rows = $request->input($group);
        if (! is_array($rows)) return;

        foreach ($rows as &$row) {
            if (! is_array($row) || ! is_string($row['account_number'] ?? null)) continue;
            $number = trim($row['account_number']);
            $account = $accounts[$number] ?? null;
            if (! $account) continue;

            $row['account_number'] = $number;
            $row['agency'] = $agencyAsId ? (string) $account['agency_id'] : $account['agency'];
            $row[$group === 'ads' ? 'media_source' : 'media'] = $account['media'];
            $row['account_name'] = $account['account_name'];
            if ($account['timezone'] !== '') $row['timezone'] = $account['timezone'];
        }
        unset($row);
        $request->merge([$group => $rows]);
    }

    public function applyToImport(array $row, array $accounts): array
    {
        $account = $accounts[trim($row['account_number'])] ?? null;
        if ($account) {
            $row['agency_name'] = $account['agency'];
            $row['media_source'] = $account['media'];
            $row['account_name'] = $account['account_name'];
            $row['timezone'] = $account['timezone'] ?: null;
        } elseif ($row['agency_name'] === '' || $row['media_source'] === '' || $row['account_name'] === '') {
            throw new \InvalidArgumentException(__('advertising.unknown_import', ['row' => $row['row']]));
        }

        return $row;
    }

    public function syncMatchedStore(array $account, array $row): void
    {
        AssistantAdvertisingAccount::query()->whereKey($account['id'])->update([
            'assistant_domain_store_id' => (int) $row['assistant_domain_store_id'],
            'store_domain' => $row['store_domain'],
        ]);
        $this->fillMissingTimezone($account, $row['timezone']);
    }

    public function fillMissingTimezone(?array $account, string $timezone): void
    {
        if (! $account || $account['timezone'] !== '') return;

        AssistantAdvertisingAccount::query()->whereKey($account['id'])
            ->where(fn ($query) => $query->whereNull('timezone')->orWhere('timezone', ''))
            ->update(['timezone' => $timezone]);
    }
}
