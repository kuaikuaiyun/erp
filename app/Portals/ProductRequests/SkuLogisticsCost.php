<?php

namespace App\Portals\ProductRequests;

final class SkuLogisticsCost
{
    private const HANDLING_FEE_RMB = 20;

    public static function display(array $values): string
    {
        return self::format(self::calculate($values));
    }

    public static function format(float|string $cost): string
    {
        return is_float($cost) ? '$'.number_format($cost, 2, '.', '') : $cost;
    }

    /** 返回美元金额，数据不完整时返回原因。 */
    public static function calculate(array $values): float|string
    {
        $price = trim((string) ($values['price'] ?? ''));
        $grams = trim((string) ($values['weight'] ?? ''));

        return match (true) {
            $price === '' && $grams === '' => '缺采购价和重量',
            $price === '' => '缺采购价',
            $grams === '' => '缺重量',
            !is_numeric($price) || $price < 0 => '采购价异常',
            !is_numeric($grams) || $grams < 0 => '重量异常',
            default => round(($price + $grams / 1000 * 80 + self::HANDLING_FEE_RMB) / 6.5, 2),
        };
    }
}
