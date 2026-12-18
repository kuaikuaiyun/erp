<?php

namespace App\Portals\FashionLogistics;

final class ShoplinePaymentReferences
{
    public const FIELDS = ['pay_channel_deal_id', 'pay_seq', 'pay_merchant_order_id'];

    /** @return array<string, list<string|null>> */
    public static function fromDetails(mixed $details): array
    {
        // JSON extraction may return a quoted string when the platform embeds JSON as text.
        for ($depth = 0; is_string($details) && $depth < 2; $depth++) {
            $details = json_decode($details, true, 512, JSON_BIGINT_AS_STRING);
        }

        $references = array_fill_keys(self::FIELDS, []);
        if (! is_array($details)) {
            return $references;
        }

        $payments = array_is_list($details) ? $details : [$details];
        foreach ($payments as $payment) {
            if (! is_array($payment)) {
                continue;
            }
            $values = [];
            foreach (self::FIELDS as $field) {
                $value = $payment[$field] ?? null;
                // A float may already have lost digits. Keep only strings and exact integers.
                $value = is_string($value) || is_int($value) ? trim((string) $value) : '';
                $values[$field] = $value === '' ? null : $value;
            }
            if (array_filter($values, static fn (?string $value): bool => $value !== null) === []) {
                continue;
            }
            foreach ($values as $field => $value) {
                $references[$field][] = $value;
            }
        }

        return $references;
    }
}
