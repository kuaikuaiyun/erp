<?php

namespace App\Portals\Fashion;

final class PerformanceCalculationHints
{
    // 保留参与运算的小数位，避免用已舍入的手续费解释毛利。
    private static function usd(float $value): string
    {
        $parts = explode('.', number_format($value, 8));
        return '$'.$parts[0].'.'.str_pad(rtrim($parts[1], '0'), 2, '0');
    }

    public static function sales(float $revenue, int $orders, string $scope): array
    {
        $amount = self::usd($revenue);
        $count = number_format($orders);

        return [
            'orders' => "{$scope} · 订单量\n按付款时间统计符合条件的订单，共 {$count} 单。缺少有效交易金额的 NBC / ShopYY 订单仍计单量。",
            'revenue' => "{$scope} · 营业额\n合计 {$count} 单，计入 {$amount}。\nNBC / ShopYY 按实际交易金额求和，其他平台按订单金额求和。",
            'average' => "{$scope} · 客单价\n营业额 ÷ 订单量\n".($orders > 0
                ? "{$amount} ÷ {$count} = $".number_format($revenue / $orders, 2)
                : '没有订单，客单价按 0 显示。'),
        ];
    }

    public static function financials(array $data, array $formula, string $scope): array
    {
        $sales = self::usd($data['operator_daily_revenue'] ?? $data['revenue']);
        $actual = self::usd($data['actual_ad_spend']);
        $book = self::usd($data['book_ad_spend']);
        $service = self::usd($data['service_fee']);
        $fee = self::usd($data['store_fee']);
        $misc = '¥'.number_format($data['misc_fee_rmb'], 2);
        $miscUsd = self::usd($data['misc_fee_usd']);
        $rate = $formula['usd_to_rmb_rate'];
        $profitRoi = $formula['profit_roi'];
        $feeRate = '配置手续费 '.rtrim(rtrim(number_format($formula['store_fee_rate'] * 100, 4), '0'), '.').'%';
        $profitRoiLabel = '配置 ROI '.rtrim(rtrim(number_format((float) $profitRoi, 4), '0'), '.');
        $profit = '¥'.number_format($data['profit_rmb'], 2);
        $roi = $data['total_roi'] === null
            ? '实际广告费不大于 0，不计算 ROI。'
            : "{$sales} ÷ {$actual} = ".number_format($data['total_roi'], 2);
        $detail = $data['misc_fee_detail'] ?? null;
        $miscNote = $detail === null
            ? "按运营人员和日期汇总杂费，共 {$misc}，逐笔折合后合计 {$miscUsd}。"
            : ($detail['source'] === 'assistant' ? '助理录入' : '历史广告费提报').' · '.$misc;
        if ($detail && $detail['exchange_rate'] > 0) {
            $label = isset($formula['misc_exchange_rate']) ? '本次汇率' : ($detail['source'] === 'assistant' ? '记录汇率' : '项目汇率');
            $miscNote .= "\n人民币 ÷ {$label} = 美元\n{$misc} ÷ {$detail['exchange_rate']} = {$miscUsd}";
        }

        return [
            'book_spend' => "{$scope} · 账面广告费\n汇总审核通过的各媒体账面广告费，合计 {$book}。\n含服务费的实际广告费为 {$actual}。",
            'service_fee' => "{$scope} · 广告服务费\n实际广告费 − 账面广告费\n{$actual} − {$book} = {$service}",
            'store_fee' => "{$scope} · 店铺手续费\n营业额 × 配置手续费比例\n{$sales} × {$feeRate} = {$fee}",
            'misc_fee' => "{$scope} · 杂费\n{$miscNote}",
            'roi' => "{$scope} · 总 ROI\n营业额 ÷（账面广告费 + 服务费）\n{$roi}\n实际广告费已含服务费。",
            'profit' => "{$scope} · 毛利\n（营业额 ÷ 配置 ROI − 实际广告费 − 店铺手续费）× 汇率 − 人民币杂费\n"
                ."({$sales} ÷ {$profitRoiLabel} − {$actual} − {$feeRate} × {$sales}) × {$rate} − {$misc} = {$profit}\n店铺手续费按未舍入金额计算。",
        ];
    }
}
