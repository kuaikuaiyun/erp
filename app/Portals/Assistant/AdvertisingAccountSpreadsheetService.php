<?php

namespace App\Portals\Assistant;

use Illuminate\Support\Collection;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdvertisingAccountSpreadsheetService
{
    public const HEADERS = ['代理', '社媒', '账号名称', '账号编号', '时区（可空）'];

    public function template(): StreamedResponse
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('广告账号导入');
        $sheet->setShowGridlines(false);
        $sheet->mergeCells('A1:E1')->setCellValue('A1', '广告账号批量导入模板');
        $sheet->mergeCells('A2:E2')->setCellValue('A2', '广告账号不关联运营人员；时区可留空，格式示例：-08:00、+08:00。相同账号编号再次导入将更新原记录。');
        $sheet->fromArray(self::HEADERS, null, 'A4');
        $sheet->fromArray([['代理名称', 'Google', '示例账号', '123-456-7890', '']], null, 'A5');
        $sheet->freezePane('A5')->setAutoFilter('A4:E5');
        $sheet->getStyle('A1:E1')->applyFromArray(['font'=>['bold'=>true,'size'=>16,'color'=>['rgb'=>'233B50']]]);
        $sheet->getStyle('A2:E2')->applyFromArray(['font'=>['size'=>10,'color'=>['rgb'=>'526B7D']], 'fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>'F2F6F8']]]);
        $sheet->getStyle('A4:E4')->applyFromArray(['font'=>['bold'=>true,'color'=>['rgb'=>'FFFFFF']], 'fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>'278DC1']], 'alignment'=>['horizontal'=>Alignment::HORIZONTAL_CENTER]]);
        $sheet->getStyle('A5:E5')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFF8E5');
        foreach (['A'=>20,'B'=>16,'C'=>24,'D'=>24,'E'=>16] as $column=>$width) $sheet->getColumnDimension($column)->setWidth($width);

        return response()->streamDownload(function () use ($book): void {
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, '广告账号导入模板.xlsx', ['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function export(Collection $accounts, string $departmentName): StreamedResponse
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('广告账号');
        $sheet->setShowGridlines(false);
        $sheet->mergeCells('A1:F1')->setCellValue('A1', $departmentName.'广告账号');
        $sheet->fromArray(['助理部门', '代理', '社媒', '账号名称', '账号编号', '时区'], null, 'A3');
        $rows = $accounts->map(fn ($account): array => [
            $departmentName,
            (string) $account->agency,
            (string) $account->media,
            (string) $account->account_name,
            '',
            $account->timezone ? 'UTC'.$account->timezone : '',
        ])->all();
        if ($rows !== []) $sheet->fromArray($rows, null, 'A4');
        $lastRow = max(3, 3 + count($rows));
        foreach ($accounts->values() as $index => $account) {
            $sheet->setCellValueExplicit('E'.($index + 4), (string) $account->account_number, DataType::TYPE_STRING);
        }
        $sheet->freezePane('A4')->setAutoFilter("A3:F{$lastRow}");
        $sheet->getStyle('A1:F1')->applyFromArray([
            'font'=>['bold'=>true,'size'=>16,'color'=>['rgb'=>'17324D']],
            'fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>'EAF4FA']],
            'alignment'=>['horizontal'=>Alignment::HORIZONTAL_LEFT,'vertical'=>Alignment::VERTICAL_CENTER],
            'borders'=>['bottom'=>['borderStyle'=>Border::BORDER_MEDIUM,'color'=>['rgb'=>'000000']]],
        ]);
        $sheet->getStyle("A3:F{$lastRow}")->applyFromArray([
            'font'=>['size'=>10,'color'=>['rgb'=>'000000']],
            'alignment'=>['vertical'=>Alignment::VERTICAL_CENTER],
            'borders'=>['allBorders'=>['borderStyle'=>Border::BORDER_THIN,'color'=>['rgb'=>'000000']]],
        ]);
        $sheet->getStyle('A3:F3')->applyFromArray([
            'font'=>['bold'=>true,'size'=>11,'color'=>['rgb'=>'FFFFFF']],
            'fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>'278DC1']],
            'alignment'=>['horizontal'=>Alignment::HORIZONTAL_CENTER,'vertical'=>Alignment::VERTICAL_CENTER],
            'borders'=>['allBorders'=>['borderStyle'=>Border::BORDER_THIN,'color'=>['rgb'=>'000000']]],
        ]);
        if ($rows !== []) {
            $sheet->getStyle("A4:C{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("D4:D{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(true);
            $sheet->getStyle("E4:F{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("E4:E{$lastRow}")->getNumberFormat()->setFormatCode('@');
        }
        foreach (['A'=>20,'B'=>20,'C'=>16,'D'=>42,'E'=>22,'F'=>16] as $column=>$width) $sheet->getColumnDimension($column)->setWidth($width);
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->getRowDimension(2)->setRowHeight(8);
        $sheet->getRowDimension(3)->setRowHeight(24);
        for ($row = 4; $row <= $lastRow; $row++) $sheet->getRowDimension($row)->setRowHeight(22);

        $safeDepartment = str_replace(['\\', '/', ':', '*', '?', '"', '<', '>', '|'], '-', $departmentName) ?: '助理部门';
        return response()->streamDownload(function () use ($book): void {
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, $safeDepartment.'-广告账号-'.now()->format('Ymd-His').'.xlsx', ['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** @return list<array<string, string>> */
    public function read(UploadedFile $file): array
    {
        $sheet = IOFactory::load($file->getRealPath())->getActiveSheet();
        $headerRow = null;
        for ($row = 1; $row <= min(10, $sheet->getHighestRow()); $row++) {
            $values = array_map(fn ($value) => trim((string) $value), $sheet->rangeToArray("A{$row}:Z{$row}")[0]);
            if (in_array('账号编号', $values, true)) { $headerRow = $row; break; }
        }
        if ($headerRow === null) throw new \RuntimeException('未找到模板表头，请下载最新模板后填写。');
        $headers = array_map(fn ($value) => trim((string) $value), $sheet->rangeToArray("A{$headerRow}:Z{$headerRow}")[0]);
        $rows = [];
        for ($row = $headerRow + 1; $row <= $sheet->getHighestRow(); $row++) {
            $values = array_map(fn ($value) => trim((string) $value), $sheet->rangeToArray("A{$row}:Z{$row}")[0]);
            if (implode('', $values) === '') continue;
            $item = ['_row'=>(string)$row];
            foreach ($headers as $index => $header) $item[$header] = $values[$index] ?? '';
            $rows[] = $item;
        }
        return $rows;
    }
}
