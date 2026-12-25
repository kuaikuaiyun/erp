<?php

namespace Tests\Feature;

use App\Models\LogisticsOrder;
use App\Models\LogisticsPayPalRefund;
use App\Models\LogisticsCreditCardRefund;
use App\Models\Portal;
use App\Portal\Http\Controllers\PortalEntryController;
use App\Portals\Logistics\Http\Controllers\LogisticsOrderController;
use App\Portals\Logistics\LogisticsOrderOperations;
use App\Portals\Logistics\LogisticsOrderSpreadsheetService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class LogisticsOrderSpreadsheetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'admin.database.connection' => null]);
        app('db')->purge('sqlite');
        app()->setLocale('zh-CN');
    }

    private function value(LogisticsOrder $order, string $field): mixed
    {
        return (new \ReflectionMethod(LogisticsOrderSpreadsheetService::class, 'exportValue'))->invoke(app(LogisticsOrderSpreadsheetService::class), $order, $field);
    }

    public function test_ap_order_filter_separates_paypal_from_apple_pay(): void
    {
        Schema::create('logistics_orders', function (Blueprint $table): void {
            $table->id();
            foreach ([
                'operator_name', 'payment_method', 'payment_type', 'store_name', 'group_names',
                'payment_gateway', 'collection_account', 'subscription_type', 'subscription_status', 'source_shop_domain',
            ] as $column) {
                $table->string($column)->nullable();
            }
        });
        foreach ([
            [1, 'ap', 'paypal'],
            [2, ' AP ', 'apple_pay'],
            [3, 'paypal', 'paypal'],
            [4, 'ap', null],
            [5, 'ap', 'credit_card'],
            [6, 'other-ap', 'apple_pay'],
        ] as [$id, $method, $type]) {
            DB::table('logistics_orders')->insert(['id' => $id, 'payment_method' => $method, 'payment_type' => $type]);
        }

        $controller = app(LogisticsOrderController::class);
        $options = (new \ReflectionMethod($controller, 'filterOptions'))->invoke($controller)['paymentMethods'];
        self::assertSame([
            'paypal:ap' => 'PayPal（ap）',
            'apple_pay:ap' => '苹果支付（ap）',
            'ap' => 'ap（全部支付类型）',
            'other-ap' => 'other-ap',
            'paypal' => 'paypal',
        ], $options);

        $filters = new \ReflectionMethod($controller, 'filters');
        $orderQuery = new \ReflectionMethod($controller, 'orderQuery');
        foreach ([
            ['paypal:ap', '', [1]],
            ['apple_pay:ap', '', [2]],
            ['paypal:ap', 'apple_pay', []],
            ['AP', '', [1, 2, 4, 5]],
            ['ap', 'unidentified', [4]],
            ['paypal', '', [3]],
        ] as [$method, $type, $expected]) {
            $request = Request::create('/orders', 'GET', ['payment_method' => $method, 'payment_type' => $type]);
            $orders = $orderQuery->invoke($controller, $filters->invoke($controller, $request));
            self::assertSame($expected, $orders->orderBy('id')->pluck('id')->all());
        }
    }

    public function test_refund_import_template_includes_apple_pay_fraud_notification(): void
    {
        $response = app(LogisticsOrderSpreadsheetService::class)->refundImportTemplateResponse();
        ob_start();
        try {
            $response->sendContent();
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $path = tempnam(sys_get_temp_dir(), 'logistics-refund-template-');
        try {
            file_put_contents($path, $bytes);
            $workbook = IOFactory::load($path);
            $formula = $workbook->getActiveSheet()->getCell('D2')->getDataValidation()->getFormula1();
            self::assertContains('欺诈通知', explode(',', trim($formula, '"')));
            $instructions = $workbook->getSheetByName('填写说明');
            self::assertStringContainsString('ap_pay 可自填', $instructions->getCell('B4')->getValue());
            self::assertStringContainsString('「欺诈通知」是 ap_pay 专用的预警原因', $instructions->getCell('B5')->getValue());
            self::assertStringContainsString('两个编号都相同则覆盖原因，流水号不同则新增退款', $instructions->getCell('B8')->getValue());
            $workbook->disconnectWorksheets();
        } finally {
            unlink($path);
        }
    }

    public function test_collection_account_uses_saved_alias_then_either_shopify_attribute(): void
    {
        $order = new LogisticsOrder(['collection_account' => '已有账号', 'collection_account_email' => 'separate@example.com', 'shopify_payload' => json_encode(['customAttributes' => [['key' => 'yx_payments_alias', 'value' => '原始账号']]])]);
        self::assertSame('已有账号', $this->value($order, 'collection_account'));
        $order->collection_account = '  ';
        self::assertSame('原始账号', $order->collectionAccountAlias());
        self::assertSame('原始账号', $this->value($order, 'collection_account'));
        self::assertSame('separate@example.com', $this->value($order, 'collection_account_email'));
        $order->shopify_payload = json_encode(['customAttributes' => [['key' => 'yx_payment_alias', 'value' => '单数版别名']]]);
        self::assertSame('单数版别名', $this->value($order, 'collection_account'));
        $order->shopify_payload = json_encode(['note_attributes' => [['name' => 'yx_payments_alias', 'value' => '0']]]);
        self::assertSame('0', $this->value($order, 'collection_account'));
        foreach (['{bad json', 'null', '{}', json_encode(['customAttributes' => [['key' => 'yx_payments_alias', 'value' => []]]])] as $payload) {
            $order->shopify_payload = $payload;
            self::assertSame('—', $this->value($order, 'collection_account'));
        }
    }

    public function test_refund_sum_includes_zero_and_dispute_records_without_adding_order_refund_fields(): void
    {
        $order = new LogisticsOrder(['shopify_refund_amount_usd' => 100, 'channel_refund_amount_usd' => 200]);
        $order->setRelation('paypalRefunds', collect());
        $order->setRelation('creditCardRefunds', collect([
            new LogisticsCreditCardRefund(['refund_amount_usd' => 0, 'refund_reason' => '争议（其他）']),
            new LogisticsCreditCardRefund(['refund_amount_usd' => '30.9000', 'refund_reason' => 'Ethoca']),
        ]));
        self::assertEquals(30.9, $this->value($order, 'actual_refund_total_usd'));
        $order->setRelation('paypalRefunds', collect([new LogisticsPayPalRefund(['refund_amount_usd' => '5.1000'])]));
        self::assertEquals(36, $this->value($order, 'actual_refund_total_usd'));
        $order->setRelation('paypalRefunds', collect());
        $order->setRelation('creditCardRefunds', collect());
        self::assertEquals(0, $this->value($order, 'actual_refund_total_usd'));
    }

    public function test_real_export_contains_separate_refund_details_and_numeric_total(): void
    {
        $service = app(LogisticsOrderSpreadsheetService::class);
        $columns = $service->requiredOrderColumns();
        self::assertContains('shopify_payload', $columns);
        self::assertContains('payment_gateway_order_id', $columns);
        self::assertNotContains('actual_refund_total_usd', $columns);
        self::assertNotContains('paypal_dispute_ids', $columns);
        Schema::create('logistics_orders', function (Blueprint $table) use ($columns): void {
            $table->increments('id');
            $table->string('operator_name')->nullable();
            foreach (array_diff($columns, ['id']) as $column) $table->text($column)->nullable();
        });
        $this->installOperationsHistory();
        Schema::create('logistics_order_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('logistics_order_id');
            $table->string('tongtu_product_code')->nullable();
            $table->string('tongtu_sku')->nullable();
            $table->string('tongtu_product_name')->nullable();
        });
        Schema::create('logistics_order_payment_references', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('logistics_order_id');
            $table->string('reference_type');
            $table->string('gateway_order_id')->nullable();
        });
        foreach (['logistics_paypal_refunds', 'logistics_credit_card_refunds'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->increments('id'); $table->unsignedInteger('logistics_order_id');
                $table->decimal('refund_amount_usd', 16, 4);
                foreach (['refund_transaction_id', 'manual_reason', 'refund_reason', 'event_code', 'bill_number', 'refund_reference', 'refunded_at', 'occurred_at'] as $column) $table->string($column)->nullable();
            });
        }
        Schema::create('logistics_paypal_disputes', function (Blueprint $table): void {
            $table->id();
            $table->string('dispute_id');
        });
        Schema::create('logistics_paypal_dispute_refunds', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('logistics_paypal_dispute_id');
            $table->unsignedBigInteger('logistics_paypal_refund_id');
        });
        DB::table('logistics_orders')->insert([
            'id' => 1, 'order_created_at' => '2026-11-02 00:00:00', 'collection_account_email' => 'only-email@example.com',
            'shopify_payload' => json_encode(['customAttributes' => [['key' => 'yx_payments_alias', 'value' => '测试账号']]]),
            'assigned_owner_name' => '订单归属人', 'operator_name' => '店铺使用人',
            'assistant_domain_store_id' => 195,
            'payment_gateway_order_id' => 'HQRTLTGDV8J46JZ3',
        ]);
        DB::table('logistics_orders')->insert([
            'id' => 2, 'order_created_at' => '2026-11-01 00:00:00', 'shopify_payload' => '{invalid',
            'tongtu_product_code' => 'legacy-pcl', 'tongtu_sku' => 'legacy-sku', 'tongtu_product_name' => '旧配货名称',
            'operator_name' => '只有使用人',
            'payment_gateway_order_id' => '0001234567890123456789',
        ]);
        DB::table('logistics_orders')->insert([
            'id' => 3, 'order_created_at' => '2026-10-31 00:00:00', 'procurement_channel' => LogisticsOrder::PROCUREMENT_ALIEXPRESS,
        ]);
        $this->operationHistoryRow([
            'owner_name_snapshot' => '历史归属人',
            'operation_department_name_snapshot' => '订阅郑州运营部',
            'team' => json_encode(['郑州团队', '协作团队'], JSON_THROW_ON_ERROR),
            'region' => 'zhengzhou',
            'project' => '郑州-shopify白牌项目',
        ]);
        DB::table('logistics_order_items')->insert([
            ['id' => 10, 'logistics_order_id' => 1, 'tongtu_product_code' => 'zz-qiesidao-0929', 'tongtu_sku' => 'sku-1', 'tongtu_product_name' => '配货一'],
            ['id' => 30, 'logistics_order_id' => 1, 'tongtu_product_code' => 'pcl-3', 'tongtu_sku' => 'sku-3', 'tongtu_product_name' => null],
            ['id' => 20, 'logistics_order_id' => 1, 'tongtu_product_code' => null, 'tongtu_sku' => 'sku-2', 'tongtu_product_name' => '配货二'],
            ['id' => 40, 'logistics_order_id' => 3, 'tongtu_product_code' => 'stale-pcl', 'tongtu_sku' => 'stale-sku', 'tongtu_product_name' => '旧映射'],
        ]);
        DB::table('logistics_order_payment_references')->insert([
            ['id' => 1, 'logistics_order_id' => 1, 'reference_type' => 'upsell', 'gateway_order_id' => 'BJJD6LCWRF6V2NX3'],
            ['id' => 2, 'logistics_order_id' => 1, 'reference_type' => 'primary', 'gateway_order_id' => 'HQRTLTGDV8J46JZ3'],
            ['id' => 3, 'logistics_order_id' => 1, 'reference_type' => 'upsell', 'gateway_order_id' => null],
            ['id' => 4, 'logistics_order_id' => 1, 'reference_type' => 'upsell', 'gateway_order_id' => 'ADDON-2'],
        ]);
        $originalNote = 'Please refer Dispute ID PP-R-JAB-651907449. Thank you.';
        DB::table('logistics_paypal_refunds')->insert([
            ['id' => 1, 'logistics_order_id' => 1, 'refund_amount_usd' => 5.1, 'manual_reason' => '取消复购订单', 'refund_reason' => 'Dispute ID PP-R-IGNORE-001', 'event_code' => null, 'refunded_at' => '2026-11-04 00:00:00'],
            ['id' => 2, 'logistics_order_id' => 1, 'refund_amount_usd' => 0.28, 'manual_reason' => null, 'refund_reason' => $originalNote, 'event_code' => null, 'refunded_at' => '2026-11-03 00:00:00'],
            ['id' => 3, 'logistics_order_id' => 1, 'refund_amount_usd' => 0, 'manual_reason' => null, 'refund_reason' => null, 'event_code' => 'T1107', 'refunded_at' => '2026-11-02 00:00:00'],
        ]);
        DB::table('logistics_paypal_disputes')->insert(['id' => 1, 'dispute_id' => 'PP-R-LINKED-001']);
        DB::table('logistics_paypal_dispute_refunds')->insert([
            ['logistics_paypal_dispute_id' => 1, 'logistics_paypal_refund_id' => 1],
            ['logistics_paypal_dispute_id' => 1, 'logistics_paypal_refund_id' => 3],
        ]);
        DB::table('logistics_credit_card_refunds')->insert([
            ['logistics_order_id' => 1, 'refund_amount_usd' => 0, 'refund_reason' => '争议（其他）'],
            ['logistics_order_id' => 1, 'refund_amount_usd' => 30.9, 'refund_reason' => 'Ethoca'],
        ]);
        $portal = (new Portal())->forceFill(['code' => 'wuliu']);
        $this->mock(PortalEntryController::class)->shouldReceive('portalContext')->andReturn(['portal' => $portal]);
        $response = app(LogisticsOrderController::class)->export(Request::create('/orders/export', 'POST', ['scope' => 'filtered']));
        $bufferLevel = ob_get_level();
        ob_start();
        try { $response->sendContent(); $bytes = ob_get_contents(); }
        finally { while (ob_get_level() > $bufferLevel) ob_end_clean(); }
        $path = tempnam(sys_get_temp_dir(), 'logistics-export-');
        try {
            file_put_contents($path, $bytes);
            $book = IOFactory::load($path);
            $sheet = $book->getActiveSheet();
            $headers = $sheet->rangeToArray('A1:'.$sheet->getHighestColumn().'1')[0];
            $gatewayIndex = array_search('支付网关订单号', $headers, true);
            self::assertNotFalse($gatewayIndex);
            self::assertSame('账单号', $headers[$gatewayIndex - 1]);
            $gateway = $sheet->getCell([$gatewayIndex + 1, 2]);
            self::assertSame("HQRTLTGDV8J46JZ3\nBJJD6LCWRF6V2NX3\nADDON-2", (string) $gateway->getValue());
            self::assertTrue($gateway->getStyle()->getAlignment()->getWrapText());
            $legacyGateway = $sheet->getCell([$gatewayIndex + 1, 3]);
            self::assertSame(DataType::TYPE_INLINE, $legacyGateway->getDataType());
            self::assertSame('0001234567890123456789', (string) $legacyGateway->getValue());
            self::assertSame('', (string) $sheet->getCell([$gatewayIndex + 1, 4])->getValue());
            self::assertSame('真实归属人', (string) $sheet->getCell('G1')->getValue());
            self::assertSame('历史归属人', (string) $sheet->getCell('G2')->getValue());
            self::assertSame('未分配', (string) $sheet->getCell('G3')->getValue());
            self::assertSame('所属组', (string) $sheet->getCell('H1')->getValue());
            self::assertSame('郑州团队,协作团队', (string) $sheet->getCell('H2')->getValue());
            foreach (['运营部门' => '订阅郑州运营部', '地区' => '郑州', '项目' => '郑州-shopify白牌项目'] as $label => $expected) {
                $column = array_search($label, $headers, true);
                self::assertNotFalse($column);
                self::assertSame($expected, (string) $sheet->getCell([$column + 1, 2])->getValue());
            }
            self::assertSame(1, count(array_keys($headers, '收款账号', true)));
            $total = array_search('退款合计（USD）', $headers, true) + 1;
            $cell = $sheet->getCell([$total, 2]);
            self::assertSame(DataType::TYPE_NUMERIC, $cell->getDataType());
            self::assertEquals(36.28, $cell->getValue());
            self::assertSame(DataType::TYPE_NUMERIC, $sheet->getCell([$total, 3])->getDataType());
            self::assertEquals(0, $sheet->getCell([$total, 3])->getValue());
            self::assertSame('—', (string) $sheet->getCell([array_search('收款账号', $headers, true) + 1, 3])->getValue());
            self::assertSame('测试账号', (string) $sheet->getCell([array_search('收款账号', $headers, true) + 1, 2])->getValue());
            self::assertSame('only-email@example.com', (string) $sheet->getCell([array_search('收款账号邮箱', $headers, true) + 1, 2])->getValue());
            self::assertStringContainsString('30.90', (string) $sheet->getCell([array_search('信用卡实际退款（逐笔）', $headers, true) + 1, 2])->getValue());
            $extraColumns = [
                'PayPal退款原因' => "取消复购订单\n".$originalNote."\n付款退款",
                '信用卡退款原因' => "Ethoca\n争议（其他）",
                'PayPal争议ID' => "PP-R-LINKED-001\nPP-R-JAB-651907449",
            ];
            foreach ($extraColumns as $label => $expected) {
                $index = array_search($label, $headers, true);
                self::assertNotFalse($index);
                self::assertSame($expected, (string) $sheet->getCell([$index + 1, 2])->getValue());
                self::assertSame('', (string) $sheet->getCell([$index + 1, 3])->getValue());
            }
            $paypalDetails = (string) $sheet->getCell([array_search('PayPal实际退款（逐笔）', $headers, true) + 1, 2])->getValue();
            self::assertStringContainsString($originalNote, $paypalDetails);
            $productColumns = [
                __('logistics.product_statistics.headers.product_code') => ["zz-qiesidao-0929\n—\npcl-3", 'legacy-pcl'],
                __('logistics.product_statistics.headers.tongtu_sku') => ["sku-1\nsku-2\nsku-3", 'legacy-sku'],
                '通途配货名称' => ["配货一\n配货二\n—", '旧配货名称'],
            ];
            foreach ($productColumns as $label => [$details, $legacy]) {
                $index = array_search($label, $headers, true);
                self::assertNotFalse($index);
                self::assertSame($details, (string) $sheet->getCell([$index + 1, 2])->getValue());
                self::assertSame($legacy, (string) $sheet->getCell([$index + 1, 3])->getValue());
                self::assertSame('不适用', (string) $sheet->getCell([$index + 1, 4])->getValue());
            }
            $book->disconnectWorksheets();
        } finally { @unlink($path); }
    }

    public function test_orders_follow_the_corrected_history_for_their_own_effective_period(): void
    {
        Schema::create('logistics_orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('assistant_domain_store_id');
            $table->dateTime('order_created_at')->nullable();
            $table->unsignedBigInteger('assigned_owner_user_id');
            $table->string('assigned_owner_name');
            $table->string('group_names');
        });
        $this->installOperationsHistory();
        Schema::create('assistant_domain_store_change_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('domain_store_id');
            $table->string('event');
            $table->text('changes');
            $table->timestamps();
        });
        DB::table('assistant_domain_store_change_logs')->insert([
            'domain_store_id' => 196,
            'event' => 'updated',
            'changes' => '{"domain":{"before":"old.example","after":"legacy.example"}}',
            'created_at' => '2026-10-01 00:00:00',
        ]);
        $boundary = '2026-11-07 05:42:40';
        $earlier = $this->operationHistoryRow(['effective_to' => $boundary, 'project' => '郑州-shopify白牌项目']);
        $this->operationHistoryRow(['effective_from' => $boundary, 'owner_user_id' => 8, 'owner_name_snapshot' => '新归属人',
            'team' => '[]', 'project' => 'shopify订阅']);
        foreach ([
            [1, 195, '2026-11-01 00:00:00'],
            [2, 195, $boundary],
            [3, 195, '2025-12-31 23:59:59'],
            [4, 196, '2026-11-01 00:00:00'],
        ] as [$id, $store, $date]) {
            DB::table('logistics_orders')->insert([
                'id' => $id, 'assistant_domain_store_id' => $store, 'order_created_at' => $date,
                'assigned_owner_user_id' => 99, 'assigned_owner_name' => '旧快照', 'group_names' => '旧团队',
            ]);
        }

        $operations = app(LogisticsOrderOperations::class);
        $old = LogisticsOrder::query()->findOrFail(1);
        $base = fn () => $operations->join(LogisticsOrder::query());
        $list = fn () => $operations->selectValues($base()->select('logistics_orders.*'))->orderBy('id')->get();
        self::assertSame('郑州-shopify白牌项目', $operations->forOrder($old)['project']);
        self::assertEquals([1 => 'aerynix.com', 2 => 'aerynix.com', 3 => null, 4 => 'legacy.example'],
            $operations->domainsForOrders($list()));
        DB::table('assistant_domain_store_operation_histories')->where('id', $earlier)->update([
            'project' => '修正后的项目', 'owner_user_id' => 9, 'owner_name_snapshot' => '修正后的归属人', 'team' => '["郑州团队"]',
            'domain' => 'corrected.example',
        ]);
        self::assertSame('修正后的项目', $operations->forOrder($old)['project']);
        $rows = $list();
        self::assertEquals([1 => 'corrected.example', 2 => 'aerynix.com', 3 => null, 4 => 'legacy.example'],
            $operations->domainsForOrders($rows));
        self::assertSame(['修正后的项目', 'shopify订阅', null, null], $rows->map(fn ($row) => $operations->values($row)['project'])->all());
        self::assertSame(['修正后的归属人', '新归属人', null, '旧快照'], $rows->map(fn ($row) => $operations->values($row)['owner'])->all());
        self::assertSame(['郑州团队', '', '', '旧团队'], $rows->map(fn ($row) => $operations->values($row)['team'])->all());
        self::assertSame('旧快照', $old->refresh()->assigned_owner_name);

        $owned = $base();
        $operations->filterOwner($owned, '9');
        self::assertSame([1], $owned->pluck('id')->all());
        $team = $base();
        $operations->filterTeam($team, '郑州团队');
        self::assertSame([1], $team->pluck('id')->all());
        self::assertEqualsCanonicalizing(['旧团队', '郑州团队'], $operations->teamOptions($base()));
        self::assertEqualsCanonicalizing([8, 9, 99], array_column($operations->ownerOptions($base()), 'id'));

        $this->operationHistoryRow(['effective_from' => '2026-10-31 00:00:00', 'effective_to' => '2026-11-02 00:00:00',
            'project' => '重叠期间']);
        self::assertNull($operations->forOrder($old)['project']);
        self::assertNull($operations->forOrder($old)['owner']);
        self::assertNull($operations->domainsForOrders($list())[1]);
    }

    private function installOperationsHistory(): void
    {
        (require database_path('migrations/2026_12_21_000001_create_store_operation_histories.php'))->up();
    }

    private function operationHistoryRow(array $attributes): int
    {
        return DB::table('assistant_domain_store_operation_histories')->insertGetId($attributes + [
            'assistant_domain_store_id' => 195,
            'shop_name' => '195-rj6qr-dt',
            'domain' => 'aerynix.com',
            'owner_user_id' => 7,
            'owner_name_snapshot' => '历史归属人',
            'team' => '["郑州团队"]',
            'effective_from' => '2026-01-01 00:00:00',
            'effective_to' => null,
            'event' => 'initial',
        ]);
    }
}
