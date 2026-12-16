<?php

namespace App\Portals\Uppay;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class RiskResultExport
{
    public static function download(int $period, string $dimension, ?object $batch, iterable $alerts, iterable $accounts): StreamedResponse
    {
        return response()->streamDownload(function () use ($period, $dimension, $batch, $alerts, $accounts) {
            $book = new Spreadsheet();
            $sheet = $book->getActiveSheet()->setTitle('检查结果');
            $sheet->fromArray(['通道账户', '结果维度', '分组', '项目', '域名', '运营', '团队', '地区', '负责人', '币种',
                '检查范围', '订单开始日', '订单结束日', '基准日', '成功订单', '预估合计占比', '参考样本数',
                '中位数', '去极值平均值', 'P75 黄线', 'P85 红线', '预警状态']);
            $sheet->freezePane('A2');
            $sheet->getDefaultColumnDimension()->setWidth(18);
            foreach (['C', 'E', 'K'] as $column) $sheet->getColumnDimension($column)->setWidth(30);
            $sheet->getStyle('A1:V1')->getFont()->setBold(true);
            $i = 1;
            foreach ($alerts as $row) {
                $i++;
                $labels = [
                    $accounts[$row->account] ?? ($row->account ?: '全部账户'), $dimension, $row->domain, $row->project,
                    $row->dimension === 'domain' ? $row->domain : ($row->domain_names ?? ''),
                    ($row->owner_names ?? '') ?: $row->owner, $row->team_name, $row->region_label, $row->owner ?: '待分配',
                    $row->currency, $batch->range_label ?? "下单后第 0–{$period} 天",
                    $batch->orders_from, $batch->orders_to, $batch->covered_through ?? $batch->orders_to,
                ];
                foreach ($labels as $index => $value) {
                    $sheet->setCellValueExplicit([$index + 1, $i], (string) $value, DataType::TYPE_STRING);
                }
                $sheet->fromArray([$row->orders, $row->ratio, $row->peers, $row->median, $row->trimmed_mean,
                    $row->yellow_line, $row->red_line, $row->status === 'red' ? '红色异常' : '黄色关注'], null, "O$i", true);
            }
            if ($i > 1) {
                foreach (["P2:P$i", "R2:U$i"] as $range) {
                    $sheet->getStyle($range)->getNumberFormat()->setFormatCode('0.00%');
                }
            }
            $sheet->setAutoFilter("A1:V$i");
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, "域名风控-{$period}天-{$dimension}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
