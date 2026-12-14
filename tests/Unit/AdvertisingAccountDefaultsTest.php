<?php

namespace Tests\Unit;

use App\Portals\Assistant\AdvertisingAccountDefaultsService;
use App\Portals\Operation\AdvertisingReportSpreadsheetService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class AdvertisingAccountDefaultsTest extends TestCase
{
    private AdvertisingAccountDefaultsService $defaults;
    private array $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.database.connection' => 'account_test', 'database.connections.account_test' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        $db = DB::connection('account_test');
        $db->statement('CREATE TABLE assistant_advertising_accounts (
            id INTEGER PRIMARY KEY, assistant_department_id INTEGER, is_enabled INTEGER,
            advertising_agency_id INTEGER, advertising_media_id INTEGER, agency TEXT, media TEXT,
            account_name TEXT, account_number TEXT, timezone TEXT, updated_at TEXT,
            assistant_domain_store_id INTEGER, store_domain TEXT
        )');
        $base = ['assistant_department_id' => 1, 'is_enabled' => 1, 'advertising_agency_id' => 9,
            'advertising_media_id' => 4, 'agency' => 'Agency', 'media' => 'Facebook',
            'account_name' => 'Target', 'account_number' => '001', 'timezone' => '+05:30'];
        foreach ([[], ['account_number' => '1', 'timezone' => null], ['assistant_department_id' => 2, 'account_name' => 'Other'],
            ['account_number' => '22', 'is_enabled' => 0], ['account_number' => 'A-2'], ['account_number' => '12-34']] as $row) {
            $db->table('assistant_advertising_accounts')->insert($row + $base);
        }
        $this->defaults = new AdvertisingAccountDefaultsService;
        $this->accounts = $this->defaults->forDepartments([1, 2]);
    }

    public function test_exact_number_scope_and_department_priority(): void
    {
        $this->assertSame('Target', $this->accounts['001']['account_name']);
        $this->assertSame('Other', $this->defaults->forDepartments([2, 1])['001']['account_name']);
        $this->assertSame('', $this->accounts['1']['timezone']);
        $this->assertArrayNotHasKey('22', $this->accounts);
        $this->assertSame([], $this->defaults->forDepartments([]));
        foreach (['A-2' => true, '12-34' => true, '23-45' => false, '22' => false, '23--45' => false, 'B-2' => false] as $number => $expected) {
            $this->assertSame($expected, Validator::make(['number' => (string) $number], [
                'number' => [$this->defaults->numberRule($this->accounts)],
            ])->passes());
        }
    }

    public function test_all_four_forms_override_modified_or_omitted_locked_fields(): void
    {
        foreach ([['ads', true], ['advertising', false], ['ads', false], ['entries', false]] as [$group, $id]) {
            $media = $group === 'ads' ? 'media_source' : 'media';
            $manual = ['account_number' => '567', 'account_name' => 'Manual'];
            $request = Request::create('/', 'POST', [$group => [
                9 => ['account_number' => ' 001 ', 'agency' => 'Edited', 'timezone' => '-08:00', 'account_name' => 'Edited'],
                13 => ['account_number' => '1', 'timezone' => '+08:00'],
                16 => $manual,
            ]]);
            $this->defaults->applyToRequest($request, $group, $this->accounts, $id);
            $rows = $request->input($group);
            $this->assertSame($id ? '9' : 'Agency', $rows[9]['agency']);
            $this->assertSame('Facebook', $rows[9][$media]);
            $this->assertSame('Target', $rows[9]['account_name']);
            $this->assertSame('+05:30', $rows[9]['timezone']);
            $this->assertSame('+08:00', $rows[13]['timezone']);
            $validator = Validator::make($request->all(), [
                $group.'.*.account_number' => ['required', 'string', $this->defaults->numberRule($this->accounts)],
            ]);
            $this->assertSame([$group.'.16.account_number'], $validator->errors()->keys());
        }
    }

    public function test_numeric_formats_resolve_to_the_stored_number_for_all_forms_and_imports(): void
    {
        foreach (['481-448-9847', '4814489847'] as $stored) {
            $accounts = [$stored => $this->accounts['001']];
            foreach (['481-448-9847', '4814489847', '481 448 9847', '481－448　9847'] as $input) {
                foreach ([['ads', true], ['advertising', false], ['ads', false], ['entries', false]] as [$group, $asId]) {
                    $request = Request::create('/', 'POST', [$group => [['account_number' => $input]]]);
                    $this->defaults->applyToRequest($request, $group, $accounts, $asId);
                    $row = $request->input($group.'.0');
                    $this->assertSame($stored, $row['account_number']);
                    $this->assertSame($asId ? '9' : 'Agency', $row['agency']);
                    $this->assertSame('Facebook', $row[$group === 'ads' ? 'media_source' : 'media']);
                    $this->assertSame('Target', $row['account_name']);
                    $this->assertSame('+05:30', $row['timezone']);
                }
                $this->assertTrue(Validator::make(['number' => $input], [
                    'number' => [$this->defaults->numberRule($accounts)],
                ])->passes());
                $row = $this->defaults->applyToImport(['row' => 2, 'account_number' => $input], $accounts);
                $this->assertSame($stored, $row['account_number']);
            }
        }
    }

    public function test_ambiguous_variants_require_an_exact_match_and_keep_leading_zeros(): void
    {
        $accounts = $this->accounts + ['1234' => $this->accounts['1']];
        $rule = $this->defaults->numberRule($accounts);
        foreach (['12 34', 'A2', '2-2', '01-234'] as $number) {
            $this->assertFalse(Validator::make(compact('number'), ['number' => [$rule]])->passes());
        }
        $request = Request::create('/', 'POST', ['ads' => [
            ['account_number' => '12-34'], ['account_number' => '1234', 'timezone' => '-08:00'],
            ['account_number' => '12 34'], ['account_number' => '0-01'],
        ]]);
        $this->defaults->applyToRequest($request, 'ads', $accounts);
        $this->assertSame('+05:30', $request->input('ads.0.timezone'));
        $this->assertSame('-08:00', $request->input('ads.1.timezone'));
        $this->assertFalse($request->has('ads.2.agency'));
        $this->assertSame('001', $request->input('ads.3.account_number'));

        $lookup = $this->defaults->importLookup([1]);
        $this->assertSame('12-34', $this->defaults->applyToImport(['row' => 5, 'account_number' => '12 34'], $lookup)['account_number']);
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(__('advertising.ambiguous_import', ['row' => 7]));
        $this->defaults->applyToImport(['row' => 7, 'account_number' => '12 34'], $accounts);
    }

    public function test_first_timezone_is_kept_including_when_a_second_form_is_stale(): void
    {
        $this->defaults->syncMatchedStore($this->accounts['1'], [
            'assistant_domain_store_id' => 4, 'store_domain' => 'demo.test', 'timezone' => '+08:00',
        ]);
        $this->defaults->fillMissingTimezone($this->accounts['1'], '-08:00');
        $accounts = $this->defaults->forDepartments([1]);
        $this->assertSame('+08:00', $accounts['1']['timezone']);
        $this->assertSame('+05:30', $accounts['001']['timezone']);
    }

    public function test_xlsx_with_screenshot_can_omit_matched_account_details(): void
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->fromArray([
            ['提报日期', '运营人员', '广告代理', '广告社媒', '广告账户名称', '广告账户编号', '账面广告费($)', '广告消耗截图'],
            ['2026-12-14', 'Operator', null, null, null, '001', 100],
        ]);
        $drawing = new MemoryDrawing;
        $drawing->setImageResource(imagecreatetruecolor(10, 10));
        $drawing->setRenderingFunction(MemoryDrawing::RENDERING_PNG);
        $drawing->setMimeType(MemoryDrawing::MIMETYPE_PNG);
        $drawing->setCoordinates('H2');
        $drawing->setWorksheet($sheet);
        $file = tmpfile();
        $path = stream_get_meta_data($file)['uri'];
        try {
            (new Xlsx($book))->save($path);
            $rows = (new AdvertisingReportSpreadsheetService)->read(new UploadedFile($path, 'ads.xlsx', test: true));
            $row = $this->defaults->applyToImport($rows[0], $this->accounts);
            $this->assertSame('001', $row['account_number']);
            $this->assertSame('Target', $row['account_name']);
            $this->assertSame('+05:30', $row['timezone']);
            $this->assertSame('png', $row['image_extension']);
        } finally {
            fclose($file);
        }
    }

    public function test_import_uses_account_fields_and_rejects_unknown_rows_even_with_manual_details(): void
    {
        $row = ['row' => 4, 'account_number' => '001', 'agency_name' => 'Wrong', 'media_source' => '', 'account_name' => ''];
        $matched = $this->defaults->applyToImport($row, $this->accounts);
        $this->assertSame('Agency', $matched['agency_name']);
        $this->assertSame('Facebook', $matched['media_source']);
        $this->assertSame('Target', $matched['account_name']);
        $this->assertSame('+05:30', $matched['timezone']);
        $this->expectException(\InvalidArgumentException::class);
        $this->defaults->applyToImport($matched, []);
    }
}
