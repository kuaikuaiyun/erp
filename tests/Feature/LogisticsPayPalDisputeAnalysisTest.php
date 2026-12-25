<?php

namespace Tests\Feature;

use App\Models\LogisticsOrder;
use App\Models\LogisticsPayPalDispute;
use App\Models\LogisticsPayPalDisputeOperation;
use App\Portals\Logistics\Http\Controllers\PayPalDisputeAnalysisController;
use App\Portals\Logistics\PayPalDisputeAnalysisExportService;
use Illuminate\Http\Request;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class LogisticsPayPalDisputeAnalysisTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'admin.database.connection' => null]);
        app('db')->purge('sqlite');
        Schema::create('logistics_paypal_disputes', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('logistics_paypal_account_id');
            $table->unsignedBigInteger('logistics_order_id')->nullable();
            $table->string('dispute_id');
            $table->string('disputed_transaction_id')->nullable();
            $table->string('status')->nullable();
            $table->string('outcome_code')->nullable();
            $table->text('raw_payload')->nullable();
            $table->boolean('subscription_cancelled')->nullable();
            $table->boolean('add_on_cancelled')->nullable();
            $table->dateTime('first_handled_at')->nullable();
            $table->unsignedInteger('first_handled_by')->nullable();
            $table->string('first_handled_by_name', 100)->nullable();
            $table->timestamps();
        });
        Schema::create('logistics_paypal_dispute_operations', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('logistics_paypal_dispute_id');
            $table->unsignedInteger('operator_id')->nullable();
            $table->string('operator_name', 100)->nullable();
            $table->string('action', 50);
            $table->longText('payload')->nullable();
            $table->timestamps();
        });
    }

    public function test_note_filter_matches_only_latest_non_empty_note_and_combines_with_account(): void
    {
        $matching = $this->disputeWithNotes(['旧备注', '给客服发邮件联系', null, '   ']);
        $this->disputeWithNotes(['给客服发邮件联系', '已提交材料申诉']);
        $this->disputeWithNotes([null, '']);
        $this->disputeWithNotes(['给客服发邮件联系'], 2);

        self::assertSame([$matching->id], $this->filteredDisputeIds(['note' => ' 邮件 ', 'account_id' => '1']));
        self::assertCount(4, $this->filteredDisputeIds(['note' => '   ']));
        self::assertSame([], $this->filteredDisputeIds(['note' => '不存在的关键词']));
    }

    public function test_note_filter_treats_wildcards_and_escape_characters_as_literal_text(): void
    {
        $literal = $this->disputeWithNotes(['完成100%_!\\材料']);
        $this->disputeWithNotes(['完成100ABC材料']);
        foreach (['%', '_', '!', '\\', '100%_!\\'] as $keyword) {
            self::assertSame([$literal->id], $this->filteredDisputeIds(['note' => $keyword]));
        }
        $zero = $this->disputeWithNotes(['0', null]);
        self::assertContains($zero->id, $this->filteredDisputeIds(['note' => '0']));
    }

    public function test_analysis_only_shows_a_close_date_from_a_paypal_resolved_event(): void
    {
        app()->setLocale('zh-CN');
        $adjudication = ['adjudications' => [['adjudication_time' => '2026-12-10T02:57:01.931Z']]];
        $timeline = [
            ['name' => 'RESOLVED', 'time' => '2026-12-19T20:10:30Z'],
            ['name' => 'RESOLVED', 'time' => '2026-12-12T20:10:30Z'],
            ['name' => 'SEND_MESSAGE', 'time' => '2026-12-21T20:10:30Z'],
        ];
        $cases = [
            ['RESOLVED', $adjudication],
            ['RESOLVED', $adjudication + ['timeline' => $timeline]],
            ['RESOLVED', ['timeline' => [['name' => 'RESOLVED', 'time' => '2026-02-30T20:10:30Z']]]],
            ['UNDER_REVIEW', ['timeline' => $timeline]],
        ];
        $disputes = collect($cases)->map(function (array $case, int $index): LogisticsPayPalDispute {
            [$status, $payload] = $case;
            $dispute = new LogisticsPayPalDispute();
            $dispute->forceFill([
                'id' => $index + 1,
                'dispute_id' => 'TEST-'.($index + 1),
                'status' => $status,
                'raw_payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            ]);
            foreach (['account', 'order'] as $name) {
                $dispute->setRelation($name, null);
            }
            foreach (['refundLinks', 'operations'] as $name) {
                $dispute->setRelation($name, collect());
            }

            return $dispute;
        });
        $order = new LogisticsOrder(['shopify_payload' => json_encode(['customAttributes' => [
            ['key' => 'yx_payments_alias', 'value' => 'Shopify 收款账号'],
        ]], JSON_THROW_ON_ERROR)]);
        $order->setRelation('items', collect());
        $disputes->first()->setRelation('order', $order);
        $filters = (new \ReflectionMethod(PayPalDisputeAnalysisController::class, 'filters'))->invoke(
            app(PayPalDisputeAnalysisController::class), Request::create('/paypal-dispute-analysis'),
        );
        $source = str_replace("@extends('portal.layout')", '', file_get_contents(resource_path('views/portals/logistics/paypal-dispute-analysis/index.blade.php')));
        $html = Blade::render($source.'@yield("content")', [
            'filters' => $filters,
            'disputes' => new LengthAwarePaginator($disputes, $disputes->count(), 20),
            'transactions' => collect(),
            'accounts' => collect(),
            'currencies' => collect(),
            'subscriptionTypes' => collect(),
            'errors' => new ViewErrorBag(),
        ]);

        preg_match_all('/<dt>是否结案：<\/dt><dd>\s*(.*?)\s*<\/dd>/u', $html, $matches);
        self::assertSame(['已结案', '已结案（2026-12-20 04:10:30）', '已结案', '未结案'], $matches[1]);
        self::assertStringContainsString('收款账号：</dt><dd>Shopify 收款账号</dd>', $html);
        self::assertStringNotContainsString('2026-12-10 10:57:01', $html);
    }

    public function test_manual_delivery_filter_only_matches_the_linked_orders_current_marker(): void
    {
        Schema::create('logistics_orders', function (Blueprint $table): void {
            $table->id();
            $table->timestamp('manual_delivery_marked_at')->nullable();
            $table->string('logistics_status');
        });
        Schema::create('logistics_sync_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('logistics_order_id');
            $table->string('source');
            $table->string('action');
            $table->string('status');
        });
        DB::table('logistics_orders')->insert([
            ['id' => 1, 'manual_delivery_marked_at' => null, 'logistics_status' => '已签收'],
            ['id' => 2, 'manual_delivery_marked_at' => null, 'logistics_status' => '待发货'],
            ['id' => 3, 'manual_delivery_marked_at' => now(), 'logistics_status' => '已签收'],
        ]);
        DB::table('logistics_sync_logs')->insert([
            ['logistics_order_id' => 1, 'source' => 'manual', 'action' => 'manual_delivery_clear', 'status' => 'success'],
            ['logistics_order_id' => 2, 'source' => 'manual', 'action' => 'manual_delivery_clear', 'status' => 'failed'],
            ['logistics_order_id' => 3, 'source' => 'manual', 'action' => 'manual_delivery_clear', 'status' => 'success'],
        ]);
        $cancelled = $this->disputeWithNotes([]);
        $cancelled->forceFill(['logistics_order_id' => 1])->save();
        $unmarked = $this->disputeWithNotes([]);
        $unmarked->forceFill(['logistics_order_id' => 2])->save();
        $remarked = $this->disputeWithNotes([]);
        $remarked->forceFill(['logistics_order_id' => 3])->save();
        $unmatched = $this->disputeWithNotes([]);

        self::assertSame([$cancelled->id, $unmarked->id, $remarked->id, $unmatched->id], $this->filteredDisputeIds([]));
        self::assertSame([$cancelled->id], $this->filteredDisputeIds(['manual_delivery' => 'cancelled', 'logistics_status' => '已签收']));
        self::assertSame([], $this->filteredDisputeIds(['manual_delivery' => 'cancelled', 'logistics_status' => '待发货']));
        self::assertSame([$unmarked->id], $this->filteredDisputeIds(['manual_delivery' => 'no']));
        self::assertSame([$remarked->id], $this->filteredDisputeIds(['manual_delivery' => 'yes']));
    }

    public function test_export_includes_all_non_empty_processing_notes_in_one_cell(): void
    {
        app()->setLocale('zh-CN');
        Schema::create('logistics_paypal_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('account_name');
        });
        Schema::create('logistics_orders', function (Blueprint $table): void {
            $table->id();
            foreach (['collection_account', 'shopify_payload', 'buyer_email', 'subscription_type',
                'subscription_origin_order_id', 'is_add_on', 'logistics_status', 'tracking_number',
                'order_created_at', 'paid_amount_usd', 'tongtu_order_number', 'manual_delivery_marked_at'] as $column) {
                $table->text($column)->nullable();
            }
        });
        Schema::create('logistics_order_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('logistics_order_id');
            foreach (['tongtu_sku', 'tongtu_product_name', 'product_title'] as $column) {
                $table->string($column)->nullable();
            }
        });
        Schema::create('logistics_sync_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('logistics_order_id');
            $table->string('source');
            $table->string('action');
            $table->string('status');
        });
        Schema::create('logistics_paypal_dispute_refunds', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('logistics_paypal_dispute_id');
        });
        Schema::create('logistics_paypal_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('logistics_paypal_account_id');
            $table->string('payment_transaction_id');
            $table->decimal('original_amount')->nullable();
            $table->string('currency_code')->nullable();
        });
        $older = "旧备注，保留原有换行\n第二行";
        $latest = '=最新备注，包含"引号"';
        $debit = [
            'amount' => ['currency_code' => 'USD', 'value' => '29.99'],
            'initiated_time' => '2026-11-30T09:48:27.938Z',
            'type' => 'DEBIT', 'reason' => 'DISPUTE_SETTLEMENT',
        ];
        $underReview = $this->disputeWithNotes([$older, '  ', $latest]);
        DB::table('logistics_paypal_accounts')->insert(['id' => 1, 'account_name' => 'PayPal 账户名称']);
        $orderId = DB::table('logistics_orders')->insertGetId(['shopify_payload' => json_encode(['customAttributes' => [
            ['key' => 'yx_payments_alias', 'value' => 'Shopify 收款账号'],
        ]], JSON_THROW_ON_ERROR)]);
        $underReview->fill([
            'logistics_order_id' => $orderId,
            'status' => 'UNDER_REVIEW',
            'raw_payload' => json_encode([
                'money_movements' => [$debit + ['affected_party' => 'SELLER']],
                'fund_movements' => [$debit + ['party' => 'SELLER']],
            ], JSON_THROW_ON_ERROR),
        ])->save();
        $resolved = $this->disputeWithNotes([null]);
        $resolved->fill(['status' => 'RESOLVED', 'outcome_code' => 'RESOLVED_SELLER_FAVOUR'])->save();
        self::assertSame('待裁决', $underReview->outcomeLabel());
        self::assertSame('USD 29.99', $underReview->sellerSettlementDebitSummary());
        $underReview->outcome_code = 'NONE';
        self::assertSame('待裁决', $underReview->outcomeLabel());
        $underReview->status = 'RESOLVED';
        self::assertSame('未返回处理结果', $underReview->outcomeLabel());

        $response = app(PayPalDisputeAnalysisExportService::class)->download(LogisticsPayPalDispute::query());
        ob_start();
        try {
            $response->sendContent();
            $csv = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $stream = fopen('php://temp', 'r+');
        try {
            fwrite($stream, substr($csv, 3));
            rewind($stream);
            $headers = fgetcsv($stream, escape: '');
            $progress = array_search('处理进度', $headers, true);
            self::assertNotFalse($progress);
            $row = fgetcsv($stream, escape: '');
            self::assertCount(count($headers), $row);
            self::assertSame("'".$latest."\n".$older, $row[$progress]);
            $first = array_combine($headers, $row);
            self::assertSame('待裁决', $first['解决方案']);
            self::assertSame('PayPal 审核中', $first['状态']);
            self::assertSame('USD 29.99', $first['结算扣款']);
            self::assertSame('PayPal 账户名称', $first['PP账户']);
            self::assertSame('Shopify 收款账号', $first['收款账号']);
            $second = array_combine($headers, fgetcsv($stream, escape: ''));
            self::assertSame('', $second['处理进度']);
            self::assertSame('卖家胜诉', $second['解决方案']);
            self::assertSame('', $second['结算扣款']);
            self::assertSame('', $second['收款账号']);
            self::assertFalse(fgetcsv($stream, escape: ''));
        } finally {
            fclose($stream);
        }
    }

    private function disputeWithNotes(array $notes, int $accountId = 1): LogisticsPayPalDispute
    {
        $dispute = LogisticsPayPalDispute::query()->create([
            'logistics_paypal_account_id' => $accountId,
            'dispute_id' => 'PP-'.(LogisticsPayPalDispute::query()->count() + 1),
        ]);
        foreach ($notes as $note) {
            $dispute->operations()->create(['action' => 'manual_handle', 'payload' => ['note' => $note]]);
        }
        return $dispute;
    }

    private function filteredDisputeIds(array $input): array
    {
        $controller = app(PayPalDisputeAnalysisController::class);
        $filters = new \ReflectionMethod($controller, 'filters');
        $query = new \ReflectionMethod($controller, 'query');
        return $query->invoke($controller, $filters->invoke($controller, Request::create('/', 'GET', $input)))
            ->orderBy('id')->pluck('id')->all();
    }

    public function test_first_handling_information_is_persisted_once_and_operations_remain_auditable(): void
    {
        $firstHandledAt = CarbonImmutable::parse('2026-11-09 12:00:00');
        $dispute = LogisticsPayPalDispute::query()->create([
            'logistics_paypal_account_id' => 1,
            'dispute_id' => 'PP-DISPUTE-1',
            'subscription_cancelled' => true,
            'first_handled_at' => $firstHandledAt,
            'first_handled_by' => 7,
            'first_handled_by_name' => '测试用户',
        ]);
        LogisticsPayPalDisputeOperation::query()->create([
            'logistics_paypal_dispute_id' => $dispute->id,
            'operator_id' => 7,
            'operator_name' => '测试用户',
            'action' => 'manual_handle',
            'payload' => ['subscription_cancelled' => 'yes', 'note' => '首次处理'],
        ]);

        $dispute->forceFill(['add_on_cancelled' => false])->save();
        $dispute->refresh();

        self::assertTrue($dispute->subscription_cancelled);
        self::assertFalse($dispute->add_on_cancelled);
        self::assertSame('2026-11-09 12:00:00', $dispute->first_handled_at?->format('Y-m-d H:i:s'));
        self::assertSame('测试用户', $dispute->first_handled_by_name);
        self::assertSame('首次处理', $dispute->operations()->sole()->payload['note']);
    }
}
