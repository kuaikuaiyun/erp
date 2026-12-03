<?php

namespace App\Portals\Assistant;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LegacyPerformanceExcelTemplate
{
    public function download(): StreamedResponse
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('历史业绩导入');
        $sheet->setShowGridlines(false);
        $sheet->mergeCells('A1:L1')->setCellValue('A1', '单包百货历史业绩导入模板');
        $sheet->mergeCells('A2:L2')->setCellValue('A2', '旧记录ID可留空。相同ID或相同运营、日期、项目、店铺和渠道再次导入时更新原记录。金额统一填写USD。');
        $sheet->fromArray(LegacyPerformanceExcelImporter::headers(), null, 'A4');
        $sheet->fromArray([[34, '2026-08-24', 'zhangsan', '张三', '运营二部', '二部单包百货', 'example.com', 'Facebook', 10, 299.90, 100.00, 3.00]], null, 'A5');
        $sheet->freezePane('A5')->setAutoFilter('A4:L5');
        $sheet->getStyle('A1:L1')->applyFromArray(['font'=>['bold'=>true,'size'=>16,'color'=>['rgb'=>'233B50']]]);
        $sheet->getStyle('A2:L2')->applyFromArray(['font'=>['size'=>10,'color'=>['rgb'=>'526B7D']], 'fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>'F2F6F8']]]);
        $sheet->getStyle('A4:L4')->applyFromArray(['font'=>['bold'=>true,'color'=>['rgb'=>'FFFFFF']], 'fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>'336B87']], 'alignment'=>['horizontal'=>Alignment::HORIZONTAL_CENTER,'vertical'=>Alignment::VERTICAL_CENTER]]);
        $sheet->getStyle('A5:L5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFF2CC');
        $sheet->getStyle('B5:B5000')->getNumberFormat()->setFormatCode('yyyy-mm-dd');
        $sheet->getStyle('I5:I5000')->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle('J5:L5000')->getNumberFormat()->setFormatCode('0.00');
        foreach (['A'=>14,'B'=>14,'C'=>18,'D'=>16,'E'=>18,'F'=>22,'G'=>30,'H'=>16,'I'=>12,'J'=>18,'K'=>18,'L'=>12] as $column=>$width) $sheet->getColumnDimension($column)->setWidth($width);
        $sheet->getRowDimension(4)->setRowHeight(22);

        return response()->streamDownload(function () use ($book): void {
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, '单包百货历史业绩导入模板.xlsx', ['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
