<?php

namespace App\Portals\Logistics;

use App\Models\AdminUser;
use App\Models\LogisticsOrder;
use App\Models\LogisticsSyncLog;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManualDeliveryMarkService
{
    public const MAX_ROWS = 1000;

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $workbook = new Spreadsheet();
            $sheet = $workbook->getActiveSheet();
            $sheet->setCellValueExplicit('A1', __('logistics.manual_delivery.tracking_number'), DataType::TYPE_STRING);
            $sheet->getStyle('A1:A'.(self::MAX_ROWS + 1))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            $sheet->getColumnDimension('A')->setWidth(34);
            $sheet->getStyle('A1')->getFont()->setBold(true);
            try {
                IOFactory::createWriter($workbook, 'Xlsx')->save('php://output');
            } finally {
                $workbook->disconnectWorksheets();
            }
        }, __('logistics.manual_delivery.template_filename'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** @return list<array{row:int,number:string,status:string,order_id:?int}> */
    public function preview(UploadedFile $file, Builder $orders): array
    {
        $rows = $this->read($file);
        $seen = [];
        $entries = [];
        foreach ($rows as $row => $value) {
            $number = trim((string) $value);
            if ($number === '') {
                continue;
            }

            $key = strtoupper($number);
            $status = 'ready';
            if (!preg_match('/\A[A-Z0-9][A-Z0-9._\/-]{0,190}\z/', $key)) {
                $status = 'invalid';
            } elseif (isset($seen[$key])) {
                $status = 'duplicate';
            } else {
                $seen[$key] = true;
            }

            $entries[] = ['row' => $row, 'number' => mb_substr($number, 0, 191), 'status' => $status, 'order_id' => null];
        }
        if ($entries === []) {
            throw new DomainException(__('logistics.manual_delivery.errors.empty'));
        }

        $matches = $this->matches($orders, $seen);
        foreach ($entries as &$entry) {
            if ($entry['status'] !== 'ready') {
                continue;
            }
            $match = $matches[strtoupper($entry['number'])] ?? null;
            $entry['status'] = $match['status'] ?? 'not_found';
            $entry['order_id'] = $match['id'] ?? null;
        }
        unset($entry);

        return $entries;
    }

    public function apply(array $entries, Builder $orders, AdminUser $actor): array
    {
        $ready = collect($entries)->where('status', 'ready');
        $requested = $ready->mapWithKeys(fn (array $entry) => [strtoupper($entry['number']) => true])->all();
        $connection = $orders->getModel()->getConnection();

        return $connection->transaction(function () use ($ready, $requested, $orders, $actor): array {
            $matches = $this->matches($orders, $requested);
            $targets = (clone $orders)->whereKey($ready->pluck('order_id')->unique()->all())
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $marked = [];
            $skipped = 0;

            foreach ($ready as $entry) {
                $number = strtoupper($entry['number']);
                $match = $matches[$number] ?? null;
                $order = $targets->get($entry['order_id']);
                if (!$order || ($match['id'] ?? null) !== $entry['order_id']
                    || !in_array($number, $this->trackingNumbers($order), true)) {
                    $skipped++;
                    continue;
                }
                if (isset($marked[$order->getKey()])) {
                    continue;
                }
                if ($order->manual_delivery_marked_at !== null) {
                    $skipped++;
                    continue;
                }

                $order->forceFill(['manual_delivery_marked_at' => now()])->save();
                $this->log($order, $actor, 'mark', $number);
                $marked[$order->getKey()] = true;
            }

            return ['marked' => count($marked), 'skipped' => $skipped];
        }, 3);
    }

    public function clear(LogisticsOrder $order, AdminUser $actor): void
    {
        $order->getConnection()->transaction(function () use ($order, $actor): void {
            $locked = $order->newQuery()->lockForUpdate()->findOrFail($order->getKey());
            if ($locked->manual_delivery_marked_at === null) {
                return;
            }

            $locked->forceFill(['manual_delivery_marked_at' => null])->save();
            $this->log($locked, $actor, 'clear');
        }, 3);
    }

    private function read(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if ($extension === 'csv') {
            $handle = fopen($file->getRealPath(), 'rb');
            if ($handle === false) {
                throw new DomainException(__('logistics.manual_delivery.errors.read'));
            }
            try {
                if (fread($handle, 3) !== "\xEF\xBB\xBF") {
                    rewind($handle);
                }
                $header = fgetcsv($handle, 0, ',', '"', '');
                $rows = [];
                for ($row = 2; ($values = fgetcsv($handle, 0, ',', '"', '')) !== false; $row++) {
                    if ($row > self::MAX_ROWS + 1) {
                        throw new \LengthException(__('logistics.manual_delivery.errors.limit', ['max' => self::MAX_ROWS]));
                    }
                    $rows[$row] = $values[0] ?? '';
                }
                $this->validateHeader($header[0] ?? null);

                return $rows;
            } finally {
                fclose($handle);
            }
        }
        if ($extension !== 'xlsx') {
            throw new DomainException(__('logistics.manual_delivery.errors.file_type'));
        }

        $reader = IOFactory::createReader('Xlsx');
        try {
            $info = $reader->listWorksheetInfo($file->getRealPath())[0] ?? null;
            if ($info === null) {
                throw new RuntimeException();
            }
            if ($info['totalRows'] > self::MAX_ROWS + 1) {
                throw new \LengthException(__('logistics.manual_delivery.errors.limit', ['max' => self::MAX_ROWS]));
            }
            $reader->setReadDataOnly(true)->setLoadSheetsOnly($info['worksheetName']);
            $reader->setReadFilter(new class implements IReadFilter
            {
                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return $columnAddress === 'A';
                }
            });
            $workbook = $reader->load($file->getRealPath());
        } catch (\LengthException $exception) {
            throw $exception;
        } catch (\Exception $exception) {
            throw new DomainException(__('logistics.manual_delivery.errors.read'), previous: $exception);
        }

        try {
            $sheet = $workbook->getSheet(0);
            $this->validateHeader($sheet->getCell('A1')->getValue());
            $rows = [];
            for ($row = 2; $row <= $info['totalRows']; $row++) {
                $cell = $sheet->getCell('A'.$row);
                $value = $cell->getValue();
                // Long numeric Excel values can have lost digits. Require the original text in that case.
                $rows[$row] = $cell->getDataType() === DataType::TYPE_FORMULA
                    || ($cell->getDataType() === DataType::TYPE_NUMERIC && !preg_match('/\A[0-9]{1,15}\z/D', (string) $value))
                    ? '='.(string) $value : $value;
            }

            return $rows;
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    private function validateHeader(mixed $value): void
    {
        if (!is_string($value) || trim(preg_replace('/^\xEF\xBB\xBF/', '', $value)) !== __('logistics.manual_delivery.tracking_number')) {
            throw new DomainException(__('logistics.manual_delivery.errors.header'));
        }
    }

    private function matches(Builder $orders, array $requested): array
    {
        if ($requested === []) {
            return [];
        }

        $matches = [];
        foreach ((clone $orders)->whereNotNull('tracking_number')->select('id', 'tracking_number', 'manual_delivery_marked_at')->lazyById(1000) as $order) {
            foreach ($this->trackingNumbers($order) as $number) {
                if (!isset($requested[$number])) {
                    continue;
                }
                $matches[$number] = isset($matches[$number])
                    ? ['id' => null, 'status' => 'ambiguous']
                    : ['id' => (int) $order->getKey(), 'status' => $order->manual_delivery_marked_at === null ? 'ready' : 'already_marked'];
            }
        }

        return $matches;
    }

    private function trackingNumbers(LogisticsOrder $order): array
    {
        return array_unique(preg_split('/[\s,;，；]+/u', strtoupper((string) $order->tracking_number), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    private function log(LogisticsOrder $order, AdminUser $actor, string $operation, ?string $number = null): void
    {
        LogisticsSyncLog::query()->create([
            'logistics_order_id' => $order->getKey(), 'source' => 'manual', 'action' => 'manual_delivery_'.$operation,
            'status' => 'success', 'message' => __('logistics.manual_delivery.audit.'.$operation),
            'actor_id' => $actor->getKey(), 'actor_name' => $actor->name,
            'context' => $number !== null ? json_encode(['tracking_number' => $number], JSON_THROW_ON_ERROR) : null,
        ]);
    }
}
