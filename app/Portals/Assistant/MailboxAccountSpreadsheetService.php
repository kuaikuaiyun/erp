<?php

namespace App\Portals\Assistant;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MailboxAccountSpreadsheetService
{
    public const HEADERS = ['邮箱账号', '邮箱类型', '邮箱登录密码', '客户端授权码', '备注', '是否启用'];

    public function template(): StreamedResponse
    {
        return $this->download([
            ['example@gmail.com', 'Gmail', '网页登录密码', 'Google 应用专用密码', '示例账号', '是'],
            ['example@163.com', '163邮箱', '网页登录密码', '163 客户端授权码', '', '是'],
            ['example@outlook.com', 'Outlook', '网页登录密码', '', '需提前设置自动转发', '是'],
        ], '邮箱账号导入模板', '邮箱账号导入模板.xlsx', true);
    }

    public function export(Collection $accounts, string $departmentName): StreamedResponse
    {
        $rows = $accounts->map(fn ($account) => [
            $account->email,
            ['gmail' => 'Gmail', '163' => '163邮箱', 'outlook' => 'Outlook'][$account->provider] ?? $account->provider,
            filled($account->getRawOriginal('login_password')) ? '已加密保存' : '未填写',
            filled($account->getRawOriginal('credential')) ? '已加密保存' : '未填写',
            $account->remark ?? '',
            $account->is_enabled ? '是' : '否',
        ])->all();
        $safe = str_replace(['\\', '/', ':', '*', '?', '"', '<', '>', '|'], '-', $departmentName);
        return $this->download($rows, $departmentName.' 邮箱账号', $safe.'-邮箱账号-'.now()->format('Ymd-His').'.xlsx');
    }

    public function read(UploadedFile $file): array
    {
        $sheet = IOFactory::load($file->getRealPath())->getActiveSheet();
        $headerRow = null;
        for ($row = 1; $row <= min(10, $sheet->getHighestRow()); $row++) {
            $values = array_map(fn ($value) => trim((string) $value), $sheet->rangeToArray("A{$row}:F{$row}")[0]);
            if (in_array('邮箱账号', $values, true)) { $headerRow = $row; break; }
        }
        if ($headerRow === null) throw new \RuntimeException('未找到模板表头，请下载最新模板后填写。');
        $headers = array_map(fn ($value) => trim((string) $value), $sheet->rangeToArray("A{$headerRow}:F{$headerRow}")[0]);
        $rows = [];
        for ($row = $headerRow + 1; $row <= $sheet->getHighestRow(); $row++) {
            $values = array_map(fn ($value) => trim((string) $value), $sheet->rangeToArray("A{$row}:F{$row}")[0]);
            if (implode('', $values) === '') continue;
            $item = ['_row' => $row];
            foreach ($headers as $index => $header) $item[$header] = $values[$index] ?? '';
            $rows[] = $item;
        }
        return $rows;
    }

    private function download(array $rows, string $title, string $filename, bool $template = false): StreamedResponse
    {
        $book = new Spreadsheet(); $sheet = $book->getActiveSheet(); $sheet->setTitle('邮箱账号'); $sheet->setShowGridlines(false);
        $sheet->mergeCells('A1:F1')->setCellValue('A1', $title);
        $sheet->mergeCells('A2:F2')->setCellValue('A2', $template ? '邮箱类型填写 Gmail、163邮箱或 Outlook；再次导入相同邮箱会更新信息。' : '为保障安全，导出文件不包含任何明文密码或授权码。');
        $sheet->fromArray(self::HEADERS, null, 'A4'); if ($rows !== []) $sheet->fromArray($rows, null, 'A5');
        $last = max(5, 4 + count($rows)); $sheet->freezePane('A5')->setAutoFilter("A4:F{$last}");
        $sheet->getStyle('A1:F1')->applyFromArray(['font'=>['bold'=>true,'size'=>16,'color'=>['rgb'=>'17324D']],'fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>'EAF4FA']]]);
        $sheet->getStyle('A2:F2')->applyFromArray(['font'=>['color'=>['rgb'=>'526B7D']],'fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>'F5F8FA']]]);
        $sheet->getStyle("A4:F{$last}")->applyFromArray(['alignment'=>['vertical'=>Alignment::VERTICAL_CENTER],'borders'=>['allBorders'=>['borderStyle'=>Border::BORDER_THIN,'color'=>['rgb'=>'000000']]]]);
        $sheet->getStyle('A4:F4')->applyFromArray(['font'=>['bold'=>true,'color'=>['rgb'=>'FFFFFF']],'fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>'278DC1']],'alignment'=>['horizontal'=>Alignment::HORIZONTAL_CENTER]]);
        foreach (['A'=>30,'B'=>16,'C'=>22,'D'=>24,'E'=>34,'F'=>12] as $column=>$width) $sheet->getColumnDimension($column)->setWidth($width);
        return response()->streamDownload(function () use ($book): void {(new Xlsx($book))->save('php://output');$book->disconnectWorksheets();}, $filename, ['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
