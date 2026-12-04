<?php

namespace App\Portals\Assistant;

use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdvertisingAccountSpreadsheetService
{
    public const HEADERS = ['所属部门', '运营人员账号', '代理', '社媒', '账号名称', '账号编号', '绑定店铺域名（可空）', '时区（可空）'];

    public function template(): StreamedResponse
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('广告账号导入');
        $sheet->setShowGridlines(false);
        $sheet->mergeCells('A1:H1')->setCellValue('A1', '广告账号批量导入模板');
        $sheet->mergeCells('A2:H2')->setCellValue('A2', '所属部门和运营人员必须匹配；绑定店铺和时区可留空；时区格式示例：-08:00、+08:00。相同账号编号再次导入将更新原记录。');
        $sheet->fromArray(self::HEADERS, null, 'A4');
        $sheet->fromArray([['单包服装厦门一部', 'zhangsan', '代理名称', 'Google', '示例账号', '123-456-7890', '', '']], null, 'A5');
        $sheet->freezePane('A5')->setAutoFilter('A4:H5');
        $sheet->getStyle('A1:H1')->applyFromArray(['font'=>['bold'=>true,'size'=>16,'color'=>['rgb'=>'233B50']]]);
        $sheet->getStyle('A2:H2')->applyFromArray(['font'=>['size'=>10,'color'=>['rgb'=>'526B7D']], 'fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>'F2F6F8']]]);
        $sheet->getStyle('A4:H4')->applyFromArray(['font'=>['bold'=>true,'color'=>['rgb'=>'FFFFFF']], 'fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>'278DC1']], 'alignment'=>['horizontal'=>Alignment::HORIZONTAL_CENTER]]);
        $sheet->getStyle('A5:H5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFF8E5');
        foreach (['A'=>24,'B'=>20,'C'=>20,'D'=>16,'E'=>24,'F'=>24,'G'=>32,'H'=>16] as $column=>$width) $sheet->getColumnDimension($column)->setWidth($width);

        return response()->streamDownload(function () use ($book): void {
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, '广告账号导入模板.xlsx', ['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** @return list<array<string, string>> */
    public function read(UploadedFile $file): array
    {
        $sheet = IOFactory::load($file->getRealPath())->getActiveSheet();
        $headerRow = null;
        for ($row = 1; $row <= min(10, $sheet->getHighestRow()); $row++) {
            $values = array_map(fn ($value) => trim((string) $value), $sheet->rangeToArray("A{$row}:H{$row}")[0]);
            if (in_array('账号编号', $values, true)) { $headerRow = $row; break; }
        }
        if ($headerRow === null) throw new \RuntimeException('未找到模板表头，请下载最新模板后填写。');
        $headers = array_map(fn ($value) => trim((string) $value), $sheet->rangeToArray("A{$headerRow}:H{$headerRow}")[0]);
        $rows = [];
        for ($row = $headerRow + 1; $row <= $sheet->getHighestRow(); $row++) {
            $values = array_map(fn ($value) => trim((string) $value), $sheet->rangeToArray("A{$row}:H{$row}")[0]);
            if (implode('', $values) === '') continue;
            $item = ['_row'=>(string)$row];
            foreach ($headers as $index => $header) $item[$header] = $values[$index] ?? '';
            $rows[] = $item;
        }
        return $rows;
    }
}
