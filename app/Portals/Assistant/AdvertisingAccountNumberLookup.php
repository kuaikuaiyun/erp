<?php

namespace App\Portals\Assistant;

final class AdvertisingAccountNumberLookup
{
    /** @var array<string, string|false> */
    private array $variants = [];

    public function __construct(public readonly array $accounts)
    {
        foreach (array_keys($accounts) as $number) {
            $key = AdvertisingAccountDirectory::key((string) $number);
            if ($key !== '') {
                $this->variants[$key] = isset($this->variants[$key]) ? false : (string) $number;
            }
        }
    }

    /** Return the stored number, false for ambiguous variants, or null for no match. */
    public function resolve(string $input): string|false|null
    {
        $number = trim($input);
        if (isset($this->accounts[$number])) return $number;

        return $this->variants[AdvertisingAccountDirectory::key($number)] ?? null;
    }
}
