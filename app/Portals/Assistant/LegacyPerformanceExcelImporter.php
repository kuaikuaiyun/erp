<?php

namespace App\Portals\Assistant;

use App\Models\AdminUser;
use App\Models\LegacyOperationPerformance;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as SpreadsheetDate;
use RuntimeException;

class LegacyPerformanceExcelImporter
{
    private const HEADERS = [
        '旧记录ID', '日期', '运营账号', '运营姓名', '部门', '项目名称', '店铺或域名',
        '渠道', '订单量', '营业额(USD)', '广告费(USD)', 'ROI',
    ];

    /** @return array{read:int,imported:int,skipped:int,unmatched_users:int} */
    public function import(UploadedFile $file, int $importedBy): array
    {
        try {
            $sheet = IOFactory::load($file->getRealPath())->getActiveSheet();
        } catch (\Throwable $exception) {
            throw new RuntimeException('Excel 文件无法读取，请使用系统模板并保存为 xlsx 或 xls 格式。', previous: $exception);
        }

        $headerRow = $this->findHeaderRow($sheet->toArray(null, true, true, false));
        if ($headerRow === null) {
            throw new RuntimeException('未找到模板标题行，请先下载系统模板填写。');
        }
        $rows = $sheet->toArray(null, true, true, false);
        $headers = array_map(fn ($value): string => trim((string) $value), $rows[$headerRow]);
        $columns = array_flip($headers);
        $users = AdminUser::query()->get(['id', 'username'])->keyBy(fn (AdminUser $user) => mb_strtolower(trim((string) $user->username)));
        $batch = [];
        $read = $imported = $skipped = 0;

        foreach (array_slice($rows, $headerRow + 1, null, true) as $rowNumber => $row) {
            if (collect($row)->filter(fn ($value) => $value !== null && trim((string) $value) !== '')->isEmpty()) continue;
            $read++;
            $value = fn (string $name) => $row[$columns[$name] ?? -1] ?? null;
            $projectName = trim((string) $value('项目名称'));
            if ($projectName !== '' && ! str_contains($projectName, '单包百货')) {
                $skipped++;
                continue;
            }
            $date = $this->dateValue($value('日期'), $rowNumber + 1);
            $username = trim((string) $value('运营账号'));
            if ($username === '') throw new RuntimeException('第 '.($rowNumber + 1).' 行缺少运营账号。');
            $orders = $this->numberValue($value('订单量'), '订单量', $rowNumber + 1);
            $sales = $this->numberValue($value('营业额(USD)'), '营业额', $rowNumber + 1);
            $sourceId = trim((string) $value('旧记录ID'));
            if ($sourceId === '' || ! ctype_digit($sourceId)) {
                $sourceId = (string) hexdec(substr(hash('sha256', implode('|', [$username, $date, $projectName, (string) $value('店铺或域名'), (string) $value('渠道')])), 0, 15));
            }
            $user = $users->get(mb_strtolower($username));
            $batch[] = [
                'source_system' => 'performance_excel', 'source_id' => (int) $sourceId,
                'project_code' => 'danbao-general', 'admin_user_id' => $user?->id,
                'submitter_username' => $username, 'employee_name' => trim((string) $value('运营姓名')),
                'department_name' => trim((string) $value('部门')), 'work_date' => $date,
                'sales_usd' => $sales, 'orders' => max(0, (int) $orders),
                'roi' => $this->nullableNumber($value('ROI')), 'store_reference' => trim((string) $value('店铺或域名')),
                'channel' => trim((string) $value('渠道')), 'team_name' => $projectName,
                'responsible_person' => trim((string) $value('运营姓名')),
                'ad_spend_usd' => $this->nullableNumber($value('广告费(USD)')) ?? 0,
                'source_created_at' => null, 'imported_by' => $importedBy, 'created_at' => now(), 'updated_at' => now(),
            ];
            $imported++;
            if (count($batch) >= 500) { $this->upsert($batch); $batch = []; }
        }
        if ($batch !== []) $this->upsert($batch);
        if ($read === 0) throw new RuntimeException('Excel 中没有可导入的数据行。');
        $unmatched = LegacyOperationPerformance::query()->where('project_code', 'danbao-general')->whereNull('admin_user_id')->distinct()->count('submitter_username');
        return compact('read', 'imported', 'skipped') + ['unmatched_users' => $unmatched];
    }

    /** @param array<int,array<int,mixed>> $rows */
    private function findHeaderRow(array $rows): ?int
    {
        foreach (array_slice($rows, 0, 10, true) as $index => $row) {
            $headers = array_map(fn ($value): string => trim((string) $value), $row);
            if (count(array_intersect(['日期', '运营账号', '订单量', '营业额(USD)'], $headers)) === 4) return $index;
        }
        return null;
    }

    private function dateValue(mixed $value, int $row): string
    {
        try {
            if (is_numeric($value)) return CarbonImmutable::instance(SpreadsheetDate::excelToDateTimeObject((float) $value))->format('Y-m-d');
            return CarbonImmutable::parse(trim((string) $value))->format('Y-m-d');
        } catch (\Throwable) { throw new RuntimeException("第 {$row} 行日期格式不正确。"); }
    }

    private function numberValue(mixed $value, string $field, int $row): float
    {
        if (! is_numeric($value)) throw new RuntimeException("第 {$row} 行{$field}必须是数字。");
        return (float) $value;
    }

    private function nullableNumber(mixed $value): ?float
    {
        return $value === null || trim((string) $value) === '' ? null : (is_numeric($value) ? (float) $value : null);
    }

    /** @param list<array<string,mixed>> $rows */
    private function upsert(array $rows): void
    {
        DB::table('legacy_operation_performances')->upsert($rows, ['source_system', 'source_id'], [
            'project_code','admin_user_id','submitter_username','employee_name','department_name','work_date','sales_usd','orders','roi',
            'store_reference','channel','team_name','responsible_person','ad_spend_usd','source_created_at','imported_by','updated_at',
        ]);
    }

    /** @return list<string> */
    public static function headers(): array { return self::HEADERS; }
}
