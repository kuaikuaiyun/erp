<?php

namespace App\Portals\Assistant;

use App\Models\AssistantAdvertisingAccount;
use Illuminate\Support\Collection;

class AppLovinAccountTimezoneService
{
    /** @return array<string,string> */
    public function currentTimezones(Collection $operatorIds, Collection $accountNumbers): array
    {
        if ($operatorIds->isEmpty() || $accountNumbers->isEmpty()) {
            return [];
        }

        return AssistantAdvertisingAccount::query()
            ->whereIn('operator_user_id', $operatorIds->map(fn ($id): int => (int) $id)->unique()->all())
            ->whereIn('account_number', $accountNumbers->map(fn ($number): string => trim((string) $number))->filter()->unique()->all())
            ->where('is_enabled', true)
            ->orderBy('updated_at')->orderBy('id')
            ->get(['id', 'operator_user_id', 'account_number', 'timezone'])
            ->mapWithKeys(fn (AssistantAdvertisingAccount $account): array => [
                $this->key((int) $account->operator_user_id, (string) $account->account_number) => trim((string) $account->timezone),
            ])->all();
    }

    /** @return array{timezone:?string,account_number:?string,missing:bool} */
    public function resolve(int $operatorId, Collection $entries, array $currentTimezones, array $validTimezones, string $spendField, string $numberField = 'account_number', string $timezoneField = 'timezone'): array
    {
        $entry = $entries->filter(fn ($item): bool => (float) data_get($item, $spendField, 0) > 0)
            ->sort(function ($left, $right) use ($spendField, $numberField): int {
                $spend = (float) data_get($right, $spendField, 0) <=> (float) data_get($left, $spendField, 0);

                return $spend !== 0 ? $spend : strcmp(trim((string) data_get($left, $numberField)), trim((string) data_get($right, $numberField)));
            })->first();
        if (! $entry) {
            return ['timezone' => null, 'account_number' => null, 'missing' => false];
        }
        $accountNumber = trim((string) data_get($entry, $numberField));
        $timezone = trim((string) ($currentTimezones[$this->key($operatorId, $accountNumber)] ?? data_get($entry, $timezoneField, '')));
        $timezone = isset($validTimezones[$timezone]) ? $timezone : null;

        return ['timezone' => $timezone, 'account_number' => $accountNumber ?: null, 'missing' => $timezone === null];
    }

    private function key(int $operatorId, string $accountNumber): string
    {
        return $operatorId.'|'.mb_strtolower(trim($accountNumber));
    }
}
