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
            $sheet->setCellValueExplicit('B1', __('logistics.manual_delivery.status_column'), DataType::TYPE_STRING);
            $sheet->getStyle('A1:A'.(self::MAX_ROWS + 1))->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            $sheet->getColumnDimension('A')->setWidth(34);
            $sheet->getColumnDimension('B')->setWidth(16);
            $sheet->getStyle('A1:B1')->getFont()->setBold(true);
            try {
                IOFactory::createWriter($workbook, 'Xlsx')->save('php://output');
            } finally {
                $workbook->disconnectWorksheets();
            }
        }, __('logistics.manual_delivery.template_filename'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** @return list<array{row:int,number:string,operation:?string,status:string,order_id:?int}> */
    public function preview(UploadedFile $file, Builder $orders): array
    {
        [$hasStatusColumn, $rows] = $this->read($file);
        $operations = [
            __('logistics.manual_delivery.operations.mark') => 'mark',
            __('logistics.manual_delivery.operations.clear') => 'clear',
        ];
        $requested = [];
        $entries = [];
        foreach ($rows as $row => [$trackingValue, $statusValue]) {
            $number = trim((string) $trackingValue);
            $statusValue = trim((string) $statusValue);
            if ($number === '' && $statusValue === '') {
                continue;
            }
            if (!$hasStatusColumn && $statusValue !== '') {
                throw new DomainException(__('logistics.manual_delivery.errors.status_header'));
            }

            $key = strtoupper($number);
            $operation = $hasStatusColumn ? ($operations[$statusValue] ?? null) : 'mark';
            if (!preg_match('/\A[A-Z0-9][A-Z0-9._\/-]{0,190}\z/', $key)) {
                $status = 'invalid';
            } elseif ($operation === null) {
                $status = $statusValue === '' ? 'missing_operation' : 'invalid_operation';
            } elseif (isset($requested[$key][$operation])) {
                $status = 'duplicate';
            } else {
                $status = 'ready';
                $requested[$key][$operation] = true;
            }

            $entries[] = [
                'row' => $row,
                'number' => mb_substr($number, 0, 191),
                'operation' => $operation,
                'status' => $status,
                'order_id' => null,
            ];
        }
        if ($entries === []) {
            throw new DomainException(__('logistics.manual_delivery.errors.empty'));
        }

        $matches = $this->matches($orders, $requested);
        $orderOperations = [];
        foreach ($requested as $number => $actions) {
            $orderId = $matches[$number]['id'] ?? null;
            if ($orderId !== null) {
                $orderOperations[$orderId] = ($orderOperations[$orderId] ?? []) + $actions;
            }
        }

        foreach ($entries as &$entry) {
            if (!in_array($entry['status'], ['ready', 'duplicate'], true)) {
                continue;
            }
            $key = strtoupper($entry['number']);
            $match = $matches[$key] ?? null;
            $orderId = $match['id'] ?? null;
            $entry['order_id'] = $orderId;
            if (count($requested[$key]) > 1 || ($orderId !== null && count($orderOperations[$orderId]) > 1)) {
                $entry['status'] = 'conflict';
            } elseif ($entry['status'] === 'ready') {
                $entry['status'] = match (true) {
                    $match === null => 'not_found',
                    $orderId === null => 'ambiguous',
                    $match['marked'] && $entry['operation'] === 'mark' => 'already_marked',
                    !$match['marked'] && $entry['operation'] === 'clear' => 'not_marked',
                    default => 'ready',
                };
            }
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
            $processed = [];
            $marked = 0;
            $cleared = 0;
            $skipped = 0;

            foreach ($ready as $entry) {
                $number = strtoupper($entry['number']);
                $operation = $entry['operation'] ?? 'mark';
                $match = $matches[$number] ?? null;
                $order = $targets->get($entry['order_id']);
                if (!$order || ($match['id'] ?? null) !== $entry['order_id']
                    || !in_array($number, $this->trackingNumbers($order), true)) {
                    $skipped++;
                    continue;
                }
                if (isset($processed[$order->getKey()])) {
                    continue;
                }
                if (($order->manual_delivery_marked_at !== null) === ($operation === 'mark')) {
                    $skipped++;
                    continue;
                }

                $this->updateMarker($order, $actor, $operation, $number);
                $processed[$order->getKey()] = true;
                if ($operation === 'mark') {
                    $marked++;
                } else {
                    $cleared++;
                }
            }

            return ['marked' => $marked, 'cleared' => $cleared, 'skipped' => $skipped];
        }, 3);
    }

    public function clear(LogisticsOrder $order, AdminUser $actor): void
    {
        $order->getConnection()->transaction(function () use ($order, $actor): void {
            $locked = $order->newQuery()->lockForUpdate()->findOrFail($order->getKey());
            if ($locked->manual_delivery_marked_at === null) {
                return;
            }

            $this->updateMarker($locked, $actor, 'clear');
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
                $hasStatusColumn = $this->validateHeaders($header[0] ?? null, $header[1] ?? null);
                $rows = [];
                for ($row = 2; ($values = fgetcsv($handle, 0, ',', '"', '')) !== false; $row++) {
                    if ($row > self::MAX_ROWS + 1) {
                        throw new \LengthException(__('logistics.manual_delivery.errors.limit', ['max' => self::MAX_ROWS]));
                    }
                    $rows[$row] = [$values[0] ?? '', $values[1] ?? ''];
                }

                return [$hasStatusColumn, $rows];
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
                    return $columnAddress === 'A' || $columnAddress === 'B';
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
            $hasStatusColumn = $this->validateHeaders($sheet->getCell('A1')->getValue(), $sheet->getCell('B1')->getValue());
            $rows = [];
            for ($row = 2; $row <= $info['totalRows']; $row++) {
                $cell = $sheet->getCell('A'.$row);
                $value = $cell->getValue();
                // Long numeric Excel values can have lost digits. Require the original text in that case.
                $trackingValue = $cell->getDataType() === DataType::TYPE_FORMULA
                    || ($cell->getDataType() === DataType::TYPE_NUMERIC && !preg_match('/\A[0-9]{1,15}\z/D', (string) $value))
                    ? '='.(string) $value : $value;
                $statusCell = $sheet->getCell('B'.$row);
                $statusValue = $statusCell->getDataType() === DataType::TYPE_FORMULA ? '=' : $statusCell->getValue();
                $rows[$row] = [$trackingValue, $statusValue];
            }

            return [$hasStatusColumn, $rows];
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    private function validateHeaders(mixed $trackingHeader, mixed $statusHeader): bool
    {
        if (trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $trackingHeader)) !== __('logistics.manual_delivery.tracking_number')) {
            throw new DomainException(__('logistics.manual_delivery.errors.header'));
        }

        $statusHeader = trim((string) $statusHeader);
        if ($statusHeader !== '' && $statusHeader !== __('logistics.manual_delivery.status_column')) {
            throw new DomainException(__('logistics.manual_delivery.errors.status_header'));
        }

        return $statusHeader !== '';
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
                    ? ['id' => null, 'marked' => false]
                    : ['id' => (int) $order->getKey(), 'marked' => $order->manual_delivery_marked_at !== null];
            }
        }

        return $matches;
    }

    private function trackingNumbers(LogisticsOrder $order): array
    {
        return array_unique(preg_split('/[\s,;，；]+/u', strtoupper((string) $order->tracking_number), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    private function updateMarker(LogisticsOrder $order, AdminUser $actor, string $operation, ?string $number = null): void
    {
        $order->forceFill(['manual_delivery_marked_at' => $operation === 'mark' ? now() : null])->save();
        LogisticsSyncLog::query()->create([
            'logistics_order_id' => $order->getKey(), 'source' => 'manual', 'action' => 'manual_delivery_'.$operation,
            'status' => 'success', 'message' => __('logistics.manual_delivery.audit.'.$operation),
            'actor_id' => $actor->getKey(), 'actor_name' => $actor->name,
            'context' => $number !== null ? json_encode(['tracking_number' => $number], JSON_THROW_ON_ERROR) : null,
        ]);
    }
}
