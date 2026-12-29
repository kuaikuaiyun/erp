<?php

namespace App\Portals\Logistics;

use App\Models\LogisticsOrder;
use App\Models\LogisticsPayPalRefund;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LogisticsOrderSpreadsheetService
{
    private const TYPE_TEXT = 'text';

    private const TYPE_MONEY = 'money';

    private const TYPE_RATE = 'rate';

    private const TYPE_MULTILINE = 'multiline';

    public function __construct(
        private readonly StreamedXlsxWriter $streamedWriter,
        private readonly LogisticsOrderOperations $operations,
    ) {}

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: float|int}>
     */
    private static function columns(): array
    {
        return [
            ['编号', 'id', self::TYPE_TEXT, 12],
            ['Shopify订单号', 'shopify_order_number', self::TYPE_TEXT, 16],
            ['通途订单号', 'tongtu_order_number', self::TYPE_TEXT, 24],
            ['本订单ID', 'shopify_order_id', self::TYPE_TEXT, 24],
            ['店铺名称', 'store_name', self::TYPE_TEXT, 18],
            ['来源Shopify域名', 'source_shop_domain', self::TYPE_TEXT, 28],
            [__('logistics.orders.first_order_store_information'), 'first_order_store_information', self::TYPE_MULTILINE, 70],
            [__('logistics.orders.list.owner'), 'assigned_owner_name', self::TYPE_TEXT, 18],
            ['所属组', 'group_names', self::TYPE_TEXT, 22],
            ['是否加购', 'is_add_on', self::TYPE_TEXT, 14],
            ['订阅类型', 'subscription_type', self::TYPE_TEXT, 14],
            ['订阅复购原订单ID', 'subscription_origin_order_id', self::TYPE_TEXT, 24],
            ['订阅状态', 'subscription_status', self::TYPE_TEXT, 14],
            [__('logistics.product_statistics.headers.product_code'), 'tongtu_product_code', self::TYPE_MULTILINE, 28],
            [__('logistics.product_statistics.headers.tongtu_sku'), 'tongtu_sku', self::TYPE_MULTILINE, 30],
            ['通途配货名称', 'tongtu_product_name', self::TYPE_MULTILINE, 34],
            ['出单数量', 'sale_quantity', self::TYPE_MULTILINE, 14],
            ['出单产品重量', 'sale_product_weight', self::TYPE_MULTILINE, 18],
            ['支付状态', 'payment_status', self::TYPE_TEXT, 14],
            ['支付方式', 'payment_method', self::TYPE_TEXT, 18],
            ['支付渠道', 'payment_gateway', self::TYPE_TEXT, 18],
            ['实付金额（USD）', 'paid_amount_usd', self::TYPE_MONEY, 16],
            ['付款时间', 'paid_at', self::TYPE_TEXT, 20],
            ['总运费（USD）', 'total_shipping_usd', self::TYPE_MONEY, 16],
            ['PayPal实际退款（逐笔）', 'paypal_actual_refunds', self::TYPE_MULTILINE, 48],
            ['信用卡实际退款（逐笔）', 'credit_card_actual_refunds', self::TYPE_MULTILINE, 52],
            [__('logistics.orders.export.paypal_refund_reason'), 'paypal_refund_reasons', self::TYPE_MULTILINE, 50],
            [__('logistics.orders.export.credit_card_refund_reason'), 'credit_card_refund_reasons', self::TYPE_MULTILINE, 32],
            [__('logistics.orders.export.paypal_dispute_id'), 'paypal_dispute_ids', self::TYPE_MULTILINE, 27],
            [__('logistics.orders.export.refund_total'), 'actual_refund_total_usd', self::TYPE_MONEY, 20],
            [__('logistics.orders.export.collection_account'), 'collection_account', self::TYPE_TEXT, 30],
            ['收款账号邮箱', 'collection_account_email', self::TYPE_TEXT, 28],
            ['交易号', 'transaction_id', self::TYPE_TEXT, 26],
            ['账单号', 'bill_number', self::TYPE_TEXT, 24],
            [__('logistics.orders.export.payment_gateway_order_id'), 'payment_gateway_order_id', self::TYPE_MULTILINE, 28],
            ['买家名称', 'buyer_name', self::TYPE_TEXT, 20],
            ['Email', 'buyer_email', self::TYPE_TEXT, 28],
            ['目的地', 'destination', self::TYPE_TEXT, 32],
            ['物流公司', 'shipping_company', self::TYPE_TEXT, 20],
            ['跟踪单号', 'tracking_number', self::TYPE_MULTILINE, 26],
            ['物流状态', 'logistics_status', self::TYPE_TEXT, 16],
            ['订单创建时间', 'order_created_at', self::TYPE_TEXT, 20],
            ['数据状态', 'data_status', self::TYPE_TEXT, 20],
            [__('logistics.orders.operating_history.department'), 'operating_department', self::TYPE_TEXT, 24],
            [__('logistics.orders.operating_history.region'), 'operating_region', self::TYPE_TEXT, 16],
            [__('logistics.orders.operating_history.project'), 'operating_project', self::TYPE_TEXT, 29],
        ];
    }

    /** @return list<string> */
    public function requiredOrderColumns(): array
    {
        return array_values(array_unique(array_merge(
            ['id', 'assistant_domain_store_id', 'shopify_payload', 'procurement_channel'],
            array_filter(
                array_column(self::columns(), 1),
                static fn (string $field): bool => !in_array($field, [
                    'paypal_actual_refunds',
                    'credit_card_actual_refunds',
                    'paypal_refund_reasons',
                    'credit_card_refund_reasons',
                    'paypal_dispute_ids',
                    'actual_refund_total_usd',
                    'first_order_store_information',
                    'operating_department',
                    'operating_region',
                    'operating_project',
                ], true),
            ),
        )));
    }

    public function exportResponse(Builder $orders): StreamedResponse
    {
        $columns = self::columns();

        return $this->streamedWriter->response(
            '物流订单_'.now('Asia/Shanghai')->format('Ymd-His').'.xlsx',
            '物流订单',
            array_map(static fn (array $column): array => [
                'label' => $column[0],
                'width' => $column[3],
            ], $columns),
            function () use ($orders, $columns): iterable {
                foreach ($orders->lazy(200)->chunk(200) as $chunk) {
                    $firstOrderStoreInformation = $this->firstOrderStoreInformation($chunk);
                    foreach ($chunk as $order) {
                        $maximumLines = 1;
                        $cells = array_map(function (array $column) use ($order, $firstOrderStoreInformation, &$maximumLines): array {
                            [, $field, $type] = $column;
                            $value = $this->exportValue($order, $field, $firstOrderStoreInformation[$order->getKey()] ?? null);
                            if ($type === self::TYPE_MULTILINE) {
                                $maximumLines = max($maximumLines, substr_count((string) $value, "\n") + 1);
                            }

                            return [
                                'value' => $value,
                                'type' => $type === self::TYPE_MULTILINE ? self::TYPE_TEXT : $type,
                                'wrap' => $type === self::TYPE_MULTILINE,
                            ];
                        }, $columns);

                        yield [
                            'kind' => 'normal',
                            'height' => min(120, max(18, $maximumLines * 18)),
                            'cells' => $cells,
                        ];
                    }
                }
            },
        );
    }

    public function refundImportTemplateResponse(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle(__('logistics.refund_import.template.sheet_name'));
            $headers = [
                __('logistics.refund_import.headers.payment_method'),
                __('logistics.refund_import.headers.reference_number'),
                __('logistics.refund_import.headers.refund_reference'),
                __('logistics.refund_import.headers.refund_reason'),
                __('logistics.refund_import.headers.refund_amount_usd'),
                __('logistics.refund_import.headers.occurred_at'),
            ];
            $widths = [16, 28, 28, 36, 16, 22];

            foreach ($headers as $index => $header) {
                $column = Coordinate::stringFromColumnIndex($index + 1);
                $sheet->setCellValueExplicit($column.'1', $header, DataType::TYPE_STRING);
                $sheet->getColumnDimension($column)->setWidth($widths[$index]);
            }

            $lastColumn = Coordinate::stringFromColumnIndex(count($headers));
            $sheet->freezePane('A2');
            $sheet->setAutoFilter("A1:{$lastColumn}1");
            $sheet->getRowDimension(1)->setRowHeight(26);
            $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $sheet->getStyle("A1:{$lastColumn}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('2F80C9');
            $sheet->getStyle("A1:{$lastColumn}1")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER);

            $reasonValidation = $sheet->getCell('D2')->getDataValidation();
            $reasonValidation->setType(DataValidation::TYPE_LIST)
                ->setErrorStyle(DataValidation::STYLE_STOP)
                ->setAllowBlank(true)
                ->setShowDropDown(true)
                ->setShowErrorMessage(true)
                ->setErrorTitle(__('logistics.refund_import.template.reason_invalid_title'))
                ->setError(__('logistics.refund_import.template.reason_invalid_message'))
                ->setFormula1('"'.implode(',', LogisticsCreditCardRefundReason::allowed()).'"');
            for ($row = 3; $row <= 1000; $row++) {
                $sheet->getCell('D'.$row)->setDataValidation(clone $reasonValidation);
            }

            $instructions = $spreadsheet->createSheet();
            $instructions->setTitle(__('logistics.refund_import.template.instructions_sheet'));
            $instructionRows = [
                [__('logistics.refund_import.template.item'), __('logistics.refund_import.template.description')],
                [__('logistics.refund_import.headers.payment_method'), __('logistics.refund_import.template.payment_method')],
                [__('logistics.refund_import.headers.reference_number'), __('logistics.refund_import.template.reference_number')],
                [__('logistics.refund_import.headers.refund_reference'), __('logistics.refund_import.template.refund_reference')],
                [__('logistics.refund_import.headers.refund_reason'), __('logistics.refund_import.template.refund_reason')],
                [__('logistics.refund_import.headers.refund_amount_usd'), __('logistics.refund_import.template.refund_amount_usd')],
                [__('logistics.refund_import.headers.occurred_at'), __('logistics.refund_import.template.occurred_at')],
                [__('logistics.refund_import.template.overwrite_rule'), __('logistics.refund_import.template.overwrite_rule_description')],
            ];
            foreach ($instructionRows as $rowIndex => $row) {
                $excelRow = $rowIndex + 1;
                $instructions->setCellValueExplicit('A'.$excelRow, $row[0], DataType::TYPE_STRING);
                $instructions->setCellValueExplicit('B'.$excelRow, $row[1], DataType::TYPE_STRING);
            }
            $instructions->getColumnDimension('A')->setWidth(18);
            $instructions->getColumnDimension('B')->setWidth(72);
            $instructions->getStyle('A1:B1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $instructions->getStyle('A1:B1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('2F80C9');
            $instructions->getStyle('A1:B'.count($instructionRows))->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
            $spreadsheet->setActiveSheetIndex(0);

            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, __('logistics.refund_import.template.filename'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** @param list<array<string,mixed>> $errors */
    public function refundImportErrorResponse(array $errors): StreamedResponse
    {
        return response()->streamDownload(function () use ($errors): void {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle(__('logistics.refund_import.error_report.sheet_name'));
            $headers = [
                __('logistics.refund_import.headers.payment_method'),
                __('logistics.refund_import.headers.reference_number'),
                __('logistics.refund_import.headers.refund_reference'),
                __('logistics.refund_import.headers.refund_reason'),
                __('logistics.refund_import.headers.refund_amount_usd'),
                '发生时间',
                __('logistics.refund_import.error_report.row'),
                __('logistics.refund_import.error_report.field'),
                __('logistics.refund_import.error_report.reason'),
                __('logistics.refund_import.error_report.hint'),
            ];
            $widths = [16, 28, 28, 34, 16, 22, 12, 18, 36, 54];
            foreach ($headers as $index => $header) {
                $column = Coordinate::stringFromColumnIndex($index + 1);
                $sheet->setCellValueExplicit($column.'1', $header, DataType::TYPE_STRING);
                $sheet->getColumnDimension($column)->setWidth($widths[$index]);
            }
            foreach ($errors as $index => $error) {
                $values = [
                    $error['payment_method'] ?? '', $error['reference_number'] ?? '', $error['refund_reference'] ?? '',
                    $error['refund_reason'] ?? '', $error['refund_amount_usd'] ?? '', $error['occurred_at'] ?? '', $error['row'] ?? '',
                    $error['field'] ?? '', $error['reason'] ?? '', $error['hint'] ?? '',
                ];
                foreach ($values as $columnIndex => $value) {
                    $sheet->setCellValueExplicit(
                        Coordinate::stringFromColumnIndex($columnIndex + 1).($index + 2),
                        (string) $value,
                        DataType::TYPE_STRING,
                    );
                }
            }
            $lastColumn = Coordinate::stringFromColumnIndex(count($headers));
            $sheet->freezePane('A2');
            $sheet->setAutoFilter("A1:{$lastColumn}1");
            $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $sheet->getStyle("A1:{$lastColumn}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9534F');
            $sheet->getStyle("A1:{$lastColumn}".max(1, count($errors) + 1))->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, __('logistics.refund_import.error_report.filename'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function exportValue(LogisticsOrder $order, string $field, ?string $firstOrderStoreInformation = null): mixed
    {
        $paypalRefunds = $order->relationLoaded('paypalRefunds') ? $order->paypalRefunds : collect();
        $creditCardRefunds = $order->relationLoaded('creditCardRefunds') ? $order->creditCardRefunds : collect();

        return match ($field) {
            'collection_account' => $order->collectionAccountAlias() ?? __('logistics.orders.export.unavailable'),
            'payment_gateway_order_id' => collect([$order->payment_gateway_order_id])
                ->concat($order->relationLoaded('paymentReferences') ? $order->paymentReferences->pluck('gateway_order_id') : [])
                ->map(static fn ($value): string => trim((string) $value))
                ->filter(static fn (string $value): bool => $value !== '')
                ->uniqueStrict()
                ->implode("\n"),
            'assigned_owner_name' => $this->operations->values($order)['owner'] ?: __('logistics.orders.list.owner_unassigned'),
            'group_names' => $this->operations->values($order)['team'],
            'operating_region' => $this->operations->values($order)['region'],
            'first_order_store_information' => $firstOrderStoreInformation,
            'tongtu_product_code', 'tongtu_sku', 'tongtu_product_name' => $this->exportTongtuItemField($order, $field),
            'actual_refund_total_usd' => round((float) $paypalRefunds->sum('refund_amount_usd') + (float) $creditCardRefunds->sum('refund_amount_usd'), 2),
            'paypal_actual_refunds' => $paypalRefunds->map(function (LogisticsPayPalRefund $refund): string {
                return implode(' | ', array_filter([
                    $refund->refund_transaction_id,
                    'US$'.number_format((float) $refund->refund_amount_usd, 2),
                    $this->paypalRefundReason($refund),
                    $refund->refunded_at?->timezone('Asia/Shanghai')->format('Y-m-d H:i:s'),
                ], static fn ($value): bool => filled($value)));
            })->implode("\n"),
            'credit_card_actual_refunds' => $creditCardRefunds->map(static function ($refund): string {
                return implode(' | ', array_filter([
                    $refund->bill_number,
                    $refund->refund_reference,
                    'US$'.number_format((float) $refund->refund_amount_usd, 2),
                    $refund->refund_reason,
                    $refund->occurred_at?->timezone('Asia/Shanghai')->format('Y-m-d H:i:s'),
                ], static fn ($value): bool => filled($value)));
            })->implode("\n"),
            'paypal_refund_reasons' => $paypalRefunds->map($this->paypalRefundReason(...))->implode("\n"),
            'credit_card_refund_reasons' => $creditCardRefunds->contains(fn ($refund) => filled($refund->refund_reason))
                ? $creditCardRefunds->implode('refund_reason', "\n")
                : '',
            'paypal_dispute_ids' => $paypalRefunds->flatMap($this->paypalDisputeIds(...))->unique()->implode("\n"),
            default => $order->getAttribute($field),
        };
    }

    /** @return array<int, string> */
    private function firstOrderStoreInformation(Collection $orders): array
    {
        $references = $orders->filter(static fn (LogisticsOrder $order): bool => filled($order->subscription_origin_order_id))
            ->mapWithKeys(static fn (LogisticsOrder $order): array => [$order->getKey() => [
                'store_id' => $order->assistant_domain_store_id,
                'origin_id' => trim((string) $order->subscription_origin_order_id),
            ]]);
        if ($references->isEmpty()) return [];

        $originIds = $references->pluck('origin_id')->unique()->values();
        $query = LogisticsOrder::query()
            ->where(fn ($ids) => $ids
                ->whereIn('shopify_order_id', $originIds)
                ->orWhereIn('transaction_id', $originIds))
            ->select('logistics_orders.*');
        $candidates = $this->operations->selectValues($this->operations->join($query))->get();
        $domains = $this->operations->domainsForOrders($candidates);
        $result = [];
        foreach ($references as $currentOrderId => $reference) {
            $origin = $candidates->first(static fn (LogisticsOrder $candidate): bool =>
                ($reference['origin_id'] === trim((string) $candidate->shopify_order_id)
                    || $reference['origin_id'] === trim((string) $candidate->transaction_id))
                && ($reference['store_id'] === null || (int) $candidate->assistant_domain_store_id === (int) $reference['store_id']));
            if (!$origin) {
                $result[$currentOrderId] = __('logistics.orders.first_order_not_found');
                continue;
            }

            $operation = $this->operations->values($origin);
            $lines = [
                __('logistics.orders.store_identifiers.store_name').$origin->store_name,
                __('logistics.common.store_domain').($domains[$origin->getKey()] ?? __('logistics.common.historical_domain_unknown')),
                __('logistics.orders.store_identifiers.login_address').$origin->source_shop_domain,
                __('logistics.orders.operating_history.department').'：'.($operation['department'] ?? null),
                __('logistics.orders.list.owner').'：'.(($operation['owner'] ?? null) ?: __('logistics.orders.list.owner_unassigned')),
                __('logistics.orders.list.operator').'：'.$origin->operator_name,
                __('logistics.orders.store_identifiers.group_names').$operation['team'],
                __('logistics.orders.operating_history.region').'：'.($operation['region'] ?? null),
                __('logistics.orders.operating_history.project').'：'.($operation['project'] ?? null),
            ];
            $result[$currentOrderId] = implode("\n", array_map(static fn ($line): string => (string) $line, $lines));
        }

        return $result;
    }

    private function exportTongtuItemField(LogisticsOrder $order, string $field): ?string
    {
        if (!$order->relationLoaded('items') || $order->items->isEmpty()) {
            return $order->getAttribute($field);
        }

        $placeholder = __('logistics.common.not_available');
        if ($order->usesAliExpressProcurement()) {
            $placeholder = __('logistics.orders.procurement_channels.not_applicable');
            return implode("\n", array_fill(0, $order->items->count(), $placeholder));
        }

        return $order->items
            ->pluck($field)
            ->map(static fn ($value): string => filled($value) ? (string) $value : $placeholder)
            ->implode("\n");
    }

    private function paypalRefundReason(LogisticsPayPalRefund $refund): string
    {
        return $refund->manual_reason ?: $refund->refund_reason ?: $refund->eventLabel();
    }

    /** @return list<string> */
    private function paypalDisputeIds(LogisticsPayPalRefund $refund): array
    {
        if ($refund->relationLoaded('disputeLinks')) {
            $linkedIds = $refund->disputeLinks
                ->map(fn ($link): string => strtoupper(trim((string) $link->dispute?->dispute_id)))
                ->filter()->values()->all();
            if ($linkedIds !== []) {
                return $linkedIds;
            }
        }

        $notes = $refund->manual_reason."\n".$refund->refund_reason;
        preg_match_all('/\bDispute\s+ID[\s:#：]*(PP-[A-Z0-9]+(?:-[A-Z0-9]+)+)\b/iu', $notes, $matches);

        return array_map('strtoupper', $matches[1] ?? []);
    }
}
