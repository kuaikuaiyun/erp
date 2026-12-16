<?php

namespace App\Portals\AliExpress;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class ProcurementOrderDetails
{
    public const FEES = ['sale_fee', 'sale_discount_fee', 'shipping_fee', 'shipping_discount_fee', 'actual_shipping_fee', 'actual_tax_fee', 'order_amount'];

    private array $children;

    public function __construct(private readonly array $result)
    {
        $list = $result['child_order_list'] ?? [];
        $rows = $list['aeop_child_order_info'] ?? $list;
        $this->children = is_array($rows) && $rows !== [] ? (array_is_list($rows) ? $rows : [$rows]) : [];
    }

    public function paymentTimedOut(): bool
    {
        if ($this->timeoutReason($this->result)) {
            return true;
        }

        // A single cancelled line does not close a paid multi-item order.
        return $this->children !== [] && collect($this->children)->every(fn ($row) => is_array($row) && $this->timeoutReason($row));
    }

    private function timeoutReason(array $row): bool
    {
        return ($row['end_reason'] ?? null) === 'PAYMENT_TIMEOUT_BUYER'
            || ($row['end_reason_desc'] ?? null) === 'No payment made from the buyer';
    }

    public function fees(): array
    {
        $fees = [];
        foreach (self::FEES as $field) {
            $rows = $field === 'order_amount' ? [$this->result] : $this->children;
            $money = $this->sum($rows, $field);
            if ($money !== null) {
                $fees[$field] = $money;
            }
        }

        return $fees;
    }

    private function sum(array $rows, string $field): ?array
    {
        $total = BigDecimal::zero();
        $currency = null;
        foreach ($rows as $row) {
            $money = $row[$field] ?? null;
            $amount = $money['amount'] ?? null;
            $code = $money['currency_code'] ?? null;
            if (!is_numeric($amount) || !is_string($code) || !preg_match('/^[A-Z]{3}$/D', $code)
                || ($currency !== null && $currency !== $code)) {
                return null;
            }
            $currency = $code;
            $total = $total->plus(trim((string) $amount));
        }

        return $currency === null ? null : [
            'amount' => (string) $total->toScale(2, RoundingMode::HALF_UP),
            'currency_code' => $currency,
        ];
    }
}
